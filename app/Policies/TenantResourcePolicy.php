<?php

namespace App\Policies;

use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Model;

/**
 * One policy for every tenant-owned model.
 * Owner: everything.  Staff: read-only.  Plus a defence-in-depth tenant check on every instance.
 */
class TenantResourcePolicy
{
    public function __construct(private TenantContext $tenant)
    {
    }

    public function viewAny(User $user): bool
    {
        return $this->tenant->role() !== null;
    }

    public function view(User $user, Model $model): bool
    {
        return $this->sameTenant($model) && $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->tenant->isOwner();
    }

    public function update(User $user, Model $model): bool
    {
        return $this->sameTenant($model) && $this->tenant->isOwner();
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->update($user, $model);
    }

    public function resend(User $user, Model $model): bool
    {
        return $this->update($user, $model);
    }

    private function sameTenant(Model $model): bool
    {
        return (int) $model->getAttribute('tenant_id') === $this->tenant->id();
    }
}
