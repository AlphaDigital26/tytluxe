<?php

namespace App\Http\Controllers;

use App\Support\UnusedPayment;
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

    /**
     * TripJack's own docs: poll bookingDetails every 5s for up to 180s until
     * a terminal status is reached. A synchronous request can't literally
     * block that long, so each page load takes one live reading and the view
     * meta-refreshes every 5s (tracked via ?polling_since=) until terminal or
     * the 180s window elapses.
     */
    protected function isTerminalTripjackStatus(?string $status): bool
    {
        return in_array($status, ['SUCCESS', 'ON_HOLD', 'ABORTED', 'FAILED', 'CANCELLED'], true);
    }

    /**
     * Only reached for statuses discovered *after* the payment-captured
     * refund guard in confirmBookingAfterPayment()/bookingConfirmation()
     * already had a chance to intercept ABORTED/FAILED — so in normal
     * operation this only ever needs to express the "good" outcomes.
     */
    protected function mapTripjackBookingStatus(?string $tripjackStatus): string
    {
        return match ($tripjackStatus) {
            'CANCELLED' => 'cancelled',
            'ABORTED', 'FAILED' => 'failed_needs_review',
            'SUCCESS' => 'confirmed',
            // PENDING/IN_PROGRESS/ON_HOLD, or unreadable: paid and accepted
            // but not yet confirmed by the hotel — PollHotelBookingStatusJob
            // keeps checking until it settles.
            default => 'pending_confirmation',
        };
    }

    /**
     * A Book failure whose outcome we can't know: the request timed out, or
     * TripJack answered with a 5xx (gateway/server error mid-request). A
     * business rejection (4xx, success:false) is a definite "not booked".
     */
    protected function isUnknownBookOutcome(TripJackException $e): bool
    {
        return $e instanceof \App\Services\TripJack\Exceptions\TripJackTimeoutException
            || ($e instanceof TripJackApiException && $e->status >= 500);
    }

    /** How long an unknown-outcome Book is given to appear at TripJack before we refund. */
    protected const UNKNOWN_BOOK_GRACE_MINUTES = 30;

    /**
     * Finished bookings never change on TripJack's side again, so no live
     * Booking Details read is needed (a pending cancellation still needs
     * one, and a confirmed booking until its hotel confirmation number lands).
     */
    public function isFinishedHotelBooking(Booking $booking): bool
    {
        return in_array($booking->status, ['refunded', 'failed_needs_review', 'cancelled', 'payment_failed'], true)
            || ($booking->status === 'confirmed' && $booking->cancellation_requested_at === null && $booking->hotel_confirmation_number);
    }

    /**
     * One live Booking Details read for a hotel booking, applying whatever
     * it shows (late failure → refund, ON_HOLD → confirm-book, offline
     * cancellation → finalize, PENDING → SUCCESS → confirmed). Shared by the
     * confirmation page and the tripjack:refresh-hotel-bookings command.
     * Returns TripJack's raw order status, or null if it couldn't be read.
     */
    public function refreshHotelBookingStatus(Booking $booking, TripJackClient $client, RazorpayService $razorpay): ?string
    {
        if (! $booking->tripjack_booking_id) {
            return null;
        }

        try {
            $details = $client->bookingDetails($booking->tripjack_booking_id);
        } catch (TripJackException $e) {
            Log::channel('tripjack')->warning('booking_details_failed', ['bookingId' => $booking->tripjack_booking_id, 'message' => $e->getMessage()]);

            // A Book whose outcome was unknown, and TripJack still answers
            // "no such booking" (a 4xx, not an outage) well after it was
            // sent: it never went through, so refund the guest.
            if ($e instanceof TripJackApiException && $e->status < 500
                && $booking->status === 'pending_confirmation'
                && $booking->updated_at->lt(now()->subMinutes(self::UNKNOWN_BOOK_GRACE_MINUTES))) {
                $payment = $booking->payments()->where('status', 'captured')->latest()->first();
                if ($payment) {
                    $this->refundAndMarkFailed($booking, $payment, $razorpay, 'The hotel booking could not be completed, so your payment has been refunded in full.');
                    $booking->refresh();
                }
            }

            return null;
        }

        $liveStatus = $details['order']['status'] ?? null;
        $this->storeHotelConfirmationNumber($booking, $details);
        if ($liveStatus === 'SUCCESS' && ! $booking->hotel_confirmation_number) {
            // Not yet seen in any real response (sandbox never sends one);
            // log so the first production booking shows where it lives.
            Log::channel('tripjack')->info('hotel_confirmation_number_missing', ['bookingId' => $booking->tripjack_booking_id, 'top_keys' => array_keys($details), 'op_keys' => array_keys($details['itemInfos']['HOTEL']['hInfo']['ops'][0] ?? [])]);
        }

        if (in_array($liveStatus, ['ABORTED', 'FAILED'], true) && in_array($booking->status, ['confirmed', 'pending_confirmation'], true)) {
            // The guest was already charged — a late-discovered failure
            // needs the same refund as one caught in confirmBookingAfterPayment().
            $payment = $booking->payments()->where('status', 'captured')->latest()->first();
            if ($payment) {
                $this->refundAndMarkFailed($booking, $payment, $razorpay, "TripJack reported this booking as {$liveStatus} during status polling.");
                $booking->refresh();
            }
        } elseif ($liveStatus === 'ON_HOLD' && $booking->tripjack_confirm_attempted_at === null) {
            // Resolve via confirm-book; the attempted_at guard means this
            // only ever fires once.
            $payment = $booking->payments()->where('status', 'captured')->latest()->first();
            if ($payment) {
                $this->resolveOnHoldBooking($booking, $payment, $client, $razorpay);
                $booking->refresh();
            }
        } elseif ($liveStatus === 'CANCELLED' && $booking->status !== 'cancelled') {
            // A cancellation (ours, still pending, or the hotel's own)
            // that has since resolved offline.
            $this->finalizeCancellation($booking, $details, $razorpay);
            $booking->refresh();
        } elseif (in_array($liveStatus, ['SUCCESS', 'PENDING', 'IN_PROGRESS', 'PAYMENT_SUCCESS'], true)
            && in_array($booking->status, ['confirmed', 'pending_confirmation'], true)) {
            // Only map statuses we understand — an unreadable or
            // CANCELLATION_PENDING status must not downgrade a confirmed booking.
            $mapped = $this->mapTripjackBookingStatus($liveStatus);
            if ($mapped !== $booking->status && ! ($booking->status === 'confirmed' && $mapped === 'pending_confirmation')) {
                $booking->update(['status' => $mapped]);
            }
        }

        return $liveStatus;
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

        $isFinished = $this->isFinishedHotelBooking($booking);
        $liveStatus = $isFinished ? null : $this->refreshHotelBookingStatus($booking, $client, $razorpay);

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
            && ! $this->isTerminalTripjackStatus($liveStatus)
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
            return app(PackageBookingController::class)->payment($this->ownPackageBooking($reference));
        }
        if ($verticalCheck === 'cab') {
            return app(CabController::class)->payment($this->ownPackageBooking($reference));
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
            // out mid-payment too. Past it, Book is certain to fail after the
            // guest has paid — so stop here instead of charging and then
            // refunding (a refund takes days to reach the guest). 30 s of
            // margin: a payment started that late can't finish in time.
            $fareExpiresAt = $booking->flight_segments_payload['fareExpiresAt'] ?? null;
            $resultsUrl = $booking->flight_segments_payload['resultsUrl'] ?? route('flights.search');
            if ($fareExpiresAt && now()->timestamp >= (int) $fareExpiresAt - 30) {
                return view('pages.flight-payment', [
                    'booking' => $booking,
                    'payment' => null,
                    'razorpayKeyId' => null,
                    'fareExpired' => true,
                    'fareExpiresAt' => null,
                    'resultsUrl' => $resultsUrl,
                ]);
            }

            $payment = $booking->payments()->where('status', 'created')->latest()->first();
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
        // created (refreshHotelReview). Past the hold, Book would very likely
        // fail after the guest pays — so stop taking payment instead of
        // charging and refunding (30 s margin: a payment started that late
        // can't finish in time). Never later than TripJack's own deadline.
        $rateExpiresAt = $booking->created_at->copy()->addSeconds(self::HOTEL_SESSION_SECONDS);
        if ($booking->tripjack_hold_expires_at && $booking->tripjack_hold_expires_at->lt($rateExpiresAt)) {
            $rateExpiresAt = $booking->tripjack_hold_expires_at;
        }
        if (now()->gte($rateExpiresAt->copy()->subSeconds(30))) {
            return view('pages.hotel-payment', [
                'booking' => $booking,
                'payment' => null,
                'razorpayKeyId' => null,
                'rateExpired' => true,
                'rateExpiresAt' => null,
            ]);
        }

        $payment = $booking->payments()->where('status', 'created')->latest()->first();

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
        ]);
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

        $this->confirmBookingAfterPayment($payment, $client, $razorpay);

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
            $this->confirmBookingAfterPayment($payment, $client, $razorpay);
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
     * Marks the payment captured and calls TripJack's Book API — with
     * paymentInfos this time, for a real/instant booking, not a HOLD. Row
     * locks + status guards make this safe to call twice for the same
     * payment (the client callback and the webhook can both fire).
     */
    protected function confirmBookingAfterPayment(Payment $payment, TripJackClient $client, RazorpayService $razorpay): void
    {
        // A flight-extras (seat/meal/baggage) payment on an ALREADY
        // confirmed booking must never reach FlightBookingService below —
        // that path calls TripJack's Book API, which must only ever run
        // once per booking. This purpose check is the only thing that
        // routes it correctly; every other payment keeps purpose='booking'
        // (the column default), so this branch is unreachable for them.
        if ($payment->purpose === 'flight_ssr') {
            app(\App\Services\FlightAncillaryService::class)->confirmAfterPayment($payment, $razorpay);

            return;
        }

        if ($payment->purpose === 'flight_reissue') {
            app(\App\Services\FlightReissueService::class)->confirmAfterPayment($payment, $razorpay);

            return;
        }

        // Packages have no supplier to book with — paying confirms the seats.
        if ($payment->booking?->vertical === 'package') {
            app(\App\Services\PackageBookingService::class)->confirmAfterPayment($payment);

            return;
        }

        // Cabs: book with TripJack, then pay TripJack from the wallet.
        if ($payment->booking?->vertical === 'cab') {
            app(\App\Services\CabBookingService::class)->confirmAfterPayment($payment);

            return;
        }

        // Flight bookings never hold (Phase 1 is Instant Book only), so this
        // is a single delegated call, not a parallel copy of the
        // transaction/locking logic below — see FlightBookingService.
        if ($payment->booking?->vertical === 'flight') {
            app(\App\Services\FlightBookingService::class)->confirmAfterPayment($payment, $razorpay);

            return;
        }

        $needsHoldResolution = DB::transaction(function () use ($payment, $client, $razorpay) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();
            $booking = Booking::whereKey($payment->booking_id)->lockForUpdate()->first();

            if (in_array($payment->status, ['captured', 'refunded', 'partially_refunded'], true)) {
                return null; // already processed by a racing callback/webhook
            }
            // A real payment for a booking that can't take it any more (paid
            // from an old tab after another payment, or cancelled meanwhile).
            if (! in_array($booking->status, ['pending_payment', 'payment_failed'], true)) {
                $payment->update(['status' => 'captured']);
                UnusedPayment::refund($payment, 'A payment arrived after this booking was already '.str_replace('_', ' ', $booking->status).'.');

                return null;
            }

            $payment->update(['status' => 'captured']);

            // The guest's own country code (was hard-coded +91), and the
            // number without it — also cleans older rows saved as typed.
            $guestCode = $booking->guest_phone_code ?: '91';
            $dialCode = '+'.$guestCode;
            $phoneDigits = $this->localPhoneDigits((string) $booking->guest_phone, $guestCode);

            try {
                $response = $client->book(
                    $booking->tripjack_hold_id,
                    $booking->tripjack_room_traveller_payload ?? [],
                    [$booking->guest_email],
                    [$phoneDigits],
                    [$dialCode],
                    amount: (float) $booking->tripjack_total_price, // TripJack's raw price, not the marked-up customer price
                    // Only a PASSTHROUGH / RESELLER rate takes gstInfo; a
                    // guest's optional GSTIN is just for our invoice.
                    gstInfo: in_array($booking->tripjack_gst_type, ['PASSTHROUGH', 'RESELLER'], true) ? $booking->tripjack_gst_info : null,
                );
            } catch (TripJackException $e) {
                // Outcome unknown (timeout, or TripJack's side erroring
                // mid-request): the room may well be booked and paid from
                // the wallet. Don't refund — Book uses the Review bookingId,
                // so track it under that id and let Booking Details settle
                // it (refreshHotelBookingStatus / the background command).
                if ($this->isUnknownBookOutcome($e)) {
                    Log::channel('tripjack')->critical('book_outcome_unknown', ['booking_id' => $booking->id, 'bookingId' => $booking->tripjack_hold_id, 'message' => $e->getMessage()]);
                    $booking->update([
                        'tripjack_booking_id' => $booking->tripjack_hold_id,
                        'status' => 'pending_confirmation',
                    ]);

                    return null;
                }

                $errorCode = $e instanceof TripJackApiException ? $e->errorCode : null;
                $described = TripJackErrorCatalog::describe($errorCode);
                $this->logTripjackFailure($described['logLevel'], 'book_after_payment_failed', ['booking_id' => $booking->id, 'errorCode' => $errorCode, 'message' => $e->getMessage()]);
                $this->refundAndMarkFailed($booking, $payment, $razorpay, $described['message']);

                return null;
            }

            if (! ($response['status']['success'] ?? false)) {
                $errorCode = TripJackErrorCatalog::codeFromResponse($response);
                $described = TripJackErrorCatalog::describe($errorCode, 'The hotel declined this booking after payment.');
                $this->logTripjackFailure($described['logLevel'], 'book_after_payment_unsuccessful', ['booking_id' => $booking->id, 'errorCode' => $errorCode, 'response' => $response]);
                $this->refundAndMarkFailed($booking, $payment, $razorpay, $described['message']);

                return null;
            }

            // Book's own response only confirms the request was *received* —
            // take one immediate reading now so a booking that's already
            // ABORTED/FAILED doesn't get shown to the guest as confirmed;
            // bookingConfirmation()'s own polling catches anything later.
            $tripjackStatus = null;
            try {
                $details = $client->bookingDetails($response['bookingId']);
                $tripjackStatus = $details['order']['status'] ?? null;
            } catch (TripJackException $e) {
                Log::channel('tripjack')->warning('booking_details_failed', ['bookingId' => $response['bookingId'], 'message' => $e->getMessage()]);
            }

            $booking->update(['tripjack_booking_id' => $response['bookingId']]);
            if (isset($details)) {
                $this->storeHotelConfirmationNumber($booking, $details);
            }

            if (in_array($tripjackStatus, ['ABORTED', 'FAILED'], true)) {
                $this->refundAndMarkFailed($booking, $payment, $razorpay, "TripJack reported this booking as {$tripjackStatus} immediately after confirmation.");

                return null;
            }

            // ON_HOLD means TripJack only reserved the option despite us
            // requesting Instant Booking — it still needs a separate
            // confirm-book call before the deadline. Resolve that outside
            // this transaction (it does its own locking) rather than hold
            // this one open across another network call.
            if ($tripjackStatus === 'ON_HOLD') {
                return $booking->id;
            }

            $booking->update(['status' => $this->mapTripjackBookingStatus($tripjackStatus)]);

            return null;
        });

        if ($needsHoldResolution) {
            $booking = Booking::findOrFail($needsHoldResolution);
            $payment = $booking->payments()->where('status', 'captured')->latest()->first();
            if ($payment) {
                $this->resolveOnHoldBooking($booking, $payment, $client, $razorpay);
            }
        }
    }

    /**
     * ON_HOLD is not actually confirmed — TripJack requires a separate
     * confirm-book call (with paymentInfos again) before the option's
     * deadline, or it auto-cancels. Since payment was already captured,
     * failing to confirm would mean charging the guest for a room that
     * silently expires, so this is attempted immediately rather than left
     * for a human to notice. Safe to call from any context (confirmBookingAfterPayment
     * or bookingConfirmation()'s polling) — the attempted_at guard, claimed
     * before the HTTP call, ensures confirm-book is never called twice for
     * the same booking (which could double-deduct the TripJack wallet).
     */
    protected function resolveOnHoldBooking(Booking $booking, Payment $payment, TripJackClient $client, RazorpayService $razorpay): void
    {
        $claimed = DB::transaction(function () use ($booking) {
            $fresh = Booking::whereKey($booking->id)->lockForUpdate()->first();
            if ($fresh->tripjack_confirm_attempted_at !== null) {
                return false;
            }
            $fresh->update(['tripjack_confirm_attempted_at' => now()]);

            return true;
        });

        if (! $claimed) {
            return;
        }

        try {
            $response = $client->confirmBook($booking->tripjack_booking_id, (float) $booking->tripjack_total_price);
        } catch (TripJackException $e) {
            $errorCode = $e instanceof TripJackApiException ? $e->errorCode : null;
            $described = TripJackErrorCatalog::describe($errorCode);
            $this->logTripjackFailure($described['logLevel'], 'confirm_book_failed', ['booking_id' => $booking->id, 'errorCode' => $errorCode, 'message' => $e->getMessage()]);
            $this->refundAndMarkFailed($booking, $payment, $razorpay, $described['message']);

            return;
        }

        if (! ($response['status']['success'] ?? false)) {
            $errorCode = TripJackErrorCatalog::codeFromResponse($response);
            $described = TripJackErrorCatalog::describe($errorCode, 'The hotel could not confirm this hold booking.');
            $this->logTripjackFailure($described['logLevel'], 'confirm_book_unsuccessful', ['booking_id' => $booking->id, 'errorCode' => $errorCode, 'response' => $response]);
            $this->refundAndMarkFailed($booking, $payment, $razorpay, $described['message']);

            return;
        }

        // confirm-book succeeded — like Book itself, this only confirms the
        // request was received, so re-read the live status rather than
        // assuming it's now terminal.
        $tripjackStatus = null;
        try {
            $details = $client->bookingDetails($booking->tripjack_booking_id);
            $tripjackStatus = $details['order']['status'] ?? null;
            $this->storeHotelConfirmationNumber($booking, $details);
        } catch (TripJackException $e) {
            Log::channel('tripjack')->warning('booking_details_failed', ['bookingId' => $booking->tripjack_booking_id, 'message' => $e->getMessage()]);
        }

        if (in_array($tripjackStatus, ['ABORTED', 'FAILED'], true)) {
            $this->refundAndMarkFailed($booking, $payment, $razorpay, "TripJack reported this booking as {$tripjackStatus} after confirm-book.");

            return;
        }

        $booking->update(['status' => $this->mapTripjackBookingStatus($tripjackStatus)]);
    }

    /**
     * The guest has already paid but TripJack's Book call failed (or later
     * reported ABORTED/FAILED) — refund automatically rather than leaving
     * them charged with no room, since nobody is watching this in real time.
     * If the refund call itself errors, that's escalated to failed_needs_review
     * (a human must intervene) rather than silently swallowed.
     */
    protected function refundAndMarkFailed(Booking $booking, Payment $payment, RazorpayService $razorpay, string $reason): void
    {
        try {
            $razorpay->refund($payment->razorpay_payment_id, (float) $payment->amount);
            $payment->update([
                'status' => 'refunded',
                'refund_amount' => $payment->amount,
                'refund_reason' => $reason,
            ]);
            $booking->update(['status' => 'refunded']);
            Log::channel('tripjack')->critical('booking_refunded_after_payment', [
                'booking_id' => $booking->id, 'payment_id' => $payment->id, 'reason' => $reason,
            ]);
        } catch (\Throwable $e) {
            // The money was taken and is still with us — the payment stays
            // captured (not "failed") until staff refund it by hand.
            $payment->update(['refund_reason' => $reason]);
            $booking->update([
                'status' => 'failed_needs_review',
                'manual_refund_due_at' => now(),
                'admin_note' => $booking->adminNoteWith("The booking failed ({$reason}) and the automatic refund of {$booking->currency} {$payment->amount} also failed ({$e->getMessage()}). Refund the guest in Razorpay, then click \"Record manual refund\"."),
            ]);
            Log::channel('tripjack')->critical('refund_after_booking_failure_errored', [
                'booking_id' => $booking->id, 'payment_id' => $payment->id, 'reason' => $reason, 'refund_error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Saves TripJack's hotelConfirmationNumber (the hotel's own reference,
     * needed at check-in) the first time a Booking Details read carries it.
     * Searched for anywhere in the response since its nesting varies.
     */
    protected function storeHotelConfirmationNumber(Booking $booking, array $bookingDetails): void
    {
        if ($booking->hotel_confirmation_number) {
            return;
        }

        $found = null;
        array_walk_recursive($bookingDetails, function ($value, $key) use (&$found) {
            if ($found === null && $key === 'hotelConfirmationNumber' && is_scalar($value) && trim((string) $value) !== '') {
                $found = trim((string) $value);
            }
        });

        if ($found !== null) {
            $booking->update(['hotel_confirmation_number' => mb_substr($found, 0, 100)]);
        }
    }

    /**
     * Reads the cancellation-penalty slab that applies right now from a
     * bookingDetails() response's option-level cnp object (same structure
     * Review/Detail expose, embedded here under itemInfos.HOTEL.hInfo.ops[0]).
     * Returns null when no slab matches "now" or the shape is missing —
     * treated as "unknown" by callers, never assumed to mean free cancellation.
     *
     * @return array{amount: float, isRefundable: bool}|null
     */
    protected function currentCancellationPenalty(array $bookingDetails, ?\DateTimeInterface $at = null): ?array
    {
        return app(\App\Services\Booking\BookingCancellationService::class)->penaltyFor($bookingDetails, $at);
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
            $penalty = $this->currentCancellationPenalty($details);
        } catch (TripJackException $e) {
            Log::channel('tripjack')->warning('cancellation_policy_lookup_failed', ['booking_id' => $booking->id, 'message' => $e->getMessage()]);
        }

        // Same rule the refund itself uses (RefundPolicy): TripJack's own
        // refund with a penalty, or everything paid less the management fee when free.
        $estimatedRefund = null;
        if ($penalty !== null && (float) $booking->tripjack_total_price > 0) {
            $estimatedRefund = \App\Support\RefundPolicy::hotelRefund((float) $booking->total_amount, (float) $booking->tripjack_total_price, (float) $penalty['amount'], $booking->nonRefundableFee());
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
            } elseif (in_array($scope, ['travellers', 'trip'], true)) {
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
            }

            $result = $flights->submitCancellation($booking, $trips, $type);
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
            $described = TripJackErrorCatalog::describe($errorCode, 'We couldn\'t process your cancellation right now. Please try again.');
            $this->logTripjackFailure($described['logLevel'], 'cancel_booking_failed', ['booking_id' => $booking->id, 'errorCode' => $errorCode, 'message' => $e->getMessage()]);
            // Release the claim — the request never reached TripJack (or
            // TripJack rejected it outright), so the guest should be able to
            // retry rather than being stuck showing "pending" forever.
            $booking->update(['cancellation_requested_at' => null]);

            return redirect()->route('hotel.booking.cancel.show', $booking->reference)->with('booking_error', $described['message']);
        }

        if (! ($response['status']['success'] ?? false)) {
            $errorCode = TripJackErrorCatalog::codeFromResponse($response);
            $described = TripJackErrorCatalog::describe($errorCode, 'This booking could not be cancelled.');
            $this->logTripjackFailure($described['logLevel'], 'cancel_booking_unsuccessful', ['booking_id' => $booking->id, 'errorCode' => $errorCode, 'response' => $response]);
            $booking->update(['cancellation_requested_at' => null]);

            return redirect()->route('hotel.booking.cancel.show', $booking->reference)->with('booking_error', $described['message']);
        }

        // Acknowledgement only — the real outcome (CANCELLED now, or
        // CANCELLATION_PENDING for TripJack Ops to process offline, per
        // their docs) comes from a bookingDetails() read, same as Book's
        // own "request received" response.
        try {
            $details = $client->bookingDetails($booking->tripjack_booking_id);
            $this->finalizeCancellation($booking, $details, $razorpay);
        } catch (TripJackException $e) {
            Log::channel('tripjack')->warning('booking_details_failed', ['bookingId' => $booking->tripjack_booking_id, 'message' => $e->getMessage()]);
        }

        return redirect()->route('hotel.booking.confirmation', $booking->reference);
    }

    /**
     * Applies the outcome of a cancellation once bookingDetails() confirms
     * it: marks the booking cancelled and auto-refunds the guest's payment
     * scaled by the penalty's share of TripJack's price (in full when the
     * penalty is zero). An unreadable penalty is left for manual review.
     * Callable from both the immediate post-cancel-request check and the
     * routine bookingConfirmation() poll; guarded so it only ever acts once.
     */
    protected function finalizeCancellation(Booking $booking, array $bookingDetails, RazorpayService $razorpay): void
    {
        if (($bookingDetails['order']['status'] ?? null) !== 'CANCELLED') {
            return;
        }

        // The guest page, the scheduler and the admin can all finish the
        // same cancellation — lock the row so only one of them refunds.
        DB::transaction(function () use ($booking, $bookingDetails, $razorpay) {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->first();
            if ($locked->status === 'cancelled') {
                return;
            }

            // Staff chose the refund in the admin "Cancel & Refund" action.
            if ($locked->admin_refund_amount !== null) {
                app(\App\Services\Booking\BookingCancellationService::class)->finalize($locked, $bookingDetails, $razorpay);

                return;
            }

            $this->finalizeLockedCancellation($locked, $bookingDetails, $razorpay);
        });
        $booking->refresh();
    }

    protected function finalizeLockedCancellation(Booking $booking, array $bookingDetails, RazorpayService $razorpay): void
    {
        // The penalty in force when the guest asked to cancel, not when
        // TripJack finished processing it (CANCELLATION_PENDING can take days).
        $penalty = $this->currentCancellationPenalty($bookingDetails, $booking->cancellation_requested_at ?? now());
        $payment = $booking->payments()->where('status', 'captured')->latest()->first();

        // RefundPolicy: TripJack's own refund (price − penalty) when a
        // penalty applies; everything paid less the management fee when free.
        $refundAmount = null;
        $free = false;
        if ($payment && $penalty !== null && (float) $booking->tripjack_total_price > 0) {
            $tripjackPrice = (float) $booking->tripjack_total_price;
            $free = \App\Support\RefundPolicy::isFreeCancellation($tripjackPrice, max(0.0, $tripjackPrice - $penalty['amount']));
            $refundAmount = \App\Support\RefundPolicy::hotelRefund((float) $payment->amount, $tripjackPrice, (float) $penalty['amount'], $booking->nonRefundableFee());
        }

        if ($payment && $refundAmount !== null && $refundAmount > 0) {
            try {
                $razorpay->refund($payment->razorpay_payment_id, $refundAmount);
                $payment->update([
                    'status' => $refundAmount >= (float) $payment->amount ? 'refunded' : 'partially_refunded',
                    'refund_amount' => $refundAmount,
                    'refund_reason' => $free ? 'Free cancellation — refund less the cancellation fee.' : 'Cancellation — refund after the hotel\'s cancellation penalty.',
                ]);
                $booking->update([
                    'status' => 'cancelled',
                    'cancellation_reason' => $free
                        ? sprintf('Cancelled within the free-cancellation window. Refunded %s %.2f automatically (less the cancellation fee).', $booking->currency, $refundAmount)
                        : sprintf('Cancelled with a cancellation penalty. Refunded %s %.2f automatically.', $booking->currency, $refundAmount),
                ]);
                Log::channel('tripjack')->info('booking_cancelled_and_refunded', ['booking_id' => $booking->id, 'amount' => $refundAmount, 'penalty' => $penalty]);

                return;
            } catch (\Throwable $e) {
                Log::channel('tripjack')->critical('cancellation_refund_failed', ['booking_id' => $booking->id, 'error' => $e->getMessage()]);
                $booking->update([
                    'status' => 'cancelled',
                    'cancellation_reason' => 'Cancelled — the automatic refund failed and needs manual processing: '.$e->getMessage(),
                ]);

                return;
            }
        }

        $note = $penalty === null
            ? 'Cancelled. Cancellation penalty could not be determined automatically — refund needs manual review.'
            : sprintf('Cancelled with a cancellation penalty of %s %.2f — no refund due.', $booking->currency, $penalty['amount']);

        $booking->update(['status' => 'cancelled', 'cancellation_reason' => $note]);
        Log::channel('tripjack')->warning('booking_cancelled_needs_manual_refund', ['booking_id' => $booking->id, 'penalty' => $penalty]);
    }
}
