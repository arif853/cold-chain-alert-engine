<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;

/** Dashboard API: tenant comes from X-Tenant-ID, and the user MUST be a member. Non-member => 404 (never 403). */
class ResolveTenant
{
    public function __construct(private TenantContext $tenant)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        $header = $request->header('X-Tenant-ID');
        if ($header === null || $header === '') {
            return response()->json(['message' => 'The X-Tenant-ID header is required.'], 400);
        }

        $membership = ctype_digit((string) $header)
            ? $request->user()->tenants()->whereKey((int) $header)->first()
            : null;

        if (! $membership) {
            return response()->json(['message' => 'Resource not found.'], 404);
        }

        $this->tenant->set($membership->id, Role::from($membership->pivot->role));

        return $next($request);
    }
}
