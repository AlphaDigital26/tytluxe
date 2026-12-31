<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * cancellation_reason is written for staff ("needs manual review", raw
 * Razorpay errors). Guests see Booking::guestCancellationMessage() instead.
 */
class GuestCancellationMessageTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        Http::fake();
    }

    protected function booking(array $extra = []): Booking
    {
        return Booking::forceCreate(array_merge([
            'reference' => 'TYT'.strtoupper(substr(md5(uniqid()), 0, 8)),
            'user_id' => $this->user->id,
            'vertical' => 'flight',
            'status' => 'cancelled',
            'flight_route' => 'DEL-BOM',
            'flight_departure_date' => now()->addDays(20)->toDateString(),
            'pax_adults' => 1, 'pax_children' => 0, 'pax_infants' => 0,
            'lead_guest_name' => 'Rahul Probe',
            'base_amount' => 5000, 'total_amount' => 5600, 'tripjack_total_price' => 5000,
            'currency' => 'INR',
        ], $extra));
    }

    public function test_my_trips_lists_the_newest_booking_first_not_the_soonest_trip(): void
    {
        $this->booking(['reference' => 'TYTOLDBOOK', 'check_in' => now()->addDays(5)->toDateString(), 'created_at' => now()->subDays(3)]);
        $this->booking(['reference' => 'TYTNEWBOOK', 'check_in' => now()->addDays(60)->toDateString(), 'created_at' => now()]);

        $this->actingAs($this->user)->get(route('history'))->assertOk()->assertSeeInOrder(['TYTNEWBOOK', 'TYTOLDBOOK']);
    }

    public function test_refund_failure_details_are_never_shown_to_the_guest(): void
    {
        $booking = $this->booking(['cancellation_reason' => 'Cancelled — refund failed automatically and needs manual processing: BAD_REQUEST_ERROR The amount exceeds the captured amount']);

        $this->actingAs($this->user)
            ->get(route('hotel.booking.confirmation', $booking->reference))
            ->assertOk()
            ->assertSee('Our team is processing your refund')
            ->assertDontSee('BAD_REQUEST_ERROR')
            ->assertDontSee('manual processing');

        $this->actingAs($this->user)
            ->get(route('history'))
            ->assertOk()
            ->assertDontSee('BAD_REQUEST_ERROR');
    }

    public function test_guests_see_status_in_plain_words(): void
    {
        $review = $this->booking(['status' => 'failed_needs_review']);
        $this->booking(['status' => 'hold_expired']);

        $this->actingAs($this->user)->get(route('history'))
            ->assertOk()
            ->assertSee('Under review')
            ->assertSee('Hold expired')
            ->assertDontSee('Failed needs review');

        $this->actingAs($this->user)->get(route('hotel.booking.confirmation', $review->reference))
            ->assertOk()
            ->assertSee('Under review');
        $this->assertSame('Cancellation in progress', $this->booking(['status' => 'confirmed', 'cancellation_requested_at' => now()])->guestStatusLabel());
    }

    public function test_flight_details_popup_gets_flight_details(): void
    {
        $this->booking([
            'status' => 'pending_payment', 'flight_journey_type' => 'ONEWAY', 'flight_cabin_class' => 'PREMIUM_ECONOMY',
            'pax_infants' => 1, 'discount_amount' => 0,
        ]);

        $html = $this->actingAs($this->user)->get(route('history'))->assertOk()->getContent();
        preg_match("/data-booking='([^']+)'/", $html, $m);
        $data = json_decode(html_entity_decode($m[1]), true);

        $this->assertSame('flight', $data['vertical']);
        $this->assertSame('One way', $data['location']);
        $facts = collect($data['facts'])->mapWithKeys(fn ($f) => [$f[0] => $f[1]]);
        $this->assertSame('Premium Economy', $facts['Cabin']);
        $this->assertSame('1 Adult, 1 Infant', $facts['Travellers']);
        $this->assertSame(now()->addDays(20)->format('D, d M Y'), $facts['Departure']);
        $this->assertArrayNotHasKey('Return', $facts->all());
        $this->assertSame('Base fare', $data['baseLabel']);
        $this->assertNull($data['discountAmount']);
    }

    private function popupData(): array
    {
        $html = $this->actingAs($this->user)->get(route('history'))->assertOk()->getContent();
        preg_match("/data-booking='([^']+)'/", $html, $m);

        return json_decode(html_entity_decode($m[1]), true);
    }

    public function test_hotel_popup_shows_the_saved_cancellation_policy(): void
    {
        // Paid 5,600; TripJack's price 5,000. Free for 5 days, then the
        // hotel keeps 4,200 of TripJack's 5,000 → 800 back.
        $freeTill = now('Asia/Kolkata')->addDays(5)->setTime(12, 0);
        $this->booking([
            'vertical' => 'hotel', 'status' => 'confirmed', 'tripjack_booking_id' => 'TJ1',
            'check_in' => now()->addDays(10)->toDateString(), 'check_out' => now()->addDays(12)->toDateString(),
            'discount_amount' => '0.00', 'management_fee' => 0,
            'cancellation_policy' => ['isRefundable' => true, 'penalties' => [
                ['from' => now('Asia/Kolkata')->subDay()->format('Y-m-d\TH:i'), 'to' => $freeTill->format('Y-m-d\TH:i'), 'amount' => 0],
                ['from' => $freeTill->format('Y-m-d\TH:i'), 'to' => now('Asia/Kolkata')->addDays(10)->format('Y-m-d\TH:i'), 'amount' => 4200],
            ]],
        ]);

        $data = $this->popupData();
        $policy = $data['policy'];
        $this->assertNull($data['discountAmount']);
        $this->assertSame('ok', $policy['tone']);
        $this->assertSame('Free cancellation till '.$freeTill->format('j M Y').', 12:00 PM IST', $policy['strip']['title']);
        $this->assertStringContainsString('days left · cancel today and get the full amount back', $policy['strip']['sub']);
        $this->assertStringContainsString('/booking/', $data['cancelUrl']);

        $this->assertSame(['If you cancel today', '₹5,600.00 back'], [$policy['cards'][0]['label'], $policy['cards'][0]['value']]);
        $this->assertSame('₹800.00 back', $policy['cards'][1]['value']);

        $this->assertSame(['Full refund', '₹800.00'], array_column($policy['rows'], 'back'));
        $this->assertTrue($policy['rows'][0]['now']);
        $this->assertSame(['free', 'partial'], array_column($policy['bar']['segments'], 'kind'));
        $this->assertNotNull($policy['bar']['today']);
        $this->assertStringEndsWith('/cancellation-policy#hotels', $policy['url']);
    }

    public function test_free_cancellation_that_has_ended_says_so(): void
    {
        $booking = $this->booking([
            'vertical' => 'hotel', 'status' => 'confirmed', 'check_in' => now()->addDays(3)->toDateString(),
            'cancellation_policy' => ['isRefundable' => true, 'penalties' => [
                ['from' => now('Asia/Kolkata')->subDays(9)->format('Y-m-d\TH:i'), 'to' => now('Asia/Kolkata')->subDay()->format('Y-m-d\TH:i'), 'amount' => 0],
                ['from' => now('Asia/Kolkata')->subDay()->format('Y-m-d\TH:i'), 'to' => now('Asia/Kolkata')->addDays(3)->format('Y-m-d\TH:i'), 'amount' => 5000],
            ]],
        ]);
        $policy = $booking->guestCancellationPolicy();

        $this->assertSame('warn', $policy['tone']);
        $this->assertStringStartsWith('Free cancellation ended on', $policy['strip']['title']);
        $this->assertSame('Cancelling now gives no refund.', $policy['strip']['sub']);
        $this->assertSame('No refund', $policy['cards'][0]['value']);
        $this->assertTrue($policy['rows'][0]['past']);
    }

    public function test_older_hotel_bookings_and_flights_still_get_a_policy(): void
    {
        $old = $this->booking(['vertical' => 'hotel', 'status' => 'confirmed', 'check_in' => now()->addDays(5)->toDateString(), 'tripjack_rate_source' => ['option_key' => 'X|deluxe room|room only|non-refundable']]);
        $policy = $old->guestCancellationPolicy();
        $this->assertSame('bad', $policy['tone']);
        $this->assertSame('Non-refundable rate', $policy['strip']['title']);
        $this->assertSame([['label' => 'No refund', 'kind' => 'none', 'share' => 100.0]], $policy['bar']['segments']);

        // Refundable but no saved slabs: words only, no made-up timeline.
        $refundable = $this->booking(['vertical' => 'hotel', 'status' => 'confirmed', 'check_in' => now()->addDays(5)->toDateString(), 'tripjack_rate_source' => ['option_key' => 'X|deluxe room|room only|refundable']])->guestCancellationPolicy();
        $this->assertSame('Refundable rate', $refundable['strip']['title']);
        $this->assertNull($refundable['bar']);
        $this->assertSame([], $refundable['rows']);

        // Cancelled: the policy stays, but nothing about cancelling today.
        $this->assertNull($this->booking(['vertical' => 'hotel', 'check_in' => now()->addDays(5)->toDateString(), 'tripjack_rate_source' => ['option_key' => 'X|r|room only|refundable']])->guestCancellationPolicy()['strip']);
        $this->assertNull($this->booking(['vertical' => 'hotel'])->guestCancellationPolicy()['tone']);

        $flight = $this->booking(['status' => 'confirmed', 'flight_itinerary' => ['segments' => [], 'refundType' => 1]]);
        $this->assertSame('ok', $flight->guestCancellationPolicy()['tone']);
        $this->assertSame('Refundable fare', $flight->guestCancellationPolicy()['strip']['title']);
        $this->assertStringContainsString('₹118 per passenger', implode(' ', $flight->guestCancellationPolicy()['rules']));
        $this->assertNull($this->booking(['vertical' => 'cab'])->guestCancellationPolicy());
    }

    public function test_voucher_policy_and_hotel_instructions_are_kept_from_booking_details(): void
    {
        $booking = $this->booking(['vertical' => 'hotel', 'status' => 'confirmed', 'check_in' => now()->addDays(10)->toDateString(), 'management_fee' => 0,
            'cancellation_policy' => ['isRefundable' => true, 'penalties' => []]]);
        $details = ['itemInfos' => ['HOTEL' => ['hInfo' => [
            'ops' => [['cnp' => ['ifra' => false, 'inra' => false, 'pd' => [
                ['fdt' => '2026-12-22T10:00', 'tdt' => '2027-01-02T05:59', 'am' => 0],
                ['fdt' => '2027-01-02T05:59', 'tdt' => '2027-01-06T00:00', 'am' => 4000],
            ]]]],
            'inst' => [
                ['type' => 'CHECKIN_INSTRUCTIONS', 'msg' => json_encode(['Instructions' => 'Extra-person charges may apply and vary depending on property policyGovernment-issued photo ID is required'])],
                ['type' => 'FEES', 'msg' => '<p>City tax: AED 20 per night</p>'],
            ],
        ]]]];

        app(\App\Services\HotelBookingService::class)->storeVoucherDetails($booking, $details);
        $booking->refresh();

        $this->assertTrue($booking->cancellation_policy['isRefundable']);
        $this->assertSame(4000.0, (float) $booking->cancellation_policy['penalties'][1]['amount']);
        $this->assertSame([
            ['title' => 'Check-in instructions', 'items' => [['heading' => 'Instructions', 'text' => "Extra-person charges may apply and vary depending on property policy\nGovernment-issued photo ID is required"]]],
            ['title' => 'Fees payable at the hotel', 'items' => [['heading' => '', 'text' => 'City tax: AED 20 per night']]],
        ], $booking->hotel_instructions);

        // Shown in the popup: charges as the guest pays them, and the Terms tab.
        $policy = $booking->guestCancellationPolicy();
        $this->assertSame(['₹0.00', '₹4,600.00'], array_column($policy['rows'], 'charge'));
        $this->assertSame(['Full refund', '₹1,000.00'], array_column($policy['rows'], 'back'));
        $this->assertSame('No Show will attract full cancellation charge unless otherwise specified.', $policy['notes'][0]);
        $this->assertSame('Check-in instructions', $policy['instructions'][0]['title']);
        $this->assertContains('City tax and resort fee (if any) are to be paid directly to the hotel.', $policy['terms']);
    }

    public function test_messages_follow_what_actually_happened(): void
    {
        $refunded = $this->booking(['cancellation_reason' => 'Cancelled. Refunded INR 4200 automatically.']);
        Payment::create(['booking_id' => $refunded->id, 'razorpay_order_id' => 'o1', 'razorpay_payment_id' => 'p1', 'amount' => 5600, 'currency' => 'INR', 'status' => 'partially_refunded', 'refund_amount' => 4200]);
        $this->assertStringContainsString('INR 4,200.00 has been refunded', $refunded->guestCancellationMessage());

        $this->assertStringContainsString('no refund is due', $this->booking(['vertical' => 'hotel', 'cancellation_reason' => 'Cancelled with a cancellation penalty of INR 5000.00 — no refund due.'])->guestCancellationMessage());
        $this->assertStringContainsString('no payment was taken', $this->booking(['cancellation_reason' => 'Hold released by guest before payment.'])->guestCancellationMessage());
        $this->assertStringContainsString('being processed', $this->booking(['status' => 'confirmed', 'cancellation_requested_at' => now(), 'cancellation_reason' => 'Cancellation requested — TripJack reports status: PENDING. Refund not yet processed.'])->guestCancellationMessage());
        $this->assertNull($this->booking(['status' => 'confirmed'])->guestCancellationMessage());
    }
}
