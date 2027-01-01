<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Hotel;
use App\Models\User;
use App\Services\HotelPricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Hotel page: rooms of a multi-room search shown like TripJack's portal —
 * "2 x Room" for the same room in every room, and a "Room Combo" card for an
 * option that mixes room types.
 */
class HotelRoomComboTest extends TestCase
{
    use RefreshDatabase;

    public function test_same_rooms_show_a_count_and_mixed_rooms_show_a_combo(): void
    {
        $this->actingAs(User::factory()->create());
        $destination = Destination::create(['name' => 'Dubai', 'slug' => 'dubai', 'country' => 'UAE', 'type' => 'city', 'for' => ['hotel'], 'is_active' => true]);
        $hotel = Hotel::create([
            'destination_id' => $destination->id, 'title' => 'Combo Hotel', 'slug' => 'combo-hotel', 'description' => 'x',
            'category' => 'city_luxury', 'address' => 'Dubai', 'star_rating' => 5, 'price_from' => 0,
            'source' => 'tripjack', 'tripjack_hotel_id' => '888888888', 'is_active' => true,
        ]);

        $option = fn (string $id, array $rooms, float $price) => [
            'optionId' => $id, 'optionType' => count(array_unique(array_column($rooms, 'name'))) > 1 ? 'CRSM' : 'SRSM',
            'roomInfo' => $rooms, 'inclusions' => [], 'mealBasis' => 'Breakfast',
            'pricing' => ['totalPrice' => $price, 'basePrice' => $price, 'discount' => 0, 'taxes' => 0, 'mf' => 0, 'mft' => 0, 'currency' => 'INR'],
            'compliance' => ['panRequired' => true, 'passportRequired' => false],
            'cancellation' => ['isRefundable' => true, 'penalties' => []],
        ];
        Http::fake(['*/hotel/pricing' => Http::response([
            'hotelId' => '888888888', 'hotelName' => 'Combo Hotel', 'reviewHash' => 'h', 'correlationId' => 'c', 'status' => ['success' => true],
            'options' => [
                $option('same', [['id' => 'd', 'name' => 'Deluxe City View Double', 'adults' => 2], ['id' => 'd', 'name' => 'Deluxe City View Double', 'adults' => 3]], 30000),
                $option('combo', [['id' => 'd', 'name' => 'Deluxe City View Double', 'adults' => 2], ['id' => 't', 'name' => 'Deluxe City View Triple', 'adults' => 3]], 32000),
                // The same combo from another supplier, costlier: under "More options".
                $option('combo-2', [['id' => 'd', 'name' => 'Deluxe City View Double', 'adults' => 2], ['id' => 't', 'name' => 'Deluxe City View Triple', 'adults' => 3]], 33000),
            ],
        ], 200)]);

        $in = now()->addDays(20)->toDateString();
        $out = now()->addDays(21)->toDateString();
        $html = $this->get("/hotels/{$hotel->slug}?check_in={$in}&check_out={$out}&adults=5&rooms=2&room_config=2%7C3")->assertOk()->getContent();

        $this->assertStringContainsString('2 x Deluxe City View Double', $html);
        $this->assertStringContainsString('/room/night', $html);

        // The combo: each room on its own line with half the price, then the combo total.
        $combo = HotelPricingService::price(32000, 2)['customer_price'];
        $this->assertStringContainsString('Room Combo <em>for 5 guests</em>', $html);
        $this->assertStringContainsString('Deluxe City View Triple', $html);
        $this->assertStringContainsString('INR '.number_format($combo / 2).'</strong>', $html);
        $this->assertStringContainsString('Total price for combo', $html);
        $this->assertStringContainsString('Select Combo', $html);
        $this->assertStringContainsString('value="combo"', $html);
        $this->assertSame(1, substr_count($html, 'hd-combo-card'));

        // The costlier copy is still bookable, hidden under "More options (1)",
        // and not counted again.
        $this->assertStringContainsString('More options (1)', $html);
        $this->assertStringContainsString('value="combo-2"', $html);
        $this->assertSame(1, substr_count($html, 'hd-combo-row hd-rate-extra'));
        $this->assertStringContainsString('data-total="2"', $html);
    }
}
