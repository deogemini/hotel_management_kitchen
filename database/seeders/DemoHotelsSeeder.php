<?php

namespace Database\Seeders;

use App\Models\Lodge;
use App\Models\Room;
use App\Models\Tenant;
use App\Models\WebsiteEntry;
use App\Models\WebsiteSetting;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

/**
 * Nine sample hotels so the HOTEL TANZANIA directory isn't empty: Dar es Salaam,
 * Arusha, Zanzibar, Moshi, Dodoma, Mwanza, Mbeya, Songea and Sumbawanga.
 *
 * Run explicitly only (never from DatabaseSeeder):
 *     php artisan db:seed --class=DemoHotelsSeeder --force
 * Remove again:
 *     php artisan hotels:remove-demo
 *
 * Every hotel is created with tenants.is_demo = true: the public site labels
 * it "Demo", and its booking and contact forms are switched off, so real
 * guests can't send requests to a hotel that doesn't exist. No staff logins,
 * e-mail addresses or phone numbers are created. Safe to run twice.
 */
class DemoHotelsSeeder extends Seeder
{
    public const SLUG_PREFIX = 'demo-';

    public function run(): void
    {
        $context = app(TenantContext::class);

        foreach (self::hotels() as $hotel) {
            $slug = self::SLUG_PREFIX.$hotel['slug'];
            if (Tenant::where('slug', $slug)->exists()) {
                continue;
            }

            $tenant = Tenant::create([
                'name' => $hotel['name'],
                'slug' => $slug,
                'status' => Tenant::STATUS_ACTIVE,
                'is_demo' => true,
                'country' => 'TZ',
                'region' => $hotel['region'],
                'timezone' => 'Africa/Dar_es_Salaam',
                'currency' => 'TZS',
            ]);

            $context->runAs($tenant, fn () => $this->seedHotel($hotel));
        }
    }

    private function seedHotel(array $hotel): void
    {
        $lodge = Lodge::create([
            'name' => $hotel['name'],
            'location' => $hotel['address'],
            'description' => $hotel['about'],
        ]);

        WebsiteSetting::create([
            'lodge_id' => $lodge->id,
            'hero_title' => $hotel['name'],
            'hero_subtitle' => $hotel['tagline'],
            'introduction_title' => 'Welcome to '.$hotel['name'],
            'introduction' => $hotel['about'],
            'address' => $hotel['address'],
            'check_in_time' => '14:00',
            'check_out_time' => '10:00',
            'currency_code' => 'TZS',
        ]);

        $number = 101;
        foreach ($hotel['rooms'] as [$type, $rate, $count, $bed, $capacity, $breakfast]) {
            for ($i = 0; $i < $count; $i++) {
                Room::create([
                    'lodge_id' => $lodge->id,
                    'room_number' => (string) $number++,
                    'room_type' => $type,
                    'price_per_night' => $rate,
                    'status' => 'Available',
                    'description' => "{$type} room at {$hotel['name']}.",
                    'features' => $hotel['features'],
                    'public_bed_type' => $bed,
                    'public_capacity' => $capacity,
                    'public_tax_included' => true,
                    'public_breakfast_included' => $breakfast,
                ]);
            }
        }

        foreach ($hotel['services'] as $order => [$title, $description]) {
            WebsiteEntry::create([
                'category' => 'service',
                'image_category' => 'Facilities',
                'title' => $title,
                'description' => $description,
                'is_active' => true,
                'sort_order' => $order,
            ]);
        }
    }

    /**
     * rooms: [type, TZS per night, how many, bed, guests, breakfast included]
     */
    public static function hotels(): array
    {
        return [
            [
                'slug' => 'harbour-view-hotel', 'name' => 'Harbour View Hotel', 'region' => 'Dar es Salaam',
                'address' => 'Kivukoni, Dar es Salaam',
                'tagline' => 'City rooms a short walk from the ferry and the fish market.',
                'about' => 'A business-friendly city hotel near the harbour, with quick access to the city centre and the Zanzibar ferry.',
                'features' => ['WiFi', 'Air conditioning', 'Work desk', 'Smart TV'],
                'rooms' => [['Standard', 95000, 6, 'Queen', 2, true], ['Executive', 145000, 4, 'King', 2, true], ['Family Suite', 220000, 2, 'King + twin', 4, true]],
                'services' => [['Airport transfer', 'Pick-up and drop-off at Julius Nyerere International Airport on request.'], ['Conference room', 'Meeting space for up to 40 people.'], ['Restaurant', 'Swahili and international dishes, breakfast to dinner.']],
            ],
            [
                'slug' => 'meru-gardens-lodge', 'name' => 'Meru Gardens Lodge', 'region' => 'Arusha',
                'address' => 'Njiro, Arusha',
                'tagline' => 'A garden base for northern circuit safaris.',
                'about' => 'Cottages set in a quiet garden, ideal before and after a safari to Ngorongoro, Tarangire or the Serengeti.',
                'features' => ['WiFi', 'Garden view', 'Hot shower', 'Mosquito net'],
                'rooms' => [['Garden Cottage', 120000, 6, 'Double', 2, true], ['Family Cottage', 190000, 3, 'Double + twin', 4, true]],
                'services' => [['Safari bookings', 'The front desk can arrange trusted local safari operators.'], ['Laundry', 'Same-day laundry service.'], ['Secure parking', 'Guarded parking for safari vehicles.']],
            ],
            [
                'slug' => 'stone-town-house', 'name' => 'Stone Town House', 'region' => 'Zanzibar',
                'address' => 'Stone Town, Zanzibar',
                'tagline' => 'Carved doors, rooftop sunsets and narrow old-town streets.',
                'about' => 'A restored townhouse in the heart of Stone Town, close to the Forodhani gardens and the old fort.',
                'features' => ['WiFi', 'Air conditioning', 'Zanzibari bed', 'Rooftop access'],
                'rooms' => [['Classic Room', 140000, 5, 'Zanzibari double', 2, true], ['Rooftop Suite', 260000, 2, 'King', 2, true]],
                'services' => [['Rooftop terrace', 'Breakfast and sunset views over the Indian Ocean.'], ['Spice tours', 'Half-day spice farm tours arranged on request.']],
            ],
            [
                'slug' => 'kilimanjaro-foothills-lodge', 'name' => 'Kilimanjaro Foothills Lodge', 'region' => 'Kilimanjaro',
                'address' => 'Shanty Town, Moshi',
                'tagline' => 'Wake up to views of Kibo before your climb.',
                'about' => 'A relaxed lodge for climbers and coffee-farm visitors, with gear storage and early breakfasts for summit days.',
                'features' => ['WiFi', 'Mountain view', 'Hot shower'],
                'rooms' => [['Twin Room', 85000, 6, 'Twin', 2, true], ['Mountain View Double', 110000, 4, 'Double', 2, true]],
                'services' => [['Gear storage', 'Secure storage while you climb.'], ['Coffee farm visits', 'Visits to local coffee farms on the mountain slopes.'], ['Packed lunches', 'Prepared for early departures.']],
            ],
            [
                'slug' => 'capital-city-hotel', 'name' => 'Capital City Hotel', 'region' => 'Dodoma',
                'address' => 'Area D, Dodoma',
                'tagline' => 'Comfortable rooms for government and business travel.',
                'about' => 'A practical hotel close to the government district, with reliable WiFi and a quiet working lounge.',
                'features' => ['WiFi', 'Air conditioning', 'Work desk'],
                'rooms' => [['Standard', 70000, 8, 'Double', 2, true], ['Deluxe', 95000, 4, 'Queen', 2, true]],
                'services' => [['Business lounge', 'Printing and a quiet space to work.'], ['Restaurant', 'Breakfast buffet and à la carte dinner.']],
            ],
            [
                'slug' => 'lakeshore-rock-hotel', 'name' => 'Lakeshore Rock Hotel', 'region' => 'Mwanza',
                'address' => 'Capri Point, Mwanza',
                'tagline' => 'Sunsets over the rocks of Lake Victoria.',
                'about' => 'Lakeside rooms on Capri Point with fresh tilapia on the menu and boat trips to nearby islands.',
                'features' => ['WiFi', 'Lake view', 'Air conditioning'],
                'rooms' => [['Lake View Room', 105000, 6, 'Queen', 2, true], ['Garden Room', 80000, 4, 'Double', 2, true]],
                'services' => [['Boat trips', 'Trips to Saa Nane island on request.'], ['Lakeside grill', 'Fresh fish grilled by the water.']],
            ],
            [
                'slug' => 'highlands-guest-house', 'name' => 'Highlands Guest House', 'region' => 'Mbeya',
                'address' => 'Forest Area, Mbeya',
                'tagline' => 'Cool mountain air in the Southern Highlands.',
                'about' => 'A friendly guest house for travellers heading to Kitulo plateau, the crater lakes or the Zambia border.',
                'features' => ['WiFi', 'Hot shower', 'Fireplace lounge'],
                'rooms' => [['Single', 45000, 4, 'Single', 1, true], ['Double', 60000, 5, 'Double', 2, true]],
                'services' => [['Fireplace lounge', 'Warm up in the evenings.'], ['Local guides', 'Guided trips to Kitulo and Lake Ngozi.']],
            ],
            [
                'slug' => 'matogoro-hills-lodge', 'name' => 'Matogoro Hills Lodge', 'region' => 'Ruvuma',
                'address' => 'Mahenge, Songea',
                'tagline' => 'Green hills and quiet nights in the far south.',
                'about' => 'A peaceful lodge near the Matogoro forest, a comfortable stop on the road to Lake Nyasa and Mbinga.',
                'features' => ['WiFi', 'Hill view', 'Hot shower'],
                'rooms' => [['Standard', 50000, 6, 'Double', 2, true], ['Deluxe', 75000, 3, 'Queen', 2, true]],
                'services' => [['Restaurant', 'Local and continental dishes, with Ruvuma coffee.'], ['Lake Nyasa trips', 'Help arranging trips to Mbamba Bay.']],
            ],
            [
                'slug' => 'rukwa-plateau-hotel', 'name' => 'Rukwa Plateau Hotel', 'region' => 'Rukwa',
                'address' => 'Mazwi, Sumbawanga',
                'tagline' => 'A highland stop between Katavi and Lake Tanganyika.',
                'about' => 'A friendly town hotel in Sumbawanga for travellers heading to Katavi National Park, Kalambo Falls or Lake Tanganyika.',
                'features' => ['WiFi', 'Hot shower', 'Work desk'],
                'rooms' => [['Single', 40000, 4, 'Single', 1, true], ['Double', 55000, 5, 'Double', 2, true], ['Family Room', 90000, 2, 'Double + twin', 4, true]],
                'services' => [['Katavi safaris', 'Help planning trips to Katavi National Park.'], ['Kalambo Falls trips', 'Day trips to one of Africa\'s tallest waterfalls.'], ['Secure parking', 'Guarded parking for overland vehicles.']],
            ],
        ];
    }
}
