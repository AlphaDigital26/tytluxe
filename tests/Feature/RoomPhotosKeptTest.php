<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Hotel;
use App\Models\RoomType;
use App\Services\TripJack\TripJackHotelSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** A refresh from TripJack data without room photos must never empty the photos we have. */
class RoomPhotosKeptTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_refresh_without_photos_keeps_saved_photos_and_adds_new_rooms(): void
    {
        $dest = Destination::create(['name' => 'Dubai', 'slug' => 'dubai', 'country' => 'UAE']);
        $hotel = Hotel::create(['destination_id' => $dest->id, 'title' => 'Taj Exotica', 'slug' => 'taj-exotica', 'description' => 'x', 'address' => 'Palm', 'price_from' => 0, 'is_active' => true, 'source' => 'tripjack', 'tripjack_hotel_id' => '100000003248']);
        RoomType::create(['hotel_id' => $hotel->id, 'tripjack_room_code' => '10024518924', 'name' => 'Luxury King Room', 'image_path' => 'https://img.example/king.jpg', 'images' => ['https://img.example/king.jpg', 'https://img.example/king2.jpg'], 'occupancy_adults' => 2, 'is_active' => true]);

        // Like TripJack's single-hotel detail: rooms, but no photos.
        Http::fake(['*static-detail*' => Http::response(['rooms' => [
            '10024518924' => ['id' => '10024518924', 'name' => 'Luxury King Room', 'occupancy' => ['max_allowed' => ['adults' => 3]]],
            '10024518919' => ['id' => '10024518919', 'name' => 'Luxury Room Twin Bed'],
        ]])]);

        app(TripJackHotelSync::class)->syncRoomImagesFromStaticDetail($hotel);

        $king = RoomType::where('tripjack_room_code', '10024518924')->sole();
        $this->assertSame('https://img.example/king.jpg', $king->image_path);
        $this->assertCount(2, $king->images);
        $this->assertSame(3, $king->occupancy_adults); // the rest still updates
        $this->assertTrue(RoomType::where('tripjack_room_code', '10024518919')->exists()); // new room added
    }

    public function test_asks_for_all_photos_and_keeps_the_biggest_size(): void
    {
        $dest = Destination::create(['name' => 'Delhi', 'slug' => 'delhi', 'country' => 'India']);
        $hotel = Hotel::create(['destination_id' => $dest->id, 'title' => 'The Lodhi', 'slug' => 'the-lodhi', 'description' => 'x', 'address' => 'Delhi', 'price_from' => 0, 'is_active' => true, 'source' => 'tripjack', 'tripjack_hotel_id' => '100000000195']);

        Http::fake(['*static-detail*' => Http::response(['rooms' => [
            '10025264177' => ['id' => '10025264177', 'name' => 'Garden Terrace Room', 'images' => [[
                'hero_image' => true,
                'links' => ['Standard' => ['href' => 'https://img.example/small.jpg'], 'XXL' => ['href' => 'https://img.example/big.jpg'], 'XL' => ['href' => 'https://img.example/mid.jpg']],
            ]]],
        ]])]);

        app(TripJackHotelSync::class)->syncRoomImagesFromStaticDetail($hotel);

        Http::assertSent(fn ($r) => str_contains($r->url(), 'static-detail') && ($r->data()['isAllImagesRequired'] ?? false) === true);
        $this->assertSame('https://img.example/big.jpg', RoomType::where('tripjack_room_code', '10025264177')->value('image_path'));
    }

    public function test_several_photos_in_one_block_are_all_kept(): void
    {
        $dest = Destination::create(['name' => 'Dubai', 'slug' => 'dubai', 'country' => 'UAE']);
        $hotel = Hotel::create(['destination_id' => $dest->id, 'title' => 'Taj Exotica', 'slug' => 'taj-exotica', 'description' => 'x', 'address' => 'Palm', 'price_from' => 0, 'is_active' => true, 'source' => 'tripjack', 'tripjack_hotel_id' => '100000003248']);

        Http::fake(['*static-detail*' => Http::response(['rooms' => [
            '1' => ['id' => '1', 'name' => '01Luxury Room Twin Bed', 'images' => [['links' => [
                'Standard' => ['href' => 'https://img.example/a-s.jpg'], 'XXL' => ['href' => 'https://img.example/a.jpg'],
                'Standard_1' => ['href' => 'https://img.example/b-s.jpg'], 'XXL_1' => ['href' => 'https://img.example/b.jpg'],
                'XL_2' => ['href' => 'https://img.example/c.jpg'],
            ]]]],
        ]])]);

        app(TripJackHotelSync::class)->syncRoomImagesFromStaticDetail($hotel);

        $this->assertSame(['https://img.example/a.jpg', 'https://img.example/b.jpg', 'https://img.example/c.jpg'], RoomType::where('tripjack_room_code', '1')->sole()->images);
    }

    public function test_nightly_run_refreshes_star_hotels_in_one_bulk_call(): void
    {
        $dest = Destination::create(['name' => 'Delhi', 'slug' => 'delhi', 'country' => 'India']);
        $star = Hotel::create(['destination_id' => $dest->id, 'title' => 'The Lodhi', 'slug' => 'the-lodhi', 'description' => 'x', 'address' => 'Delhi', 'price_from' => 0, 'is_active' => true, 'source' => 'tripjack', 'tripjack_hotel_id' => '100000000195', 'star_rating' => 5]);
        $noStar = Hotel::create(['destination_id' => $dest->id, 'title' => 'Guest House', 'slug' => 'guest-house', 'description' => 'x', 'address' => 'Delhi', 'price_from' => 0, 'is_active' => true, 'source' => 'tripjack', 'tripjack_hotel_id' => '100000000999']);

        Http::fake(['*static-detail*' => Http::response(['rooms' => []]), '*fetch-hotel-content*' => Http::response(['hotels' => [[
            'tjHotelId' => '100000000195',
            'rooms' => [['id' => '10025264177', 'name' => 'Garden Terrace Room', 'images' => [[
                'links' => ['XXL' => ['href' => 'https://img.example/big.jpg']],
            ]]]],
        ]]])]);

        $this->artisan('hotels:refresh-room-photos --stars')->assertSuccessful();

        Http::assertSentCount(2); // one bulk content call for the batch + the hotel's detail
        $this->assertSame('https://img.example/big.jpg', RoomType::where('tripjack_room_code', '10025264177')->value('image_path'));
        $this->assertNotNull($star->fresh()->rooms_synced_at);
        $this->assertNull($noStar->fresh()->rooms_synced_at);
    }

    public function test_a_room_tripjack_has_no_photo_for_loses_an_old_photo(): void
    {
        $dest = Destination::create(['name' => 'Udaipur', 'slug' => 'udaipur', 'country' => 'India']);
        $hotel = Hotel::create(['destination_id' => $dest->id, 'title' => 'Taj Lake Palace', 'slug' => 'taj-lake-palace', 'description' => 'x', 'address' => 'Udaipur', 'price_from' => 0, 'is_active' => true, 'source' => 'tripjack', 'tripjack_hotel_id' => '100000000020', 'star_rating' => 5]);
        RoomType::create(['hotel_id' => $hotel->id, 'tripjack_room_code' => 'r1', 'name' => '01Luxury Room', 'image_path' => 'https://img.example/old-wrong.jpg', 'images' => ['https://img.example/old-wrong.jpg'], 'occupancy_adults' => 2, 'is_active' => true]);

        Http::fake(['*static-detail*' => Http::response(['rooms' => []]), '*fetch-hotel-content*' => Http::response(['hotels' => [[
            'tjHotelId' => '100000000020',
            'rooms' => [
                ['id' => 'r1', 'name' => '01Luxury Room', 'images' => []],
                ['id' => 'r2', 'name' => 'Luxury Room Lake View', 'images' => [['links' => ['XXL' => ['href' => 'https://img.example/lake.jpg']]]]],
            ],
        ]]])]);

        $this->artisan('hotels:refresh-room-photos --stars')->assertSuccessful();

        $this->assertNull(RoomType::where('tripjack_room_code', 'r1')->value('image_path'));
        $this->assertSame('https://img.example/lake.jpg', RoomType::where('tripjack_room_code', 'r2')->value('image_path'));
    }
}
