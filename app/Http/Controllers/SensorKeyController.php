<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class SensorKeyController extends Controller
{
    /** Rotate the tenant's sensor API key. The plaintext is returned once; only its hash is stored. */
    public function rotate(TenantContext $tenant): JsonResponse
    {
        Gate::authorize('manage-tenant');

        $key = Tenant::query()->findOrFail($tenant->requireId())->issueSensorKey();

        return response()->json(['data' => ['sensor_api_key' => $key]]);
    }
}
