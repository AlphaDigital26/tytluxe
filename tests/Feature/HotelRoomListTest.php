<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Hotel;
use App\Support\RoomOptionGroups;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Hotel page room list, as on TripJack's own site: one card per room (by
 * TripJack's room id), the same offer from several suppliers shown once
 * (cheapest, the rest under "More options"), and the count of what's shown.
 */
class HotelRoomListTest extends TestCase
{
    use RefreshDatabase;

    private function option(string $id, ?string $roomId, string $name, string $meal, bool $refundable, float $price): array
    {
        return [
            'optionId' => $id, 'optionType' => 'SRSM',
            'roomInfo' => [array_filter(['id' => $roomId, 'name' => $name, 'adults' => 2], fn ($v) => $v !== null)],
            'inclusions' => [], 'mealBasis' => $meal,
            'pricing' => ['totalPrice' => $price, 'basePrice' => $price, 'discount' => 0, 'taxes' => 0, 'mf' => 0, 'mft' => 0, 'currency' => 'INR', 'customerPrice' => $price],
            'compliance' => ['panRequired' => false, 'passportRequired' => false],
            'cancellation' => ['isRefundable' => $refundable, 'penalties' => []],
        ];
    }

    private function liveOptions(): array
    {
        return [
            $this->option('k1', '100', 'King Room', 'Breakfast', false, 10000),
            // Same offer from another supplier, costlier: under "More options".
            $this->option('k2', '100', 'KING ROOM', 'Breakfast', false, 11000),
            // Same room (same id), another name and meal: own rate, same card.
            $this->option('k3', '100', 'Room, 1 King Bed', 'Room Only', true, 9000),
            $this->option('t1', '200', 'Twin Room', 'Breakfast', false, 12000),
            // No room id: grouped by name.
            $this->option('s1', null, 'Suite', 'Breakfast', true, 20000),
        ];
    }

    public function test_duplicate_offers_merge_and_cards_follow_the_room_id(): void
    {
        $groups = RoomOptionGroups::build(collect($this->liveOptions()));

        $this->assertSame(4, $groups['total']);
        $this->assertCount(3, $groups['entries']);
        $king = $groups['entries'][0];
        $this->assertSame('Room, 1 King Bed', $king['name']); // cheapest of the card names it
        $this->assertCount(2, $king['sets']);
        $this->assertSame(['k3'], $king['sets'][0]->pluck('optionId')->all());
        $this->assertSame(['k1', 'k2'], $king['sets'][1]->pluck('optionId')->all());
        $this->assertSame(['Breakfast' => 3, 'Room Only' => 1], $groups['mealPlans']->all());
    }

    public function test_hotel_page_shows_the_merged_list(): void
    {
        $destination = Destination::create(['name' => 'Goa', 'slug' => 'goa', 'country' => 'India', 'type' => 'city', 'for' => ['hotel'], 'is_active' => true]);
        $hotel = Hotel::create([
            'destination_id' => $destination->id, 'title' => 'List Hotel', 'slug' => 'list-hotel', 'description' => 'x',
            'category' => 'city_luxury', 'address' => 'Goa', 'star_rating' => 5, 'price_from' => 0,
            'source' => 'tripjack', 'tripjack_hotel_id' => '777777777', 'is_active' => true,
        ]);
        Http::fake(['*/hotel/pricing' => Http::response([
            'hotelId' => '777777777', 'hotelName' => 'List Hotel', 'reviewHash' => 'h', 'correlationId' => 'c', 'status' => ['success' => true],
            'options' => $this->liveOptions(),
        ], 200)]);

        $in = now()->addDays(20)->toDateString();
        $out = now()->addDays(21)->toDateString();
        $html = $this->get("/hotels/{$hotel->slug}?check_in={$in}&check_out={$out}&adults=2&rooms=1")->assertOk()->getContent();

        $this->assertStringContainsString('data-total="4"', $html);
        $this->assertStringContainsString('Showing results of 4 of 4 room options', $html);
        $this->assertSame(3, substr_count($html, 'class="hd-room-group-card"'));
        $this->assertSame(1, substr_count($html, 'More options (1)'));
        $this->assertSame(1, substr_count($html, 'hd-rate-row hd-rate-extra'));
        $this->assertSame(5, substr_count($html, 'name="option_id"') + substr_count($html, 'Login to Book'));
        $this->assertStringContainsString('<span>Breakfast</span>', $html);
        $this->assertMatchesRegularExpression('/<span>Breakfast<\/span>\s*<span class="hd-room-meal-opt-count">\(3\)<\/span>/', $html);
    }

    public function test_rate_row_is_short_as_on_tripjack(): void
    {
        $destination = Destination::create(['name' => 'Goa', 'slug' => 'goa', 'country' => 'India', 'type' => 'city', 'for' => ['hotel'], 'is_active' => true]);
        $hotel = Hotel::create([
            'destination_id' => $destination->id, 'title' => 'Row Hotel', 'slug' => 'row-hotel', 'description' => 'x',
            'category' => 'city_luxury', 'address' => 'Goa', 'star_rating' => 5, 'price_from' => 0,
            'source' => 'tripjack', 'tripjack_hotel_id' => '666666666', 'is_active' => true,
        ]);
        $free = now()->addDays(10)->setTime(23, 30);
        $refundable = $this->option('r', '1', 'Guest room, 2 Twin', 'Breakfast', true, 31000);
        $refundable['cancellation']['penalties'] = [['from' => now()->format('Y-m-d\TH:i'), 'to' => $free->format('Y-m-d\TH:i'), 'amount' => 0]];
        $nonRefundable = $this->option('n', '2', 'King Room', 'Breakfast', false, 32000);
        // As TripJack sent them for The Westin Goa: "<br/>" encoded and cut at its ";".
        $nonRefundable['inclusions'] = ['&lt', 'br/&gt', 'Enjoy an extra INR 750 credit at Drift Pool Bar once during your stay. &lt', 'br/&gt', 'Happy Hour: Daily from 4:00 PM to 6:00 PM'];
        Http::fake(['*/hotel/pricing' => Http::response([
            'hotelId' => '666666666', 'hotelName' => 'Row Hotel', 'reviewHash' => 'h', 'correlationId' => 'c', 'status' => ['success' => true],
            'options' => [$refundable, $nonRefundable],
        ], 200)]);

        $in = now()->addDays(20)->toDateString();
        $out = now()->addDays(21)->toDateString();
        $html = $this->get("/hotels/{$hotel->slug}?check_in={$in}&check_out={$out}&adults=2&rooms=1")->assertOk()->getContent();

        // TripJack's wording.
        $this->assertStringContainsString('Free Cancellation Till '.$free->format('d M, h:i A'), $html);
        $this->assertStringContainsString('Non-refundable', $html);
        $this->assertStringNotContainsString('Non-Refundable', $html);
        $this->assertStringNotContainsString('View Policy', $html);
        // Inclusions readable, and under "View more", not pills on the row.
        $this->assertStringNotContainsString('br/&amp;gt', $html);
        $this->assertStringNotContainsString('&amp;lt', $html);
        $this->assertMatchesRegularExpression('/<a class="hd-rate-more" data-toggle="hdRate_[^"]+">View more<\/a>\s*<div id="hdRate_[^"]+" class="hd-rate-details" style="display:none;">\s*<h4 class="hd-rate-details-head">Inclusions<\/h4>\s*<ul class="hd-rate-details-list">\s*<li>Enjoy an extra INR 750 credit at Drift Pool Bar once during your stay.<\/li>\s*<li>Happy Hour: Daily from 4:00 PM to 6:00 PM<\/li>/', $html);
    }
}
