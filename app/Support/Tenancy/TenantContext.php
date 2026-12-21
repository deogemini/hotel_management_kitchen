<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;

/**
 * Holds the tenant (organization) the current request, job or command acts for.
 *
 * Registered as a scoped binding, so it is reset between Octane requests and
 * queue jobs. Every tenant-owned model reads it through the TenantScope.
 *
 * States:
 *  - tenant set     -> queries are restricted to that tenant.
 *  - bypassed       -> explicit, audited platform/system access to all tenants.
 *  - neither        -> fail closed: tenant-owned queries return nothing and
 *                      creating tenant-owned records throws.
 */
class TenantContext
{
    private ?Tenant $tenant = null;

    private int $bypassDepth = 0;

    public function set(Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function forget(): void
    {
        $this->tenant = null;
        $this->bypassDepth = 0;
    }

    public function tenant(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?int
    {
        return $this->tenant?->getKey();
    }

    public function hasTenant(): bool
    {
        return $this->tenant !== null;
    }

    public function isBypassed(): bool
    {
        return $this->bypassDepth > 0;
    }

    /**
     * Run a callback as the given tenant, restoring the previous state after.
     */
    public function runAs(Tenant $tenant, callable $callback): mixed
    {
        $previous = $this->tenant;
        $previousBypass = $this->bypassDepth;
        $this->tenant = $tenant;
        $this->bypassDepth = 0;

        try {
            return $callback($tenant);
        } finally {
            $this->tenant = $previous;
            $this->bypassDepth = $previousBypass;
        }
    }

    /**
     * Run a callback with tenant isolation disabled. Only for platform
     * administration, migrations and system maintenance; callers are
     * responsible for authorization and auditing.
     */
    public function withoutTenancy(callable $callback): mixed
    {
        $this->bypassDepth++;

        try {
            return $callback();
        } finally {
            $this->bypassDepth--;
        }
    }
}
