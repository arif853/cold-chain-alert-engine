<?php

namespace App\Http\Controllers;

use App\Http\Requests\AlertRuleRequest;
use App\Http\Resources\AlertRuleResource;
use App\Models\AlertRule;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AlertRuleController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', AlertRule::class);

        return AlertRuleResource::collection(
            AlertRule::query()
                ->when($request->filled('sensor_id'), fn ($q) => $q->where('sensor_id', (int) $request->query('sensor_id')))
                ->orderBy('id')->paginate($this->perPage($request))
        );
    }

    public function store(AlertRuleRequest $request)
    {
        $this->authorize('create', AlertRule::class);

        return new AlertRuleResource(AlertRule::create($request->validated())->refresh());
    }

    public function show(AlertRule $alertRule)
    {
        $this->authorize('view', $alertRule);

        return new AlertRuleResource($alertRule);
    }

    public function update(AlertRuleRequest $request, AlertRule $alertRule)
    {
        $this->authorize('update', $alertRule);
        $alertRule->update($request->validated());

        return new AlertRuleResource($alertRule);
    }

    public function destroy(AlertRule $alertRule): Response
    {
        $this->authorize('delete', $alertRule);
        $alertRule->delete();

        return response()->noContent();
    }
}
