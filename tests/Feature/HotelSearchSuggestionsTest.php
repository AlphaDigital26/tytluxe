<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Hotel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The hotel search box: the city typed comes first, its hotels below (like TripJack). */
class HotelSearchSuggestionsTest extends TestCase
{
    use RefreshDatabase;

    protected function city(string $name, string $slug, ?string $state, string $country = 'India'): Destination
    {
        return Destination::create(['name' => $name, 'slug' => $slug, 'state' => $state, 'country' => $country, 'type' => 'city', 'for' => ['hotel'], 'is_active' => true]);
    }

    protected function hotel(Destination $d, string $title, int $n): Hotel
    {
        return Hotel::create([
            'destination_id' => $d->id, 'title' => $title, 'slug' => 'h-'.$n, 'description' => 'x', 'category' => 'city_luxury',
            'address' => $d->name, 'star_rating' => 4, 'price_from' => 0, 'source' => 'tripjack', 'tripjack_hotel_id' => (string) (1000 + $n), 'is_active' => true,
        ]);
    }

    public function test_the_city_typed_comes_first_then_its_hotels(): void
    {
        $bagoa = $this->city('Bagoara', 'bagoara', 'Haryana');
        $goa = $this->city('Goa', 'goa', 'Goa');
        $northGoa = $this->city('North Goa', 'north-goa', 'Goa');
        $this->hotel($bagoa, 'Bagoara Inn', 1);
        $this->hotel($goa, 'Taj Fort Aguada', 2);
        $this->hotel($northGoa, 'Goa Marriott Resort', 3);
        $this->city('Empty Goa Town', 'empty-goa', 'Goa'); // no hotels: never suggested

        $json = $this->getJson(route('hotels.search-suggestions', ['q' => 'goa']))->assertOk()->json();

        // The whole state, then the city Goa, then cities where a word starts
        // with it; never a name that only contains it mid-word ("Bagoara").
        $this->assertSame(['Goa', 'Goa', 'North Goa'], array_column($json['destinations'], 'name'));
        $this->assertSame('State · all of Goa, India', $json['destinations'][0]['subtitle']);
        $this->assertSame('state:Goa|India', $json['destinations'][0]['slug']);
        $this->assertSame('Goa, India', $json['destinations'][1]['subtitle']);
        $this->assertSame('goa', $json['destinations'][1]['slug']);
        // Hotel named after the search first, then hotels in a matching city.
        $this->assertSame('Goa Marriott Resort', $json['hotels'][0]['title']);
        $this->assertContains('Taj Fort Aguada', array_column($json['hotels'], 'title'));
    }

    public function test_a_switched_off_city_is_not_suggested(): void
    {
        $goa = $this->city('Goa', 'goa', 'Goa');
        $this->hotel($goa, 'Taj Fort Aguada', 1);
        $goa->update(['is_active' => false]);

        $json = $this->getJson(route('hotels.search-suggestions', ['q' => 'goa']))->json();

        $this->assertSame([], $json['destinations']);
        $this->assertSame([], $json['hotels']);
    }

    public function test_the_picked_city_is_searched_even_when_two_share_a_name(): void
    {
        $rajasthan = $this->city('Udaipur', 'udaipur', 'Rajasthan');
        $tripura = $this->city('Udaipur', 'udaipur-tripura', 'Tripura');
        $this->hotel($rajasthan, 'Lake Palace', 1);
        $this->hotel($tripura, 'Tripura Hills Hotel', 2);

        $this->get(route('hotels', ['destination' => 'Udaipur', 'dest' => 'udaipur-tripura']))
            ->assertOk()
            ->assertSee('hotels/h-2', false)
            ->assertDontSee('hotels/h-1', false);
    }

    public function test_a_whole_state_can_be_searched(): void
    {
        // Like TripJack: no city is called Goa, so the state comes first.
        $calangute = $this->city('Calangute', 'calangute', 'Goa');
        $panaji = $this->city('Panaji', 'panaji', 'Goa');
        $jaipur = $this->city('Jaipur', 'jaipur', 'Rajasthan');
        $this->hotel($calangute, 'Beach Resort', 1);
        $this->hotel($panaji, 'River Hotel', 2);
        $this->hotel($jaipur, 'Pink City Hotel', 3);

        $json = $this->getJson(route('hotels.search-suggestions', ['q' => 'goa']))->json();
        $this->assertSame('Goa', $json['destinations'][0]['name']);
        $this->assertSame('state:Goa|India', $json['destinations'][0]['slug']);

        foreach ([['destination' => 'Goa', 'dest' => 'state:Goa|India'], ['destination' => 'Goa']] as $query) {
            $this->get(route('hotels', $query))->assertOk()
                ->assertSee('hotels/h-1', false)->assertSee('hotels/h-2', false)
                ->assertDontSee('hotels/h-3', false);
        }
    }
}
