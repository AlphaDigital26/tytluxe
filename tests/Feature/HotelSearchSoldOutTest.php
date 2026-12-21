<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Hotel;
use App\Services\TripJack\TripJackListingSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TripJack answering "All requested hotels are sold out…" (seen live,
 * 2026-12-21) is no outage: the guest is told it's sold out, not that live
 * pricing is down.
 */
class HotelSearchSoldOutTest extends TestCase
{
    use RefreshDatabase;

    protected function search(?array $firstError): \Illuminate\Testing\TestResponse
    {
        $kuta = Destination::create(['name' => 'Kuta', 'slug' => 'kuta', 'state' => 'Bali', 'country' => 'Indonesia', 'type' => 'city', 'for' => ['hotel'], 'is_active' => true]);
        Hotel::create([
            'destination_id' => $kuta->id, 'title' => 'The Anvaya Beach Resort', 'slug' => 'anvaya', 'description' => 'x', 'category' => 'city_luxury',
            'address' => 'Kuta', 'star_rating' => 5, 'price_from' => 0, 'source' => 'tripjack', 'tripjack_hotel_id' => '100002294391', 'is_active' => true,
        ]);
        $this->mock(TripJackListingSearch::class, fn ($m) => $m->shouldReceive('searchCity')->andReturn([
            'correlationId' => 'c1', 'options' => collect(), 'batches' => 1, 'failedBatches' => 1, 'firstError' => $firstError,
        ]));

        return $this->get(route('hotels', [
            'hotel' => 'anvaya', 'check_in' => now()->addDays(10)->toDateString(), 'check_out' => now()->addDays(11)->toDateString(),
            'adults' => 2, 'children' => 0, 'rooms' => 1,
        ]));
    }

    public function test_sold_out_says_sold_out(): void
    {
        $this->search(['message' => 'All requested hotels are sold out for the selected dates and occupancy. Try different dates or hotels.', 'status' => 200, 'errorCode' => null])
            ->assertOk()
            ->assertSee('This hotel is sold out for these dates and guests')
            ->assertDontSee('Live pricing is temporarily unavailable');
    }

    public function test_a_real_failure_still_says_live_pricing_is_unavailable(): void
    {
        $this->search(null)
            ->assertOk()
            ->assertSee('Live pricing is temporarily unavailable');
    }
}
