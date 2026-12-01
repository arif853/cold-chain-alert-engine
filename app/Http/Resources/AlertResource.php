<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AlertResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'state' => $this->state->value,
            'sensor' => $this->whenLoaded('sensor', fn () => [
                'id' => $this->sensor->id, 'sensor_id' => $this->sensor->external_id, 'name' => $this->sensor->name,
            ]),
            'rule' => $this->whenLoaded('rule', fn () => [
                'id' => $this->rule->id, 'condition' => $this->rule->condition,
                'threshold' => $this->rule->threshold, 'duration_minutes' => $this->rule->duration_minutes,
            ]),
            'breach_started_at' => $this->breach_started_at?->toIso8601ZuluString(),
            'started_at' => $this->started_at->toIso8601ZuluString(),
            'ended_at' => $this->ended_at?->toIso8601ZuluString(),
            'trigger_value' => $this->trigger_value,
            'resolved_value' => $this->resolved_value,
        ];
    }
}
