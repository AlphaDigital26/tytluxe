<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Hotel;
use App\Models\HotelArea;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Areas and landmarks from OpenStreetMap: found per city, suggested, and "hotels within 5 km" on the results page. */
class HotelAreasNearbyTest extends TestCase
{
    use RefreshDatabase;

    private Destination $goa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->goa = Destination::create(['name' => 'Anjuna', 'slug' => 'anjuna', 'state' => 'Goa', 'country' => 'India', 'type' => 'city', 'for' => ['hotel'], 'is_active' => true]);
    }

    /** A hotel about $km kilometres north of Baga (15.5560, 73.7517). */
    protected function hotel(string $title, float $km, array $extra = []): Hotel
    {
        static $n = 0;
        $n++;

        return Hotel::create($extra + [
            'destination_id' => $this->goa->id, 'title' => $title, 'slug' => 'n-'.$n, 'description' => 'x', 'category' => 'beach_resort',
            'address' => 'Goa', 'star_rating' => 4, 'price_from' => 0, 'source' => 'tripjack', 'tripjack_hotel_id' => (string) (9000 + $n), 'is_active' => true,
            'lat' => 15.5560 + $km / 111.32, 'lng' => 73.7517,
        ]);
    }

    protected function baga(int $hotelsNearby = 6, array $extra = []): HotelArea
    {
        return HotelArea::create($extra + ['osm_key' => 'node/1', 'destination_id' => $this->goa->id, 'name' => 'Baga', 'kind' => 'area', 'lat' => 15.5560, 'lng' => 73.7517, 'hotels_nearby' => $hotelsNearby]);
    }

    public function test_a_citys_areas_and_landmarks_are_found_on_the_map(): void
    {
        foreach (range(1, 5) as $i) {
            $this->hotel('Beach Hotel '.$i, $i * 0.5);
        }
        Http::fake(['overpass-api.de/*' => Http::response(['elements' => [
            ['type' => 'node', 'id' => 11, 'lat' => 15.5560, 'lon' => 73.7517, 'tags' => ['place' => 'locality', 'name' => 'Baga']],
            ['type' => 'way', 'id' => 12, 'center' => ['lat' => 15.5600, 'lon' => 73.7500], 'tags' => ['natural' => 'beach', 'name' => 'Baga Beach']],
            ['type' => 'node', 'id' => 13, 'lat' => 15.38, 'lon' => 73.83, 'tags' => ['aeroway' => 'aerodrome', 'iata' => 'GOI', 'name' => 'Dabolim Airport']],
            ['type' => 'node', 'id' => 14, 'lat' => 15.55, 'lon' => 73.75, 'tags' => ['tourism' => 'attraction', 'name' => 'बागा']], // no English name: skipped
            ['type' => 'node', 'id' => 15, 'lat' => 15.55, 'lon' => 73.75, 'tags' => ['place' => 'suburb', 'name' => 'Anjuna']],  // the city itself: skipped
        ]])]);

        $this->artisan('hotels:sync-areas')->assertSuccessful();

        $this->assertSame(['Baga', 'Baga Beach', 'Dabolim Airport'], HotelArea::orderBy('name')->pluck('name')->all());
        $this->assertSame('beach', HotelArea::where('osm_key', 'way/12')->value('kind'));
        $this->assertSame('airport', HotelArea::where('osm_key', 'node/13')->value('kind'));
        $this->assertSame(5, HotelArea::where('osm_key', 'node/11')->value('hotels_nearby'));
        $this->assertSame(0, HotelArea::where('osm_key', 'node/13')->value('hotels_nearby')); // 20 km away
        $this->assertNotNull($this->goa->fresh()->areas_synced_at);
        Http::assertSent(fn ($r) => str_contains($r['data'], 'aerodrome') && $r->hasHeader('User-Agent', 'hotel-area-sync/1.0'));

        // Done for this month: the next run leaves it alone.
        $this->artisan('hotels:sync-areas')->expectsOutput('No city is due.')->assertSuccessful();
    }

    public function test_a_busy_map_service_is_tried_again_later(): void
    {
        foreach (range(1, 5) as $i) {
            $this->hotel('Beach Hotel '.$i, 1);
        }
        Http::fake(['overpass-api.de/*' => Http::response(['elements' => [], 'remark' => 'runtime error: Query timed out in "query" at line 3'])]);

        $this->artisan('hotels:sync-areas')->assertFailed();
        $this->assertNull($this->goa->fresh()->areas_synced_at);
    }

    public function test_places_with_enough_hotels_are_suggested_and_hidden_ones_are_not(): void
    {
        $this->hotel('Beach Hotel', 1);
        $this->baga(6);
        HotelArea::create(['osm_key' => 'node/2', 'destination_id' => $this->goa->id, 'name' => 'Bagacho Vaddo', 'kind' => 'area', 'lat' => 15.55, 'lng' => 73.75, 'hotels_nearby' => 2]);
        HotelArea::create(['osm_key' => 'node/3', 'destination_id' => $this->goa->id, 'name' => 'Baga Creek', 'kind' => 'landmark', 'lat' => 15.55, 'lng' => 73.75, 'hotels_nearby' => 9, 'is_hidden' => true]);

        $json = $this->getJson(route('hotels.search-suggestions', ['q' => 'baga']))->assertOk()->json('destinations');
        $baga = collect($json)->firstWhere('name', 'Baga');

        $this->assertSame('place:'.HotelArea::where('name', 'Baga')->value('id'), $baga['slug']);
        $this->assertSame('area', $baga['type']);
        $this->assertSame('Area in Anjuna, Goa', $baga['subtitle']);
        $this->assertSame(6, $baga['hotels']);
        $this->assertNotContains('Bagacho Vaddo', array_column($json, 'name')); // fewer than 5 hotels nearby
        $this->assertNotContains('Baga Creek', array_column($json, 'name'));    // hidden by staff
    }

    public function test_picking_a_place_lists_the_hotels_within_5_km_closest_first(): void
    {
        $this->hotel('Far Hotel', 4.5);
        $this->hotel('Near Hotel', 0.3);
        $this->hotel('Too Far Hotel', 6);
        $baga = $this->baga();

        $this->get(route('hotels', ['destination' => 'Baga', 'dest' => $baga->searchKey()]))->assertOk()
            ->assertSeeInOrder(['Near Hotel', '300 m from Baga', 'Far Hotel', '4.5 km from Baga'])
            ->assertDontSee('Too Far Hotel');
    }

    public function test_tyt_select_hotels_still_come_first_near_a_place(): void
    {
        $this->hotel('Near Hotel', 0.3);
        $this->hotel('Picked Hotel', 3, ['is_featured' => true]);
        $baga = $this->baga();

        $this->get(route('hotels', ['destination' => 'Baga', 'dest' => $baga->searchKey()]))
            ->assertSeeInOrder(['Picked Hotel', 'Near Hotel']);
    }

    public function test_a_place_typed_without_picking_it_is_searched(): void
    {
        $this->hotel('Near Hotel', 0.3);
        $this->hotel('Too Far Hotel', 6);
        $this->baga();

        $this->get(route('hotels', ['destination' => 'Baga']))->assertOk()
            ->assertSee('Near Hotel')->assertSee('from Baga')
            ->assertDontSee('Too Far Hotel');
    }
}
