<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Hotel;
use App\Models\HotelSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** What guests search in the hotel search box is counted (admin → Hotels → Searches), and what they open most moves up. */
class HotelSearchLogTest extends TestCase
{
    use RefreshDatabase;

    private function city(string $name, string $state = 'Goa'): Destination
    {
        return Destination::create(['name' => $name, 'slug' => \Illuminate\Support\Str::slug($name), 'state' => $state, 'country' => 'India', 'type' => 'city', 'for' => ['hotel'], 'is_active' => true]);
    }

    private function hotel(Destination $city, string $title): Hotel
    {
        static $n = 0;
        $n++;

        return Hotel::create([
            'destination_id' => $city->id, 'title' => $title, 'slug' => 'log-'.$n, 'description' => 'x', 'category' => 'beach_resort',
            'address' => $city->name, 'star_rating' => 4, 'price_from' => 0, 'source' => 'tripjack', 'tripjack_hotel_id' => (string) (7000 + $n), 'is_active' => true,
        ]);
    }

    public function test_a_search_is_counted_once_per_guest_with_what_it_opened(): void
    {
        $panaji = $this->city('Panaji');
        $this->hotel($panaji, 'River Hotel');

        $this->get('/hotels?destination=Panaji&dest=panaji')->assertOk();
        // Page 2 / a filter reloads the same search: not counted again.
        $this->get('/hotels?destination=Panaji&dest=panaji&sort=stars')->assertOk();

        $row = HotelSearch::sole();
        $this->assertSame(['panaji', 'city:'.$panaji->id, 'Panaji, Goa', 1], [$row->term, $row->target, $row->label, $row->searches]);

        // Another guest.
        $this->flushSession();
        $this->get('/hotels?destination=panaji')->assertOk();
        $this->assertSame(2, $row->fresh()->searches);
    }

    public function test_a_search_that_found_nothing_is_kept_for_the_team(): void
    {
        $this->get('/hotels?destination=Ziro')->assertOk()->assertSee('have hotels in');

        $this->assertSame(['ziro', ''], [HotelSearch::sole()->term, HotelSearch::sole()->target]);
    }

    public function test_a_state_and_a_picked_hotel_are_counted_as_such(): void
    {
        $panaji = $this->city('Panaji');
        $hotel = $this->hotel($panaji, 'River Hotel');

        $this->get('/hotels?destination=Goa&dest='.urlencode('state:Goa|India'))->assertOk();
        $this->get('/hotels?hotel='.$hotel->slug)->assertOk();

        $this->assertSame('state:Goa|India', HotelSearch::where('term', 'goa')->value('target'));
        $this->assertSame('hotel:'.$hotel->id, HotelSearch::where('term', 'river hotel')->value('target'));
        $this->assertSame(['goa|india' => 1], HotelSearch::pickCounts()['states']);
        $this->assertSame([$hotel->id => 1], HotelSearch::pickCounts()['hotels']);
    }

    public function test_typing_a_missing_place_letter_by_letter_is_one_search(): void
    {
        foreach (['zir', 'ziro', 'ziro v', 'ziro va'] as $typed) {
            $this->getJson(route('hotels.search-suggestions', ['q' => $typed]))->assertOk()->assertJson(['destinations' => [], 'hotels' => []]);
        }

        $this->assertSame([['ziro va', 1]], HotelSearch::get()->map(fn ($r) => [$r->term, $r->searches])->all());
    }

    public function test_something_found_in_the_box_is_not_counted_until_it_is_opened(): void
    {
        $this->hotel($this->city('Panaji'), 'River Hotel');

        $this->getJson(route('hotels.search-suggestions', ['q' => 'pana']))->assertOk()->assertJsonPath('destinations.0.name', 'Panaji');

        $this->assertSame(0, HotelSearch::count());
    }

    public function test_bots_are_not_counted(): void
    {
        $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1)')->get('/hotels?destination=Ziro')->assertOk();

        $this->assertSame(0, HotelSearch::count());
    }

    public function test_a_small_state_named_like_a_big_city_is_not_suggested_before_it(): void
    {
        // Live (2026-12-28): state "Dubai" = a few Hatta hotels; the city Dubai is in state "Dubai Emirate".
        $hatta = Destination::create(['name' => 'Hatta', 'slug' => 'hatta', 'state' => 'Dubai', 'country' => 'United Arab Emirates', 'type' => 'city', 'for' => ['hotel'], 'is_active' => true]);
        $dubai = Destination::create(['name' => 'Dubai', 'slug' => 'dubai', 'state' => 'Dubai Emirate', 'country' => 'United Arab Emirates', 'type' => 'city', 'for' => ['hotel'], 'is_active' => true]);
        $this->hotel($hatta, 'Hatta Fort');
        foreach (range(1, 3) as $i) {
            $this->hotel($dubai, 'Creek Hotel '.$i);
        }

        $names = array_map(fn ($d) => $d['name'].' ('.$d['type'].')', $this->getJson(route('hotels.search-suggestions', ['q' => 'dubai']))->json('destinations'));

        $this->assertSame('Dubai (city)', $names[0]);
        $this->assertNotContains('Dubai (state)', $names);
        $this->assertContains('Dubai Emirate (state)', $names);
    }

    public function test_the_places_guests_open_most_come_first_among_equals(): void
    {
        $palolem = $this->city('Palolem');
        $panaji = $this->city('Panaji');
        $this->hotel($palolem, 'Beach Hut');
        $this->hotel($panaji, 'River Hotel');

        // Same match, same hotels: alphabetical.
        $this->assertSame(['Palolem', 'Panaji'], array_slice(array_column($this->getJson(route('hotels.search-suggestions', ['q' => 'pa']))->json('destinations'), 'name'), 0, 2));

        HotelSearch::create(['term' => 'panaji', 'target' => 'city:'.$panaji->id, 'searches' => 5, 'last_searched_at' => now()]);
        // Long ago: no longer counts.
        HotelSearch::create(['term' => 'palolem', 'target' => 'city:'.$palolem->id, 'searches' => 50, 'last_searched_at' => now()->subDays(HotelSearch::PICKS_DAYS + 1)]);
        \Illuminate\Support\Facades\Cache::flush();

        $this->assertSame(['Panaji', 'Palolem'], array_slice(array_column($this->getJson(route('hotels.search-suggestions', ['q' => 'pa']))->json('destinations'), 'name'), 0, 2));
    }
}
