<?php

namespace App\Models\Concerns;

use App\Models\Tenant;
use App\Support\Tenancy\MissingTenantContextException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Marks a model as tenant-owned.
 *
 *  - Adds the TenantScope global scope (fail closed without a tenant context).
 *  - Assigns tenant_id from the trusted TenantContext on create; tenant_id is
 *    never taken from request input (it is not fillable).
 *  - Refuses to create or move a record into a tenant other than the active one.
 */
trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            $context = app(TenantContext::class);

            if ($context->hasTenant()) {
                $current = $context->id();
                $given = $model->getAttribute('tenant_id');

                if ($given !== null && (int) $given !== $current && ! $context->isBypassed()) {
                    throw new MissingTenantContextException(sprintf(
                        'Refusing to create %s for tenant %s while acting for tenant %s.',
                        $model::class, $given, $current
                    ));
                }

                $model->setAttribute('tenant_id', $given ?? $current);

                return;
            }

            if ($model->getAttribute('tenant_id') === null && $model->tenantIsRequired()) {
                throw new MissingTenantContextException(sprintf(
                    'Cannot create %s without an active tenant context.', $model::class
                ));
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('tenant_id') && $model->getOriginal('tenant_id') !== null
                && ! app(TenantContext::class)->isBypassed()) {
                throw new MissingTenantContextException(sprintf(
                    'Moving %s #%s to another tenant is not allowed.', $model::class, $model->getKey()
                ));
            }
        });
    }

    /**
     * Whether queries without tenant context return no rows. Models that must be
     * readable before a tenant is known (e.g. User during login) override this.
     */
    public static function tenantScopeFailsClosed(): bool
    {
        return true;
    }

    /**
     * Whether creating a record requires a tenant.
     */
    public function tenantIsRequired(): bool
    {
        return true;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Query across all tenants. Platform/system use only.
     */
    public static function acrossTenants(): Builder
    {
        return static::withoutGlobalScope(TenantScope::class);
    }
}
