<?php

namespace App\Http\Controllers;

use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Services\Billing\SnippeClient;
use App\Services\Billing\SubscriptionBilling;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The hotel's subscription page. The only hotel page that stays open when
 * the free trial or paid period has ended.
 */
class BillingController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly SubscriptionBilling $billing,
    ) {}

    public function show(Request $request): View
    {
        $tenant = $this->tenant();
        $canPay = self::canPay($request);
        $pending = null;

        if ($canPay) {
            // Catches a payment whose webhook never arrived.
            $pending = $this->payments($tenant)->where('status', SubscriptionPayment::PENDING)
                ->where('created_at', '>', now()->subHours(4))->latest('id')->first();
            if ($pending) {
                $pending = $this->billing->refresh($pending);
                $tenant->refresh();
                $pending = $pending->status === SubscriptionPayment::PENDING ? $pending : null;
            }
        }

        $usage = $this->billing->usage($tenant);
        $plans = collect(config('saas.plans', []))
            ->map(fn (array $plan, string $key) => $plan + ['problem' => $this->billing->planProblem($tenant, $key, $usage)]);
        $selected = $tenant->plan && ($plans[$tenant->plan]['problem'] ?? 'x') === null
            ? $tenant->plan
            : $plans->search(fn (array $plan) => $plan['problem'] === null);

        return view('billing.show', [
            'tenant' => $tenant,
            'plans' => $plans,
            'selected' => $selected,
            'pending' => $pending,
            'canPay' => $canPay,
            'configured' => SnippeClient::configured(),
            'payments' => $canPay ? $this->payments($tenant)->latest('id')->limit(12)->get() : collect(),
        ]);
    }

    public function pay(Request $request): RedirectResponse
    {
        abort_unless(self::canPay($request), 403, 'Only the hotel owner or manager can pay for the subscription.');
        abort_unless(SnippeClient::configured(), 503, 'Online payment is not available yet.');
        $tenant = $this->tenant();

        $data = $request->validate([
            'plan' => ['required', Rule::in(array_keys(config('saas.plans', [])))],
            'months' => ['required', 'integer', Rule::in(SubscriptionBilling::MONTHS)],
            'phone' => ['required', 'string', 'max:30'],
        ]);
        $phone = SubscriptionBilling::normalizePhone($data['phone']);
        if (! $phone) {
            throw ValidationException::withMessages(['phone' => 'Enter a Tanzanian mobile number, for example 0712 345 678.']);
        }
        if ($problem = $this->billing->planProblem($tenant, $data['plan'])) {
            throw ValidationException::withMessages(['plan' => $problem]);
        }

        $payment = $this->billing->start($tenant, $request->user(), $data['plan'], (int) $data['months'], $phone);
        if ($payment->status === SubscriptionPayment::FAILED) {
            throw ValidationException::withMessages(['phone' => 'We could not send the payment request. Please try again in a few minutes. If a prompt still appears on your phone, don’t approve it as well.']);
        }

        return redirect()->route('billing.show');
    }

    public function status(Request $request, string $payment): JsonResponse
    {
        abort_unless(self::canPay($request), 403);
        $payment = $this->billing->refresh($this->payments($this->tenant())->where('uuid', $payment)->firstOrFail());

        return response()->json([
            'status' => $payment->status,
            'reason' => $payment->failure_reason,
        ]);
    }

    public function resend(Request $request, string $payment): RedirectResponse
    {
        abort_unless(self::canPay($request), 403);
        $sent = $this->billing->resend($this->payments($this->tenant())->where('uuid', $payment)->firstOrFail());

        return redirect()->route('billing.show')->with(
            $sent ? 'success' : 'warning',
            $sent ? 'Payment prompt sent again. Check your phone.' : 'The prompt could not be sent again. Try a new payment below.',
        );
    }

    public static function canPay(Request $request): bool
    {
        return $request->user()->hasRole('hotel_manager'); // Owner inherits every role
    }

    private function payments(Tenant $tenant)
    {
        return SubscriptionPayment::where('tenant_id', $tenant->id);
    }

    private function tenant(): Tenant
    {
        return $this->context->tenant();
    }
}
