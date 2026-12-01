<?php

namespace App\Http\Controllers;

use App\Enums\DeliveryStatus;
use App\Http\Requests\ListDeliveriesRequest;
use App\Http\Resources\WebhookDeliveryResource;
use App\Jobs\DeliverWebhook;
use App\Models\WebhookDelivery;
use App\Support\TenantContext;

class WebhookDeliveryController extends Controller
{
    public function index(ListDeliveriesRequest $request)
    {
        $this->authorize('viewAny', WebhookDelivery::class);
        $f = $request->validated();

        return WebhookDeliveryResource::collection(
            WebhookDelivery::query()
                ->with(['event:id,event_id,type', 'endpoint:id,url,deleted_at'])
                ->when(isset($f['endpoint_id']), fn ($q) => $q->where('webhook_endpoint_id', $f['endpoint_id']))
                ->when(isset($f['status']), fn ($q) => $q->where('status', $f['status']))
                ->orderByDesc('id')
                ->paginate($this->perPage($request))
        );
    }

    public function show(WebhookDelivery $webhookDelivery)
    {
        $this->authorize('view', $webhookDelivery);

        return new WebhookDeliveryResource($webhookDelivery->load(['event', 'endpoint', 'attemptLogs']));
    }

    public function resend(WebhookDelivery $webhookDelivery, TenantContext $tenant)
    {
        $this->authorize('resend', $webhookDelivery);

        if (in_array($webhookDelivery->status, [DeliveryStatus::Pending, DeliveryStatus::Retrying], true)) {
            return response()->json(['message' => 'This delivery is still in progress.'], 409);
        }

        // New cycle: same event id & body, fresh retry budget, history kept.
        $webhookDelivery->forceFill([
            'status' => DeliveryStatus::Pending,
            'cycle_start' => $webhookDelivery->attempts,
            'next_retry_at' => null,
        ])->save();

        DeliverWebhook::dispatch($tenant->requireId(), $webhookDelivery->id);

        return (new WebhookDeliveryResource($webhookDelivery->load(['event', 'endpoint'])))->response()->setStatusCode(202);
    }
}
