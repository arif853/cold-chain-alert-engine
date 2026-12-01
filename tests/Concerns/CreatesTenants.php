<?php

namespace Tests\Concerns;

use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Laravel\Sanctum\Sanctum;

trait CreatesTenants
{
    protected function makeTenant(string $name = 'Tenant'): array
    {
        [$tenant, $key] = Tenant::provision($name);
        $owner = User::factory()->create();
        $staff = User::factory()->create();
        $tenant->users()->attach($owner->id, ['role' => 'owner']);
        $tenant->users()->attach($staff->id, ['role' => 'staff']);

        return [$tenant, $key, $owner, $staff];
    }

    /** Run something inside a tenant context (for arranging / asserting data in tests). */
    protected function inTenant(Tenant $tenant, \Closure $fn): mixed
    {
        return app(TenantContext::class)->run($tenant->id, $fn);
    }

    protected function actingInTenant(User $user, Tenant $tenant): static
    {
        Sanctum::actingAs($user);

        return $this->withHeaders(['X-Tenant-ID' => (string) $tenant->id]);
    }
}
