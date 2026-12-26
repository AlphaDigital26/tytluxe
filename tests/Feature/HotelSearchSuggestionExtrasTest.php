<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Destination;
use App\Models\Hotel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** The search box lines: what each place is, how many hotels, TYT Select and booked places first. */
class HotelSearchSuggestionExtrasTest extends TestCase
{
    use RefreshDatabase;

    protected function city(string $name, ?string $state, string $country = 'India'): Destination
    {
        return Destination::create(['name' => $name, 'slug' => \Illuminate\Support\Str::slug($name.'-'.$state), 'state' => $state, 'country' => $country, 'type' => 'city', 'for' => ['hotel'], 'is_active' => true]);
    }

    protected function hotel(Destination $d, string $title, array $extra = []): Hotel
    {
        static $n = 0;
        $n++;

        return Hotel::create($extra + [
            'destination_id' => $d->id, 'title' => $title, 'slug' => 'x-'.$n, 'description' => 'x', 'category' => 'city_luxury',
            'address' => $d->name, 'star_rating' => 4, 'price_from' => 0, 'source' => 'tripjack', 'tripjack_hotel_id' => (string) (5000 + $n), 'is_active' => true,
        ]);
    }

    public function test_each_place_says_what_it_is_and_how_many_hotels(): void
    {
        $calangute = $this->city('Calangute', 'Goa');
        $panaji = $this->city('Panaji', 'Goa');
        $this->hotel($calangute, 'Beach One');
        $this->hotel($calangute, 'Beach Two');
        $this->hotel($panaji, 'River Hotel');
        $this->hotel($panaji, 'Hidden Hotel', ['is_active' => false]); // not on the website: not counted

        $json = $this->getJson(route('hotels.search-suggestions', ['q' => 'goa']))->assertOk()->json();
        $state = collect($json['destinations'])->firstWhere('slug', 'state:Goa|India');
        $this->assertSame('state', $state['type']);
        $this->assertSame(3, $state['hotels']);

        $json = $this->getJson(route('hotels.search-suggestions', ['q' => 'panaji']))->json();
        $this->assertSame('city', $json['destinations'][0]['type']);
        $this->assertSame(1, $json['destinations'][0]['hotels']);
    }

    public function test_tyt_select_hotels_come_first_among_equal_matches(): void
    {
        $jaipur = $this->city('Jaipur', 'Rajasthan');
        $this->hotel($jaipur, 'Palace Five', ['star_rating' => 5]);
        $this->hotel($jaipur, 'Palace Three', ['star_rating' => 3, 'is_featured' => true]);

        $hotels = $this->getJson(route('hotels.search-suggestions', ['q' => 'palace']))->json('hotels');

        $this->assertSame(['Palace Three', 'Palace Five'], array_column($hotels, 'title'));
        $this->assertTrue($hotels[0]['select']);
        $this->assertFalse($hotels[1]['select']);
    }

    public function test_the_city_guests_book_comes_first_among_equal_matches(): void
    {
        Mail::fake();
        $big = $this->city('Mandawa', 'Rajasthan');
        $booked = $this->city('Mandi', 'Himachal Pradesh');
        foreach (range(1, 3) as $i) {
            $this->hotel($big, 'Haveli '.$i);
        }
        $hotel = $this->hotel($booked, 'Valley Stay');

        // Without bookings the city with more hotels is first.
        $this->assertSame(['Mandawa', 'Mandi'], array_column($this->getJson(route('hotels.search-suggestions', ['q' => 'mand']))->json('destinations'), 'name'));

        Booking::create([
            'reference' => 'TYTPOPULAR1', 'user_id' => User::factory()->create()->id, 'vertical' => 'hotel',
            'hotel_id' => $hotel->id, 'lead_guest_name' => 'Guest', 'base_amount' => 1000,
            'total_amount' => 1000, 'status' => 'confirmed',
        ]);
        cache()->flush();

        $this->assertSame(['Mandi', 'Mandawa'], array_column($this->getJson(route('hotels.search-suggestions', ['q' => 'mand']))->json('destinations'), 'name'));
    }
}
