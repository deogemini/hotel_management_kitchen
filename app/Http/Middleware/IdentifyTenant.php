<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Global web middleware: establishes the tenant context for the request from
 * trusted sources only.
 *
 *  1. The request host (tenant sub-domain or verified custom domain).
 *  2. Otherwise, the authenticated user's organization membership.
 *
 * It never authorizes access by itself: routes of the hotel application also
 * use EnsureTenantMember ("tenant"), which checks that the user belongs to
 * the resolved tenant and that the tenant may operate.
 */
class IdentifyTenant
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantResolver $resolver,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Never inherit context from a previous request in a long-lived worker.
        $this->context->forget();

        $tenant = $this->resolver->fromHost($request->getHost());

        if (! $tenant && ($user = $request->user()) && $user->tenant_id !== null) {
            $tenant = $user->tenant;
        }

        if ($tenant) {
            $this->context->set($tenant);
        }

        return $next($request);
    }
}
