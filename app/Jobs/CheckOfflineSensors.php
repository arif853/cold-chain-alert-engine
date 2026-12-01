<?php

namespace App\Jobs;

use App\Models\Sensor;
use App\Services\WebhookDispatcher;
use App\Support\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

/** Scheduled fan-out: one job PER TENANT, so tenant context is explicit in background work. */
class CheckOfflineSensors implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(public int $tenantId)
    {
    }

    public function handle(TenantContext $tenant, WebhookDispatcher $webhooks): void
    {
        $tenant->run($this->tenantId, function () use ($webhooks) {
            Sensor::query()->where('is_offline', false)->chunkById(200, function ($sensors) use ($webhooks) {
                foreach ($sensors as $sensor) {
                    $ref = $sensor->last_reading_at ?? $sensor->created_at;
                    if ($ref->copy()->addMinutes($sensor->offline_after_minutes)->isFuture()) {
                        continue;
                    }

                    DB::transaction(function () use ($sensor, $ref, $webhooks) {
                        // Atomic flip: only ONE worker wins => "sent once per outage".
                        // Also guarded against a reading that arrived since we loaded the row.
                        $won = Sensor::query()->whereKey($sensor->id)->where('is_offline', false)
                            ->when(
                                $sensor->last_reading_at,
                                fn ($q) => $q->where('last_reading_at', $sensor->last_reading_at),
                                fn ($q) => $q->whereNull('last_reading_at')
                            )
                            ->update(['is_offline' => true, 'offline_since' => now()]);

                        if ($won === 1) {
                            $webhooks->dispatch('sensor.offline', [
                                'sensor_id' => $sensor->external_id,
                                'last_reading_at' => $sensor->last_reading_at?->utc()->format('Y-m-d\TH:i:s\Z'),
                                'offline_after_minutes' => $sensor->offline_after_minutes,
                            ], "sensor.offline:{$sensor->id}:{$ref->getTimestamp()}");
                        }
                    });
                }
            });
        });
    }
}
