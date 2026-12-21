<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Hotel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Home page "Find Your Perfect Stay" tiles → /hotels?category=… */
class HotelCategoryListingTest extends TestCase
{
    use RefreshDatabase;

    protected function hotel(string $slug, string $category, string $citySlug = 'goa-cat'): Hotel
    {
        $destination = Destination::firstOrCreate(
            ['slug' => $citySlug],
            ['name' => ucfirst(strtok($citySlug, '-')), 'country' => 'India', 'type' => 'city', 'for' => ['hotel'], 'is_active' => true],
        );

        return Hotel::create([
            'destination_id' => $destination->id,
            'title' => 'Hotel '.$slug, 'slug' => $slug,
            'description' => 'x', 'category' => $category, 'address' => 'x',
            'star_rating' => 4, 'price_from' => 0, 'source' => 'tripjack',
            'tripjack_hotel_id' => 'tj-'.$slug, 'is_active' => true,
        ]);
    }

    public function test_home_tiles_link_to_their_category(): void
    {
        Http::fake();
        $html = $this->get('/')->assertOk()->getContent();
        foreach (['beach_resort', 'city_luxury', 'honeymoon', 'family_friendly'] as $cat) {
            $this->assertStringContainsString('hotels?category='.$cat, $html);
        }
    }

    public function test_category_lists_only_its_hotels_from_every_city(): void
    {
        $this->hotel('sea-one', 'beach_resort');
        $this->hotel('sea-two', 'beach_resort', 'kerala-cat');
        $this->hotel('tower', 'city_luxury');

        $this->get('/hotels?category=beach_resort')->assertOk()
            ->assertSee('Hotel sea-one')
            ->assertSee('Hotel sea-two')
            ->assertDontSee('Hotel tower')
            ->assertSee('Beach Resorts');
    }

    public function test_unknown_category_is_ignored(): void
    {
        $this->hotel('tower', 'city_luxury');

        $this->get('/hotels?category=nope')->assertOk()->assertDontSee('Hotel tower');
    }
}
