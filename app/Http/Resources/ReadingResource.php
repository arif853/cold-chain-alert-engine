<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReadingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'value' => $this->value,
            'recorded_at' => $this->recorded_at->toIso8601ZuluString(),
            'received_at' => $this->received_at?->toIso8601ZuluString(),
        ];
    }
}
