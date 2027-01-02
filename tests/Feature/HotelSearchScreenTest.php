<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Hotel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * A hotel search not priced yet shows a "Searching" screen at once, which
 * asks for the results (?searching=1) and stays up until they arrive,
 * instead of a blank page while TripJack prices the city.
 */
class HotelSearchScreenTest extends TestCase
{
    use RefreshDatabase;

    private string $query;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.tripjack.search_screen' => true]);

        $city = Destination::create(['name' => 'Jaipur', 'slug' => 'jaipur', 'state' => 'Rajasthan', 'country' => 'India', 'type' => 'city', 'for' => ['hotel'], 'is_active' => true]);
        Hotel::create([
            'destination_id' => $city->id, 'title' => 'Pink City Palace', 'slug' => 'pink-city-palace', 'description' => 'x',
            'category' => 'city_luxury', 'address' => 'Jaipur', 'star_rating' => 5, 'price_from' => 0,
            'source' => 'tripjack', 'tripjack_hotel_id' => '555555555', 'is_active' => true,
        ]);
        $in = now()->addDays(20)->toDateString();
        $out = now()->addDays(22)->toDateString();
        $this->query = "destination=Jaipur&dest=jaipur&check_in={$in}&check_out={$out}&adults=2&rooms=1";

        Http::fake(['*/hotel/listing' => Http::response(['hotels' => [[
            'hotelId' => '555555555',
            'options' => [['optionId' => 'o1', 'mealBasis' => 'Breakfast', 'pricing' => ['totalPrice' => 9000, 'currency' => 'INR'], 'cancellation' => ['isRefundable' => true]]],
        ]]], 200)]);
    }

    private function listingCalls(): int
    {
        return Http::recorded(fn ($request) => str_contains($request->url(), '/hotel/listing'))->count();
    }

    public function test_a_new_search_shows_the_searching_screen_without_asking_tripjack(): void
    {
        $response = $this->get("/hotels?{$this->query}")->assertOk();

        $response->assertSee('Finding the best hotels in Jaipur');
        $this->assertStringContainsString('searching=1', $response->getContent());
        $this->assertStringContainsString('noindex', $response->getContent());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame(0, $this->listingCalls());
    }

    public function test_the_screen_asks_for_the_results_which_are_priced_then(): void
    {
        $first = $this->get("/hotels?{$this->query}&searching=1")->assertOk();
        $html = $first->getContent();

        $this->assertSame(1, $this->listingCalls());
        $this->assertStringContainsString('Pink City Palace', $html);
        $this->assertStringNotContainsString('Finding the best hotels in', $html);
        // Page and filter links don't carry the screen's marker.
        $this->assertDoesNotMatchRegularExpression('/href="[^"]*searching=1/', $html);

        // Same search again (a filter, page 2, Back): already priced, no screen.
        // (The browser sends its session cookie back; the test client must be told.)
        $sessionCookie = $first->getCookie(config('session.cookie'));
        $again = $this->withCookie($sessionCookie->getName(), $sessionCookie->getValue())
            ->get("/hotels?{$this->query}&sort=stars")->assertOk()->getContent();
        $this->assertStringContainsString('Pink City Palace', $again);
        $this->assertSame(1, $this->listingCalls());
    }

    public function test_search_engines_get_the_results_directly(): void
    {
        $html = $this->withHeader('User-Agent', 'Googlebot/2.1')->get("/hotels?{$this->query}")->assertOk()->getContent();

        $this->assertStringNotContainsString('Finding the best hotels in', $html);
        $this->assertStringContainsString('Pink City Palace', $html);
    }

    public function test_no_screen_without_dates(): void
    {
        $this->get('/hotels?destination=Jaipur&dest=jaipur')->assertOk()->assertDontSee('Finding the best hotels in');
    }
}
