<?php

namespace App\Services;

use App\Support\UnusedPayment;
use App\Jobs\PollFlightAmendmentJob;
use App\Jobs\PollFlightBookingStatusJob;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\Payment\RazorpayService;
use App\Services\TripJack\Exceptions\TripJackApiException;
use App\Services\TripJack\Exceptions\TripJackException;
use App\Services\TripJack\Exceptions\TripJackTimeoutException;
use App\Services\TripJack\TripJackFlightClient;
use App\Services\TripJack\TripJackFlightErrorCatalog;
use App\Support\RefundPolicy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Holds every flight-specific piece of the pay-first-then-book flow, so
 * BookingController's existing hotel methods only need a thin
 * `if ($booking->vertical === 'flight') { return $this->flights->...(); }`
 * guard at the top — the hotel code path below that guard is completely
 * unreached for a flight booking and stays exactly as it was. Mirrors the
 * hotel flow's logic in HotelBookingService (confirmAfterPayment,
 * bookingConfirmation, submitCancellation, finalizeCancellation) but against
 * TripJackFlightClient/TripJackFlightErrorCatalog and flight order statuses.
 */
class FlightBookingService
{
    /**
     * Order statuses that mean "nothing more will change on its own" — see
     * TripJack's Flights Booking Details doc. UNCONFIRMED (hold released)
     * doesn't apply in Phase 1 (Instant Book only, no hold), included for
     * completeness/forward-compat.
     */
    public function isTerminal(?string $status): bool
    {
        return in_array($status, ['SUCCESS', 'CANCELLED', 'FAILED', 'ABORTED', 'UNCONFIRMED'], true);
    }

    /**
     * Marks the payment captured and calls TripJack's flight Book API
     * (always Instant Book — paymentInfos included — in Phase 1). Mirrors
     * HotelBookingService::confirmAfterPayment()'s locking/idempotency
     * pattern exactly, but without the hotel-only ON_HOLD/confirm-book
     * branch (Phase 1 never holds a flight).
     */
    public function confirmAfterPayment(Payment $payment, RazorpayService $razorpay): void
    {
        $client = app(TripJackFlightClient::class);

        DB::transaction(function () use ($payment, $client, $razorpay) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();
            $booking = Booking::whereKey($payment->booking_id)->lockForUpdate()->first();

            if (in_array($payment->status, ['captured', 'refunded', 'partially_refunded'], true)) {
                return; // already processed by a racing callback/webhook
            }
            // A real payment for a booking that can't take it any more (paid
            // from an old tab after another payment, or cancelled meanwhile).
            if (! in_array($booking->status, ['pending_payment', 'payment_failed'], true)) {
                $payment->update(['status' => 'captured']);
                UnusedPayment::refund($payment, 'A payment arrived after this booking was already '.str_replace('_', ' ', $booking->status).'.');

                return;
            }
            // Paid on an older Razorpay order whose amount no longer matches
            // the booking (its fare was refreshed at a new price meanwhile):
            // never book at a price the guest didn't pay — refund it instead.
            if (abs((float) $payment->amount - (float) $booking->total_amount) >= 0.5) {
                $payment->update(['status' => 'captured']);
                UnusedPayment::refund($payment, 'This payment was for an earlier price of this booking; the fare changed before it arrived.');

                return;
            }

            $payment->update(['status' => 'captured']);

            // Flights' deliveryInfo.contacts wants the country code inlined
            // into the number itself (doc example: "+919500112233") — unlike
            // hotels' deliveryInfo, which takes a separate parallel `code`
            // array. No dialCodes param on TripJackFlightClient::book() for
            // that reason.
            $contactNumber = self::e164($booking->guest_phone);
            $segments = $booking->flight_segments_payload ?? [];

            try {
                $response = $client->book(
                    $booking->tripjack_hold_id, // Review's bookingId — same column hotels use for the same concept
                    (float) $booking->tripjack_total_price, // TripJack's raw TF, not the marked-up customer price
                    $segments['travellerInfo'] ?? [],
                    [$booking->guest_email],
                    [$contactNumber],
                    gstInfo: $booking->tripjack_gst_info,
                    contactInfo: $segments['contactInfo'] ?? null,
                );
            } catch (TripJackException $e) {
                $errorCode = $e instanceof TripJackApiException ? $e->errorCode : null;

                // Timed out / 5xx: TripJack may still have ticketed it, so
                // a refund now could refund a real ticket — find out first.
                if (self::isUncertainOutcome($e)) {
                    $this->markOutcomeUnknown($booking, $booking->tripjack_hold_id, 'flight_book_outcome_unknown', $e);

                    return;
                }

                $described = TripJackFlightErrorCatalog::describe($errorCode);
                $this->logFailure($described['logLevel'], 'flight_book_after_payment_failed', ['booking_id' => $booking->id, 'errorCode' => $errorCode, 'message' => $e->getMessage()]);
                $this->refundAndMarkFailed($booking, $payment, $razorpay, $described['message']);

                return;
            }

            if (! ($response['status']['success'] ?? false)) {
                $errorCode = TripJackFlightErrorCatalog::codeFromResponse($response);
                $described = TripJackFlightErrorCatalog::describe($errorCode, 'The airline declined this booking after payment.');
                $this->logFailure($described['logLevel'], 'flight_book_after_payment_unsuccessful', ['booking_id' => $booking->id, 'errorCode' => $errorCode, 'response' => $response]);
                $this->refundAndMarkFailed($booking, $payment, $razorpay, $described['message']);

                return;
            }

            // TripJack accepted the request — the guest paid and the booking
            // is confirmed on our side. The real order status, PNR and
            // ticket numbers come from Booking Details, which TripJack's doc
            // says to call only after 5 seconds; PollFlightBookingStatusJob
            // does that and refunds if it ends FAILED/ABORTED.
            $booking->update([
                'tripjack_booking_id' => $response['bookingId'] ?? $booking->tripjack_hold_id,
                'tripjack_confirm_attempted_at' => now(),
                'status' => 'confirmed',
            ]);

            PollFlightBookingStatusJob::dispatch($booking->id)->delay(now()->addSeconds(5))->afterCommit();
        });
    }

    /**
     * A guest-entered dial code + number as one international number
     * ("+919876543210"), the form TripJack's deliveryInfo/contactInfo
     * contacts take. India (+91) keeps the last 10 digits, so a number typed
     * with its own "91"/"0" prefix isn't doubled up.
     */
    public static function phoneFromInput(?string $dialCode, string $number): string
    {
        $code = preg_replace('/\D/', '', (string) $dialCode) ?: '91';
        $digits = preg_replace('/\D/', '', $number);

        return '+'.$code.($code === '91' ? substr($digits, -10) : ltrim($digits, '0'));
    }

    /**
     * A stored booking phone as an international number. Newer bookings
     * already store "+<code><number>"; older ones stored 10 bare Indian
     * digits, which get +91.
     */
    public static function e164(?string $stored): string
    {
        $stored = trim((string) $stored);
        $digits = preg_replace('/\D/', '', $stored);

        return str_starts_with($stored, '+') ? '+'.$digits : '+91'.substr($digits, -10);
    }

    /**
     * TripJack's live order.status, or null if it couldn't be fetched.
     * Doc (Cancellation Amendment / Ancillaries): "booking must be in
     * SUCCESS state before raising any amendment" — our own 'confirmed'
     * is set as soon as Book is accepted, while TripJack may still be
     * PENDING, so amendments check this first.
     */
    public function liveOrderStatus(Booking $booking): ?string
    {
        try {
            return app(TripJackFlightClient::class)->bookingDetails($booking->tripjack_booking_id)['order']['status'] ?? null;
        } catch (TripJackException $e) {
            Log::channel('tripjack')->warning('flight_live_status_lookup_failed', ['booking_id' => $booking->id, 'message' => $e->getMessage()]);

            return null;
        }
    }

    public const INSUFFICIENT_FUNDS_MESSAGE = 'Flight bookings are temporarily unavailable. You haven\'t been charged — please try again a little later or contact our support team.';

    /**
     * Whether the TripJack account (User Detail API) can pay $amount — so a
     * guest is never charged for a booking TripJack would then refuse for
     * lack of balance. Fails open: if the lookup itself fails, carry on
     * (the post-payment refund path still covers that case).
     */
    public function hasTripJackFunds(float $amount): bool
    {
        try {
            $detail = app(TripJackFlightClient::class)->userDetail();
        } catch (TripJackException $e) {
            Log::channel('tripjack')->warning('flight_balance_lookup_failed', ['message' => $e->getMessage()]);

            return true;
        }

        $total = self::tripJackBalance($detail);
        if ($total === null) {
            Log::channel('tripjack')->warning('flight_balance_missing_in_user_detail', ['keys' => array_keys($detail)]);

            return true;
        }

        if ($total + 0.01 < $amount) {
            Log::channel('tripjack')->critical('flight_insufficient_tripjack_balance', ['needed' => $amount, 'totalBalance' => $total]);

            return false;
        }

        return true;
    }

    /**
     * Spendable balance from a User Detail response: totalBalance, else
     * wallet + credit. Null when the response carries none of them, so an
     * odd/empty response is never read as "₹0 left".
     *
     * Confirmed live (sandbox, 2026-10-03): the balances are nested as
     * {user: {userId, bs: {totalBalance, walletBalance}}, status} — not at
     * the root as the doc's field table shows. Both layouts are accepted.
     */
    public static function tripJackBalance(array $detail): ?float
    {
        foreach ([$detail['user']['bs'] ?? null, $detail['user'] ?? null, $detail] as $balances) {
            if (! is_array($balances)) {
                continue;
            }
            if (isset($balances['totalBalance'])) {
                return (float) $balances['totalBalance'];
            }
            if (isset($balances['walletBalance']) || isset($balances['creditBalance'])) {
                return (float) ($balances['walletBalance'] ?? 0) + (float) ($balances['creditBalance'] ?? 0);
            }
        }

        return null;
    }

    public const NOT_TICKETED_YET_MESSAGE = 'The airline is still confirming this booking, so changes can\'t be made yet. Please try again in a few minutes.';

    /**
     * Book / Confirm-Book timed out or 5xx'd — TripJack may or may not have
     * acted on it. The payment stays captured and the booking goes to
     * failed_needs_review (the confirmation page shows "We're Reviewing Your
     * Booking") while PollFlightBookingStatusJob checks Booking Details:
     * SUCCESS confirms it, FAILED/ABORTED/not-found refunds it.
     */
    protected function markOutcomeUnknown(Booking $booking, ?string $tripjackBookingId, string $event, TripJackException $e): void
    {
        $booking->update([
            'tripjack_booking_id' => $tripjackBookingId,
            'tripjack_confirm_attempted_at' => now(),
            'status' => 'failed_needs_review',
            'admin_note' => trim(($booking->admin_note ? $booking->admin_note.' ' : '')
                .'TripJack did not answer the booking request in time — the site is checking Booking Details and will confirm or refund automatically.'),
        ]);
        Log::channel('tripjack')->critical($event, ['booking_id' => $booking->id, 'tripjack_booking_id' => $tripjackBookingId, 'message' => $e->getMessage()]);

        PollFlightBookingStatusJob::dispatch($booking->id, verifyUnconfirmed: true)->delay(now()->addSeconds(5))->afterCommit();
    }

    /**
     * A timeout (no response) or a 5xx means the request may have reached
     * TripJack and been acted on. Anything else — a 4xx, or a 200 with
     * status.success false — is TripJack's definite "no".
     */
    public static function isUncertainOutcome(TripJackException $e): bool
    {
        return $e instanceof TripJackTimeoutException
            || ($e instanceof TripJackApiException && $e->status >= 500);
    }

    /**
     * Booking Details' travellers. Confirmed against live sandbox responses
     * (and every other reader in this codebase): they're under
     * itemInfos.AIR.travellerInfos — the doc's field table drops the
     * itemInfos.AIR prefix.
     */
    public static function airTravellers(array $details): array
    {
        return $details['itemInfos']['AIR']['travellerInfos'] ?? [];
    }

    /**
     * Every traveller's ticket numbers — ticketNumberDetails is per
     * traveller, keyed by sector ("DEL-BOM"), so reading only the first
     * traveller dropped everyone else's tickets. Null when none are issued
     * yet, so a caller can keep what it already has.
     *
     * @return array<int, array{name: string, tickets: array<string, string>}>|null
     */
    public static function ticketsByTraveller(array $details): ?array
    {
        $tickets = collect(self::airTravellers($details))
            ->filter(fn ($t) => ! empty($t['ticketNumberDetails']) && is_array($t['ticketNumberDetails']))
            ->map(fn ($t) => [
                'name' => trim(preg_replace('/\s+/', ' ', ($t['ti'] ?? '').' '.($t['fN'] ?? '').' '.($t['lN'] ?? ''))),
                'tickets' => $t['ticketNumberDetails'],
            ])
            ->values()
            ->all();

        return $tickets ?: null;
    }

    /**
     * Acts on a Booking Details response for a booking we've asked TripJack
     * to ticket — shared by PollFlightBookingStatusJob and the confirmation
     * page's own polling. SUCCESS saves the PNR/ticket numbers (and, when
     * $resolvingUncertain, confirms a booking whose Book call timed out);
     * FAILED/ABORTED refunds the ticket payment; CANCELLED mirrors it.
     *
     * @return bool true once TripJack's status is final
     */
    public function applyBookingDetails(Booking $booking, array $details, RazorpayService $razorpay, bool $resolvingUncertain = false): bool
    {
        $this->storeItinerary($booking, $details);

        $status = $details['order']['status'] ?? null;
        $expected = $resolvingUncertain ? 'failed_needs_review' : 'confirmed';

        if ($booking->status !== $expected) {
            return $this->isTerminal($status);
        }

        // A rescheduled booking now points at the reissue's bookingId — its
        // ticket payment was for the ORIGINAL ticket, so this booking's
        // outcome must never refund that.
        if ($booking->flight_reissued_at !== null && ! $resolvingUncertain) {
            return $this->applyReissueDetails($booking, $details);
        }

        if ($status === 'SUCCESS') {
            $traveller = self::airTravellers($details)[0] ?? [];
            $booking->update([
                'status' => 'confirmed',
                'tripjack_flight_pnr' => $traveller['pnrDetails'] ?? $booking->tripjack_flight_pnr,
                'tripjack_flight_ticket_numbers' => self::ticketsByTraveller($details) ?? $booking->tripjack_flight_ticket_numbers,
            ]);
            if ($resolvingUncertain) {
                Log::channel('tripjack')->info('flight_booking_confirmed_after_timeout', ['booking_id' => $booking->id]);
            }

            return true;
        }

        if (in_array($status, ['FAILED', 'ABORTED'], true)) {
            $this->refundUnconfirmedBooking($booking, $razorpay, "TripJack reported this booking as {$status}.");

            return true;
        }

        if ($status === 'CANCELLED' && ! $resolvingUncertain) {
            $booking->update(['status' => 'cancelled']);

            return true;
        }

        return false; // PENDING / ON_HOLD / unknown — check again later
    }

    /**
     * Booking Details for a reissue's new bookingId (Auto Reissue, like
     * Book, only confirms the request — PNR and tickets follow via Booking
     * Details after 5s). SUCCESS saves the new PNR/tickets; a failed reissue
     * is flagged for staff rather than refunded automatically, since what
     * happened to the original ticket has to be checked with TripJack.
     *
     * @return bool true once TripJack's status is final
     */
    protected function applyReissueDetails(Booking $booking, array $details): bool
    {
        $status = $details['order']['status'] ?? null;

        if ($status === 'SUCCESS') {
            $booking->update([
                'tripjack_flight_pnr' => self::airTravellers($details)[0]['pnrDetails'] ?? $booking->tripjack_flight_pnr,
                'tripjack_flight_ticket_numbers' => self::ticketsByTraveller($details) ?? $booking->tripjack_flight_ticket_numbers,
            ]);

            return true;
        }

        if ($status === 'CANCELLED') {
            $booking->update(['status' => 'cancelled']);

            return true;
        }

        if (in_array($status, ['FAILED', 'ABORTED', 'UNCONFIRMED'], true)) {
            $note = "Reschedule to TripJack booking {$booking->tripjack_booking_id} ended {$status} — check the original and new booking with TripJack, then fix the booking/refund the reschedule payment manually.";
            if (! str_contains((string) $booking->admin_note, $note)) {
                $booking->update(['admin_note' => trim(($booking->admin_note ? $booking->admin_note.' ' : '').$note)]);
                Log::channel('tripjack')->critical('flight_reissue_not_ticketed', ['booking_id' => $booking->id, 'tripjack_booking_id' => $booking->tripjack_booking_id, 'status' => $status]);
            }

            return true;
        }

        return false;
    }

    /**
     * Saves airline, flight number and times per segment from a Booking
     * Details response, for the admin booking page (which never calls
     * TripJack on load). Segments sit under itemInfos.AIR.tripInfos[].sI[],
     * next to travellerInfos — see airTravellers().
     */
    public function storeItinerary(Booking $booking, array $details): void
    {
        // The e-ticket's Baggage column is the fare's free allowance; extra
        // baggage bought is listed on its own. Booking Details' traveller
        // baggage includes what was bought (20 kg + 5 kg → "25Kilograms"),
        // so the allowance comes first from the fare (Review, saved on the
        // booking), then what was stored before, and only then from there.
        $itinerary = self::itinerarySummary($details, travellerBaggage: false);
        $withBought = collect(self::itinerarySummary($details)['segments'] ?? []);
        $bySector = fn (array $segments) => collect($segments)
            ->mapWithKeys(fn ($s) => [($s['from'] ?? '').'-'.($s['to'] ?? '') => $s['baggage'] ?? []]);
        $fare = $bySector(self::itinerarySummary($booking->flight_segments_payload['fareSource']['response'] ?? [])['segments'] ?? []);
        $previous = $bySector($booking->flight_itinerary['segments'] ?? []);
        foreach ($itinerary['segments'] ?? [] as $i => $seg) {
            $sector = $seg['from'].'-'.$seg['to'];
            if (empty($seg['baggage'])) {
                $itinerary['segments'][$i]['baggage'] = ($fare[$sector] ?? []) ?: ($previous[$sector] ?? []) ?: ($withBought[$i]['baggage'] ?? []);
            }
        }

        // Booking Details has no fare refundability: keep the fare's (Review).
        $refundType = self::itinerarySummary($booking->flight_segments_payload['fareSource']['response'] ?? [])['refundType']
            ?? $booking->flight_itinerary['refundType'] ?? null;
        if ($itinerary && ! isset($itinerary['refundType']) && $refundType !== null) {
            $itinerary['refundType'] = $refundType;
        }

        if ($itinerary && $itinerary !== $booking->flight_itinerary) {
            $booking->update(['flight_itinerary' => $itinerary]);
        }
    }

    /**
     * One passenger's fare by type (ADULT/CHILD/INFANT) for the invoice, as
     * TripJack's own invoice splits it: base fare, YQ (fuel), K3 (airline
     * GST) and other taxes (the rest, TripJack's MF/MFT included), summed
     * over every trip of Review's tripInfos[].totalPriceList[0].fd. Booking
     * Details' travellerInfos[].fd only carries the first trip, so Review it is.
     *
     * `markup` is our ₹ markup for one passenger of that type (per flight,
     * as FlightPricingService::bookingMarkup() counts it), so the invoice
     * can split our charges per passenger.
     *
     * @return array<string, array{base: float, tax: float, k3: float, yq: float, total: float, markup: float}>
     */
    public static function paxFares(array $review): array
    {
        $fares = [];
        foreach ($review['tripInfos'] ?? [] as $trip) {
            $legs = count(\App\Services\TripJack\TripJackFlightClient::itineraryLegs($trip['sI'] ?? []));
            $tripMarkup = FlightPricingService::markupPerPassenger($trip['sI'] ?? []);
            foreach (($trip['totalPriceList'][0]['fd'] ?? []) as $type => $fd) {
                $fc = $fd['fC'] ?? [];
                $taf = $fd['afC']['TAF'] ?? [];
                $base = (float) ($fc['BF'] ?? 0);
                $yq = (float) ($taf['YQ'] ?? 0);
                $k3 = (float) ($taf['AGST'] ?? 0);
                $total = (float) ($fc['TF'] ?? 0);
                $row = $fares[$type] ?? ['base' => 0.0, 'tax' => 0.0, 'k3' => 0.0, 'yq' => 0.0, 'total' => 0.0, 'markup' => 0.0];
                $markup = $type === 'INFANT' ? $legs * \App\Support\FlightSettings::infantMarkup() : $tripMarkup;
                $fares[$type] = [
                    'base' => round($row['base'] + $base, 2),
                    'tax' => round($row['tax'] + $total - $base - $yq - $k3, 2),
                    'k3' => round($row['k3'] + $k3, 2),
                    'yq' => round($row['yq'] + $yq, 2),
                    'total' => round($row['total'] + $total, 2),
                    'markup' => round($row['markup'] + $markup, 2),
                ];
            }
        }

        return $fares;
    }

    /**
     * Segments plus every traveller's ticket numbers, keyed by name, for the
     * admin booking page. Empty when the response has no segments.
     *
     * The airport names, terminals, duration, aircraft, cabin and fare
     * baggage (per pax type, from the trip's totalPriceList fd.*.bI) are
     * for the guest's e-ticket.
     *
     * @return array{segments?: array<int, array{airline: string, airlineCode: string, flightNo: string, from: string, fromCity: string, fromAirport: string, fromTerminal: string, fromCountry: string, to: string, toCity: string, toAirport: string, toTerminal: string, toCountry: string, departs: ?string, arrives: ?string, duration: ?int, aircraft: string, cabin: string, baggage: array<string, array{checkin: ?string, cabin: ?string}>}>, tickets?: array<string, array>}
     */
    public static function itinerarySummary(array $details, bool $travellerBaggage = true): array
    {
        $tripInfos = $details['itemInfos']['AIR']['tripInfos'] ?? $details['tripInfos'] ?? [];

        // Booking Details has no totalPriceList: the airline's baggage (extra
        // baggage bought included) sits on each traveller's fd.bI instead,
        // and that fd only covers the first trip (confirmed on UAT).
        $travellerBaggage = ! $travellerBaggage ? [] : collect(self::airTravellers($details))
            ->filter(fn ($t) => ! empty($t['fd']['bI']) && ! empty($t['pt']))
            ->mapWithKeys(fn ($t) => [strtoupper($t['pt']) => ['checkin' => $t['fd']['bI']['iB'] ?? null, 'cabin' => $t['fd']['bI']['cB'] ?? null]])
            ->all();

        $segments = collect($tripInfos)
            ->flatMap(function ($trip, $tripIdx) use ($travellerBaggage) {
                $fd = ($trip['totalPriceList'][0] ?? [])['fd'] ?? ($trip['totalPriceList'][0] ?? [])['fD'] ?? [];
                $baggage = collect($fd)
                    ->filter(fn ($paxFd) => ! empty($paxFd['bI']))
                    ->map(fn ($paxFd) => ['checkin' => $paxFd['bI']['iB'] ?? null, 'cabin' => $paxFd['bI']['cB'] ?? null])
                    ->all() ?: ($tripIdx === 0 ? $travellerBaggage : []);
                $cabin = (string) ($fd['ADULT']['cc'] ?? '');

                return collect($trip['sI'] ?? [])->map(fn ($seg) => [$seg, $baggage, $cabin]);
            })
            ->map(fn (array $row) => [
                'airline' => (string) ($row[0]['fD']['aI']['name'] ?? ''),
                'airlineCode' => (string) ($row[0]['fD']['aI']['code'] ?? ''),
                'flightNo' => (string) ($row[0]['fD']['fN'] ?? ''),
                'from' => (string) ($row[0]['da']['code'] ?? ''),
                'fromCity' => (string) ($row[0]['da']['city'] ?? ''),
                'fromAirport' => (string) ($row[0]['da']['name'] ?? ''),
                'fromTerminal' => (string) ($row[0]['da']['terminal'] ?? ''),
                'fromCountry' => (string) ($row[0]['da']['country'] ?? ''),
                'to' => (string) ($row[0]['aa']['code'] ?? ''),
                'toCity' => (string) ($row[0]['aa']['city'] ?? ''),
                'toAirport' => (string) ($row[0]['aa']['name'] ?? ''),
                'toTerminal' => (string) ($row[0]['aa']['terminal'] ?? ''),
                'toCountry' => (string) ($row[0]['aa']['country'] ?? ''),
                'departs' => $row[0]['dt'] ?? null,
                'arrives' => $row[0]['at'] ?? null,
                'duration' => isset($row[0]['duration']) ? (int) $row[0]['duration'] : null,
                'aircraft' => (string) ($row[0]['fD']['eT'] ?? ''),
                'cabin' => $row[2],
                'baggage' => $row[1],
            ])
            ->filter(fn (array $seg) => $seg['from'] !== '' && $seg['to'] !== '')
            ->values()
            ->all();

        if (! $segments) {
            return [];
        }

        $tickets = collect(self::airTravellers($details))
            ->mapWithKeys(fn (array $t) => [strtoupper(trim(($t['fN'] ?? '').' '.($t['lN'] ?? ''))) => $t['ticketNumberDetails'] ?? []])
            ->filter()
            ->all();

        // Fare refundability (0 non-refundable, 1 refundable, 2 partial),
        // for My Trips: the least refundable trip's adult fare decides.
        $refundTypes = collect($tripInfos)
            ->map(fn ($trip) => (($trip['totalPriceList'][0] ?? [])['fd'] ?? [])['ADULT']['rT'] ?? null)
            ->filter(fn ($rT) => in_array($rT, [0, 1, 2], true));
        $refundType = $refundTypes->isEmpty() ? null : ($refundTypes->contains(0) ? 0 : ($refundTypes->contains(2) ? 2 : 1));

        return array_filter(['segments' => $segments, 'tickets' => $tickets, 'refundType' => $refundType], fn ($v) => $v !== null);
    }

    /**
     * Refunds the ticket payment of a booking TripJack never ticketed.
     */
    public function refundUnconfirmedBooking(Booking $booking, RazorpayService $razorpay, string $reason): void
    {
        $payment = $this->farePayment($booking);
        if (! $payment) {
            $booking->update(['status' => 'failed_needs_review']);
            Log::channel('tripjack')->critical('flight_unconfirmed_booking_no_payment_to_refund', ['booking_id' => $booking->id, 'reason' => $reason]);

            return;
        }

        $this->refundAndMarkFailed($booking, $payment, $razorpay, $reason);
    }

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
            Log::channel('tripjack')->critical('flight_booking_refunded_after_payment', [
                'booking_id' => $booking->id, 'payment_id' => $payment->id, 'reason' => $reason,
            ]);
        } catch (\Throwable $e) {
            // The money was taken and is still with us — the payment stays
            // captured (not "failed") until staff refund it by hand.
            $payment->update(['refund_reason' => $reason]);
            $booking->update([
                'status' => 'failed_needs_review',
                'manual_refund_due_at' => now(),
                'admin_note' => $booking->adminNoteWith("The ticket could not be issued ({$reason}) and the automatic refund of {$booking->currency} {$payment->amount} also failed ({$e->getMessage()}). Refund the guest in Razorpay, then click \"Record manual refund\"."),
            ]);
            Log::channel('tripjack')->critical('flight_refund_after_booking_failure_errored', [
                'booking_id' => $booking->id, 'payment_id' => $payment->id, 'reason' => $reason, 'refund_error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Re-reads live status from TripJack for the confirmation page, same
     * spirit as BookingController::bookingConfirmation()'s polling but
     * against flight statuses (no ON_HOLD/confirm-book branch in Phase 1).
     *
     * @return array{liveStatus: ?string, stillPolling: bool}
     */
    public function refreshLiveStatus(Booking $booking, int $pollingSince, RazorpayService $razorpay): array
    {
        $liveStatus = null;

        // Doc: Booking Details only after 5 seconds from Book/Confirm-Book —
        // the first page load right after payment skips the lookup.
        $tooSoon = $booking->tripjack_confirm_attempted_at !== null
            && \Illuminate\Support\Carbon::parse($booking->tripjack_confirm_attempted_at)->gt(now()->subSeconds(5));

        if ($booking->tripjack_booking_id && ! $tooSoon) {
            try {
                $client = app(TripJackFlightClient::class);
                $details = $client->bookingDetails($booking->tripjack_booking_id);
                $liveStatus = $details['order']['status'] ?? null;

                $this->applyBookingDetails($booking, $details, $razorpay);
                $booking->refresh();
            } catch (TripJackException $e) {
                Log::channel('tripjack')->warning('flight_booking_details_failed', ['bookingId' => $booking->tripjack_booking_id, 'message' => $e->getMessage()]);
            }
        }

        $stillPolling = ! in_array($booking->status, ['payment_failed', 'refunded', 'failed_needs_review', 'cancelled'], true)
            && $booking->cancellation_requested_at === null
            && ! $this->isTerminal($liveStatus)
            && (now()->timestamp - $pollingSince) < 180;

        return ['liveStatus' => $liveStatus, 'stillPolling' => $stillPolling];
    }

    /**
     * Probes Auto Void eligibility by actually calling Get Amendment Charges
     * with type=VOIDED — confirmed live that this is the only reliable way
     * to know: TripJack rejects it outright for LCC bookings ("Void cannot
     * be raised for LCC booking") and presumably once the airline's void
     * window has closed, so guessing a window client-side would be wrong as
     * often as right. Returns null (silently) on any failure — Void is a
     * bonus option, never a blocker to the guest's normal cancellation.
     */
    public function checkVoidEligibility(Booking $booking): ?array
    {
        $client = app(TripJackFlightClient::class);

        try {
            $response = $client->amendmentCharges($booking->tripjack_booking_id, 'VOIDED', 'Same-day void eligibility check');
        } catch (TripJackException $e) {
            return null;
        }

        return ($response['status']['success'] ?? false) ? $response : null;
    }

    /**
     * Turns the cancel page's choice (entire booking / specific travellers /
     * specific flights) into the amendment `trips` payload, plus how many of
     * each pax type it covers (for the charges quote). Null when a partial
     * scope has nothing valid selected.
     *
     * @return array{trips: array, paxCounts: array<string, int>}|null
     */
    public function cancellationScope(Booking $booking, string $scope, array $legIndexes = [], array $travellerIndexes = []): ?array
    {
        $legs = $booking->flight_legs ?? [];
        $travellers = $booking->flight_segments_payload['travellerInfo'] ?? [];
        $bookingPax = array_filter([
            'ADULT' => (int) $booking->pax_adults,
            'CHILD' => (int) $booking->pax_children,
            'INFANT' => (int) $booking->pax_infants,
        ]);

        if ($scope === 'custom') {
            // The cancel page's TripJack-style picker: ticked flights ×
            // ticked passengers. Everything ticked = the whole booking.
            $legIdx = collect($legIndexes)->map(fn ($i) => (int) $i)->filter(fn ($i) => isset($legs[$i]))->unique()->sort()->values();
            $selectable = collect($travellers)->reject(fn ($t) => $this->isInfant($t))->keys();
            $paxIdx = collect($travellerIndexes)->map(fn ($i) => (int) $i)->filter(fn ($i) => $selectable->contains($i))->unique()->values();
            if ($legIdx->isEmpty() || ($selectable->isNotEmpty() && $paxIdx->isEmpty())) {
                return null;
            }
            $allLegs = $legIdx->count() === count($legs);
            $allPax = $selectable->isEmpty() || $paxIdx->count() === $selectable->count();
            if ($allLegs && $allPax) {
                return ['trips' => [], 'paxCounts' => $bookingPax];
            }
            if ($allPax) {
                return $this->cancellationScope($booking, 'trip', $legIdx->all());
            }
            $byPax = $this->cancellationScope($booking, 'travellers', [], $paxIdx->all());
            if (! $byPax) {
                return null;
            }
            // The traveller scope lists every leg in booking order: keep only the ticked ones.
            $byPax['trips'] = $legIdx->map(fn ($i) => $byPax['trips'][$i] ?? null)->filter()->values()->all();

            return $byPax['trips'] ? $byPax : null;
        }

        if ($scope === 'travellers') {
            // Infants go with their associated adult (confirmed live —
            // see infantPartners()): ignore infants picked on their own,
            // and add each selected adult's infant automatically.
            $partners = $this->infantPartners($travellers);
            $indexes = collect($travellerIndexes)
                ->map(fn ($i) => (int) $i)
                ->filter(fn ($i) => isset($travellers[$i]) && ! $this->isInfant($travellers[$i]))
                ->flatMap(fn ($i) => isset($partners[$i]) ? [$i, $partners[$i]] : [$i])
                ->unique()
                ->sort()
                ->values();

            $selected = $indexes->map(fn ($i) => $travellers[$i]);

            if ($selected->isEmpty() || ! $legs) {
                return null;
            }

            $names = $selected->map(fn ($t) => ['fn' => $t['fN'] ?? '', 'ln' => $t['lN'] ?? ''])->all();

            // Doc: specific-traveller scope still nests inside trips[] —
            // apply the selected travellers across every leg of the
            // booking, i.e. "remove this person from the whole trip".
            return [
                'trips' => collect($legs)->map(fn ($leg) => [
                    'src' => $leg['src'], 'dest' => $leg['dest'], 'departureDate' => $leg['departureDate'],
                    'travellers' => $names,
                ])->all(),
                'paxCounts' => $selected->countBy(fn ($t) => strtoupper($t['pt'] ?? 'ADULT'))->all(),
            ];
        }

        if ($scope === 'trip') {
            $trips = collect($legIndexes)
                ->map(fn ($i) => $legs[(int) $i] ?? null)
                ->filter()
                ->unique(fn ($leg) => $leg['src'].$leg['dest'].$leg['departureDate'])
                ->values()
                ->all();

            return $trips ? ['trips' => $trips, 'paxCounts' => $bookingPax] : null;
        }

        return ['trips' => [], 'paxCounts' => $bookingPax];
    }

    /**
     * Which adult each infant is attached to, by booking order (1st infant
     * → 1st adult, …). Confirmed live against a 2-adult + 1-infant sandbox
     * booking: the infant can't be cancelled alone, its adult can't be
     * cancelled without it ("Infant Associated Adult has to be selected for
     * amendment"), and the other adult can be cancelled on their own.
     *
     * @return array<int, int> adult travellerInfo index => infant index
     */
    public function infantPartners(array $travellers): array
    {
        $adults = collect($travellers)->filter(fn ($t) => strtoupper($t['pt'] ?? 'ADULT') === 'ADULT')->keys()->values();
        $infants = collect($travellers)->filter(fn ($t) => $this->isInfant($t))->keys()->values();

        $pairs = [];
        foreach ($infants as $n => $infantIndex) {
            if (isset($adults[$n])) {
                $pairs[$adults[$n]] = $infantIndex;
            }
        }

        return $pairs;
    }

    protected function isInfant(array $traveller): bool
    {
        return strtoupper($traveller['pt'] ?? '') === 'INFANT';
    }

    /**
     * Live cancellation quote from Get Amendment Charges (type
     * CANCELLATION) for the given scope. Nothing is cancelled. Confirmed
     * live response shape: trips[].amendmentInfo[PaxType] with
     * amendmentCharges / refundAmount / totalFare, which per the doc are
     * per pax of that type — so each is multiplied by the pax count.
     *
     * Converted into the guest's terms with the same RefundPolicy rule
     * finalizeCancellation() refunds with, so the estimate shown matches
     * what is actually refunded. Null when TripJack won't quote.
     *
     * @return array{charges: float, airline_charges: float, service_fee: float, refund: float, currency: string}|null
     */
    public function cancellationQuote(Booking $booking, array $trips, array $paxCounts): ?array
    {
        $cacheKey = 'flight_cancel_quote:'.$booking->id.':'.md5(json_encode([$trips, $paxCounts]));

        $airline = Cache::remember($cacheKey, now()->addMinutes(3), function () use ($booking, $trips, $paxCounts) {
            try {
                $response = app(TripJackFlightClient::class)
                    ->amendmentCharges($booking->tripjack_booking_id, 'CANCELLATION', 'Cancellation charge quote for guest', $trips);
            } catch (TripJackException $e) {
                Log::channel('tripjack')->warning('flight_cancel_quote_failed', ['booking_id' => $booking->id, 'message' => $e->getMessage()]);

                return false;
            }

            if (! ($response['status']['success'] ?? false) || empty($response['trips'])) {
                return false;
            }

            // Logged in full (no guest details in it) so the airline vs
            // TripJack split (ACF/CCF) can be shown once a live quote shows
            // where TripJack puts it — the general log keeps only keys.
            Log::channel('tripjack')->info('flight_cancel_quote_amendment_info', [
                'booking_id' => $booking->id,
                'amendmentInfo' => array_map(fn ($t) => $t['amendmentInfo'] ?? null, $response['trips']),
            ]);

            $charges = 0.0;
            $refund = 0.0;
            $fare = 0.0;
            foreach ($response['trips'] as $trip) {
                foreach (($trip['amendmentInfo'] ?? []) as $paxType => $info) {
                    $count = max(1, (int) ($paxCounts[strtoupper($paxType)] ?? 1));
                    $charges += (float) ($info['amendmentCharges'] ?? 0) * $count;
                    $refund += (float) ($info['refundAmount'] ?? 0) * $count;
                    $fare += (float) ($info['totalFare'] ?? 0) * $count;
                }
            }

            return ['charges' => $charges, 'refund' => $refund, 'fare' => $fare];
        });

        $supplierTotal = (float) $booking->tripjack_total_price + $booking->reissueSupplierCost();
        if (! $airline || $supplierTotal <= 0) {
            return null;
        }

        // RefundPolicy::flightCancellation(), exactly as finalizeCancellation()
        // refunds it: TripJack's refund + our markup back, less the payment
        // charge and ₹118 per passenger.
        $share = $this->cancellationShare($booking, $trips, $paxCounts, (float) ($airline['fare'] ?? 0));
        $supplierPart = $trips === [] ? $supplierTotal : (((float) ($airline['fare'] ?? 0)) > 0 ? min($supplierTotal, (float) $airline['fare']) : $supplierTotal * $share);
        $terms = $this->flightRefundTerms($booking, $supplierPart, (float) $airline['refund'], $share, (int) array_sum($paxCounts));

        return [
            'refund' => $terms['refund'],
            // Shown to the guest as "Other taxes": the airline's charges and
            // the online payment charge, neither of which comes back.
            'airline_charges' => $terms['airline_charges'],
            'gateway' => $terms['gateway'],
            'other_taxes' => round($terms['airline_charges'] + $terms['gateway'], 2),
            'cancellation_fee' => $terms['fee'],
            'fee_label' => $terms['free'] ? 'Portal fee' : 'Cancellation fee',
            'charges' => round($terms['airline_charges'] + $terms['gateway'] + $terms['fee'], 2),
            'currency' => $booking->currency ?? 'INR',
        ];
    }

    /**
     * What part of the booking a cancellation covers, 0–1: all of it for
     * the whole booking; else TripJack's fare for that part over the
     * booking's, or (without it) the selected travellers' fares, or the
     * share of flights.
     */
    public function cancellationShare(Booking $booking, array $trips, array $paxCounts, float $supplierFare = 0.0): float
    {
        if ($trips === []) {
            return 1.0;
        }
        $supplierTotal = (float) $booking->tripjack_total_price + $booking->reissueSupplierCost();
        if ($supplierFare > 0 && $supplierTotal > 0) {
            return min(1.0, $supplierFare / $supplierTotal);
        }
        $fares = $booking->flight_segments_payload['paxFares'] ?? [];
        if (! empty($trips[0]['travellers']) && $fares) {
            $allPax = array_filter(['ADULT' => (int) $booking->pax_adults, 'CHILD' => (int) $booking->pax_children, 'INFANT' => (int) $booking->pax_infants]);
            $value = fn (array $counts) => array_sum(array_map(fn ($type, $n) => $n * (float) ($fares[$type]['total'] ?? 0), array_keys($counts), $counts));
            $all = $value($allPax);

            return $all > 0 ? min(1.0, $value($paxCounts) / $all) : 1.0;
        }
        $legs = count($booking->flight_legs ?? []);

        return $legs > 0 ? min(1.0, count($trips) / $legs) : 1.0;
    }

    /**
     * RefundPolicy::flightCancellation() for this booking: its markup (with
     * GST) and online payment charge, scaled to the part being cancelled.
     *
     * @return array{refund: float, airline_charges: float, gateway: float, fee: float, free: bool}
     */
    public function flightRefundTerms(Booking $booking, float $supplierPart, float $supplierRefund, float $share, int $passengers): array
    {
        $payments = $booking->payments()
            ->whereIn('purpose', ['booking', 'flight_confirm_book', 'flight_reissue'])
            ->whereIn('status', ['captured', 'partially_refunded'])
            ->get();
        $paid = $payments->isNotEmpty() ? (float) $payments->sum('amount') : (float) $booking->total_amount;
        $stillRefundable = max(0, round($paid - (float) $payments->sum('refund_amount'), 2));
        $markup = (float) $booking->margin_amount + (float) $booking->gst_on_margin;

        return RefundPolicy::flightCancellation(
            $supplierPart,
            $supplierRefund,
            round($markup * $share, 2),
            round((float) $booking->razorpay_recovery * $share, 2),
            $passengers,
            $stillRefundable,
        );
    }

    /** Passengers on the booking, infants included. */
    public static function bookingPassengers(Booking $booking): int
    {
        return (int) $booking->pax_adults + (int) $booking->pax_children + (int) $booking->pax_infants;
    }

    /**
     * Cancellation / Auto Void — full booking by default, or scoped via
     * $trips (src/dest/departureDate, optionally with nested travellers[]
     * fn/ln) for a partial cancellation. Submits the amendment and hands off
     * the async poll (TripJack's own doc: "if REQUESTED, poll 4-5x with
     * 10-second intervals") to a queued job rather than blocking this
     * request on it.
     *
     * Only a FULL-booking cancellation claims cancellation_requested_at —
     * that flag drives the confirmation page's "Cancellation In Progress"
     * full-page state, which would be wrong to show while other travellers/
     * legs on the same booking are still flying.
     *
     * @param  array<int, array{src?: string, dest?: string, departureDate?: string, travellers?: array}>  $trips
     * @return array{success: bool, message: ?string}
     */
    public function submitCancellation(Booking $booking, array $trips = [], string $type = 'CANCELLATION', ?string $remarks = null, ?array $paxCounts = null): array
    {
        $isFullBooking = empty($trips);
        // For the refund (RefundPolicy::flightCancellation()): passengers
        // cancelled and the share of the booking, from the same live quote
        // the guest just saw when it's still cached.
        $paxCounts ??= array_filter(['ADULT' => (int) $booking->pax_adults, 'CHILD' => (int) $booking->pax_children, 'INFANT' => (int) $booking->pax_infants]);
        $quoted = $isFullBooking ? null : Cache::get('flight_cancel_quote:'.$booking->id.':'.md5(json_encode([$trips, $paxCounts])));
        $share = $this->cancellationShare($booking, $trips, $paxCounts, is_array($quoted) ? (float) ($quoted['fare'] ?? 0) : 0.0);
        $passengers = (int) array_sum($paxCounts);
        $remarks ??= $type === 'VOIDED' ? 'Same-day void requested by guest via TYTLUXE website.' : 'Cancelled by guest via TYTLUXE website.';

        // Only block on a definite non-SUCCESS answer — if the lookup itself
        // fails, TripJack's own amendment validation still applies.
        $liveStatus = $this->liveOrderStatus($booking);
        if ($liveStatus !== null && $liveStatus !== 'SUCCESS') {
            return ['success' => false, 'message' => self::NOT_TICKETED_YET_MESSAGE];
        }

        if ($isFullBooking) {
            $claimed = DB::transaction(function () use ($booking) {
                $fresh = Booking::whereKey($booking->id)->lockForUpdate()->first();
                if ($fresh->cancellation_requested_at !== null) {
                    return false;
                }
                $fresh->update(['cancellation_requested_at' => now()]);

                return true;
            });

            if (! $claimed) {
                return ['success' => false, 'message' => null];
            }

            $booking->refresh();
        }

        // A partial scope doesn't claim cancellation_requested_at (other
        // travellers/legs stay live), so guard it with an atomic claim on
        // this exact scope instead — a double-click or resubmit can't raise
        // a second amendment while the first is still being polled (~72s).
        $partialClaimKey = $isFullBooking ? null : 'flight_partial_cancel:'.$booking->id.':'.md5(json_encode([$type, $trips]));
        if ($partialClaimKey && ! Cache::add($partialClaimKey, true, now()->addMinutes(3))) {
            return ['success' => false, 'message' => 'This cancellation is already being processed. Please check your booking page in a minute.'];
        }

        $client = app(TripJackFlightClient::class);

        try {
            $response = $client->submitAmendment($booking->tripjack_booking_id, $remarks, $type, $trips);
        } catch (TripJackException $e) {
            // Timed out / 5xx: the amendment may have been raised without us
            // getting its amendmentId — so nothing would poll or refund it.
            // Keep the claim (a resubmit would only hit "already raised") and
            // flag it for a manual check.
            if (self::isUncertainOutcome($e)) {
                $booking->update(['admin_note' => trim(($booking->admin_note ? $booking->admin_note.' ' : '')
                    ."Flight {$type} request got no answer from TripJack — check whether the amendment was raised, then finalise/refund manually.")]);
                Log::channel('tripjack')->critical('flight_amendment_submit_outcome_unknown', ['booking_id' => $booking->id, 'type' => $type, 'trips' => $trips, 'message' => $e->getMessage()]);

                return ['success' => false, 'message' => 'We\'ve sent your request to the airline but haven\'t had a reply yet. Our team is checking it and will update you — please don\'t submit it again.'];
            }

            $errorCode = $e instanceof TripJackApiException ? $e->errorCode : null;
            $described = TripJackFlightErrorCatalog::describe($errorCode, 'We couldn\'t process this request right now. Please try again.');
            $this->logFailure($described['logLevel'], 'flight_cancel_failed', ['booking_id' => $booking->id, 'type' => $type, 'errorCode' => $errorCode, 'message' => $e->getMessage()]);
            if ($isFullBooking) {
                $booking->update(['cancellation_requested_at' => null]);
            } else {
                Cache::forget($partialClaimKey);
            }

            return ['success' => false, 'message' => $described['message']];
        }

        if (! ($response['status']['success'] ?? false) || empty($response['amendmentId'])) {
            $errorCode = TripJackFlightErrorCatalog::codeFromResponse($response);
            $described = TripJackFlightErrorCatalog::describe($errorCode, 'This request could not be processed.');
            $this->logFailure($described['logLevel'], 'flight_cancel_unsuccessful', ['booking_id' => $booking->id, 'type' => $type, 'errorCode' => $errorCode, 'response' => $response]);
            if ($isFullBooking) {
                $booking->update(['cancellation_requested_at' => null]);
            } else {
                Cache::forget($partialClaimKey);
            }

            return ['success' => false, 'message' => $described['message']];
        }

        // Status stays 'confirmed' for a full-booking cancellation too — same
        // convention the hotel flow uses — cancellation_requested_at
        // (already set above) is what signals "cancellation in progress" to
        // the confirmation page; there's no separate enum value for it
        // (bookings.status is a real MySQL enum, not a free string, and this
        // state is transient/self-resolving). A partial/void amendment never
        // touches booking.status at all until finalizeCancellation() below.

        // 12s initial delay: submit-amendment needs a moment before its own
        // status is even meaningfully "REQUESTED" — mirrors the doc's
        // 10-second poll interval, offset slightly so the first poll isn't
        // wasted.
        // Kept so staff can check it from the booking page and quote it to TripJack.
        if ($isFullBooking) {
            $booking->update(['flight_cancel_amendment_id' => (string) $response['amendmentId']]);
        }

        PollFlightAmendmentJob::dispatch($booking->id, $response['amendmentId'], attempt: 1, isFullBooking: $isFullBooking, type: $type, share: $share, passengers: $passengers)
            ->delay(now()->addSeconds(12));

        return ['success' => true, 'message' => null];
    }

    /**
     * TripJack's Auto Full Refund remarks checklist (doc, "Remarks
     * Checklist") — these exact strings trigger their automated refund
     * processing; "Refund under DGCA policy" drives the DGCA automation.
     */
    public const FULL_REFUND_REMARKS = [
        'Flight Cancelled by Airline',
        'Airline rescheduled flight, revised timings are not suitable',
        'Already cancelled by directly contacting airline customer support team',
        'Airline confirmed, refund is already processed',
        'Refund under DGCA policy',
        'Personal loss or bereavement',
        'Passenger is medically unfit for travel',
        'Refund under empowerment policy',
    ];

    /**
     * Full Refund (staff-triggered, Filament admin only — see
     * BookingsTable's "TripJack Full Refund" action) — always full-booking
     * scope, using TripJack's FULL_REFUND amendment type and one of their
     * documented remarks-checklist strings (e.g. the exact string "Refund
     * under DGCA policy" to trigger their DGCA automation).
     *
     * @return array{success: bool, message: ?string}
     */
    public function submitFullRefund(Booking $booking, string $remarks): array
    {
        return $this->submitCancellation($booking, trips: [], type: 'FULL_REFUND', remarks: $remarks);
    }

    /**
     * Called by PollFlightAmendmentJob once amendment-details resolves to a
     * terminal state. Auto-refunds only when TripJack's own refundableAmount
     * unambiguously covers the full payment — same "don't guess the split"
     * principle as the hotel flow's finalizeCancellation(). For a partial
     * (scoped) amendment, the booking's own status is never touched — only
     * flight_partial_amendments gets a new record — since other travellers/
     * legs on the same booking are still active.
     */
    public function finalizeCancellation(Booking $booking, array $amendmentDetails, bool $isFullBooking = true, string $type = 'CANCELLATION', ?float $share = null, ?int $passengers = null): void
    {
        $status = $amendmentDetails['amendmentStatus'] ?? null;
        $razorpay = app(RazorpayService::class);

        if ($status === 'REJECTED') {
            if ($isFullBooking) {
                $booking->update([
                    'status' => 'confirmed', // cancellation didn't go through — booking is still live
                    'cancellation_requested_at' => null,
                    'admin_note' => $booking->adminNoteWith('Flight amendment was rejected by the airline/TripJack. Needs manual review if the guest still wants to proceed.'),
                ]);
            } else {
                $this->appendPartialAmendment($booking, $amendmentDetails, $type, 'REJECTED', 0);
            }
            Log::channel('tripjack')->warning('flight_cancellation_rejected', ['booking_id' => $booking->id, 'isFullBooking' => $isFullBooking, 'amendmentDetails' => $amendmentDetails]);

            return;
        }

        if ($status !== 'SUCCESS') {
            return; // still REQUESTED/PENDING — job will poll again
        }

        $refundableAmount = (float) ($amendmentDetails['refundableAmount'] ?? 0);

        // Everything the guest paid for the flight itself, newest first: a
        // reschedule payment (taken at TripJack's own price) before the
        // original fare payment. Razorpay refunds each payment separately.
        $payments = $booking->payments()
            ->whereIn('purpose', ['booking', 'flight_confirm_book', 'flight_reissue'])
            ->whereIn('status', ['captured', 'partially_refunded'])
            ->where('amount', '>', 0)
            ->orderByDesc('id')
            ->get();
        $remaining = round((float) $payments->sum(fn (Payment $p) => (float) $p->amount - (float) ($p->refund_amount ?? 0)), 2);
        // Plus (or, for a much cheaper new flight, less) what reschedules
        // cost at TripJack's own price.
        $supplierCost = (float) $booking->tripjack_total_price + $booking->reissueSupplierCost();

        // An airline-caused Full Refund (flight cancelled, DGCA, …) gives back
        // everything paid. A guest cancellation follows
        // RefundPolicy::flightCancellation() (founder, 2026-12-15): TripJack's
        // refund + our markup back, less the online payment charge and ₹118
        // per passenger (also on a free cancellation, as a portal fee).
        // Older bookings' management fee (₹100 + GST) is never refunded.
        $passengers ??= self::bookingPassengers($booking);
        $refundToGuest = match (true) {
            $type === 'FULL_REFUND' && $isFullBooking => max(0, round($remaining - ($booking->nonRefundableFee() ?? 0), 2)),
            // A partial cancellation queued before 2026-12-15 has no share:
            // it keeps the old rule (TripJack's refund as is).
            ! $isFullBooking && $share === null => round(min($remaining, $refundableAmount), 2),
            default => min($remaining, $this->flightRefundTerms($booking, round($supplierCost * ($share = $isFullBooking ? 1.0 : $share), 2), $refundableAmount, $share, $passengers)['refund']),
        };

        if ($refundToGuest > 0) {
            $refunded = 0.0;
            try {
                foreach ($payments as $payment) {
                    $take = round(min($refundToGuest - $refunded, (float) $payment->amount - (float) ($payment->refund_amount ?? 0)), 2);
                    if ($take <= 0) {
                        continue;
                    }
                    $razorpay->refund($payment->razorpay_payment_id, $take);
                    $newTotalRefunded = round((float) ($payment->refund_amount ?? 0) + $take, 2);
                    $payment->update([
                        'status' => $newTotalRefunded >= (float) $payment->amount - 0.01 ? 'refunded' : 'partially_refunded',
                        'refund_amount' => $newTotalRefunded,
                        'refund_reason' => $isFullBooking ? 'Flight cancellation refund.' : "Partial flight amendment refund ({$type}).",
                    ]);
                    $refunded = round($refunded + $take, 2);
                }

                if ($isFullBooking) {
                    $booking->update(['status' => 'cancelled', 'cancellation_reason' => "Cancelled. Refunded {$booking->currency} {$refunded} automatically."]);
                } else {
                    $this->appendPartialAmendment($booking, $amendmentDetails, $type, 'SUCCESS', $refunded);
                }
                Log::channel('tripjack')->info('flight_amendment_refunded', ['booking_id' => $booking->id, 'isFullBooking' => $isFullBooking, 'refund' => $refunded, 'tripjackRefund' => $refundableAmount, 'share' => $share, 'passengers' => $passengers]);

                return;
            } catch (\Throwable $e) {
                Log::channel('tripjack')->critical('flight_cancellation_refund_failed', ['booking_id' => $booking->id, 'refunded_before_error' => $refunded, 'error' => $e->getMessage()]);
                $owed = round($refundToGuest - $refunded, 2);
                $note = "Flight cancelled — the automatic refund of {$booking->currency} {$refundToGuest} failed after {$booking->currency} {$refunded} ({$e->getMessage()}). Refund the remaining {$booking->currency} {$owed} in Razorpay, then click \"Record manual refund\".";
                if ($isFullBooking) {
                    $booking->update([
                        'status' => 'cancelled',
                        'cancellation_reason' => 'Cancelled — refund failed automatically and needs manual processing: '.$e->getMessage(),
                        'manual_refund_due_at' => now(),
                        'admin_note' => $booking->adminNoteWith($note),
                    ]);
                } else {
                    $this->appendPartialAmendment($booking, $amendmentDetails, $type, 'SUCCESS_REFUND_FAILED', $refunded);
                    $booking->update(['manual_refund_due_at' => now(), 'admin_note' => $booking->adminNoteWith($note)]);
                }

                return;
            }
        }

        if ($isFullBooking) {
            $booking->update([
                'status' => 'cancelled',
                'cancellation_reason' => $refundableAmount > 0
                    ? 'Cancelled. No automatic refund applied — needs manual review.'
                    : 'Cancelled. TripJack reported no refundable amount — no refund due.',
            ]);
        } else {
            $this->appendPartialAmendment($booking, $amendmentDetails, $type, 'SUCCESS_NO_REFUND', 0);
        }
        Log::channel('tripjack')->warning('flight_amendment_needs_manual_refund', ['booking_id' => $booking->id, 'isFullBooking' => $isFullBooking, 'amendmentDetails' => $amendmentDetails]);
    }

    /**
     * The payment that bought the ticket itself (Instant Book, or Confirm-
     * Book after a Hold) — never an extras or reschedule payment, which are
     * separate Payment rows on the same booking. Includes partially_refunded
     * so a second partial cancellation still refunds against it.
     */
    public function farePayment(Booking $booking): ?Payment
    {
        return $booking->payments()
            ->whereIn('purpose', ['booking', 'flight_confirm_book'])
            ->whereIn('status', ['captured', 'partially_refunded'])
            ->latest()
            ->first();
    }

    protected function appendPartialAmendment(Booking $booking, array $amendmentDetails, string $type, string $outcome, float $refundAmount): void
    {
        $records = $booking->flight_partial_amendments ?? [];
        $records[] = [
            'type' => $type,
            'outcome' => $outcome,
            'refundAmount' => $refundAmount,
            'trips' => $amendmentDetails['trips'] ?? null,
            'remarks' => $amendmentDetails['remarks'] ?? null,
            'resolvedAt' => now()->toISOString(),
        ];
        $booking->update(['flight_partial_amendments' => $records]);
    }

    protected function logFailure(string $logLevel, string $event, array $context): void
    {
        $logger = Log::channel('tripjack');
        match ($logLevel) {
            'critical' => $logger->critical($event, $context),
            'error' => $logger->error($event, $context),
            'info' => $logger->info($event, $context),
            default => $logger->warning($event, $context),
        };
    }

    /**
     * Add-on (SSR) types offered at booking time, mapped to their Book API
     * field. Only types confirmed live end-to-end are listed — any other
     * ssrInfo type TripJack returns is not offered, so a guest can never pay
     * for something Book would then reject. FASTFORWARD's field is NOT the
     * doc's ssrExtraServiceInfos (confirmed live: that 400s with a generic
     * "bad data" error; ssrFastForwardInfos books SUCCESS).
     */
    public const ADDON_BOOK_FIELDS = [
        'BAGGAGE' => 'ssrBaggageInfos',
        'MEAL' => 'ssrMealInfos',
        'FASTFORWARD' => 'ssrFastForwardInfos',
    ];

    /**
     * TYTLUXE's price for the reviewed fare, recalculated from Review's
     * freshly re-validated TF (never a figure from the Search step).
     * Confirmed: the total fare lives at totalPriceInfo.totalFareDetail.fC.
     */
    /**
     * The ₹ markup fixed when the guest picked the fare. A draft started
     * before the switch to ₹ markups (still holding a % "marginRate") is
     * priced at today's ₹ amounts for its flights and passengers.
     */
    public static function draftMarkup(array $draft): float
    {
        return (float) ($draft['markup'] ?? FlightPricingService::bookingMarkup(
            $draft['response']['tripInfos'] ?? [],
            (int) ($draft['context']['adults'] ?? 1),
            (int) ($draft['context']['children'] ?? 0),
            (int) ($draft['context']['infants'] ?? 0),
        ));
    }

    /**
     * Bookable add-ons per trip/segment, read from Review's segment ssrInfo
     * (the server-side source of truth for their prices). Confirmed live:
     * baggage is per journey — only a trip's first segment carries prices,
     * and sending it keyed to that segment applies it to the whole trip —
     * so baggage is offered on each trip's first segment only.
     *
     * @return array<int, array{label: string, seatMandatory: bool, segments: array<int, array{id: string, label: string, options: array<string, array<string, array{desc: string, amount: float}>>}>}>
     */
    public function addonOptions(array $response): array
    {
        $trips = [];
        foreach ($response['tripInfos'] ?? [] as $trip) {
            $segs = $trip['sI'] ?? [];
            if (! $segs) {
                continue;
            }
            $segments = [];
            foreach ($segs as $idx => $seg) {
                $options = [];
                foreach (array_keys(self::ADDON_BOOK_FIELDS) as $type) {
                    if ($type === 'BAGGAGE' && $idx > 0) {
                        continue;
                    }
                    foreach ($seg['ssrInfo'][$type] ?? [] as $item) {
                        if (empty($item['code'])) {
                            continue;
                        }
                        $options[$type][$item['code']] = [
                            'desc' => $item['desc'] ?? $item['code'],
                            'amount' => round((float) ($item['amount'] ?? 0), 2),
                        ];
                    }
                }
                $segments[] = [
                    'id' => (string) $seg['id'],
                    'label' => ($seg['da']['code'] ?? '').' → '.($seg['aa']['code'] ?? ''),
                    'sector' => ($seg['da']['code'] ?? '').'-'.($seg['aa']['code'] ?? ''),
                    'options' => $options,
                ];
            }
            $trips[] = [
                'label' => ($segs[0]['da']['code'] ?? '').' → '.(end($segs)['aa']['code'] ?? ''),
                // Confirmed live: trip-level `ism` is set on fares whose Book
                // 400s with "Seat Selection is Mandatory" when no seat is sent.
                'seatMandatory' => (bool) ($trip['ism'] ?? false),
                'segments' => $segments,
            ];
        }

        return $trips;
    }

    /**
     * "Add this to My Travellers List" — saves ticked travellers to the
     * guest's profile, skipping anyone already saved under the same name.
     */
    public function saveTicketedTravellers(\App\Models\User $user, array $travellers, ?string $airlineCode): void
    {
        $existing = $user->savedTravellers()->get()
            ->map(fn ($t) => strtolower(trim($t->first_name.' '.$t->last_name)))
            ->all();

        foreach ($travellers as $t) {
            $name = strtolower(trim($t['first_name'].' '.$t['last_name']));
            if (empty($t['save'])) {
                continue;
            }
            if (in_array($name, $existing, true)) {
                // Already saved: only fill in a title saved before titles were kept.
                $user->savedTravellers()->whereNull('title')
                    ->where('first_name', $t['first_name'])->where('last_name', $t['last_name'])
                    ->update(['title' => $t['title']]);

                continue;
            }
            $user->savedTravellers()->create([
                'first_name' => $t['first_name'],
                'last_name' => $t['last_name'],
                'title' => $t['title'],
                'gender' => in_array($t['title'], ['Mr', 'Master'], true) ? 'Male' : 'Female',
                'dob' => $t['dob'] ?? null,
                'passport_number' => $t['passport_number'] ?? null,
                'passport_expiry' => $t['passport_expiry'] ?? null,
                'frequent_flyer_airline' => ! empty($t['frequent_flyer']) ? $airlineCode : null,
                'frequent_flyer_number' => $t['frequent_flyer'] ?? null,
            ]);
            $existing[] = $name;
        }
    }

    /**
     * Book's travellerInfo for the guest's passengers, with every seat, bag,
     * meal and fast-forward they picked priced from TripJack's own data
     * (never the browser's): seats from a fresh seat map, the rest from
     * Review's ssrInfo. TripJack's Book requires paymentInfos.amount to equal
     * TF + exactly these add-ons, so addonsTotal feeds the booking's price.
     *
     * @param  array<int, array>  $travellers  the validated form travellers
     * @return array{travellerInfo: array, addonsTotal: float, addonLines: array, addonTotals: array, addonItems: array<int, array{fN: string, lN: string, sector: string, kind: string, label: string, amount: float}>, errors: array<int, string>}
     */
    public function travellersForBook(TripJackFlightClient $client, array $draft, array $travellers, bool $panRequired, ?string $primaryAirlineCode): array
    {
        $response = $draft['response'];
        $context = $draft['context'];
        $conditions = $response['conditions'] ?? [];
        $addonTrips = $this->addonOptions($response);

        // Never trust a client-submitted add-on price. Seat prices come from
        // a fresh seat map; baggage/meal/fast-forward prices from Review's
        // ssrInfo in the server-side draft. TripJack's Book strictly
        // requires paymentInfos.amount to equal TF + every selected add-on
        // (confirmed live — a mismatch 400s), and that amount is read from
        // the pricing breakdown below.
        $seatAmounts = []; // [segmentId][code] => amount, bookable seats only
        $wantsSeats = collect($travellers)->contains(fn ($t) => array_filter($t['seats'] ?? []) !== []);
        $needsSeats = collect($addonTrips)->contains('seatMandatory', true);
        // Doc (Seat Map): "Only call this when conditions.isa = true".
        if (($conditions['isa'] ?? false) && ($wantsSeats || $needsSeats)) {
            try {
                foreach ($client->seatMap($draft['bookingId'])['tripSeatMap']['tripSeat'] ?? [] as $segId => $map) {
                    foreach ($map['sInfo'] ?? [] as $s) {
                        if (! ($s['isBooked'] ?? false) && ! empty($s['code'])) {
                            $seatAmounts[(string) $segId][$s['code']] = round((float) ($s['amount'] ?? 0), 2);
                        }
                    }
                }
            } catch (TripJackException $e) {
                Log::channel('tripjack')->warning('flight_seat_revalidate_failed', ['bookingId' => $draft['bookingId'], 'message' => $e->getMessage()]);
            }
        }

        $addonErrors = [];
        $usedSeats = [];
        $addonsTotal = 0.0;
        $travellerInfo = [];
        $addonLines = []; // [travellerIdx]['seats'|'extras'][] = "DEL → BOM: 12A" — for the Step 3 table
        $addonTotals = []; // [seats|baggage|meals|fastforward] => {amount, count} — Step 3's fare summary breakdown
        $addonItems = []; // one entry per add-on, saved on the booking for the e-ticket and invoice
        foreach ($travellers as $i => $t) {
            $pt = $i < $context['adults'] ? 'ADULT' : ($i < $context['adults'] + $context['children'] ? 'CHILD' : 'INFANT');
            $paxLabel = ucfirst(strtolower($pt)).' '.($i + 1);
            $ssr = [];

            // Infants sit on an adult's lap — no seat or add-ons of their own.
            if ($pt !== 'INFANT') {
                foreach ($addonTrips as $trip) {
                    foreach ($trip['segments'] as $seg) {
                        $segId = $seg['id'];

                        $seatCode = $t['seats'][$segId] ?? null;
                        if ($seatCode) {
                            if (! isset($seatAmounts[$segId][$seatCode]) || in_array($seatCode, $usedSeats[$segId] ?? [], true)) {
                                $addonErrors[] = "Seat {$seatCode} on {$seg['label']} is no longer available for {$paxLabel}. Please choose another seat.";
                            } else {
                                $usedSeats[$segId][] = $seatCode;
                                $addonsTotal += $seatAmounts[$segId][$seatCode];
                                $ssr['ssrSeatInfos'][] = ['key' => $segId, 'code' => $seatCode];
                                $addonLines[$i]['seats'][] = "{$seg['label']}: {$seatCode}";
                                $addonTotals['seats']['amount'] = ($addonTotals['seats']['amount'] ?? 0) + $seatAmounts[$segId][$seatCode];
                                $addonTotals['seats']['count'] = ($addonTotals['seats']['count'] ?? 0) + 1;
                                $addonItems[] = ['fN' => $t['first_name'], 'lN' => $t['last_name'], 'sector' => $seg['sector'] ?? '', 'kind' => 'seat', 'label' => $seatCode, 'amount' => $seatAmounts[$segId][$seatCode]];
                            }
                        } elseif ($trip['seatMandatory']) {
                            $addonErrors[] = "Please select a seat on {$seg['label']} for {$paxLabel} — the airline requires seat selection for this fare.";
                        }

                        foreach (['baggage' => 'BAGGAGE', 'meals' => 'MEAL', 'fastforward' => 'FASTFORWARD'] as $input => $type) {
                            $code = $t[$input][$segId] ?? null;
                            if (! $code) {
                                continue;
                            }
                            $option = $seg['options'][$type][$code] ?? null;
                            if (! $option) {
                                $addonErrors[] = "The selected add-on on {$seg['label']} for {$paxLabel} is no longer available. Please choose again.";

                                continue;
                            }
                            $addonsTotal += $option['amount'];
                            $ssr[self::ADDON_BOOK_FIELDS[$type]][] = ['key' => $segId, 'code' => $code];
                            $addonLines[$i]['extras'][] = "{$seg['label']}: {$option['desc']}";
                            $addonTotals[$input]['amount'] = ($addonTotals[$input]['amount'] ?? 0) + $option['amount'];
                            $addonTotals[$input]['count'] = ($addonTotals[$input]['count'] ?? 0) + 1;
                            $addonItems[] = ['fN' => $t['first_name'], 'lN' => $t['last_name'], 'sector' => $seg['sector'] ?? '', 'kind' => ['meals' => 'meal'][$input] ?? $input, 'label' => $option['desc'], 'amount' => $option['amount']];
                        }
                    }
                }
            }

            $travellerInfo[] = array_filter([
                'ti' => $t['title'] === 'Miss' ? 'Ms' : $t['title'],
                'pt' => $pt,
                'fN' => $t['first_name'],
                'lN' => $t['last_name'],
                'dob' => $t['dob'] ?? null,
                'pNum' => $t['passport_number'] ?? null,
                'eD' => $t['passport_expiry'] ?? null,
                'pNat' => ! empty($t['passport_nationality']) ? strtoupper($t['passport_nationality']) : null,
                'pid' => $t['passport_issue_date'] ?? null,
                'di' => ! empty($t['document_id']) ? strtoupper($t['document_id']) : null,
                'pan' => $panRequired && ! empty($t['pan']) ? strtoupper($t['pan']) : null,
                'ff' => ($primaryAirlineCode && ! empty($t['frequent_flyer'])) ? [$primaryAirlineCode => $t['frequent_flyer']] : null,
            ], fn ($v) => $v !== null) + $ssr;
        }


        return [
            'travellerInfo' => $travellerInfo,
            'addonsTotal' => $addonsTotal,
            'addonLines' => $addonLines,
            'addonTotals' => $addonTotals,
            'addonItems' => $addonItems,
            'errors' => $addonErrors,
        ];
    }

    /**
     * The flight booking, waiting for payment: priced with the markup fixed
     * when the guest picked the fare, add-ons included (TripJack's Book
     * amount must equal TF + add-ons exactly), with everything Book needs
     * after payment stored on the row — it may run from Razorpay's webhook,
     * with no session.
     *
     * @throws \Illuminate\Database\QueryException 23000 when a racing double
     *         submit already created the booking for this review (unique
     *         tripjack_hold_id); the caller sends the guest to it
     */
    public function createPendingBooking(\App\Models\User $user, array $draft, array $validated, string $contactPhone, array $travellerInfo, ?array $contactInfo, ?array $gstInfo, bool $gstMandatory, float $addonsTotal, array $addonItems = []): Booking
    {
        $response = $draft['response'];
        $context = $draft['context'];
        // The reviewed total fare (totalPriceInfo.totalFareDetail.fC).
        $fc = $response['totalPriceInfo']['totalFareDetail']['fC'] ?? null;
        $afcTaf = $response['totalPriceInfo']['totalFareDetail']['afC']['TAF'] ?? [];
        $totalFare = (float) ($fc['TF'] ?? 0);

        // Add-ons fold into the same formula as the airfare (no markup of
        // their own — the ₹ markup is per passenger, per flight; the
        // Passenger Details page mirrors this exactly for its live total)
        // and, critically, into tripjack_total_price — Book's amount must
        // equal TF + add-ons exactly (confirmed live), and that amount is
        // read straight from this breakdown by
        // FlightBookingService::confirmAfterPayment().
        $breakdown = FlightPricingService::price($totalFare + $addonsTotal, self::draftMarkup($draft));
        $customerPrice = $breakdown['customer_price'];

        $leadGuestName = trim(($validated['travellers'][0]['first_name'] ?? '').' '.($validated['travellers'][0]['last_name'] ?? ''));

        // Persisted so the Cancellation Amendment API can later scope a
        // partial cancellation to a specific trip via src/dest/departureDate
        // (confirmed live: departureDate as plain YYYY-MM-DD) — flight_route
        // is just a display string and can't be reliably parsed back.
        if ($context['tripType'] === 'multi') {
            $legs = $context['legs'] ?? [];
            $flightLegs = collect($legs)->map(fn ($leg) => ['src' => $leg['from'], 'dest' => $leg['to'], 'departureDate' => $leg['date']])->all();
            $route = collect($legs)->pluck('from')->push(end($legs)['to'] ?? '')->implode('-');
            $firstDepartDate = $legs[0]['date'] ?? $context['departDate'];
            $lastDepartDate = end($legs)['date'] ?? $context['departDate'];
        } else {
            $flightLegs = [['src' => $context['from'], 'dest' => $context['to'], 'departureDate' => $context['departDate']]];
            if ($context['tripType'] === 'return') {
                $flightLegs[] = ['src' => $context['to'], 'dest' => $context['from'], 'departureDate' => $context['returnDate']];
            }
            $route = $context['from'].'-'.$context['to'].($context['tripType'] === 'return' ? '-'.$context['from'] : '');
            $firstDepartDate = $context['departDate'];
            $lastDepartDate = $context['tripType'] === 'return' ? $context['returnDate'] : $context['departDate'];
        }

        $booking = Booking::create([
            'reference' => 'TYT'.strtoupper(\Illuminate\Support\Str::random(8)),
            'user_id' => $user->id,
            'guest_email' => $validated['contact_email'],
            // Full international number ("+919876543210") — Book and
            // the other TripJack calls send it as-is (see
            // FlightBookingService::e164(), which also handles older
            // bookings stored as 10 bare digits).
            'guest_phone' => $contactPhone,
            'vertical' => 'flight',
            'flight_route' => $route,
            'flight_journey_type' => strtoupper($context['tripType'] === 'multi' ? 'MULTI_CITY' : ($context['tripType'] === 'return' ? 'RETURN' : 'ONEWAY')),
            'flight_international' => \App\Services\PromoCodeService::tripsInternational($response['tripInfos'] ?? null),
            'flight_cabin_class' => $context['cabinClass'],
            'flight_departure_date' => $firstDepartDate,
            'flight_return_date' => $context['tripType'] === 'return' ? $context['returnDate'] : null,
            'tripjack_hold_id' => $draft['bookingId'], // Review's bookingId — same column meaning as hotels
            'tripjack_gst_type' => $gstMandatory ? 'PASSTHROUGH' : null,
            'tripjack_gst_info' => $gstInfo,
            // fareExpiresAt / resultsUrl let the payment page keep the
            // fare-hold countdown and stop payment once the reviewed fare
            // has expired (Book would then fail and need a refund).
            'flight_segments_payload' => [
                'travellerInfo' => $travellerInfo,
                'contactInfo' => $contactInfo,
                'fareExpiresAt' => $draft['expiresAt'] ?? null,
                'resultsUrl' => $draft['resultsUrl'] ?? null,
                // "HCCB" → "Chicken sandwich" etc., for the admin page.
                'ssrNames' => \App\Support\FlightAddonNames::fromReview($draft['response'] ?? []),
                // Each passenger type's fare split, for the invoice.
                'paxFares' => self::paxFares($draft['response'] ?? []),
                // Each seat, meal and bag picked here, with its sector and
                // price, for the e-ticket and the invoice's charge columns.
                'addons' => $addonItems,
                // Which flight and search this fare came from, so the payment
                // page can get the same flight's latest fare if the hold runs
                // out before the guest pays (repriceBooking()).
                'fareSource' => self::fareSource($draft),
            ],
            'flight_legs' => $flightLegs,
            // Airline, flight numbers and times from Review, so the admin
            // page shows them straight away; ticket numbers are added
            // from Booking Details once the airline issues the ticket.
            'flight_itinerary' => self::itinerarySummary($draft['response'] ?? []) ?: null,
            'check_in' => $firstDepartDate, // reused generic date columns so admin/list views sort sensibly across verticals
            'check_out' => $lastDepartDate,
            'pax_adults' => $context['adults'],
            'pax_children' => $context['children'],
            'pax_infants' => $context['infants'],
            'lead_guest_name' => $leadGuestName,
            'special_requests' => $validated['special_requests'] ?? null,
            'base_amount' => $breakdown['tripjack_total_price'],
            'tax_amount' => $customerPrice - $breakdown['tripjack_total_price'],
            'total_amount' => $customerPrice,
            'tripjack_total_price' => $breakdown['tripjack_total_price'],
            'gst_slab' => $breakdown['gst_slab'],
            'margin_amount' => $breakdown['margin_amount'],
            'gst_on_margin' => $breakdown['gst_on_margin'],
            'razorpay_recovery' => $breakdown['razorpay_recovery'],
            // MF/MFT are TAF components (afC.TAF), the same place the
            // Review page reads them — fC itself never carries them.
            'tripjack_mf' => round((float) ($afcTaf['MF'] ?? $fc['MF'] ?? 0), 2),
            'tripjack_mft' => round((float) ($afcTaf['MFT'] ?? $fc['MFT'] ?? 0), 2),
            'management_fee' => $breakdown['management_fee'],
            'management_fee_gst' => $breakdown['management_fee_gst'],
            'currency' => $fc['currency'] ?? 'INR',
            'status' => 'pending_payment',
        ]);

        return $booking;
    }

    /**
     * The Razorpay order for a pending flight booking, recorded as its
     * payment. When Razorpay refuses the order nothing was paid or booked,
     * so the unpaid booking is removed and the error passed on.
     *
     * @throws \App\Services\Payment\PaymentOrderException
     */
    public function openPayment(Booking $booking, RazorpayService $razorpay): Payment
    {
        try {
            $order = $razorpay->createOrder((float) $booking->total_amount, $booking->reference);
        } catch (\App\Services\Payment\PaymentOrderException $e) {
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
     * The guest's fare hold ran out (Review's conditions.st): the same
     * flight at its latest price, reviewed again — or null when it can't be
     * found any more. TripJack's search priceIds live 15 minutes too, so the
     * old ones can't simply be reviewed again: the guest's search is run
     * again, and the same flight is the one with the same airline, flight
     * number and departure time on every segment, at the same fare type and
     * booking class.
     *
     * @return array|null Review's response for the fresh fare
     */
    public function refreshFare(TripJackFlightClient $client, array $draft): ?array
    {
        $oldTrips = array_values($draft['response']['tripInfos'] ?? []);
        if (! $oldTrips || empty($draft['context'])) {
            return null;
        }

        try {
            $search = $client->search(...\App\Support\FlightRules::searchRequest($draft['context']));
        } catch (TripJackException $e) {
            Log::channel('tripjack')->warning('flight_fare_refresh_search_failed', ['message' => $e->getMessage()]);

            return null;
        }
        $lists = $search['searchResult']['tripInfos'] ?? [];
        if (! ($search['status']['success'] ?? false) || ! $lists) {
            return null;
        }

        $flightKey = fn (array $segments) => implode('|', array_map(
            fn ($s) => ($s['fD']['aI']['code'] ?? '').($s['fD']['fN'] ?? '').'@'.($s['dt'] ?? ''),
            $segments
        ));

        // What to find: one whole-journey fare (international return /
        // multi-city COMBO), or one fare per leg in the order the legs were
        // reviewed (ONWARD then RETURN, or 0, 1, 2… for multi-city).
        if (isset($lists['COMBO'])) {
            $wanted = [[
                'key' => $flightKey(array_merge(...array_map(fn ($t) => $t['sI'] ?? [], $oldTrips))),
                'list' => $lists['COMBO'],
                'fare' => $oldTrips[0]['totalPriceList'][0] ?? [],
            ]];
        } else {
            $legOrder = fn ($key) => ['ONWARD' => 0, 'RETURN' => 1][$key] ?? (int) $key;
            $legKeys = array_keys($lists);
            usort($legKeys, fn ($a, $b) => $legOrder($a) <=> $legOrder($b));
            if (count($legKeys) !== count($oldTrips)) {
                return null;
            }
            $wanted = [];
            foreach ($oldTrips as $i => $trip) {
                $wanted[] = ['key' => $flightKey($trip['sI'] ?? []), 'list' => $lists[$legKeys[$i]], 'fare' => $trip['totalPriceList'][0] ?? []];
            }
        }

        $priceIds = [];
        foreach ($wanted as $want) {
            // The same flight can be listed more than once (one entry per fare source).
            $fares = [];
            foreach ($want['list'] as $itinerary) {
                if ($flightKey($itinerary['sI'] ?? []) === $want['key']) {
                    $fares = array_merge($fares, $itinerary['totalPriceList'] ?? []);
                }
            }
            $sameFare = fn ($f) => ($f['fareIdentifier'] ?? null) === ($want['fare']['fareIdentifier'] ?? null);
            $sameClass = fn ($f) => ($f['fd']['ADULT']['cB'] ?? null) === ($want['fare']['fd']['ADULT']['cB'] ?? null);
            $match = collect($fares)->first(fn ($f) => $sameFare($f) && $sameClass($f))
                ?? collect($fares)->first(fn ($f) => $sameFare($f) && ($f['fd']['ADULT']['cc'] ?? null) === ($want['fare']['fd']['ADULT']['cc'] ?? null));
            if (empty($match['id'])) {
                return null;
            }
            $priceIds[] = $match['id'];
        }

        try {
            $review = $client->review($priceIds);
        } catch (TripJackException $e) {
            Log::channel('tripjack')->warning('flight_fare_refresh_review_failed', ['message' => $e->getMessage()]);

            return null;
        }

        return ($review['status']['success'] ?? false) && ! empty($review['bookingId']) ? $review : null;
    }

    /**
     * What refreshFare() needs to find a booking's flight again, kept on the
     * booking (flight_segments_payload.fareSource) once the session draft is
     * gone: the guest's search, the markup fixed for it, and each trip's
     * flights and fare type.
     */
    public static function fareSource(array $draft): array
    {
        $response = $draft['response'] ?? [];

        return [
            'context' => $draft['context'] ?? [],
            'markup' => self::draftMarkup($draft),
            'response' => [
                'tripInfos' => array_map(fn ($trip) => [
                    'sI' => array_map(fn ($s) => ['fD' => $s['fD'] ?? [], 'dt' => $s['dt'] ?? null, 'da' => $s['da'] ?? [], 'aa' => $s['aa'] ?? []], $trip['sI'] ?? []),
                    'totalPriceList' => [array_intersect_key($trip['totalPriceList'][0] ?? [], array_flip(['id', 'fareIdentifier', 'fd']))],
                ], array_values($response['tripInfos'] ?? [])),
                'totalPriceInfo' => ['totalFareDetail' => ['fC' => ['TF' => (float) ($response['totalPriceInfo']['totalFareDetail']['fC']['TF'] ?? 0)]]],
            ],
        ];
    }

    /**
     * A booking waiting on the payment page whose fare hold ran out: the
     * same flight's latest fare is reviewed and validated again (with the
     * guest's details, as before payment) and the booking moves to it — its
     * new hold, price and expiry. Add-ons keep their price.
     *
     * @return array{status: 'same'|'changed'|'gone', old?: float, new?: float}
     */
    public function repriceBooking(Booking $booking, TripJackFlightClient $client): array
    {
        $segments = $booking->flight_segments_payload ?? [];
        $source = $segments['fareSource'] ?? null;
        $review = $source ? $this->refreshFare($client, $source) : null;
        if (! $review) {
            return ['status' => 'gone'];
        }

        $tf = (float) ($review['totalPriceInfo']['totalFareDetail']['fC']['TF'] ?? 0);
        try {
            $check = $client->fareValidatePreBook(array_filter([
                'bookingId' => $review['bookingId'],
                'deliveryInfo' => ['emails' => [$booking->guest_email], 'contacts' => [self::e164($booking->guest_phone)]],
                'contactInfo' => $segments['contactInfo'] ?? null,
                'travellerInfo' => $segments['travellerInfo'] ?? [],
                'gstInfo' => $booking->tripjack_gst_info,
            ], fn ($v) => $v !== null));
            if (! ($check['status']['success'] ?? false) || ! empty($check['iobfe'])) {
                return ['status' => 'gone'];
            }
            $tf = (float) ($check['totalPriceInfo']['totalFareDetail']['fC']['TF'] ?? $tf);
        } catch (TripJackApiException $e) {
            // A 5xx is an outage, not an answer: go on with Review's fare.
            if (! self::isUncertainOutcome($e)) {
                Log::channel('tripjack')->warning('flight_reprice_validate_failed', ['booking_id' => $booking->id, 'errorCode' => $e->errorCode, 'message' => $e->getMessage()]);

                return ['status' => 'gone'];
            }
        } catch (TripJackException $e) {
            Log::channel('tripjack')->warning('flight_reprice_validate_skipped', ['booking_id' => $booking->id, 'message' => $e->getMessage()]);
        }

        // Seats, meals and baggage were picked at their own price: keep it.
        $addonsTotal = round((float) $booking->tripjack_total_price - (float) ($source['response']['totalPriceInfo']['totalFareDetail']['fC']['TF'] ?? 0), 2);
        $markup = (float) ($source['markup'] ?? 0);
        $price = FlightPricingService::price($tf + max(0.0, $addonsTotal), $markup);
        $afcTaf = $review['totalPriceInfo']['totalFareDetail']['afC']['TAF'] ?? [];
        $fresh = ['context' => $source['context'], 'response' => $review, 'markup' => $markup];
        $old = (float) $booking->total_amount;

        $booking->update([
            'tripjack_hold_id' => $review['bookingId'],
            'base_amount' => $price['tripjack_total_price'],
            'tax_amount' => $price['customer_price'] - $price['tripjack_total_price'],
            'total_amount' => $price['customer_price'],
            'tripjack_total_price' => $price['tripjack_total_price'],
            'gst_slab' => $price['gst_slab'],
            'margin_amount' => $price['margin_amount'],
            'gst_on_margin' => $price['gst_on_margin'],
            'razorpay_recovery' => $price['razorpay_recovery'],
            'tripjack_mf' => round((float) ($afcTaf['MF'] ?? 0), 2),
            'tripjack_mft' => round((float) ($afcTaf['MFT'] ?? 0), 2),
            'management_fee' => $price['management_fee'],
            'management_fee_gst' => $price['management_fee_gst'],
            'flight_segments_payload' => array_merge($segments, [
                'fareExpiresAt' => ! empty($review['conditions']['st']) ? now()->addSeconds((int) $review['conditions']['st'])->timestamp : null,
                'paxFares' => self::paxFares($review),
                'fareSource' => self::fareSource($fresh),
            ]),
        ]);
        Log::channel('tripjack')->info('flight_booking_repriced', ['booking_id' => $booking->id, 'old' => $old, 'new' => $price['customer_price']]);

        return ['status' => abs($price['customer_price'] - $old) < 1 ? 'same' : 'changed', 'old' => $old, 'new' => (float) $price['customer_price']];
    }
}
