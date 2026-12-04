<?php

namespace App\Services\Payment;

use App\Models\Payment;
use App\Services\CabBookingService;
use App\Services\FlightAncillaryService;
use App\Services\FlightBookingService;
use App\Services\FlightReissueService;
use App\Services\HotelBookingService;
use App\Services\PackageBookingService;
use App\Services\TripJack\TripJackClient;

/**
 * A Razorpay payment has been verified (the guest's browser came back, or
 * Razorpay's webhook arrived — both can, for the same payment): hand it to
 * the service that completes what it paid for. Each of those is safe to run
 * twice for one payment.
 */
class PaymentConfirmationService
{
    public function confirm(Payment $payment, TripJackClient $client, RazorpayService $razorpay): void
    {
        // A flight-extras (seat/meal/baggage) payment on an ALREADY
        // confirmed booking must never reach FlightBookingService below —
        // that path calls TripJack's Book API, which must only ever run
        // once per booking. This purpose check is the only thing that
        // routes it correctly; every other payment keeps purpose='booking'
        // (the column default), so this branch is unreachable for them.
        if ($payment->purpose === 'flight_ssr') {
            app(FlightAncillaryService::class)->confirmAfterPayment($payment, $razorpay);

            return;
        }

        if ($payment->purpose === 'flight_reissue') {
            app(FlightReissueService::class)->confirmAfterPayment($payment, $razorpay);

            return;
        }

        // Packages have no supplier to book with — paying confirms the seats.
        if ($payment->booking?->vertical === 'package') {
            app(PackageBookingService::class)->confirmAfterPayment($payment);

            return;
        }

        // Cabs: book with TripJack, then pay TripJack from the wallet.
        if ($payment->booking?->vertical === 'cab') {
            app(CabBookingService::class)->confirmAfterPayment($payment);

            return;
        }

        // Travel insurance: buy the policy, paid from the TripJack wallet.
        if ($payment->booking?->vertical === 'insurance') {
            app(\App\Services\InsuranceBookingService::class)->confirmAfterPayment($payment);

            return;
        }

        // Flight bookings never hold (Instant Book only), so this is a single
        // delegated call — see FlightBookingService.
        if ($payment->booking?->vertical === 'flight') {
            app(FlightBookingService::class)->confirmAfterPayment($payment, $razorpay);

            return;
        }

        app(HotelBookingService::class)->confirmAfterPayment($payment, $client, $razorpay);
    }
}
