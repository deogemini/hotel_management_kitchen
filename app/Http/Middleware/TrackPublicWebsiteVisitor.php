<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class TrackPublicWebsiteVisitor
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $routeName = $request->route()?->getName();
        $tenant = $this->context->tenant();

        if (
            $tenant
            && $request->isMethod('GET')
            && $routeName !== 'public.sitemap'
            && str_starts_with((string) $routeName, 'public.')
            && ! $request->user()
            && $response->isSuccessful()
            && str_contains((string) $response->headers->get('Content-Type'), 'text/html')
        ) {
            $tenantId = $tenant->getKey();
            $visitorNow = CarbonImmutable::now($tenant->timezone ?: 'Africa/Dar_es_Salaam');
            $periods = [
                'today' => [
                    'date' => $visitorNow->toDateString(),
                    'count_column' => 'website_visitors_today',
                    'period_column' => 'website_visitors_today_date',
                ],
                'this_week' => [
                    'date' => $visitorNow->startOfWeek(CarbonImmutable::MONDAY)->toDateString(),
                    'count_column' => 'website_visitors_this_week',
                    'period_column' => 'website_visitors_week_start',
                ],
                'this_month' => [
                    'date' => $visitorNow->startOfMonth()->toDateString(),
                    'count_column' => 'website_visitors_this_month',
                    'period_column' => 'website_visitors_month_start',
                ],
            ];
            $lifetimeSessionKey = 'public_website_visitor_counted_'.$tenantId;
            $countLifetime = ! $request->session()->get($lifetimeSessionKey, false);
            $periodsToCount = [];

            foreach ($periods as $name => $period) {
                $sessionKey = 'public_website_visitor_'.$name.'_'.$tenantId;
                if ($request->session()->get($sessionKey) !== $period['date']) {
                    $periodsToCount[$name] = $period;
                }
            }

            if ($countLifetime || $periodsToCount !== []) {
                DB::transaction(function () use ($tenantId, $countLifetime, $periodsToCount): void {
                    $trackedTenant = Tenant::query()->lockForUpdate()->findOrFail($tenantId);

                    if ($countLifetime) {
                        $trackedTenant->website_visitors++;
                    }

                    foreach ($periodsToCount as $period) {
                        if ($trackedTenant->{$period['period_column']}?->toDateString() !== $period['date']) {
                            $trackedTenant->{$period['count_column']} = 0;
                            $trackedTenant->{$period['period_column']} = $period['date'];
                        }

                        $trackedTenant->{$period['count_column']}++;
                    }

                    $trackedTenant->save();
                });

                if ($countLifetime) {
                    $request->session()->put($lifetimeSessionKey, true);
                }

                foreach ($periodsToCount as $name => $period) {
                    $request->session()->put('public_website_visitor_'.$name.'_'.$tenantId, $period['date']);
                }
            }
        }

        return $response;
    }
}
