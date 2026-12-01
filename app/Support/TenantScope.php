<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $id = app(TenantContext::class)->id();

        if ($id === null) {
            $builder->whereRaw('1 = 0'); // no tenant => no rows
            return;
        }

        $builder->where($model->qualifyColumn('tenant_id'), $id);
    }
}
