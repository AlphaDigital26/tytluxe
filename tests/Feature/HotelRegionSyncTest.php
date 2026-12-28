<?php

namespace Tests\Feature;

use App\Filament\Resources\HotelRegions\Pages\CreateHotelRegion;
use App\Filament\Resources\HotelRegions\Pages\ListHotelRegions;
use App\Jobs\SyncHotelRegion;
use App\Models\Admin;
use App\Models\Destination;
use App\Models\Hotel;
use App\Models\HotelRegion;
use App\Models\TripjackCity;
use App\Services\TripJack\HotelRegionSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/** Admin adds a state or country; its cities and hotels come in by themselves. */
class HotelRegionSyncTest extends TestCase
{
    use RefreshDatabase;

    /** hotel IDs per TripJack city region, and per country page */
    protected array $byRegion = [];

    protected array $byCountryPage = [];

    /** @var array<string, array> hotel content by ID */
    protected array $content = [];

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        foreach ([
            [721733, 'RAJASTHAN', 'PROVINCE_STATE', 'RAJASTHAN, INDIA'],
            [737646, 'UDAIPUR', 'CITY', 'UDAIPUR, RAJASTHAN, INDIA'],
            [700100, 'JAIPUR', 'CITY', 'JAIPUR, RAJASTHAN, INDIA'],
            [700200, 'UDAIPUR', 'CITY', 'UDAIPUR, TRIPURA, INDIA'],
            [800100, 'BANGKOK', 'CITY', 'BANGKOK, BANGKOK, THAILAND'],
        ] as [$id, $name, $type, $full]) {
            TripjackCity::create(['city_region_id' => $id, 'city_name' => $name, 'region_name' => $name, 'region_type' => $type, 'full_region_name' => $full, 'country_name' => str_ends_with($full, 'THAILAND') ? 'THAILAND' : 'INDIA']);
        }

        Http::fake(function (Request $r) {
            if (str_contains($r->url(), 'fetch-hotel-mapping')) {
                $ids = isset($r['regionIds']) ? ($this->byRegion[$r['regionIds'][0]] ?? []) : ($this->byCountryPage[$r['page']] ?? []);

                return Http::response(['hotels' => array_map(fn ($id) => ['tjHotelId' => $id], $ids), 'pageable' => ['totalPages' => isset($r['regionIds']) ? 1 : count($this->byCountryPage)], 'status' => ['success' => true]]);
            }
            if (str_contains($r->url(), 'fetch-hotel-content')) {
                return Http::response(['hotels' => array_values(array_intersect_key($this->content, array_flip($r['hotelIds']))), 'status' => ['success' => true]]);
            }

            return Http::response(['status' => ['success' => true]]);
        });
    }

    protected function hotel(string $id, string $name, string $city, string $country): void
    {
        $this->content[$id] = ['tjHotelId' => $id, 'name' => $name, 'star_rating' => 4,
            'locale' => ['address' => ['city' => $city, 'countryname' => $country, 'fulladdr' => "$name, $city"]]];
    }

    protected function rajasthan(): HotelRegion
    {
        $this->byRegion = [737646 => ['1001', '1002'], 700100 => ['2001'], 700200 => ['3001']];
        $this->hotel('1001', 'Lake Palace', 'Udaipur', 'India');
        $this->hotel('1002', 'City Palace Inn', 'Udaipur', 'India');
        $this->hotel('2001', 'Pink City Hotel', 'Jaipur', 'India');
        $this->hotel('3001', 'Tripura Hotel', 'Udaipur', 'India');

        $region = HotelRegion::create(['type' => 'state', 'name' => 'RAJASTHAN', 'country_name' => 'INDIA', 'tripjack_region_id' => 721733]);
        $this->assertTrue(app(HotelRegionSync::class)->run($region));

        return $region->fresh();
    }

    public function test_a_state_brings_in_its_cities_and_hotels(): void
    {
        // A destination staff added by hand is reused, not duplicated.
        $udaipur = Destination::create(['name' => 'Udaipur', 'slug' => 'udaipur', 'country' => 'India', 'type' => 'city', 'for' => ['package'], 'is_active' => true]);

        $region = $this->rajasthan();

        $this->assertSame('done', $region->sync_status);
        $this->assertSame(3, $region->hotels_synced);
        $this->assertSame(['1001', '1002', '2001'], Hotel::orderBy('tripjack_hotel_id')->pluck('tripjack_hotel_id')->all());

        $udaipur->refresh();
        $this->assertSame($region->id, $udaipur->hotel_region_id);
        $this->assertSame(737646, (int) $udaipur->tripjack_region_id);
        $this->assertEqualsCanonicalizing(['package', 'hotel'], $udaipur->for);
        $this->assertSame($udaipur->id, Hotel::where('tripjack_hotel_id', '1001')->value('destination_id'));

        $jaipur = Destination::where('slug', 'jaipur')->firstOrFail();
        $this->assertSame('Rajasthan', $jaipur->state);
        $this->assertSame(3, Hotel::visibleOnWebsite()->count());
    }

    public function test_a_hotel_tripjack_lists_under_the_wrong_city_goes_to_its_own_city(): void
    {
        TripjackCity::create(['city_region_id' => 900100, 'city_name' => 'BOMDILA', 'region_name' => 'BOMDILA', 'region_type' => 'CITY', 'full_region_name' => 'BOMDILA, ARUNACHAL PRADESH, INDIA', 'country_name' => 'INDIA']);
        TripjackCity::create(['city_region_id' => 900200, 'city_name' => 'SHILLONG', 'region_name' => 'SHILLONG', 'region_type' => 'CITY', 'full_region_name' => 'SHILLONG, MEGHALAYA, INDIA', 'country_name' => 'INDIA']);
        $this->byRegion = [900100 => ['5001', '5002']];
        $this->hotel('5001', 'The Heritage Club - Tripura Castle', 'Shillong', 'India');
        $this->hotel('5002', 'Bomdila Inn', 'Bomdila', 'India');

        $region = HotelRegion::create(['type' => 'state', 'name' => 'ARUNACHAL PRADESH', 'country_name' => 'INDIA']);
        $this->assertTrue(app(HotelRegionSync::class)->run($region));

        $this->assertSame('Shillong', Hotel::where('tripjack_hotel_id', '5001')->first()->destination->name);
        $this->assertSame('Bomdila', Hotel::where('tripjack_hotel_id', '5002')->first()->destination->name);
    }

    public function test_fix_hotel_cities_moves_only_hotels_the_map_puts_in_the_new_city(): void
    {
        TripjackCity::create(['city_region_id' => 910100, 'city_name' => 'MELBOURNE', 'region_name' => 'MELBOURNE', 'region_type' => 'CITY', 'full_region_name' => 'MELBOURNE, VICTORIA, AUSTRALIA', 'country_name' => 'AUSTRALIA']);
        TripjackCity::create(['city_region_id' => 910200, 'city_name' => 'SYDNEY', 'region_name' => 'SYDNEY', 'region_type' => 'CITY', 'full_region_name' => 'SYDNEY, NEW SOUTH WALES, AUSTRALIA', 'country_name' => 'AUSTRALIA']);
        $melbourne = Destination::create(['name' => 'Melbourne', 'slug' => 'melbourne', 'country' => 'Australia', 'tripjack_region_id' => 910100, 'for' => ['hotel'], 'is_active' => true]);
        $sydney = Destination::create(['name' => 'Sydney', 'slug' => 'sydney', 'country' => 'Australia', 'tripjack_region_id' => 910200, 'for' => ['hotel'], 'is_active' => true]);
        $n = 0;
        $make = function (Destination $d, string $id, float $lat, float $lng, string $address) use (&$n) {
            $n++;

            return Hotel::create(['destination_id' => $d->id, 'title' => "Hotel $id", 'slug' => "hotel-$id", 'description' => 'x', 'category' => 'city_luxury',
                'address' => $address, 'star_rating' => 4, 'price_from' => 0, 'is_active' => true, 'source' => 'tripjack', 'tripjack_hotel_id' => $id, 'lat' => $lat, 'lng' => $lng]);
        };
        foreach ([1, 2, 3] as $i) {
            $make($melbourne, "m$i", -37.81 + $i / 1000, 144.96, 'Collins St, Melbourne');
            $make($sydney, "s$i", -33.87 + $i / 1000, 151.21, 'George St, Sydney');
        }
        // In Melbourne, on Sydney Road: TripJack says Sydney, the map says Melbourne. Stays.
        $road = $make($melbourne, '7001', -37.77, 144.96, '500 Sydney Road, Brunswick');
        $this->content['7001'] = ['tjHotelId' => '7001', 'locale' => ['address' => ['city' => 'Sydney', 'state' => 'New South Wales', 'fulladdr' => '500 Sydney Road, Brunswick VIC']]];
        // Really in Sydney but filed under Melbourne. Moves.
        $misfiled = $make($melbourne, '7002', -33.86, 151.20, 'Circular Quay');
        $this->content['7002'] = ['tjHotelId' => '7002', 'locale' => ['address' => ['city' => 'Sydney', 'state' => 'New South Wales', 'fulladdr' => '1 Circular Quay, Sydney NSW']]];

        $this->artisan('tripjack:fix-hotel-cities', ['--apply' => true])->assertSuccessful();

        $this->assertSame($melbourne->id, $road->fresh()->destination_id);
        $this->assertSame($sydney->id, $misfiled->fresh()->destination_id);
    }

    public function test_a_junk_city_field_the_full_address_does_not_name_is_ignored(): void
    {
        TripjackCity::create(['city_region_id' => 900400, 'city_name' => 'BERHAMPORE', 'region_name' => 'BERHAMPORE', 'region_type' => 'CITY', 'full_region_name' => 'BERHAMPORE, WEST BENGAL, INDIA', 'country_name' => 'INDIA']);
        $sync = app(HotelRegionSync::class);

        // A Manali hotel whose TripJack city says Berhampore: stays in Manali.
        $this->assertNull($sync->addressCity('India', ['city' => 'Berhampore', 'state' => 'West Bengal', 'fulladdr' => 'Old Manali Road, Manali, Himachal Pradesh, India'], 'Manali'));
        // No full address to check against: not moved either.
        $this->assertNull($sync->addressCity('India', ['city' => 'Berhampore', 'state' => 'West Bengal'], 'Manali'));
        // The full address agrees: moved.
        $this->assertSame('BERHAMPORE', $sync->addressCity('India', ['city' => 'Berhampore', 'state' => 'West Bengal', 'fulladdr' => 'Station Road, Berhampore, West Bengal, India'], 'Manali')['name']);
    }

    public function test_full_address_moves_a_hotel_only_across_a_state_line(): void
    {
        foreach ([[900200, 'SHILLONG', 'SHILLONG, MEGHALAYA, INDIA'], [900300, 'DEHRADUN', 'DEHRADUN, UTTARAKHAND, INDIA']] as [$id, $name, $full]) {
            TripjackCity::create(['city_region_id' => $id, 'city_name' => $name, 'region_name' => $name, 'region_type' => 'CITY', 'full_region_name' => $full, 'country_name' => 'INDIA']);
        }
        $sync = app(HotelRegionSync::class);

        // Saved under Bomdila (Arunachal Pradesh); the address says Shillong, Meghalaya.
        $own = $sync->cityFromFullAddress('India', 'Tripura Castle Rd, Cleve Colony, Shillong, Meghalaya, India, 793003', 'ARUNACHAL PRADESH');
        $this->assertSame('SHILLONG', $own['name']);
        $this->assertSame('Meghalaya', $own['state']);

        // A Mussoorie hotel whose address names Dehradun, same state: stays.
        $this->assertNull($sync->cityFromFullAddress('India', 'Kempty Fall Road, Dehradun, Uttarakhand, India', 'UTTARAKHAND'));
        // State unknown: nothing moves.
        $this->assertNull($sync->cityFromFullAddress('India', 'Cleve Colony, Shillong, Meghalaya, India', null));
    }

    public function test_switching_off_a_region_destination_or_hotel_hides_it(): void
    {
        $region = $this->rajasthan();

        Hotel::where('tripjack_hotel_id', '1002')->update(['is_active' => false]);
        $this->assertSame(2, Hotel::visibleOnWebsite()->count());

        Destination::where('slug', 'jaipur')->update(['is_active' => false]);
        $this->assertSame(['1001'], Hotel::visibleOnWebsite()->pluck('tripjack_hotel_id')->all());

        $region->update(['is_active' => false]);
        $this->assertSame(0, Hotel::visibleOnWebsite()->count());
        $this->assertFalse(Destination::active()->where('slug', 'udaipur')->exists());
    }

    public function test_a_resync_keeps_hotels_the_admin_switched_off(): void
    {
        $region = $this->rajasthan();
        Hotel::where('tripjack_hotel_id', '1001')->update(['is_active' => false]);

        $region->update(['sync_status' => 'pending', 'progress' => null]);
        app(HotelRegionSync::class)->run($region);

        $this->assertFalse((bool) Hotel::where('tripjack_hotel_id', '1001')->value('is_active'));
        $this->assertTrue((bool) Hotel::where('tripjack_hotel_id', '2001')->value('is_active'));
    }

    public function test_one_hotel_with_bad_data_does_not_stop_the_region(): void
    {
        $this->byRegion = [737646 => ['1001', '1002'], 700100 => ['2001']];
        $this->hotel('1001', 'Lake Palace', 'Udaipur', 'India');
        $this->hotel('1002', 'Broken Hotel', 'Udaipur', 'India');
        $this->content['1002']['images'] = 'not-a-list'; // makes saving this one hotel fail
        $this->hotel('2001', str_repeat('Very Long Hotel Name ', 20), 'Jaipur', 'India');
        $this->content['2001']['locale']['address']['fulladdr'] = str_repeat('Plot 69/4, Village Road, ', 20);

        $region = HotelRegion::create(['type' => 'state', 'name' => 'RAJASTHAN', 'country_name' => 'INDIA']);
        $this->assertTrue(app(HotelRegionSync::class)->run($region));

        $this->assertSame('done', $region->fresh()->sync_status);
        $this->assertTrue(Hotel::where('tripjack_hotel_id', '1001')->exists());
        $this->assertLessThanOrEqual(255, mb_strlen(Hotel::where('tripjack_hotel_id', '2001')->value('title')));
        $this->assertGreaterThan(255, mb_strlen(Hotel::where('tripjack_hotel_id', '2001')->value('address')));
    }

    public function test_a_country_is_pulled_in_page_by_page(): void
    {
        $this->byCountryPage = [0 => ['5001'], 1 => ['5002']];
        $this->hotel('5001', 'Riverside Bangkok', 'Bangkok', 'Thailand');
        $this->hotel('5002', 'Chiang Mai Lodge', 'Chiang Mai', 'Thailand');
        $region = HotelRegion::create(['type' => 'country', 'name' => 'THAILAND', 'country_name' => 'THAILAND']);

        $this->assertTrue(app(HotelRegionSync::class)->run($region));

        $this->assertSame(2, $region->fresh()->hotels_synced);
        $this->assertSame(800100, (int) Destination::where('slug', 'bangkok')->value('tripjack_region_id'));
        $this->assertSame('Thailand', Destination::where('slug', 'chiang-mai')->value('country'));
    }

    public function test_admin_adds_a_state_and_its_sync_starts(): void
    {
        $admin = Admin::forceCreate(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => bcrypt('x'), 'role' => 'Super Admin', 'status' => 'Active']);
        $this->actingAs($admin, 'admin');

        $this->get(\App\Filament\Resources\HotelRegions\HotelRegionResource::getUrl('index'))->assertOk();

        Livewire::test(CreateHotelRegion::class)
            ->fillForm(['type' => 'state', 'name' => 'RAJASTHAN'])
            ->call('create')
            ->assertHasNoFormErrors();

        $region = HotelRegion::firstOrFail();
        $this->assertSame('INDIA', $region->country_name);
        $this->assertSame(721733, (int) $region->tripjack_region_id);
        Queue::assertPushed(SyncHotelRegion::class, fn ($job) => $job->regionId === $region->id);

        Livewire::test(ListHotelRegions::class)->assertSee('Rajasthan, India');
    }
}
