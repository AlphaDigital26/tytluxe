<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\Payment\RazorpayService;
use App\Services\TripJack\Exceptions\TripJackApiException;
use App\Services\TripJack\Exceptions\TripJackException;
use App\Services\TripJack\TripJackClient;
use App\Services\TripJack\TripJackErrorCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BookingController extends Controller
{
    use Concerns\HotelSearchContext;

    /** A hotel cancellation TripJack refused or did not answer: nothing happened, and our team is told. */
    private const CANCEL_FAILED_MESSAGE = 'We couldn\'t cancel this booking online just now. Nothing has been cancelled or charged. Our team has been notified and will get in touch with you to complete the cancellation, or you can try again in a few minutes.';

    /**
     * Tells the team (admin → Alerts, and email) that a guest's online
     * cancellation failed. Once per booking per hour, so retries don't
     * flood the inbox.
     */
    private function alertCancellationFailed(Booking $booking, string $reason): void
    {
        if (! \Illuminate\Support\Facades\Cache::add('hotel-cancel-failed-alert:'.$booking->id, true, 3600)) {
            return;
        }
        try {
            $admins = \App\Models\Admin::alertRecipients()->get();
            if ($admins->isNotEmpty()) {
                \Illuminate\Support\Facades\Notification::send($admins, \App\Notifications\HotelCancellationFailedAlert::for($booking, $reason));
            }
        } catch (\Throwable $e) {
            Log::warning('hotel_cancel_failed_alert_not_sent', ['booking_id' => $booking->id, 'error' => $e->getMessage()]);
        }
    }

    /** A package booking by reference, only for the guest who made it. */
    protected function ownPackageBooking(string $reference): Booking
    {
        $booking = Booking::where('reference', $reference)->firstOrFail();
        abort_if($booking->user_id !== auth()->id(), 403);

        return $booking;
    }

    public function bookingConfirmation($reference, Request $request, TripJackClient $client, RazorpayService $razorpay)
    {
        $verticalCheck = Booking::where('reference', $reference)->value('vertical');
        if ($verticalCheck === 'package') {
            return app(PackageBookingController::class)->confirmation($this->ownPackageBooking($reference));
        }
        if ($verticalCheck === 'cab') {
            return app(CabController::class)->confirmation($this->ownPackageBooking($reference));
        }
        if ($verticalCheck === 'insurance') {
            return app(InsuranceController::class)->confirmation($this->ownPackageBooking($reference));
        }
        if ($verticalCheck === 'flight') {
            $booking = Booking::where('reference', $reference)->firstOrFail();
            if ($booking->user_id !== auth()->id()) {
                abort(403);
            }

            $flights = app(\App\Services\FlightBookingService::class);
            $pollingSince = (int) $request->query('polling_since', now()->timestamp);
            $result = $flights->refreshLiveStatus($booking, $pollingSince, $razorpay);

            return view('pages.flight-booking-confirmation', [
                'booking' => $booking,
                'liveStatus' => $result['liveStatus'],
                'stillPolling' => $result['stillPolling'],
                'pollingSince' => $pollingSince,
            ]);
        }

        $booking = Booking::with(['hotel.images', 'hotel.amenities', 'roomType', 'travelers'])->where('reference', $reference)->firstOrFail();

        // A booking reference alone must never be enough to view someone
        // else's booking — this route sits behind 'auth', but auth alone is
        // only authentication, not authorization.
        if ($booking->user_id !== auth()->id()) {
            abort(403);
        }

        $isFinished = app(\App\Services\HotelBookingService::class)->isFinishedHotelBooking($booking);
        $liveStatus = $isFinished ? null : app(\App\Services\HotelBookingService::class)->refreshHotelBookingStatus($booking, $client, $razorpay);

        $pollingSince = (int) $request->query('polling_since', now()->timestamp);
        // payment_failed/refunded/failed_needs_review/cancelled will never
        // get a $liveStatus (no tripjack_booking_id, or already resolved) —
        // without this guard the page would meta-refresh pointlessly for
        // the full 180s window instead of settling immediately. A pending
        // cancellation is explicitly NOT near-real-time (TripJack: poll
        // Booking Details once per day), so it never gets the 5s meta-refresh
        // either — a fresh page load is enough to check in on it.
        $stillPolling = ! $isFinished
            && ! in_array($booking->status, ['payment_failed', 'refunded', 'failed_needs_review', 'cancelled'], true)
            && $booking->cancellation_requested_at === null
            && ! app(\App\Services\HotelBookingService::class)->isTerminalTripjackStatus($liveStatus)
            && (now()->timestamp - $pollingSince) < 180;

        return view('pages.booking-confirmation', compact('booking', 'liveStatus', 'stillPolling', 'pollingSince'));
    }

    /**
     * GET counterpart to submitBooking()'s redirect — renders the Razorpay
     * Checkout page for a booking awaiting payment. Reuses an existing
     * uncaptured order if the guest is retrying (e.g. dismissed the modal),
     * rather than minting a fresh one every reload.
     */
    public function showPayment($reference, RazorpayService $razorpay)
    {
        // Flight bookings share this route/method rather than duplicating
        // the Razorpay order lookup-or-create logic below — see
        // FlightBookingService's docblock for why. Everything past this
        // guard is unreached for a flight booking and stays exactly as it
        // was for hotels.
        $verticalCheck = Booking::where('reference', $reference)->value('vertical');
        if ($verticalCheck === 'package') {
            $booking = $this->ownPackageBooking($reference);
            if (! config('company.package_online_booking')) {
                return redirect()->route('hotel.booking.confirmation', $booking->reference)
                    ->with('booking_error', 'Online payment for packages is closed. Please contact our team to pay.');
            }

            return app(PackageBookingController::class)->payment($booking);
        }
        if ($verticalCheck === 'cab') {
            return app(CabController::class)->payment($this->ownPackageBooking($reference));
        }
        if ($verticalCheck === 'insurance') {
            return app(InsuranceController::class)->payment($this->ownPackageBooking($reference));
        }
        if ($verticalCheck === 'flight') {
            $booking = Booking::where('reference', $reference)->firstOrFail();
            if ($booking->user_id !== auth()->id()) {
                abort(403);
            }
            if (! in_array($booking->status, ['pending_payment', 'payment_failed'], true)) {
                return redirect()->route('hotel.booking.confirmation', $booking->reference);
            }

            // The reviewed fare's TripJack hold (Review conditions.st) runs
            // out here too — invisible to the guest. Past it, Book would fail
            // after the guest paid, so (30 s early: a payment started later
            // can't finish in time) the booking moves to the same flight's
            // latest fare first. A new price is shown before paying; a flight
            // that's gone means choosing again, with nothing charged.
            $fareExpiresAt = $booking->flight_segments_payload['fareExpiresAt'] ?? null;
            $resultsUrl = $booking->flight_segments_payload['resultsUrl'] ?? route('flights.search');
            $priceChange = null;
            if ($fareExpiresAt && now()->timestamp >= (int) $fareExpiresAt - 30) {
                $repriced = app(\App\Services\FlightBookingService::class)->repriceBooking($booking, app(\App\Services\TripJack\TripJackFlightClient::class));
                if ($repriced['status'] === 'gone') {
                    return view('pages.flight-payment', [
                        'booking' => $booking,
                        'payment' => null,
                        'razorpayKeyId' => null,
                        'fareExpired' => true,
                        'fareExpiresAt' => null,
                        'resultsUrl' => $resultsUrl,
                    ]);
                }
                $booking->refresh();
                app(\App\Services\PromoCodeService::class)->reapplyAfterReprice($booking);
                $fareExpiresAt = $booking->flight_segments_payload['fareExpiresAt'] ?? null;
                if (abs((float) $booking->total_amount - (float) $repriced['old']) >= 1) {
                    $priceChange = ['old' => $repriced['old'], 'new' => (float) $booking->total_amount];
                }
            }

            // The promo code chosen on the Review page; a code already on the
            // booking is checked again (another booking may have used it up).
            if ($promoError = app(\App\Services\PromoCodeService::class)->recheckApplied($booking)
                ?? app(\App\Services\PromoCodeService::class)->applyRemembered($booking, auth()->user())) {
                session()->now('promo_error', $promoError);
            }

            // An unpaid order for the booking's current amount (an earlier
            // price's order is left unused).
            $payment = $booking->payments()->where('status', 'created')->where('amount', $booking->total_amount)->latest()->first();
            if (! $payment) {
                $order = $razorpay->createOrder((float) $booking->total_amount, $booking->reference);
                $payment = Payment::create([
                    'booking_id' => $booking->id,
                    'razorpay_order_id' => $order['id'],
                    'amount' => $booking->total_amount,
                    'currency' => $booking->currency ?? 'INR',
                    'status' => 'created',
                ]);
            }

            return view('pages.flight-payment', [
                'booking' => $booking,
                'payment' => $payment,
                'razorpayKeyId' => config('services.razorpay.key_id'),
                'fareExpired' => false,
                'fareExpiresAt' => $fareExpiresAt,
                'resultsUrl' => $resultsUrl,
                'priceChange' => $priceChange,
            ]);
        }

        $booking = Booking::with('hotel')->where('reference', $reference)->firstOrFail();

        if ($booking->user_id !== auth()->id()) {
            abort(403);
        }

        if (! in_array($booking->status, ['pending_payment', 'payment_failed'], true)) {
            return redirect()->route('hotel.booking.confirmation', $booking->reference);
        }

        // The rate was re-confirmed with TripJack when this booking was
        // created (refreshHotelReview); TripJack's session lasts ~15 min,
        // invisible to the guest. Past it, Book would very likely fail after
        // the guest pays — so (30 s early: a payment started later can't
        // finish in time) the booking moves to the same room's latest price
        // first. A new price is shown before paying; a room that's gone
        // means choosing again, with nothing charged.
        $rateExpiresAt = $this->hotelRateExpiresAt($booking);
        $priceChange = null;
        if (now()->gte($rateExpiresAt->copy()->subSeconds(30))) {
            $repriced = app(\App\Services\HotelBookingService::class)->repriceBooking($booking, app(TripJackClient::class));
            if ($repriced['status'] === 'gone') {
                return view('pages.hotel-payment', [
                    'booking' => $booking,
                    'payment' => null,
                    'razorpayKeyId' => null,
                    'rateExpired' => true,
                    'rateExpiresAt' => null,
                ]);
            }
            $booking->refresh();
            app(\App\Services\PromoCodeService::class)->reapplyAfterReprice($booking);
            $rateExpiresAt = $this->hotelRateExpiresAt($booking);
            if (abs((float) $booking->total_amount - (float) $repriced['old']) >= 1) {
                $priceChange = ['old' => $repriced['old'], 'new' => (float) $booking->total_amount];
            }
        }

        // The promo code chosen on the review page; a code already on the
        // booking is checked again (another booking may have used it up).
        if ($promoError = app(\App\Services\PromoCodeService::class)->recheckApplied($booking)
            ?? app(\App\Services\PromoCodeService::class)->applyRemembered($booking, auth()->user())) {
            session()->now('promo_error', $promoError);
        }

        // An unpaid order for the booking's current amount (an earlier
        // price's order is left unused).
        $payment = $booking->payments()->where('status', 'created')->where('amount', $booking->total_amount)->latest()->first();

        if (! $payment) {
            $order = $razorpay->createOrder((float) $booking->total_amount, $booking->reference);
            $payment = Payment::create([
                'booking_id' => $booking->id,
                'razorpay_order_id' => $order['id'],
                'amount' => $booking->total_amount,
                'currency' => $booking->currency ?? 'INR',
                'status' => 'created',
            ]);
        }

        return view('pages.hotel-payment', [
            'booking' => $booking,
            'payment' => $payment,
            'razorpayKeyId' => config('services.razorpay.key_id'),
            'rateExpired' => false,
            'rateExpiresAt' => $rateExpiresAt->timestamp,
            'priceChange' => $priceChange,
        ]);
    }

    /**
     * Adds (or removes, with an empty code) a promo code on the payment
     * page. The page then reloads and makes a Razorpay order for the new
     * amount.
     */
    public function applyPromo(Request $request, $reference, \App\Services\PromoCodeService $promo)
    {
        $booking = Booking::where('reference', $reference)->firstOrFail();
        abort_unless($booking->user_id === auth()->id(), 403);

        $code = trim((string) $request->input('promo_code', ''));
        if ($request->boolean('remove') || $code === '') {
            $promo->remove($booking);

            return redirect()->route('hotel.payment.show', $booking->reference)->with('promo_status', 'Promo code removed.');
        }

        try {
            $discount = $promo->apply($booking, $code, $request->user());
        } catch (\RuntimeException $e) {
            return redirect()->route('hotel.payment.show', $booking->reference)->with('promo_error', $e->getMessage())->withInput();
        }

        return redirect()->route('hotel.payment.show', $booking->reference)
            ->with('promo_status', 'Code applied: you save ₹'.number_format($discount, 2).'.');
    }

    /**
     * When a hotel booking's rate stops being bookable: the pricing session
     * from its last review (re-priced bookings: tripjack_rate_source), never
     * later than TripJack's own deadline.
     */
    private function hotelRateExpiresAt(Booking $booking): \Illuminate\Support\Carbon
    {
        $reviewedAt = $booking->tripjack_rate_source['reviewed_at'] ?? null;
        $expires = ($reviewedAt ? \Illuminate\Support\Carbon::createFromTimestamp((int) $reviewedAt) : $booking->created_at->copy())
            ->addSeconds(self::HOTEL_SESSION_SECONDS);
        if ($booking->tripjack_hold_expires_at && $booking->tripjack_hold_expires_at->lt($expires)) {
            $expires = $booking->tripjack_hold_expires_at->copy();
        }

        return $expires;
    }

    /**
     * Hit by Checkout.js's client-side success handler after the guest pays.
     * Fast-path confirmation — the webhook (razorpayWebhook()) is the
     * authoritative one, since this never fires if the guest closes the
     * browser right after paying.
     */
    public function razorpayCallback(Request $request, TripJackClient $client, RazorpayService $razorpay)
    {
        $request->validate([
            'razorpay_payment_id' => 'required|string',
            'razorpay_order_id' => 'required|string',
            'razorpay_signature' => 'required|string',
        ]);

        $payment = Payment::where('razorpay_order_id', $request->input('razorpay_order_id'))->firstOrFail();
        $booking = $payment->booking;

        // Defense in depth: a valid signature already proves this is a real
        // Razorpay payment, but it doesn't prove the caller is the guest who
        // made it — nothing stops another logged-in user from replaying a
        // captured order_id/payment_id/signature trio they happened to see.
        if ($booking->user_id !== auth()->id()) {
            abort(403);
        }

        if (! $razorpay->verifyPaymentSignature($request->only(['razorpay_payment_id', 'razorpay_order_id', 'razorpay_signature']))) {
            Log::channel('tripjack')->warning('razorpay_signature_invalid', ['booking_id' => $booking->id, 'order_id' => $request->input('razorpay_order_id')]);

            return redirect()->route('hotel.payment.show', $booking->reference)->with('booking_error', 'We could not verify your payment. Please try again.');
        }

        $payment->update([
            'razorpay_payment_id' => $request->input('razorpay_payment_id'),
            'razorpay_signature' => $request->input('razorpay_signature'),
        ]);

        // Book nothing until Razorpay itself says the money is captured, for
        // this order and amount. If not yet, the webhook finishes the job.
        if (! $razorpay->confirmCaptured((string) $request->input('razorpay_payment_id'), $payment->razorpay_order_id, (float) $payment->amount)) {
            return redirect()->route($payment->purpose === 'flight_ssr' ? 'flights.extras.show' : 'hotel.payment.show', $booking->reference)
                ->with('booking_error', 'Your bank has not confirmed this payment yet. Please do not pay again: if the money was taken, your booking is confirmed automatically within a few minutes, or the amount goes back to you.');
        }

        app(\App\Services\Payment\PaymentConfirmationService::class)->confirm($payment, $client, $razorpay);

        if ($payment->purpose === 'flight_ssr') {
            return redirect()->route('flights.extras.show', $booking->reference);
        }

        return redirect()->route('hotel.booking.confirmation', $booking->reference);
    }

    /**
     * Razorpay's server-to-server webhook — the authoritative confirmation
     * path. Verified via the webhook secret (separate from the per-payment
     * signature the client-side callback uses) against the raw request body.
     */
    public function razorpayWebhook(Request $request, TripJackClient $client, RazorpayService $razorpay)
    {
        $body = $request->getContent();
        $signature = (string) $request->header('X-Razorpay-Signature', '');

        if ($signature === '' || ! $razorpay->verifyWebhookSignature($body, $signature)) {
            Log::channel('tripjack')->warning('razorpay_webhook_signature_invalid');

            return response()->json(['status' => 'invalid signature'], 400);
        }

        $payload = json_decode($body, true) ?? [];
        $event = $payload['event'] ?? null;

        // A refund Razorpay accepted can still fail later (closed card,
        // bank rejection). Flag the booking so the team refunds by hand.
        if ($event === 'refund.failed') {
            $refund = $payload['payload']['refund']['entity'] ?? [];
            $booking = Payment::where('razorpay_payment_id', $refund['payment_id'] ?? '')->first()?->booking;
            if ($booking) {
                $amount = number_format(((int) ($refund['amount'] ?? 0)) / 100, 2);
                $refund['id'] ??= '';
                $booking->update([
                    'manual_refund_due_at' => now(),
                    'admin_note' => $booking->adminNoteWith("Razorpay refund {$refund['id']} of ₹{$amount} failed. Please refund the guest by hand and record it."),
                ]);
            }
            Log::channel('tripjack')->warning('razorpay_refund_failed', ['refund' => $refund['id'] ?? null, 'booking' => $booking?->reference]);

            return response()->json(['status' => $booking ? 'ok' : 'unknown payment']);
        }

        $entity = $payload['payload']['payment']['entity'] ?? null;
        $orderId = $entity['order_id'] ?? null;

        if (! $entity || ! $orderId || ! in_array($event, ['payment.captured', 'payment.failed'], true)) {
            return response()->json(['status' => 'ignored']);
        }

        $payment = Payment::where('razorpay_order_id', $orderId)->first();
        if (! $payment) {
            return response()->json(['status' => 'unknown order']);
        }

        if ($event === 'payment.captured') {
            // Same order, but never book on a different amount or currency.
            if ((int) ($entity['amount'] ?? 0) !== (int) round((float) $payment->amount * 100) || ($entity['currency'] ?? '') !== 'INR') {
                Log::channel('tripjack')->critical('razorpay_webhook_amount_mismatch', ['payment_id' => $payment->id, 'entity_amount' => $entity['amount'] ?? null]);

                return response()->json(['status' => 'amount mismatch']);
            }
            $payment->update([
                'razorpay_payment_id' => $entity['id'] ?? $payment->razorpay_payment_id,
                'raw_response' => $entity,
            ]);
            app(\App\Services\Payment\PaymentConfirmationService::class)->confirm($payment, $client, $razorpay);
        } elseif ($payment->status === 'created') {
            $payment->update(['status' => 'failed', 'raw_response' => $entity]);
            // Only the first payment decides the booking; a failed later
            // payment (extras, reschedule, package balance) leaves it as is.
            if ($payment->purpose === 'booking' && in_array($payment->booking->status, ['pending_payment', 'payment_failed'], true)) {
                $payment->booking->update(['status' => 'payment_failed']);
            }
        }

        return response()->json(['status' => 'ok']);
    }

    /**
     * GET /booking/{reference}/cancel — shows the guest what cancelling
     * right now would cost before they confirm. Fetches bookingDetails()
     * live rather than reusing anything cached, since the penalty schedule
     * is time-based and only accurate as of "right now".
     */
    public function showCancellation($reference, TripJackClient $client)
    {
        $verticalCheck = Booking::where('reference', $reference)->value('vertical');
        if ($verticalCheck === 'package') {
            return app(PackageBookingController::class)->showCancellation($this->ownPackageBooking($reference));
        }
        if ($verticalCheck === 'cab') {
            return app(CabController::class)->showCancellation($this->ownPackageBooking($reference));
        }
        if ($verticalCheck === 'insurance') {
            return app(InsuranceController::class)->showCancellation($this->ownPackageBooking($reference));
        }
        if ($verticalCheck === 'flight') {
            $booking = Booking::where('reference', $reference)->firstOrFail();
            if ($booking->user_id !== auth()->id()) {
                abort(403);
            }
            if ($booking->cancellation_requested_at !== null || $booking->status !== 'confirmed' || ! $booking->tripjack_booking_id) {
                return redirect()->route('hotel.booking.confirmation', $booking->reference);
            }
            if (! \App\Support\FlightSettings::allowGuestCancel() || ! $booking->flightSupportsOnline('cancel')) {
                return redirect()->route('hotel.booking.confirmation', $booking->reference)->with('booking_error', \App\Support\FlightSettings::contactUsMessage());
            }

            // No pre-cancel charge quote for a normal cancellation (optional
            // per TripJack's docs) — the guest sees the actual charge/refund
            // only after submitting, via bookingConfirmation()'s eventual
            // cancellation_reason note once the amendment resolves. Auto
            // Void IS probed here though — it's a bonus, better-than-normal
            // option that only sometimes applies (see checkVoidEligibility's
            // docblock), so the guest needs to see it's available upfront.
            $flights = app(\App\Services\FlightBookingService::class);
            $voidEligibility = $flights->checkVoidEligibility($booking);
            $travellers = $booking->flight_segments_payload['travellerInfo'] ?? [];
            $legs = $booking->flight_legs ?? [];

            return view('pages.flight-booking-cancel', compact('booking', 'voidEligibility', 'travellers', 'legs'));
        }

        $booking = Booking::with('hotel')->where('reference', $reference)->firstOrFail();

        if ($booking->user_id !== auth()->id()) {
            abort(403);
        }

        if ($booking->cancellation_requested_at !== null || $booking->status !== 'confirmed' || ! $booking->tripjack_booking_id) {
            return redirect()->route('hotel.booking.confirmation', $booking->reference);
        }
        if (! \App\Support\HotelSettings::allowGuestCancel()) {
            return redirect()->route('hotel.booking.confirmation', $booking->reference)->with('booking_error', \App\Support\HotelSettings::contactUsMessage());
        }

        $penalty = null;
        try {
            $details = $client->bookingDetails($booking->tripjack_booking_id);
            $penalty = app(\App\Services\HotelBookingService::class)->currentCancellationPenalty($details);
        } catch (TripJackException $e) {
            Log::channel('tripjack')->warning('cancellation_policy_lookup_failed', ['booking_id' => $booking->id, 'message' => $e->getMessage()]);
        }

        // Same rule the refund itself uses (Booking::hotelRefundFor()).
        $estimatedRefund = null;
        if ($penalty !== null && (float) $booking->tripjack_total_price > 0) {
            $estimatedRefund = $booking->hotelRefundFor((float) $booking->total_amount, (float) $penalty['amount']);
        }

        return view('pages.booking-cancel', compact('booking', 'penalty', 'estimatedRefund'));
    }

    /**
     * POST /booking/{reference}/cancel — actually requests the cancellation.
     * Claims cancellation_requested_at before calling TripJack (same
     * claim-then-call idempotency pattern as resolveOnHoldBooking) so a
     * double form-submit can't fire two cancel requests for one booking.
     */
    public function submitCancellation($reference, Request $request, TripJackClient $client, RazorpayService $razorpay)
    {
        $verticalCheck = Booking::where('reference', $reference)->value('vertical');
        if ($verticalCheck === 'package') {
            return app(PackageBookingController::class)->submitCancellation($this->ownPackageBooking($reference), $request);
        }
        if ($verticalCheck === 'cab') {
            return app(CabController::class)->submitCancellation($this->ownPackageBooking($reference), $request);
        }
        if ($verticalCheck === 'insurance') {
            return app(InsuranceController::class)->submitCancellation($this->ownPackageBooking($reference), $request);
        }
        if ($verticalCheck === 'flight') {
            $booking = Booking::where('reference', $reference)->firstOrFail();
            if ($booking->user_id !== auth()->id()) {
                abort(403);
            }
            if ($booking->status !== 'confirmed' || ! $booking->tripjack_booking_id) {
                return redirect()->route('hotel.booking.confirmation', $booking->reference);
            }
            if (! \App\Support\FlightSettings::allowGuestCancel() || ! $booking->flightSupportsOnline('cancel')) {
                return redirect()->route('hotel.booking.confirmation', $booking->reference)->with('booking_error', \App\Support\FlightSettings::contactUsMessage());
            }

            $flights = app(\App\Services\FlightBookingService::class);
            $scope = (string) $request->input('cancel_scope', 'full');
            $trips = [];
            $type = 'CANCELLATION';

            if ($scope === 'void') {
                // Re-verify eligibility server-side rather than trusting the
                // page the guest saw — it may be stale (e.g. window closed
                // between page load and submit).
                if (! $flights->checkVoidEligibility($booking)) {
                    return redirect()->route('hotel.booking.cancel.show', $booking->reference)
                        ->with('booking_error', 'Same-day free cancellation is no longer available for this booking. Please use the normal cancellation option instead.');
                }
                $type = 'VOIDED';
            } elseif (in_array($scope, ['travellers', 'trip', 'custom'], true)) {
                $resolved = $flights->cancellationScope(
                    $booking,
                    $scope,
                    (array) $request->input('leg_indexes', []),
                    (array) $request->input('traveller_indexes', []),
                );

                if (! $resolved) {
                    return redirect()->route('hotel.booking.cancel.show', $booking->reference)
                        ->with('booking_error', $scope === 'travellers' ? 'Please select at least one traveller to cancel.' : 'Please select at least one flight to cancel.');
                }
                $trips = $resolved['trips'];
                $paxCounts = $resolved['paxCounts'];
            }

            $result = $flights->submitCancellation($booking, $trips, $type, paxCounts: $paxCounts ?? null);
            if (! $result['success']) {
                return redirect()->route('hotel.booking.cancel.show', $booking->reference)
                    ->with('booking_error', $result['message'] ?? 'This request could not be processed.');
            }

            return redirect()->route('hotel.booking.confirmation', $booking->reference);
        }

        $booking = Booking::where('reference', $reference)->firstOrFail();

        if ($booking->user_id !== auth()->id()) {
            abort(403);
        }

        if ($booking->status !== 'confirmed' || ! $booking->tripjack_booking_id) {
            return redirect()->route('hotel.booking.confirmation', $booking->reference);
        }
        if (! \App\Support\HotelSettings::allowGuestCancel()) {
            return redirect()->route('hotel.booking.confirmation', $booking->reference)->with('booking_error', \App\Support\HotelSettings::contactUsMessage());
        }

        $claimed = DB::transaction(function () use ($booking) {
            $fresh = Booking::whereKey($booking->id)->lockForUpdate()->first();
            if ($fresh->cancellation_requested_at !== null) {
                return false;
            }
            $fresh->update(['cancellation_requested_at' => now()]);

            return true;
        });

        if (! $claimed) {
            return redirect()->route('hotel.booking.confirmation', $booking->reference);
        }

        // The claim above wrote cancellation_requested_at via a separate
        // $fresh instance inside the transaction — $booking's in-memory copy
        // is still stale (cached as null). Without this refresh, releasing
        // the claim below via $booking->update(['cancellation_requested_at'
        // => null]) would be a no-op: Eloquent's dirty-checking sees
        // null-to-null and skips writing it, even though the DB row itself
        // holds a real timestamp.
        $booking->refresh();

        try {
            $response = $client->cancelBooking($booking->tripjack_booking_id);
        } catch (TripJackException $e) {
            $errorCode = $e instanceof TripJackApiException ? $e->errorCode : null;
            $described = TripJackErrorCatalog::describe($errorCode, self::CANCEL_FAILED_MESSAGE);
            $this->logTripjackFailure($described['logLevel'], 'cancel_booking_failed', ['booking_id' => $booking->id, 'errorCode' => $errorCode, 'message' => $e->getMessage()]);
            // Release the claim — the request never reached TripJack (or
            // TripJack rejected it outright), so the guest should be able to
            // retry rather than being stuck showing "pending" forever.
            $booking->update(['cancellation_requested_at' => null]);
            $this->alertCancellationFailed($booking, $e instanceof TripJackApiException && $e->status ? 'HTTP '.$e->status.($errorCode ? ', error '.$errorCode : '').' — '.\Illuminate\Support\Str::limit($e->getMessage(), 200) : \Illuminate\Support\Str::limit($e->getMessage(), 200));

            return redirect()->route('hotel.booking.cancel.show', $booking->reference)->with('booking_error', $described['message']);
        }

        if (! ($response['status']['success'] ?? false)) {
            $errorCode = TripJackErrorCatalog::codeFromResponse($response);
            $described = TripJackErrorCatalog::describe($errorCode, self::CANCEL_FAILED_MESSAGE);
            $this->logTripjackFailure($described['logLevel'], 'cancel_booking_unsuccessful', ['booking_id' => $booking->id, 'errorCode' => $errorCode, 'response' => $response]);
            $booking->update(['cancellation_requested_at' => null]);
            $this->alertCancellationFailed($booking, 'refused'.($errorCode ? ', error '.$errorCode : '').' — '.\Illuminate\Support\Str::limit((string) ($response['errors'][0]['message'] ?? 'no reason given'), 200));

            return redirect()->route('hotel.booking.cancel.show', $booking->reference)->with('booking_error', $described['message']);
        }

        // Acknowledgement only — the real outcome (CANCELLED now, or
        // CANCELLATION_PENDING for TripJack Ops to process offline, per
        // their docs) comes from a bookingDetails() read, same as Book's
        // own "request received" response.
        try {
            $details = $client->bookingDetails($booking->tripjack_booking_id);
            app(\App\Services\HotelBookingService::class)->finalizeCancellation($booking, $details, $razorpay);
        } catch (TripJackException $e) {
            Log::channel('tripjack')->warning('booking_details_failed', ['bookingId' => $booking->tripjack_booking_id, 'message' => $e->getMessage()]);
        }

        return redirect()->route('hotel.booking.confirmation', $booking->reference);
    }
}
