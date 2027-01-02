<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Hotel;
use App\Models\RoomType;
use App\Services\TripJack\TripJackHotelSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Room details next to the photo, as on TripJack's site, from what TripJack
 * sent for The Westin Goa: guest limit = TripJack's total (none when it is
 * clearly wrong), beds by size ("2 Twin"), size in m², view from the name.
 */
class RoomDetailsBadgesTest extends TestCase
{
    use RefreshDatabase;

    private function hotel(): Hotel
    {
        $dest = Destination::create(['name' => 'Goa', 'slug' => 'goa', 'country' => 'India', 'type' => 'city', 'for' => ['hotel'], 'is_active' => true]);

        return Hotel::create([
            'destination_id' => $dest->id, 'title' => 'The Westin Goa', 'slug' => 'the-westin-goa', 'description' => 'x',
            'category' => 'city_luxury', 'address' => 'Goa', 'star_rating' => 5, 'price_from' => 0,
            'source' => 'tripjack', 'tripjack_hotel_id' => '100000488204', 'is_active' => true,
        ]);
    }

    private function syncWestinRooms(Hotel $hotel): void
    {
        Http::fake(['*static-detail*' => Http::response(['rooms' => [
            '10030116895' => ['id' => '10030116895', 'name' => 'Standard, 2 Twin',
                'area' => ['square_meters' => 35, 'square_feet' => 377],
                'bed_config' => ['bed_count' => 2, 'configuration' => [['type' => 'TwinBed', 'size' => 'Twin', 'quantity' => 2]]],
                'occupancy' => ['max_allowed' => ['total' => 3, 'adults' => 3, 'children' => 2]]],
            '10024534556' => ['id' => '10024534556', 'name' => 'King Room, Forest View',
                'bed_config' => ['bed_count' => 1, 'configuration' => [['type' => 'King', 'quantity' => 1]]],
                'occupancy' => ['max_allowed' => ['total' => 250, 'adults' => 250, 'children' => 120]]],
            '10029638195' => ['id' => '10029638195', 'name' => 'Guest Room, 2 Twin',
                'bed_config' => ['bed_count' => 2, 'configuration' => [['type' => 'Twin', 'quantity' => 2]]],
                'occupancy' => ['max_allowed' => ['total' => 3, 'adults' => 0, 'children' => 0]]],
        ]])]);
        app(TripJackHotelSync::class)->syncRoomImagesFromStaticDetail($hotel);
    }

    public function test_sync_saves_what_tripjacks_site_shows(): void
    {
        $this->syncWestinRooms($this->hotel());

        $twin = RoomType::where('tripjack_room_code', '10030116895')->sole();
        $this->assertSame(3, $twin->guest_limit);
        $this->assertSame('2 Twin', $twin->bed_label);
        $this->assertSame('35.00 m² | 377.00 ft²', $twin->room_size);

        $king = RoomType::where('tripjack_room_code', '10024534556')->sole();
        $this->assertNull($king->max_guests);
        $this->assertNull($king->guest_limit); // 250: no badge
        $this->assertSame('1 King', $king->bed_label);
        $this->assertSame('Forest', $king->view_label);

        $this->assertSame(3, RoomType::where('tripjack_room_code', '10029638195')->sole()->guest_limit); // adults 0, total 3
    }

    public function test_view_comes_from_the_name(): void
    {
        $this->assertSame('Forest', RoomType::viewFromName('King Room, Forest View'));
        $this->assertSame('Hill', RoomType::viewFromName('Room With Hill View'));
        $this->assertSame('Pool', RoomType::viewFromName('Double room King bed - Patio - Pool View'));
        $this->assertNull(RoomType::viewFromName('Luxury Room Garden Non Lake View Twin Bed'));
        $this->assertNull(RoomType::viewFromName('2 Twin Room, view'));
        $this->assertNull(RoomType::viewFromName('DOUBLE WITH VIEWS'));
        $this->assertNull(RoomType::viewFromName('Twin Room'));
    }

    public function test_rooms_saved_before_keep_sensible_badges(): void
    {
        $old = new RoomType(['bed_type' => '2 TwinBed', 'occupancy_adults' => 250, 'occupancy_children' => 120]);
        $this->assertSame('2 Twin', $old->bed_label);
        $this->assertNull($old->guest_limit); // never "Fits max. 370"
        $this->assertSame(3, (new RoomType(['occupancy_adults' => 3, 'occupancy_children' => 2]))->guest_limit); // not 5
    }

    public function test_hotel_page_shows_the_badges(): void
    {
        $hotel = $this->hotel();
        $this->syncWestinRooms($hotel);
        $option = fn (string $id, string $roomId, string $name, float $price) => [
            'optionId' => $id, 'optionType' => 'SRSM',
            'roomInfo' => [['id' => $roomId, 'name' => $name, 'adults' => 2]],
            'inclusions' => [], 'mealBasis' => 'Breakfast',
            'pricing' => ['totalPrice' => $price, 'basePrice' => $price, 'discount' => 0, 'taxes' => 0, 'mf' => 0, 'mft' => 0, 'currency' => 'INR'],
            'compliance' => ['panRequired' => false, 'passportRequired' => false],
            'cancellation' => ['isRefundable' => false, 'penalties' => []],
        ];
        Http::fake(['*/hotel/pricing' => Http::response([
            'hotelId' => '100000488204', 'hotelName' => 'The Westin Goa', 'reviewHash' => 'h', 'correlationId' => 'c', 'status' => ['success' => true],
            'options' => [$option('t', '10030116895', 'Twin Room', 32026), $option('k', '10024534556', 'King Room Forest View', 32384)],
        ])]);

        $in = now()->addDays(20)->toDateString();
        $out = now()->addDays(21)->toDateString();
        $html = $this->get("/hotels/{$hotel->slug}?check_in={$in}&check_out={$out}&adults=2&rooms=1")->assertOk()->getContent();

        $this->assertStringContainsString('35.00 m² | 377.00 ft²</span>', $html);
        $this->assertStringContainsString('2 Twin</span>', $html);
        $this->assertStringNotContainsString('TwinBed', $html);
        $this->assertStringContainsString('Forest</span>', $html);
        $this->assertSame(1, substr_count($html, 'Fits max. 3 guests'));
        $this->assertStringNotContainsString('Fits max. 370', $html);
        $this->assertStringNotContainsString('Fits max. 5', $html);
    }

    public function test_a_bed_with_quantity_zero_is_not_shown(): void
    {
        // Vivanta Kolkata's "Deluxe Room King Bed": TripJack lists a twin bed
        // with quantity 0; its site shows no bed badge, we showed "0 Twin".
        $hotel = $this->hotel();
        Http::fake(['*static-detail*' => Http::response(['rooms' => [
            'v1' => ['id' => 'v1', 'name' => 'Deluxe Room King Bed', 'bed_config' => ['configuration' => [['type' => 'TwinBed', 'size' => 'Twin', 'quantity' => 0]]]],
            'v2' => ['id' => 'v2', 'name' => 'Deluxe Room', 'bed_config' => ['configuration' => [['type' => 'King', 'quantity' => 1], ['type' => 'Twin', 'quantity' => 0]]]],
        ]])]);
        app(TripJackHotelSync::class)->syncRoomImagesFromStaticDetail($hotel);

        $this->assertNull(RoomType::where('tripjack_room_code', 'v1')->value('bed_type'));
        $this->assertSame('1 King', RoomType::where('tripjack_room_code', 'v2')->sole()->bed_label);

        // Rooms saved before the fix: hidden on display right away.
        $this->assertNull((new RoomType(['bed_type' => '0 Twin']))->bed_label);
        $this->assertSame('1 King', (new RoomType(['bed_type' => '1 King, 0 TwinBed']))->bed_label);
    }
}
