<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use App\Services\FlightBookingService;
use App\Services\Payment\RazorpayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Doubles\FakeRazorpayService;
use Tests\TestCase;

/**
 * The fare hold runs in the background, never shown to guests. When it runs
 * out, the same flight's latest fare is fetched automatically: same price,
 * the guest carries on; new price, a popup shows it with their details kept;
 * flight gone, back to the results. Never a timer, never starting again.
 */
class FlightFareRefreshTest extends TestCase
{
    use RefreshDatabase;

    private const SEGMENT = ['id' => '1', 'da' => ['code' => 'DEL'], 'aa' => ['code' => 'BOM'], 'fD' => ['aI' => ['code' => '6E'], 'fN' => '101'], 'dt' => '2027-01-10T06:00', 'at' => '2027-01-10T08:10'];

    private FakeRazorpayService $razorpay;

    protected function setUp(): void
    {
        parent::setUp();
        $this->razorpay = new FakeRazorpayService();
        $this->app->instance(RazorpayService::class, $this->razorpay);
        $this->actingAs(User::factory()->create());
    }

    private function fare(string $id, float $tf, string $identifier = 'PUBLISHED'): array
    {
        return ['id' => $id, 'fareIdentifier' => $identifier, 'fd' => ['ADULT' => ['cB' => 'T', 'cc' => 'ECONOMY', 'fC' => ['TF' => $tf]]]];
    }

    private function review(string $bookingId, float $tf): array
    {
        return ['status' => ['success' => true], 'bookingId' => $bookingId,
            'tripInfos' => [['sI' => [self::SEGMENT], 'totalPriceList' => [$this->fare('P-'.$bookingId, $tf)]]],
            'totalPriceInfo' => ['totalFareDetail' => ['fC' => ['TF' => $tf, 'BF' => $tf - 800, 'TAF' => 800]]], 'conditions' => ['st' => 840]];
    }

    private function draft(bool $expired = true, array $extra = []): array
    {
        return array_merge([
            'bookingId' => 'TJS-OLD',
            'resultsUrl' => route('flights.search').'?from=DEL&to=BOM',
            'expiresAt' => $expired ? now()->subMinute()->timestamp : now()->addMinutes(10)->timestamp,
            'markup' => 250,
            'context' => ['tripType' => 'oneway', 'from' => 'DEL', 'to' => 'BOM', 'departDate' => '2027-01-10', 'returnDate' => '',
                'adults' => 1, 'children' => 0, 'infants' => 0, 'cabinClass' => 'ECONOMY', 'fareType' => 'REGULAR', 'legs' => []],
            'response' => $this->review('TJS-OLD', 5000),
        ], $extra);
    }

    /** Search: the same flight (two fare types) and another airline. Review: the matching fare only. */
    private function fakeTripJack(float $newFare): void
    {
        $other = array_merge(self::SEGMENT, ['fD' => ['aI' => ['code' => 'AI'], 'fN' => '805']]);
        Http::fake([
            '*/air-search-all' => Http::response(['status' => ['success' => true], 'searchResult' => ['tripInfos' => ['ONWARD' => [
                ['sI' => [$other], 'totalPriceList' => [$this->fare('P-AI', 4000)]],
                ['sI' => [self::SEGMENT], 'totalPriceList' => [$this->fare('P-FLEX', 7000, 'FLEXI'), $this->fare('P-NEW', $newFare)]],
            ]]]]),
            '*/review' => fn (Request $r) => $r['priceIds'] === ['P-NEW']
                ? Http::response($this->review('TJS-NEW', $newFare))
                : Http::response(['status' => ['success' => false]], 400),
            '*/air/book/fare-validate' => Http::response(['status' => ['success' => true], 'totalPriceInfo' => ['totalFareDetail' => ['fC' => ['TF' => $newFare]]]]),
            '*/farerule' => Http::response(['status' => ['success' => true]]),
            '*' => Http::response(['status' => ['success' => true]]),
        ]);
    }

    public function test_no_timer_and_nothing_happens_while_the_hold_lasts(): void
    {
        Http::fake(['*' => Http::response(['status' => ['success' => true]])]);
        session(['flight_booking_draft' => $this->draft(expired: false)]);

        $this->get(route('flights.review.show'))->assertOk()
            ->assertDontSee('flrSessionTimer', false)->assertDontSee('Fare held for')->assertDontSee('Price updated');
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'air-search-all'));
    }

    public function test_same_price_carries_on_unnoticed_with_a_fresh_hold(): void
    {
        $this->fakeTripJack(5000);
        session(['flight_booking_draft' => $this->draft()]);

        $this->get(route('flights.review.show'))->assertOk()->assertDontSee('Price updated');

        $draft = session('flight_booking_draft');
        $this->assertSame('TJS-NEW', $draft['bookingId']);
        $this->assertGreaterThan(now()->timestamp, $draft['expiresAt']);
        // The same flight at the same fare type — not the other airline, not FLEXI.
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/review') && $r['priceIds'] === ['P-NEW']);
    }

    public function test_a_new_price_shows_the_popup_on_the_page(): void
    {
        $this->fakeTripJack(5600);
        session(['flight_booking_draft' => $this->draft()]);

        $this->get(route('flights.review.show'))->assertOk()
            ->assertSee('Price updated')->assertSee('Continue with new price')->assertSee('Choose another flight');
    }

    public function test_continuing_after_the_hold_at_a_new_price_shows_it_first_and_keeps_the_details(): void
    {
        $this->fakeTripJack(5600);
        session(['flight_booking_draft' => $this->draft()]);

        $this->post(route('flights.book'), [
            'review_booking_id' => 'TJS-OLD', 'intent' => 'review',
            'contact_email' => 'guest@gmail.com', 'contact_phone' => '9876543210',
            'travellers' => [['title' => 'Mr', 'first_name' => 'Rahul', 'last_name' => 'Probe']],
        ])->assertRedirect(route('flights.passengers.show', ['booking' => 'TJS-NEW']))
            ->assertSessionHas('fare_changed')
            ->assertSessionHasInput('contact_email', 'guest@gmail.com');

        $this->assertSame(0, Booking::count()); // nothing booked or charged at a price not yet seen
    }

    public function test_a_flight_that_is_gone_goes_back_to_the_results(): void
    {
        Http::fake(['*/air-search-all' => Http::response(['status' => ['success' => true], 'searchResult' => ['tripInfos' => ['ONWARD' => []]]])]);
        session(['flight_booking_draft' => $this->draft()]);

        $response = $this->get(route('flights.review.show'));

        $this->assertStringContainsString('notice=unavailable', $response->headers->get('Location'));
        $this->assertNull(session('flight_booking_draft'));
    }

    private function pendingBooking(): Booking
    {
        $price = \App\Services\FlightPricingService::price(5000, 250);
        $booking = Booking::forceCreate([
            'reference' => 'TYTFARE001', 'user_id' => auth()->id(), 'vertical' => 'flight', 'status' => 'pending_payment',
            'guest_email' => 'guest@gmail.com', 'guest_phone' => '+919876543210', 'flight_route' => 'DEL-BOM',
            'pax_adults' => 1, 'pax_children' => 0, 'pax_infants' => 0, 'lead_guest_name' => 'Rahul Probe',
            'tripjack_hold_id' => 'TJS-OLD', 'tripjack_total_price' => 5000, 'base_amount' => 5000,
            'tax_amount' => $price['customer_price'] - 5000, 'total_amount' => $price['customer_price'], 'currency' => 'INR',
            'flight_segments_payload' => [
                'travellerInfo' => [['ti' => 'Mr', 'pt' => 'ADULT', 'fN' => 'Rahul', 'lN' => 'Probe']],
                'fareExpiresAt' => now()->subMinute()->timestamp,
                'fareSource' => FlightBookingService::fareSource($this->draft()),
            ],
        ]);
        Payment::create(['booking_id' => $booking->id, 'razorpay_order_id' => 'order_old', 'amount' => $booking->total_amount, 'currency' => 'INR', 'status' => 'created']);

        return $booking;
    }

    public function test_payment_page_moves_the_booking_to_the_latest_fare_and_shows_a_new_price(): void
    {
        $this->fakeTripJack(5600);
        $booking = $this->pendingBooking();
        $oldTotal = (float) $booking->total_amount;

        $this->get(route('hotel.payment.show', $booking->reference))->assertOk()
            ->assertSee('Price updated')->assertDontSee('Fare No Longer Available');

        $booking->refresh();
        $this->assertSame('TJS-NEW', $booking->tripjack_hold_id);
        $this->assertSame(5600.0, (float) $booking->tripjack_total_price);
        $this->assertGreaterThan($oldTotal, (float) $booking->total_amount);
        $this->assertGreaterThan(now()->timestamp, $booking->flight_segments_payload['fareExpiresAt']);
        // A new order for the new amount; the old one is left unused.
        $this->assertSame(1, $booking->payments()->where('amount', $booking->total_amount)->count());
        $this->assertSame(1, $booking->payments()->where('razorpay_order_id', 'order_old')->where('status', 'created')->count());
    }

    public function test_payment_page_same_price_keeps_paying_without_a_popup(): void
    {
        $this->fakeTripJack(5000);
        $booking = $this->pendingBooking();

        $this->get(route('hotel.payment.show', $booking->reference))->assertOk()->assertDontSee('Price updated');

        $this->assertSame('TJS-NEW', $booking->fresh()->tripjack_hold_id);
        $this->assertSame(1, $booking->payments()->count()); // same amount: the same order
    }

    public function test_a_late_payment_on_an_old_price_is_refunded_not_booked(): void
    {
        Http::fake(['*' => Http::response(['status' => ['success' => true], 'bookingId' => 'TJS-NEW'])]);
        $booking = $this->pendingBooking();
        $booking->update(['total_amount' => (float) $booking->total_amount + 600]); // repriced meanwhile
        $old = $booking->payments()->first();
        $old->update(['razorpay_payment_id' => 'pay_old']);

        app(FlightBookingService::class)->confirmAfterPayment($old->fresh(), $this->razorpay);

        $this->assertSame('refunded', $old->fresh()->status);
        $this->assertSame('pending_payment', $booking->fresh()->status);
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/air/book'));
    }
}
