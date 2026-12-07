<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Payment;
use App\Services\Payment\RazorpayService;
use App\Services\TripJack\Exceptions\TripJackApiException;
use App\Services\TripJack\Exceptions\TripJackException;
use App\Services\TripJack\Exceptions\TripJackTimeoutException;
use App\Services\TripJack\TripJackInsuranceClient;
use App\Support\InsuranceDestinations;
use App\Support\InsuranceSettings;
use App\Support\UnusedPayment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * TripJack TripSafe travel insurance, from search to cancellation.
 *
 * The guest pays us first (Razorpay). Only then is the policy booked with
 * TripJack, paid from our TripJack wallet in the same call (paymentOptions
 * WALLET), which issues it. If that fails for certain, the guest is refunded
 * in full; if the outcome is unknown (a timeout), the booking goes to staff
 * (failed_needs_review) rather than risk buying the policy twice.
 *
 * A search ID only lives a short while. If it has expired by the time the
 * guest has paid, the same search is run again and the same plan booked —
 * unless its price went up, in which case the guest is refunded.
 *
 * Booking columns used: insurance_details (search, plan, travellers,
 * policies), check_in / check_out (cover dates), tripjack_booking_id,
 * tripjack_total_price (what TripJack charges our wallet), margin_amount,
 * gst_on_margin, razorpay_recovery, total_amount.
 */
class InsuranceBookingService
{
    public const MAX_TRAVELLERS = 10;

    public const MAX_AGE = 70;

    public const PLANS = [
        'single' => 'Single trip',
        'student' => 'Student',
        'annual' => 'Annual multi-trip',
    ];

    /** Student cover lengths TripJack accepts, in days. */
    public const STUDENT_DAYS = [30, 60, 90, 120, 180, 240, 270, 365, 730];

    /** Annual multi-trip: the longest single trip covered, in days (TripJack: 30, 45, 60 or 90). */
    public const ANNUAL_TRIP_DAYS = [30, 45, 60, 90];

    /**
     * An invalid annual duration, offered only while an insurance UAT case is
     * being recorded (never on live TripJack): the UAT needs TripJack's
     * validation error for it in the logs.
     */
    public const UAT_NEGATIVE_ANNUAL_DAYS = 75;

    public static function uatNegativeCaseAllowed(): bool
    {
        return (\App\Support\UatRecorder::active()['vertical'] ?? null) === 'insurance';
    }

    /** Single-trip cover can run up to this many days (TripJack's search matrix; India-only trips up to 30). */
    public const SINGLE_MAX_DAYS = 180;

    public const DOMESTIC_MAX_DAYS = 30;

    public const STUDENT_AGES = [18, 45];

    public const NOMINEE_RELATIONS = [
        'LEGAL_HEIR' => 'Legal heir', 'SPOUSE' => 'Spouse', 'FATHER' => 'Father', 'MOTHER' => 'Mother',
        'SON' => 'Son', 'DAUGHTER' => 'Daughter', 'BROTHER' => 'Brother', 'SISTER' => 'Sister',
    ];

    /** funnelType for cover added to a flight (doc enum: EMBEDDED; API_EMB also exists — confirm with TripJack). */
    public const EMBEDDED_FUNNEL = 'EMBEDDED';

    /** Fields TripJack corrects for free (Raise quotes ₹0). DOB and trip dates change the premium. */
    public const FREE_CORRECTIONS = ['title', 'firstName', 'lastName', 'gender', 'passportNumber', 'nomineeInfo'];

    /** TripJack error codes meaning "that search is gone — search again". */
    protected const SEARCH_EXPIRED_CODES = ['879', 'SEARCH_ID_NOT_FOUND', '850', 'INVALID_SEARCH_ID', 'PRODUCT_NOT_FOUND', '404'];

    public function __construct(protected TripJackInsuranceClient $client, protected RazorpayService $razorpay)
    {
    }

    /** Our TripJack user ID is needed to pay for the policy from the wallet. */
    public static function configured(): bool
    {
        return filled(\App\Support\TripJackMode::value('insurance', 'insurance.pay_user_id'));
    }

    /**
     * Checks a search the guest asked for. Returns a plain-language problem,
     * or null when TripJack can be asked. $search: plan, destinations (keys),
     * start, end (single trip), days (student / annual), dobs.
     */
    public static function problem(array $search): ?string
    {
        $start = Carbon::parse($search['start'])->startOfDay();
        $keys = $search['destinations'];
        $regions = array_filter($keys, fn ($k) => InsuranceDestinations::isRegion($k));
        $india = in_array('IN', $keys, true);

        if ($start->lt(today())) {
            return 'The cover must start today or later.';
        }
        if ($start->gt(today()->addYear())) {
            return 'Please choose a start date within the next 12 months.';
        }
        foreach ($keys as $k) {
            if (! InsuranceDestinations::isValid($k)) {
                return 'Travel insurance isn\'t available for '.InsuranceDestinations::name($k).'.';
            }
        }
        if ($india && count($keys) > 1) {
            return 'India can\'t be combined with other destinations. Buy a separate policy for the trip within India.';
        }

        $ages = array_map(fn ($dob) => Carbon::parse($dob)->age, $search['dobs']);
        if (max($ages) > self::MAX_AGE) {
            return 'Travellers over '.self::MAX_AGE.' can\'t be covered online. Please call us and we\'ll help.';
        }

        switch ($search['plan']) {
            case 'single':
                $end = Carbon::parse($search['end'] ?? '')->startOfDay();
                $days = $start->diffInDays($end) + 1;

                return match (true) {
                    $end->lt($start) => 'The end date must be on or after the start date.',
                    $india && $days > self::DOMESTIC_MAX_DAYS => 'Cover for trips within India can be at most '.self::DOMESTIC_MAX_DAYS.' days.',
                    $days > self::SINGLE_MAX_DAYS => 'Single-trip cover can be at most '.self::SINGLE_MAX_DAYS.' days.',
                    default => null,
                };
            case 'student':
                [$min, $max] = self::STUDENT_AGES;

                return match (true) {
                    count($keys) !== 1 || $regions !== [] => 'Student cover is for one country only.',
                    $india => 'Student cover is for studying abroad.',
                    ! in_array((int) ($search['days'] ?? 0), self::STUDENT_DAYS, true) => 'Please choose how long the course is.',
                    min($ages) < $min || max($ages) > $max => "Student cover is for travellers aged {$min} to {$max}.",
                    default => null,
                };
            case 'annual':
                return match (true) {
                    count($regions) !== count($keys) => 'Annual multi-trip cover is sold by region. Please choose regions only.',
                    ! in_array((int) ($search['days'] ?? 0), self::ANNUAL_TRIP_DAYS, true)
                        && ! ((int) ($search['days'] ?? 0) === self::UAT_NEGATIVE_ANNUAL_DAYS && self::uatNegativeCaseAllowed()) => 'Please choose the longest trip you\'ll take.',
                    default => null,
                };
        }

        return 'Please choose a plan type.';
    }

    /** The dates covered: [start, end]. Annual cover runs one year; student cover runs the chosen days. */
    public static function coverDates(array $search): array
    {
        $start = Carbon::parse($search['start'])->startOfDay();

        return [$start, match ($search['plan']) {
            'single' => Carbon::parse($search['end'])->startOfDay(),
            'annual' => $start->copy()->addYear()->subDay(),
            default => $start->copy()->addDays((int) $search['days'] - 1),
        }];
    }

    /** TripJack's Search API request body for the guest's search. */
    public static function searchPayload(array $search): array
    {
        $annual = $search['plan'] === 'annual';
        $payload = [
            'startDate' => Carbon::parse($search['start'])->toDateString(),
            'travellerDobs' => array_values(array_map(fn ($d) => Carbon::parse($d)->toDateString(), $search['dobs'])),
            'destinations' => array_values(array_map(fn ($k) => [
                'key' => $k,
                // TripJack's live API refuses "REGION" (the doc's word): it
                // only accepts "COUNTRY" or "POPULARREGION", on every plan.
                'type' => InsuranceDestinations::isRegion($k) ? 'POPULARREGION' : 'COUNTRY',
            ], $search['destinations'])),
            // Always sent: TripJack finds no India-only plans without it, and
            // refuses cover added to a flight (embedded) without it.
            'journeyType' => in_array('IN', $search['destinations'], true) ? 'DOMESTIC' : 'INTERNATIONAL',
        ];

        if ($search['plan'] === 'single') {
            $payload['endDate'] = Carbon::parse($search['end'])->toDateString();
            $payload['planType'] = 'regular';
            // Cover added to one of the guest's flights is TripJack's "embedded" journey.
            $payload['funnelType'] = ! empty($search['flight']) ? self::EMBEDDED_FUNNEL : 'STANDALONE';
            } else {
            $payload['coverageDuration'] = (int) $search['days'];
            $payload['planType'] = $annual ? 'AMT' : 'STUDENT';
        }

        return $payload;
    }

    /**
     * Searches plans. Returns ['searchId' => ..., 'options' => [...]] with
     * each plan's benefits and our price, cheapest first.
     */
    public function search(array $search): array
    {
        $data = $this->client->search(self::searchPayload($search));
        $travellers = count($search['dobs']);
        $markup = InsurancePricingService::markupFor($travellers);

        $options = [];
        foreach ($data['productInfo'] ?? [] as $p) {
            $premium = round((float) ($p['fareDetails']['totalFare'] ?? 0), 2);
            if ($premium <= 0 || empty($p['productId'])) {
                continue;
            }
            $benefits = collect($p['productBenefits'] ?? []);
            $options[] = [
                'key' => (string) $p['productId'],
                'productId' => (string) $p['productId'],
                'coverage' => (string) ($p['planCoverage'] ?? ''),
                'insurer' => (string) ($p['insuranceProvider'] ?? ''),
                'assistance' => array_values($p['assistanceProviders'] ?? []),
                'region' => (string) ($p['regionName'] ?? ''),
                'planType' => (string) ($p['planType'] ?? ''),
                'commission' => round((float) ($p['fareDetails']['agentCommission'] ?? 0), 2),
                // Headline benefits for the card; full details (insurer's own, not the assistance copies) for the popup.
                'highlights' => $benefits->where('visibility', 'BANNER')->where('type', 'INSURANCE_BENEFIT')->pluck('name')->filter()->unique()->values()->all(),
                'benefits' => $benefits->where('visibility', 'POPUP')->unique('name')->map(fn ($b) => [
                    'name' => (string) ($b['name'] ?? ''),
                    'group' => (string) ($b['iconCategory'] ?? 'Other Covers'),
                    'description' => (string) ($b['description'] ?? ''),
                    'sumInsured' => (string) ($b['sumInsured'] ?? ''),
                ])->values()->all(),
                'paxFares' => $p['paxFareDetails'] ?? [],
                'price' => InsurancePricingService::price($premium, $markup),
            ];
        }
        usort($options, fn ($a, $b) => $a['price']['total'] <=> $b['price']['total']);

        return ['searchId' => (string) ($data['searchId'] ?? ''), 'options' => $options];
    }

    /**
     * The guest's booking, awaiting payment. $travellers: one per DOB in the
     * search, each title, firstName, lastName, dob, gender, passport,
     * nomineeName, nomineeRelation. $contact: email, phone, phoneCode, pinCode.
     */
    public function createBooking(int $userId, array $search, string $searchId, array $option, array $travellers, array $contact): Booking
    {
        $price = $option['price'];
        [$start, $end] = self::coverDates($search);
        $lead = $travellers[0];

        return Booking::create([
            'reference' => 'TYT'.strtoupper(Str::random(8)),
            'user_id' => $userId,
            'vertical' => 'insurance',
            'status' => 'pending_payment',
            'lead_guest_name' => trim($lead['firstName'].' '.$lead['lastName']),
            'guest_email' => $contact['email'],
            'guest_phone' => $contact['phone'],
            'guest_phone_code' => $contact['phoneCode'] ?? '91',
            'pax_adults' => count($travellers),
            'check_in' => $start->toDateString(),
            'check_out' => $end->toDateString(),
            // base + tax = total: the premium (with our markup), then GST on
            // our markup and the online payment charge.
            'base_amount' => round($price['supplier'] + $price['markup'], 2),
            'tax_amount' => round($price['gst'] + $price['gateway'] + ($price['roundOff'] ?? 0), 2), // round off included, so base + tax = total
            'total_amount' => $price['total'],
            'tripjack_total_price' => $price['supplier'],
            'margin_amount' => $price['markup'],
            'gst_on_margin' => $price['gst'],
            'razorpay_recovery' => $price['gateway'],
            'currency' => 'INR',
            'insurance_details' => [
                'search' => $search,
                'searchId' => $searchId,
                'label' => self::label($search),
                'option' => $option,
                'travellers' => array_values(array_map(fn ($t, $i) => ['id' => $i + 1] + $t, $travellers, array_keys($travellers))),
                'pinCode' => $contact['pinCode'] ?? null,
            ],
        ]);
    }

    /** "Single trip · Europe, Schengen countries". */
    public static function label(array $search): string
    {
        return (self::PLANS[$search['plan']] ?? 'Travel insurance').' · '
            .implode(', ', array_map(fn ($k) => InsuranceDestinations::name($k), $search['destinations']))
            .(! empty($search['flight']) ? ' · for flight '.$search['flight'] : '');
    }

    // ── Cover for one of the guest's flights (TripJack "embedded") ───────

    /** A confirmed flight of this guest that hasn't left yet, by our reference. */
    public static function ownUpcomingFlight(int $userId, ?string $reference): ?Booking
    {
        if (! filled($reference)) {
            return null;
        }

        return Booking::where('reference', $reference)->where('user_id', $userId)->where('vertical', 'flight')
            ->where('status', 'confirmed')->whereNull('cancellation_requested_at')
            ->whereDate('flight_departure_date', '>=', today())->first();
    }

    /**
     * The insurance search that matches a flight, as query values for the
     * search form: where it lands, its dates (a one-way trip gets a week
     * of cover to start with; the guest can change it) and each passenger's
     * date of birth where the flight has it.
     */
    public static function flightSearchQuery(Booking $flight): array
    {
        $segments = $flight->flight_itinerary['segments'] ?? [];
        $dest = $flight->flight_legs[0]['dest'] ?? null;
        $landing = collect($segments)->first(fn ($s) => ($s['to'] ?? null) === $dest) ?? collect($segments)->last();
        $country = InsuranceDestinations::codeForCountry($landing['toCountry'] ?? null);
        $start = Carbon::parse($flight->flight_departure_date);
        $end = $flight->flight_return_date ? Carbon::parse($flight->flight_return_date) : $start->copy()->addDays(6);
        if ($country === 'IN') {
            $end = $end->min($start->copy()->addDays(self::DOMESTIC_MAX_DAYS - 1));
        }

        $people = collect($flight->flight_segments_payload['travellerInfo'] ?? [])->take(self::MAX_TRAVELLERS);
        $dobs = $people->map(fn ($t) => ! empty($t['dob']) ? Carbon::parse($t['dob'])->toDateString() : '')->all();
        if (! $dobs) {
            $dobs = array_fill(0, max(1, min(self::MAX_TRAVELLERS, (int) $flight->pax_adults + (int) $flight->pax_children + (int) $flight->pax_infants)), '');
        }

        return array_filter([
            'plan' => 'single',
            'destinations' => $country ? [$country] : null,
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'dobs' => $dobs,
            'flight' => $flight->reference,
        ], fn ($v) => $v !== null);
    }

    /**
     * The guest's upcoming flights without travel insurance yet, each with
     * an "Add insurance" search.
     *
     * @return array<int, array{reference: string, route: string, departs: Carbon, returns: ?Carbon, travellers: int, query: array}>
     */
    public static function upcomingFlights(int $userId): array
    {
        $covered = Booking::where('user_id', $userId)->where('vertical', 'insurance')->whereIn('status', ['confirmed', 'failed_needs_review'])
            ->get(['insurance_details'])->map(fn ($b) => $b->insurance_details['search']['flight'] ?? null)->filter()->all();

        return Booking::where('user_id', $userId)->where('vertical', 'flight')->where('status', 'confirmed')
            ->whereNull('cancellation_requested_at')->whereDate('flight_departure_date', '>=', today())
            ->whereNotIn('reference', $covered ?: [''])
            ->orderBy('flight_departure_date')->limit(10)->get()
            ->map(fn (Booking $b) => [
                'reference' => $b->reference,
                'route' => str_replace('-', ' → ', (string) $b->flight_route),
                'departs' => Carbon::parse($b->flight_departure_date),
                'returns' => $b->flight_return_date ? Carbon::parse($b->flight_return_date) : null,
                'travellers' => (int) $b->pax_adults + (int) $b->pax_children + (int) $b->pax_infants,
                'query' => self::flightSearchQuery($b),
            ])->all();
    }

    // ── Corrections (staff) ───────────────────────────────────────────────

    /**
     * Corrects one traveller's name, gender, passport or nominee on an
     * issued policy: TripJack's Raise Amendment (CORRECTION, quoted ₹0 for
     * these fields), then Confirm. $changes uses the Create Booking keys
     * (title, firstName, lastName, gender, passportNumber, nomineeInfo).
     *
     * @return array{ok: bool, message: string}
     */
    public function correctTraveller(Booking $booking, int $travellerId, array $changes, string $by): array
    {
        $changes = array_intersect_key($changes, array_flip(self::FREE_CORRECTIONS));
        if ($booking->status !== 'confirmed' || ! $booking->tripjack_booking_id || $changes === []) {
            return ['ok' => false, 'message' => 'Nothing to correct on this policy.'];
        }

        $detail = $this->refreshStatus($booking);
        $current = collect($detail['productInfo']['insuranceTravellerInfos'] ?? [])->firstWhere('id', $travellerId);
        if (! $current) {
            return ['ok' => false, 'message' => 'TripJack didn\'t return this traveller\'s policy just now. Please try again.'];
        }

        // The traveller's full record, with only the corrected fields changed.
        $keep = ['id', 'dob', 'age', 'title', 'firstName', 'lastName', 'emailId', 'passportNumber', 'passportNationality', 'contactNumber', 'pinCode', 'gender', 'nomineeInfo', 'isInsuranceOpted', 'policyId'];
        $amended = array_merge(array_intersect_key($current, array_flip($keep)), $changes);

        try {
            $raised = $this->client->raiseAmendment([
                'bookingId' => $booking->tripjack_booking_id,
                'type' => 'CORRECTION',
                'remarks' => "Traveller details corrected {$by}",
                'insuranceUpdateRequest' => ['amendedTravellerInfos' => [$amended]],
            ]);
            $item = $raised['amendmentItems'][0] ?? [];
            if (empty($item['amendmentId'])) {
                return ['ok' => false, 'message' => 'TripJack did not accept the correction ('.($raised['errorMessage'] ?? 'no amendment returned').').'];
            }
            if ((float) ($item['amount'] ?? 0) > 0) {
                return ['ok' => false, 'message' => 'TripJack wants ₹'.number_format((float) $item['amount'], 2).' for this change, so it wasn\'t made. Please arrange it with TripJack support.'];
            }
            $confirmed = $this->client->confirmAmendment([
                'bookingId' => $booking->tripjack_booking_id,
                'amendmentId' => $item['amendmentId'],
                'type' => 'CORRECTION',
                'remarks' => "Traveller details corrected {$by}",
            ]);
        } catch (TripJackException $e) {
            Log::channel('tripjack')->error('insurance_correction_failed', ['booking_id' => $booking->id, 'message' => $e->getMessage()]);

            return ['ok' => false, 'message' => 'TripJack could not make the correction ('.$this->reason($e).').'];
        }

        if (strtoupper((string) ($confirmed['amendmentItems'][0]['status'] ?? '')) !== 'SUCCESS') {
            return ['ok' => false, 'message' => 'TripJack did not confirm the correction (status '.($confirmed['amendmentItems'][0]['status'] ?? 'unknown').').'];
        }

        // Keep our copy of the traveller in step.
        $d = $booking->fresh()->insurance_details;
        foreach ($d['travellers'] as &$t) {
            if ((int) $t['id'] !== $travellerId) {
                continue;
            }
            $t['title'] = $changes['title'] ?? $t['title'] ?? null;
            $t['firstName'] = $changes['firstName'] ?? $t['firstName'];
            $t['lastName'] = $changes['lastName'] ?? $t['lastName'];
            $t['gender'] = $changes['gender'] ?? $t['gender'] ?? null;
            $t['passport'] = $changes['passportNumber'] ?? $t['passport'] ?? null;
            if (isset($changes['nomineeInfo'][0])) {
                $t['nomineeName'] = $changes['nomineeInfo'][0]['nomineeName'] ?? null;
                $t['nomineeRelation'] = $changes['nomineeInfo'][0]['nomineeRelationship'] ?? 'LEGAL_HEIR';
            }
        }
        unset($t);
        $name = trim(($amended['firstName'] ?? '').' '.($amended['lastName'] ?? ''));
        $booking->update([
            'insurance_details' => $d,
            'lead_guest_name' => $travellerId === 1 ? $name : $booking->lead_guest_name,
            'admin_note' => $booking->adminNoteWith(now()->format('j M Y, g:i A')." — Traveller {$travellerId} ({$name}) corrected {$by}: ".implode(', ', array_keys($changes)).'.'),
        ]);
        $this->refreshStatus($booking->fresh());

        return ['ok' => true, 'message' => "{$name}'s details are corrected on the policy."];
    }

    /**
     * Step 1 of a correction that can change the price — one traveller's
     * date of birth, or the trip dates. TripJack's Raise Amendment re-prices
     * it (changes nothing yet); the quote is kept 15 minutes for staff to
     * confirm. $change: ['traveller' => id, 'dob' => date] or
     * ['startDate' => date, 'endDate' => date].
     *
     * @return array{ok: bool, message: string, amount?: float}
     */
    public function quoteDateCorrection(Booking $booking, array $change, string $by): array
    {
        if ($booking->status !== 'confirmed' || ! $booking->tripjack_booking_id) {
            return ['ok' => false, 'message' => 'Only a live policy can be changed.'];
        }

        if (isset($change['dob'])) {
            $detail = $this->refreshStatus($booking);
            $current = collect($detail['productInfo']['insuranceTravellerInfos'] ?? [])->firstWhere('id', (int) $change['traveller']);
            if (! $current) {
                return ['ok' => false, 'message' => 'TripJack didn\'t return this traveller\'s policy just now. Please try again.'];
            }
            $keep = ['id', 'dob', 'age', 'title', 'firstName', 'lastName', 'emailId', 'passportNumber', 'passportNationality', 'contactNumber', 'pinCode', 'gender', 'nomineeInfo', 'isInsuranceOpted', 'policyId'];
            $amended = array_merge(array_intersect_key($current, array_flip($keep)), ['dob' => Carbon::parse($change['dob'])->toDateString()]);
            unset($amended['age']); // TripJack works it out from the new date of birth
            $update = ['amendedTravellerInfos' => [$amended]];
            $what = 'date of birth of traveller '.(int) $change['traveller'].' to '.Carbon::parse($change['dob'])->format('j M Y');
        } else {
            $update = ['startDate' => Carbon::parse($change['startDate'])->toDateString(), 'endDate' => Carbon::parse($change['endDate'])->toDateString()];
            $what = 'trip dates to '.Carbon::parse($change['startDate'])->format('j M Y').' – '.Carbon::parse($change['endDate'])->format('j M Y');
        }

        try {
            $raised = $this->client->raiseAmendment([
                'bookingId' => $booking->tripjack_booking_id,
                'type' => 'CORRECTION',
                'remarks' => "Change {$what} {$by}",
                'insuranceUpdateRequest' => $update,
            ]);
        } catch (TripJackException $e) {
            return ['ok' => false, 'message' => 'TripJack could not price this change ('.$this->reason($e).').'];
        }
        $item = $raised['amendmentItems'][0] ?? [];
        if (empty($item['amendmentId'])) {
            return ['ok' => false, 'message' => 'TripJack did not accept the change ('.($raised['errorMessage'] ?? 'no amendment returned').').'];
        }

        $amount = round((float) ($item['amount'] ?? 0), 2);
        $booking->update(['insurance_details' => array_merge($booking->insurance_details ?? [], ['pendingCorrection' => [
            'amendmentId' => $item['amendmentId'], 'amount' => $amount, 'change' => $change, 'what' => $what, 'at' => now()->toIso8601String(),
        ]])]);

        return ['ok' => true, 'amount' => $amount, 'message' => $amount > 0
            ? "TripJack charges ₹".number_format($amount, 2)." for changing the {$what}. Click \"Confirm price change\" within 15 minutes to go ahead (paid from the TripJack wallet; collect it from the guest separately)."
            : "TripJack makes this change at no extra cost. Click \"Confirm price change\" within 15 minutes to apply it."];
    }

    /** The quoted date correction, if still fresh (15 minutes). */
    public static function pendingDateCorrection(Booking $booking): ?array
    {
        $p = $booking->insurance_details['pendingCorrection'] ?? null;

        return $p && Carbon::parse($p['at'])->gt(now()->subMinutes(15)) ? $p : null;
    }

    /**
     * Step 2: carries out the quoted change. A charge is paid from the
     * TripJack wallet (paymentRequests); the guest pays us separately.
     *
     * @return array{ok: bool, message: string}
     */
    public function confirmDateCorrection(Booking $booking, string $by): array
    {
        $p = self::pendingDateCorrection($booking);
        if (! $p) {
            return ['ok' => false, 'message' => 'The price quote has expired. Please ask TripJack for it again.'];
        }

        $this->keepOriginalPremium($booking);
        $payload = [
            'bookingId' => $booking->tripjack_booking_id,
            'amendmentId' => $p['amendmentId'],
            'type' => 'CORRECTION',
            'remarks' => "Change {$p['what']} {$by}",
        ];
        if ($p['amount'] > 0) {
            $payload['paymentRequests'] = [['amount' => $p['amount'], 'paymentMedium' => 'WALLET']];
        }

        try {
            $confirmed = $this->client->confirmAmendment($payload);
        } catch (TripJackException $e) {
            return ['ok' => false, 'message' => 'TripJack could not make the change ('.$this->reason($e).').'];
        }
        $status = strtoupper((string) ($confirmed['amendmentItems'][0]['status'] ?? ''));
        $d = $booking->fresh()->insurance_details;
        unset($d['pendingCorrection']);
        if ($status !== 'SUCCESS') {
            $booking->update(['insurance_details' => $d]);

            return ['ok' => false, 'message' => 'TripJack did not confirm the change (status '.($status ?: 'unknown').').'];
        }

        // Keep our copy in step.
        $updates = [];
        if (isset($p['change']['dob'])) {
            foreach ($d['travellers'] as &$t) {
                if ((int) $t['id'] === (int) $p['change']['traveller']) {
                    $t['dob'] = Carbon::parse($p['change']['dob'])->toDateString();
                }
            }
            unset($t);
        } else {
            $updates['check_in'] = Carbon::parse($p['change']['startDate'])->toDateString();
            $updates['check_out'] = Carbon::parse($p['change']['endDate'])->toDateString();
        }
        $note = now()->format('j M Y, g:i A')." — Changed the {$p['what']} {$by}.".($p['amount'] > 0
            ? ' TripJack charged INR '.number_format($p['amount'], 2).' to the wallet — collect it from the guest.'
            : '');
        $booking->update($updates + ['insurance_details' => $d, 'admin_note' => $booking->adminNoteWith($note)]);
        $this->refreshStatus($booking->fresh());

        return ['ok' => true, 'message' => "The {$p['what']} has been changed on the policy.".($p['amount'] > 0 ? ' Remember to collect ₹'.number_format($p['amount'], 2).' from the guest.' : '')];
    }

    /** Razorpay order for the booking (an unpaid one is reused on a page reload). */
    public function paymentFor(Booking $booking): Payment
    {
        $payment = $booking->payments()->where('status', 'created')->where('purpose', 'booking')->latest()->first();
        if ($payment && abs((float) $payment->amount - (float) $booking->total_amount) < 0.01) {
            return $payment;
        }

        $order = $this->razorpay->createOrder((float) $booking->total_amount, $booking->reference);

        return Payment::create([
            'booking_id' => $booking->id,
            'razorpay_order_id' => $order['id'],
            'amount' => $booking->total_amount,
            'currency' => 'INR',
            'status' => 'created',
            'purpose' => 'booking',
        ]);
    }

    /**
     * Payment captured (Checkout callback or webhook — either may come
     * first, or both): buys the policy from TripJack. Locked and claimed
     * first, so it runs once per booking.
     */
    public function confirmAfterPayment(Payment $payment): void
    {
        $booking = DB::transaction(function () use ($payment) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();
            $booking = Booking::whereKey($payment->booking_id)->lockForUpdate()->first();

            if (in_array($payment->status, Booking::PAID_PAYMENT_STATUSES, true)) {
                return null; // already handled by the other path
            }
            $payment->update(['status' => 'captured']);

            if (! in_array($booking->status, ['pending_payment', 'payment_failed'], true) || $booking->tripjack_confirm_attempted_at !== null) {
                UnusedPayment::refund($payment, 'A payment arrived after this insurance booking was already '.str_replace('_', ' ', $booking->status).'.');

                return null;
            }
            $booking->update(['tripjack_confirm_attempted_at' => now()]);

            return $booking;
        });

        if ($booking) {
            $this->bookWithTripJack($booking, $payment->fresh());
        }
    }

    protected function bookWithTripJack(Booking $booking, Payment $payment): void
    {
        // The cover can't start in the past (the guest paid on the start date, late).
        if ($booking->check_in && Carbon::parse($booking->check_in)->lt(today())) {
            $this->refundGuest($booking, $payment, 'The cover start date had already passed when the payment arrived.');

            return;
        }

        try {
            try {
                $created = $this->client->book($this->bookingPayload($booking));
            } catch (TripJackApiException $e) {
                if (! $this->searchExpired($e)) {
                    throw $e;
                }
                // The search expired while the guest was paying: search again
                // and book the same plan, if its price hasn't gone up.
                $why = $this->researchSamePlan($booking);
                if ($why !== null) {
                    $this->refundGuest($booking, $payment, $why);

                    return;
                }
                $created = $this->client->book($this->bookingPayload($booking->refresh()));
            }
        } catch (TripJackTimeoutException $e) {
            $this->needsReview($booking, 'TripJack did not answer when buying the policy, so we do not know whether it was issued. Check TripJack\'s TripSafe bookings for '.$booking->lead_guest_name.': if there is one, click "Check status with TripJack"; if not, refund the guest.', $e);

            return;
        } catch (TripJackException $e) {
            $this->refundGuest($booking, $payment, 'TripJack could not issue the policy ('.$this->reason($e).').');

            return;
        }

        $tripjackId = (string) ($created['bookingId'] ?? '');
        $status = strtoupper((string) ($created['status'] ?? ''));
        $booking->update([
            'tripjack_booking_id' => $tripjackId ?: null,
            'insurance_details' => array_merge($booking->insurance_details ?? [], ['created' => $created]),
        ]);

        if ($tripjackId === '') {
            $this->refundGuest($booking, $payment, 'TripJack did not return a booking ID for the policy.');

            return;
        }

        // Created but not paid: the wallet couldn't cover it. TripJack leaves
        // it PAYMENT_PENDING and never issues it.
        if ($status !== 'SUCCESS' && strtoupper((string) ($created['paymentResult']['status'] ?? '')) !== 'SUCCESS') {
            $reason = (string) ($created['paymentResult']['errorMessage'] ?? 'status '.($status ?: 'unknown'));
            $this->refundGuest($booking, $payment, "TripJack created policy booking {$tripjackId} but could not take payment from the wallet ({$reason}). The wallet balance may be too low; the unpaid TripJack booking will not be issued.");

            return;
        }

        $booking->update(['status' => 'confirmed']);
        $this->refreshStatus($booking);
    }

    /**
     * Search again with the guest's details and move the booking to the same
     * plan in the new search. Returns why it can't be booked, or null.
     */
    protected function researchSamePlan(Booking $booking): ?string
    {
        $d = $booking->insurance_details;
        try {
            $result = $this->search($d['search']);
        } catch (TripJackException $e) {
            return 'The plan\'s search had expired and searching again failed ('.$this->reason($e).').';
        }
        $same = collect($result['options'])->firstWhere('productId', $d['option']['productId']);
        if (! $same || $result['searchId'] === '') {
            return 'The chosen plan is no longer offered for this trip.';
        }
        if ($same['price']['supplier'] > (float) $booking->tripjack_total_price + 1) {
            return sprintf('The plan\'s price changed from INR %s to INR %s before it could be issued.', number_format((float) $booking->tripjack_total_price, 2), number_format($same['price']['supplier'], 2));
        }

        $booking->update(['insurance_details' => array_merge($d, ['searchId' => $result['searchId'], 'previousSearchId' => $d['searchId']])]);

        return null;
    }

    protected function searchExpired(TripJackApiException $e): bool
    {
        return in_array((string) $e->errorCode, self::SEARCH_EXPIRED_CODES, true)
            || str_contains(strtolower($this->reason($e)), 'searchid');
    }

    /** Create Booking API request body (TripSafe doc, Create Booking), paid from our wallet. */
    public function bookingPayload(Booking $booking): array
    {
        $d = $booking->insurance_details;
        $code = ltrim((string) ($booking->guest_phone_code ?: '91'), '+');
        $phone = preg_replace('/\D+/', '', (string) $booking->guest_phone);
        if (str_starts_with($phone, $code) && strlen($phone) > 10) {
            $phone = substr($phone, strlen($code));
        }

        return [
            'searchId' => $d['searchId'],
            'productId' => $d['option']['productId'],
            'travellerInfos' => array_map(fn ($t) => array_filter([
                'id' => (int) $t['id'],
                'dob' => Carbon::parse($t['dob'])->toDateString(),
                'title' => $t['title'] ?? null,
                'firstName' => $t['firstName'],
                'lastName' => $t['lastName'],
                'emailId' => $booking->guest_email,
                'contactNumber' => $phone,
                'pinCode' => $d['pinCode'] ?? null,
                'gender' => $t['gender'] ?? null,
                'passportNumber' => filled($t['passport'] ?? null) ? strtoupper($t['passport']) : null,
                'nomineeInfo' => filled($t['nomineeName'] ?? null)
                    ? [['nomineeName' => $t['nomineeName'], 'nomineeRelationship' => $t['nomineeRelation'] ?? 'LEGAL_HEIR']]
                    : null,
                'isInsuranceOpted' => true,
            ], fn ($v) => $v !== null && $v !== ''), $d['travellers']),
            'deliveryInfo' => ['emails' => [$booking->guest_email], 'contacts' => [$phone]],
            'paymentOptions' => [
                'payUserId' => (string) \App\Support\TripJackMode::value('insurance', 'insurance.pay_user_id'),
                'paymentMedium' => 'WALLET',
            ],
        ];
    }

    /**
     * TripJack's latest booking details: status, each traveller's policy
     * number and certificate file, and what our wallet was charged. Saved on
     * insurance_details.live. Returns the full detail, or null when TripJack
     * can't be reached.
     */
    public function refreshStatus(Booking $booking): ?array
    {
        if (! $booking->tripjack_booking_id) {
            return null;
        }

        try {
            $detail = $this->client->bookingDetail($booking->tripjack_booking_id);
        } catch (TripJackException $e) {
            Log::channel('tripjack')->warning('insurance_detail_failed', ['booking_id' => $booking->id, 'message' => $e->getMessage()]);

            return null;
        }

        $status = strtoupper((string) ($detail['status'] ?? ''));
        $live = [
            'status' => $status ?: null,
            'productIdentifier' => $detail['productIdentifier'] ?? null,
            'policies' => collect($detail['productInfo']['insuranceTravellerInfos'] ?? [])->map(fn ($t) => [
                'id' => (int) ($t['id'] ?? 0),
                'name' => trim(($t['firstName'] ?? '').' '.($t['lastName'] ?? '')),
                'policyId' => $t['policyId'] ?? null,
                'hasCertificate' => filled($t['coiUrl'] ?? null),
            ])->values()->all(),
            'tnc' => $detail['tnc'] ?? null,
            'fare' => $detail['productInfo']['totalFareDetail']['fareComponents'] ?? null,
            'checkedAt' => now()->toIso8601String(),
        ];
        $updates = ['insurance_details' => array_merge($booking->insurance_details ?? [], ['live' => $live])];

        // TripJack's net fare is what our wallet actually paid.
        $net = (float) ($live['fare']['NF'] ?? 0);
        if ($net > 0 && $booking->status !== 'cancelled') {
            $updates['tripjack_total_price'] = round($net, 2);
        }

        // Issued at TripJack after all (e.g. after a timeout).
        if ($booking->status === 'failed_needs_review' && $status === 'SUCCESS') {
            $updates['status'] = 'confirmed';
            $updates['admin_note'] = $booking->adminNoteWith(now()->format('j M Y, g:i A').' — TripJack shows this policy as issued.');
        }

        // Cancelled at TripJack outside the website (e.g. in TripJack's
        // portal): show it as cancelled here too, and tell staff to settle
        // any refund with the guest by hand.
        if ($booking->status === 'confirmed' && $status === 'CANCELLED') {
            $updates['status'] = 'cancelled';
            $updates['cancellation_reason'] = 'Cancelled at TripJack.';
            $updates['admin_note'] = $booking->adminNoteWith(now()->format('j M Y, g:i A').' — TripJack shows this policy as cancelled, but it wasn\'t cancelled from this website. Check TripJack for the refund, then refund the guest and click "Record manual refund" if anything is due.');
        }
        $booking->update($updates);

        return $detail;
    }

    /** A fresh link to one traveller's certificate of insurance (TripJack's links expire). */
    public function certificateUrl(Booking $booking, int $travellerId): ?string
    {
        $detail = $this->refreshStatus($booking);
        $traveller = collect($detail['productInfo']['insuranceTravellerInfos'] ?? [])->firstWhere('id', $travellerId);

        return $traveller['coiUrl'] ?? null;
    }

    /** Last moment the guest can cancel: TripJack allows it up to 24 hours before cover starts. */
    public static function cancelDeadline(Booking $booking): ?Carbon
    {
        return $booking->check_in ? Carbon::parse($booking->check_in)->startOfDay()->subDay() : null;
    }

    /** Can the guest cancel this policy online right now? */
    public static function guestCanCancel(Booking $booking): bool
    {
        return $booking->vertical === 'insurance' && $booking->status === 'confirmed'
            && $booking->cancellation_requested_at === null && filled($booking->tripjack_booking_id)
            && self::cancelDeadline($booking)?->isFuture()
            && InsuranceSettings::allowGuestCancel();
    }

    /**
     * What cancelling every traveller now would refund the guest. TripJack's
     * Raise Amendment gives the amount and an amendment ID (changing
     * nothing); it's kept for 15 minutes so the guest confirms exactly that
     * quote. Null when TripJack can't say.
     *
     * @return array{refund: float, percent: float, tripjackRefund: float, amendmentId: string}|null
     */
    /** Travellers still covered (not cancelled one by one). */
    public static function activeTravellers(Booking $booking): array
    {
        return array_values(array_filter($booking->insurance_details['travellers'] ?? [], fn ($t) => empty($t['cancelled'])));
    }

    /**
     * $travellerIds: only these travellers (staff, partial cancellation);
     * null = everyone still covered.
     */
    public function cancellationQuote(Booking $booking, ?array $travellerIds = null): ?array
    {
        $active = array_map(fn ($t) => (int) $t['id'], self::activeTravellers($booking));
        $ids = $travellerIds === null ? $active : array_values(array_intersect($active, array_map('intval', $travellerIds)));
        sort($ids);
        if ($ids === []) {
            return null;
        }

        $pending = $booking->insurance_details['pendingCancel'] ?? null;
        if ($pending && ($pending['ids'] ?? $active) === $ids && Carbon::parse($pending['at'])->gt(now()->subMinutes(15))) {
            return $this->refundFor($booking, (float) $pending['amount']) + ['amendmentId' => $pending['amendmentId'], 'ids' => $ids];
        }

        $d = $booking->insurance_details;
        try {
            $raised = $this->client->raiseAmendment([
                'bookingId' => $booking->tripjack_booking_id,
                'type' => 'CANCELLATION',
                'remarks' => count($ids) === count($active) ? 'Cancelled by the traveller' : 'Cancelling traveller(s) '.implode(', ', $ids),
                'travellerKeys' => [$d['searchId'] => [$d['option']['productId'] => array_map(fn ($id) => ['id' => $id], $ids)]],
            ]);
        } catch (TripJackException $e) {
            Log::channel('tripjack')->warning('insurance_cancel_quote_failed', ['booking_id' => $booking->id, 'message' => $e->getMessage()]);

            return null;
        }

        $item = $raised['amendmentItems'][0] ?? [];
        $amendmentId = (string) ($item['amendmentId'] ?? '');
        if ($amendmentId === '') {
            return null;
        }
        $amount = (float) ($raised['insuranceCancellationResponse']['totalAmountToRefund'] ?? $item['amount'] ?? 0);
        $booking->update(['insurance_details' => array_merge($d, ['pendingCancel' => ['amendmentId' => $amendmentId, 'amount' => $amount, 'ids' => $ids, 'at' => now()->toIso8601String()]])]);

        return $this->refundFor($booking, $amount) + ['amendmentId' => $amendmentId, 'ids' => $ids];
    }

    /**
     * The guest's refund: the same share of what they paid us (less the
     * payment charge) as TripJack refunds of the premium. The share is
     * taken against the premium as first issued, not tripjack_total_price,
     * which the status check keeps in step with TripJack and so drops after
     * a partial cancellation; and never more than the guest has left to
     * get back.
     *
     * @return array{refund: float, percent: float, tripjackRefund: float}
     */
    protected function refundFor(Booking $booking, float $tripjackRefund): array
    {
        $premium = self::originalPremium($booking);
        $share = $premium > 0 ? min(1, max(0, $tripjackRefund / $premium)) : 0;
        $ours = (float) $booking->total_amount - (float) $booking->razorpay_recovery;
        $refund = min(round($ours * $share, 2), self::refundableLeft($booking));

        return ['refund' => $refund, 'percent' => round($share * 100, 2), 'tripjackRefund' => $tripjackRefund];
    }

    /** What TripJack charged for the policy as first issued, before any change or partial cancellation. */
    public static function originalPremium(Booking $booking): float
    {
        return (float) ($booking->insurance_details['premium'] ?? $booking->tripjack_total_price);
    }

    /** Saves the original premium, once, before the first change or cancellation alters TripJack's price. */
    protected function keepOriginalPremium(Booking $booking): void
    {
        if (! isset($booking->insurance_details['premium']) && (float) $booking->tripjack_total_price > 0) {
            $booking->update(['insurance_details' => array_merge($booking->insurance_details ?? [], ['premium' => round((float) $booking->tripjack_total_price, 2)])]);
        }
    }

    /** What the guest paid for the policy and hasn't had back yet, counting refunds still waiting to be made by hand. */
    protected static function refundableLeft(Booking $booking): float
    {
        $left = (float) $booking->payments()->where('purpose', 'booking')->whereIn('status', ['captured', 'partially_refunded'])->get()
            ->sum(fn (Payment $p) => (float) $p->amount - (float) ($p->refund_amount ?? 0));
        $owed = $booking->manual_refund_due_at ? (float) $booking->admin_refund_amount : 0;

        return max(0.0, round($left - $owed, 2));
    }

    /**
     * Cancels the policy at TripJack (Confirm Amendment on the quoted
     * amendment) and refunds the guest their share. Claims the booking first,
     * so a double submit can't cancel twice. $travellerIds: staff cancelling
     * only some travellers; the policy stays live for the rest.
     *
     * @return array{ok: bool, message: string}
     */
    public function cancel(Booking $booking, string $by = 'guest', ?array $travellerIds = null): array
    {
        $quote = $this->cancellationQuote($booking, $travellerIds);
        if (! $quote) {
            return ['ok' => false, 'message' => 'We could not cancel this policy right now. Please try again or contact us.'];
        }
        $remaining = array_values(array_diff(array_map(fn ($t) => (int) $t['id'], self::activeTravellers($booking)), $quote['ids']));
        $partial = $remaining !== [];
        $this->keepOriginalPremium($booking);

        $claimed = Booking::whereKey($booking->id)->where('status', 'confirmed')->whereNull('cancellation_requested_at')
            ->update(['cancellation_requested_at' => now()]);
        if (! $claimed) {
            return ['ok' => false, 'message' => 'This policy is already being cancelled.'];
        }
        $booking->refresh();

        try {
            $result = $this->client->confirmAmendment([
                'bookingId' => $booking->tripjack_booking_id,
                'amendmentId' => $quote['amendmentId'],
                'type' => 'CANCELLATION',
                'remarks' => "Cancelled {$by}",
            ]);
        } catch (TripJackTimeoutException $e) {
            $booking->update(['admin_note' => $booking->adminNoteWith(now()->format('j M Y, g:i A')." — Cancellation sent to TripJack ({$by}) but TripJack did not answer. Check the policy in TripJack's TripSafe bookings, then refund the guest.")]);
            Log::channel('tripjack')->critical('insurance_cancel_outcome_unknown', ['booking_id' => $booking->id]);

            return ['ok' => true, 'message' => 'Your cancellation request has been sent. We will confirm it and process any refund shortly.'];
        } catch (TripJackException $e) {
            Log::channel('tripjack')->error('insurance_cancel_failed', ['booking_id' => $booking->id, 'message' => $e->getMessage()]);
            $booking->update(['cancellation_requested_at' => null]);

            return ['ok' => false, 'message' => 'We could not cancel this policy right now ('.$this->reason($e).'). Please try again or contact us.'];
        }

        $item = $result['amendmentItems'][0] ?? [];
        $details = $booking->insurance_details;
        unset($details['pendingCancel']);
        $details['cancellations'] = array_merge($details['cancellations'] ?? [], [$item + ['travellerIds' => $quote['ids']]]);
        if (! $partial) {
            $details['cancellation'] = $item;
        }

        if (strtoupper((string) ($item['status'] ?? '')) !== 'SUCCESS') {
            $booking->update([
                'insurance_details' => $details,
                'cancellation_requested_at' => null,
                'admin_note' => $booking->adminNoteWith(now()->format('j M Y, g:i A')." — Cancellation ({$by}) was not accepted by TripJack: status ".($item['status'] ?? 'unknown').'.'),
            ]);

            return ['ok' => false, 'message' => 'The insurer did not accept the cancellation. Please contact us and we\'ll help.'];
        }

        $refund = $this->refundFor($booking, (float) ($item['amount'] ?? $quote['tripjackRefund']));
        $payment = $booking->payments()->where('purpose', 'booking')->whereIn('status', ['captured', 'partially_refunded'])->latest()->first();
        $names = collect($details['travellers'])->whereIn('id', $quote['ids'])->map(fn ($t) => trim($t['firstName'].' '.$t['lastName']))->implode(', ');
        $what = $partial ? "Cover cancelled for {$names}" : 'Policy cancelled';
        $note = now()->format('j M Y, g:i A')." — {$what} ({$by}). TripJack refunds INR ".number_format($refund['tripjackRefund'], 2)." ({$refund['percent']}%).";

        if ($partial) {
            // The policy stays live for the others: mark just these travellers.
            foreach ($details['travellers'] as &$t) {
                if (in_array((int) $t['id'], $quote['ids'], true)) {
                    $t['cancelled'] = now()->toIso8601String();
                }
            }
            unset($t);
            $updates = ['insurance_details' => $details, 'cancellation_requested_at' => null];
        } else {
            $updates = ['status' => 'cancelled', 'insurance_details' => $details];
        }
        $reason = fn (string $text) => $partial ? null : $text;

        if ($refund['refund'] > 0 && $payment && ! $payment->isOffline()) {
            try {
                $this->razorpay->refund((string) $payment->razorpay_payment_id, $refund['refund']);
                $refunded = round((float) $payment->refund_amount + $refund['refund'], 2);
                $payment->update(['status' => $refunded >= (float) $payment->amount ? 'refunded' : 'partially_refunded', 'refund_amount' => $refunded, 'refund_reason' => 'Travel insurance cancelled']);
                $updates['cancellation_reason'] = $reason('Cancelled — INR '.number_format($refund['refund'], 2).' refunded.');
                $note .= ' INR '.number_format($refund['refund'], 2).' refunded to the guest automatically.';
            } catch (\Throwable $e) {
                $updates['manual_refund_due_at'] = now();
                $updates['admin_refund_amount'] = round((float) $booking->admin_refund_amount + $refund['refund'], 2);
                $updates['cancellation_reason'] = $reason('Cancelled — refund being processed manually.');
                $note .= ' The automatic refund of INR '.number_format($refund['refund'], 2).' failed: refund it in the Razorpay dashboard, then click "Record manual refund".';
                Log::channel('tripjack')->error('insurance_cancel_refund_failed', ['booking_id' => $booking->id, 'message' => $e->getMessage()]);
            }
        } else {
            $updates['cancellation_reason'] = $reason($refund['refund'] > 0 ? 'Cancelled — refund being processed manually.' : 'Cancelled — no refund under the policy terms.');
            if ($refund['refund'] > 0) {
                $updates['manual_refund_due_at'] = now();
                $updates['admin_refund_amount'] = round((float) $booking->admin_refund_amount + $refund['refund'], 2);
                $note .= ' Refund INR '.number_format($refund['refund'], 2).' to the guest by hand.';
            }
        }

        $updates['admin_note'] = $booking->adminNoteWith($note);
        $booking->update(array_filter($updates, fn ($v, $k) => $v !== null || $k === 'cancellation_requested_at', ARRAY_FILTER_USE_BOTH));

        if ($partial) {
            return ['ok' => true, 'message' => "Cover cancelled for {$names}".($refund['refund'] > 0 ? '; ₹'.number_format($refund['refund'], 2).' refunded.' : '; no refund under the policy terms.').' The policy stays active for the other travellers.'];
        }

        return ['ok' => true, 'message' => $refund['refund'] > 0
            ? 'Your travel insurance has been cancelled. ₹'.number_format($refund['refund'], 2).' will be refunded to your original payment method within 5–7 business days.'
            : 'Your travel insurance has been cancelled. Under the policy terms, no refund is due.'];
    }

    /** Full refund to the guest after TripJack could not issue the policy. */
    protected function refundGuest(Booking $booking, Payment $payment, string $why): void
    {
        Log::channel('tripjack')->error('insurance_booking_failed', ['booking_id' => $booking->id, 'reason' => $why]);

        try {
            $this->razorpay->refund((string) $payment->razorpay_payment_id);
        } catch (\Throwable $e) {
            Log::channel('tripjack')->error('insurance_refund_failed', ['booking_id' => $booking->id, 'message' => $e->getMessage()]);
            $booking->update([
                'status' => 'failed_needs_review',
                'manual_refund_due_at' => now(),
                'admin_refund_amount' => $payment->amount,
                'admin_note' => $booking->adminNoteWith(now()->format('j M Y, g:i A').' — '.$why.' The automatic refund of INR '.number_format((float) $payment->amount, 2).' failed: refund it in the Razorpay dashboard, then click "Record manual refund".'),
            ]);

            return;
        }

        // The money is back with the guest: only the records are left to
        // update, and a failure here must never ask staff to refund again.
        $payment->update(['status' => 'refunded', 'refund_amount' => $payment->amount, 'refund_reason' => $why]);
        $booking->update([
            'status' => 'refunded',
            'cancellation_reason' => 'We could not issue this policy, so your payment has been refunded in full.',
            'admin_note' => $booking->adminNoteWith(now()->format('j M Y, g:i A').' — '.$why.' INR '.number_format((float) $payment->amount, 2).' refunded automatically.'),
        ]);
    }

    protected function needsReview(Booking $booking, string $note, \Throwable $e): void
    {
        Log::channel('tripjack')->critical('insurance_booking_outcome_unknown', ['booking_id' => $booking->id, 'message' => $e->getMessage()]);
        $booking->update([
            'status' => 'failed_needs_review',
            'admin_note' => $booking->adminNoteWith(now()->format('j M Y, g:i A').' — '.$note),
        ]);
    }

    protected function reason(TripJackException $e): string
    {
        if ($e instanceof TripJackApiException) {
            return trim((string) ($e->body['error']['message'] ?? $e->body['errorMessage'] ?? $e->body['message'] ?? 'error '.$e->status));
        }

        return 'TripJack refused the request';
    }
}
