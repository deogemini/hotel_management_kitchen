<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Models\PlatformWebsiteStats;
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
        $isHotelPage = $tenant
            && $routeName !== 'public.sitemap'
            && str_starts_with((string) $routeName, 'public.');
        $isPlatformPage = ! $tenant && in_array($routeName, [
            'platform.home', 'platform.hotels', 'platform.for-hotels',
        ], true);

        if (
            ($isHotelPage || $isPlatformPage)
            && $request->isMethod('GET')
            && ! $request->user()
            && $response->isSuccessful()
            && str_contains((string) $response->headers->get('Content-Type'), 'text/html')
        ) {
            $counterClass = $isHotelPage ? Tenant::class : PlatformWebsiteStats::class;
            $counterId = $isHotelPage ? $tenant->getKey() : 1;
            $sessionScope = $isHotelPage ? (string) $counterId : 'platform';
            $timezone = $isHotelPage ? ($tenant->timezone ?: 'Africa/Dar_es_Salaam') : 'Africa/Dar_es_Salaam';
            $visitorNow = CarbonImmutable::now($timezone);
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
            $lifetimeSessionKey = 'public_website_visitor_counted_'.$sessionScope;
            $countLifetime = ! $request->session()->get($lifetimeSessionKey, false);
            $periodsToCount = [];

            foreach ($periods as $name => $period) {
                $sessionKey = 'public_website_visitor_'.$name.'_'.$sessionScope;
                if ($request->session()->get($sessionKey) !== $period['date']) {
                    $periodsToCount[$name] = $period;
                }
            }

            if ($countLifetime || $periodsToCount !== []) {
                DB::transaction(function () use ($counterClass, $counterId, $countLifetime, $periodsToCount): void {
                    $trackedCounter = $counterClass::query()->lockForUpdate()->findOrFail($counterId);

                    if ($countLifetime) {
                        $trackedCounter->website_visitors++;
                    }

                    foreach ($periodsToCount as $period) {
                        if ($trackedCounter->{$period['period_column']}?->toDateString() !== $period['date']) {
                            $trackedCounter->{$period['count_column']} = 0;
                            $trackedCounter->{$period['period_column']} = $period['date'];
                        }

                        $trackedCounter->{$period['count_column']}++;
                    }

                    $trackedCounter->save();
                });

                if ($countLifetime) {
                    $request->session()->put($lifetimeSessionKey, true);
                }

                foreach ($periodsToCount as $name => $period) {
                    $request->session()->put('public_website_visitor_'.$name.'_'.$sessionScope, $period['date']);
                }
            }
        }

        return $response;
    }
}
