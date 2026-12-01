<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WebhookDeliveryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event_id' => $this->whenLoaded('event', fn () => $this->event->event_id),
            'event_type' => $this->whenLoaded('event', fn () => $this->event->type),
            'endpoint_id' => $this->webhook_endpoint_id,
            'endpoint_url' => $this->whenLoaded('endpoint', fn () => $this->endpoint?->url),
            'status' => $this->status->value,
            'attempts' => $this->attempts,
            'last_response_code' => $this->last_response_code,
            'last_error' => $this->last_error,
            'next_retry_at' => $this->next_retry_at?->toIso8601ZuluString(),
            'delivered_at' => $this->delivered_at?->toIso8601ZuluString(),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'attempt_log' => $this->whenLoaded('attemptLogs', fn () => $this->attemptLogs->map(fn ($a) => [
                'attempt_no' => $a->attempt_no,
                'status' => $a->status,
                'response_code' => $a->response_code,
                'error' => $a->error,
                'duration_ms' => $a->duration_ms,
                'next_retry_at' => $a->next_retry_at?->toIso8601ZuluString(),
                'at' => $a->created_at?->toIso8601ZuluString(),
            ])),
        ];
    }
}
