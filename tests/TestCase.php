<?php

namespace Tests;

use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    /** Tenant the test code itself (outside HTTP requests) acts as. */
    protected ?Tenant $testTenant = null;

    protected function setUp(): void
    {
        parent::setUp();

        // Existing tests act as the original hotel (the default tenant created
        // by the tenancy migrations), just like the pre-SaaS single-hotel app.
        if (Schema::hasTable('tenants') && ($tenant = Tenant::where('slug', config('saas.default_tenant.slug'))->first())) {
            $this->actAsTenant($tenant);
        }
    }

    protected function actAsTenant(?Tenant $tenant): void
    {
        $this->testTenant = $tenant;
        $context = $this->app->make(TenantContext::class);

        $tenant ? $context->set($tenant) : $context->forget();
    }

    /**
     * Each simulated request resolves its own tenant (IdentifyTenant). Restore
     * the test's tenant afterwards so assertions keep running as that tenant.
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        // Requests must establish their own tenant: never let the test's
        // context leak in and mask a middleware ordering problem.
        $this->app->make(TenantContext::class)->forget();

        try {
            return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        } finally {
            $this->actAsTenant($this->testTenant);
        }
    }
}
