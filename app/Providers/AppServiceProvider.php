<?php

namespace App\Providers;

use App\Models\Tenant;
use App\Support\Tenancy\TenantAwarePresenceVerifier;
use App\Support\Tenancy\TenantContext;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Scoped: reset between Octane requests and between queued jobs, so a
        // tenant can never leak into the next unit of work.
        $this->app->scoped(TenantContext::class);

        // Tenant-aware `exists` / `unique` validation rules.
        $this->app->extend('validation.presence', fn ($verifier, $app) => new TenantAwarePresenceVerifier($app['db']));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->propagateTenantToQueuedJobs();
    }

    /**
     * Queued jobs run in the tenant that dispatched them: the tenant id is
     * stored in the job payload and restored before the job is handled.
     * Jobs dispatched without a tenant run without one (fail closed).
     */
    private function propagateTenantToQueuedJobs(): void
    {
        Queue::createPayloadUsing(function () {
            $tenantId = app(TenantContext::class)->id();

            return $tenantId ? ['tenant_id' => $tenantId] : [];
        });

        Event::listen(JobProcessing::class, function (JobProcessing $event): void {
            $context = app(TenantContext::class);
            $context->forget();

            $tenantId = $event->job->payload()['tenant_id'] ?? null;
            if ($tenantId && ($tenant = Tenant::find($tenantId))) {
                $context->set($tenant);
            }
        });
    }
}
