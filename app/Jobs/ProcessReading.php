<?php

namespace App\Jobs;

use App\Models\AlertRule;
use App\Models\Reading;
use App\Models\Sensor;
use App\Services\AlertEvaluator;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

class ProcessReading implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public function __construct(
        public int $tenantId,
        public int $sensorId,
        public float $value,
        public string $recordedAt, // ISO-8601 UTC
    ) {
        $this->onQueue(config('coldchain.queues.readings'));
    }

    public function backoff(): array
    {
        return [1, 5, 15, 60];
    }

    public function handle(TenantContext $tenant, AlertEvaluator $evaluator): void
    {
        // Tenant context is rebuilt from the job payload: it is never ambient/global state.
        $tenant->run($this->tenantId, function () use ($evaluator, $tenant) {
            DB::transaction(function () use ($evaluator, $tenant) {
                // Row lock => readings of ONE sensor are processed one at a time (no racing state changes).
                $sensor = Sensor::query()->lockForUpdate()->find($this->sensorId);
                if (! $sensor) {
                    return; // sensor of another tenant / deleted: scope hides it
                }

                $at = CarbonImmutable::parse($this->recordedAt)->utc();

                $inserted = Reading::query()->insertOrIgnore([
                    'tenant_id' => $tenant->requireId(),
                    'sensor_id' => $sensor->id,
                    'value' => $this->value,
                    'recorded_at' => $at->format('Y-m-d H:i:s'),
                    'received_at' => now(),
                ]);
                if ($inserted === 0) {
                    return; // duplicate (same sensor + timestamp) ignored safely
                }

                // Latest-by-timestamp wins (not by arrival order).
                if ($sensor->last_reading_at === null || $at->gt($sensor->last_reading_at)) {
                    $sensor->last_reading_at = $at;
                    $sensor->last_value = $this->value;
                    if ($sensor->is_offline) { // sensor is back
                        $sensor->is_offline = false;
                        $sensor->offline_since = null;
                    }
                    $sensor->save();
                }

                AlertRule::query()
                    ->where('sensor_id', $sensor->id)->where('is_active', true)
                    ->lockForUpdate()->get()
                    ->each(fn (AlertRule $rule) => $evaluator->evaluate($rule, $sensor, $this->value, $at));
            });
        });
    }
}
