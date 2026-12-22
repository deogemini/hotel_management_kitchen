<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware "tenant": guards the hotel application.
 *
 * Fails closed when there is no tenant context, when the authenticated user
 * is not a member of the active tenant (e.g. a session cookie replayed on
 * another hotel's sub-domain, or platform staff without support access), or
 * when the tenant is suspended/cancelled.
 */
class EnsureTenantMember
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        $user = $request->user();
        $tenant = $this->context->tenant();

        if (! $user || ! $tenant || (int) $user->tenant_id !== (int) $tenant->getKey()) {
            abort(403, 'Your account does not have access to this hotel workspace.');
        }

        if ($tenant->status === \App\Models\Tenant::STATUS_PENDING) {
            abort(403, 'Your hotel registration is waiting for approval by '.\App\Support\Branding::platformName().'. You will be able to sign in once it is approved.');
        }

        if (! $tenant->isOperational()) {
            abort(403, 'This hotel account is '.str_replace('_', ' ', $tenant->status).'. Please contact the platform administrator.');
        }

        // "tenant:unpaid" keeps the subscription page itself open.
        if ($mode !== 'unpaid' && $tenant->mustPay()) {
            return $request->expectsJson()
                ? response()->json(['message' => 'The hotel subscription has ended. Please pay to continue.'], 402)
                : redirect()->route('billing.show');
        }

        return $next($request);
    }
}
