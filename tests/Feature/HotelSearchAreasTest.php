<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Hotel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Hotel search box: areas of a city, other city names, countries, word-start matching. */
class HotelSearchAreasTest extends TestCase
{
    use RefreshDatabase;

    protected function city(string $name, string $state, string $country = 'India'): Destination
    {
        return Destination::create(['name' => $name, 'slug' => \Illuminate\Support\Str::slug($name).'-t', 'state' => $state, 'country' => $country, 'type' => 'city', 'for' => ['hotel'], 'is_active' => true]);
    }

    protected function hotel(Destination $city, string $title, string $address): Hotel
    {
        return Hotel::create([
            'destination_id' => $city->id, 'title' => $title, 'slug' => \Illuminate\Support\Str::slug($title),
            'description' => 'x', 'address' => $address, 'star_rating' => 4, 'price_from' => 0,
            'source' => 'manual', 'is_active' => true,
        ]);
    }

    public function test_a_star_rating_switched_on_shows_in_the_search_box_at_once(): void
    {
        $shillong = $this->city('Shillong', 'Meghalaya');
        $hotel = $this->hotel($shillong, 'Pristine Pavilion Hotel', 'Police Bazar, Shillong');
        $hotel->update(['star_rating' => 2]);
        \App\Models\Setting::setJson('hotel_listing.allowed_star_ratings', [3, 4, 5]);

        $names = fn () => collect($this->getJson('/hotels/search-suggestions?q=pristine pavil')->assertOk()->json('hotels'))->pluck('title')->all();
        $this->assertNotContains('Pristine Pavilion Hotel', $names());

        // Admin switches 2-star hotels on: the answer kept from a moment ago is not used.
        \App\Models\Setting::setJson('hotel_listing.allowed_star_ratings', [2, 3, 4, 5]);
        Hotel::bumpVisibilityVersion();
        $this->assertContains('Pristine Pavilion Hotel', $names());
    }

    public function test_an_area_is_suggested_with_its_city(): void
    {
        $mumbai = $this->city('Mumbai', 'Maharashtra');
        $this->hotel($mumbai, 'Sea Breeze', '12 Gokhale Road, Dadar West, Mumbai');
        $this->hotel($mumbai, 'Park Inn', '4 Ranade Road, Dadar West, Mumbai');

        $dest = collect($this->getJson('/hotels/search-suggestions?q=dadar')->assertOk()->json('destinations'));
        $area = $dest->firstWhere('name', 'Dadar West');
        $this->assertNotNull($area);
        $this->assertSame('Area in Mumbai, Maharashtra', $area['subtitle']);
        $this->assertStringStartsWith('area:'.$mumbai->id.':', $area['slug']);
    }

    public function test_searching_an_area_lists_only_its_hotels(): void
    {
        Http::fake();
        $mumbai = $this->city('Mumbai', 'Maharashtra');
        $this->hotel($mumbai, 'Sea Breeze', '12 Gokhale Road, Dadar West, Mumbai');
        $this->hotel($mumbai, 'Hill Top', '9 Link Road, Andheri East, Mumbai');

        $this->get('/hotels?destination=Dadar+West&dest='.urlencode('area:'.$mumbai->id.':Dadar West'))
            ->assertOk()->assertSee('Sea Breeze')->assertDontSee('Hill Top');

        // Typed without picking a suggestion.
        $this->get('/hotels?destination=andheri')->assertOk()->assertSee('Hill Top')->assertDontSee('Sea Breeze');
    }

    public function test_other_city_names_and_word_start_matching(): void
    {
        $varanasi = $this->city('Varanasi', 'Uttar Pradesh');
        $this->hotel($varanasi, 'Ghat View', 'Assi Ghat, Varanasi');
        $italy = $this->city('San Pancrazio Salentino', 'Br', 'Italy');
        $this->hotel($italy, 'Villa Sole', 'Via Roma, San Pancrazio Salentino');
        $delhi = $this->city('New Delhi', 'Delhi');
        $this->hotel($delhi, 'Capital Stay', 'Connaught Place, New Delhi');

        $names = fn (string $q) => collect($this->getJson('/hotels/search-suggestions?q='.urlencode($q))->json('destinations'))->pluck('name');

        $this->assertContains('Varanasi', $names('banaras'));
        $this->assertContains('New Delhi', $names('ncr'));
        $this->assertNotContains('San Pancrazio Salentino', $names('ncr'));
    }

    public function test_country_comes_before_its_cities(): void
    {
        $bangkok = $this->city('Bangkok', 'Bangkok', 'Thailand');
        $this->hotel($bangkok, 'River Palace', 'Sukhumvit, Bangkok');

        $dest = collect($this->getJson('/hotels/search-suggestions?q=thai')->json('destinations'));
        $this->assertSame('Thailand', $dest->first()['name']);
        $this->assertSame('country:Thailand', $dest->first()['slug']);
    }
}
