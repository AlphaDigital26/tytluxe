<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Hotel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The search box with the search engine (Meilisearch) set up; its answers are faked here. */
class HotelSearchEngineTest extends TestCase
{
    use RefreshDatabase;

    protected function city(string $name, string $state): Destination
    {
        return Destination::create(['name' => $name, 'slug' => \Illuminate\Support\Str::slug($name), 'state' => $state, 'country' => 'India', 'type' => 'city', 'for' => ['hotel'], 'is_active' => true]);
    }

    protected function hotel(Destination $d, string $title, array $extra = []): Hotel
    {
        static $n = 0;
        $n++;

        return Hotel::create($extra + [
            'destination_id' => $d->id, 'title' => $title, 'slug' => 'e-'.$n, 'description' => 'x', 'category' => 'city_luxury',
            'address' => $d->name, 'star_rating' => 4, 'price_from' => 0, 'source' => 'tripjack', 'tripjack_hotel_id' => (string) (7000 + $n), 'is_active' => true,
        ]);
    }

    protected function useEngine(): void
    {
        config(['services.meilisearch.host' => 'http://meili.test', 'services.meilisearch.key' => 'test-key', 'services.meilisearch.prefix' => 't_']);
    }

    public function test_a_typo_finds_the_city_and_hotel_the_engine_matched(): void
    {
        $jaipur = $this->city('Jaipur', 'Rajasthan');
        $hotel = $this->hotel($jaipur, 'Rambagh Palace');
        $this->useEngine();
        Http::fake(['meili.test/multi-search' => Http::response(['results' => [
            ['hits' => [
                ['id' => 'c'.$jaipur->id, 'type' => 'city', 'destination_id' => $jaipur->id, 'name' => 'Jaipur', 'state' => 'Rajasthan', 'country' => 'India', 'hotels' => 1],
                ['id' => 'sx', 'type' => 'state', 'destination_id' => 0, 'name' => 'Rajasthan', 'state' => 'Rajasthan', 'country' => 'India', 'hotels' => 1],
            ]],
            ['hits' => [['id' => $hotel->id]]],
        ]])]);

        $json = $this->getJson(route('hotels.search-suggestions', ['q' => 'jaipr']))->assertOk()->json();

        $this->assertContains('Jaipur', array_column($json['destinations'], 'name'));
        $this->assertContains('state:Rajasthan|India', array_column($json['destinations'], 'slug'));
        $this->assertSame('Rambagh Palace', $json['hotels'][0]['title']);
        Http::assertSent(fn (Request $r) => $r->url() === 'http://meili.test/multi-search'
            && $r->hasHeader('Authorization', 'Bearer test-key')
            && $r['queries'][0]['indexUid'] === 't_places' && $r['queries'][1]['q'] === 'jaipr');
    }

    public function test_the_engines_best_match_stays_first(): void
    {
        $ajmer = $this->city('Ajmer', 'Rajasthan');
        $vinora = $this->hotel($ajmer, 'Hotel Lake Vinora', ['star_rating' => 3]);
        $other = $this->hotel($ajmer, 'Grand Lakeside', ['star_rating' => 5]);
        $this->useEngine();
        Http::fake(['meili.test/*' => Http::response(['results' => [['hits' => []], ['hits' => [['id' => $vinora->id], ['id' => $other->id]]]]])]);

        $hotels = $this->getJson(route('hotels.search-suggestions', ['q' => 'lake vinra']))->json('hotels');

        $this->assertSame(['Hotel Lake Vinora', 'Grand Lakeside'], array_column($hotels, 'title'));
    }

    public function test_a_hotel_switched_off_is_not_suggested_even_if_the_engine_still_has_it(): void
    {
        $jaipur = $this->city('Jaipur', 'Rajasthan');
        $hotel = $this->hotel($jaipur, 'Old Palace', ['is_active' => false]);
        $this->useEngine();
        Http::fake(['meili.test/*' => Http::response(['results' => [['hits' => []], ['hits' => [['id' => $hotel->id]]]]])]);

        $this->assertSame([], $this->getJson(route('hotels.search-suggestions', ['q' => 'old palace']))->json('hotels'));
    }

    public function test_when_the_engine_fails_the_box_searches_mysql_and_leaves_the_engine_alone_for_a_minute(): void
    {
        $this->hotel($this->city('Jaipur', 'Rajasthan'), 'Rambagh Palace');
        $this->useEngine();
        Http::fake(['meili.test/*' => Http::response('down', 503)]);

        $json = $this->getJson(route('hotels.search-suggestions', ['q' => 'jaipur']))->assertOk()->json();
        $this->assertSame('Jaipur', $json['destinations'][0]['name']);

        $this->getJson(route('hotels.search-suggestions', ['q' => 'rambagh']))->assertOk();
        Http::assertSentCount(1);
    }

    public function test_the_lists_are_sent_and_old_entries_removed(): void
    {
        $jaipur = $this->city('Jaipur', 'Rajasthan');
        $shown = $this->hotel($jaipur, 'Rambagh Palace', ['is_featured' => true]);
        $this->hotel($jaipur, 'Hidden Haveli', ['is_active' => false]);
        $this->useEngine();
        Http::fake(['meili.test/*' => Http::response(['taskUid' => 1], 202)]);

        $this->artisan('hotels:search-index', ['--fresh' => true])->assertSuccessful();

        $hotelDocs = collect(Http::recorded())->map(fn ($pair) => $pair[0])
            ->filter(fn (Request $r) => str_contains($r->url(), '/indexes/t_hotels/documents?primaryKey=id'))
            ->flatMap(fn (Request $r) => $r->data());
        $this->assertSame([$shown->id], $hotelDocs->pluck('id')->all());
        $this->assertSame(1, $hotelDocs->first()['is_featured']);
        // Name and address only: the city's hotels are added by the box itself.
        $this->assertArrayNotHasKey('city', $hotelDocs->first());
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/indexes/t_hotels/settings') && $r['searchableAttributes'] === ['title', 'address']);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/indexes/t_places/documents?primaryKey=id')
            && collect($r->data())->contains(fn ($d) => $d['type'] === 'state' && $d['name'] === 'Rajasthan' && $d['hotels'] === 1)
            && collect($r->data())->contains(fn ($d) => $d['type'] === 'city' && $d['destination_id'] === $jaipur->id));
        Http::assertSent(fn (Request $r) => $r->url() === 'http://meili.test/indexes/t_hotels/documents/delete' && str_starts_with($r['filter'], 'run != '));
    }

    public function test_the_next_run_sends_only_changed_hotels_and_removes_hidden_ones(): void
    {
        $jaipur = $this->city('Jaipur', 'Rajasthan');
        $hotel = $this->hotel($jaipur, 'Rambagh Palace');
        $this->useEngine();
        Http::fake(['meili.test/*' => Http::response(['taskUid' => 1], 202)]);
        $this->artisan('hotels:search-index')->assertSuccessful(); // first run: everything

        $this->travel(10)->minutes();
        $hotel->update(['is_active' => false]);
        Http::fake(['meili.test/*' => Http::response(['taskUid' => 2], 202)]);

        $this->artisan('hotels:search-index')->assertSuccessful();

        Http::assertSent(fn (Request $r) => $r->url() === 'http://meili.test/indexes/t_hotels/documents/delete-batch' && $r->data() === [$hotel->id]);
        Http::assertNotSent(fn (Request $r) => $r->url() === 'http://meili.test/indexes/t_hotels/documents/delete');
    }

    public function test_areas_and_landmarks_go_to_the_engine_and_come_back_as_places(): void
    {
        $goa = $this->city('Anjuna', 'Goa');
        $this->hotel($goa, 'Beach Hotel');
        $baga = \App\Models\HotelArea::create(['osm_key' => 'node/1', 'destination_id' => $goa->id, 'name' => 'Baga Beach', 'kind' => 'beach', 'lat' => 15.55, 'lng' => 73.75, 'hotels_nearby' => 7]);
        $this->useEngine();
        Http::fake(['meili.test/multi-search' => Http::response(['results' => [
            ['hits' => [['id' => 'p'.$baga->id, 'type' => 'beach', 'destination_id' => $goa->id, 'place_id' => $baga->id, 'name' => 'Baga Beach', 'hotels' => 7]]],
            ['hits' => []],
        ]]), 'meili.test/*' => Http::response(['taskUid' => 1], 202)]);

        $json = $this->getJson(route('hotels.search-suggestions', ['q' => 'bagga beach']))->json('destinations');
        $this->assertSame(['Baga Beach'], array_column($json, 'name'));
        $this->assertSame('Beach · Anjuna, Goa', $json[0]['subtitle']);

        $this->artisan('hotels:search-index', ['--fresh' => true])->assertSuccessful();
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/indexes/t_places/documents?primaryKey=id')
            && collect($r->data())->contains(fn ($d) => $d['id'] === 'p'.$baga->id && $d['type'] === 'beach' && $d['state'] === null));
    }

    public function test_without_a_host_nothing_is_sent(): void
    {
        Http::fake();
        $this->artisan('hotels:search-index')->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_a_city_switched_on_makes_the_next_scheduled_run_send_everything_again(): void
    {
        $this->useEngine();
        Http::fake(['meili.test/*' => Http::response(['taskUid' => 1], 202)]);
        $this->artisan('hotels:search-index')->expectsOutputToContain('Everything sent again')->assertSuccessful(); // first run is always full
        $this->artisan('hotels:search-index')->expectsOutputToContain('Changes sent')->assertSuccessful();

        // A new city (a region sync makes hundreds) asks for nothing.
        $this->city('Ajmer', 'Rajasthan');
        $this->artisan('hotels:search-index')->expectsOutputToContain('Changes sent')->assertSuccessful();

        // Switching a city off or on asks for a rebuild instead of queueing a job (it timed out on the queue).
        $udaipur = $this->city('Udaipur', 'Rajasthan');
        $udaipur->update(['is_active' => false]);
        $this->travel(\App\Services\Search\HotelSearchIndex::REBUILD_GAP_MINUTES + 1)->minutes();
        $this->artisan('hotels:search-index')->expectsOutputToContain('Everything sent again')->assertSuccessful();
        \Illuminate\Support\Facades\Queue::fake();
        $udaipur->update(['is_active' => true]);
        \Illuminate\Support\Facades\Queue::assertNothingPushed();

        // Not before the gap since the last rebuild, then once.
        $this->artisan('hotels:search-index')->expectsOutputToContain('Changes sent')->assertSuccessful();
        $this->travel(\App\Services\Search\HotelSearchIndex::REBUILD_GAP_MINUTES + 1)->minutes();
        $this->artisan('hotels:search-index')->expectsOutputToContain('Everything sent again')->assertSuccessful();
        $this->artisan('hotels:search-index')->expectsOutputToContain('Changes sent')->assertSuccessful();
    }

    public function test_small_words_are_left_out_when_matching_places_but_not_hotels(): void
    {
        $this->assertSame('phi phi', \App\Services\Search\HotelSearchIndex::placeQuery('the phi phi'));
        $this->assertSame('Zostel Goa', \App\Services\Search\HotelSearchIndex::placeQuery('Zostel Hotel Goa'));
        $this->assertSame('the', \App\Services\Search\HotelSearchIndex::placeQuery('the')); // nothing else left

        $this->useEngine();
        Http::fake(['meili.test/*' => Http::response(['results' => [['hits' => []], ['hits' => []]]])]);
        app(\App\Services\Search\HotelSearchIndex::class)->search('the phi phi');

        Http::assertSent(function (Request $request) {
            $queries = $request->data()['queries'] ?? [];

            return ($queries[0]['q'] ?? null) === 'phi phi' && ($queries[1]['q'] ?? null) === 'the phi phi';
        });
    }
}
