<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListAlertsRequest;
use App\Http\Resources\AlertResource;
use App\Models\Alert;
use App\Models\Sensor;
use Carbon\Carbon;

class AlertController extends Controller
{
    public function index(ListAlertsRequest $request)
    {
        $this->authorize('viewAny', Alert::class);
        $f = $request->validated();

        $alerts = Alert::query()
            ->with(['sensor:id,external_id,name', 'rule:id,condition,threshold,duration_minutes']) // no N+1
            ->when(isset($f['from']), fn ($q) => $q->where('started_at', '>=', Carbon::parse($f['from'])->utc()))
            ->when(isset($f['to']), fn ($q) => $q->where('started_at', '<=', Carbon::parse($f['to'])->utc()))
            ->when(isset($f['sensor_id']), fn ($q) => $q->whereIn('sensor_id', Sensor::query()->where('external_id', $f['sensor_id'])->select('id')))
            ->when(isset($f['state']), fn ($q) => $q->where('state', $f['state']))
            ->orderByDesc('started_at')
            ->paginate($this->perPage($request));

        return AlertResource::collection($alerts);
    }
}
