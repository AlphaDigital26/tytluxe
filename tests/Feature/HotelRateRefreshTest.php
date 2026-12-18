<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Destination;
use App\Models\Hotel;
use App\Models\Payment;
use App\Models\User;
use App\Services\HotelBookingService;
use App\Services\HotelPricingService;
use App\Services\Payment\RazorpayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Doubles\FakeRazorpayService;
use Tests\TestCase;

/**
 * Hotels, like flights: the TripJack pricing session runs in the background
 * (no timer). Once it has run out, the same room is found again at its
 * latest price instead of sending the guest back to start again.
 */
class HotelRateRefreshTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotel;

    private FakeRazorpayService $razorpay;

    private string $checkIn;

    private string $checkOut;

    protected function setUp(): void
    {
        parent::setUp();
        $this->checkIn = now()->addDays(20)->toDateString();
        $this->checkOut = now()->addDays(22)->toDateString();
        $this->razorpay = new FakeRazorpayService();
        $this->app->instance(RazorpayService::class, $this->razorpay);
        $this->actingAs(User::factory()->create());

        $destination = Destination::create(['name' => 'Goa', 'slug' => 'goa', 'country' => 'India', 'type' => 'city', 'for' => ['hotel'], 'is_active' => true]);
        $this->hotel = Hotel::create([
            'destination_id' => $destination->id, 'title' => 'Refresh Hotel', 'slug' => 'refresh-hotel-1',
            'description' => 'x', 'category' => 'city_luxury', 'address' => 'Goa', 'star_rating' => 5,
            'price_from' => 0, 'source' => 'tripjack', 'tripjack_hotel_id' => '900000077', 'is_active' => true,
        ]);
    }

    private function option(string $id, string $room, float $total, string $meal = 'Breakfast'): array
    {
        return [
            'optionId' => $id, 'optionType' => 'SRSM', 'roomInfo' => [['id' => 'r-'.$id, 'name' => $room]], 'mealBasis' => $meal,
            'pricing' => ['totalPrice' => $total, 'basePrice' => $total - 1000, 'currency' => 'INR'],
            'compliance' => ['gstType' => 'NA', 'panRequired' => false, 'passportRequired' => false],
            'cancellation' => ['isRefundable' => true, 'penalties' => []],
        ];
    }

    /** Pricing: another room, the same room with another meal plan, and the same room. Review answers for the match only. */
    private function fakeTripJack(float $newTotal): void
    {
        Http::fake([
            '*/hotel/pricing' => Http::response(['status' => ['success' => true], 'reviewHash' => 'h-new', 'options' => [
                $this->option('o-villa', 'Pool Villa', 9000),
                $this->option('o-ro', 'Deluxe Room', 9500, 'Room Only'),
                $this->option('o-new', 'Deluxe Room', $newTotal),
            ]]),
            '*/hotel/review' => fn (Request $r) => ($r->data()['optionId'] ?? null) === 'o-new'
                ? Http::response(['status' => ['success' => true], 'bookingId' => 'TGS-NEW', 'option' => $this->option('o-new', 'Deluxe Room', $newTotal)])
                : Http::response(['status' => ['success' => false]], 400),
        ]);
    }

    public function test_picking_a_room_after_the_session_ran_out_finds_the_same_room(): void
    {
        $this->fakeTripJack(10000);
        $old = $this->option('o-old', 'Deluxe Room', 10000);
        session(["tripjack_pricing.{$this->hotel->tripjack_hotel_id}" => [
            'correlationId' => 'cid-old', 'reviewHash' => 'h-old', 'hid' => $this->hotel->tripjack_hotel_id,
            'check_in' => $this->checkIn, 'check_out' => $this->checkOut, 'adults' => 2, 'children' => 0, 'rooms' => 1,
            'child_ages' => [], 'room_config' => null, 'nationality' => '106', 'residence' => '106',
            'option_prices' => ['o-old' => 10000], 'search_rooms' => [['numberOfAdults' => 2]],
            'option_keys' => ['o-old' => HotelBookingService::optionKey($old)],
            'fetched_at' => now()->subMinutes(20)->timestamp, // ran out
        ]]);

        $this->post("/hotels/{$this->hotel->slug}/review", ['option_id' => 'o-old'])
            ->assertRedirect(route('hotel.review.show', $this->hotel->slug));

        $draft = session('tripjack_booking_draft');
        $this->assertSame('TGS-NEW', $draft['bookingId']);
        $this->assertSame('o-new', $draft['detail_option_id']);
        $this->assertNull($draft['price_change']); // same price: nothing to tell
        // Not the villa, not the same room with another meal plan.
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/hotel/review') && $r->data()['optionId'] === 'o-new');
    }

    public function test_a_room_picked_in_an_older_search_tab_is_not_reviewed(): void
    {
        Http::fake();
        session(["tripjack_pricing.{$this->hotel->tripjack_hotel_id}" => [
            'correlationId' => 'cid', 'reviewHash' => 'h', 'search_token' => 'NEWER', 'fetched_at' => now()->timestamp,
            'check_in' => $this->checkIn, 'check_out' => $this->checkOut, 'adults' => 2, 'children' => 0, 'rooms' => 1,
        ]]);

        $this->from(route('hotel.details', $this->hotel->slug))
            ->post("/hotels/{$this->hotel->slug}/review", ['option_id' => 'o-old', 'search_token' => 'OLDER'])
            ->assertRedirect(route('hotel.details', $this->hotel->slug))
            ->assertSessionHas('booking_error');
        Http::assertNothingSent();
    }

    public function test_a_review_form_from_an_older_tab_books_nothing(): void
    {
        Http::fake();
        session(['tripjack_booking_draft' => ['review_token' => 'ROOM-B', 'hotel_id' => $this->hotel->id, 'bookingId' => 'TGS-B', 'option' => []]]);

        $this->post(route('hotel.book', $this->hotel->slug), ['review_token' => 'ROOM-A'])
            ->assertRedirect(route('hotel.review.show', $this->hotel->slug))
            ->assertSessionHas('booking_error');
        $this->assertSame(0, Booking::count());
        Http::assertNothingSent();
    }

    public function test_a_new_price_on_the_review_page_is_a_popup_not_an_error_box(): void
    {
        $this->fakeTripJack(10800);
        $old = $this->option('o-old', 'Deluxe Room', 10000);
        session(["tripjack_pricing.{$this->hotel->tripjack_hotel_id}" => [
            'correlationId' => 'cid-old', 'reviewHash' => 'h-old', 'hid' => $this->hotel->tripjack_hotel_id,
            'check_in' => $this->checkIn, 'check_out' => $this->checkOut, 'adults' => 2, 'children' => 0, 'rooms' => 1,
            'child_ages' => [], 'room_config' => null, 'nationality' => '106', 'residence' => '106',
            'option_prices' => ['o-old' => 10000], 'search_rooms' => [['numberOfAdults' => 2]],
            'option_keys' => ['o-old' => HotelBookingService::optionKey($old)],
            'fetched_at' => now()->subMinutes(20)->timestamp,
        ]]);

        $this->followingRedirects()->post("/hotels/{$this->hotel->slug}/review", ['option_id' => 'o-old'])
            ->assertOk()
            ->assertSee('The hotel just updated its rate')->assertSee('Continue at ₹')->assertSee('See other rooms')
            ->assertDontSee('br-price-change', false)->assertDontSee('The hotel just changed this rate');
    }

    private function pendingBooking(): Booking
    {
        $price = HotelPricingService::price(10000, 2);
        $booking = Booking::forceCreate([
            'reference' => 'TYTHOTEL01', 'user_id' => auth()->id(), 'vertical' => 'hotel', 'hotel_id' => $this->hotel->id,
            'status' => 'pending_payment', 'guest_email' => 'guest@gmail.com', 'guest_phone' => '9876543210', 'guest_phone_code' => '91',
            'check_in' => $this->checkIn, 'check_out' => $this->checkOut, 'pax_adults' => 2, 'pax_children' => 0, 'lead_guest_name' => 'Rahul Probe',
            'tripjack_hold_id' => 'TGS-OLD', 'tripjack_total_price' => 10000, 'base_amount' => 9000,
            'tax_amount' => $price['customer_price'] - 9000, 'total_amount' => $price['customer_price'], 'currency' => 'INR',
            'tripjack_room_traveller_payload' => [['travellerInfo' => [['ti' => 'Mr', 'pt' => 'ADULT', 'fN' => 'Rahul', 'lN' => 'Probe']]]],
            'tripjack_rate_source' => [
                'check_in' => $this->checkIn, 'check_out' => $this->checkOut, 'search_rooms' => [['numberOfAdults' => 2]], 'nationality' => '106',
                'option_key' => HotelBookingService::optionKey($this->option('o-old', 'Deluxe Room', 10000)),
                'reviewed_at' => now()->subMinutes(20)->timestamp, // ran out
            ],
        ]);
        Payment::create(['booking_id' => $booking->id, 'razorpay_order_id' => 'order_old', 'amount' => $booking->total_amount, 'currency' => 'INR', 'status' => 'created']);

        return $booking;
    }

    public function test_payment_page_moves_the_booking_to_the_latest_price_and_shows_it(): void
    {
        $this->fakeTripJack(10600);
        $booking = $this->pendingBooking();
        $oldTotal = (float) $booking->total_amount;

        $this->get(route('hotel.payment.show', $booking->reference))->assertOk()
            ->assertSee('The hotel just updated its rate')->assertSee('See other rooms')->assertDontSee('Room No Longer Available');

        $booking->refresh();
        $this->assertSame('TGS-NEW', $booking->tripjack_hold_id);
        $this->assertSame(10600.0, (float) $booking->tripjack_total_price);
        $this->assertGreaterThan($oldTotal, (float) $booking->total_amount);
        // A new order for the new amount; the old one is left unused.
        $this->assertSame(1, $booking->payments()->where('amount', $booking->total_amount)->count());
        $this->assertSame(1, $booking->payments()->where('razorpay_order_id', 'order_old')->count());
    }

    public function test_a_late_payment_on_an_old_price_is_refunded_not_booked(): void
    {
        Http::fake(['*' => Http::response(['status' => ['success' => true], 'bookingId' => 'TGS-NEW'])]);
        $booking = $this->pendingBooking();
        $booking->update(['total_amount' => (float) $booking->total_amount + 600]); // repriced meanwhile
        $old = $booking->payments()->first();
        $old->update(['razorpay_payment_id' => 'pay_old']);

        app(HotelBookingService::class)->confirmAfterPayment($old->fresh(), app(\App\Services\TripJack\TripJackClient::class), $this->razorpay);

        $this->assertSame('refunded', $old->fresh()->status);
        $this->assertSame('pending_payment', $booking->fresh()->status);
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/hotel/book'));
    }
}
