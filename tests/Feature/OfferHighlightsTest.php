<?php

namespace Tests\Feature;

use App\Models\Offer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Live offers are shown on Home / Flights / Hotels and in the welcome pop-up. */
class OfferHighlightsTest extends TestCase
{
    use RefreshDatabase;

    protected function offer(array $extra = []): Offer
    {
        return Offer::create(array_merge([
            'title' => 'Fly for less', 'category_key' => 'flights', 'sort_order' => 1,
            'discount_type' => 'fixed', 'discount_value' => 750, 'promo_code' => 'FLY750',
            'valid_from' => now()->subDay(), 'valid_to' => now()->addMonth(), 'is_active' => true, 'flight_scope' => 'all',
        ], $extra));
    }

    public function test_flights_page_shows_only_flight_offers(): void
    {
        $this->offer();
        $this->offer(['title' => 'Stay longer', 'category_key' => 'hotels', 'promo_code' => 'STAY10']);

        $this->get('/flights')->assertOk()
            ->assertSee('Flight <em>Offers</em>', false)
            ->assertSee('FLY750')
            ->assertDontSee('STAY10');
    }

    public function test_hotels_and_home_show_their_offers(): void
    {
        $this->offer(['title' => 'Stay longer', 'category_key' => 'hotels', 'promo_code' => 'STAY10']);

        $this->get('/hotels')->assertOk()->assertSee('STAY10');
        $this->get('/')->assertOk()->assertSee('STAY10');
    }

    public function test_no_strip_without_live_offers(): void
    {
        $this->offer(['valid_to' => now()->subDay()]);

        $this->get('/flights')->assertOk()->assertDontSee('tyo-strip');
    }

    public function test_popup_shows_chosen_offers_on_landing_pages_only(): void
    {
        $this->get('/')->assertOk()->assertDontSee('id="tyoPop"', false);

        $this->offer(['show_in_popup' => true]);

        $this->get('/')->assertOk()->assertSee('id="tyoPop"', false)->assertSee('FLY750');
        $this->get('/offers')->assertOk()->assertDontSee('id="tyoPop"', false);
    }

    public function test_popup_opens_after_login_on_the_next_page_once(): void
    {
        $this->offer(['show_in_popup' => true]);
        $user = \App\Models\User::factory()->create(['name' => 'Asha Rao']);

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertTrue(session('offers_popup_pending'));

        // Any page after login (not just Home), forced open, with a welcome.
        $this->get('/about')->assertOk()->assertSee('data-force="1"', false)->assertSee('Welcome, Asha');
        $this->get('/about')->assertOk()->assertDontSee('id="tyoPop"', false);
    }

    public function test_after_login_popup_waits_past_payment_pages(): void
    {
        $this->offer(['show_in_popup' => true]);
        $user = \App\Models\User::factory()->create();
        $this->actingAs($user)->withSession(['offers_popup_pending' => true]);

        $this->get('/offers')->assertDontSee('id="tyoPop"', false);
        $this->assertTrue(session('offers_popup_pending'));
    }

    public function test_popup_has_christmas_look_and_countdown_until_25_december(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(10, 0));
        $this->offer(['show_in_popup' => true, 'valid_to' => '2026-12-25']);

        $this->get('/')->assertOk()
            ->assertSee('tyo-pop tyo-xmas', false)
            ->assertSee('Merry <em>Christmas</em>', false)
            ->assertSee('Ends 25 Dec')
            ->assertSee('Flight Discount Coupon');

        $this->travelTo(now()->setDate(2027, 1, 5));
        $this->offer(['promo_code' => 'NEWYEAR', 'show_in_popup' => true, 'valid_to' => '2027-01-31']);
        $this->get('/')->assertOk()->assertDontSee('tyo-xmas', false)->assertSee('Best Deals', false);
    }

    public function test_admin_login_does_not_queue_the_popup(): void
    {
        event(new \Illuminate\Auth\Events\Login('admin', \App\Models\User::factory()->create(), false));

        $this->assertNull(session('offers_popup_pending'));
    }
}
