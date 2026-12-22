<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Payment;
use App\Services\FlightBookingService;
use App\Services\FlightPricingService;
use App\Support\FlightSettings;
use App\Services\Payment\RazorpayService;
use App\Services\TripJack\Exceptions\TripJackApiException;
use App\Services\TripJack\Exceptions\TripJackException;
use App\Services\TripJack\TripJackFlightClient;
use App\Services\TripJack\TripJackFlightErrorCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Flights API v2.0 integration — Phase 1 (Search → Review → Instant Book).
 * Kept separate from the hotel/booking controllers rather than
 * adding to it; only the payment/confirmation/cancellation steps that must
 * share Razorpay webhook/idempotency plumbing stay in BookingController,
 * behind a `$booking->vertical === 'flight'` guard that delegates to
 * FlightBookingService — see that class's docblock.
 *
 * Phase 1 scope only: Oneway and Return (domestic + international), Instant
 * Book, full-booking cancellation. No Multi-City, Seat Map, SSR add-ons,
 * Hold booking, or Reissue yet — see the flight integration plan.
 */
class FlightController extends Controller
{
    /**
     * GET /flights/search — renders the results page if search params are
     * present, otherwise just the empty results shell (the actual search
     * form lives on pages.flights). GET (not POST) so results are
     * bookmarkable/shareable and a page refresh never re-submits anything.
     */
    public function search(Request $request, TripJackFlightClient $client)
    {
        $tripType = in_array($request->query('trip_type'), ['return', 'multi'], true) ? $request->query('trip_type') : 'oneway';
        $from = strtoupper((string) $request->query('from', ''));
        $to = strtoupper((string) $request->query('to', ''));
        $departDate = (string) $request->query('depart_date', '');
        $returnDate = (string) $request->query('return_date', '');
        $adults = max(1, min(9, (int) $request->query('adults', 1)));
        // TripJack FAQ: adults + children together at most 9 (infants extra, one per adult).
        $children = max(0, min(9 - $adults, (int) $request->query('children', 0)));
        $infants = max(0, min($adults, (int) $request->query('infants', 0)));
        $cabinClass = in_array($request->query('cabin_class'), ['ECONOMY', 'PREMIUM_ECONOMY', 'BUSINESS', 'FIRST'], true)
            ? $request->query('cabin_class')
            : 'ECONOMY';
        // Comma-separated airline codes ("6E,AI"); a single code still works.
        $preferredAirline = implode(',', \App\Support\FlightRules::preferredAirlines((string) $request->query('preferred_airline', '')));
        $fareType = in_array($request->query('fare_type'), ['REGULAR', 'STUDENT', 'SENIOR_CITIZEN'], true)
            ? $request->query('fare_type')
            : 'REGULAR';
        $directFlightOnly = (bool) $request->query('direct_flight');

        // Multi-City (2-6 legs, doc-confirmed) submits its own legs[] array
        // (see partials.flight-search-widget's submit handler) rather than
        // the single from/to/depart_date/return_date fields oneway/return
        // use — from/to/departDate above stay as leg-1 fallbacks for the
        // results page header only.
        $legs = [];
        if ($tripType === 'multi') {
            foreach ((array) $request->query('legs', []) as $leg) {
                $legFrom = strtoupper(trim((string) ($leg['from'] ?? '')));
                $legTo = strtoupper(trim((string) ($leg['to'] ?? '')));
                $legDate = (string) ($leg['date'] ?? '');
                if ($legFrom !== '' && $legTo !== '' && $legDate !== '') {
                    $legs[] = ['from' => $legFrom, 'to' => $legTo, 'date' => $legDate];
                }
            }
            $legs = array_slice($legs, 0, 6);
        }

        $searchParams = compact('tripType', 'from', 'to', 'departDate', 'returnDate', 'adults', 'children', 'infants', 'cabinClass', 'preferredAirline', 'fareType', 'directFlightOnly', 'legs');

        // Told to the guest rather than changed silently.
        $adjustments = [];
        if ((int) $request->query('adults', 1) > 9 || (int) $request->query('adults', 1) + (int) $request->query('children', 0) > 9) {
            $adjustments[] = 'Airlines allow up to 9 adults and children on one booking, so we searched for '.$adults.' adult'.($adults > 1 ? 's' : '').($children ? ' and '.$children.' child'.($children > 1 ? 'ren' : '') : '').'. Please make a second booking for the rest.';
        }
        if ((int) $request->query('infants', 0) > $infants) {
            $adjustments[] = 'Each infant must travel on an adult’s lap, so we searched for '.$infants.' infant'.($infants === 1 ? '' : 's').' (one per adult).';
        }
        if ($tripType === 'multi') {
            $requestedLegs = (array) $request->query('legs', []);
            $partial = collect($requestedLegs)->filter(fn ($l) => is_array($l) && array_filter($l) && ! (trim((string) ($l['from'] ?? '')) !== '' && trim((string) ($l['to'] ?? '')) !== '' && (string) ($l['date'] ?? '') !== ''))->count();
            if ($partial) {
                $adjustments[] = $partial === 1 ? 'One flight was missing a city or date, so it was left out of this search.' : $partial.' flights were missing a city or date, so they were left out of this search.';
            }
            if (count(array_filter($requestedLegs, 'is_array')) - $partial > 6) {
                $adjustments[] = 'A multi-city trip can have up to 6 flights, so we searched the first 6.';
            }
        }
        $searchParams['adjustments'] = $adjustments;

        $hasValidInput = $tripType === 'multi'
            ? count($legs) >= 2
            : ($from !== '' && $to !== '' && $departDate !== '' && (! ($tripType === 'return') || $returnDate !== ''));

        if (! $hasValidInput) {
            return view('pages.flight-results', ['results' => null, 'searchError' => null, 'searchParams' => $searchParams]);
        }

        // Obvious mistakes are explained here, without asking TripJack.
        if ($problem = \App\Support\FlightRules::searchInputProblem($tripType, $from, $to, $departDate, $returnDate, $legs)) {
            return view('pages.flight-results', ['results' => null, 'searchError' => $problem, 'searchParams' => $searchParams]);
        }

        // The same request the fare refresh repeats (FlightBookingService::refreshFare()).
        [$paxInfo, $routeInfos, $cabinClass, $searchModifiers, $preferredAirlines] = \App\Support\FlightRules::searchRequest($searchParams);

        $results = null;
        $searchError = null;

        try {
            $response = $client->search($paxInfo, $routeInfos, $cabinClass, $searchModifiers, $preferredAirlines);

            if (! ($response['status']['success'] ?? false)) {
                $errorCode = TripJackFlightErrorCatalog::codeFromResponse($response);
                $described = TripJackFlightErrorCatalog::describe($errorCode, 'We couldn\'t search flights right now. Please try again.');
                $searchError = $described['message'];
            } else {
                $results = $response['searchResult'] ?? null;

                // TripJack already filters on isDirectFlight; this also drops
                // anything with a technical stop, which the doc's "direct"
                // doesn't promise to exclude.
                if ($directFlightOnly && $results) {
                    $results = $this->filterDirectFlightsOnly($results);
                }

                // International Return / Multi-City come back as ONE "COMBO"
                // list of whole-journey fares (confirmed live: BLR⇄DXB gave
                // only a COMBO key), so Review takes a single priceId for them.
                $searchParams['combo'] = isset($results['tripInfos']['COMBO']);
                // Ties each results page to its own search: a fare picked in
                // an older tab must not be booked with a newer search's
                // travellers, trip type or legs (checked in review()).
                $searchParams['searchId'] = \Illuminate\Support\Str::random(16);

                // Review needs the same correlation/search context later —
                // stash the trip type + route so review() can validate the
                // right number of priceIds was selected (1 for oneway, 2 for
                // return) without trusting the client-submitted trip_type.
                session(['flight_search_context' => $searchParams]);
            }
        } catch (TripJackException $e) {
            $errorCode = $e instanceof TripJackApiException ? $e->errorCode : null;
            $described = TripJackFlightErrorCatalog::describe($errorCode);
            Log::channel('tripjack')->{$described['logLevel'] === 'critical' ? 'critical' : 'warning'}('flight_search_failed', ['errorCode' => $errorCode, 'message' => $e->getMessage()]);
            $searchError = $described['message'];
        }

        return $this->withoutIndentation(view('pages.flight-results', compact('results', 'searchError', 'searchParams'))->render());
    }

    /**
     * The results page repeats a deeply-indented card for every flight, and
     * that indentation alone was ~30% of the page (845 KB of 2.6 MB on a
     * 236-flight search). Leading whitespace carries no meaning here: the
     * page has no <pre>/<textarea>, and the only multi-line JS template
     * strings build HTML, where whitespace collapses anyway.
     */
    private function withoutIndentation(string $html)
    {
        return response(preg_replace('/\n[ \t]+/', "\n", $html));
    }

    /**
     * Keeps only itineraries whose first segment is non-stop. Confirmed
     * against a live sandbox response: tripInfos is a plain array of
     * itinerary objects per leg (each its own `sI` segment list + its own
     * `totalPriceList` of fares for that itinerary) — not a single object
     * holding one shared `sI`/`totalPriceList`, as earlier (unverified) code
     * here had assumed. Keyed ONWARD/RETURN for oneway/return, or 0..5 for
     * Multi-City (confirmed live) — iterating whatever keys are actually
     * present works for both without caring which.
     */
    protected function filterDirectFlightsOnly(array $results): array
    {
        foreach (array_keys($results['tripInfos'] ?? []) as $key) {
            if (! is_array($results['tripInfos'][$key])) {
                continue;
            }

            $results['tripInfos'][$key] = array_values(array_filter(
                $results['tripInfos'][$key],
                fn ($itinerary) => self::isNonStop($itinerary)
            ));
        }

        return $results;
    }

    /**
     * A connecting itinerary comes back as several `sI` segments, each with
     * `stops: 0` (confirmed live, BLR→DEL→IXB) — so the first segment's
     * `stops` alone doesn't mean the journey is non-stop.
     */
    private static function isNonStop(array $itinerary): bool
    {
        // Every leg must be a single segment with no technical stop — a
        // COMBO (international return) itinerary holds one leg per direction.
        foreach (TripJackFlightClient::itineraryLegs($itinerary['sI'] ?? []) as $leg) {
            if (count($leg) !== 1 || (int) ($leg[0]['stops'] ?? 0) !== 0) {
                return false;
            }
        }

        return ! empty($itinerary['sI']);
    }

    /**
     * GET /flights/fare-calendar (AJAX, JSON) — the "Fetch Fare" cells in the
     * results page's date strip. TripJack has no fare-calendar service, so
     * this runs an ordinary search for the other date and returns only the
     * cheapest total fare (onward + return for a return trip). Deliberately
     * doesn't touch session('flight_search_context'), which belongs to the
     * search the guest is actually looking at. Cached briefly, since guests
     * flick back and forth between the same few dates.
     */
    public function fareCalendarAjax(Request $request, TripJackFlightClient $client)
    {
        $validated = $request->validate([
            'from' => 'required|string|size:3',
            'to' => 'required|string|size:3',
            'depart_date' => 'required|date_format:Y-m-d|after_or_equal:today',
            'return_date' => 'nullable|date_format:Y-m-d|after_or_equal:depart_date',
            'adults' => 'required|integer|min:1|max:9',
            'children' => 'nullable|integer|min:0|max:'.(9 - min(9, max(1, (int) $request->input('adults', 1)))),
            'infants' => 'nullable|integer|min:0|max:9',
            'cabin_class' => 'nullable|in:ECONOMY,PREMIUM_ECONOMY,BUSINESS,FIRST',
            'preferred_airline' => 'nullable|string|max:40',
            'fare_type' => 'nullable|in:REGULAR,STUDENT,SENIOR_CITIZEN',
            'direct_flight' => 'nullable|boolean',
        ]);

        $from = strtoupper($validated['from']);
        $to = strtoupper($validated['to']);
        $routeInfos = [[
            'fromCityOrAirport' => ['code' => $from],
            'toCityOrAirport' => ['code' => $to],
            'travelDate' => $validated['depart_date'],
        ]];
        if (! empty($validated['return_date'])) {
            $routeInfos[] = [
                'fromCityOrAirport' => ['code' => $to],
                'toCityOrAirport' => ['code' => $from],
                'travelDate' => $validated['return_date'],
            ];
        }

        $adults = (int) $validated['adults'];
        $paxInfo = array_filter([
            'ADULT' => $adults,
            'CHILD' => (int) ($validated['children'] ?? 0) ?: null,
            'INFANT' => min($adults, (int) ($validated['infants'] ?? 0)) ?: null,
        ]);
        $cabinClass = $validated['cabin_class'] ?? 'ECONOMY';
        $airlines = \App\Support\FlightRules::preferredAirlines((string) ($validated['preferred_airline'] ?? ''));
        $directOnly = (bool) ($validated['direct_flight'] ?? false);
        $modifiers = \App\Support\FlightRules::searchModifiers($validated['fare_type'] ?? 'REGULAR', $directOnly);

        // The markup is in the key so a change in Flight Settings isn't
        // hidden behind a cached price.
        $cacheKey = 'flight_fare_calendar:'.md5(json_encode([$paxInfo, $routeInfos, $cabinClass, $modifiers, $airlines, $directOnly, FlightSettings::domesticMarkup(), FlightSettings::internationalMarkup()]));
        $cached = Cache::get($cacheKey);
        if ($cached !== null) {
            return response()->json(['success' => true, 'minPrice' => $cached]);
        }

        try {
            $response = $client->search($paxInfo, $routeInfos, $cabinClass, $modifiers, $airlines);
        } catch (TripJackException $e) {
            return response()->json(['success' => false, 'message' => 'Fare unavailable right now.']);
        }

        $tripInfos = ($response['status']['success'] ?? false) ? ($response['searchResult']['tripInfos'] ?? []) : [];

        // Every requested leg must have at least one fare, otherwise there is
        // no bookable total for that date. A COMBO list (international
        // return) already prices the whole journey in one fare.
        $total = isset($tripInfos['COMBO']) || count($tripInfos) === count($routeInfos) ? 0.0 : null;
        foreach ($tripInfos as $itineraries) {
            $legMin = null;
            foreach ((array) $itineraries as $itinerary) {
                if ($directOnly && ! self::isNonStop($itinerary)) {
                    continue;
                }
                // Marked up per adult, exactly as the results page shows it.
                $markup = FlightPricingService::markupPerPassenger($itinerary['sI'] ?? []);
                foreach ($itinerary['totalPriceList'] ?? [] as $option) {
                    $tf = (float) (($option['fd'] ?? $option['fD'] ?? [])['ADULT']['fC']['TF'] ?? 0);
                    $price = $tf > 0 ? FlightPricingService::price($tf, $markup, false)['customer_price'] : 0;
                    if ($price > 0 && ($legMin === null || $price < $legMin)) {
                        $legMin = $price;
                    }
                }
            }
            if ($legMin === null || $total === null) {
                $total = null;
                break;
            }
            $total += $legMin;
        }

        if ($total === null) {
            return response()->json(['success' => false, 'message' => 'No flights']);
        }

        $total = (int) round($total);
        Cache::put($cacheKey, $total, now()->addMinutes(15));

        return response()->json(['success' => true, 'minPrice' => $total]);
    }

    /**
     * POST /flights/review —revalidates the guest's selected priceId(s)
     * (1 for Oneway, 2 for Return — ONWARD + RETURN, per TripJack's docs)
     * and stores the reviewed option in session. PRG: redirects to the GET
     * counterpart rather than rendering directly, so a refresh never
     * re-submits/re-reviews.
     */
    public function review(Request $request, TripJackFlightClient $client)
    {
        $request->validate(['price_ids' => 'required|array|min:1|max:6', 'price_ids.*' => 'required|string']);
        // The form submits price_ids as an associative array (keyed
        // ONWARD/RETURN, for the "select one radio per leg" UI) — TripJack's
        // priceIds must be a plain JSON array, so re-index before sending.
        $priceIds = array_values($request->input('price_ids'));

        $context = session('flight_search_context');

        // A failed pick goes back to the SAME results list (re-searched, so
        // the guest sees fresh fares), not a blank search page. The reason
        // rides in the URL as a fixed notice code: "Select & Continue" opens
        // a new tab, and the results tab left behind keeps making background
        // requests that can consume a one-request flash message before the
        // new tab renders it — which left guests on an empty search page with
        // no explanation. The flash is kept for the code's fuller message.
        $back = function (string $notice, ?string $message = null) {
            $previous = url()->previous();
            $isResults = $previous && str_starts_with($previous, route('flights.search').'?');
            $target = $isResults ? preg_replace('/([?&])notice=[^&]*&?/', '$1', $previous) : route('flights.search');
            $target = rtrim($target, '?&').(str_contains($target, '?') ? '&' : '?').'notice='.$notice;

            return redirect()->to($target)->with('booking_error', $message);
        };

        if (! $context) {
            return $back('expired', 'Your search session has expired. Please search again.');
        }

        // The fare came from a different (older) search than the one in the
        // session — e.g. 2 adults in tab A, then 1 adult searched in tab B.
        if (! empty($context['searchId']) && ! hash_equals($context['searchId'], (string) $request->input('search_id'))) {
            return $back('stale', 'You searched again in another tab, so this list is out of date. Please pick your flight from the latest results.');
        }

        $expectedCount = match (true) {
            ! empty($context['combo']) => 1,
            $context['tripType'] === 'multi' => count($context['legs'] ?? []),
            $context['tripType'] === 'return' => 2,
            default => 1,
        };
        if (count($priceIds) !== $expectedCount) {
            return $back('legs', 'Please select a flight for every leg of your trip.');
        }

        try {
            $response = $client->review($priceIds);
        } catch (TripJackException $e) {
            $errorCode = $e instanceof TripJackApiException ? $e->errorCode : null;
            $described = TripJackFlightErrorCatalog::describe($errorCode);
            Log::channel('tripjack')->warning('flight_review_failed', ['errorCode' => $errorCode, 'message' => $e->getMessage()]);

            // Confirmed live: Review rejects an unmatched Special Return pair
            // (different airlines, a regular fare on one leg, or an Air India
            // fare that isn't its named partner) with "All Segments Must be
            // selected if Special Return fare." — explain it, and send the
            // guest back to the same results rather than a blank search.
            if (stripos($e->getMessage(), 'Special Return') !== false) {
                return $back('special_return', 'Special Return fares can only be booked as a matched pair. Please pick the return fare marked “Pairs with your onward fare”, or choose regular fares on both flights.');
            }

            // 1000 = "Requested flight is no longer available" (sold out
            // since the search — common, especially on the sandbox).
            return $back((string) $errorCode === '1000' ? 'unavailable' : 'review_failed', $described['message']);
        }

        if (! ($response['status']['success'] ?? false) || empty($response['bookingId'])) {
            $errorCode = TripJackFlightErrorCatalog::codeFromResponse($response);
            $described = TripJackFlightErrorCatalog::describe($errorCode, 'This fare is no longer available. Please search again.');

            return $back((string) $errorCode === '1000' ? 'unavailable' : 'review_failed', $described['message']);
        }

        // The results page this fare was picked from, so the fare-change
        // popup's "Back" returns the guest to the same list.
        session(['flight_booking_draft' => $this->draftFromReview($response, $context, url()->previous())]);

        return redirect()->route('flights.review.show');
    }

    /** The session's booking draft for a reviewed fare (a new pick, or a refreshed one). */
    private function draftFromReview(array $response, array $context, ?string $resultsUrl): array
    {
        return [
            'bookingId' => $response['bookingId'],
            'response' => $response,
            'context' => $context,
            'resultsUrl' => $resultsUrl,
            // conditions.st = how long (seconds) the reviewed fare and its
            // bookingId stay valid — 840 s on live fares checked. Timed on
            // our own clock from now, rather than parsing TripJack's sct
            // timestamp (whose timezone isn't stated).
            'expiresAt' => ! empty($response['conditions']['st']) ? now()->addSeconds((int) $response['conditions']['st'])->timestamp : null,
            // ₹ markup fixed for this booking, so a Flight Settings change
            // mid-booking doesn't change the price the guest already saw.
            'markup' => FlightPricingService::bookingMarkup($response['tripInfos'] ?? [], (int) ($context['adults'] ?? 1), (int) ($context['children'] ?? 0), (int) ($context['infants'] ?? 0)),
        ];
    }

    /**
     * The booking draft with a fare that can still be booked. TripJack holds
     * a reviewed fare for a limited time (Review conditions.st); guests never
     * see that clock. When it has run out (or is within 30 s of it), the same
     * flight's latest fare is fetched here (FlightBookingService::refreshFare)
     * and everything the guest typed carries over — they never start again:
     *  - same price: they carry on without noticing;
     *  - new price: returned as ['old' => ₹, 'new' => ₹] for the
     *    "price changed" popup (partials.flight-price-changed);
     *  - flight gone: a redirect back to the results, with a message.
     *
     * @return array{0: array, 1: array{old: float, new: float}|null}|\Illuminate\Http\RedirectResponse
     */
    private function currentDraft(TripJackFlightClient $client, array $draft): array|\Illuminate\Http\RedirectResponse
    {
        if (empty($draft['expiresAt']) || now()->timestamp < (int) $draft['expiresAt'] - 30) {
            return [$draft, null];
        }

        $flights = app(FlightBookingService::class);
        $review = $flights->refreshFare($client, $draft);
        if (! $review) {
            session()->forget('flight_booking_draft');

            return $this->backToResults($draft, 'This flight is no longer available at that fare. Please choose a flight again.');
        }

        $fresh = $this->draftFromReview($review, $draft['context'], $draft['resultsUrl'] ?? null);
        $oldAddons = (float) ($draft['passengerReview']['addonsTotal'] ?? 0);
        $newAddons = $oldAddons;
        if (! empty($draft['passengerReview']['input'])) {
            $fresh['passengerReview'] = ['input' => $draft['passengerReview']['input']];
            // Already past passenger details: price their seats and add-ons
            // on the fresh fare too, so the Review step is ready as it was.
            if (isset($draft['passengerReview']['travellerInfo'])) {
                $conditions = $review['conditions'] ?? [];
                $built = $flights->travellersForBook($client, $fresh, $draft['passengerReview']['input']['travellers'] ?? [],
                    (bool) ($conditions['gst']['ipa'] ?? $conditions['ipa'] ?? false), $review['tripInfos'][0]['sI'][0]['fD']['aI']['code'] ?? null);
                if ($built['errors']) {
                    // e.g. a picked seat was taken meanwhile: pick again, the rest stays.
                    session(['flight_booking_draft' => $fresh]);

                    return redirect()->route('flights.passengers.show', ['booking' => $fresh['bookingId']])
                        ->withErrors(['addons' => array_values(array_unique($built['errors']))]);
                }
                $fresh['passengerReview'] += [
                    'travellerInfo' => $built['travellerInfo'],
                    'addonsTotal' => round($built['addonsTotal'], 2),
                    'addonLines' => $built['addonLines'],
                    'addonTotals' => $built['addonTotals'],
                ];
                $newAddons = (float) $fresh['passengerReview']['addonsTotal'];
            }
        }
        session(['flight_booking_draft' => $fresh]);

        $priceOf = fn (array $d, float $addons) => FlightPricingService::price(
            (float) ($d['response']['totalPriceInfo']['totalFareDetail']['fC']['TF'] ?? 0) + $addons,
            FlightBookingService::draftMarkup($d)
        )['customer_price'];
        $old = $priceOf($draft, $oldAddons);
        $new = $priceOf($fresh, $newAddons);
        Log::channel('tripjack')->info('flight_fare_refreshed', ['old_booking' => $draft['bookingId'], 'new_booking' => $fresh['bookingId'], 'old' => $old, 'new' => $new]);

        return [$fresh, abs($new - $old) >= 1 ? ['old' => (float) $old, 'new' => (float) $new] : null];
    }

    /** Back to the guest's own results (searched again, so fresh fares), with ?notice=unavailable. */
    private function backToResults(array $draft, string $message): \Illuminate\Http\RedirectResponse
    {
        $results = $draft['resultsUrl'] ?? null;
        $target = $results && str_starts_with($results, route('flights.search').'?')
            ? preg_replace('/([?&])notice=[^&]*&?/', '$1', $results)
            : route('flights.search');
        $target = rtrim($target, '?&').(str_contains($target, '?') ? '&' : '?').'notice=unavailable';

        return redirect()->to($target)->with('booking_error', $message);
    }

    /**
     * Step 1 — Flight Itinerary: flight details, fare rules and fare summary
     * for the reviewed fare, from the session draft.
     */
    public function showReview(TripJackFlightClient $client)
    {
        $draft = session('flight_booking_draft');
        if (! $draft) {
            return redirect()->route('flights.search')->with('booking_error', 'Your booking session has expired. Please search again.');
        }
        $current = $this->currentDraft($client, $draft);
        if ($current instanceof \Illuminate\Http\RedirectResponse) {
            return $current;
        }
        [$draft, $fareChanged] = $current;
        if ($fareChanged) {
            session()->now('fare_changed', $fareChanged);
        }

        $response = $draft['response'];
        $context = $draft['context'];
        // Confirmed against a live sandbox response: Review's tripInfos is a
        // flat numeric array of itinerary objects (each its own sI segment
        // list) — unlike Search's tripInfos, it is NOT keyed ONWARD/RETURN.
        $tripInfos = $response['tripInfos'] ?? [];
        $conditions = $response['conditions'] ?? [];
        $breakdown = $this->reviewBreakdown($response, FlightBookingService::draftMarkup($draft));

        // Best-effort, display-only — never block the page if it fails.
        // flowType=REVIEW with the Review bookingId (confirmed live).
        $fareRules = null;
        try {
            $fareRuleResponse = $client->fareRule('REVIEW', $draft['bookingId']);
            $fareRules = $fareRuleResponse['fareRule'] ?? null;
        } catch (TripJackException $e) {
            Log::channel('tripjack')->info('flight_review_farerule_failed', ['bookingId' => $draft['bookingId'], 'message' => $e->getMessage()]);
        }

        $fareAlerts = $this->normalizeReviewAlerts($response['alerts'] ?? []);
        $resultsUrl = $draft['resultsUrl'] ?? route('flights.search');


        return view('pages.flight-review', compact('response', 'context', 'tripInfos', 'conditions', 'breakdown', 'fareRules', 'fareAlerts', 'resultsUrl'));
    }

    /**
     * Step 2 — Passenger Details: traveller, contact and GST details plus
     * seat / baggage / meal / other-service add-ons for the reviewed fare.
     */
    public function showPassengers(Request $request, TripJackFlightClient $client)
    {
        $draft = session('flight_booking_draft');
        if (! $draft) {
            return redirect()->route('flights.search')->with('booking_error', 'Your booking session has expired. Please search again.');
        }
        // The Continue link carries the fare its Step 1 tab showed; a stale
        // tab (another fare reviewed since) is sent back to the current one.
        if ($request->query('booking') !== $draft['bookingId']) {
            return redirect()->route('flights.review.show')->withErrors([
                'review_booking_id' => 'You opened another flight in a different tab, so that page was out of date. Please check the flight and fare shown here before continuing.',
            ]);
        }
        $current = $this->currentDraft($client, $draft);
        if ($current instanceof \Illuminate\Http\RedirectResponse) {
            return $current;
        }
        [$draft, $fareChanged] = $current;
        if ($fareChanged) {
            session()->now('fare_changed', $fareChanged);
        }

        $response = $draft['response'];
        $context = $draft['context'];
        $tripInfos = $response['tripInfos'] ?? [];
        $conditions = $response['conditions'] ?? [];
        $breakdown = $this->reviewBreakdown($response, FlightBookingService::draftMarkup($draft));
        $addonTrips = app(FlightBookingService::class)->addonOptions($response);

        // Live seat maps keyed by segment id — best-effort; without one the
        // seat picker is simply hidden (unless seats are mandatory, which
        // submitBooking() then enforces with a clear error).
        $seatMaps = [];
        if ($conditions['isa'] ?? false) {
            try {
                $seatMaps = $client->seatMap($draft['bookingId'])['tripSeatMap']['tripSeat'] ?? [];
            } catch (TripJackException $e) {
                Log::channel('tripjack')->info('flight_passengers_seatmap_failed', ['bookingId' => $draft['bookingId'], 'message' => $e->getMessage()]);
            }
        }

        $savedTravellers = $request->user()->savedTravellers()->orderBy('first_name')->get();
        $resultsUrl = $draft['resultsUrl'] ?? route('flights.search');


        // Back from Step 3 (Review): refill the form — add-on picks included,
        // the page restores them from old('travellers') — with what the guest
        // already entered, unless a failed submit just flashed newer input.
        if (! $request->session()->hasOldInput() && ! empty($draft['passengerReview']['input'])) {
            $request->session()->now('_old_input', $draft['passengerReview']['input']);
        }

        return view('pages.flight-passengers', compact('response', 'context', 'tripInfos', 'conditions', 'breakdown', 'addonTrips', 'seatMaps', 'savedTravellers', 'resultsUrl'));
    }

    /**
     * Step 3 — Review: the flight, every traveller with their seat / meal /
     * baggage picks, contact details and the final price, before the guest
     * pays or blocks the fare. Shows the details validated by Step 2's
     * submitBooking(intent=review); nothing has been booked yet.
     */
    public function showConfirm(TripJackFlightClient $client)
    {
        $draft = session('flight_booking_draft');
        if (! $draft) {
            return redirect()->route('flights.search')->with('booking_error', 'Your booking session has expired. Please search again.');
        }
        $current = $this->currentDraft($client, $draft);
        if ($current instanceof \Illuminate\Http\RedirectResponse) {
            return $current;
        }
        [$draft, $fareChanged] = $current;
        if ($fareChanged) {
            session()->now('fare_changed', $fareChanged);
        }
        $reviewed = $draft['passengerReview'] ?? null;
        if (! $reviewed) {
            return redirect()->route('flights.passengers.show', ['booking' => $draft['bookingId']]);
        }

        $response = $draft['response'];
        $context = $draft['context'];
        $tripInfos = $response['tripInfos'] ?? [];
        $conditions = $response['conditions'] ?? [];
        $input = $reviewed['input'];
        $addonsTotal = (float) $reviewed['addonsTotal'];

        // Same formula the Passenger Details page shows live and that
        // submitBooking() charges: add-ons fold into the marked-up total.
        $fareBreakdown = $this->reviewBreakdown($response, FlightBookingService::draftMarkup($draft));
        $priced = FlightPricingService::price($fareBreakdown['tripjack_total_price'] + $addonsTotal, FlightBookingService::draftMarkup($draft));
        $summary = [
            'base_fare' => $fareBreakdown['base_fare'],
            'airline_taxes' => $fareBreakdown['airline_taxes'],
            'convenience_fee' => max(0, round($priced['customer_price'] - $priced['tripjack_total_price'] - $priced['management_fee'] - $priced['management_fee_gst'], 2)),
            'management_fee' => $priced['management_fee'],
            'management_fee_gst' => $priced['management_fee_gst'],
            'addons' => $addonsTotal,
            // Same labels as the Passenger Details summary, in a fixed order.
            'addon_rows' => collect(['seats' => 'Seats', 'baggage' => 'Extra baggage', 'meals' => 'Meals', 'fastforward' => 'Other services'])
                ->filter(fn ($label, $kind) => ! empty($reviewed['addonTotals'][$kind]['count']))
                ->map(fn ($label, $kind) => [
                    'label' => $label,
                    'count' => (int) $reviewed['addonTotals'][$kind]['count'],
                    'amount' => round((float) $reviewed['addonTotals'][$kind]['amount'], 2),
                ])
                ->values()
                ->all(),
            'total' => $priced['customer_price'],
        ];
        $promo = $this->reviewPromo($draft);
        view()->share('promo', $promo + ['vertical' => 'flight', 'url' => route('flights.review.promo')]);

        $departure = \App\Support\FlightRules::travelDates($tripInfos)[0] ?? null;
        $travellers = collect($reviewed['travellerInfo'])->map(function ($t, $i) use ($input, $reviewed, $departure) {
            return [
                'name' => trim(($t['ti'] ?? '').' '.($t['fN'] ?? '').' '.($t['lN'] ?? '')),
                'type' => $t['pt'] ?? 'ADULT',
                'dob' => $t['dob'] ?? null,
                'passport' => $t['pNum'] ?? null,
                'passportExpiry' => $t['eD'] ?? null,
                'passportWarning' => \App\Support\FlightRules::passportValidityWarning($t['eD'] ?? null, $departure),
                'frequentFlyer' => $input['travellers'][$i]['frequent_flyer'] ?? null,
                'seats' => $reviewed['addonLines'][$i]['seats'] ?? [],
                'extras' => $reviewed['addonLines'][$i]['extras'] ?? [],
            ];
        })->all();

        $resultsUrl = $draft['resultsUrl'] ?? route('flights.search');
        $bookingId = $draft['bookingId'];

        return view('pages.flight-confirm', compact('response', 'context', 'tripInfos', 'summary', 'travellers', 'input', 'resultsUrl', 'bookingId'));
    }

    /**
     * Promo state for the Review page's Fare Summary: the price before any
     * code, the most a code may take off (our markup), the code chosen and
     * the codes the guest can tap.
     */
    private function reviewPromo(array $draft): array
    {
        $markup = FlightBookingService::draftMarkup($draft);
        $breakdown = $this->reviewBreakdown($draft['response'], $markup);
        $priced = FlightPricingService::price($breakdown['tripjack_total_price'] + (float) ($draft['passengerReview']['addonsTotal'] ?? 0), $markup);
        $full = (float) $priced['customer_price'];
        $max = (float) $priced['margin_amount'] + (float) $priced['gst_on_margin'];
        $international = \App\Services\PromoCodeService::tripsInternational($draft['response']['tripInfos'] ?? null);
        $service = app(\App\Services\PromoCodeService::class);

        $code = \App\Services\PromoCodeService::remembered('flight');
        $applied = null;
        if ($code) {
            try {
                $applied = ['code' => $code] + $service->quote($code, 'flight', $full, $max, auth()->user(), $international);
            } catch (\RuntimeException) {
                \App\Services\PromoCodeService::remember('flight', null);
            }
        }

        return [
            'full' => $full,
            'max' => $max,
            'international' => $international,
            'applied' => $applied ? ['code' => $applied['code'], 'discount' => $applied['discount'], 'label' => $applied['offer']->discount_label] : null,
            'available' => $service->available('flight', $full, $max, auth()->user(), $international),
        ];
    }

    /** Review page: apply (or remove, with no code) a promo code — JSON for the Fare Summary. */
    public function applyReviewPromo(Request $request)
    {
        $draft = session('flight_booking_draft');
        if (! $draft || empty($draft['passengerReview'])) {
            return response()->json(['error' => 'Your booking session has expired. Please search again.'], 422);
        }

        $code = trim((string) $request->input('code', ''));
        if ($code === '') {
            \App\Services\PromoCodeService::remember('flight', null);

            return response()->json(['removed' => true] + $this->promoJson($this->reviewPromo($draft)));
        }

        $promo = $this->reviewPromo($draft);
        try {
            $quote = app(\App\Services\PromoCodeService::class)->quote($code, 'flight', $promo['full'], $promo['max'], $request->user(), $promo['international']);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
        \App\Services\PromoCodeService::remember('flight', $quote['offer']->promo_code);

        return response()->json($this->promoJson($this->reviewPromo($draft)));
    }

    private function promoJson(array $promo): array
    {
        $discount = (float) ($promo['applied']['discount'] ?? 0);

        return [
            'applied' => $promo['applied'],
            'full' => $promo['full'],
            'total' => \App\Services\PromoCodeService::priceAfter('flight', $promo['full'], $discount),
            'paymentSaving' => \App\Services\PromoCodeService::paymentChargeSaving('flight', $discount),
        ];
    }

    private function reviewBreakdown(array $response, float $markup): array
    {
        $fc = $response['totalPriceInfo']['totalFareDetail']['fC'] ?? [];
        $afc = $response['totalPriceInfo']['totalFareDetail']['afC']['TAF'] ?? [];
        $breakdown = FlightPricingService::price((float) ($fc['TF'] ?? 0), $markup);
        $breakdown['markup'] = $markup;
        $breakdown['base_fare'] = round((float) ($fc['BF'] ?? 0), 2);
        $breakdown['airline_taxes'] = round((float) ($fc['TAF'] ?? 0), 2);
        $breakdown['tripjack_mf'] = round((float) ($afc['MF'] ?? 0), 2);
        $breakdown['tripjack_mft'] = round((float) ($afc['MFT'] ?? 0), 2);

        return $breakdown;
    }

    /**
     * Flattens Review's `alerts` into display rows, grouped by sector.
     * Confirmed live: detail changes arrive as
     * {type: FAREALERT, miscAlert: {"BLR-DEL": [{key, oldValue, newValue}]}};
     * price changes carry top-level oldFare/newFare (TripJack's own fare,
     * same basis as the results page — not TYTLUXE's marked-up total).
     *
     * @return array<string, array<int, array{label: string, old: string, new: string}>>
     */
    private function normalizeReviewAlerts(array $alerts): array
    {
        $grouped = [];

        foreach ($alerts as $alert) {
            if (isset($alert['oldFare'], $alert['newFare']) && (float) $alert['oldFare'] !== (float) $alert['newFare']) {
                $grouped['Fare'][] = [
                    'label' => 'Fare',
                    'old' => '₹'.number_format((float) $alert['oldFare'], 2),
                    'new' => '₹'.number_format((float) $alert['newFare'], 2),
                ];
            }

            foreach ($alert['miscAlert'] ?? [] as $sector => $items) {
                foreach ((array) $items as $item) {
                    $old = trim((string) ($item['oldValue'] ?? ''));
                    $new = trim((string) ($item['newValue'] ?? ''));
                    if ($old === $new) {
                        continue;
                    }
                    $grouped[$sector][] = [
                        'label' => $item['key'] ?? 'Details',
                        'old' => $old !== '' ? $old : '—',
                        'new' => $new !== '' ? $new : '—',
                    ];
                }
            }
        }

        return $grouped;
    }

    /**
     * Fare Validate (pre-book) — confirms the reviewed fare and booking class
     * are still available, using the same traveller/SSR payload as Book.
     * Confirmed live: a valid fare returns status.success with the
     * re-checked totalPriceInfo (plus `alerts` when it changed, and `iobfe`
     * when the old booking fare expired); an unavailable fare returns a 400.
     *
     * Returns a redirect when the guest must not proceed to payment, or null
     * to continue. A TripJack outage is deliberately not treated as a
     * failure: Book re-validates after payment anyway, and a failed Book is
     * refunded automatically (FlightBookingService).
     */
    private function validateFareBeforePayment(TripJackFlightClient $client, array $draft, array $travellerInfo, string $email, string $phone, ?array $gstInfo, float $addonsTotal, ?array $contactInfo = null)
    {
        // Built only when actually returned: RedirectResponse::with() writes
        // the flash to the session immediately, so creating it up front
        // flashed "fare no longer available" on EVERY validation — it then
        // showed on the payment page even though the fare was fine.
        // Back to the guest's own results (fresh fares) with the same
        // ?notice=unavailable toast review() uses.
        $soldOut = function () use ($draft) {
            $resultsUrl = $draft['resultsUrl'] ?? '';
            $target = str_starts_with($resultsUrl, route('flights.search').'?') ? $resultsUrl : route('flights.search');
            $target = preg_replace('/([?&])notice=[^&]*&?/', '$1', $target);

            return redirect()->to(rtrim($target, '?&').(str_contains($target, '?') ? '&' : '?').'notice=unavailable');
        };

        try {
            $result = $client->fareValidatePreBook(array_filter([
                'bookingId' => $draft['bookingId'],
                'deliveryInfo' => [
                    'emails' => [$email],
                    'contacts' => [$phone],
                ],
                'contactInfo' => $contactInfo,
                'travellerInfo' => $travellerInfo,
                'gstInfo' => $gstInfo,
            ], fn ($v) => $v !== null));
        } catch (TripJackApiException $e) {
            // A 5xx is an outage, not an answer — same as a timeout below.
            if (FlightBookingService::isUncertainOutcome($e)) {
                Log::channel('tripjack')->warning('flight_fare_validate_skipped', ['bookingId' => $draft['bookingId'], 'message' => $e->getMessage()]);

                return null;
            }

            // Fare Validate checks the traveller details too: a rejected
            // passport, mobile, age, GSTIN… is the guest's to correct, not a
            // sold-out fare — send them back to the form with their input.
            if (TripJackFlightErrorCatalog::isTravellerInputError($e->errorCode)) {
                Log::channel('tripjack')->info('flight_fare_validate_input_rejected', ['bookingId' => $draft['bookingId'], 'errorCode' => $e->errorCode, 'message' => $e->getMessage()]);

                return redirect()->route('flights.passengers.show', ['booking' => $draft['bookingId']])
                    ->withInput()
                    ->withErrors(['travellers' => TripJackFlightErrorCatalog::describe($e->errorCode)['message']]);
            }

            Log::channel('tripjack')->warning('flight_fare_validate_unavailable', ['bookingId' => $draft['bookingId'], 'errorCode' => $e->errorCode, 'message' => $e->getMessage()]);

            return $soldOut();
        } catch (TripJackException $e) {
            Log::channel('tripjack')->warning('flight_fare_validate_skipped', ['bookingId' => $draft['bookingId'], 'message' => $e->getMessage()]);

            return null;
        }

        if (! ($result['status']['success'] ?? false) || ! empty($result['iobfe'])) {
            return $soldOut();
        }

        $oldFare = (float) ($draft['response']['totalPriceInfo']['totalFareDetail']['fC']['TF'] ?? 0);
        $newFare = (float) ($result['totalPriceInfo']['totalFareDetail']['fC']['TF'] ?? $oldFare);
        $hasFareAlert = collect($result['alerts'] ?? [])->contains(fn ($a) => ($a['type'] ?? '') === 'FAREALERT');

        if (abs($newFare - $oldFare) < 0.01 && ! $hasFareAlert) {
            return null;
        }

        // The fare moved: store the new one so the page (and the next
        // submit) use it, and ask the guest to confirm before paying.
        $draft['response']['totalPriceInfo'] = $result['totalPriceInfo'] ?? $draft['response']['totalPriceInfo'];
        session(['flight_booking_draft' => $draft]);
        $oldPrice = FlightPricingService::price($oldFare + $addonsTotal, FlightBookingService::draftMarkup($draft))['customer_price'];
        $newPrice = FlightPricingService::price($newFare + $addonsTotal, FlightBookingService::draftMarkup($draft))['customer_price'];
        Log::channel('tripjack')->info('flight_fare_validate_changed', ['bookingId' => $draft['bookingId'], 'old' => $oldFare, 'new' => $newFare]);

        return back()->withInput()->withErrors([
            'fare_changed' => abs($newPrice - $oldPrice) >= 0.01
                ? 'The airline has just changed this fare from ₹'.number_format($oldPrice, 2).' to ₹'.number_format($newPrice, 2).'. The updated amount is shown below — press Proceed to Pay again to continue at the new price.'
                : 'The airline has updated this fare’s details. Please check the fare summary below and press Proceed to Pay again to continue.',
        ]);
    }

    /**
     * POST /flights/book — guest submits traveller details; creates the
     * local Booking + Razorpay order and sends them to pay. TripJack's Book
     * API is NOT called here — only once payment is captured, via
     * FlightBookingService::confirmAfterPayment() — mirrors the hotel flow.
     */
    public function submitBooking(Request $request, RazorpayService $razorpay, TripJackFlightClient $client)
    {
        $draft = session('flight_booking_draft');
        if (! $draft) {
            // A second Pay click (or a second tab) after the first already
            // created this fare's booking: take the guest to that booking's
            // payment page — or the booking, once paid — not to search.
            $existing = filled($request->input('review_booking_id'))
                ? Booking::where('tripjack_hold_id', $request->input('review_booking_id'))->where('user_id', $request->user()->id)->first()
                : null;
            if ($existing) {
                return $existing->status === 'pending_payment'
                    ? redirect()->route('hotel.payment.show', $existing->reference)
                    : redirect()->route('hotel.booking.confirmation', $existing->reference);
            }

            return redirect()->route('flights.search')->with('booking_error', 'Your booking session has expired. Please search again.');
        }

        // Review opens in a new tab and the draft is one-per-session, so a
        // guest with two review tabs could otherwise submit tab A's form
        // against tab B's (different, possibly pricier) fare.
        if ($request->input('review_booking_id') !== $draft['bookingId']) {
            return redirect()->route('flights.review.show')->withErrors([
                'review_booking_id' => 'You opened another flight in a different tab, so this page was out of date. Please check the flight and fare shown here before continuing.',
            ]);
        }

        // The reviewed fare's TripJack hold (conditions.st) ran out: carry on
        // with the same flight's latest fare. A new price is shown to the
        // guest first (never charged unseen), with what they typed kept.
        $current = $this->currentDraft($client, $draft);
        if ($current instanceof \Illuminate\Http\RedirectResponse) {
            return $current;
        }
        [$draft, $fareChanged] = $current;
        if ($fareChanged) {
            return $request->boolean('from_review') && ! empty($draft['passengerReview']['travellerInfo'])
                ? redirect()->route('flights.confirm.show')->with('fare_changed', $fareChanged)
                : redirect()->route('flights.passengers.show', ['booking' => $draft['bookingId']])
                    ->withInput($request->except(['_token', 'intent', 'from_review', 'review_booking_id']))
                    ->with('fare_changed', $fareChanged);
        }

        // Step 2 posts intent=review (validate + show Step 3, book nothing);
        // Step 3's Proceed to Pay posts intent=pay with from_review, and the
        // details the guest reviewed are replayed from the session — every
        // check below runs again on them before booking. Flights are always
        // booked with payment: there is no hold / pay-later.
        $intent = $request->input('intent') === 'review' ? 'review' : 'pay';
        if ($request->boolean('from_review')) {
            $reviewed = $draft['passengerReview']['input'] ?? null;
            if (! $reviewed) {
                return redirect()->route('flights.passengers.show', ['booking' => $draft['bookingId']])
                    ->withErrors(['travellers' => 'Please enter your passenger details again.']);
            }
            // Step 3's agreement checkbox (Terms, Privacy Policy, fare rules).
            if (! $request->boolean('accept_terms')) {
                return redirect()->route('flights.confirm.show')
                    ->withErrors(['accept_terms' => 'Please accept the Terms of Use, Privacy Policy and fare rules to continue.']);
            }
            $request->merge($reviewed);
            $request->merge(['intent' => $intent]);
        }

        $response = $draft['response'];
        $context = $draft['context'];
        $conditions = $response['conditions'] ?? [];
        $panRequired = (bool) ($conditions['gst']['ipa'] ?? $conditions['ipa'] ?? false);
        $passportRequired = (bool) ($conditions['pcs']['pm'] ?? $conditions['pm'] ?? false);
        // Per passenger type (adult / child / infant) — e.g. IndiGo requires
        // DOB for infants only. A senior citizen fare always needs it — the
        // age is checked at Book (doc error 2569).
        $passportDob = \App\Support\FlightRules::passportNeedsDob($conditions);
        $dobFlags = [
            'ADULT' => (bool) ($conditions['dob']['adobr'] ?? false) || ($context['fareType'] ?? null) === 'SENIOR_CITIZEN' || $passportDob,
            'CHILD' => (bool) ($conditions['dob']['cdobr'] ?? false) || $passportDob,
            'INFANT' => true,
        ];
        $gstMandatory = (bool) ($conditions['gst']['igm'] ?? false);
        // Confirmed live: a STUDENT fare's Review returned dc.ida and dc.idm
        // both true — Book then needs each traveller's ID as travellerInfo.di.
        $docApplicable = (bool) ($conditions['dc']['ida'] ?? false);
        $docMandatory = (bool) ($conditions['dc']['idm'] ?? false);
        $emergencyRequired = (bool) ($conditions['iecr'] ?? false);

        $totalPax = $context['adults'] + $context['children'] + $context['infants'];
        $firstNameMax = (int) ($conditions['anlm']['fN'] ?? 100);
        $lastNameMax = (int) ($conditions['anlm']['lN'] ?? 100);
        $nameRegex = "regex:/^[A-Za-z\\s.'-]+$/";
        // Each number is checked against its own country-code field
        // (contact_dial_code / emergency_dial_code, default +91): India needs
        // 10 digits, other countries 6–14 (E.164 caps the whole number at 15).
        $phoneRule = function ($attribute, $value, $fail) use ($request) {
            $dialField = $attribute === 'emergency_phone' ? 'emergency_dial_code' : 'contact_dial_code';
            $code = preg_replace('/\D/', '', (string) $request->input($dialField, '+91')) ?: '91';
            $digits = preg_replace('/\D/', '', (string) $value);

            if ($code === '91') {
                $digits = preg_replace('/^(91|0)(?=\d{10}$)/', '', $digits);
                if (! preg_match('/^\d{10}$/', $digits)) {
                    $fail('Please enter a valid 10-digit mobile number.');
                }
            } elseif (! preg_match('/^\d{6,14}$/', ltrim($digits, '0')) || strlen($code.ltrim($digits, '0')) > 15) {
                $fail('Please enter a valid mobile number for the selected country code.');
            }
        };
        $dialCodeRule = ['nullable', 'string', 'regex:/^\+?[1-9]\d{0,3}$/'];

        $rules = [
            'contact_email' => ['required', 'max:255', new \App\Rules\BookableEmail],
            'contact_dial_code' => $dialCodeRule,
            'contact_phone' => ['required', 'string', 'max:20', $phoneRule],
            'special_requests' => 'nullable|string|max:500',
            'travellers' => 'required|array|size:'.$totalPax,
        ];
        $travelDates = \App\Support\FlightRules::travelDates($response['tripInfos'] ?? []);
        $ageMessages = [];
        $attributes = ['contact_email' => 'email', 'contact_phone' => 'mobile number', 'gst_number' => 'GSTIN', 'gst_registered_name' => 'registered company name', 'gst_address' => 'company address', 'emergency_name' => 'emergency contact name', 'emergency_phone' => 'emergency contact number', 'special_requests' => 'special requests'];
        for ($i = 0; $i < $totalPax; $i++) {
            $paxType = $i < $context['adults'] ? 'ADULT' : ($i < $context['adults'] + $context['children'] ? 'CHILD' : 'INFANT');
            // Doc titles: Mr/Mrs/Ms (adult), Master/Ms (child/infant). "Miss"
            // is still accepted from details entered before this changed and
            // is sent to TripJack as Ms.
            // "Adult 1: first name", never "travellers.0.first_name".
            $who = ucfirst(strtolower($paxType)).' '.($i + 1 - ($paxType === 'ADULT' ? 0 : ($paxType === 'CHILD' ? $context['adults'] : $context['adults'] + $context['children'])));
            foreach (['title' => 'title', 'first_name' => 'first name', 'last_name' => 'last name', 'dob' => 'date of birth',
                'passport_number' => 'passport number', 'passport_expiry' => 'passport expiry date', 'passport_nationality' => 'passport country',
                'passport_issue_date' => 'passport issue date', 'document_id' => 'ID number', 'pan' => 'PAN', 'frequent_flyer' => 'frequent flyer number'] as $field => $label) {
                $attributes["travellers.{$i}.{$field}"] = "{$who}: {$label}";
            }
            $ageMessages["travellers.{$i}.title.in"] = $paxType === 'ADULT' ? "{$who}: title must be Mr, Mrs or Ms." : "{$who}: title must be Master or Ms.";
            $ageMessages["travellers.{$i}.first_name.regex"] = "{$who}: first name can only have letters, spaces, dots, apostrophes and hyphens.";
            $ageMessages["travellers.{$i}.last_name.regex"] = "{$who}: last name can only have letters, spaces, dots, apostrophes and hyphens.";
            $rules["travellers.{$i}.title"] = 'required|string|in:'.($paxType === 'ADULT' ? 'Mr,Mrs,Ms' : 'Master,Ms,Miss');
            $rules["travellers.{$i}.first_name"] = ['required', 'string', 'max:'.$firstNameMax, $nameRegex];
            $rules["travellers.{$i}.last_name"] = ['required', 'string', 'max:'.$lastNameMax, $nameRegex];
            $rules["travellers.{$i}.save"] = 'nullable|boolean';
            foreach (['seats', 'baggage', 'meals', 'fastforward'] as $addon) {
                $rules["travellers.{$i}.{$addon}"] = 'nullable|array';
                $rules["travellers.{$i}.{$addon}.*"] = 'nullable|string|max:20';
            }
            if ($dobFlags[$paxType]) {
                $rules["travellers.{$i}.dob"] = ['required', 'date', 'before:today'];
                if ($travelDates) {
                    $range = \App\Support\FlightRules::dobRange($paxType, $travelDates[0], $travelDates[1], $context['fareType'] ?? null);
                    $rules["travellers.{$i}.dob"][] = 'after_or_equal:'.$range['min'];
                    $rules["travellers.{$i}.dob"][] = 'before_or_equal:'.$range['max'];
                    $ageMessages["travellers.{$i}.dob.after_or_equal"] = match ($paxType) {
                        'INFANT' => 'Infants must be under 2 years old for the whole trip. Please book this traveller as a child.',
                        'CHILD' => 'Children must be under 12 years old on the travel date. Please book this traveller as an adult.',
                        default => 'Please check the date of birth — adults must be 100 or younger on the travel date.',
                    };
                    $ageMessages["travellers.{$i}.dob.before_or_equal"] = match (true) {
                        $paxType === 'CHILD' => 'Children must be at least 2 years old on the travel date. Please book this traveller as an infant.',
                        $paxType === 'ADULT' && ($context['fareType'] ?? null) === 'SENIOR_CITIZEN' => 'Senior citizen fares are only for travellers aged 60 or over on the travel date.',
                        $paxType === 'ADULT' => 'Adults must be at least 12 years old on the travel date. Please book this traveller as a child.',
                        default => 'The date of birth must be in the past.',
                    };
                }
            }
            if ($passportRequired) {
                $rules["travellers.{$i}.passport_number"] = ['required', 'string', 'regex:/^[A-Za-z0-9]{6,20}$/'];
                // Must not expire before the trip ends — the guest couldn't
                // finish the journey. (Under 6 months from departure is only
                // a warning: the real rule depends on the destination, see
                // passportValidityWarning().)
                $rules["travellers.{$i}.passport_expiry"] = array_filter(['required', 'date', 'after:today',
                    $travelDates ? 'after_or_equal:'.$travelDates[1]->toDateString() : null]);
                // Sent as pNat (2-letter code) and pid — both confirmed
                // accepted and stored by a live sandbox hold.
                $rules["travellers.{$i}.passport_nationality"] = ['required', 'string', 'size:2', \Illuminate\Validation\Rule::in(array_keys(require resource_path('data/countries.php')))];
                $rules["travellers.{$i}.passport_issue_date"] = 'required|date|before_or_equal:today';
            }
            if ($docApplicable && $paxType !== 'INFANT') {
                $rules["travellers.{$i}.document_id"] = [$docMandatory ? 'required' : 'nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\/-]+$/'];
            }
            if ($panRequired && $paxType === 'ADULT') {
                // Lead traveller's PAN is required; other adults may add theirs.
                // 4th letter = holder type (same check as hotels — TripJack
                // rejects shape-only-valid PANs like ABCDE1234F with 1092).
                $rules["travellers.{$i}.pan"] = [$i === 0 ? 'required' : 'nullable', 'string', \App\Http\Controllers\HotelBookingController::PAN_REGEX];
            }
            $rules["travellers.{$i}.frequent_flyer"] = ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9]+$/'];
        }
        if ($emergencyRequired) {
            $rules['emergency_name'] = ['required', 'string', 'max:60', $nameRegex];
            $rules['emergency_dial_code'] = $dialCodeRule;
            $rules['emergency_phone'] = ['required', 'string', 'max:20', $phoneRule];
            $rules['emergency_email'] = 'nullable|email|max:255';
        }
        // GST is optional unless the fare mandates it; once started, both
        // fields are needed.
        // TripJack's Book also needs the company's address, email and mobile
        // with a GSTIN (errors 819/800/804, confirmed in UAT) — the address
        // is asked for; email and mobile are the booking contact's.
        $rules['gst_number'] = [$gstMandatory ? 'required' : 'nullable', 'required_with:gst_registered_name,gst_address', 'string', new \App\Rules\Gstin];
        $rules['gst_registered_name'] = [$gstMandatory ? 'required' : 'nullable', 'required_with:gst_number', 'string', 'max:35'];
        $rules['gst_address'] = [$gstMandatory ? 'required' : 'nullable', 'required_with:gst_number', 'string', 'min:10', 'max:70'];
        $validated = $request->validate($rules, [
            'travellers.*.*.required' => ':attribute is required.',
            'gst_address.required_with' => 'Please enter the company’s registered address for the GST invoice.',
            'gst_address.min' => 'Please enter the company’s full registered address for the GST invoice.',
            'gst_address.max' => 'Please shorten the company address to 70 characters (the airline’s limit).',
            'travellers.*.pan.regex' => 'Please enter a valid PAN, e.g. ABCPE1234F — the 4th letter is the holder type (P for an individual).',
            'travellers.*.document_id.required' => 'Please enter the ID number for this '.strtolower(str_replace('_', ' ', $context['fareType'] ?? '')).' fare.',
            'travellers.*.passport_issue_date.before_or_equal' => 'The passport issue date can’t be in the future.',
            'travellers.*.passport_expiry.after_or_equal' => 'This passport expires before your trip ends. Please use a passport that is valid for the whole journey.',
        ] + $ageMessages, $attributes);

        $contactPhone = FlightBookingService::phoneFromInput($validated['contact_dial_code'] ?? null, $validated['contact_phone']);

        $leadNames = collect($validated['travellers'])->map(fn ($t) => strtolower(trim(($t['first_name'] ?? '').' '.($t['last_name'] ?? ''))));
        if ($leadNames->duplicates()->isNotEmpty()) {
            return back()->withInput()->withErrors(['travellers' => 'Each traveller must have a different name.']);
        }

        $primaryAirlineCode = $response['tripInfos'][0]['sI'][0]['fD']['aI']['code'] ?? null;
        // Passengers in Book's shape, with their add-ons priced server-side.
        [
            'travellerInfo' => $travellerInfo,
            'addonsTotal' => $addonsTotal,
            'addonLines' => $addonLines,
            'addonTotals' => $addonTotals,
            'addonItems' => $addonItems,
            'errors' => $addonErrors,
        ] = app(FlightBookingService::class)->travellersForBook($client, $draft, $validated['travellers'], $panRequired, $primaryAirlineCode);

        if ($addonErrors) {
            return back()->withInput()->withErrors(['addons' => array_values(array_unique($addonErrors))]);
        }

        // Step 2 → Step 3: everything is valid, so keep the details for the
        // Review page (and for its Pay / Block buttons) — nothing is booked
        // or charged yet.
        if ($intent === 'review') {
            $draft['passengerReview'] = [
                'input' => $request->except(['_token', 'intent', 'from_review']),
                'travellerInfo' => $travellerInfo,
                'addonsTotal' => round($addonsTotal, 2),
                'addonLines' => $addonLines,
                'addonTotals' => $addonTotals,
            ];
            session(['flight_booking_draft' => $draft]);

            return redirect()->route('flights.confirm.show');
        }

        $gstInfo = ! empty($validated['gst_number']) ? [
            'gstNumber' => strtoupper($validated['gst_number']),
            'registeredName' => $validated['gst_registered_name'],
            'address' => trim(preg_replace('/\s+/', ' ', $validated['gst_address'])),
            'email' => $validated['contact_email'],
            // Digits only, without the country code (TripJack: "Invalid Mobile" otherwise).
            'mobile' => substr(preg_replace('/\D/', '', $contactPhone), -10),
        ] : null;

        // Book's contactInfo (emergency contact) — confirmed live that
        // TripJack stores {ecn, emails, contacts} exactly as sent.
        $contactInfo = $emergencyRequired ? array_filter([
            'ecn' => trim($validated['emergency_name']),
            'contacts' => [FlightBookingService::phoneFromInput($validated['emergency_dial_code'] ?? null, $validated['emergency_phone'])],
            'emails' => ! empty($validated['emergency_email']) ? [$validated['emergency_email']] : null,
        ], fn ($v) => $v !== null) : null;

        // Confirmed against a live sandbox response: the reviewed total fare
        // lives at totalPriceInfo.totalFareDetail.fC (same shape read in
        // showReview() above), not response.fD.
        $fc = $response['totalPriceInfo']['totalFareDetail']['fC'] ?? null;
        $afcTaf = $response['totalPriceInfo']['totalFareDetail']['afC']['TAF'] ?? [];
        $totalFare = (float) ($fc['TF'] ?? 0);

        // Payment sits between Review and Book, so re-check the fare with
        // TripJack before sending the guest to pay — otherwise a fare that
        // sold out or changed meanwhile is only discovered after payment.
        $fareCheck = $this->validateFareBeforePayment($client, $draft, $travellerInfo, $validated['contact_email'], $contactPhone, $gstInfo, $addonsTotal, $contactInfo);
        if ($fareCheck !== null) {
            return $fareCheck;
        }

        // Don't take payment for a booking TripJack can't pay for.
        if (! app(FlightBookingService::class)->hasTripJackFunds($totalFare + $addonsTotal)) {
            return back()->withInput()->withErrors(['booking' => FlightBookingService::INSUFFICIENT_FUNDS_MESSAGE]);
        }
        try {
            $booking = app(FlightBookingService::class)->createPendingBooking($request->user(), $draft, $validated, $contactPhone, $travellerInfo, $contactInfo, $gstInfo, $gstMandatory, $addonsTotal, $addonItems);
        } catch (\Illuminate\Database\QueryException $e) {
            if ((int) $e->getCode() === 23000) {
                $existing = Booking::where('tripjack_hold_id', $draft['bookingId'])->where('user_id', $request->user()->id)->first();
                if ($existing) {
                    session()->forget('flight_booking_draft');

                    return redirect()->route('hotel.payment.show', $existing->reference);
                }
            }

            throw $e;
        }

        app(FlightBookingService::class)->saveTicketedTravellers($request->user(), $validated['travellers'], $primaryAirlineCode);

        try {
            app(FlightBookingService::class)->openPayment($booking, $razorpay);
        } catch (\App\Services\Payment\PaymentOrderException $e) {
            // Nothing paid or booked (the unpaid booking was removed): the
            // guest keeps their reviewed details and can change their choice.
            return redirect()->route('flights.confirm.show')->withErrors(['intent' => $e->getMessage()]);
        }

        session()->forget(['flight_booking_draft', 'flight_search_context']);

        return redirect()->route('hotel.payment.show', $booking->reference);
    }

    /**
     * POST /booking/{reference}/flight/cancel-quote — the cancel page's live
     * "what will I get back" estimate for the scope the guest has picked
     * (TripJack's optional Get Amendment Charges step). Nothing is
     * cancelled here.
     */
    public function cancellationQuote(Request $request, string $reference, FlightBookingService $flights)
    {
        $booking = Booking::where('reference', $reference)->firstOrFail();
        if ($booking->user_id !== auth()->id()) {
            abort(403);
        }
        if ($booking->vertical !== 'flight' || $booking->status !== 'confirmed' || ! $booking->tripjack_booking_id) {
            return response()->json(['quote' => null], 422);
        }

        $scope = $flights->cancellationScope(
            $booking,
            (string) $request->input('cancel_scope', 'full'),
            (array) $request->input('leg_indexes', []),
            (array) $request->input('traveller_indexes', []),
        );
        if (! $scope) {
            return response()->json(['quote' => null, 'empty' => true]);
        }

        return response()->json(['quote' => $flights->cancellationQuote($booking, $scope['trips'], $scope['paxCounts'])]);
    }

    /**
     * GET /booking/{reference}/flight/fare-rules — lets a guest check the
     * cancellation/date-change policy on an already-confirmed booking, not
     * just once at Review (before they'd paid). Uses flowType=BOOKING_DETAIL
     * — confirmed live against a real sandbox booking.
     */
    public function showFareRules(string $reference, TripJackFlightClient $client)
    {
        $booking = Booking::where('reference', $reference)->firstOrFail();

        if ($booking->user_id !== auth()->id()) {
            abort(403);
        }

        if ($booking->vertical !== 'flight' || ! $booking->tripjack_booking_id) {
            abort(404);
        }

        $fareRules = null;
        $fareRuleError = null;

        try {
            $response = $client->fareRule('BOOKING_DETAIL', $booking->tripjack_booking_id);
            $fareRules = $response['fareRule'] ?? null;
        } catch (TripJackException $e) {
            $fareRuleError = 'Fare rules aren\'t available for this booking right now. Please try again shortly.';
            Log::channel('tripjack')->info('flight_booking_farerule_failed', ['booking_id' => $booking->id, 'message' => $e->getMessage()]);
        }

        return view('pages.flight-fare-rules', compact('booking', 'fareRules', 'fareRuleError'));
    }

    /**
     * GET /flights/fare-rule (AJAX, JSON) — lazy per-flight-row fare rule
     * lookup on the results page. Only called when a guest actually opens
     * that tab for that specific flight, not pre-fetched for every result —
     * a results page can show 50-100+ flights, so eagerly calling Fare Rule
     * for all of them would be a large multiple of TripJack calls per page
     * load for policy text most guests never look at.
     */
    public function fareRuleAjax(Request $request, TripJackFlightClient $client)
    {
        $validated = $request->validate(['price_id' => 'required|string']);

        try {
            $response = $client->fareRule('SEARCH', $validated['price_id']);
        } catch (TripJackException $e) {
            return response()->json(['success' => false, 'message' => 'Fare rules aren\'t available for this fare right now.'], 200);
        }

        return response()->json(['success' => true, 'fareRule' => $response['fareRule'] ?? null]);
    }
}
