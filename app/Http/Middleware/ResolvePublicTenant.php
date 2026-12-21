<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware "tenant.public": a hotel's public pages under
 * /hotels/{hotel}/...
 *
 * The {hotel} slug selects which hotel's public pages to show. It only ever
 * exposes that hotel's public website data, and bookings/enquiries made here
 * belong to it. On a tenant's own host (sub-domain or custom domain) only that
 * tenant's slug is accepted, so one hotel's domain can't serve another's pages.
 */
class ResolvePublicTenant
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantResolver $resolver,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $slug = (string) $request->route('hotel');
        $tenant = $slug !== '' ? Tenant::where('slug', $slug)->first() : null;

        abort_if(! $tenant || ! $tenant->isOperational(), 404);

        $hostTenant = $this->resolver->fromHost($request->getHost());
        abort_if($hostTenant && $hostTenant->id !== $tenant->id, 404);

        $this->context->set($tenant);

        // route('public.*') in views fills {hotel} automatically, and the
        // controller actions don't receive it as an argument.
        URL::defaults(['hotel' => $tenant->slug]);
        $request->route()->forgetParameter('hotel');

        return $next($request);
    }
}
