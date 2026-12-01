<?php

namespace App\Services;

use App\Enums\AlertState;
use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\Sensor;
use Carbon\CarbonInterface;

/**
 * State machine per rule:  OK -> ALERTING -> RESOLVED (-> ALERTING ...)
 * Caller MUST hold the sensor row lock, so readings of one sensor are evaluated serially.
 */
final class AlertEvaluator
{
    public function __construct(private WebhookDispatcher $webhooks)
    {
    }

    public function evaluate(AlertRule $rule, Sensor $sensor, float $value, CarbonInterface $at): void
    {
        // Out-of-order: a reading older than what this rule already evaluated is stored
        // (history) but must not rewind the state machine.
        if ($rule->last_evaluated_at && $at->lte($rule->last_evaluated_at)) {
            return;
        }

        if ($rule->breaks($value)) {
            if ($rule->breach_started_at === null) {
                $rule->breach_started_at = $at;
            }
            $held = $at->getTimestamp() - $rule->breach_started_at->getTimestamp();

            if ($rule->state !== AlertState::Alerting && $held >= $rule->duration_minutes * 60) {
                $this->trigger($rule, $sensor, $value, $at);
            }
        } else {
            $rule->breach_started_at = null;

            if ($rule->state === AlertState::Alerting) {
                $this->resolve($rule, $sensor, $value, $at);
            }
        }

        $rule->last_evaluated_at = $at;
        $rule->save();
    }

    private function trigger(AlertRule $rule, Sensor $sensor, float $value, CarbonInterface $at): void
    {
        $alert = Alert::create([
            'alert_rule_id' => $rule->id,
            'sensor_id' => $sensor->id,
            'state' => AlertState::Alerting,
            'breach_started_at' => $rule->breach_started_at,
            'started_at' => $at,
            'trigger_value' => $value,
            'open_key' => $rule->id, // UNIQUE: second open alert for the same rule is impossible
        ]);
        $rule->state = AlertState::Alerting;

        $this->webhooks->dispatch('alert.triggered', [
            'sensor_id' => $sensor->external_id,
            'rule_id' => $rule->id,
            'alert_id' => $alert->id,
            'value' => $value,
            'threshold' => $rule->threshold,
            'condition' => $rule->condition,
            'started_at' => $at->utc()->format('Y-m-d\TH:i:s\Z'),
        ], "alert.triggered:{$alert->id}");
    }

    private function resolve(AlertRule $rule, Sensor $sensor, float $value, CarbonInterface $at): void
    {
        $alert = Alert::query()->where('alert_rule_id', $rule->id)->whereNotNull('open_key')->first();

        if ($alert) {
            $alert->update([
                'state' => AlertState::Resolved,
                'ended_at' => $at,
                'resolved_value' => $value,
                'open_key' => null,
            ]);

            $this->webhooks->dispatch('alert.resolved', [
                'sensor_id' => $sensor->external_id,
                'rule_id' => $rule->id,
                'alert_id' => $alert->id,
                'value' => $value,
                'threshold' => $rule->threshold,
                'started_at' => $alert->started_at->utc()->format('Y-m-d\TH:i:s\Z'),
                'ended_at' => $at->utc()->format('Y-m-d\TH:i:s\Z'),
            ], "alert.resolved:{$alert->id}");
        }

        $rule->state = AlertState::Resolved;
    }
}
