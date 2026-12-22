<?php

namespace App\Http\Controllers;

use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AuditService;
use App\Services\Billing\SnippeClient;
use App\Services\HotelOnboarding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Platform super-admin area: hotel registration requests and every hotel
 * organization's details and status. Reads other organizations' data only
 * through explicit, unscoped queries on platform tables.
 */
class PlatformAdminController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['all', ...self::statuses()])],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $status = $filters['status'] ?? (Tenant::where('status', Tenant::STATUS_PENDING)->exists() ? Tenant::STATUS_PENDING : 'all');

        $tenants = Tenant::query()
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($filters['q'] ?? null, fn ($query, $q) => $query->where(fn ($query) => $query
                ->where('name', 'like', "%{$q}%")->orWhere('region', 'like', "%{$q}%")
                ->orWhere('email', 'like', "%{$q}%")->orWhere('slug', 'like', "%{$q}%")))
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [Tenant::STATUS_PENDING])
            ->orderBy('is_demo')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $ids = $tenants->pluck('id');
        $counts = [
            'rooms' => DB::table('rooms')->whereIn('tenant_id', $ids)->groupBy('tenant_id')->pluck(DB::raw('COUNT(*)'), 'tenant_id'),
            'users' => DB::table('users')->whereIn('tenant_id', $ids)->groupBy('tenant_id')->pluck(DB::raw('COUNT(*)'), 'tenant_id'),
        ];

        return view('platform.admin.index', [
            'tenants' => $tenants,
            'counts' => $counts,
            'status' => $status,
            'q' => $filters['q'] ?? '',
            'statusCounts' => Tenant::query()->groupBy('status')->pluck(DB::raw('COUNT(*)'), 'status'),
            'total' => Tenant::count(),
        ]);
    }

    public function edit(Tenant $tenant): View
    {
        return view('platform.admin.edit', [
            'tenant' => $tenant,
            'users' => User::acrossTenants()->where('tenant_id', $tenant->id)->orderBy('id')->get(['id', 'name', 'email', 'phone', 'role', 'created_at']),
            'lodges' => DB::table('lodges')->where('tenant_id', $tenant->id)->orderBy('id')->get(['name', 'location']),
            'roomCount' => DB::table('rooms')->where('tenant_id', $tenant->id)->count(),
            'plans' => config('saas.plans', []),
            'regions' => config('saas.regions', []),
            'payments' => $tenant->subscriptionPayments()->latest('id')->limit(10)->get(),
        ]);
    }

    public function payments(): View
    {
        $completed = SubscriptionPayment::where('status', SubscriptionPayment::COMPLETED);

        return view('platform.admin.payments', [
            'payments' => SubscriptionPayment::with('tenant')->latest('id')->paginate(25),
            'total' => (clone $completed)->sum('amount'),
            'monthTotal' => (clone $completed)->where('completed_at', '>=', now('Africa/Dar_es_Salaam')->startOfMonth()->utc())->sum('amount'),
            'configured' => SnippeClient::configured(),
        ]);
    }

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        $regions = array_values(array_unique([...config('saas.regions', []), ...array_filter([$tenant->region])]));

        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'region' => ['nullable', Rule::in($regions)],
            'address' => ['nullable', 'string', 'max:255'],
            'plan' => ['nullable', Rule::in(array_keys(config('saas.plans', [])))],
            'trial_ends_at' => ['nullable', 'date'],
            'review_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $tenant->fill($data);
        $changes = $tenant->getDirty();
        $tenant->save();
        AuditService::log('platform.tenant.updated', $tenant, $changes);

        return redirect()->route('platform.admin.hotels.edit', $tenant)->with('success', 'Hotel details saved.');
    }

    public function approve(Request $request, Tenant $tenant, HotelOnboarding $onboarding): RedirectResponse
    {
        abort_unless(in_array($tenant->status, [Tenant::STATUS_PENDING, Tenant::STATUS_CANCELLED], true), 422, 'Only pending or rejected hotels can be approved.');
        $onboarding->approve($tenant, $this->note($request));

        return back()->with('success', "{$tenant->name} approved. Its {$this->trialDays()}-day trial has started.");
    }

    public function reject(Request $request, Tenant $tenant, HotelOnboarding $onboarding): RedirectResponse
    {
        abort_unless($tenant->status === Tenant::STATUS_PENDING, 422, 'Only pending registrations can be rejected.');
        $onboarding->reject($tenant, $this->note($request));

        return back()->with('success', "{$tenant->name} rejected. Its data is kept.");
    }

    public function suspend(Request $request, Tenant $tenant, HotelOnboarding $onboarding): RedirectResponse
    {
        abort_unless($tenant->isOperational(), 422, 'Only operating hotels can be suspended.');
        $onboarding->suspend($tenant, $this->note($request));

        return back()->with('success', "{$tenant->name} suspended. Its staff can't sign in and it is hidden from the website; no data was deleted.");
    }

    public function reactivate(Tenant $tenant, HotelOnboarding $onboarding): RedirectResponse
    {
        abort_unless(in_array($tenant->status, [Tenant::STATUS_SUSPENDED, Tenant::STATUS_CANCELLED], true), 422, 'This hotel is not suspended.');
        $onboarding->reactivate($tenant);

        return back()->with('success', "{$tenant->name} is active again.");
    }

    public static function statuses(): array
    {
        return [Tenant::STATUS_PENDING, Tenant::STATUS_TRIAL, Tenant::STATUS_ACTIVE, Tenant::STATUS_PAST_DUE, Tenant::STATUS_SUSPENDED, Tenant::STATUS_CANCELLED];
    }

    private function note(Request $request): ?string
    {
        return $request->validate(['note' => ['nullable', 'string', 'max:2000']])['note'] ?? null;
    }

    private function trialDays(): int
    {
        return (int) config('saas.trial_days', 14);
    }
}
