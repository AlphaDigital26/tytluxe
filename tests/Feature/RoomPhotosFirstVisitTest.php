<?php

namespace Tests\Feature;

use App\Http\Controllers\HotelController;
use App\Jobs\PrefetchRoomPhotos;
use App\Models\Destination;
use App\Models\Hotel;
use App\Models\RoomType;
use App\Services\TripJack\TripJackHotelSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Room photos on a guest's first visit: the hotel page asks for photos it
 * doesn't have yet (read from TripJack at most once a day per hotel), and
 * search results queue the hotels shown.
 */
class RoomPhotosFirstVisitTest extends TestCase
{
    use RefreshDatabase;

    private function hotel(array $extra = []): Hotel
    {
        $dest = Destination::create(['name' => 'Goa', 'slug' => 'goa', 'country' => 'India', 'type' => 'city', 'for' => ['hotel'], 'is_active' => true]);

        return Hotel::create($extra + [
            'destination_id' => $dest->id, 'title' => 'The Westin Goa', 'slug' => 'the-westin-goa', 'description' => 'x',
            'category' => 'city_luxury', 'address' => 'Goa', 'star_rating' => 5, 'price_from' => 0,
            'source' => 'tripjack', 'tripjack_hotel_id' => '100000488204', 'is_active' => true,
        ]);
    }

    private function fakeTripJack(): void
    {
        $photo = fn (string $name) => ['hero_image' => true, 'links' => ['XXL' => ['href' => "https://img.example/{$name}.jpg"]]];
        Http::fake([
            '*fetch-hotel-content*' => Http::response(['hotels' => [[
                'tjHotelId' => '100000488204',
                'rooms' => [
                    '10024534556' => ['id' => '10024534556', 'name' => 'King Room, Forest View', 'images' => [$photo('king-forest')]],
                    '0' => ['id' => '0', 'name' => 'Run of House', 'images' => [$photo('roh')]],
                ],
            ]]]),
            '*static-detail*' => Http::response(['rooms' => []]),
            '*/hotel/pricing' => Http::response([
                'hotelId' => '100000488204', 'hotelName' => 'The Westin Goa', 'reviewHash' => 'h', 'correlationId' => 'c', 'status' => ['success' => true],
                'options' => [[
                    'optionId' => 'o1', 'optionType' => 'SRSM',
                    'roomInfo' => [['id' => '10024534556', 'name' => 'King Room Forest View', 'adults' => 2]],
                    'inclusions' => [], 'mealBasis' => 'Breakfast',
                    'pricing' => ['totalPrice' => 30000, 'basePrice' => 30000, 'discount' => 0, 'taxes' => 0, 'mf' => 0, 'mft' => 0, 'currency' => 'INR'],
                    'compliance' => ['panRequired' => false, 'passportRequired' => false],
                    'cancellation' => ['isRefundable' => false, 'penalties' => []],
                ]],
            ]),
        ]);
    }

    public function test_page_marks_a_room_without_photo_and_the_endpoint_fetches_it_once_a_day(): void
    {
        $hotel = $this->hotel();
        $this->fakeTripJack();
        $in = now()->addDays(20)->toDateString();
        $out = now()->addDays(21)->toDateString();

        // First visit: no saved room yet → the card waits for its photo.
        $html = $this->get("/hotels/{$hotel->slug}?check_in={$in}&check_out={$out}&adults=2&rooms=1")->assertOk()->getContent();
        $this->assertStringContainsString('hd-room-card-gallery hd-room-photo-pending', $html);
        $this->assertStringContainsString('data-room-codes="10024534556"', $html);
        $this->assertStringContainsString('data-room-photos-url="'.route('hotel.room-photos', $hotel->slug).'"', $html);

        // The page asks: TripJack is read now and the photo comes back.
        $this->getJson(route('hotel.room-photos', $hotel->slug))
            ->assertOk()
            ->assertJsonPath('rooms.10024534556.images.0', 'https://img.example/king-forest.jpg')
            ->assertJsonMissingPath('rooms.0');
        $this->assertFalse(RoomType::where('tripjack_room_code', '0')->exists()); // id 0 is no room

        // Asked again the same day: no second TripJack read.
        $contentCalls = fn () => collect(Http::recorded())->filter(fn ($pair) => str_contains($pair[0]->url(), 'fetch-hotel-content'))->count();
        $before = $contentCalls();
        $this->getJson(route('hotel.room-photos', $hotel->slug))->assertOk()->assertJsonPath('rooms.10024534556.images.0', 'https://img.example/king-forest.jpg');
        $this->assertSame($before, $contentCalls());

        // Next visit: the photo is there and nothing waits.
        $html = $this->get("/hotels/{$hotel->slug}?check_in={$in}&check_out={$out}&adults=2&rooms=1")->assertOk()->getContent();
        $this->assertStringNotContainsString('hd-room-photo-pending', $html);
        $this->assertStringContainsString('https://img.example/king-forest.jpg', $html);
    }

    public function test_search_results_queue_only_hotels_not_refreshed_recently(): void
    {
        Queue::fake();
        $stale = $this->hotel(['rooms_synced_at' => now()->subDays(PrefetchRoomPhotos::FRESH_DAYS + 1)]);
        $fresh = Hotel::create($stale->only(['destination_id', 'description', 'category', 'address', 'star_rating', 'price_from', 'source', 'is_active'])
            + ['title' => 'Fresh', 'slug' => 'fresh', 'tripjack_hotel_id' => '1', 'rooms_synced_at' => now()->subDay()]);
        $never = Hotel::create($stale->only(['destination_id', 'description', 'category', 'address', 'star_rating', 'price_from', 'source', 'is_active'])
            + ['title' => 'Never', 'slug' => 'never', 'tripjack_hotel_id' => '2']);
        $doneToday = Hotel::create($stale->only(['destination_id', 'description', 'category', 'address', 'star_rating', 'price_from', 'source', 'is_active'])
            + ['title' => 'Today', 'slug' => 'today', 'tripjack_hotel_id' => '3']);
        Cache::put(HotelController::roomRefreshKey($doneToday), 1, now()->addDay());

        PrefetchRoomPhotos::dispatchFor(collect([$stale, $fresh, $never, $doneToday]));

        Queue::assertPushed(PrefetchRoomPhotos::class, function ($job) use ($stale, $never) {
            $ids = (fn () => $this->hotelIds)->call($job);

            return $ids === [$stale->id, $never->id];
        });
    }

    public function test_prefetch_job_reads_each_hotel_once_a_day(): void
    {
        $hotel = $this->hotel();
        $this->fakeTripJack();

        (new PrefetchRoomPhotos([$hotel->id]))->handle(app(TripJackHotelSync::class));
        $this->assertSame('https://img.example/king-forest.jpg', RoomType::where('tripjack_room_code', '10024534556')->value('image_path'));
        $this->assertTrue(Cache::has(HotelController::roomRefreshKey($hotel)));

        $calls = count(Http::recorded());
        (new PrefetchRoomPhotos([$hotel->id]))->handle(app(TripJackHotelSync::class));
        $this->assertSame($calls, count(Http::recorded()));
    }
}
