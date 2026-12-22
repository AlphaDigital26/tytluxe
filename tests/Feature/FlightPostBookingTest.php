<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use App\Services\FlightAncillaryService;
use App\Services\FlightBookingService;
use App\Services\Payment\RazorpayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Doubles\FakeRazorpayService;
use Tests\TestCase;

class FlightPostBookingTest extends TestCase
{
    use RefreshDatabase;

    protected FakeRazorpayService $razorpay;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->razorpay = new FakeRazorpayService();
        $this->app->instance(RazorpayService::class, $this->razorpay);
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    protected function booking(array $extra = []): Booking
    {
        return Booking::forceCreate(array_merge([
            'reference' => 'TYT'.strtoupper(substr(md5(uniqid()), 0, 8)),
            'user_id' => $this->user->id,
            'vertical' => 'flight',
            'status' => 'confirmed',
            'tripjack_booking_id' => 'TJS'.random_int(100000, 999999),
            'flight_route' => 'DEL - COK',
            'flight_departure_date' => now()->addDays(20)->toDateString(),
            'pax_adults' => 2,
            'pax_children' => 0,
            'pax_infants' => 1,
            'lead_guest_name' => 'Rahul Probe',
            'base_amount' => 10000,
            'total_amount' => 11000,
            'tripjack_total_price' => 10000,
            // 11,000 = TripJack 10,000 + our markup 600 (571.43 + 5% GST) + payment charge 400.
            'margin_amount' => 571.43,
            'gst_on_margin' => 28.57,
            'razorpay_recovery' => 400,
            'flight_legs' => [['src' => 'DEL', 'dest' => 'COK', 'departureDate' => '2026-10-21']],
            'flight_segments_payload' => ['travellerInfo' => [
                ['fN' => 'Rahul', 'lN' => 'Probe', 'pt' => 'ADULT'],
                ['fN' => 'Priya', 'lN' => 'Probe', 'pt' => 'ADULT'],
                ['fN' => 'Aarav', 'lN' => 'Probe', 'pt' => 'INFANT'],
            ]],
        ], $extra));
    }

    protected function payment(Booking $b, float $amount, string $purpose, string $payId): Payment
    {
        return Payment::create([
            'booking_id' => $b->id, 'razorpay_order_id' => 'order_'.$payId, 'razorpay_payment_id' => $payId,
            'amount' => $amount, 'currency' => 'INR', 'status' => 'captured', 'purpose' => $purpose,
        ]);
    }

    protected function fakeSsr(): void
    {
        $bag = [['code' => 'B15', 'amount' => 900, 'desc' => '15kg'], ['code' => 'B20', 'amount' => 1200, 'desc' => '20kg']];
        Http::fake([
            '*/ancillaries/fetch/ssr' => Http::response(['tripInfos' => [['sI' => [
                ['id' => 'S1', 'fD' => ['aI' => ['code' => '6E'], 'fN' => '101'], 'da' => ['code' => 'DEL'], 'aa' => ['code' => 'BLR'], 'dt' => '2026-10-21T06:00', 'at' => '2026-10-21T08:45',
                    'bI' => ['tI' => [
                        ['id' => 't1', 'fN' => 'Rahul', 'lN' => 'Probe', 'pt' => 'ADULT', 'ssrInfo' => ['BAGGAGE' => $bag, 'MEAL' => [['code' => 'VGML2', 'amount' => 400]]], 'ssrMealInfos' => [['code' => 'VGML', 'desc' => 'Veg meal']]],
                        ['id' => 't2', 'fN' => 'Priya', 'lN' => 'Probe', 'pt' => 'ADULT', 'ssrInfo' => ['BAGGAGE' => $bag, 'MEAL' => [['code' => 'VGML2', 'amount' => 400]]], 'ssrSeatInfos' => ['code' => 'X3C', 'seatNo' => '3C']],
                        ['id' => 't3', 'fN' => 'Aarav', 'lN' => 'Probe', 'pt' => 'INFANT', 'ssrInfo' => ['BAGGAGE' => $bag]],
                    ]]],
                ['id' => 'S2', 'fD' => ['aI' => ['code' => '6E'], 'fN' => '202'], 'da' => ['code' => 'BLR'], 'aa' => ['code' => 'COK'], 'dt' => '2026-10-21T10:00', 'at' => '2026-10-21T11:10',
                    'bI' => ['tI' => [
                        ['id' => 't1b', 'fN' => 'Rahul', 'lN' => 'Probe', 'pt' => 'ADULT', 'ssrInfo' => ['BAGGAGE' => [['code' => 'B15'], ['code' => 'B20']], 'MEAL' => [['code' => 'VGML2', 'amount' => 400]]]],
                        ['id' => 't2b', 'fN' => 'Priya', 'lN' => 'Probe', 'pt' => 'ADULT', 'ssrInfo' => ['BAGGAGE' => [['code' => 'B15'], ['code' => 'B20']]]],
                    ]]],
            ]]], 'status' => ['success' => true]]),
            '*/ancillaries/fetch/seat' => Http::response(['tripSeatMap' => ['tripSeat' => ['S1' => ['sData' => ['row' => 1, 'column' => 1], 'sInfo' => [
                ['seatNo' => '1A', 'code' => 'S1A', 'amount' => 300, 'isBooked' => false, 'seatPosition' => ['row' => 1, 'column' => 1]],
            ]]]], 'status' => ['success' => true]]),
        ]);
    }

    public function test_fetch_options_skips_infants_and_flags_already_added_meal_and_seat(): void
    {
        $this->fakeSsr();
        $groups = app(FlightAncillaryService::class)->fetchOptions($this->booking());

        $s1 = $groups[0]['segments'][0]['travellers'];
        $this->assertSame(['t1', 't2'], array_column($s1, 'id'), 'infant must be excluded');
        $this->assertCount(1, $s1[0]['alreadyMeal']);
        $this->assertSame('3C', $s1[1]['alreadySeat'][0]['seatNo'], 'object-shaped ssrSeatInfos normalised');
        $this->assertSame([], $s1[0]['alreadySeat']);
    }

    public function test_connecting_baggage_is_sent_per_traveller_on_every_segment_and_repeat_meal_seat_ignored(): void
    {
        $this->fakeSsr();
        $svc = app(FlightAncillaryService::class);
        $groups = $svc->fetchOptions($this->booking());

        $built = $svc->buildSsrPayload($groups, [
            'S1' => [
                't1' => ['baggage' => 'B15', 'meal' => 'VGML2'], // meal already added -> ignored
                't2' => ['baggage' => 'B20', 'seat' => 'S1A'],   // seat already added -> ignored
            ],
        ]);

        $this->assertSame(2100.0, $built['total']);
        $this->assertSame([
            ['id' => 'S1', 'bI' => ['tI' => [
                ['id' => 't1', 'sbi' => ['code' => 'B15', 'amount' => 900.0]],
                ['id' => 't2', 'sbi' => ['code' => 'B20', 'amount' => 1200.0]],
            ]]],
            ['id' => 'S2', 'bI' => ['tI' => [
                ['id' => 't1b', 'sbi' => ['code' => 'B15', 'amount' => 0]],
                ['id' => 't2b', 'sbi' => ['code' => 'B20', 'amount' => 0]],
            ]]],
        ], $built['segmentInfos']);
    }

    public function test_successful_earlier_addition_blocks_repeat_meal(): void
    {
        $this->fakeSsr();
        // Live SSRAmendmentDetails shape (2026-10-01): segment under `sI`,
        // travellers identified by name only.
        $booking = $this->booking(['flight_ssr_confirmed' => ['AM1' => ['status' => 'SUCCESS', 'details' => [
            ['sI' => 'S2', 'tI' => [['fN' => 'Rahul', 'lN' => 'Probe', 'ssrMealInfos' => [['code' => 'VGML2']]]]],
        ]]]]);
        $s2 = app(FlightAncillaryService::class)->fetchOptions($booking)[0]['segments'][1]['travellers'];
        $this->assertCount(1, $s2[0]['alreadyMeal']);
        $this->assertSame([], $s2[1]['alreadyMeal']);
    }

    public function test_seat_already_on_booking_details_blocks_a_second_seat(): void
    {
        $this->fakeSsr();
        // Live: Fetch SSR omits seats, Booking Details lists them by "FROM-TO".
        Http::fake(['*/booking-details' => Http::response(['order' => ['status' => 'SUCCESS'], 'itemInfos' => ['AIR' => ['travellerInfos' => [
            ['id' => 1, 'fN' => 'Rahul', 'lN' => 'Probe', 'ssrSeatInfos' => ['DEL-BLR' => ['code' => '4A', 'amount' => 800]]],
        ]]], 'status' => ['success' => true]])]);
        $svc = app(FlightAncillaryService::class);
        $groups = $svc->fetchOptions($this->booking());

        $this->assertSame('4A', $groups[0]['segments'][0]['travellers'][0]['alreadySeat'][0]['code']);
        $built = $svc->buildSsrPayload($groups, ['S1' => ['t1' => ['seat' => 'S1A']]]);
        $this->assertNull($built, 'second seat for the same traveller/segment is not sent');
    }

    protected function reissueDetails(string $status): array
    {
        return [
            'order' => ['status' => $status],
            'itemInfos' => ['AIR' => ['travellerInfos' => [
                ['ti' => 'Mr', 'fN' => 'Rahul', 'lN' => 'Probe', 'pnrDetails' => ['DEL-COK' => 'NEW123'], 'ticketNumberDetails' => ['DEL-COK' => '0981111111111']],
                ['ti' => 'Ms', 'fN' => 'Priya', 'lN' => 'Probe', 'pnrDetails' => ['DEL-COK' => 'NEW123'], 'ticketNumberDetails' => ['DEL-COK' => '0982222222222']],
            ]]],
            'status' => ['success' => true],
        ];
    }

    public function test_reschedule_reads_new_pnr_only_after_the_five_second_wait(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        Http::fake(['*/amendment/auto-reissue' => Http::response(['bookingId' => 'TJSNEW1', 'status' => ['success' => true]])]);
        $booking = $this->booking([
            'tripjack_flight_pnr' => ['DEL-COK' => 'OLD123'],
            'flight_reissue_pending' => [
                'newBookingId' => 'TJSNEW1', 'oldBookingId' => 'TJSOLD1', 'legIndex' => 0,
                'newDepartureDate' => '2026-10-25T06:00', 'amount' => 1500, 'travellerInfo' => [],
            ],
        ]);
        $payment = Payment::create([
            'booking_id' => $booking->id, 'razorpay_order_id' => 'order_r', 'razorpay_payment_id' => 'pay_r',
            'amount' => 1500, 'currency' => 'INR', 'status' => 'created', 'purpose' => 'flight_reissue',
        ]);

        app(\App\Services\FlightReissueService::class)->confirmAfterPayment($payment, $this->razorpay);

        $booking->refresh();
        $this->assertSame('TJSNEW1', $booking->tripjack_booking_id);
        $this->assertNull($booking->tripjack_flight_pnr); // old PNR no longer shown
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'booking-details'));
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\PollFlightBookingStatusJob::class, fn ($job) => $job->delay !== null);

        Http::fake(['*/booking-details' => Http::response($this->reissueDetails('SUCCESS'))]);
        (new \App\Jobs\PollFlightBookingStatusJob($booking->id))->handle(app(\App\Services\TripJack\TripJackFlightClient::class), app(FlightBookingService::class), $this->razorpay);

        $booking->refresh();
        $this->assertSame(['DEL-COK' => 'NEW123'], $booking->tripjack_flight_pnr);
        $this->assertCount(2, $booking->tripjack_flight_ticket_numbers);
        $this->assertSame('confirmed', $booking->status);
    }

    public function test_reschedule_to_a_much_cheaper_flight_refunds_the_difference(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        \Illuminate\Support\Facades\Mail::fake();
        $booking = $this->booking(['tripjack_flight_pnr' => ['DEL-COK' => 'OLD123']]);
        $this->payment($booking, 11000, 'booking', 'pay_fare');
        // New fare 4,350 below the old one after all fees: TF is negative.
        Http::fake([
            '*/reissue/review' => Http::response(['bookingId' => 'TJSNEW2', 'tripInfos' => [['sI' => [['dt' => '2026-10-25T06:00']]]],
                'totalPriceInfo' => ['totalFareDetail' => ['fC' => ['TF' => -4350]]], 'status' => ['success' => true]]),
            '*/amendment/auto-reissue' => Http::response(['bookingId' => 'TJSNEW2', 'status' => ['success' => true]]),
        ]);

        // 4,350 back from TripJack, less our ₹100 service charge + ₹18 GST.
        $this->post(route('flights.reissue.review', $booking->reference), ['price_id' => 'P1', 'leg_index' => 0])
            ->assertRedirect(route('hotel.booking.confirmation', $booking->reference))
            ->assertSessionHas('booking_success', fn ($m) => str_contains($m, '₹4,232.00'));

        // Booked with TripJack at its own (negative) TF, then 4,232 refunded to the guest.
        Http::assertSent(fn ($r) => str_contains($r->url(), 'auto-reissue') && $r['paymentInfos'][0]['amount'] == -4350);
        $this->assertSame([['pay_fare', 423200]], array_map(fn ($r) => [$r['payment_id'], $r['amount']], $this->razorpay->refunds));

        $booking->refresh();
        $this->assertSame('TJSNEW2', $booking->tripjack_booking_id);
        $this->assertSame(-4350.0, $booking->reissueSupplierCost());
        $this->assertSame(4232.0, (float) collect($booking->flight_reissue_history)->last()['differenceRefunded']);
        $this->assertSame(4232.0, $booking->invoiceTotals()['refunded']);
        $this->assertNull($booking->manual_refund_due_at);

        // A later cancellation counts TripJack's cost as 10,000 − 4,350.
        $booking->update(['cancellation_requested_at' => now()]);
        app(FlightBookingService::class)->finalizeCancellation($booking, ['amendmentStatus' => 'SUCCESS', 'refundableAmount' => 5650]);
        // TripJack's 5,650 + our 600 markup − 3 × ₹118 (the 400 payment charge was never in that sum).
        $this->assertSame(589600, $this->razorpay->refunds[1]['amount']);
    }

    public function test_reschedule_charges_tripjacks_price_plus_our_service_charge_gst_and_gateway_fee(): void
    {
        $booking = $this->booking();
        Http::fake([
            '*/reissue/review' => Http::response(['bookingId' => 'TJSNEW3', 'tripInfos' => [['sI' => [['dt' => '2026-10-25T06:00']]]],
                'totalPriceInfo' => ['totalFareDetail' => ['fC' => ['TF' => 2000]]], 'status' => ['success' => true]]),
            '*/user-detail*' => Http::response(['user' => ['bs' => ['balance' => 100000]], 'status' => ['success' => true]]),
        ]);

        $this->post(route('flights.reissue.review', $booking->reference), ['price_id' => 'P1', 'leg_index' => 0])
            ->assertOk()
            ->assertSee('Confirm Your Reschedule')
            ->assertSee('Reschedule service charge');

        // 2,000 (TripJack) + 100 + 18 GST = 2,118, then the gateway fee.
        $payment = $booking->payments()->where('purpose', 'flight_reissue')->firstOrFail();
        // Whole rupees: 2,169.19 → 2,169.
        $this->assertSame(2169.0, (float) $payment->amount);
        // TripJack is still sent its own 2,000 when the reissue is booked.
        $this->assertSame(2000.0, (float) $booking->fresh()->flight_reissue_pending['amount']);
    }

    public function test_extras_added_after_booking_carry_the_gateway_fee_but_tripjack_gets_its_own_price(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        Http::fake(['*/amendment/add/ssr' => Http::response(['amendmentIds' => ['A9'], 'status' => ['success' => true]])]);
        $booking = $this->booking(['flight_ssr_pending_selection' => ['segmentInfos' => [['id' => 'S1', 'bI' => ['tI' => [['id' => 't1', 'sbi' => ['code' => 'B15', 'amount' => 900]]]]]], 'tripjackAmount' => 900]]);
        $payment = Payment::create([
            'booking_id' => $booking->id, 'razorpay_order_id' => 'order_s', 'razorpay_payment_id' => 'pay_s',
            'amount' => \App\Services\FlightPricingService::withGatewayFee(900), 'currency' => 'INR', 'status' => 'created', 'purpose' => 'flight_ssr',
        ]);

        app(FlightAncillaryService::class)->confirmAfterPayment($payment, $this->razorpay);

        $this->assertSame(922.0, (float) $payment->amount); // 921.75, in whole rupees
        Http::assertSent(fn ($r) => ($r['paymentInfos'][0]['amount'] ?? null) == 900);
        $this->assertSame('pending', $booking->fresh()->flight_ssr_status);
    }

    public function test_an_old_tab_cannot_pay_for_extras_chosen_later_in_another_tab(): void
    {
        Http::fake();
        // The newer, dearer selection belongs to order_new; the guest pays the old cheap order.
        $booking = $this->booking(['flight_ssr_pending_selection' => ['segmentInfos' => [['id' => 'S1']], 'tripjackAmount' => 5000, 'orderId' => 'order_new']]);
        $old = Payment::create(['booking_id' => $booking->id, 'razorpay_order_id' => 'order_old', 'razorpay_payment_id' => 'pay_old',
            'amount' => 921.75, 'currency' => 'INR', 'status' => 'created', 'purpose' => 'flight_ssr']);

        app(FlightAncillaryService::class)->confirmAfterPayment($old, $this->razorpay);

        Http::assertNothingSent(); // the dearer extras are not added
        $this->assertSame('refunded', $old->fresh()->status);
        $this->assertSame('pay_old', $this->razorpay->refunds[0]['payment_id']);
    }

    public function test_extras_paid_on_a_retry_after_a_declined_attempt_are_added(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        Http::fake(['*/amendment/add/ssr' => Http::response(['amendmentIds' => ['A9'], 'status' => ['success' => true]])]);
        $booking = $this->booking(['flight_ssr_pending_selection' => ['segmentInfos' => [['id' => 'S1']], 'tripjackAmount' => 900, 'orderId' => 'order_s2']]);
        // The webhook marked the first (declined) attempt failed; the retry in the same checkout succeeded.
        $payment = Payment::create(['booking_id' => $booking->id, 'razorpay_order_id' => 'order_s2', 'razorpay_payment_id' => 'pay_retry',
            'amount' => 921.75, 'currency' => 'INR', 'status' => 'failed', 'purpose' => 'flight_ssr']);

        app(FlightAncillaryService::class)->confirmAfterPayment($payment, $this->razorpay);

        Http::assertSent(fn ($r) => str_contains($r->url(), 'add/ssr'));
        $this->assertSame([], $this->razorpay->refunds);
    }

    public function test_a_second_reschedule_payment_after_the_reschedule_is_refunded(): void
    {
        Http::fake();
        $booking = $this->booking(['flight_reissued_at' => now()]);
        $late = Payment::create(['booking_id' => $booking->id, 'razorpay_order_id' => 'order_re2', 'razorpay_payment_id' => 'pay_re2',
            'amount' => 2200, 'currency' => 'INR', 'status' => 'created', 'purpose' => 'flight_reissue']);

        app(\App\Services\FlightReissueService::class)->confirmAfterPayment($late, $this->razorpay);

        Http::assertNothingSent();
        $this->assertSame('refunded', $late->fresh()->status);
        $this->assertSame([['pay_re2', 220000]], array_map(fn ($r) => [$r['payment_id'], $r['amount']], $this->razorpay->refunds));
    }

    public function test_failed_reissue_never_refunds_the_original_ticket_payment(): void
    {
        $booking = $this->booking(['flight_reissued_at' => now(), 'tripjack_confirm_attempted_at' => now()->subMinute()]);
        $this->payment($booking, 11000, 'booking', 'pay_fare');
        Http::fake(['*/booking-details' => Http::response($this->reissueDetails('FAILED'))]);

        $this->get(route('hotel.booking.confirmation', $booking->reference))->assertOk();

        $booking->refresh();
        $this->assertSame([], $this->razorpay->refunds);
        $this->assertSame('confirmed', $booking->status);
        $this->assertStringContainsString('ended FAILED', $booking->admin_note);
    }

    public function test_cancelling_a_rescheduled_booking_refunds_tripjacks_amount_newest_payment_first(): void
    {
        $booking = $this->booking(['flight_reissued_at' => now(), 'cancellation_requested_at' => now(),
            'flight_reissue_history' => [['amountPaid' => 2000]]]); // TripJack's reissue TF
        $this->payment($booking, 11000, 'booking', 'pay_fare');
        $this->travel(1)->minutes();
        $this->payment($booking, 2000, 'flight_reissue', 'pay_reissue'); // taken at TripJack's own price

        // TripJack refunds 9000 of its 12000 (10000 fare + 2000 reschedule):
        // the guest gets 9000 + 600 markup − 354 fee =
        // 9246 — the reschedule payment first, then the original fare payment.
        app(FlightBookingService::class)->finalizeCancellation($booking, ['amendmentStatus' => 'SUCCESS', 'refundableAmount' => 9000]);

        $this->assertSame([['pay_reissue', 200000], ['pay_fare', 724600]], array_map(fn ($r) => [$r['payment_id'], $r['amount']], $this->razorpay->refunds));
        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertNull($booking->fresh()->manual_refund_due_at);
    }

    public function test_free_flight_cancellation_keeps_payment_charge_and_portal_fee_and_airline_full_refund_everything(): void
    {
        $free = $this->booking(['cancellation_requested_at' => now()]);
        $this->payment($free, 11000, 'booking', 'pay_free');
        app(FlightBookingService::class)->finalizeCancellation($free, ['amendmentStatus' => 'SUCCESS', 'refundableAmount' => 10000]);
        $this->assertSame(1024600, $this->razorpay->refunds[0]['amount']); // 11000 − 400 payment charge − 3 × ₹118 = 10,246

        $airline = $this->booking(['cancellation_requested_at' => now()]);
        $this->payment($airline, 11000, 'booking', 'pay_airline');
        app(FlightBookingService::class)->finalizeCancellation($airline, ['amendmentStatus' => 'SUCCESS', 'refundableAmount' => 10000], type: 'FULL_REFUND');
        $this->assertSame(1100000, $this->razorpay->refunds[1]['amount']); // airline's fault: everything back
    }

    public function test_flight_management_fee_is_never_refunded(): void
    {
        $fee = ['management_fee' => 100, 'management_fee_gst' => 18];

        // Free cancellation: the new rule (the fee isn't part of what's refunded).
        $free = $this->booking(['cancellation_requested_at' => now()] + $fee);
        $this->payment($free, 11000, 'booking', 'pay_free');
        app(FlightBookingService::class)->finalizeCancellation($free, ['amendmentStatus' => 'SUCCESS', 'refundableAmount' => 10000]);
        $this->assertSame(1024600, $this->razorpay->refunds[0]['amount']);

        // Flight cancelled by the airline: still keeps the ₹100.
        $airline = $this->booking(['cancellation_requested_at' => now()] + $fee);
        $this->payment($airline, 11000, 'booking', 'pay_airline');
        app(FlightBookingService::class)->finalizeCancellation($airline, ['amendmentStatus' => 'SUCCESS', 'refundableAmount' => 10000], type: 'FULL_REFUND');
        $this->assertSame(1090000, $this->razorpay->refunds[1]['amount']);

        // With airline charges: TripJack's 7000 + 600 markup − 354 (paid 11000 − 3000 airline − 400 payment charge − 354).
        $penalty = $this->booking(['cancellation_requested_at' => now()] + $fee);
        $this->payment($penalty, 11000, 'booking', 'pay_penalty');
        app(FlightBookingService::class)->finalizeCancellation($penalty, ['amendmentStatus' => 'SUCCESS', 'refundableAmount' => 7000]);
        $this->assertSame(724600, $this->razorpay->refunds[2]['amount']);
    }

    public function test_infant_is_cancelled_with_its_adult_and_never_alone(): void
    {
        $booking = $this->booking();
        $svc = app(FlightBookingService::class);

        $this->assertSame([0 => 2], $svc->infantPartners($booking->flight_segments_payload['travellerInfo']));

        $rahul = $svc->cancellationScope($booking, 'travellers', [], [0]);
        $this->assertSame(['Rahul', 'Aarav'], array_column($rahul['trips'][0]['travellers'], 'fn'));
        $this->assertSame(['ADULT' => 1, 'INFANT' => 1], $rahul['paxCounts']);

        $priya = $svc->cancellationScope($booking, 'travellers', [], [1]);
        $this->assertSame(['Priya'], array_column($priya['trips'][0]['travellers'], 'fn'));

        $this->assertNull($svc->cancellationScope($booking, 'travellers', [], [2]), 'infant alone is not a valid scope');

        $html = $this->get("/booking/{$booking->reference}/cancel")->getContent();
        $this->assertStringContainsString('+ infant Aarav Probe', $html);
        $this->assertStringNotContainsString('value="2"', $html);
    }

    public function test_reschedule_breakdown_adds_up_when_rssr_is_negative_and_unsupported_airline_says_so(): void
    {
        $booking = $this->booking(['pax_infants' => 0]);
        Http::fake([
            '*/booking-details' => Http::response(['order' => ['status' => 'SUCCESS'], 'itemInfos' => ['AIR' => ['travellerInfos' => [['id' => 1, 'pnrDetails' => ['DEL-COK' => 'ABC123']]]]], 'status' => ['success' => true]]),
            '*/reissue/poll/searchquery-list' => Http::sequence()
                ->push(['searchIds' => ['5-R-1'], 'requestIds' => ['1'], 'status' => ['success' => true]])
                ->push(['status' => ['success' => false, 'httpStatus' => 400], 'errors' => [['errCode' => '1157', 'message' => 'No matching reissue configuration found for the given supplier']]], 400),
            // Live values (IX, 2026-10-01): RSSR arrives negative.
            '*/reissue/poll/search' => Http::response(['searchResult' => ['tripInfos' => ['ONWARD' => [[
                'sI' => [['fD' => ['aI' => ['code' => 'IX', 'name' => 'Air India Express'], 'fN' => '1692'], 'duration' => 175, 'da' => ['code' => 'DEL'], 'aa' => ['code' => 'COK'], 'dt' => '2026-10-26T10:25', 'at' => '2026-10-26T13:20']],
                'totalPriceList' => [['id' => 'P1', 'fd' => ['ADULT' => [
                    'fC' => ['BF' => 1800, 'TAF' => 83, 'AFS' => 3000, 'RSSR' => -2375, 'TF' => 2508],
                    'afC' => ['AFS' => ['ARF' => 3000]],
                ]]]],
            ]]]], 'status' => ['success' => true]]),
        ]);
        $svc = app(\App\Services\FlightReissueService::class);

        $bd = $svc->search($booking, 0, '2026-10-26')['options'][0]['breakdown'];
        $this->assertSame(['fareDifference' => 3766.0, 'airlineFee' => 6000.0, 'serviceFee' => 0.0, 'ancillaryRefund' => 4750.0, 'total' => 5016.0], $bd);
        $this->assertSame($bd['total'], $bd['fareDifference'] + $bd['airlineFee'] + $bd['serviceFee'] - $bd['ancillaryRefund']);

        $unsupported = $svc->search($booking, 0, '2026-10-26');
        $this->assertFalse($unsupported['success']);
        $this->assertStringContainsString('Online rescheduling isn\'t available for this airline', $unsupported['message']);
    }

    public function test_partly_rejected_extras_refund_the_rejected_part(): void
    {
        // TripJack's 2,100 plus the gateway fee: the guest paid 2,150.76.
        $paid = \App\Services\FlightPricingService::withGatewayFee(2100);
        $booking = $this->booking(['flight_ssr_status' => 'pending', 'flight_ssr_amount_paid' => $paid]);
        $pay = $this->payment($booking, $paid, 'flight_ssr', 'pay_ssr_1');
        $svc = app(FlightAncillaryService::class);

        $svc->finalizeAmendment($booking, 'A1', ['amendmentStatus' => 'SUCCESS', 'totalAmount' => 1200], ['A1', 'A2'], $pay->id);
        $this->assertSame('pending', $booking->fresh()->flight_ssr_status);
        $svc->finalizeAmendment($booking, 'A2', ['amendmentStatus' => 'REJECTED', 'totalAmount' => 900], ['A1', 'A2'], $pay->id);
        $svc->finalizeAmendment($booking, 'A2', ['amendmentStatus' => 'REJECTED', 'totalAmount' => 900], ['A1', 'A2'], $pay->id); // duplicate job

        // The rejected 900, with the gateway fee the guest paid on it.
        $this->assertCount(1, $this->razorpay->refunds);
        $this->assertSame(92200, $this->razorpay->refunds[0]['amount']); // ₹922, whole rupees
        $this->assertSame('partially_confirmed', $booking->fresh()->flight_ssr_status);
        $this->assertEqualsWithDelta($paid - 922, (float) $booking->fresh()->flight_ssr_amount_paid, 0.01);
        $this->assertSame('partially_refunded', $pay->fresh()->status);
    }

    public function test_fully_rejected_extras_refund_everything(): void
    {
        $booking = $this->booking(['flight_ssr_status' => 'pending', 'flight_ssr_amount_paid' => 2100]);
        $pay = $this->payment($booking, 2100, 'flight_ssr', 'pay_ssr_2');

        app(FlightAncillaryService::class)->finalizeAmendment($booking, 'A1', ['amendmentStatus' => 'REJECTED'], ['A1'], $pay->id);

        $this->assertSame(210000, $this->razorpay->refunds[0]['amount']);
        $this->assertSame('refunded', $booking->fresh()->flight_ssr_status);
        $this->assertSame('refunded', $pay->fresh()->status);
    }

    public function test_cancel_quote_endpoint_shows_tripjacks_refund(): void
    {
        $booking = $this->booking();
        $this->payment($booking, 11000, 'booking', 'pay_fare_q');
        Http::fake(['*/amendment/amendment-charges' => Http::response(['bookingId' => 'x', 'trips' => [[
            'src' => 'DEL', 'dest' => 'COK', 'amendmentInfo' => ['ADULT' => ['amendmentCharges' => 1500, 'refundAmount' => 3500, 'totalFare' => 5000]],
        ]], 'status' => ['success' => true]])]);

        $this->postJson(route('flights.cancel.quote', $booking->reference), ['cancel_scope' => 'full'])
            // TripJack refunds 7,000 (airline keeps 1,500 × 2); the guest gets
            // that + our 600 markup − 3 × ₹118.
            ->assertOk()->assertJson(['quote' => [
                'refund' => 7246, 'airline_charges' => 3000, 'gateway' => 400, 'other_taxes' => 3400,
                'cancellation_fee' => 354, 'fee_label' => 'Cancellation fee', 'charges' => 3754, 'currency' => 'INR',
            ]]);

        // One adult = half of TripJack's fare: half the markup and payment charge, one ₹118.
        $this->postJson(route('flights.cancel.quote', $booking->reference), ['cancel_scope' => 'travellers', 'traveller_indexes' => [1]])
            ->assertOk()->assertJson(['quote' => ['refund' => 3682, 'airline_charges' => 1500, 'gateway' => 200, 'other_taxes' => 1700, 'cancellation_fee' => 118]]);

        $this->postJson(route('flights.cancel.quote', $booking->reference), ['cancel_scope' => 'travellers'])
            ->assertOk()->assertJson(['quote' => null, 'empty' => true]);

        Http::assertSent(fn ($r) => str_contains($r->url(), 'amendment-charges') && ($r['trips'][0]['travellers'][0]['fn'] ?? null) === 'Priya');
    }

    public function test_cancel_page_renders_refund_card_wired_to_quote_endpoint(): void
    {
        $booking = $this->booking();
        Http::fake(['*/amendment/amendment-charges' => Http::response(['status' => ['success' => false, 'httpStatus' => 400], 'errors' => [['errCode' => '2612']]], 400)]);

        $this->get("/booking/{$booking->reference}/cancel")
            ->assertOk()
            ->assertSee('id="cxQuoteBody"', false)
            ->assertSee(json_encode(route('flights.cancel.quote', $booking->reference)), false)
            ->assertDontSee('Free Same-Day Cancellation Available');
    }

    public function test_cancel_quote_is_private_to_the_booking_owner(): void
    {
        $booking = $this->booking();
        $this->actingAs(User::factory()->create());
        $this->postJson(route('flights.cancel.quote', $booking->reference))->assertForbidden();
    }

    public function test_cancellation_refunds_the_ticket_payment_not_a_later_extras_payment(): void
    {
        $booking = $this->booking(['cancellation_requested_at' => now()]);
        $this->payment($booking, 11000, 'booking', 'pay_fare_c');
        $this->travel(1)->minutes();
        $this->payment($booking, 500, 'flight_ssr', 'pay_ssr_c');

        app(FlightBookingService::class)->finalizeCancellation($booking, ['amendmentStatus' => 'SUCCESS', 'refundableAmount' => 7000]);

        $this->assertSame('pay_fare_c', $this->razorpay->refunds[0]['payment_id']);
        $this->assertSame(724600, $this->razorpay->refunds[0]['amount']); // 7000 + 600 − 354; the extras payment untouched
        $this->assertSame('cancelled', $booking->fresh()->status);
    }

    public function test_reschedule_options_show_full_journey_and_all_traveller_breakdown(): void
    {
        $booking = $this->booking(['pax_infants' => 0]);
        $fd = fn ($tf, $bf) => ['ADULT' => [
            'fC' => ['BF' => $bf, 'TAF' => 12, 'AFS' => 2950, 'RSSR' => 0, 'OTF' => 3509, 'TF' => $tf],
            'afC' => ['AFS' => ['ARF' => 2850, 'CRF' => 100]],
        ]];
        $seg = fn ($from, $to, $dt, $at, $fn, $sN, $cT = null) => array_filter([
            'fD' => ['aI' => ['code' => 'SG', 'name' => 'SpiceJet'], 'fN' => $fn], 'duration' => 100, 'cT' => $cT,
            'da' => ['code' => $from], 'aa' => ['code' => $to], 'dt' => $dt, 'at' => $at, 'sN' => $sN,
        ], fn ($v) => $v !== null);

        Http::fake([
            '*/booking-details' => Http::response(['order' => ['status' => 'SUCCESS'], 'itemInfos' => ['AIR' => ['travellerInfos' => [
                ['id' => 11, 'pnrDetails' => ['DEL-COK' => 'ABC123']], ['id' => 12, 'pnrDetails' => ['DEL-COK' => 'ABC123']],
            ]]], 'status' => ['success' => true]]),
            '*/reissue/poll/searchquery-list' => Http::response(['searchIds' => ['5-R-1'], 'requestIds' => ['R1'], 'status' => ['success' => true]]), // live shape
            '*/reissue/poll/search' => Http::response(['searchResult' => ['tripInfos' => ['ONWARD' => [
                ['sI' => [$seg('DEL', 'BLR', '2026-10-22T21:00', '2026-10-22T23:40', '101', 0, 60), $seg('BLR', 'COK', '2026-10-23T00:40', '2026-10-23T01:50', '202', 1)],
                    'totalPriceList' => [['id' => 'P-conn', 'fd' => $fd(5364, 2300)]]],
                ['sI' => [$seg('DEL', 'COK', '2026-10-22T16:30', '2026-10-22T19:40', '476', 0)],
                    'totalPriceList' => [['id' => 'P-direct', 'fd' => $fd(3212, 250)]]],
            ]]], 'status' => ['success' => true]]),
        ]);

        $result = app(\App\Services\FlightReissueService::class)->search($booking, 0, '2026-10-22');

        $this->assertSame(['P-direct', 'P-conn'], array_column($result['options'], 'id'), 'sorted cheapest first');
        [$direct, $conn] = $result['options'];
        $this->assertSame(6424.0, $direct['amountPayable'], 'TF x 2 adults');
        $this->assertSame(['fareDifference' => 524.0, 'airlineFee' => 5700.0, 'serviceFee' => 200.0, 'ancillaryRefund' => 0.0, 'total' => 6424.0], $direct['breakdown']);
        $this->assertSame(1, $conn['stops']);
        $this->assertSame('BLR', $conn['via']);
        $this->assertSame('COK', $conn['to']);
        $this->assertSame('2026-10-23T01:50', $conn['arrTime'], 'arrival of the final segment');
        $this->assertSame(260, $conn['duration']);
        $this->assertSame('SG 101, SG 202', $conn['flightNos']);

        $this->post(route('flights.reissue.search', $booking->reference), ['leg_index' => 0, 'new_date' => now()->addDays(21)->toDateString()])
            ->assertOk()
            ->assertSee('1 stop via BLR')
            ->assertSee('<sup>+1</sup>', false)
            ->assertSee('Airline reschedule fee')
            ->assertDontSee('pass this exact amount')
            ->assertDontSee("TripJack's reissue fee");
    }

    public function test_reschedule_with_no_flights_on_date_is_not_an_error(): void
    {
        $booking = $this->booking();
        Http::fake([
            '*/booking-details' => Http::response(['order' => ['status' => 'SUCCESS'], 'itemInfos' => ['AIR' => ['travellerInfos' => [['id' => 1, 'pnrDetails' => ['DEL-COK' => 'ABC123']]]]], 'status' => ['success' => true]]),
            '*/reissue/poll/searchquery-list' => Http::response(['searchIds' => ['5-R-9'], 'requestIds' => ['9'], 'status' => ['success' => true]]),
            // Live response, 2026-10-01:
            '*/reissue/poll/search' => Http::response(['status' => ['success' => false, 'httpStatus' => 400], 'errors' => [['errCode' => '1148', 'message' => 'No reissue results found for the given booking']]], 400),
        ]);

        $this->post(route('flights.reissue.search', $booking->reference), ['leg_index' => 0, 'new_date' => now()->addDays(21)->toDateString()])
            ->assertOk()
            ->assertSee('No flights found for this date')
            ->assertDontSee('couldn&#039;t fetch', false);
    }

    public function test_same_partial_cancellation_cannot_be_submitted_twice(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        Http::fake(['*/submit-amendment' => Http::sequence()
            ->push(['status' => ['success' => false, 'httpStatus' => 400], 'errors' => [['errCode' => '2540', 'message' => 'x']]], 400)
            ->push(['amendmentId' => 'AM1', 'status' => ['success' => true]])
            ->push(['amendmentId' => 'AM2', 'status' => ['success' => true]])]);
        $booking = $this->booking();
        $svc = app(FlightBookingService::class);
        $trips = $svc->cancellationScope($booking, 'travellers', [], [1])['trips'];

        $this->assertFalse($svc->submitCancellation($booking, $trips)['success'], 'TripJack refused');
        $this->assertTrue($svc->submitCancellation($booking, $trips)['success'], 'claim released after a refusal, so a retry works');
        $second = $svc->submitCancellation($booking, $trips);
        $this->assertFalse($second['success']);
        $this->assertStringContainsString('already being processed', $second['message']);
        $this->assertCount(2, Http::recorded(fn ($request) => str_contains($request->url(), 'submit-amendment')));

        $other = $svc->cancellationScope($booking, 'travellers', [], [0])['trips'];
        $this->assertTrue($svc->submitCancellation($booking, $other)['success'], 'a different traveller is a different request');
    }

    public function test_unresolved_cancellation_keeps_checking_slowly_then_stops(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        Http::fake(['*/amendment-details' => Http::response(['amendmentStatus' => 'REQUESTED', 'status' => ['success' => true]])]);
        $booking = $this->booking(['cancellation_requested_at' => now()]);
        $run = fn ($attempt) => app()->call([new \App\Jobs\PollFlightAmendmentJob($booking->id, 'AM9', $attempt), 'handle']);

        $run(3);
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\PollFlightAmendmentJob::class, fn ($j) => $j->delay->lt(now()->addMinute()));
        $this->assertNull($booking->fresh()->admin_note);

        $run(6);
        $this->assertStringContainsString('follow up with TripJack support', $booking->fresh()->admin_note);
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\PollFlightAmendmentJob::class, fn ($j) => $j->delay->gt(now()->addMinutes(29)));

        $pushedBefore = count(\Illuminate\Support\Facades\Queue::pushed(\App\Jobs\PollFlightAmendmentJob::class));
        $run(54);
        $this->assertCount($pushedBefore, \Illuminate\Support\Facades\Queue::pushed(\App\Jobs\PollFlightAmendmentJob::class), 'stops after 24h');
        $this->assertStringContainsString('automatic checking has stopped', $booking->fresh()->admin_note);

        $booking->update(['cancellation_requested_at' => now()->subMinutes(15)]);
        $this->get("/booking/{$booking->reference}")->assertSee('taking longer than usual');
    }

    public function test_second_partial_cancellation_still_refunds_against_partially_refunded_payment(): void
    {
        $booking = $this->booking();
        $pay = $this->payment($booking, 11000, 'booking', 'pay_fare_p');
        $pay->update(['status' => 'partially_refunded', 'refund_amount' => 3850]);

        app(FlightBookingService::class)->finalizeCancellation($booking, ['amendmentStatus' => 'SUCCESS', 'refundableAmount' => 3500], isFullBooking: false);

        $this->assertSame(350000, $this->razorpay->refunds[0]['amount']); // queued before the new rule: TripJack's refund as is
        $this->assertEquals(7350, $pay->fresh()->refund_amount);
    }

    public function test_partial_cancellation_refunds_its_share_of_markup_less_fee(): void
    {
        $booking = $this->booking();
        $this->payment($booking, 11000, 'booking', 'pay_fare_share');

        // One adult of two (half the booking): 3,500 from TripJack + 300 markup − ₹118.
        app(FlightBookingService::class)->finalizeCancellation($booking, ['amendmentStatus' => 'SUCCESS', 'refundableAmount' => 3500], isFullBooking: false, share: 0.5, passengers: 1);

        $this->assertSame(368200, $this->razorpay->refunds[0]['amount']);
    }

    public function test_cancel_page_shows_refund_other_taxes_and_fee(): void
    {
        $booking = $this->booking();
        Http::fake(['*/amendment/amendment-charges' => Http::response(['status' => ['success' => false]], 400)]);

        $this->get("/booking/{$booking->reference}/cancel")->assertOk()
            ->assertSee("'Other taxes'", false)
            ->assertSee("'Refund amount'", false)
            ->assertSee('₹118 per passenger', false);
    }
}
