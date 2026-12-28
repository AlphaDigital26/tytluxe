<?php

namespace App\Services;

use App\Support\UnusedPayment;
use App\Models\Booking;
use App\Models\Hotel;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payment\PaymentOrderException;
use App\Services\Payment\RazorpayService;
use App\Support\RoomLabel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Services\TripJack\Exceptions\TripJackApiException;
use App\Services\TripJack\Exceptions\TripJackException;
use App\Services\TripJack\TripJackClient;
use App\Services\TripJack\TripJackErrorCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Support\Phone;
use App\Support\TripJackLog;

/**
 * A hotel booking after the guest has paid: booking it with TripJack (or
 * refunding when TripJack cannot), keeping its status in step with
 * TripJack (status refresh, holds, the confirmation number) and finishing
 * a cancellation with the right refund.
 *
 * Used by BookingController (payment callback/webhook, confirmation and
 * cancel pages), the tripjack:refresh-hotel-bookings command and the
 * admin "check status" action. Flights, cabs and packages have their own
 * *BookingService with the same role.
 */
class HotelBookingService
{
    /**
     * TripJack's own docs: poll bookingDetails every 5s for up to 180s until
     * a terminal status is reached. A synchronous request can't literally
     * block that long, so each page load takes one live reading and the view
     * meta-refreshes every 5s (tracked via ?polling_since=) until terminal or
     * the 180s window elapses.
     */
    public function isTerminalTripjackStatus(?string $status): bool
    {
        return in_array($status, ['SUCCESS', 'ON_HOLD', 'ABORTED', 'FAILED', 'CANCELLED'], true);
    }

    /**
     * Only reached for statuses discovered *after* the payment-captured
     * refund guard in confirmAfterPayment()/bookingConfirmation()
     * already had a chance to intercept ABORTED/FAILED — so in normal
     * operation this only ever needs to express the "good" outcomes.
     */
    public function mapTripjackBookingStatus(?string $tripjackStatus): string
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
        $this->storeVoucherDetails($booking, $details);
        if ($liveStatus === 'SUCCESS' && ! $booking->hotel_confirmation_number) {
            // Not yet seen in any real response (sandbox never sends one);
            // log so the first production booking shows where it lives.
            Log::channel('tripjack')->info('hotel_confirmation_number_missing', ['bookingId' => $booking->tripjack_booking_id, 'top_keys' => array_keys($details), 'op_keys' => array_keys($details['itemInfos']['HOTEL']['hInfo']['ops'][0] ?? [])]);
        }

        if (in_array($liveStatus, ['ABORTED', 'FAILED'], true) && in_array($booking->status, ['confirmed', 'pending_confirmation'], true)) {
            // The guest was already charged — a late-discovered failure
            // needs the same refund as one caught in confirmAfterPayment().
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

    /**
     * A hotel booking's payment (from PaymentConfirmationService): marks the
     * payment captured and calls TripJack's Book API — with paymentInfos
     * this time, for a real/instant booking, not a HOLD. Row locks + status
     * guards make this safe to call twice for the same payment (the client
     * callback and the webhook can both fire).
     */
    public function confirmAfterPayment(Payment $payment, TripJackClient $client, RazorpayService $razorpay): void
    {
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
            // Paid on an older Razorpay order whose amount no longer matches
            // the booking (its rate was refreshed at a new price meanwhile):
            // never book at a price the guest didn't pay — refund it instead.
            if (abs((float) $payment->amount - (float) $booking->total_amount) >= 0.5) {
                $payment->update(['status' => 'captured']);
                UnusedPayment::refund($payment, 'This payment was for an earlier price of this booking; the rate changed before it arrived.');

                return null;
            }

            $payment->update(['status' => 'captured']);

            // The guest's own country code (was hard-coded +91), and the
            // number without it — also cleans older rows saved as typed.
            $guestCode = $booking->guest_phone_code ?: '91';
            $dialCode = '+'.$guestCode;
            $phoneDigits = Phone::localDigits((string) $booking->guest_phone, $guestCode);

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
                TripJackLog::failure($described['logLevel'], 'book_after_payment_failed', ['booking_id' => $booking->id, 'errorCode' => $errorCode, 'message' => $e->getMessage()]);
                $this->refundAndMarkFailed($booking, $payment, $razorpay, $described['message']);

                return null;
            }

            if (! ($response['status']['success'] ?? false)) {
                $errorCode = TripJackErrorCatalog::codeFromResponse($response);
                $described = TripJackErrorCatalog::describe($errorCode, 'The hotel declined this booking after payment.');
                TripJackLog::failure($described['logLevel'], 'book_after_payment_unsuccessful', ['booking_id' => $booking->id, 'errorCode' => $errorCode, 'response' => $response]);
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
                $this->storeVoucherDetails($booking, $details);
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
     * for a human to notice. Safe to call from any context (confirmAfterPayment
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
            TripJackLog::failure($described['logLevel'], 'confirm_book_failed', ['booking_id' => $booking->id, 'errorCode' => $errorCode, 'message' => $e->getMessage()]);
            $this->refundAndMarkFailed($booking, $payment, $razorpay, $described['message']);

            return;
        }

        if (! ($response['status']['success'] ?? false)) {
            $errorCode = TripJackErrorCatalog::codeFromResponse($response);
            $described = TripJackErrorCatalog::describe($errorCode, 'The hotel could not confirm this hold booking.');
            TripJackLog::failure($described['logLevel'], 'confirm_book_unsuccessful', ['booking_id' => $booking->id, 'errorCode' => $errorCode, 'response' => $response]);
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
            $this->storeVoucherDetails($booking, $details);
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
    /**
     * Keeps what TripJack's voucher shows, for My Trips: the booking's own
     * cancellation slabs (ops[0].cnp, final once booked, so they replace the
     * review page's) and the hotel's instructions (hInfo.inst: policies,
     * check-in instructions, fees payable at the hotel). Only writes what
     * changed; a response without them leaves the booking as it is.
     */
    public function storeVoucherDetails(Booking $booking, array $bookingDetails): void
    {
        $changes = array_filter([
            'cancellation_policy' => self::voucherCancellationPolicy($bookingDetails),
            'hotel_instructions' => self::hotelInstructions($bookingDetails),
        ]);
        $changes = array_filter($changes, fn ($v, $k) => $v !== $booking->{$k}, ARRAY_FILTER_USE_BOTH);
        if ($changes) {
            $booking->update($changes);
        }
    }

    /** ops[0].cnp from Booking Details in the shape cancellationPolicy() saves. */
    public static function voucherCancellationPolicy(array $bookingDetails): ?array
    {
        $cnp = $bookingDetails['itemInfos']['HOTEL']['hInfo']['ops'][0]['cnp'] ?? null;
        if (! is_array($cnp) || ! is_array($cnp['pd'] ?? null)) {
            return null;
        }

        return [
            // inra = "is no refund allowed"; older responses only carry ifra.
            'isRefundable' => array_key_exists('inra', $cnp) ? ! $cnp['inra'] : (bool) ($cnp['ifra'] ?? false),
            'penalties' => collect($cnp['pd'])
                ->filter(fn ($p) => is_array($p) && isset($p['fdt'], $p['tdt']))
                ->map(fn (array $p) => ['from' => $p['fdt'], 'to' => $p['tdt'], 'amount' => (float) ($p['am'] ?? 0)])
                ->values()->all(),
        ];
    }

    /**
     * hInfo.inst as [{title, items: [{heading, text}]}]. Each msg is a JSON
     * object of heading → text (sometimes with HTML), or plain text.
     */
    public static function hotelInstructions(array $bookingDetails): ?array
    {
        $titles = [
            'POLICIES' => 'Hotel policies',
            'CHECKIN_INSTRUCTIONS' => 'Check-in instructions',
            'FEES' => 'Fees payable at the hotel',
        ];
        $clean = fn ($text) => trim(preg_replace('/[ \t]+/', ' ', preg_replace('/\s*\n\s*/', "\n", html_entity_decode(strip_tags(preg_replace('#<\s*(br|/p|/li)\s*/?>#i', "\n", (string) $text)), ENT_QUOTES | ENT_HTML5))));

        $sections = collect($bookingDetails['itemInfos']['HOTEL']['hInfo']['inst'] ?? [])
            ->filter(fn ($i) => is_array($i) && filled($i['msg'] ?? null))
            ->map(function (array $i) use ($titles, $clean) {
                $decoded = json_decode((string) $i['msg'], true);
                $items = collect(is_array($decoded) ? $decoded : ['' => $i['msg']])
                    ->map(fn ($text, $heading) => [
                        'heading' => is_string($heading) ? ucfirst(str_replace('_', ' ', trim($heading))) : '',
                        // TripJack glues sentences together ("…property policyGovernment-issued…"):
                        // split where a lowercase word runs straight into a capitalised one.
                        'text' => preg_replace('/([a-z]{2}[.)]?|\d\))(?=[A-Z][a-z])/u', "\$1\n", $clean(is_scalar($text) ? $text : json_encode($text))),
                    ])
                    ->filter(fn ($item) => $item['text'] !== '')
                    ->values()->all();

                $type = strtoupper((string) ($i['type'] ?? ''));

                return $items ? ['title' => $titles[$type] ?? ucfirst(strtolower(str_replace('_', ' ', $type ?: 'Hotel information'))), 'items' => $items] : null;
            })
            ->filter()->values()->all();

        return $sections ?: null;
    }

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
    public function currentCancellationPenalty(array $bookingDetails, ?\DateTimeInterface $at = null): ?array
    {
        return app(\App\Services\Booking\BookingCancellationService::class)->penaltyFor($bookingDetails, $at);
    }

    /**
     * Applies the outcome of a cancellation once bookingDetails() confirms
     * it: marks the booking cancelled and auto-refunds the guest's payment
     * by Booking::hotelRefundFor(). An unreadable penalty is left for
     * manual review.
     * Callable from both the immediate post-cancel-request check and the
     * routine bookingConfirmation() poll; guarded so it only ever acts once.
     */
    public function finalizeCancellation(Booking $booking, array $bookingDetails, RazorpayService $razorpay): void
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

        // Booking::hotelRefundFor(): TripJack's refund with a penalty, or
        // what was paid when free; since 2026-12-28 less our fee and the
        // online payment charge either way.
        $refundAmount = null;
        $free = false;
        if ($payment && $penalty !== null && (float) $booking->tripjack_total_price > 0) {
            $tripjackPrice = (float) $booking->tripjack_total_price;
            $free = \App\Support\RefundPolicy::isFreeCancellation($tripjackPrice, max(0.0, $tripjackPrice - $penalty['amount']));
            $refundAmount = $booking->hotelRefundFor((float) $payment->amount, (float) $penalty['amount']);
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

    /**
     * Which PAN each guest travels on ("room-guest" => ['name', 'number']).
     * A company PAN covers everyone; personal PANs cover the guests chosen
     * for them, and every room's lead guest needs one.
     *
     * @param  array<int, array{adults: int, children?: int}>  $roomSlots
     * @param  array<int, array{name: string, number: string, guests?: array<int, string>}>  $pans
     * @return array<string, array>
     *
     * @throws ValidationException back to the form, the guest's details kept
     */
    public function assignPans(array $roomSlots, array $pans, bool $corporate): array
    {
        $fail = fn (string $message) => throw ValidationException::withMessages(['pans' => $message]);
        $pans = array_values($pans);
        $panFor = [];

        if ($corporate) {
            if (($pans[0]['number'][3] ?? '') === 'P') {
                $fail('A corporate PAN belongs to a company: its 4th letter is not P (e.g. AAACT1234F). For a person\'s PAN choose "Personal PAN".');
            }
            foreach ($roomSlots as $ri => $slot) {
                for ($ti = 0; $ti < $slot['adults'] + ($slot['children'] ?? 0); $ti++) {
                    $panFor["{$ri}-{$ti}"] = $pans[0];
                }
            }

            return $panFor;
        }

        $guestCount = collect($roomSlots)->sum(fn ($s) => $s['adults'] + ($s['children'] ?? 0));
        if (count($pans) > $guestCount) {
            $fail("There are {$guestCount} guests, so add at most {$guestCount} PANs.");
        }
        foreach ($pans as $pan) {
            if (empty($pan['guests'])) {
                $fail('Choose at least one guest for each PAN, or remove the PAN.');
            }
            foreach ($pan['guests'] ?? [] as $key) {
                if (isset($panFor[$key]) && $panFor[$key]['number'] !== $pan['number']) {
                    $fail('A guest can be on only one PAN. Please choose each guest for one PAN only.');
                }
                $panFor[$key] = $pan;
            }
        }
        foreach ($roomSlots as $ri => $slot) {
            if (! isset($panFor["{$ri}-0"])) {
                $fail('Room '.($ri + 1).': please add a PAN for the lead guest, or choose them on an existing PAN.');
            }
        }

        return $panFor;
    }

    /**
     * Book's roomTravellerInfo: every room's guests in TripJack's shape, with
     * the PAN each travels on and passports when the rate needs them.
     *
     * @param  array<int, array{adults: int, children?: int}>  $roomSlots
     * @param  array<int, array{travelers: array}>  $rooms  the validated form rooms
     */
    public function roomTravellerInfo(array $roomSlots, array $rooms, array $panFor, bool $passportRequired): array
    {
        $roomTravellerInfo = [];
        foreach ($roomSlots as $ri => $slot) {
            $travellerInfo = [];
            $adultCount = $slot['adults'];
            $totalCount = $adultCount + ($slot['children'] ?? 0);
            for ($ti = 0; $ti < $totalCount; $ti++) {
                $t = $rooms[$ri]['travelers'][$ti];
                $entry = [
                    'ti' => $t['title'],
                    'pt' => $ti < $adultCount ? 'ADULT' : 'CHILD',
                    'fN' => $t['first_name'],
                    'lN' => $t['last_name'],
                ];
                if (isset($panFor["{$ri}-{$ti}"])) {
                    $entry['pan'] = $panFor["{$ri}-{$ti}"]['number'];
                    $entry['panName'] = $panFor["{$ri}-{$ti}"]['name'];
                }
                if ($passportRequired) {
                    $entry['pNum'] = $t['passport_number'] ?? null;
                }
                $travellerInfo[] = $entry;
            }
            $roomTravellerInfo[] = ['travellerInfo' => $travellerInfo];
        }

        return $roomTravellerInfo;
    }

    /**
     * The booking, waiting for payment, from the freshly re-reviewed draft
     * and the guest's form: priced exactly as reviewed, with everything Book
     * needs after payment stored on the row (Book may run from Razorpay's
     * webhook, with no session). Each guest becomes a booking traveller;
     * guests ticked "save to my list" are saved for future bookings.
     *
     * @throws QueryException 23000 when a racing double-submit already
     *                        created the booking for this review (unique
     *                        tripjack_hold_id); the caller sends the guest to it
     */
    public function createPendingBooking(User $user, Hotel $hotel, array $draft, array $validated, string $dialCode, array $roomSlots, array $panFor, array $roomTravellerInfo, ?string $gstType, ?array $gstInfo): Booking
    {
        $option = $draft['option'];
        $pricing = $option['pricing'] ?? [];
        // pricingBreakdown comes from the review just done — the exact rate
        // the guest is shown and charged (any change sent them back to
        // confirm the new total first).
        $breakdown = $pricing['pricingBreakdown'] ?? null;
        $customerPrice = $pricing['customerPrice'] ?? ($pricing['totalPrice'] ?? 0);
        $basePrice = $pricing['basePrice'] ?? 0;
        // No local RoomType row exists for a live TripJack option (that
        // catalog is only for the manually-added "Request Price" rooms), so
        // room_type_id stays null below — this is the only place the room
        // name is available at all, straight from TripJack's review response.
        $roomName = RoomLabel::forOption($option) ?: null;

        // No separate "Lead Guest" field is collected any more — the first
        // traveler on the first room stands in as the booking's primary
        // guest name (used on the invoice, admin panel, etc.).
        $leadGuestName = trim(
            ($validated['rooms'][0]['travelers'][0]['first_name'] ?? '').' '.($validated['rooms'][0]['travelers'][0]['last_name'] ?? '')
        );

        $booking = Booking::create([
            'reference' => 'TYT'.strtoupper(Str::random(8)),
            'user_id' => $user->id,
            'guest_email' => $validated['contact_email'],
            // Local digits only + the country code separately — Book
            // sends them as contacts/code, and a number typed with its
            // code ("+91 98…") must not become "9198…" + "+91".
            'guest_phone' => Phone::localDigits($validated['contact_phone'], $dialCode),
            'guest_phone_code' => $dialCode,
            'vertical' => 'hotel',
            'hotel_id' => $hotel->id,
            'room_name' => $roomName,
            'meal_basis' => $option['mealBasis'] ?? null,
            'tripjack_gst_type' => $gstType,
            'tripjack_gst_info' => $gstInfo,
            // tripjack_booking_id stays null until Book is actually called,
            // post-payment. tripjack_hold_id is Review's bookingId — the
            // identifier Book() itself needs, kept regardless of payment.
            // Unique-indexed at the DB level: it's one-per-Review, so it
            // doubles as an idempotency key against a double form-submit
            // racing this same request before the session draft is cleared.
            'tripjack_hold_id' => $draft['bookingId'],
            'tripjack_option_id' => $option['optionId'] ?? null,
            'tripjack_hold_expires_at' => $option['deadlineDateTime'] ?? null,
            // The exact Book-API payload, persisted so the post-payment Book
            // call — which may run from a Razorpay webhook with no session —
            // can reconstruct it from the DB alone.
            'tripjack_room_traveller_payload' => $roomTravellerInfo,
            // The search and room, so the payment page can find the same room
            // at its latest price if the pricing session runs out (repriceBooking).
            'tripjack_rate_source' => self::rateSource($draft),
            // The policy the guest agreed to, for My Trips.
            'cancellation_policy' => self::cancellationPolicy($option),
            'check_in' => $draft['check_in'],
            'check_out' => $draft['check_out'],
            'pax_adults' => $draft['adults'],
            'pax_children' => $draft['children'],
            'lead_guest_name' => $leadGuestName,
            'special_requests' => $validated['special_requests'] ?? null,
            'base_amount' => $basePrice,
            // Mirrors the customer-facing "Taxes & Fees" line on the review
            // page: everything between TripJack's base price and our final
            // customer price, so base_amount + tax_amount = total_amount.
            'tax_amount' => $customerPrice - $basePrice,
            'total_amount' => $customerPrice,
            'tripjack_total_price' => $breakdown['tripjack_total_price'] ?? ($pricing['totalPrice'] ?? null),
            'gst_slab' => $breakdown['gst_slab'] ?? null,
            'margin_amount' => $breakdown['margin_amount'] ?? null,
            'gst_on_margin' => $breakdown['gst_on_margin'] ?? null,
            'razorpay_recovery' => $breakdown['razorpay_recovery'] ?? null,
            'tripjack_mf' => $breakdown['tripjack_mf'] ?? null,
            'tripjack_mft' => $breakdown['tripjack_mft'] ?? null,
            'management_fee' => $breakdown['management_fee'] ?? null,
            'management_fee_gst' => $breakdown['management_fee_gst'] ?? null,
            // Kept on any cancellation: ₹59 per room per night (founder, 2026-12-28).
            'cancellation_fee' => \App\Support\RefundPolicy::hotelCancellationFee(HotelPricingService::roomNights($draft['check_in'] ?? null, $draft['check_out'] ?? null, count($roomSlots))),
            'currency' => $pricing['currency'] ?? 'INR',
            'status' => 'pending_payment', // awaiting Razorpay payment — Book hasn't been called yet
        ]);

        foreach ($roomSlots as $ri => $slot) {
            $adultCount = $slot['adults'];
            $totalCount = $adultCount + ($slot['children'] ?? 0);
            for ($ti = 0; $ti < $totalCount; $ti++) {
                $t = $validated['rooms'][$ri]['travelers'][$ti];
                $booking->travelers()->create([
                    'title' => $t['title'],
                    'full_name' => trim($t['first_name'].' '.$t['last_name']),
                    'traveler_type' => $ti < $adultCount ? 'adult' : 'child',
                    'passport_number' => $t['passport_number'] ?? null,
                    'pan_number' => $panFor["{$ri}-{$ti}"]['number'] ?? null,
                    'pan_name' => $panFor["{$ri}-{$ti}"]['name'] ?? null,
                ]);

                // "Add this guest to my guest list" — save (or refresh) this
                // traveler as a UserTraveller so it shows up in the "Fill
                // From Saved Traveller" picker on a future booking.
                if (! empty($t['save_to_list'])) {
                    $user->savedTravellers()->updateOrCreate(
                        ['first_name' => $t['first_name'], 'last_name' => $t['last_name']],
                        ['passport_number' => $t['passport_number'] ?? null, 'title' => $t['title'] ?? null]
                    );
                }
            }
        }

        return $booking;
    }

    /**
     * The Razorpay order for a pending booking, recorded as its payment.
     * When Razorpay refuses the order nothing was paid or booked, so the
     * unpaid booking is removed (the guest can change their choice) and the
     * error passed on.
     *
     * @throws PaymentOrderException
     */
    public function openPayment(Booking $booking, RazorpayService $razorpay): Payment
    {
        try {
            $order = $razorpay->createOrder((float) $booking->total_amount, $booking->reference);
        } catch (PaymentOrderException $e) {
            $booking->travelers()->delete();
            $booking->delete();

            throw $e;
        }

        return Payment::create([
            'booking_id' => $booking->id,
            'razorpay_order_id' => $order['id'],
            'amount' => $booking->total_amount,
            'currency' => $booking->currency ?? 'INR',
            'status' => 'created',
        ]);
    }

    /**
     * What makes two TripJack rate options "the same room": the option type,
     * every room's name, the meal plan and refundability. Used to find the
     * guest's room again once the pricing session (~15 min) has run out and
     * its optionId is no longer valid.
     */
    public static function optionKey(array $option): string
    {
        return implode('|', [
            (string) ($option['optionType'] ?? ''),
            collect($option['roomInfo'] ?? [])->pluck('name')->map(fn ($n) => strtolower(trim((string) $n)))->implode('+'),
            strtolower(trim((string) ($option['mealBasis'] ?? ''))),
            ! empty($option['cancellation']['isRefundable']) ? 'refundable' : 'non-refundable',
        ]);
    }

    /**
     * The guest's room at its latest price, reviewed again, after the hotel
     * pricing session ran out: the hotel is priced again for the same stay
     * and guests ($search: check_in, check_out, search_rooms, nationality),
     * and the option with the same optionKey() is reviewed. Null when that
     * room can't be found or booked any more.
     *
     * @return array{correlationId: string, reviewHash: string, detailOptionId: string, detailTotal: float, review: array}|null
     */
    public function findSameRate(TripJackClient $client, string $hid, array $search, string $optionKey): ?array
    {
        if (empty($search['search_rooms']) || $optionKey === '' || empty($search['check_in']) || empty($search['check_out'])) {
            return null;
        }
        $correlationId = TripJackClient::newCorrelationId();
        try {
            $pricing = $client->pricing($hid, $search['check_in'], $search['check_out'], $search['search_rooms'], $correlationId, nationality: (string) ($search['nationality'] ?? '106'));
            $match = collect($pricing['options'] ?? [])
                ->reject(fn ($o) => ($o['inventory']['available'] ?? true) === false)
                ->filter(fn ($o) => self::optionKey($o) === $optionKey && ! empty($o['optionId']))
                ->sortBy(fn ($o) => (float) ($o['pricing']['totalPrice'] ?? PHP_FLOAT_MAX))
                ->first();
            if (! $match || empty($pricing['reviewHash'])) {
                return null;
            }
            $review = $client->review($correlationId, $match['optionId'], $pricing['reviewHash'], $hid);
        } catch (TripJackException $e) {
            Log::channel('tripjack')->warning('hotel_rate_refresh_failed', ['hid' => $hid, 'message' => $e->getMessage()]);

            return null;
        }
        if (! ($review['status']['success'] ?? false) || empty($review['bookingId'])) {
            return null;
        }

        return [
            'correlationId' => $correlationId,
            'reviewHash' => $pricing['reviewHash'],
            'detailOptionId' => $match['optionId'],
            'detailTotal' => (float) ($match['pricing']['totalPrice'] ?? 0),
            'review' => $review,
        ];
    }

    /**
     * Kept on the booking (tripjack_rate_source) so the payment page can
     * find the same room again if the pricing session runs out there.
     */
    /**
     * The reviewed option's cancellation policy, kept on the booking so My
     * Trips can show it: refundable or not and TripJack's charge slabs
     * (IST times, TripJack's amounts, as on the review page).
     */
    public static function cancellationPolicy(array $option): ?array
    {
        $policy = $option['cancellation'] ?? null;
        if (! is_array($policy)) {
            return null;
        }

        return [
            'isRefundable' => (bool) ($policy['isRefundable'] ?? false),
            'penalties' => collect($policy['penalties'] ?? [])
                ->filter(fn ($p) => is_array($p))
                ->map(fn (array $p) => ['from' => $p['from'] ?? null, 'to' => $p['to'] ?? null, 'amount' => (float) ($p['amount'] ?? 0)])
                ->values()->all(),
        ];
    }

    public static function rateSource(array $draft): ?array
    {
        if (empty($draft['search_rooms']) || empty($draft['option_key'])) {
            return null;
        }

        return [
            'check_in' => $draft['check_in'] ?? null,
            'check_out' => $draft['check_out'] ?? null,
            'search_rooms' => $draft['search_rooms'],
            'nationality' => (string) ($draft['nationality'] ?? '106'),
            'option_key' => $draft['option_key'],
            'reviewed_at' => (int) ($draft['reviewed_at'] ?? now()->timestamp),
        ];
    }

    /**
     * A hotel booking waiting on the payment page whose pricing session ran
     * out: it moves to the same room at its latest price (new review, new
     * hold, new total). Guests and their details stay as they are.
     *
     * @return array{status: 'same'|'changed'|'gone', old?: float, new?: float}
     */
    public function repriceBooking(Booking $booking, TripJackClient $client): array
    {
        $source = $booking->tripjack_rate_source;
        $hid = (string) ($booking->hotel?->tripjack_hotel_id ?? '');
        $fresh = $source && $hid !== '' ? $this->findSameRate($client, $hid, $source, (string) ($source['option_key'] ?? '')) : null;
        if (! $fresh) {
            return ['status' => 'gone'];
        }

        $option = $fresh['review']['option'] ?? [];
        $total = (float) ($option['pricing']['totalPrice'] ?? $fresh['detailTotal']);
        $base = (float) ($option['pricing']['basePrice'] ?? $booking->base_amount);
        $roomNights = HotelPricingService::roomNights($source['check_in'], $source['check_out'], count($source['search_rooms']));
        $price = HotelPricingService::price($total, $roomNights);
        $old = (float) $booking->total_amount;

        $booking->update([
            'tripjack_hold_id' => $fresh['review']['bookingId'],
            'tripjack_option_id' => $option['optionId'] ?? $fresh['detailOptionId'],
            'tripjack_hold_expires_at' => $option['deadlineDateTime'] ?? $option['cancellation']['deadlineDateTime'] ?? null,
            'base_amount' => $base,
            'tax_amount' => $price['customer_price'] - $base,
            'total_amount' => $price['customer_price'],
            'tripjack_total_price' => $price['tripjack_total_price'],
            'gst_slab' => $price['gst_slab'],
            'margin_amount' => $price['margin_amount'],
            'gst_on_margin' => $price['gst_on_margin'],
            'razorpay_recovery' => $price['razorpay_recovery'],
            'tripjack_mf' => round((float) ($option['pricing']['mf'] ?? 0), 2),
            'tripjack_mft' => round((float) ($option['pricing']['mft'] ?? 0), 2),
            'management_fee' => $price['management_fee'],
            'management_fee_gst' => $price['management_fee_gst'],
            'tripjack_rate_source' => ['reviewed_at' => now()->timestamp] + $source,
            'cancellation_policy' => self::cancellationPolicy($option),
        ]);
        Log::channel('tripjack')->info('hotel_booking_repriced', ['booking_id' => $booking->id, 'old' => $old, 'new' => $price['customer_price']]);

        return ['status' => abs($price['customer_price'] - $old) < 1 ? 'same' : 'changed', 'old' => $old, 'new' => (float) $price['customer_price']];
    }
}
