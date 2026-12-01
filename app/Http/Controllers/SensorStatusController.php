<?php

namespace App\Http\Controllers;

use App\Http\Resources\SensorStatusResource;
use App\Models\Sensor;
use Illuminate\Http\Request;

class SensorStatusController extends Controller
{
    /** Latest reading + online/offline per sensor. Reads denormalised columns => no N+1, no readings scan. */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Sensor::class);

        return SensorStatusResource::collection(Sensor::query()->orderBy('name')->paginate($this->perPage($request)));
    }
}
