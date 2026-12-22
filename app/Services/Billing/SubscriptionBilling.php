<?php

namespace App\Services\Billing;

use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AuditService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Hotels pay the platform for their plan by USSD push.
 *
 * A subscription is extended only when Snippe itself reports the payment as
 * completed (signed webhook or status check) for the exact amount asked.
 */
class SubscriptionBilling
{
    public const MONTHS = [1, 3, 6, 12];

    public function __construct(
        private readonly SnippeClient $snippe,
        private readonly TenantContext $context,
    ) {}

    /** 0712 345 678, +255712345678, 255712... => 255712345678; null when not a Tanzanian mobile number. */
    public static function normalizePhone(string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        $digits = match (true) {
            str_starts_with($digits, '255') => $digits,
            str_starts_with($digits, '0') => '255'.substr($digits, 1),
            strlen($digits) === 9 => '255'.$digits,
            default => $digits,
        };

        return preg_match('/^255[67]\d{8}$/', $digits) ? $digits : null;
    }

    /** What the hotel already has, to compare with each plan's limits. */
    public function usage(Tenant $tenant): array
    {
        return [
            'hotels' => DB::table('lodges')->where('tenant_id', $tenant->id)->count(),
            'rooms' => DB::table('rooms')->where('tenant_id', $tenant->id)->count(),
            'users' => DB::table('users')->where('tenant_id', $tenant->id)->count(),
        ];
    }

    /** Why this hotel can't pick the plan, or null when it can. */
    public function planProblem(Tenant $tenant, string $plan, ?array $usage = null): ?string
    {
        // A cheaper period already paid for must not turn into a bigger plan.
        if ($tenant->hasPaidTime() && $tenant->plan && $tenant->plan !== $plan) {
            return 'You can change plan when your paid period ends on '.$tenant->localDate($tenant->subscription_ends_at).'.';
        }

        $usage ??= $this->usage($tenant);
        foreach (['hotels', 'rooms', 'users'] as $item) {
            $limit = config("saas.plans.{$plan}.{$item}");
            if ($limit !== null && $usage[$item] > $limit) {
                return "This plan allows {$limit} {$item}; you have {$usage[$item]}.";
            }
        }

        return null;
    }

    public function start(Tenant $tenant, User $user, string $plan, int $months, string $phone): SubscriptionPayment
    {
        // The amount always comes from our price list, never from the browser.
        $amount = (int) config("saas.plans.{$plan}.price") * $months;

        // Serialises double clicks: two prompts for one intention would charge twice.
        $payment = DB::transaction(function () use ($tenant, $user, $plan, $months, $phone, $amount) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->first();
            $recent = SubscriptionPayment::where('tenant_id', $tenant->id)
                ->where('status', SubscriptionPayment::PENDING)
                ->where('created_at', '>', now()->subMinute())->exists();
            if ($recent) {
                throw ValidationException::withMessages(['phone' => 'A payment request was just sent. Check your phone, or wait a minute before sending another.']);
            }

            return SubscriptionPayment::create([
                'tenant_id' => $tenant->id, 'user_id' => $user->id, 'plan' => $plan, 'months' => $months,
                'amount' => $amount, 'currency' => 'TZS', 'phone' => $phone, 'status' => SubscriptionPayment::PENDING,
            ]);
        });

        $name = trim($user->name) ?: $tenant->name;
        $payload = [
            'details' => ['amount' => $amount, 'currency' => 'TZS'],
            'phone_number' => $phone,
            'customer' => [
                'firstname' => Str::before($name, ' '),
                'lastname' => str_contains($name, ' ') ? Str::after($name, ' ') : $tenant->name,
                'email' => $user->email,
            ],
            'metadata' => ['payment_id' => $payment->uuid],
        ];
        $webhook = config('services.snippe.webhook_url') ?: route('webhooks.snippe');
        if (str_starts_with($webhook, 'https://')) {
            $payload['webhook_url'] = $webhook;
        }

        try {
            $data = $this->snippe->createMobilePayment($payload, $payment->idempotencyKey());
            $payment->update(['provider_reference' => $data['reference'] ?? null]);
            if (! $payment->provider_reference) {
                throw new SnippeException('Snippe returned no payment reference.');
            }
            AuditService::log('subscription.payment.requested', $payment, ['plan' => $plan, 'months' => $months, 'amount' => $amount]);
        } catch (SnippeException $e) {
            Log::error('Subscription payment request failed.', ['payment' => $payment->uuid, 'tenant_id' => $tenant->id, 'error' => $e->getMessage()]);
            // A later webhook can still complete this payment through its metadata.
            $payment->update(['status' => SubscriptionPayment::FAILED, 'failure_reason' => 'The payment request could not be sent.']);
        }

        return $payment;
    }

    public function resend(SubscriptionPayment $payment): bool
    {
        if ($payment->status !== SubscriptionPayment::PENDING || ! $payment->provider_reference) {
            return false;
        }

        try {
            $this->snippe->push($payment->provider_reference);

            return true;
        } catch (SnippeException $e) {
            Log::warning('USSD push not resent.', ['payment' => $payment->uuid, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /** Asks Snippe for a pending payment's status, at most every 15 seconds each (API limit: 60/min). */
    public function refresh(SubscriptionPayment $payment, bool $force = false): SubscriptionPayment
    {
        if ($payment->status === SubscriptionPayment::COMPLETED || ! $payment->provider_reference || ! SnippeClient::configured()) {
            return $payment;
        }
        if (! $force && ! Cache::add('snippe-status-'.$payment->id, 1, 15)) {
            return $payment;
        }

        try {
            return $this->apply($payment, $this->snippe->payment($payment->provider_reference));
        } catch (SnippeException $e) {
            Log::warning('Payment status check failed.', ['payment' => $payment->uuid, 'error' => $e->getMessage()]);

            return $payment;
        }
    }

    /** Finds the payment a verified webhook is about. */
    public function find(array $data): ?SubscriptionPayment
    {
        $payment = filled($data['reference'] ?? null)
            ? SubscriptionPayment::where('provider_reference', (string) $data['reference'])->first()
            : null;
        $uuid = $data['metadata']['payment_id'] ?? null;

        return $payment ?? (is_string($uuid) ? SubscriptionPayment::where('uuid', $uuid)->first() : null);
    }

    /** Applies a status reported by Snippe. Safe to call repeatedly with the same data. */
    public function apply(SubscriptionPayment $payment, array $data): SubscriptionPayment
    {
        return DB::transaction(function () use ($payment, $data): SubscriptionPayment {
            // Same order as start(): tenant first, so the two can't deadlock.
            $tenant = Tenant::whereKey($payment->tenant_id)->lockForUpdate()->firstOrFail();
            $payment = SubscriptionPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $status = $data['status'] ?? null;

            if ($payment->status === SubscriptionPayment::COMPLETED) {
                return $payment; // duplicate webhook: a payment is credited once
            }

            if ($status === SubscriptionPayment::COMPLETED) {
                $paid = (int) ($data['amount']['value'] ?? 0);
                $currency = $data['amount']['currency'] ?? null;
                if ($paid !== $payment->amount || $currency !== $payment->currency) {
                    Log::critical('Subscription payment amount mismatch; not credited.', ['payment' => $payment->uuid, 'expected' => $payment->amount, 'paid' => $paid, 'currency' => $currency]);

                    return $payment;
                }

                $this->credit($payment, $tenant, $data);
            } elseif (in_array($status, [SubscriptionPayment::FAILED, SubscriptionPayment::EXPIRED, SubscriptionPayment::VOIDED], true)) {
                $payment->update([
                    'status' => $status,
                    'failure_reason' => Str::limit((string) ($data['failure_reason'] ?? ''), 250, '') ?: null,
                ]);
            }

            return $payment;
        });
    }

    private function credit(SubscriptionPayment $payment, Tenant $tenant, array $data): void
    {
        // Paying early never loses days: the new period starts when the current one ends.
        $current = $tenant->accessEndsAt();
        $start = $current && $current->isFuture() ? $current->copy() : now();
        $end = $start->copy()->addMonthsNoOverflow($payment->months);

        $payment->update([
            'status' => SubscriptionPayment::COMPLETED,
            'provider_reference' => $payment->provider_reference ?? ($data['reference'] ?? null),
            'receipt' => $data['external_reference'] ?? null,
            'channel' => $data['channel']['provider'] ?? null,
            'failure_reason' => null,
            'period_start' => $start,
            'period_end' => $end,
            'completed_at' => now(),
        ]);

        $changes = ['subscription_ends_at' => $end, 'plan' => $payment->plan];
        // A hotel the super admin suspended stays suspended even if it pays.
        if ($tenant->isOperational()) {
            $changes['status'] = Tenant::STATUS_ACTIVE;
        }
        $tenant->update($changes);

        $this->context->runAs($tenant, fn () => AuditService::log('subscription.payment.completed', $payment, [
            'plan' => $payment->plan, 'months' => $payment->months, 'amount' => $payment->amount, 'paid_until' => $end->toDateString(),
        ]));
    }
}
