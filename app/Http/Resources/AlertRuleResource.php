<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AlertRuleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sensor_id' => $this->sensor_id,
            'condition' => $this->condition,
            'threshold' => $this->threshold,
            'duration_minutes' => $this->duration_minutes,
            'is_active' => $this->is_active,
            'state' => $this->state->value,
            'last_evaluated_at' => $this->last_evaluated_at?->toIso8601ZuluString(),
        ];
    }
}
