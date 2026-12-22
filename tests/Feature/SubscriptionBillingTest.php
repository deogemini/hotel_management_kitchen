<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePlatformAdmin;
use App\Models\Lodge;
use App\Models\Room;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\SubscriptionBilling;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * After the free trial a hotel must pay its plan by USSD push (Snippe) before
 * its staff can continue. No test talks to the real Snippe.
 */
class SubscriptionBillingTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_test';

    private Tenant $tenant;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.snippe.api_key' => 'snp_test', 'services.snippe.webhook_secret' => self::SECRET,
            'services.snippe.webhook_url' => 'https://hoteltanzania.example/webhooks/snippe']);

        $this->freezeSecond();
        $this->tenant = $this->hotel('Mikumi Gate', ['trial_ends_at' => now()->subHour()]);
        $this->owner = $this->user($this->tenant, 'Owner', 'asha@mikumi.example');
    }

    private function hotel(string $name, array $extra = []): Tenant
    {
        $tenant = Tenant::create(['name' => $name, 'slug' => str($name)->slug(), 'status' => 'trial', 'plan' => 'starter'] + $extra);
        app(TenantContext::class)->runAs($tenant, fn () => Lodge::create(['name' => $name, 'location' => 'Mikumi']));

        return $tenant;
    }

    private function user(?Tenant $tenant, string $role, string $email): User
    {
        $create = function () use ($tenant, $role, $email): User {
            $user = User::factory()->make(['name' => 'Asha Mohamed', 'email' => $email, 'role' => $role]);
            $user->forceFill(['tenant_id' => $tenant?->id])->save();

            return $user;
        };
        if ($tenant) {
            return app(TenantContext::class)->runAs($tenant, $create);
        }
        app(TenantContext::class)->forget();

        return $create();
    }

    private function fakeSnippe(string $status = 'pending', string $reference = 'ref-1', int $amount = 50000): void
    {
        Http::fake(['api.snippe.sh/*' => Http::response(['status' => 'success', 'code' => 201, 'data' => [
            'reference' => $reference, 'status' => $status, 'amount' => ['value' => $amount, 'currency' => 'TZS'],
        ]], 201)]);
    }

    /** Every real request loads the hotel afresh; don't reuse the one cached on the user. */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        auth()->user()?->unsetRelation('tenant');

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    private function pay(array $data = []): TestResponse
    {
        return $this->actingAs($this->owner)->post(route('billing.pay'), $data + ['plan' => 'starter', 'months' => 1, 'phone' => '0712 345 678']);
    }

    private function webhook(string $type, array $data, ?string $signature = null): TestResponse
    {
        $body = json_encode(['id' => 'evt_1', 'type' => $type, 'data' => $data]);
        $time = (string) now()->timestamp;

        return $this->call('POST', '/webhooks/snippe', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_WEBHOOK_TIMESTAMP' => $time,
            'HTTP_X_WEBHOOK_SIGNATURE' => $signature ?? hash_hmac('sha256', $time.'.'.$body, self::SECRET),
        ], $body);
    }

    private function completed(array $extra = []): array
    {
        return $extra + ['reference' => 'ref-1', 'external_reference' => 'SEL1', 'amount' => ['value' => 50000, 'currency' => 'TZS'], 'channel' => ['provider' => 'mpesa']];
    }

    public function test_staff_are_asked_to_pay_when_the_trial_has_ended(): void
    {
        $this->actingAs($this->owner)->get(route('dashboard'))->assertRedirect(route('billing.show'));
        $this->get(route('rooms.index'))->assertRedirect(route('billing.show'));
        $this->getJson(route('kitchen-orders.notifications'))->assertStatus(402);
        $this->get(route('billing.show'))->assertOk()->assertSee('Your free trial has ended')->assertSee('Send payment request to my phone')->assertDontSee('← Dashboard');

        // A cashier sees who must pay, but can't pay.
        $cashier = $this->user($this->tenant, 'cashier', 'cashier@mikumi.example');
        $this->actingAs($cashier)->get(route('billing.show'))->assertOk()->assertSee('Ask your manager')->assertDontSee('Send payment request');
        $this->post(route('billing.pay'), ['plan' => 'starter', 'months' => 1, 'phone' => '0712345678'])->assertForbidden();
    }

    public function test_running_trials_unbilled_hotels_and_a_missing_api_key_never_lock_anyone(): void
    {
        $this->tenant->update(['trial_ends_at' => now()->addDays(3)]);
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertSee('Pay now by mobile money');

        $this->tenant->update(['trial_ends_at' => null, 'status' => 'active']); // from before the SaaS conversion
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Pay now by mobile money');

        $this->tenant->update(['trial_ends_at' => now()->subDay()]);
        config(['services.snippe.api_key' => null]);
        $this->get(route('dashboard'))->assertOk();
        $this->get(route('billing.show'))->assertOk()->assertSee('Online payment is not open yet');
        $this->pay()->assertStatus(503);
    }

    public function test_paying_sends_a_ussd_push_and_the_signed_webhook_opens_the_system(): void
    {
        $this->fakeSnippe();
        $this->pay(['months' => 3, 'amount' => 1])->assertRedirect(route('billing.show'));

        $payment = SubscriptionPayment::sole();
        $this->assertSame([150000, '255712345678', 'pending', 'ref-1'], [$payment->amount, $payment->phone, $payment->status, $payment->provider_reference]);
        Http::assertSent(fn (ClientRequest $r) => $r->method() === 'POST' && $r->url() === 'https://api.snippe.sh/v1/payments'
            && $r->hasHeader('Authorization', 'Bearer snp_test') && strlen($r->header('Idempotency-Key')[0]) <= 30
            && $r['payment_type'] === 'mobile' && $r['details'] === ['amount' => 150000, 'currency' => 'TZS']
            && $r['phone_number'] === '255712345678' && $r['customer']['firstname'] === 'Asha' && $r['customer']['lastname'] === 'Mohamed'
            && $r['webhook_url'] === 'https://hoteltanzania.example/webhooks/snippe' && $r['metadata']['payment_id'] === $payment->uuid);
        $this->get(route('dashboard'))->assertRedirect(route('billing.show')); // asking isn't paying

        $data = $this->completed(['amount' => ['value' => 150000, 'currency' => 'TZS']]);
        $this->webhook('payment.completed', $data)->assertOk();
        $this->webhook('payment.completed', $data)->assertOk(); // Snippe may repeat events

        $this->tenant->refresh();
        $this->assertSame('active', $this->tenant->status);
        $this->assertTrue($this->tenant->subscription_ends_at->equalTo(now()->addMonthsNoOverflow(3)), 'credited exactly once');
        $this->assertSame(['completed', 'SEL1', 'mpesa'], [$payment->refresh()->status, $payment->receipt, $payment->channel]);
        $this->get(route('dashboard'))->assertOk();

        $this->travel(4)->months();
        $this->get(route('dashboard'))->assertRedirect(route('billing.show'));
        $this->fakeSnippe();
        $this->get(route('billing.show'))->assertSee('Your subscription has ended');
    }

    public function test_forged_unsigned_or_wrong_amount_webhooks_credit_nothing(): void
    {
        $this->fakeSnippe();
        $this->pay();

        $this->webhook('payment.completed', $this->completed(), 'bad')->assertStatus(400);
        $this->webhook('payment.completed', $this->completed(['amount' => ['value' => 500, 'currency' => 'TZS']]))->assertOk();
        $this->webhook('payment.completed', $this->completed(['reference' => 'unknown']))->assertOk();
        config(['services.snippe.webhook_secret' => null]);
        $this->webhook('payment.completed', $this->completed(), hash_hmac('sha256', 'x', ''))->assertStatus(400);

        $this->assertSame('pending', SubscriptionPayment::sole()->status);
        $this->assertNull($this->tenant->refresh()->subscription_ends_at);
    }

    public function test_status_check_completes_a_payment_when_the_webhook_never_arrives(): void
    {
        $this->fakeSnippe();
        $this->pay();
        $payment = SubscriptionPayment::sole();
        Http::swap(new \Illuminate\Http\Client\Factory);
        $this->fakeSnippe('completed');

        $this->getJson(route('billing.status', $payment->uuid))->assertOk()->assertJson(['status' => 'completed']);
        $this->assertSame('active', $this->tenant->refresh()->status);
    }

    public function test_sync_command_checks_pending_payments(): void
    {
        $this->fakeSnippe();
        $this->pay();
        Http::swap(new \Illuminate\Http\Client\Factory);
        $this->fakeSnippe('completed');

        $this->artisan('billing:sync')->assertSuccessful();
        $this->assertSame('completed', SubscriptionPayment::sole()->status);
    }

    public function test_failed_requests_keep_the_hotel_locked_and_allow_a_retry(): void
    {
        Http::fake(['*' => Http::response(['status' => 'error', 'error_code' => 'PAY_001', 'message' => 'secret detail'], 500)]);
        $this->pay()->assertSessionHasErrors('phone');
        $this->get(route('billing.show'))->assertOk()->assertDontSee('secret detail');
        $this->assertSame('failed', SubscriptionPayment::sole()->status);

        Http::swap(new \Illuminate\Http\Client\Factory);
        $this->fakeSnippe();
        $this->pay()->assertSessionHasNoErrors();
        $this->pay()->assertSessionHasErrors('phone'); // double click: no second prompt
        $this->assertSame(1, SubscriptionPayment::where('status', 'pending')->count());

        $this->webhook('payment.failed', ['reference' => 'ref-1', 'failure_reason' => 'Transaction declined by user'])->assertOk();
        $this->get(route('billing.show'))->assertSee('Transaction declined by user');
        $this->get(route('dashboard'))->assertRedirect(route('billing.show'));
    }

    public function test_validation_plan_limits_and_phone_formats(): void
    {
        $this->pay(['phone' => '12345'])->assertSessionHasErrors('phone');
        $this->pay(['plan' => 'free'])->assertSessionHasErrors('plan');
        $this->pay(['months' => 2])->assertSessionHasErrors('months');

        app(TenantContext::class)->runAs($this->tenant, function (): void {
            foreach (range(1, 16) as $n) {
                Room::create(['lodge_id' => Lodge::value('id'), 'room_number' => (string) $n, 'room_type' => 'Standard', 'price_per_night' => 1, 'status' => 'Available']);
            }
        });
        $this->pay()->assertSessionHasErrors(['plan' => 'This plan allows 15 rooms; you have 16.']);
        $this->assertSame(0, SubscriptionPayment::count());

        foreach (['0712345678', '+255 712 345 678', '255712345678', '712345678'] as $phone) {
            $this->assertSame('255712345678', SubscriptionBilling::normalizePhone($phone));
        }
        $this->assertNull(SubscriptionBilling::normalizePhone('0222 123 456'));
    }

    public function test_paying_early_keeps_remaining_days_and_the_plan_is_fixed_while_paid(): void
    {
        $this->tenant->update(['trial_ends_at' => now()->addDays(5)]);
        $this->fakeSnippe();
        $this->pay();
        $this->webhook('payment.completed', $this->completed());
        $this->assertTrue($this->tenant->refresh()->subscription_ends_at->equalTo(now()->addDays(5)->addMonthNoOverflow()));

        $this->travel(2)->minutes();
        $this->pay(['plan' => 'enterprise'])->assertSessionHasErrors('plan');
    }

    public function test_hotels_cannot_see_each_others_payments_and_suspension_survives_payment(): void
    {
        $this->fakeSnippe();
        $this->pay();
        $payment = SubscriptionPayment::sole();

        $other = $this->user($this->hotel('Other Hotel', ['trial_ends_at' => now()->subDay()]), 'Owner', 'other@example.com');
        $this->actingAs($other)->getJson(route('billing.status', $payment->uuid))->assertNotFound();
        $this->post(route('billing.resend', $payment->uuid))->assertNotFound();
        $this->get(route('billing.show'))->assertOk()->assertDontSee('255712345678');

        $this->tenant->update(['status' => 'suspended']);
        $this->webhook('payment.completed', $this->completed())->assertOk();
        $this->assertSame('suspended', $this->tenant->refresh()->status);
        $this->assertNotNull($this->tenant->subscription_ends_at);
    }

    public function test_unpaid_hotel_is_unlisted_and_takes_no_online_requests(): void
    {
        $this->get(route('platform.hotels'))->assertDontSee('Mikumi Gate');
        $this->get(route('public.booking', ['hotel' => 'mikumi-gate']))->assertOk()->assertSee('not taking online requests');
        $this->post(route('public.contact.submit', ['hotel' => 'mikumi-gate']), ['name' => 'A', 'email' => 'a@example.com', 'message' => 'Hi'])->assertSessionHasErrors('message');

        $this->tenant->update(['trial_ends_at' => now()->addDay()]);
        $this->get(route('platform.hotels'))->assertSee('Mikumi Gate');
    }

    public function test_super_admin_sees_payments_and_can_give_free_days(): void
    {
        $this->fakeSnippe();
        $this->pay();
        $this->webhook('payment.completed', $this->completed());
        $this->tenant->update(['subscription_ends_at' => now()->subDay()]);

        $admin = $this->user(null, 'platform', 'root@example.com');
        $admin->forceFill(['platform_role' => EnsurePlatformAdmin::ROLE])->save();
        app(TenantContext::class)->forget();
        $this->actingAs($admin)->get(route('platform.admin.payments'))->assertOk()->assertSee('Mikumi Gate')->assertSee('50,000')->assertSee('SEL1');
        $this->get(route('platform.admin.index', ['status' => 'all']))->assertOk()->assertSee('Payment due');
        $this->get(route('platform.admin.hotels.edit', $this->tenant))->assertOk()->assertSee('Subscription payments');
        $this->put(route('platform.admin.hotels.update', $this->tenant), ['name' => 'Mikumi Gate', 'trial_ends_at' => now()->addDays(10)->toDateString()])->assertSessionHasNoErrors();
        $this->assertFalse($this->tenant->refresh()->mustPay());

        $this->actingAs($this->owner)->get(route('platform.admin.payments'))->assertForbidden();
    }

    public function test_reminders_are_sent_once_before_the_end(): void
    {
        $this->tenant->update(['email' => 'info@mikumi.example', 'trial_ends_at' => now()->addDays(3)]);
        $this->artisan('billing:remind')->expectsOutputToContain('Sent 1 reminders')->assertSuccessful();
        $this->artisan('billing:remind')->expectsOutputToContain('Sent 0 reminders')->assertSuccessful();
        $this->tenant->update(['trial_ends_at' => now()->addDays(5)]);
        $this->artisan('billing:remind')->expectsOutputToContain('Sent 0 reminders')->assertSuccessful();
    }
}
