<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Hotel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The hotel page opens without waiting for TripJack: its rooms and the
 * booking card's price are fetched right after (HotelController::hotelRooms),
 * so a slow TripJack answer never holds a PHP worker for the whole page.
 */
class HotelRatesDeferredTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotel;

    private string $query;

    private $pricingReply;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.tripjack.defer_hotel_rates' => true]);

        $destination = Destination::create(['name' => 'Goa', 'slug' => 'goa', 'country' => 'India', 'type' => 'city', 'for' => ['hotel'], 'is_active' => true]);
        $this->hotel = Hotel::create([
            'destination_id' => $destination->id, 'title' => 'Deferred Hotel', 'slug' => 'deferred-hotel', 'description' => 'x',
            'category' => 'city_luxury', 'address' => 'Goa', 'star_rating' => 5, 'price_from' => 0,
            'source' => 'tripjack', 'tripjack_hotel_id' => '888888888', 'is_active' => true,
        ]);
        $in = now()->addDays(20)->toDateString();
        $out = now()->addDays(21)->toDateString();
        $this->query = "check_in={$in}&check_out={$out}&adults=2&rooms=1";

        $this->pricingReply = Http::response([
            'hotelId' => '888888888', 'hotelName' => 'Deferred Hotel', 'reviewHash' => 'h', 'correlationId' => 'c', 'status' => ['success' => true],
            'options' => [[
                'optionId' => 'opt1', 'optionType' => 'SRSM',
                'roomInfo' => [['id' => '100', 'name' => 'Ocean King Room', 'adults' => 2]],
                'inclusions' => [], 'mealBasis' => 'Breakfast',
                'pricing' => ['totalPrice' => 10000, 'basePrice' => 10000, 'discount' => 0, 'taxes' => 0, 'mf' => 0, 'mft' => 0, 'currency' => 'INR'],
                'compliance' => ['panRequired' => false, 'passportRequired' => false],
                'cancellation' => ['isRefundable' => true, 'penalties' => []],
            ]],
        ], 200);
    }

    public function test_page_opens_without_calling_tripjack_for_prices(): void
    {
        Http::fake(['*/hotel/pricing' => $this->pricingReply]);
        // The room-type sync is a queued job on the live site, not part of the page.
        \Illuminate\Support\Facades\Queue::fake();

        $html = $this->get("/hotels/{$this->hotel->slug}?{$this->query}")->assertOk()->getContent();

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/hotel/pricing'));
        $this->assertStringContainsString('id="hdRatesLoading"', $html);
        $this->assertStringContainsString('Checking live prices for your dates', $html);
        $this->assertStringNotContainsString('Ocean King Room', $html);
        $this->assertMatchesRegularExpression('#data-rooms-url="'.preg_quote(route('hotel.rooms', $this->hotel->slug), '#').'\?[^"]*check_in=#', $html);
    }

    public function test_rooms_endpoint_returns_the_priced_rooms_and_card(): void
    {
        Http::fake(['*/hotel/pricing' => $this->pricingReply]);
        $response = $this->getJson("/hotels/{$this->hotel->slug}/rooms?{$this->query}")->assertOk();

        $this->assertStringContainsString('Ocean King Room', $response->json('rooms'));
        // Login to Book comes back to the hotel page, not to this endpoint.
        $this->assertStringContainsString('login?redirect=%2Fhotels%2Fdeferred-hotel%3F', $response->json('rooms'));
        $this->assertStringNotContainsString('deferred-hotel%2Frooms', $response->json('rooms'));
        $this->assertStringNotContainsString('hdRatesLoading', $response->json('rooms'));
        $this->assertStringContainsString('id="hdBookCardPrice"', $response->json('card'));
        $this->assertStringContainsString('Ocean King Room', $response->json('card'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        // The booking step reads this pricing session.
        $this->assertSame('888888888', session('tripjack_pricing.888888888.hid'));
    }

    public function test_rooms_endpoint_shows_the_tripjack_failure_message(): void
    {
        Http::fake(['*/hotel/pricing' => Http::response(['status' => ['success' => false], 'errors' => [['message' => 'down']]], 500)]);

        $rooms = $this->getJson("/hotels/{$this->hotel->slug}/rooms?{$this->query}")->assertOk()->json('rooms');

        $this->assertStringContainsString('Live rates are temporarily unavailable', $rooms);
    }

    public function test_without_dates_nothing_is_deferred(): void
    {
        $html = $this->get("/hotels/{$this->hotel->slug}")->assertOk()->getContent();

        $this->assertStringNotContainsString('id="hdRatesLoading"', $html);
        $this->assertStringNotContainsString('data-rooms-url=', $html);
        $this->assertStringContainsString('Search dates for Goa', $html);
    }
}
