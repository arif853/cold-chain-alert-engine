<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SensorStatusResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sensor_id' => $this->external_id,
            'name' => $this->name,
            'location' => $this->location,
            'unit' => $this->unit,
            'latest_reading' => $this->last_reading_at ? [
                'value' => $this->last_value,
                'recorded_at' => $this->last_reading_at->toIso8601ZuluString(),
            ] : null,
            'status' => $this->isCurrentlyOffline() ? 'offline' : 'online',
            'offline_since' => $this->offline_since?->toIso8601ZuluString(),
        ];
    }
}
