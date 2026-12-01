<?php

namespace App\Jobs;

use App\Enums\DeliveryStatus;
use App\Models\WebhookDelivery;
use App\Models\WebhookDeliveryAttempt;
use App\Services\WebhookSigner;
use App\Support\TenantContext;
use App\Support\UnsafeWebhookUrl;
use App\Support\UrlGuard;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * One job = ONE attempt. Retries are scheduled explicitly (delayed re-dispatch) so that
 * next_retry_at is logged and the same event id / body is re-sent every time.
 */
class DeliverWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;
    public int $timeout = 20;

    public function __construct(public int $tenantId, public int $deliveryId)
    {
        $this->onQueue(config('coldchain.queues.webhooks')); // separate queue: never blocks reading processing
    }

    public function handle(TenantContext $tenant, WebhookSigner $signer, UrlGuard $guard): void
    {
        $tenant->run($this->tenantId, function () use ($signer, $guard) {
            $delivery = WebhookDelivery::query()->with(['event', 'endpoint'])->find($this->deliveryId);
            if (! $delivery || $delivery->status === DeliveryStatus::Success) {
                return;
            }

            $endpoint = $delivery->endpoint;
            $attemptNo = $delivery->attempts + 1;
            $started = microtime(true);
            [$ok, $terminal, $code, $error] = [false, false, null, null];

            try {
                if (! $endpoint || $endpoint->trashed() || ! $endpoint->is_active) {
                    $terminal = true;
                    throw new \RuntimeException('Endpoint disabled or removed');
                }

                $target = $guard->resolve($endpoint->url); // SSRF check at send time (DNS may have changed)
                $body = json_encode($delivery->event->payload);
                $timestamp = time();

                $options = [];
                if (! filter_var($target['host'], FILTER_VALIDATE_IP) && defined('CURLOPT_RESOLVE')) {
                    // pin the validated IP => DNS-rebinding safe
                    $options['curl'] = [CURLOPT_RESOLVE => ["{$target['host']}:{$target['port']}:{$target['ip']}"]];
                }

                $response = Http::timeout(config('coldchain.webhooks.timeout'))
                    ->connectTimeout(config('coldchain.webhooks.connect_timeout'))
                    ->withoutRedirecting()
                    ->withOptions($options)
                    ->withHeaders([
                        'X-Event-Id' => $delivery->event->event_id,
                        'X-Timestamp' => (string) $timestamp,
                        'X-Signature' => $signer->sign($body, $timestamp, $endpoint->secret),
                        'User-Agent' => 'ColdChain-Webhooks/1.0',
                    ])
                    ->withBody($body, 'application/json')
                    ->post($endpoint->url);

                $code = $response->status();
                $ok = $response->successful();
                $error = $ok ? null : "HTTP {$code}";
            } catch (UnsafeWebhookUrl) {
                $terminal = true;
                $error = 'Blocked: unsafe target';
            } catch (ConnectionException) {
                $error = 'Timeout or connection error';
            } catch (Throwable $e) {
                $error ??= $terminal ? $e->getMessage() : 'Delivery error'; // never log secret/body
            }

            $this->record($delivery, $attemptNo, $ok, $terminal, $code, $error, $started);
        });
    }

    private function record(WebhookDelivery $delivery, int $attemptNo, bool $ok, bool $terminal, ?int $code, ?string $error, float $started): void
    {
        $backoff = config('coldchain.webhooks.backoff');
        $maxAttempts = 1 + count($backoff); // 1 try + 5 retries
        $usedInCycle = $attemptNo - $delivery->cycle_start;
        $nextRetry = null;

        if ($ok) {
            $status = DeliveryStatus::Success;
        } elseif ($terminal || $usedInCycle >= $maxAttempts) {
            $status = DeliveryStatus::Failed;
        } else {
            $status = DeliveryStatus::Retrying;
            $nextRetry = now()->addSeconds($backoff[$usedInCycle - 1] ?? end($backoff)); // exponential-style schedule
        }

        WebhookDeliveryAttempt::create([
            'webhook_delivery_id' => $delivery->id,
            'attempt_no' => $attemptNo,
            'status' => $ok ? 'success' : 'failed',
            'response_code' => $code,
            'error' => $error,
            'duration_ms' => (int) ((microtime(true) - $started) * 1000),
            'next_retry_at' => $nextRetry,
        ]);

        $delivery->forceFill([
            'status' => $status,
            'attempts' => $attemptNo,
            'last_response_code' => $code,
            'last_error' => $error,
            'next_retry_at' => $nextRetry,
            'delivered_at' => $ok ? now() : $delivery->delivered_at,
        ])->save();

        if ($status === DeliveryStatus::Retrying) {
            self::dispatch($this->tenantId, $delivery->id)->delay($nextRetry);
        }
    }
}
