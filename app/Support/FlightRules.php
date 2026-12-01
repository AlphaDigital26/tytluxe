<?php

namespace App\Support;

use App\Models\Booking;

/**
 * Flight rules that depend only on the trip, not on a web request: is a
 * search valid, which passengers need a date of birth, the age range for
 * each passenger type, passport validity, preferred airlines. Used by
 * FlightController, the search widget and the passenger page.
 */
class FlightRules
{

    /**
     * A plain message for a search that can't work: same city both ends, a
     * date that isn't a real date, in the past or over a year ahead, or
     * dates out of order. Null when the search looks fine.
     */
    public static function searchInputProblem(string $tripType, string $from, string $to, string $departDate, string $returnDate, array $legs): ?string
    {
        $routes = $tripType === 'multi'
            ? array_map(fn ($l) => [$l['from'], $l['to'], $l['date']], $legs)
            : array_filter([[$from, $to, $departDate], $tripType === 'return' ? [$to, $from, $returnDate] : null]);

        $today = now('Asia/Kolkata')->startOfDay();
        $previous = null;
        foreach (array_values($routes) as $i => [$a, $b, $date]) {
            $label = $tripType === 'multi' ? 'Flight '.($i + 1).': ' : '';
            if ($a === $b) {
                return $label.'The departure and arrival cities are the same. Please choose a different destination.';
            }
            try {
                $day = \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', $date, 'Asia/Kolkata');
            } catch (\Throwable) {
                $day = null;
            }
            if (! $day || $day->format('Y-m-d') !== $date) {
                return $label.'Please choose a valid travel date.';
            }
            if ($day->lt($today)) {
                return $label.'The travel date has already passed. Please choose today or a later date.';
            }
            if ($day->gt($today->copy()->addYear())) {
                return $label.'Airlines open bookings up to about a year ahead. Please choose an earlier date.';
            }
            if ($previous && $day->lt($previous)) {
                return $tripType === 'return'
                    ? 'The return date is before the departure date. Please check your dates.'
                    : $label.'This flight is before the previous one. Please put the flights in date order.';
            }
            $previous = $day;
        }

        return null;
    }

    /**
     * Review's passport conditions can need a date of birth with the
     * passport (pcs.dobe) even when the dob flags don't — without it Book
     * fails with "Some Passport Details are missing" (UAT, 23 Oct 2026).
     */
    public static function passportNeedsDob(array $conditions): bool
    {
        return (bool) ($conditions['pcs']['pm'] ?? $conditions['pm'] ?? false)
            && (bool) ($conditions['pcs']['dobe'] ?? false);
    }

    /** TripJack's limit on preferredAirline[] in a search. */
    public const MAX_PREFERRED_AIRLINES = 10;

    /**
     * Airline codes from the comma-separated preferred_airline query
     * ("6E,AI"): two-character codes only, no repeats, at most 10.
     *
     * @return array<int, string>
     */
    public static function preferredAirlines(string $raw): array
    {
        return collect(explode(',', strtoupper($raw)))
            ->map(fn ($code) => trim($code))
            ->filter(fn ($code) => preg_match('/^[A-Z0-9]{2}$/', $code))
            ->unique()
            ->take(self::MAX_PREFERRED_AIRLINES)
            ->values()
            ->all();
    }

    /**
     * First departure and last flight's departure date of the journey.
     *
     * @return array{0: \Carbon\Carbon, 1: \Carbon\Carbon}|null
     */
    public static function travelDates(array $tripInfos): ?array
    {
        $segments = collect($tripInfos)->flatMap(fn ($trip) => $trip['sI'] ?? [])->filter(fn ($s) => ! empty($s['dt']));
        if ($segments->isEmpty()) {
            return null;
        }

        return [
            \Carbon\Carbon::parse($segments->first()['dt'])->startOfDay(),
            \Carbon\Carbon::parse($segments->last()['dt'])->startOfDay(),
        ];
    }

    /**
     * Doc (Booking API errors): adult 12–100 at departure, child 2–12,
     * infant 0–2, senior citizen over 60 at departure (2569); live FAQ:
     * senior fares are ADULT-only, minimum age 60. An infant travels on a
     * lap, so must still be under 2 on the last flight of the trip.
     *
     * @return array{min: string, max: string} Allowed date-of-birth range
     */
    public static function dobRange(string $paxType, \Carbon\Carbon $departure, \Carbon\Carbon $lastFlight, ?string $fareType = null): array
    {
        [$min, $max] = match ($paxType) {
            'INFANT' => [$lastFlight->copy()->subYears(2)->addDay(), now()->subDay()],
            'CHILD' => [$departure->copy()->subYears(12)->addDay(), $departure->copy()->subYears(2)],
            default => [$departure->copy()->subYears(101)->addDay(), $departure->copy()->subYears($fareType === 'SENIOR_CITIZEN' ? 60 : 12)],
        };

        return ['min' => $min->toDateString(), 'max' => min($max, now()->subDay())->toDateString()];
    }

    /** Most countries want a passport valid this long after arrival. */
    public const PASSPORT_VALIDITY_MONTHS = 6;

    /**
     * A passport that lasts the trip but has under 6 months left from the
     * first departure. Not a block: entry rules belong to the destination
     * (UAE/Thailand: 6 months from arrival; Schengen: 3 months after leaving;
     * some only the stay) and the airline checks them at check-in — a hard
     * stop would turn away travellers who'd be allowed in.
     */
    public static function passportValidityWarning(?string $expiry, ?\Carbon\Carbon $departure): ?string
    {
        if (! $expiry || ! $departure) {
            return null;
        }
        try {
            $expires = \Carbon\Carbon::parse($expiry)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
        if ($expires->gte($departure->copy()->addMonths(self::PASSPORT_VALIDITY_MONTHS))) {
            return null;
        }

        return 'This passport has less than '.self::PASSPORT_VALIDITY_MONTHS.' months left from your departure date. Many countries require at least 6 months of validity on arrival and the airline can refuse boarding — please check the entry rules for your destination before you pay.';
    }

    /**
     * Search modifiers. Confirmed live: the fare type goes in `pfts`, sent as
     * an ARRAY of strings — not `fareType`, and not a plain string as the
     * doc's own field table states (a string 400s with "Expected BEGIN_ARRAY
     * but was STRING"). Always sent, since TripJack always echoes `pfts`.
     * isDirectFlight ("Return only direct flights") is sent only when asked
     * for, so TripJack does the filtering for a direct-only search.
     */
    public static function searchModifiers(string $fareType, bool $directOnly): array
    {
        return ['pfts' => [$fareType]] + ($directOnly ? ['isDirectFlight' => true] : []);
    }

    /**
     * TripJack's search request for a search the guest made (the
     * flight_search_context saved by the results page): passengers, routes,
     * cabin, modifiers and preferred airlines, in the order
     * TripJackFlightClient::search() takes them.
     *
     * @return array{0: array, 1: array, 2: string, 3: array, 4: array}
     */
    public static function searchRequest(array $context): array
    {
        $paxInfo = array_filter([
            'ADULT' => (int) ($context['adults'] ?? 1),
            'CHILD' => ((int) ($context['children'] ?? 0)) ?: null,
            'INFANT' => ((int) ($context['infants'] ?? 0)) ?: null,
        ], fn ($v) => $v !== null);

        if (($context['tripType'] ?? 'oneway') === 'multi') {
            $routeInfos = array_map(fn ($leg) => [
                'fromCityOrAirport' => ['code' => $leg['from']],
                'toCityOrAirport' => ['code' => $leg['to']],
                'travelDate' => $leg['date'],
            ], $context['legs'] ?? []);
        } else {
            $routeInfos = [[
                'fromCityOrAirport' => ['code' => $context['from']],
                'toCityOrAirport' => ['code' => $context['to']],
                'travelDate' => $context['departDate'],
            ]];
            if (($context['tripType'] ?? 'oneway') === 'return') {
                $routeInfos[] = [
                    'fromCityOrAirport' => ['code' => $context['to']],
                    'toCityOrAirport' => ['code' => $context['from']],
                    'travelDate' => $context['returnDate'],
                ];
            }
        }

        return [
            $paxInfo,
            $routeInfos,
            $context['cabinClass'] ?? 'ECONOMY',
            self::searchModifiers($context['fareType'] ?? 'REGULAR', (bool) ($context['directFlightOnly'] ?? false)),
            self::preferredAirlines((string) ($context['preferredAirline'] ?? '')),
        ];
    }
}
