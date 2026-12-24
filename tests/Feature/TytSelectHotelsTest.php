<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Hotel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** TYT Select (admin switch, hotels.is_featured): listed first with a gold tag, and a filter for just them. */
class TytSelectHotelsTest extends TestCase
{
    use RefreshDatabase;

    protected function hotel(string $title, int $stars, bool $select): Hotel
    {
        $destination = Destination::firstOrCreate(
            ['slug' => 'goa-select'],
            ['name' => 'Goa', 'country' => 'India', 'type' => 'city', 'for' => ['hotel'], 'is_active' => true],
        );

        return Hotel::create([
            'destination_id' => $destination->id,
            'title' => $title, 'slug' => \Illuminate\Support\Str::slug($title),
            'description' => 'x', 'category' => 'beach_resort', 'address' => 'x',
            'star_rating' => $stars, 'price_from' => 0, 'source' => 'manual',
            'is_active' => true, 'is_featured' => $select,
        ]);
    }

    public function test_tyt_select_hotels_come_first_with_a_tag(): void
    {
        $this->hotel('Grand Five Star', 5, false);
        $this->hotel('Picked Three Star', 3, true);

        $this->get('/hotels?category=beach_resort')->assertOk()
            ->assertSeeInOrder(['tyt-select-tag on-photo', 'Picked Three Star', 'Grand Five Star'], false);
        $this->assertSame(1, substr_count($this->get('/hotels?category=beach_resort')->getContent(), 'tyt-select-tag on-photo'));
    }

    public function test_sorting_by_stars_does_not_lift_tyt_select(): void
    {
        $this->hotel('Grand Five Star', 5, false);
        $this->hotel('Picked Three Star', 3, true);

        $this->get('/hotels?category=beach_resort&sort=stars')->assertOk()
            ->assertSeeInOrder(['Grand Five Star', 'Picked Three Star']);
    }

    public function test_the_filter_shows_only_tyt_select_hotels(): void
    {
        $this->hotel('Grand Five Star', 5, false);
        $this->hotel('Picked Three Star', 3, true);

        $this->get('/hotels?category=beach_resort&tyt_select=1')->assertOk()
            ->assertSee('Picked Three Star')
            ->assertDontSee('Grand Five Star');
    }

    public function test_the_hotel_page_shows_the_tag(): void
    {
        $hotel = $this->hotel('Picked Three Star', 3, true);

        $this->get(route('hotel.details', $hotel->slug))->assertOk()->assertSee('TYT Select');
    }
}
