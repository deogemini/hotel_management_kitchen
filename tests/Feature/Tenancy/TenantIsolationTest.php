<?php

namespace Tests\Feature\Tenancy;

use App\Models\Booking;
use App\Models\Guest;
use App\Models\Lodge;
use App\Models\Role;
use App\Models\Room;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\MissingTenantContextException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Organization A owns hotels A1 and A2; organization B owns hotel B1.
 * Every hotel has a room "101", a guest and a booking.
 */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $orgA;

    private Tenant $orgB;

    private array $hotel = [];

    private array $booking = [];

    private array $room = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgA = Tenant::create(['name' => 'Organization A', 'slug' => 'org-a', 'status' => 'active']);
        $this->orgB = Tenant::create(['name' => 'Organization B', 'slug' => 'org-b', 'status' => 'active']);

        foreach (['A1' => $this->orgA, 'A2' => $this->orgA, 'B1' => $this->orgB] as $code => $tenant) {
            $this->inTenant($tenant, function () use ($code) {
                $this->hotel[$code] = Lodge::create(['name' => "Hotel {$code}"]);
                $this->room[$code] = Room::create([
                    'lodge_id' => $this->hotel[$code]->id,
                    'room_number' => '101',
                    'room_type' => 'Single',
                    'price_per_night' => 50000,
                    'status' => 'Available',
                ]);
                $guest = Guest::create(['full_name' => "Guest {$code}", 'phone_number' => '0700000000', 'lodge_id' => $this->hotel[$code]->id]);
                $this->booking[$code] = Booking::create([
                    'booking_number' => $code === 'A2' ? 'BK-0002' : 'BK-0001', // unique per organization
                    'lodge_id' => $this->hotel[$code]->id,
                    'guest_id' => $guest->id,
                    'room_id' => $this->room[$code]->id,
                    'room_type' => 'Single',
                    'check_in_date' => now()->addDays(3)->toDateString(),
                    'check_out_date' => now()->addDays(4)->toDateString(),
                    'number_of_nights' => 1,
                    'number_of_guests' => 1,
                    'status' => 'Confirmed',
                    'room_rate' => 50000,
                    'room_total' => 50000,
                    'deposit_amount' => 0,
                    'balance_amount' => 50000,
                ]);
            });
        }
    }

    public function test_identical_room_and_booking_numbers_exist_in_different_hotels_and_tenants(): void
    {
        $this->assertSame(3, Room::acrossTenants()->where('room_number', '101')->count());
        $this->assertSame(2, Booking::acrossTenants()->where('booking_number', 'BK-0001')->count());
    }

    public function test_queries_only_return_the_active_tenants_records(): void
    {
        $this->actAsTenant($this->orgA);
        $this->assertEqualsCanonicalizing(
            [$this->booking['A1']->id, $this->booking['A2']->id],
            Booking::pluck('id')->all()
        );
        $this->assertNull(Booking::find($this->booking['B1']->id));

        $this->actAsTenant($this->orgB);
        $this->assertSame([$this->booking['B1']->id], Booking::pluck('id')->all());
        $this->assertSame(1, Lodge::count());
    }

    public function test_queries_fail_closed_without_tenant_context(): void
    {
        $this->actAsTenant(null);

        $this->assertSame(0, Booking::count());
        $this->assertSame(0, Room::count());
        $this->assertSame(0, Lodge::count());

        $this->expectException(MissingTenantContextException::class);
        Room::create(['room_number' => '999', 'room_type' => 'Single', 'price_per_night' => 1, 'status' => 'Available']);
    }

    public function test_records_cannot_be_created_in_or_moved_to_another_tenant(): void
    {
        $this->actAsTenant($this->orgA);

        $room = $this->room['A1'];
        $room->tenant_id = $this->orgB->id;

        $this->expectException(MissingTenantContextException::class);
        $room->save();
    }

    public function test_organization_a_cannot_open_organization_b_records_by_id(): void
    {
        $this->actingAs($this->manager($this->orgA, 'A1'));

        $this->get(route('bookings.show', $this->booking['B1']->id))->assertNotFound();
        $this->get(route('rooms.edit', $this->room['B1']->id))->assertNotFound();
        $this->get(route('bookings.show', $this->booking['A2']->id))->assertOk();
    }

    public function test_organization_b_cannot_open_organization_a_records_by_id(): void
    {
        $this->actingAs($this->manager($this->orgB, 'B1'));

        $this->get(route('bookings.show', $this->booking['A1']->id))->assertNotFound();
        $this->delete(route('rooms.destroy', $this->room['A1']->id))->assertNotFound();
        $this->assertTrue(Room::acrossTenants()->whereKey($this->room['A1']->id)->exists());
    }

    public function test_booking_list_contains_only_the_tenants_bookings(): void
    {
        $this->actingAs($this->manager($this->orgB, 'B1'));

        $bookings = $this->get(route('bookings.index'))->assertOk()->viewData('bookings');

        $this->assertSame([$this->booking['B1']->id], $bookings->pluck('id')->all());
    }

    public function test_hotel_staff_only_see_their_own_hotel_inside_the_organization(): void
    {
        $this->actingAs($this->user($this->orgA, 'A1', 'cashier'));

        $bookings = $this->get(route('bookings.index'))->assertOk()->viewData('bookings');

        $this->assertSame([$this->booking['A1']->id], $bookings->pluck('id')->all());
    }

    public function test_validation_rejects_references_to_another_tenants_records(): void
    {
        $this->actingAs($this->manager($this->orgA, 'A1'));
        $guestA = $this->inTenant($this->orgA, fn () => Guest::first());

        $this->post(route('bookings.store'), [
            'guest_id' => $guestA->id,
            'room_id' => $this->room['B1']->id,
            'check_in_date' => now()->addDays(10)->toDateString(),
            'check_out_date' => now()->addDays(11)->toDateString(),
            'number_of_guests' => 1,
            'status' => 'Confirmed',
        ])->assertSessionHasErrors('room_id');

        $this->assertSame(1, Booking::acrossTenants()->where('room_id', $this->room['B1']->id)->count());
    }

    public function test_unique_validation_is_scoped_to_the_tenant(): void
    {
        // The same guest phone number is already registered in A1, A2 and B1:
        // a new tenant may register it, but not twice within itself.
        $orgC = Tenant::create(['name' => 'Organization C', 'slug' => 'org-c', 'status' => 'active']);
        $this->inTenant($orgC, fn () => Lodge::create(['name' => 'Hotel C1']));
        $this->actingAs($this->manager($orgC, null));

        $this->post(route('guests.store'), ['full_name' => 'New Guest', 'phone_number' => '0700000000'])
            ->assertSessionHasNoErrors();
        $this->post(route('guests.store'), ['full_name' => 'Duplicate', 'phone_number' => '0700000000'])
            ->assertSessionHasErrors('phone_number');
    }

    public function test_tenant_id_from_the_request_is_ignored(): void
    {
        $this->actingAs($this->manager($this->orgA, 'A1'));

        $this->post(route('guests.store'), [
            'full_name' => 'Spoofed Guest',
            'tenant_id' => $this->orgB->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame($this->orgA->id, Guest::acrossTenants()->where('full_name', 'Spoofed Guest')->value('tenant_id'));
    }

    public function test_roles_are_tenant_scoped(): void
    {
        $roleB = $this->inTenant($this->orgB, fn () => Role::create(['name' => 'cashier', 'display_name' => 'Cashier B']));
        $this->actingAs($this->manager($this->orgA, 'A1'));

        $this->put(route('roles.update', $roleB->id), ['display_name' => 'Hijacked'])->assertNotFound();
        $this->assertSame('Cashier B', $roleB->fresh()->display_name);
    }

    public function test_user_list_contains_only_the_tenants_users(): void
    {
        $outsider = $this->manager($this->orgB, 'B1');
        $this->actingAs($this->manager($this->orgA, 'A1'));

        $users = $this->get(route('users.index'))->assertOk()->viewData('users');

        $this->assertFalse($users->contains('id', $outsider->id));
        $this->assertTrue($users->every(fn (User $user) => $user->tenant_id === $this->orgA->id));
    }

    public function test_session_cannot_be_reused_on_another_tenants_subdomain(): void
    {
        config(['saas.central_domain' => 'hotelplatform.test']);
        $this->actingAs($this->manager($this->orgA, 'A1'));

        $this->get('http://org-b.hotelplatform.test/dashboard')->assertForbidden();
        $this->get('http://org-a.hotelplatform.test/dashboard')->assertOk();
    }

    public function test_login_on_a_tenant_subdomain_only_accepts_that_tenants_users(): void
    {
        config(['saas.central_domain' => 'hotelplatform.test']);
        $userA = $this->manager($this->orgA, 'A1');

        $this->post('http://org-b.hotelplatform.test/login', ['login' => $userA->email, 'password' => 'password'])
            ->assertSessionHasErrors('login');
        $this->assertGuest();

        $this->post('http://org-a.hotelplatform.test/login', ['login' => $userA->email, 'password' => 'password'])
            ->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($userA);
    }

    public function test_reserved_subdomains_do_not_resolve_to_a_tenant(): void
    {
        config(['saas.central_domain' => 'hotelplatform.test']);
        Tenant::create(['name' => 'Admin squatter', 'slug' => 'admin', 'status' => 'active']);

        $this->assertNull(app(\App\Support\Tenancy\TenantResolver::class)->fromHost('admin.hotelplatform.test'));
        $this->assertSame($this->orgA->id, app(\App\Support\Tenancy\TenantResolver::class)->fromHost('org-a.hotelplatform.test')?->id);
    }

    public function test_suspended_tenant_cannot_use_the_application(): void
    {
        $this->orgB->update(['status' => Tenant::STATUS_SUSPENDED]);
        $this->actingAs($this->manager($this->orgB, 'B1'));

        $this->get(route('dashboard'))->assertForbidden();
        $this->assertSame(1, Booking::acrossTenants()->where('tenant_id', $this->orgB->id)->count(), 'Suspension never deletes data.');
    }

    public function test_platform_staff_without_tenant_cannot_open_hotel_workspace(): void
    {
        $this->actAsTenant(null);
        $staff = User::factory()->create(['platform_role' => 'support_officer']);
        $this->assertNull($staff->tenant_id);

        $this->actingAs($staff)->get(route('dashboard'))->assertForbidden();
    }

    public function test_queued_jobs_run_in_the_dispatching_tenant(): void
    {
        $this->actAsTenant($this->orgB);
        RecordTenantJob::dispatch();
        $this->assertSame($this->orgB->id, RecordTenantJob::$seenTenantId);
        $this->assertSame(1, RecordTenantJob::$seenBookings);

        $this->actAsTenant(null);
        RecordTenantJob::dispatch();
        $this->assertNull(RecordTenantJob::$seenTenantId);
        $this->assertSame(0, RecordTenantJob::$seenBookings);
    }

    public function test_tenancy_verify_command_passes_and_detects_cross_tenant_links(): void
    {
        $this->assertSame(0, Artisan::call('tenancy:verify'));

        // Corrupt one relationship at the database level.
        \DB::table('bookings')->where('id', $this->booking['A1']->id)->update(['room_id' => $this->room['B1']->id]);

        $this->assertSame(1, Artisan::call('tenancy:verify'));
        $this->assertStringContainsString('bookings.room_id -> rooms: 1 mismatched rows', Artisan::output());
    }

    public function test_existing_records_belong_to_the_default_tenant(): void
    {
        $default = Tenant::where('slug', config('saas.default_tenant.slug'))->firstOrFail();

        $this->assertSame($default->id, Lodge::acrossTenants()->where('name', 'Lodge One')->value('tenant_id'));
        $this->assertSame('HARD ROCK LODGE', $this->inTenant($default, fn () => \App\Models\InvoiceSetting::details()['name']));
        $this->assertSame('Organization A', $this->inTenant($this->orgA, fn () => \App\Models\InvoiceSetting::details()['name']));
    }

    private function inTenant(Tenant $tenant, callable $callback): mixed
    {
        return app(TenantContext::class)->runAs($tenant, $callback);
    }

    private function manager(Tenant $tenant, ?string $hotel): User
    {
        return $this->user($tenant, $hotel, 'hotel_manager');
    }

    private function user(Tenant $tenant, ?string $hotel, string $role): User
    {
        return $this->inTenant($tenant, fn () => User::factory()->create([
            'role' => $role,
            'lodge_id' => $hotel ? $this->hotel[$hotel]->id : null,
        ]));
    }
}

class RecordTenantJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue;

    public static ?int $seenTenantId = null;

    public static int $seenBookings = 0;

    public function handle(TenantContext $context): void
    {
        self::$seenTenantId = $context->id();
        self::$seenBookings = Booking::count();
    }
}
