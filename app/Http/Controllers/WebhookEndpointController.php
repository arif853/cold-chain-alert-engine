<?php

namespace App\Http\Controllers;

use App\Http\Requests\WebhookEndpointRequest;
use App\Http\Resources\WebhookEndpointResource;
use App\Models\WebhookEndpoint;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class WebhookEndpointController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', WebhookEndpoint::class);

        return WebhookEndpointResource::collection(WebhookEndpoint::query()->orderBy('id')->paginate($this->perPage($request)));
    }

    public function store(WebhookEndpointRequest $request)
    {
        $this->authorize('create', WebhookEndpoint::class);

        $data = $request->validated();
        $data['secret'] ??= 'whsec_'.Str::random(40);
        $endpoint = WebhookEndpoint::create($data)->refresh();

        // The secret is returned exactly once, at creation.
        return (new WebhookEndpointResource($endpoint))->additional(['meta' => ['secret' => $data['secret']]]);
    }

    public function show(WebhookEndpoint $webhookEndpoint)
    {
        $this->authorize('view', $webhookEndpoint);

        return new WebhookEndpointResource($webhookEndpoint);
    }

    public function update(WebhookEndpointRequest $request, WebhookEndpoint $webhookEndpoint)
    {
        $this->authorize('update', $webhookEndpoint);
        $webhookEndpoint->update($request->validated());

        $resource = new WebhookEndpointResource($webhookEndpoint);

        // A rotated secret is shown once, like at creation.
        return $request->has('secret') ? $resource->additional(['meta' => ['secret' => $request->validated('secret')]]) : $resource;
    }

    public function destroy(WebhookEndpoint $webhookEndpoint): Response
    {
        $this->authorize('delete', $webhookEndpoint);
        $webhookEndpoint->delete(); // soft delete: delivery history stays readable

        return response()->noContent();
    }
}
