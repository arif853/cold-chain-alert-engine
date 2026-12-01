<?php

namespace App\Support;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope());

        static::creating(function ($model) {
            if ($model->getAttribute('tenant_id') === null) {
                $id = app(TenantContext::class)->id();
                if ($id === null) {
                    throw new LogicException('Cannot create a tenant-owned record without a tenant context.');
                }
                $model->setAttribute('tenant_id', $id); // never mass-assignable
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
