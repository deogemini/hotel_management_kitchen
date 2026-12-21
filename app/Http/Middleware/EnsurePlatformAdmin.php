<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Platform super-admin area: only users with no tenant and platform_role
 * "super_admin". Hotel staff (even Owners) are refused.
 */
class EnsurePlatformAdmin
{
    public const ROLE = 'super_admin';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isPlatformStaff() || $user->platform_role !== self::ROLE) {
            abort(403, 'Only '.\App\Support\Branding::platformName().' platform administrators can open this page.');
        }

        return $next($request);
    }
}
