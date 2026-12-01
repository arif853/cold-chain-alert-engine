<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReadingRequest;
use App\Jobs\ProcessReading;
use App\Models\Sensor;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class ReadingIngestController extends Controller
{
    /** validate -> enqueue -> 202. Nothing else happens in the request. */
    public function store(StoreReadingRequest $request, TenantContext $tenant): JsonResponse
    {
        $data = $request->validated();

        // Tenant-scoped lookup: a sensor of another tenant is indistinguishable from an unknown one.
        $sensor = Sensor::query()->where('external_id', $data['sensor_id'])->select('id')->first();
        if (! $sensor) {
            throw ValidationException::withMessages(['sensor_id' => 'Unknown sensor_id.']);
        }

        ProcessReading::dispatch(
            $tenant->requireId(),
            $sensor->id,
            (float) $data['value'],
            CarbonImmutable::parse($data['timestamp'])->utc()->toIso8601String(),
        );

        return response()->json(['message' => 'Accepted.'], 202);
    }
}
