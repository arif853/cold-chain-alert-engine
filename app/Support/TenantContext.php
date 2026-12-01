<?php

namespace App\Support;

use App\Enums\Role;
use Closure;
use LogicException;

/**
 * Holds the "current tenant" for the running request / job.
 * Every tenant-owned model reads it through TenantScope, so a query without
 * a tenant context returns nothing (fail closed).
 */
final class TenantContext
{
    private ?int $tenantId = null;
    private ?Role $role = null;

    public function set(int $tenantId, ?Role $role = null): void
    {
        $this->tenantId = $tenantId;
        $this->role = $role;
    }

    public function id(): ?int
    {
        return $this->tenantId;
    }

    public function requireId(): int
    {
        return $this->tenantId ?? throw new LogicException('No tenant context.');
    }

    public function role(): ?Role
    {
        return $this->role;
    }

    public function isOwner(): bool
    {
        return $this->role === Role::Owner;
    }

    public function clear(): void
    {
        $this->tenantId = null;
        $this->role = null;
    }

    /** Run a closure inside a tenant and always restore the previous context. */
    public function run(int $tenantId, Closure $callback, ?Role $role = null): mixed
    {
        [$prevId, $prevRole] = [$this->tenantId, $this->role];
        $this->set($tenantId, $role);
        try {
            return $callback();
        } finally {
            [$this->tenantId, $this->role] = [$prevId, $prevRole];
        }
    }
}
