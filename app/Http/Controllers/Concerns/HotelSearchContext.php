<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use App\Models\Destination;
use App\Services\HotelPricingService;
use App\Services\TripJack\TripJackClient;
use Illuminate\Support\Facades\Log;

trait HotelSearchContext
{
    /**
     * Destinations for the search bar's dropdown — only ones with synced,
     * visible hotels, so every suggestion leads to real results rather than
     * a dead-end "no hotels found" page. Carries `state`/`country` alongside
     * `name` so the dropdown can match "Maharashtra" against Mumbai/Pune/etc,
     * not just an exact city name (see hotelSearchSuggestions() for the same
     * on the live property-search side).
     *
     * Only the most popular few (most hotels) are sent with the page, for the
     * box before anything is typed: with whole states and countries synced
     * there are thousands of cities, so typing searches them on the server
     * (hotelSearchSuggestions()).
     *
     * @return \Illuminate\Support\Collection<int, array{name:string, slug:string, state:?string, country:?string, subtitle:string}>
     */
    protected function hotelSearchDestinations(int $limit = 8): \Illuminate\Support\Collection
    {
        // Counting hotels per city gets slow with thousands of cities: the
        // list is worked out at most every 10 minutes.
        return collect(\Illuminate\Support\Facades\Cache::remember('hotel_popular_destinations:'.$limit, now()->addMinutes(10), fn () => Destination::active()->whereHas('hotelsOnWebsite')
            ->withCount('hotelsOnWebsite')->orderByDesc('hotels_on_website_count')->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name', 'slug', 'state', 'country'])
            ->map(fn ($d) => self::destinationSuggestion($d))
            ->filter(fn ($d) => $d['name'] !== '')
            ->values()
            ->all()));
    }

    /** How well a name matches what was typed: 0 exact, 1 starts with it, 2 a word starts with it, 3 anywhere. */
    protected static function matchRank(string $name, string $typed): int
    {
        $name = mb_strtolower(trim($name));

        return match (true) {
            $name === $typed => 0,
            str_starts_with($name, $typed) => 1,
            str_contains($name, ' '.$typed) => 2,
            default => 3,
        };
    }

    /**
     * Other names guests type for a city or region → the names TripJack
     * uses. Each listed name that exists (with hotels) is suggested.
     */
    protected const CITY_ALIASES = [
        'banaras' => ['Varanasi'], 'benaras' => ['Varanasi'], 'benares' => ['Varanasi'], 'kashi' => ['Varanasi'],
        'ncr' => ['New Delhi', 'Delhi', 'Gurugram', 'Gurgaon', 'Noida', 'Greater Noida', 'Ghaziabad', 'Faridabad'],
        'delhi ncr' => ['New Delhi', 'Delhi', 'Gurugram', 'Gurgaon', 'Noida', 'Greater Noida', 'Ghaziabad', 'Faridabad'],
        'bombay' => ['Mumbai'], 'navi mumbai' => ['Navi Mumbai'],
        'calcutta' => ['Kolkata'], 'madras' => ['Chennai'],
        'bangalore' => ['Bengaluru', 'Bangalore'], 'bengaluru' => ['Bengaluru', 'Bangalore'],
        'gurgaon' => ['Gurugram', 'Gurgaon'], 'gurugram' => ['Gurugram', 'Gurgaon'],
        'poona' => ['Pune'], 'baroda' => ['Vadodara'], 'simla' => ['Shimla'],
        'cochin' => ['Kochi', 'Cochin'], 'kochi' => ['Kochi', 'Cochin'],
        'trivandrum' => ['Thiruvananthapuram', 'Trivandrum'], 'thiruvananthapuram' => ['Thiruvananthapuram', 'Trivandrum'],
        'mysore' => ['Mysuru', 'Mysore'], 'mysuru' => ['Mysuru', 'Mysore'],
        'pondicherry' => ['Puducherry', 'Pondicherry'], 'pondy' => ['Puducherry', 'Pondicherry'], 'puducherry' => ['Puducherry', 'Pondicherry'],
        'ooty' => ['Ooty', 'Udhagamandalam'], 'udhagamandalam' => ['Ooty', 'Udhagamandalam'],
        'allahabad' => ['Prayagraj', 'Allahabad'], 'prayagraj' => ['Prayagraj', 'Allahabad'],
        'vizag' => ['Visakhapatnam'], 'trichy' => ['Tiruchirappalli', 'Trichy'],
        'mangalore' => ['Mangaluru', 'Mangalore'], 'belgaum' => ['Belagavi', 'Belgaum'], 'hubli' => ['Hubballi', 'Hubli'],
        'kodaikanal' => ['Kodaikanal'], 'kodai' => ['Kodaikanal'], 'mahabaleshwar' => ['Mahabaleshwar'],
        'dharamshala' => ['Dharamshala', 'Dharamsala', 'McLeod Ganj'], 'mcleodganj' => ['McLeod Ganj', 'Dharamshala'],
        'hyd' => ['Hyderabad'], 'blr' => ['Bengaluru', 'Bangalore'], 'bom' => ['Mumbai'], 'del' => ['New Delhi', 'Delhi'],
        'dubai' => ['Dubai'], 'bali' => ['Bali', 'Denpasar', 'Kuta', 'Ubud', 'Seminyak'],
    ];

    /** The TripJack city names an alias stands for (exact alias, or 4+ letters of one). */
    protected static function aliasCities(string $typed): array
    {
        $typed = mb_strtolower(trim($typed));
        if (isset(self::CITY_ALIASES[$typed])) {
            return self::CITY_ALIASES[$typed];
        }
        if (mb_strlen($typed) < 4) {
            return [];
        }
        foreach (self::CITY_ALIASES as $alias => $cities) {
            if (str_starts_with($alias, $typed)) {
                return $cities;
            }
        }

        return [];
    }

    /** The search key of a whole country, e.g. "country:India". */
    protected static function countryKey(string $country): string
    {
        return 'country:'.trim($country);
    }

    /** Every city of a whole country picked in the search box (stand-in destination + city IDs). */
    protected function countrySearch(string $key): ?array
    {
        if (! str_starts_with($key, 'country:')) {
            return null;
        }
        $country = trim(substr($key, 8));
        $ids = Destination::active()->whereHas('hotelsOnWebsite')->whereRaw('LOWER(country) = ?', [mb_strtolower($country)])->pluck('id')->all();
        if ($country === '' || $ids === []) {
            return null;
        }

        return [new Destination(['name' => $country, 'slug' => self::countryKey($country), 'country' => $country]), $ids];
    }

    /** The search key of an area of a city, e.g. "area:123:Dadar West". */
    protected static function areaKey(int $destinationId, string $area): string
    {
        return 'area:'.$destinationId.':'.trim($area);
    }

    /**
     * An area picked in the search box: its city (shown as "Dadar West,
     * Mumbai"), the city's ID, and the area name hotels are filtered by
     * (their address mentions it).
     *
     * @return array{0: Destination, 1: array<int>, 2: string}|null
     */
    protected function areaSearch(string $key): ?array
    {
        if (! preg_match('/^area:(\d+):(.+)$/u', $key, $m)) {
            return null;
        }
        $city = Destination::active()->find((int) $m[1]);
        $area = trim($m[2]);
        if (! $city || $area === '') {
            return null;
        }

        return [new Destination(['name' => $area.', '.trim($city->name), 'slug' => $key, 'state' => $city->state, 'country' => $city->country]), [$city->id], $area];
    }

    /**
     * An area or landmark from the map picked in the search box ("place:12"):
     * a stand-in destination ("Delhi Aerocity, New Delhi"), the cities of the
     * hotels within 5 km (they can be in a neighbouring city), and the place.
     *
     * @return array{0: Destination, 1: array<int>, 2: \App\Models\HotelArea}|null
     */
    protected function placeSearch(string $key): ?array
    {
        if (! preg_match('/^place:(\d+)$/', $key, $m)) {
            return null;
        }
        $place = \App\Models\HotelArea::where('is_hidden', false)->whereHas('destination', fn ($d) => $d->active())->with('destination')->find((int) $m[1]);
        if (! $place) {
            return null;
        }
        $cityIds = \App\Models\HotelArea::whereNear(\App\Models\Hotel::visibleOnWebsite(), $place->lat, $place->lng)
            ->distinct()->pluck('destination_id')->all();
        if ($cityIds === []) {
            return null;
        }
        $city = $place->destination;

        return [new Destination(['name' => $place->name.', '.trim($city->name), 'slug' => $key, 'state' => $city->state, 'country' => $city->country]), $cityIds, $place];
    }

    /** The search key of a whole state, e.g. "state:Goa|India" (sent as ?dest=). */
    protected static function stateKey(string $state, ?string $country): string
    {
        return 'state:'.trim($state).'|'.trim((string) $country);
    }

    /**
     * The cities of a whole state picked in the search box, as a stand-in
     * destination (named after the state) plus the IDs of its cities.
     *
     * @return array{0: Destination, 1: array<int>}|null
     */
    protected function stateSearch(string $key): ?array
    {
        if (! str_starts_with($key, 'state:')) {
            return null;
        }
        [$state, $country] = array_pad(explode('|', substr($key, 6), 2), 2, '');
        $ids = Destination::active()->whereHas('hotelsOnWebsite')
            ->whereRaw('LOWER(state) = ?', [mb_strtolower(trim($state))])
            ->when(trim($country) !== '', fn ($q) => $q->whereRaw('LOWER(country) = ?', [mb_strtolower(trim($country))]))
            ->pluck('id')->all();
        if ($ids === []) {
            return null;
        }
        $first = Destination::find($ids[0]);

        return [new Destination(['name' => $first->state, 'slug' => self::stateKey($first->state, $first->country), 'state' => $first->state, 'country' => $first->country]), $ids];
    }

    /** @return array{name:string, slug:string, state:?string, country:?string, subtitle:string} */
    protected static function destinationSuggestion(Destination $d): array
    {
        $state = $d->state ? trim($d->state) : null;
        $country = $d->country ? trim($d->country) : null;

        return [
            'name' => trim($d->name),
            'slug' => $d->slug,
            'state' => $state,
            'country' => $country,
            // "Uttar Pradesh, India": tells apart two cities with one name.
            'subtitle' => implode(', ', array_filter([$state, $country])),
        ];
    }

    /**
     * Nationality list: fresh copy cached 24h, plus a last-known-good copy
     * kept indefinitely. When TripJack fails (or returns nothing) the
     * last-known-good list is served and a 1h back-off flag stops every
     * page load from re-calling a down API. India-only is the last resort.
     */
    protected function tripjackNationalities(TripJackClient $client): array
    {
        $cache = \Illuminate\Support\Facades\Cache::store();
        $fallback = fn () => $cache->get('tripjack_nationalities_last_good') ?: [['countryId' => '106', 'countryName' => 'India']];

        if ($fresh = $cache->get('tripjack_nationalities')) {
            return $fresh;
        }
        if ($cache->has('tripjack_nationalities_backoff')) {
            return $fallback();
        }

        try {
            $list = collect($client->nationalityInfo()['nationalityInfos'] ?? [])
                ->sortBy('countryName')
                ->values()
                ->all();
        } catch (\Throwable $e) {
            Log::channel('tripjack')->warning('nationality_info_failed', ['message' => $e->getMessage()]);
            $list = [];
        }

        if (empty($list)) {
            $cache->put('tripjack_nationalities_backoff', true, now()->addHour());

            return $fallback();
        }

        $cache->put('tripjack_nationalities', $list, now()->addDay());
        $cache->forever('tripjack_nationalities_last_good', $list);

        return $list;
    }

    /** TripJack's documented hotel search limits (Listing/Detail). */
    protected const HOTEL_MAX_ROOMS = 9;

    protected const HOTEL_MAX_ADULTS_PER_ROOM = 6;

    protected const HOTEL_MAX_CHILDREN_PER_ROOM = 4;

    /** Re-search prompt after a Detail/Review (TripJack best practice: ~12 of its ~15 minutes). */
    protected const HOTEL_SESSION_SECONDS = 720;

    /** Longest stay TripJack accepts in one booking. */
    protected const HOTEL_MAX_NIGHTS = 30;

    /**
     * The guest's number without its country code — digits only. A number
     * typed with its code ("+91 98765 43210" with code 91) would otherwise
     * be sent to TripJack as "919876543210" alongside code +91.
     */
    protected function localPhoneDigits(string $phone, string $dialCode = '91'): string
    {
        return \App\Support\Phone::localDigits($phone, $dialCode);
    }

    /**
     * One validated hotel search — shared by search, hotel detail and the
     * review/back links, so all three always send TripJack the same,
     * documented-valid request. Query parameters win; $fallback (the
     * session's last search) fills anything missing.
     *
     * Nothing is guessed: an invalid search (past date, too many people per
     * room, a child without an age, …) comes back with `error` set and must
     * not be sent to TripJack — previously these went through and TripJack
     * either rejected them (shown as "pricing unavailable") or, worse,
     * priced the wrong guests.
     *
     * @return array{checkIn:?string, checkOut:?string, adults:int, children:int, roomCount:int, childAges:int[], nationality:string, error:?string}
     */
    protected function hotelSearchInput(Request $request, array $fallback = []): array
    {
        $param = fn (string $key, $default = null) => $request->query($key, $fallback[$key] ?? $default);

        [$checkIn, $checkOut, $error] = $this->normalizeStayDates($param('check_in'), $param('check_out'));

        $roomCount = max(1, min(self::HOTEL_MAX_ROOMS, (int) $param('rooms', 1)));
        $adults = max(1, (int) $param('adults', 2));
        $children = max(0, (int) $param('children', 0));
        $childAges = $request->has('child_ages')
            ? $this->parseChildAges((string) $request->query('child_ages', ''))
            : array_values(array_map('intval', (array) ($fallback['child_ages'] ?? [])));

        // The guest's own per-room layout from the picker ("1-5.8|2-7|1"),
        // used exactly instead of an even split. Taken from the session only
        // when the link carries no guest counts of its own.
        $rawConfig = $request->query('room_config');
        if ($rawConfig === null && ! $request->hasAny(['rooms', 'adults', 'children'])) {
            $rawConfig = $fallback['room_config'] ?? null;
        }
        $roomConfig = null;
        if (filled($rawConfig)) {
            $parsedRooms = self::parseRoomConfig((string) $rawConfig);
            if ($parsedRooms === null) {
                $error = 'Please check the guests in each room and search again.';
            } else {
                $roomCount = count($parsedRooms);
                $adults = array_sum(array_column($parsedRooms, 'adults'));
                $children = array_sum(array_map(fn ($r) => count($r['childAge'] ?? []), $parsedRooms));
                $childAges = array_merge(...array_map(fn ($r) => $r['childAge'] ?? [], $parsedRooms));
                $roomConfig = self::roomConfigString($parsedRooms);
            }
        }

        $error ??= $roomConfig !== null ? null : match (true) {
            (int) $param('rooms', 1) > self::HOTEL_MAX_ROOMS => 'You can book up to '.self::HOTEL_MAX_ROOMS.' rooms at a time.',
            $adults < $roomCount => 'Each room needs at least one adult — please add adults or choose fewer rooms.',
            $adults > $roomCount * self::HOTEL_MAX_ADULTS_PER_ROOM => 'A room can have at most '.self::HOTEL_MAX_ADULTS_PER_ROOM.' adults — please add another room.',
            $children > $roomCount * self::HOTEL_MAX_CHILDREN_PER_ROOM => 'A room can have at most '.self::HOTEL_MAX_CHILDREN_PER_ROOM.' children — please add another room.',
            $children > 0 && count($childAges) !== $children => 'Please select the age of each child — hotels price children by age.',
            collect($childAges)->contains(fn ($a) => $a < 0 || $a > 17) => 'Children must be 0 to 17 years old — please add guests aged 18 or over as adults.',
            default => null,
        };

        return [
            'checkIn' => $checkIn,
            'checkOut' => $checkOut,
            'adults' => $adults,
            'children' => $children,
            'roomCount' => $roomCount,
            'childAges' => array_slice($childAges, 0, $children),
            'nationality' => $this->validNationality((string) $param('nationality', '106')),
            // Kept with the search and the booking, not sent to TripJack: its
            // Listing/Detail requests take nationality only.
            'residence' => $this->validNationality((string) $param('residence', '106')),
            'roomConfig' => $roomConfig,
            'error' => $error,
        ];
    }

    /**
     * "1-5.8|2-7|1" → [['adults'=>1,'children'=>2,'childAge'=>[5,8]], ...]
     * (TripJack's rooms shape). Null when anything is out of range: 1-9
     * rooms, 1-6 adults and 0-4 children per room, ages 0-17.
     */
    public static function parseRoomConfig(string $raw): ?array
    {
        $parts = explode('|', trim($raw));
        if (count($parts) < 1 || count($parts) > self::HOTEL_MAX_ROOMS) {
            return null;
        }
        $rooms = [];
        foreach ($parts as $part) {
            if (! preg_match('/^(\d)(?:-(\d{1,2}(?:\.\d{1,2}){0,3}))?$/', trim($part), $m)) {
                return null;
            }
            $adults = (int) $m[1];
            $ages = isset($m[2]) && $m[2] !== '' ? array_map('intval', explode('.', $m[2])) : [];
            if ($adults < 1 || $adults > self::HOTEL_MAX_ADULTS_PER_ROOM || count($ages) > self::HOTEL_MAX_CHILDREN_PER_ROOM
                || collect($ages)->contains(fn ($a) => $a < 0 || $a > 17)) {
                return null;
            }
            $room = ['adults' => $adults];
            if ($ages) {
                $room['children'] = count($ages);
                $room['childAge'] = $ages;
            }
            $rooms[] = $room;
        }

        return $rooms;
    }

    public static function roomConfigString(array $rooms): string
    {
        return collect($rooms)->map(fn ($r) => $r['adults'].(! empty($r['childAge']) ? '-'.implode('.', $r['childAge']) : ''))->implode('|');
    }

    /** TripJack's rooms for a search: the guest's own layout, else an even split. */
    protected function roomsForSearch(array $input): array
    {
        return $input['roomConfig'] !== null
            ? self::parseRoomConfig($input['roomConfig'])
            : $this->distributeGuestsAcrossRooms($input['adults'], $input['children'], $input['roomCount'], $input['childAges']);
    }

    /**
     * A countryId from TripJack's Nationalities list, or India (106). Any
     * other value would be rejected by TripJack.
     */
    protected function validNationality(string $nationality): string
    {
        if ($nationality === '106' || $nationality === '') {
            return '106'; // the default — no list lookup needed
        }
        $known = collect($this->tripjackNationalities(app(TripJackClient::class)))->pluck('countryId')->map(fn ($id) => (string) $id);

        return $known->contains($nationality) ? $nationality : '106';
    }

    /**
     * Normalises stay dates to TripJack's required YYYY-MM-DD and checks
     * them: check-in must be today or later (IST — TripJack rejects
     * "earlier than today"), and a stay needs at least one night (a
     * check-out on/before check-in is nudged to the next day, as the date
     * pickers would). Returns an error message instead of passing a bad
     * date through.
     *
     * @return array{0: ?string, 1: ?string, 2: ?string} [checkIn, checkOut, error]
     */
    protected function normalizeStayDates(?string $checkIn, ?string $checkOut): array
    {
        if (! $checkIn || ! $checkOut) {
            return [$checkIn ?: null, $checkOut ?: null, null];
        }

        // Strict: the date must read back exactly as given, so overflow like
        // "2026-02-31" (which PHP would roll into March) is rejected.
        $parse = function (string $value): ?\Illuminate\Support\Carbon {
            $value = trim($value);
            foreach (['Y-m-d', 'd/m/Y', 'd-m-Y'] as $format) {
                try {
                    $date = \Illuminate\Support\Carbon::createFromFormat('!'.$format, $value, 'Asia/Kolkata');
                } catch (\Throwable) {
                    continue;
                }
                if ($date && $date->format($format) === $value) {
                    return $date;
                }
            }

            return null;
        };

        $in = $parse($checkIn);
        $out = $parse($checkOut);

        if (! $in || ! $out) {
            return [null, null, 'Please choose valid check-in and check-out dates.'];
        }

        if ($in->lt(now('Asia/Kolkata')->startOfDay())) {
            return [$in->format('Y-m-d'), $out->format('Y-m-d'), 'Check-in can’t be in the past — please choose a date from today onwards.'];
        }

        // Said plainly rather than quietly corrected, so the guest knows
        // which dates are being priced.
        if ($out->lessThanOrEqualTo($in)) {
            return [$in->format('Y-m-d'), $out->format('Y-m-d'), 'Check-out must be at least one day after check-in — please choose your dates again.'];
        }

        // TripJack refuses longer stays; say so before asking it.
        if ($in->diffInDays($out) > self::HOTEL_MAX_NIGHTS) {
            return [$in->format('Y-m-d'), $out->format('Y-m-d'), 'You can book up to '.self::HOTEL_MAX_NIGHTS.' nights at a time — for a longer stay, please make two bookings or contact our team.'];
        }

        return [$in->format('Y-m-d'), $out->format('Y-m-d'), null];
    }

    protected function parseChildAges(string $raw): array
    {
        return collect(explode(',', $raw))
            ->map(fn ($v) => trim($v))
            ->filter(fn ($v) => $v !== '' && is_numeric($v))
            // Out-of-range ages are kept as typed; hotelSearchInput() refuses them.
            ->map(fn ($v) => (int) $v)
            ->values()
            ->all();
    }

    /**
     * @param  int[]  $childAges  Flat pool of real child ages (0-17), consumed
     *                            in order as rooms are filled. TripJack requires
     *                            a real age per child (errors 6528-6530 otherwise)
     *                            and child-rate eligibility can depend on it —
     *                            never guess/hardcode an age.
     * @return array<int, array{adults:int, children?:int, childAge?:int[]}>
     */
    protected function distributeGuestsAcrossRooms(int $adults, int $children, int $roomCount, array $childAges = []): array
    {
        $rooms = [];
        $remainingAdults = $adults;
        $remainingChildren = $children;
        $ageQueue = array_values($childAges);

        for ($i = 0; $i < $roomCount; $i++) {
            $roomsLeft = $roomCount - $i;
            $roomAdults = max(1, (int) ceil($remainingAdults / $roomsLeft));
            $roomChildren = (int) floor($remainingChildren / $roomsLeft);

            $room = ['adults' => $roomAdults];
            if ($roomChildren > 0) {
                $room['children'] = $roomChildren;
                $ages = array_splice($ageQueue, 0, $roomChildren);
                // Ages are never guessed: hotelSearchInput() rejects a search
                // without one age per child before anything reaches TripJack.
                // Without ages (only the guest-form slot counts need this),
                // childAge is left off rather than invented.
                if (count($ages) === $roomChildren) {
                    $room['childAge'] = array_map('intval', $ages);
                }
            }

            $rooms[] = $room;
            $remainingAdults -= $roomAdults;
            $remainingChildren -= $roomChildren;
        }

        return $rooms;
    }

    /**
     * Derives per-room {adults, children} slots for rendering the guest form
     * and building the Book request. Prefers TripJack's own confirmed
     * roomInfo[] from the reviewed option — the source of truth for exactly
     * how many travellers each room expects — over recomputing our own
     * even-split from the stored adults/children/rooms counts, which could
     * drift from what was actually reviewed and trigger
     * TRAVELLER_COUNT_MISMATCH (6509) at Book time.
     *
     * @return array<int, array{adults:int, children?:int}>
     */
    protected function roomSlotsFromDraft(array $draft): array
    {
        $roomInfo = $draft['option']['roomInfo'] ?? [];

        $hasReliableCounts = ! empty($roomInfo) && collect($roomInfo)->every(
            fn ($room) => array_key_exists('adults', $room) && (int) $room['adults'] > 0
        );

        if ($hasReliableCounts) {
            return collect($roomInfo)->map(function ($room) {
                $slot = ['adults' => (int) $room['adults']];
                if (! empty($room['children'])) {
                    $slot['children'] = (int) $room['children'];
                }

                return $slot;
            })->all();
        }

        // TripJack's roomInfo didn't include per-room adults/children (some
        // response variants omit it) — use the guest's own layout, else an even split.
        if (! empty($draft['room_config']) && ($own = self::parseRoomConfig($draft['room_config']))) {
            return array_map(fn ($r) => array_intersect_key($r, ['adults' => 1, 'children' => 1]), $own);
        }

        return $this->distributeGuestsAcrossRooms($draft['adults'], $draft['children'], $draft['rooms']);
    }

    /**
     * Adds TYTLUXE's customer price (TripJack's totalPrice + markup) and the
     * breakdown to one Detail/Review option, once, so every view reads it
     * rather than re-deriving it. mf/mft are carried for TripJack's
     * "show them as separate line items" rule — already inside totalPrice,
     * so display-only; they never change the markup.
     *
     * Also normalises deadlineDateTime: the docs put it under `cancellation`,
     * live Review responses put it on the option itself.
     */
    protected function withCustomerPricing(array $option, int $roomNights = 1): array
    {
        if (isset($option['pricing']['totalPrice'])) {
            $breakdown = HotelPricingService::price((float) $option['pricing']['totalPrice'], $roomNights);
            $breakdown['tripjack_mf'] = round((float) ($option['pricing']['mf'] ?? 0), 2);
            $breakdown['tripjack_mft'] = round((float) ($option['pricing']['mft'] ?? 0), 2);
            $option['pricing']['pricingBreakdown'] = $breakdown;
            $option['pricing']['customerPrice'] = $breakdown['customer_price'];

            // The strikethrough is in TripJack's raw terms — mark it up the
            // same way, or it's compared against (and shown below) a price
            // that already includes our margin.
            $strike = (float) ($option['pricing']['strikethrough'] ?? 0);
            $option['pricing']['customerStrikethrough'] = $strike > (float) $option['pricing']['totalPrice']
                ? HotelPricingService::price($strike, $roomNights)['customer_price']
                : null;
        }

        $option['deadlineDateTime'] ??= $option['cancellation']['deadlineDateTime'] ?? null;

        // Penalty slab times are IST with no offset; the app runs in UTC,
        // so parse them explicitly as IST. Free cancellation only counts if
        // its zero-penalty slab hasn't already ended.
        $now = now();
        $freeUntil = null;
        foreach ($option['cancellation']['penalties'] ?? [] as $slab) {
            $to = $this->parseIst($slab['to'] ?? null);
            if ((float) ($slab['amount'] ?? 1) <= 0 && $to && $to->isAfter($now)) {
                $freeUntil = $to;
                break;
            }
        }
        $option['cancellation']['freeCancelUntil'] = $freeUntil?->toIso8601String();

        [$option['inclusions'], $option['tariffNotes']] = \App\Support\TripJackInclusions::split((array) ($option['inclusions'] ?? []));

        return $option;
    }

    /** Parses a TripJack timestamp (IST, no offset) — null if unparseable. */
    protected function parseIst(?string $value): ?\Illuminate\Support\Carbon
    {
        if (! $value) {
            return null;
        }
        try {
            return \Illuminate\Support\Carbon::parse($value, 'Asia/Kolkata');
        } catch (\Throwable) {
            return null;
        }
    }

    protected function logTripjackFailure(string $logLevel, string $event, array $context): void
    {
        \App\Support\TripJackLog::failure($logLevel, $event, $context);
    }
}
