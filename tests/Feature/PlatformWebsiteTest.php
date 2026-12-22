<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Lodge;
use App\Models\Room;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebsiteEnquiry;
use App\Models\WebsiteSetting;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The HOTEL TANZANIA platform site lists every operational hotel
 * organization; each hotel's pages under /hotels/{slug} show and accept only
 * that hotel's data.
 */
class PlatformWebsiteTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $safari;

    private Tenant $coast;

    private Tenant $closed;

    protected function setUp(): void
    {
        parent::setUp();

        $this->safari = $this->hotel('Safari Lodge', 'safari-lodge', 'Arusha', 'Deluxe', 120000, 'bookings@safari.example');
        $this->coast = $this->hotel('Coast Hotel', 'coast-hotel', 'Dar es Salaam', 'Ocean Suite', 250000, 'hello@coast.example');
        $this->closed = $this->hotel('Closed Inn', 'closed-inn', 'Mwanza', 'Standard', 40000, 'info@closed.example');
        $this->closed->update(['status' => Tenant::STATUS_SUSPENDED]);
    }

    public function test_platform_home_is_branded_and_lists_operational_hotels_only(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('HOTEL TANZANIA')
            ->assertSee('Safari Lodge')
            ->assertSee('Coast Hotel')
            ->assertSee('120,000')
            ->assertDontSee('Closed Inn')
            ->assertDontSee('Hard Rock')
            // only public details: no private contact e-mails on the directory
            ->assertDontSee('bookings@safari.example');
    }

    public function test_hotel_directory_search_matches_name_and_location(): void
    {
        $this->get(route('platform.hotels', ['q' => 'arusha']))->assertOk()
            ->assertSee('Safari Lodge')->assertDontSee('Coast Hotel');

        $this->get(route('platform.hotels', ['q' => 'coast']))->assertOk()
            ->assertSee('Coast Hotel')->assertDontSee('Safari Lodge');

        $this->get(route('platform.hotels', ['q' => 'Closed']))->assertOk()
            ->assertSee('No hotels found');
    }

    public function test_hotel_pages_show_only_that_hotels_rooms_and_details(): void
    {
        $this->get(route('public.rooms', ['hotel' => 'safari-lodge']))->assertOk()
            ->assertSee('Safari Lodge')->assertSee('Deluxe')->assertSee('HOTEL TANZANIA')
            ->assertDontSee('Ocean Suite');

        $this->get(route('public.contact', ['hotel' => 'coast-hotel']))->assertOk()
            ->assertSee('hello@coast.example')->assertDontSee('bookings@safari.example');
    }

    public function test_unknown_and_suspended_hotels_are_not_served(): void
    {
        $this->get('/hotels/no-such-hotel')->assertNotFound();
        $this->get(route('public.home', ['hotel' => 'closed-inn']))->assertNotFound();
        $this->get(route('public.booking', ['hotel' => 'closed-inn']))->assertNotFound();
    }

    public function test_booking_request_is_stored_for_the_hotel_it_was_made_at(): void
    {
        $checkIn = CarbonImmutable::today('Africa/Dar_es_Salaam')->addDays(3);

        $response = $this->post(route('public.booking.submit', ['hotel' => 'coast-hotel']), [
            'submission_token' => (string) Str::uuid(),
            'room_type' => 'Ocean Suite',
            'check_in_date' => $checkIn->toDateString(),
            'check_out_date' => $checkIn->addDays(2)->toDateString(),
            'number_of_adults' => 2,
            'number_of_children' => 0,
            'name' => 'Asha Juma',
            'email' => 'asha@example.com',
            'phone' => '0712000000',
            'website' => '',
        ]);

        $booking = Booking::acrossTenants()->sole();
        $coastLodge = Lodge::acrossTenants()->where('tenant_id', $this->coast->id)->sole();

        $response->assertRedirect(route('public.confirmation', [
            'hotel' => 'coast-hotel',
            'bookingNumber' => $booking->booking_number,
            'token' => $booking->public_confirmation_token,
        ]));
        $this->assertSame($this->coast->id, $booking->tenant_id);
        $this->assertSame($coastLodge->id, $booking->lodge_id);
        $this->assertSame(500000.0, (float) $booking->room_total);

        // The confirmation link only works under the hotel that owns it.
        $this->get(route('public.confirmation', ['hotel' => 'coast-hotel', 'bookingNumber' => $booking->booking_number, 'token' => $booking->public_confirmation_token]))
            ->assertOk()->assertSee('Asha');
        $this->get(route('public.confirmation', ['hotel' => 'safari-lodge', 'bookingNumber' => $booking->booking_number, 'token' => $booking->public_confirmation_token]))
            ->assertNotFound();
    }

    public function test_a_room_type_from_another_hotel_cannot_be_booked(): void
    {
        $checkIn = CarbonImmutable::today('Africa/Dar_es_Salaam')->addDays(3);

        $this->post(route('public.booking.submit', ['hotel' => 'safari-lodge']), [
            'submission_token' => (string) Str::uuid(),
            'room_type' => 'Ocean Suite',
            'check_in_date' => $checkIn->toDateString(),
            'check_out_date' => $checkIn->addDay()->toDateString(),
            'number_of_adults' => 1,
            'number_of_children' => 0,
            'name' => 'Asha Juma',
            'email' => 'asha@example.com',
            'phone' => '0712000000',
        ])->assertSessionHasErrors('room_type');

        $this->assertSame(0, Booking::acrossTenants()->count());
    }

    public function test_enquiry_is_saved_for_the_hotel_it_was_sent_to(): void
    {
        $this->post(route('public.contact.submit', ['hotel' => 'safari-lodge']), [
            'name' => 'Juma', 'email' => 'juma@example.com', 'message' => 'Do you have parking?', 'website' => '',
        ])->assertRedirect();

        $this->assertSame($this->safari->id, WebsiteEnquiry::acrossTenants()->sole()->tenant_id);
    }

    public function test_old_single_hotel_urls_redirect_to_the_original_hotel(): void
    {
        $slug = config('saas.default_tenant.slug');

        $this->get('/book?room_type=Deluxe')->assertStatus(301)
            ->assertRedirect(route('public.booking', ['hotel' => $slug, 'room_type' => 'Deluxe']));
        $this->get('/rooms-and-rates/deluxe')->assertStatus(301)
            ->assertRedirect(route('public.room', ['hotel' => $slug, 'roomType' => 'deluxe']));
        $this->get('/reservation/WEB-1/abc')->assertStatus(301)
            ->assertRedirect(route('public.confirmation', ['hotel' => $slug, 'bookingNumber' => 'WEB-1', 'token' => 'abc']));
        $this->get('/policies/privacy')->assertStatus(301)
            ->assertRedirect(route('public.policy', ['hotel' => $slug, 'policy' => 'privacy']));
    }

    public function test_a_hotels_own_domain_serves_only_that_hotel(): void
    {
        config(['saas.central_domain' => 'hoteltanzania.test']);

        $this->get('http://coast-hotel.hoteltanzania.test/')
            ->assertRedirect(route('public.home', ['hotel' => 'coast-hotel']));
        $this->get('http://coast-hotel.hoteltanzania.test/hotels/coast-hotel')->assertOk()->assertSee('Coast Hotel');
        $this->get('http://coast-hotel.hoteltanzania.test/hotels/safari-lodge')->assertNotFound();
        $this->get('http://hoteltanzania.test/')->assertOk()->assertSee('Safari Lodge');
    }

    public function test_staff_of_one_hotel_do_not_get_management_links_on_another_hotels_pages(): void
    {
        $this->actAsTenant($this->safari);
        $owner = User::factory()->create(['role' => 'Owner']);

        $this->actingAs($owner)->get(route('public.home', ['hotel' => 'coast-hotel']))
            ->assertOk()->assertDontSee('Website management');
    }

    public function test_demo_hotels_are_listed_labelled_and_refuse_requests(): void
    {
        $this->seed(\Database\Seeders\DemoHotelsSeeder::class);
        $this->seed(\Database\Seeders\DemoHotelsSeeder::class); // safe to run twice

        $demos = Tenant::where('is_demo', true)->get();
        $this->assertCount(9, $demos);
        $this->assertEqualsCanonicalizing(
            ['Dar es Salaam', 'Arusha', 'Zanzibar', 'Kilimanjaro', 'Dodoma', 'Mwanza', 'Mbeya', 'Ruvuma', 'Rukwa'],
            $demos->pluck('region')->all()
        );

        $this->get(route('platform.hotels'))->assertOk()
            ->assertSee('Demo listing')->assertSee('Rukwa Plateau Hotel')->assertSee('Safari Lodge');
        $this->get(route('platform.hotels', ['q' => 'Kilimanjaro']))->assertOk()
            ->assertSee('Kilimanjaro Foothills Lodge')->assertDontSee('Rukwa Plateau Hotel');

        // Demo hotels never inherit another hotel's contact address.
        $this->get(route('public.contact', ['hotel' => 'demo-harbour-view-hotel']))->assertOk()->assertDontSee('hardrock');

        $slug = 'demo-harbour-view-hotel';
        $this->get(route('public.booking', ['hotel' => $slug]))->assertOk()->assertSee('demo listing');
        $checkIn = CarbonImmutable::today('Africa/Dar_es_Salaam')->addDays(3);
        $this->post(route('public.booking.submit', ['hotel' => $slug]), [
            'submission_token' => (string) Str::uuid(), 'room_type' => 'Standard',
            'check_in_date' => $checkIn->toDateString(), 'check_out_date' => $checkIn->addDay()->toDateString(),
            'number_of_adults' => 1, 'number_of_children' => 0, 'name' => 'A', 'email' => 'a@example.com', 'phone' => '0712000000',
        ])->assertSessionHasErrors('room_type');
        $this->post(route('public.contact.submit', ['hotel' => $slug]), [
            'name' => 'A', 'email' => 'a@example.com', 'message' => 'Hello',
        ])->assertSessionHasErrors('message');
        $this->assertSame(0, Booking::acrossTenants()->count());
        $this->assertSame(0, WebsiteEnquiry::acrossTenants()->count());
    }

    public function test_remove_demo_deletes_only_demo_hotels_and_refuses_when_they_hold_activity(): void
    {
        $this->seed(\Database\Seeders\DemoHotelsSeeder::class);
        $demo = Tenant::where('slug', 'demo-capital-city-hotel')->sole();

        // A demo hotel with real activity blocks the removal.
        app(TenantContext::class)->runAs($demo, fn () => \App\Models\Guest::create(['full_name' => 'Walk-in', 'lodge_id' => Lodge::query()->value('id')]));
        $this->artisan('hotels:remove-demo', ['--force' => true])->assertFailed();
        $this->assertSame(9, Tenant::where('is_demo', true)->count());

        \App\Models\Guest::acrossTenants()->where('tenant_id', $demo->id)->delete();
        $this->artisan('hotels:remove-demo', ['--force' => true])->assertSuccessful();

        $this->assertSame(0, Tenant::where('is_demo', true)->count());
        $this->assertSame(0, Room::acrossTenants()->whereNotIn('tenant_id', Tenant::pluck('id'))->count());
        $this->assertTrue(Tenant::where('slug', 'safari-lodge')->exists());
        $this->assertSame(1, Room::acrossTenants()->where('tenant_id', $this->safari->id)->count());
    }

    private function hotel(string $name, string $slug, string $city, string $roomType, int $rate, string $email): Tenant
    {
        $tenant = Tenant::create(['name' => $name, 'slug' => $slug, 'status' => 'active', 'email' => $email]);

        app(TenantContext::class)->runAs($tenant, function () use ($city, $roomType, $rate, $email): void {
            $lodge = Lodge::create(['name' => 'Main building', 'location' => $city]);
            WebsiteSetting::create([
                'lodge_id' => $lodge->id,
                'contact_email' => $email,
                'currency_code' => 'TZS',
                'address' => 'Main Road, '.$city,
            ]);
            Room::create([
                'lodge_id' => $lodge->id,
                'room_number' => '1',
                'room_type' => $roomType,
                'price_per_night' => $rate,
                'status' => 'Available',
                'public_capacity' => 2,
            ]);
        });

        return $tenant;
    }

    public function test_support_whatsapp_is_shown_and_can_be_changed_or_hidden(): void
    {
        foreach (['platform.home', 'login'] as $route) {
            $this->get(route($route))->assertOk()->assertSee('https://wa.me/255676994832', false)->assertSee('+255 676 994 832');
        }

        config(['saas.support_whatsapp' => '+255 700 000 001']);
        $this->get(route('login'))->assertSee('https://wa.me/255700000001', false);

        config(['saas.support_whatsapp' => null]);
        $this->get(route('login'))->assertOk()->assertDontSee('wa.me', false);
    }
}
