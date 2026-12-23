<?php

namespace App\Http\Controllers;

use App\Models\Lodge;
use App\Models\Room;
use App\Models\RoomImage;
use App\Models\Tenant;
use App\Models\WebsiteSetting;
use App\Support\Branding;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantResolver;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * The HOTEL TANZANIA platform website: home, hotel directory and the page
 * for hotel owners. Lists only public website details of operational hotels.
 */
class PlatformWebsiteController extends Controller
{
    private const TIMEZONE = 'Africa/Dar_es_Salaam';

    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantResolver $resolver,
    ) {}

    public function home(Request $request): View|RedirectResponse
    {
        // A hotel's own domain opens that hotel's pages, not the platform.
        if ($tenant = $this->hostTenant($request)) {
            return redirect()->route('public.home', ['hotel' => $tenant->slug]);
        }

        $hotels = $this->directory();

        return view('website.platform.home', [
            'hotels' => $hotels->take(6),
            'hotelCount' => $hotels->count(),
            'locations' => $hotels->pluck('region')->merge($hotels->pluck('city'))->filter()->unique()->sort()->values(),
            'plans' => config('saas.plans', []),
            'trialDays' => config('saas.trial_days'),
        ]);
    }

    public function hotels(Request $request): View|RedirectResponse
    {
        if ($tenant = $this->hostTenant($request)) {
            return redirect()->route('public.home', ['hotel' => $tenant->slug]);
        }

        $today = CarbonImmutable::today(self::TIMEZONE)->toDateString();
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'check_in_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$today, 'required_with:check_out_date'],
            'check_out_date' => ['nullable', 'date_format:Y-m-d', 'after:check_in_date', 'required_with:check_in_date'],
        ]);

        $search = trim((string) ($data['q'] ?? ''));
        $hotels = $this->directory();

        if ($search !== '') {
            $needle = Str::lower($search);
            $hotels = $hotels->filter(
                fn (object $hotel) => Str::contains(Str::lower($hotel->name.' '.$hotel->location.' '.$hotel->region), $needle)
            )->values();
        }

        $dates = array_filter([
            'check_in_date' => $data['check_in_date'] ?? null,
            'check_out_date' => $data['check_out_date'] ?? null,
        ]);

        return view('website.platform.hotels', compact('hotels', 'search', 'dates'));
    }

    public function forHotels(Request $request): View|RedirectResponse
    {
        if ($tenant = $this->hostTenant($request)) {
            return redirect()->route('public.home', ['hotel' => $tenant->slug]);
        }

        return view('website.platform.for-hotels', [
            'plans' => config('saas.plans', []),
            'trialDays' => config('saas.trial_days'),
            'salesEmail' => config('saas.sales_email'),
        ]);
    }

    public function sitemap(): Response
    {
        $urls = [route('platform.home'), route('platform.hotels'), route('platform.for-hotels')];
        $hotels = $this->directory();
        $roomTypesByTenant = Room::acrossTenants()
            ->whereIn('tenant_id', $hotels->pluck('tenant_id'))
            ->where('status', '!=', 'Maintenance')
            ->orderBy('room_type')
            ->get(['tenant_id', 'room_type'])
            ->groupBy('tenant_id')
            ->map(fn ($rooms) => $rooms->pluck('room_type')->unique());

        foreach ($hotels as $hotel) {
            $routeParameters = ['hotel' => $hotel->slug];
            foreach (['home', 'rooms', 'facilities', 'gallery', 'about', 'contact'] as $page) {
                $urls[] = route('public.'.$page, $routeParameters);
            }

            foreach ($hotel->public_policies as $policy) {
                $urls[] = route('public.policy', $routeParameters + ['policy' => $policy]);
            }

            foreach ($roomTypesByTenant->get($hotel->tenant_id, collect()) as $roomType) {
                $urls[] = route('public.room', $routeParameters + ['roomType' => Str::slug($roomType)]);
            }
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as $url) {
            $xml .= '<url><loc>'.e($url).'</loc></url>';
        }

        return response($xml.'</urlset>', 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /**
     * Old single-hotel URLs (/rooms-and-rates, /book, /reservation/...):
     * permanent redirect to the same page of the hotel that used to own the
     * site root (or of the hotel whose domain this is).
     */
    public function legacyRedirect(Request $request): RedirectResponse
    {
        $route = $request->route();
        $target = $route->defaults['target'];

        $tenant = $this->hostTenant($request);
        if (! $tenant && ($slug = config('saas.public_fallback_tenant'))) {
            $tenant = Tenant::where('slug', $slug)->first();
        }
        abort_unless($tenant && $tenant->isOperational(), 404);

        $parameters = collect($route->parametersWithoutNulls())->except('target')->all();

        return redirect()->to(
            route($target, ['hotel' => $tenant->slug] + $parameters + $request->query()),
            301
        );
    }

    private function hostTenant(Request $request): ?Tenant
    {
        $tenant = $this->resolver->fromHost($request->getHost());

        return $tenant && $tenant->isOperational() ? $tenant : null;
    }

    /**
     * One card per operational hotel organization that has a property.
     *
     * @return Collection<int, object>
     */
    private function directory(): Collection
    {
        return $this->context->withoutTenancy(function (): Collection {
            // Real hotels first, sample (demo) hotels after them.
            $tenants = Tenant::whereIn('status', Tenant::OPERATIONAL_STATUSES)->orderBy('is_demo')->orderBy('name')->get()
                ->reject(fn (Tenant $tenant) => $tenant->mustPay())->values();
            if ($tenants->isEmpty()) {
                return collect();
            }

            $ids = $tenants->pluck('id');
            $settings = WebsiteSetting::acrossTenants()->whereIn('tenant_id', $ids)->orderBy('id')->get()
                ->unique('tenant_id')->keyBy('tenant_id');
            $lodges = Lodge::acrossTenants()->whereIn('tenant_id', $ids)->orderBy('id')->get()->groupBy('tenant_id');
            $rates = Room::acrossTenants()
                ->whereIn('tenant_id', $ids)
                ->where('status', '!=', 'Maintenance')
                ->selectRaw('tenant_id, lodge_id, MIN(price_per_night) AS min_rate, COUNT(*) AS room_count, COUNT(DISTINCT room_type) AS type_count')
                ->groupBy('tenant_id', 'lodge_id')
                ->get()
                ->keyBy(fn ($row) => $row->tenant_id.':'.$row->lodge_id);
            $photos = RoomImage::acrossTenants()
                ->join('rooms', 'rooms.id', '=', 'room_images.room_id')
                ->whereIn('room_images.tenant_id', $ids)
                ->orderByDesc('room_images.is_primary')
                ->orderBy('room_images.id')
                ->get(['room_images.tenant_id', 'rooms.lodge_id', 'room_images.image_path'])
                ->unique(fn ($row) => $row->tenant_id.':'.$row->lodge_id)
                ->keyBy(fn ($row) => $row->tenant_id.':'.$row->lodge_id);

            return $tenants->map(function (Tenant $tenant) use ($settings, $lodges, $rates, $photos): ?object {
                $tenantLodges = $lodges->get($tenant->id, collect());
                if ($tenantLodges->isEmpty()) {
                    return null;
                }

                $setting = $settings->get($tenant->id);
                $lodge = $setting?->lodge_id
                    ? $tenantLodges->firstWhere('id', $setting->lodge_id)
                    : ($tenantLodges->count() === 1 ? $tenantLodges->first() : null);
                $key = $tenant->id.':'.$lodge?->id;
                $rate = $lodge ? $rates->get($key) : null;
                $imagePath = $setting?->hero_image_path ?: ($lodge ? $photos->get($key)?->image_path : null);
                $location = PublicWebsiteController::publicLocation($setting?->address ?: $lodge?->location);

                return (object) [
                    'slug' => $tenant->slug,
                    'tenant_id' => $tenant->id,
                    'name' => $tenant->name,
                    'initials' => Branding::initials($tenant->name),
                    'location' => $location,
                    'city' => $location ? trim(Str::afterLast($location, ',')) : null,
                    'region' => $tenant->region,
                    'is_demo' => (bool) $tenant->is_demo,
                    'tagline' => $setting?->hero_subtitle,
                    'public_policies' => $setting ? collect([
                        'booking' => [$setting->booking_policy_approved, $setting->booking_policy],
                        'cancellation' => [$setting->cancellation_policy_approved, $setting->cancellation_policy],
                        'payment' => [$setting->payment_policy_approved, $setting->payment_policy],
                        'privacy' => [$setting->privacy_policy_approved, $setting->privacy_policy],
                    ])->filter(fn (array $policy) => $policy[0] && filled($policy[1]))->keys()->all() : [],
                    'image_url' => $imagePath ? Storage::disk('public')->url($imagePath) : null,
                    'min_rate' => $rate ? (float) $rate->min_rate : null,
                    'currency' => $setting?->currency_code ?: ($tenant->currency ?: config('website.currency')),
                    'room_types' => $rate ? (int) $rate->type_count : 0,
                ];
            })->filter()->values();
        });
    }
}
