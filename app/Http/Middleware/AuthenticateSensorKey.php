<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;

/** Reading ingestion: sensors are not users. Tenant is resolved from the (hashed) sensor API key. */
class AuthenticateSensorKey
{
    public function __construct(private TenantContext $tenant)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        $key = $request->bearerToken() ?: $request->header('X-API-Key');

        $tenant = $key ? Tenant::query()->where('sensor_key_hash', hash('sha256', $key))->first() : null;
        if (! $tenant) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $this->tenant->set($tenant->id);

        return $next($request);
    }
}
