<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(TenantContext::class);

        if ($context->isBypassed()) {
            return;
        }

        if ($context->hasTenant()) {
            $builder->where($model->qualifyColumn('tenant_id'), $context->id());

            return;
        }

        if ($model::tenantScopeFailsClosed()) {
            // No tenant context: never leak rows from any tenant.
            $builder->whereRaw('1 = 0');
        }
    }
}
