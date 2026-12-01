<?php

namespace App\Http\Controllers;

use App\Http\Requests\SensorRequest;
use App\Http\Resources\SensorResource;
use App\Models\Sensor;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SensorController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', Sensor::class);

        return SensorResource::collection(Sensor::query()->orderBy('name')->paginate($this->perPage($request)));
    }

    public function store(SensorRequest $request)
    {
        $this->authorize('create', Sensor::class);

        return new SensorResource(Sensor::create($request->validated())->refresh());
    }

    public function show(Sensor $sensor)
    {
        $this->authorize('view', $sensor);

        return new SensorResource($sensor);
    }

    public function update(SensorRequest $request, Sensor $sensor)
    {
        $this->authorize('update', $sensor);
        $sensor->update($request->validated());

        return new SensorResource($sensor);
    }

    public function destroy(Sensor $sensor): Response
    {
        $this->authorize('delete', $sensor);
        $sensor->delete();

        return response()->noContent();
    }
}
