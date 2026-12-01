<?php

namespace App\Services;

use App\Jobs\DeliverWebhook;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Models\WebhookEvent;
use App\Support\TenantContext;
use Illuminate\Support\Str;

/**
 * Creates ONE event per business occurrence (deduplicated by dedupe_key) and one
 * delivery per subscribed endpoint. HTTP is never called here: only queued.
 */
final class WebhookDispatcher
{
    public function __construct(private TenantContext $tenant)
    {
    }

    public function dispatch(string $type, array $data, string $dedupeKey): ?WebhookEvent
    {
        $tenantId = $this->tenant->requireId();
        $eventId = 'evt_'.Str::ulid();

        $envelope = [
            'id' => $eventId,
            'type' => $type,
            'created_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
            'tenant_id' => $tenantId,
            'data' => $data,
        ];

        $inserted = WebhookEvent::query()->insertOrIgnore([
            'tenant_id' => $tenantId,
            'event_id' => $eventId,
            'dedupe_key' => $dedupeKey,
            'type' => $type,
            'payload' => json_encode($envelope),
            'created_at' => now(),
        ]);

        if ($inserted === 0) {
            return null; // already emitted => no duplicate webhook
        }

        $event = WebhookEvent::query()->where('event_id', $eventId)->firstOrFail();

        WebhookEndpoint::query()->where('is_active', true)->get()
            ->filter(fn (WebhookEndpoint $e) => $e->subscribesTo($type))
            ->each(function (WebhookEndpoint $endpoint) use ($event, $tenantId) {
                $delivery = WebhookDelivery::create([
                    'webhook_event_id' => $event->id,
                    'webhook_endpoint_id' => $endpoint->id,
                    'status' => 'pending',
                ]);
                DeliverWebhook::dispatch($tenantId, $delivery->id)->afterCommit();
            });

        return $event;
    }
}
