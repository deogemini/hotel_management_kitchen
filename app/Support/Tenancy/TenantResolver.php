<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;
use App\Models\TenantDomain;

/**
 * Resolves a tenant from a trusted source: the request host.
 *
 *  - "{slug}.{saas.central_domain}" -> tenant by slug.
 *  - a verified custom domain       -> tenant via tenant_domains.
 *
 * Never resolves from request input (query string, form fields, headers
 * other than Host).
 */
class TenantResolver
{
    public function fromHost(string $host): ?Tenant
    {
        $host = strtolower(rtrim($host, '.'));
        $central = strtolower((string) config('saas.central_domain'));

        if ($central === '' || $host === $central) {
            return null;
        }

        if (str_ends_with($host, '.'.$central)) {
            $subdomain = substr($host, 0, -strlen('.'.$central));

            if ($subdomain === '' || str_contains($subdomain, '.') || self::isReserved($subdomain)) {
                return null;
            }

            return Tenant::where('slug', $subdomain)->first();
        }

        $domain = TenantDomain::where('domain', $host)->whereNotNull('verified_at')->first();

        return $domain?->tenant;
    }

    /**
     * Whether the host is a tenant workspace host (as opposed to the central
     * domain or a reserved platform host such as admin./app./www.).
     */
    public function isTenantHost(string $host): bool
    {
        return $this->fromHost($host) !== null;
    }

    public static function isReserved(string $subdomain): bool
    {
        return in_array(strtolower($subdomain), config('saas.reserved_subdomains', []), true);
    }

    /**
     * Whether a slug can be used as a sub-domain.
     */
    public static function isValidSlug(string $slug): bool
    {
        return (bool) preg_match('/^[a-z0-9](?:[a-z0-9-]{1,61}[a-z0-9])?$/', $slug) && ! self::isReserved($slug);
    }
}
