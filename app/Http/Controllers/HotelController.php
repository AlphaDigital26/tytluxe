<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Destination;
use App\Models\Hotel;
use App\Models\HotelArea;
use App\Jobs\SyncHotelRoomTypes;
use App\Services\HotelPricingService;
use App\Services\TripJack\Exceptions\TripJackApiException;
use App\Services\TripJack\Exceptions\TripJackException;
use App\Services\TripJack\TripJackClient;
use App\Services\TripJack\TripJackListingSearch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class HotelController extends Controller
{
    use Concerns\HotelSearchContext;

    public function hotels(Request $request, TripJackListingSearch $listingSearch, TripJackClient $client)
    {
        // Sent by the "Searching" screen (hotels-searching): the results are
        // wanted now. Dropped here so page and filter links don't carry it.
        $fromSearchScreen = $request->query->has('searching');
        $request->query->remove('searching');

        $input = $this->hotelSearchInput($request);
        [$checkIn, $checkOut] = [$input['checkIn'], $input['checkOut']];
        $destinationQuery = trim((string) $request->query('destination', ''));
        // A specific property picked from the search bar's autocomplete
        // (see hotelSearchSuggestions()) — shows just that one hotel as a
        // listing card rather than jumping straight to its detail page, so
        // the guest still lands on a search result they can click into.
        $hotelSlug = trim((string) $request->query('hotel', ''));
        $adults = $input['adults'];
        $children = $input['children'];
        $roomCount = $input['roomCount'];
        $nationality = $input['nationality'];
        $residence = $input['residence'];
        // Accepts a single value (pre-search "More Options" pill), a
        // comma-separated string (the post-search sidebar's multi-select
        // checkboxes sync into one hidden field), or an array — star rating
        // filtering itself happens entirely client-side (see hotels.blade.php),
        // this is only used to restore checked/selected state on page load.
        $minRatingRaw = $request->query('min_rating', []);
        $minRatings = collect(is_array($minRatingRaw) ? $minRatingRaw : explode(',', (string) $minRatingRaw))
            ->map(fn ($v) => (int) trim((string) $v))
            ->filter(fn ($v) => $v > 0)
            ->unique()
            ->values()
            ->all();
        $minRating = $minRatings[0] ?? 0;
        $childAges = $input['childAges'];
        $roomConfig = $input['roomConfig'];

        // Home page "Find Your Perfect Stay" tiles: /hotels?category=beach_resort
        // lists every hotel the admin put in that category (any city), and
        // narrows a destination search to it.
        $categoryTitles = [
            'beach_resort' => 'Beach Resorts',
            'city_luxury' => 'City Luxury Hotels',
            'honeymoon' => 'Honeymoon Stays',
            'family_friendly' => 'Family Friendly',
        ];
        $category = array_key_exists((string) $request->query('category'), $categoryTitles) ? (string) $request->query('category') : null;
        $categoryTitle = $category ? $categoryTitles[$category] : null;

        $hasSearched = $request->has('destination') || $request->has('hotel') || $request->has('check_in') || $request->has('min_rating') || $category !== null;
        // A home page tile with no dates: price its hotels for tonight
        // (today → tomorrow), so guests see real prices, not "Enquire".
        $categoryOnly = $category !== null && $destinationQuery === '' && $hotelSlug === '';
        if ($categoryOnly && ! $checkIn && ! $checkOut && ! $request->has('check_in')) {
            $checkIn = now()->toDateString();
            $checkOut = now()->addDay()->toDateString();
        }
        $searchActive = ($destinationQuery !== '' || $hotelSlug !== '' || $categoryOnly) && $checkIn && $checkOut;
        $searchDestination = null;
        // The cities searched: one, or every city of a state ("Goa").
        $searchDestinationIds = [];
        // An area of a city ("Dadar West"): hotels whose address mentions it.
        $searchArea = null;
        // An area or landmark from the map ("Delhi Aerocity"): hotels within 5 km.
        $searchPlace = null;
        $liveOptions = collect();
        $searchError = null;

        $hotels = collect();
        $hotelsPage = null;

        // One property picked from the search bar (or its name typed in the
        // destination box): its city is searched, but only it is listed.
        $singleHotel = null;

        if ($hasSearched) {
            if ($hotelSlug !== '') {
                $singleHotel = Hotel::visibleOnWebsite()->where('slug', $hotelSlug)->first();
                if ($singleHotel) {
                    $searchDestination = $singleHotel->destination;
                    $destinationQuery = $singleHotel->title;
                } else {
                    $searchError = 'We couldn\'t find that property any more — it may have been removed.';
                }
            } elseif ($destinationQuery !== '') {
                // A city picked from the dropdown comes with its exact address
                // (two cities can share a name: Udaipur, Rajasthan / Tripura).
                $pickedSlug = trim((string) $request->query('dest', ''));
                if ($state = $this->stateSearch($pickedSlug) ?? $this->countrySearch($pickedSlug)) {
                    [$searchDestination, $searchDestinationIds] = $state;
                } elseif ($area = $this->areaSearch($pickedSlug)) {
                    [$searchDestination, $searchDestinationIds, $searchArea] = $area;
                } elseif ($placeHit = $this->placeSearch($pickedSlug)) {
                    [$searchDestination, $searchDestinationIds, $searchPlace] = $placeHit;
                }
                $searchDestination ??= $pickedSlug !== '' ? Destination::active()->where('slug', $pickedSlug)->first() : null;

                // A state's name typed without picking ("Goa"): the whole
                // state, unless a city has exactly that name.
                if (! $searchDestination && ! Destination::active()->whereRaw('LOWER(name) = ?', [mb_strtolower($destinationQuery)])->exists()) {
                    $stateRow = Destination::active()->whereRaw('LOWER(state) = ?', [mb_strtolower($destinationQuery)])->first(['state', 'country'])
                        // A word of a state's name ("Kashmir" → Jammu and Kashmir).
                        ?? Destination::active()->where('state', 'LIKE', '% '.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $destinationQuery))->first(['state', 'country']);
                    if ($stateRow && ($state = $this->stateSearch(self::stateKey($stateRow->state, $stateRow->country)))) {
                        [$searchDestination, $searchDestinationIds] = $state;
                    }
                }

                // Another name for a city ("Banaras" → Varanasi, "Bombay" → Mumbai).
                if (! $searchDestination && ($aliases = self::aliasCities($destinationQuery))) {
                    $searchDestination = Destination::active()->whereIn('name', $aliases)
                        ->withCount('hotelsOnWebsite')->orderByDesc('hotels_on_website_count')->first();
                }

                $likeTyped = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $destinationQuery);
                $searchDestination ??= Destination::active()
                    ->where(function ($q) use ($destinationQuery, $likeTyped) {
                        // Name or a word of it starts with what was typed
                        // ("ncr" must not find "San Pancrazio").
                        $q->where('slug', Str::slug($destinationQuery))
                            ->orWhere('name', 'LIKE', $likeTyped.'%')
                            ->orWhere('name', 'LIKE', '% '.$likeTyped.'%');
                    })
                    // "Goa" finds Goa before a city that merely contains "goa".
                    ->orderByRaw('CASE WHEN slug = ? THEN 0 WHEN LOWER(name) = ? THEN 1 WHEN name LIKE ? THEN 2 ELSE 3 END', [Str::slug($destinationQuery), mb_strtolower($destinationQuery), $destinationQuery.'%'])
                    ->withCount('hotelsOnWebsite')->orderByDesc('hotels_on_website_count')
                    ->first();

                // A country typed in full ("Thailand").
                if (! $searchDestination && ($country = Destination::active()->whereRaw('LOWER(country) = ?', [mb_strtolower($destinationQuery)])->value('country'))) {
                    [$searchDestination, $searchDestinationIds] = $this->countrySearch(self::countryKey($country)) ?? [null, []];
                }

                // An area or landmark typed without picking it ("Baga"):
                // the one of that name with most hotels nearby.
                if (! $searchDestination && mb_strlen($destinationQuery) >= 3) {
                    $typedPlace = HotelArea::searchable()->whereRaw('LOWER(name) = ?', [mb_strtolower($destinationQuery)])->orderByDesc('hotels_nearby')->first()
                        ?? HotelArea::searchable()->where('name', 'LIKE', $likeTyped.'%')->orderByDesc('hotels_nearby')->first();
                    if ($typedPlace && ($placeHit = $this->placeSearch($typedPlace->searchKey()))) {
                        [$searchDestination, $searchDestinationIds, $searchPlace] = $placeHit;
                    }
                }

                // An area of a city ("Dadar", "Andheri"): the city where most
                // hotels' addresses mention it.
                if (! $searchDestination && mb_strlen($destinationQuery) >= 3 && ! Hotel::visibleOnWebsite()->where('title', $destinationQuery)->exists()) {
                    $areaCity = Hotel::visibleOnWebsite()
                        ->where(fn ($h) => $h->where('address', 'LIKE', $likeTyped.'%')->orWhere('address', 'LIKE', '% '.$likeTyped.'%'))
                        ->selectRaw('destination_id, COUNT(*) AS n')->groupBy('destination_id')->orderByDesc('n')->value('destination_id');
                    if ($areaCity && ($area = $this->areaSearch(self::areaKey((int) $areaCity, Str::title($destinationQuery))))) {
                        [$searchDestination, $searchDestinationIds, $searchArea] = $area;
                    }
                }

                if (! $searchDestination) {
                    $singleHotel = $this->hotelByTypedName($destinationQuery);
                    $searchDestination = $singleHotel?->destination;
                }
                if (! $searchDestination) {
                    $searchError = "We don't have hotels in \"{$destinationQuery}\" yet.";
                }
            } elseif (! $category) {
                $searchError = 'Please choose a destination to see hotels.';
            }
        }
        if ($searchDestination && $searchDestinationIds === []) {
            $searchDestinationIds = [$searchDestination->id];
        }
        $this->recordSearch($request, $destinationQuery, $searchDestination, $singleHotel);

        // TripJack-style search: price the whole city once, keep only hotels with
        // live availability, then filter/sort/paginate that full result server-side
        // so every filter spans all pages. Only one page of models is ever loaded —
        // big cities have thousands of hotels, and loading them all with their
        // images exhausts PHP's 512MB memory limit.
        $filters = [
            'name' => trim((string) $request->query('name', '')),
            'free_cancel' => $request->boolean('free_cancel'),
            // TYT Select: the hotels staff hand-picked (admin's "TYT Select" switch, is_featured).
            'tyt_select' => $request->boolean('tyt_select'),
            'max_price' => (int) $request->query('max_price', 0),
            'meals' => collect(explode(',', (string) $request->query('meal', '')))
                ->map(fn ($v) => trim($v))
                ->intersect(['room', 'breakfast', 'half', 'full'])
                ->values()
                ->all(),
        ];
        $sort = in_array($request->query('sort'), ['popular', 'price_asc', 'price_desc', 'stars'], true)
            ? $request->query('sort')
            : 'popular';
        $starCounts = collect();
        $livePriced = false;

        if ($searchDestination || $category) {
            if ($categoryOnly && $searchActive && ! $input['error']) {
                // Category only, every city: price just this collection's hotels.
                $searchDestinationIds = Hotel::visibleOnWebsite()->where('category', $category)->whereNotNull('tripjack_hotel_id')->distinct()->pluck('destination_id')->all();
                // Nothing to price (empty collection, or only hand-added hotels): just list them.
                $searchActive = $searchDestinationIds !== [];
            }
            if (! $searchDestination && ! $categoryOnly) {
                // (unreachable: a category is always set here without a city)
            } elseif ($input['error'] && ($searchActive || $request->has('check_in'))) {
                // Invalid search (past date, too many guests per room, missing
                // child age, …): say exactly what to change, and don't send
                // TripJack a request it would reject. The destination's hotels
                // are still listed below.
                $searchError = $input['error'];
            } elseif ($searchActive) {
                $rooms = $this->roomsForSearch($input);
                $cityArgs = [$searchDestinationIds, $checkIn, $checkOut, $rooms, $nationality, $singleHotel, $categoryOnly ? $category : null, $searchArea, $searchPlace];

                // A search not priced yet takes TripJack several seconds: show
                // a "Searching" screen at once, which asks again with
                // ?searching=1 (this code, without the screen) and keeps
                // showing until the results arrive, instead of a blank page.
                if (config('services.tripjack.search_screen') && ! $fromSearchScreen && ! self::isBot($request)
                    && ! Cache::has($this->cityListingCacheKey(...$cityArgs))) {
                    return response()->view('pages.hotels-searching', [
                        'place' => $searchPlace?->name ?? $searchArea ?? $singleHotel?->title ?? $searchDestination?->name ?? $categoryTitle ?? 'your destination',
                        'checkIn' => $checkIn, 'checkOut' => $checkOut, 'adults' => $adults, 'children' => $children, 'roomCount' => $roomCount,
                        'resultsUrl' => $request->fullUrlWithQuery(['searching' => 1]),
                    ])->header('Cache-Control', 'no-store, private');
                }

                try {
                    $result = $this->cityListingSearch($listingSearch, $searchDestinationIds, $checkIn, $checkOut, $rooms, $nationality, $singleHotel, $categoryOnly ? $category : null, $searchArea, $searchPlace);
                    $liveOptions = $result['options'];
                    $livePriced = $liveOptions->isNotEmpty();

                    if (! $livePriced) {
                        // TripJack returned a normal 200 with zero priced
                        // options across the whole city — not a request
                        // failure (that's caught below), just no live
                        // inventory for this exact search right now. Logged
                        // distinctly so a full outage is visible in monitoring,
                        // and the visitor is told plainly.
                        Log::channel('tripjack')->info('listing_search_zero_priced', [
                            'destination_id' => $searchDestinationIds[0] ?? null,
                            'destination_ids' => $searchDestinationIds,
                            'check_in' => $checkIn,
                            'check_out' => $checkOut,
                            'correlationId' => $result['correlationId'],
                        ]);
                        $searchError = 'Live pricing is temporarily unavailable for these dates. The properties below are available to book — enquire and our team will confirm the best rate for you.';
                    }

                    session(['tripjack_search' => [
                        'correlationId' => $result['correlationId'],
                        'destination_id' => $searchDestinationIds[0] ?? null,
                        'destination_ids' => $searchDestinationIds,
                        'check_in' => $checkIn,
                        'check_out' => $checkOut,
                        'adults' => $adults,
                        'children' => $children,
                        'rooms' => $roomCount,
                        'nationality' => $nationality,
                        'residence' => $residence,
                        'child_ages' => $childAges,
                        'room_config' => $input['roomConfig'],
                        // TripJack's search id can't be renewed: once it's this
                        // old, the hotel page starts a new search (see hotelDetails).
                        'searched_at' => now()->timestamp,
                    ]]);
                } catch (TripJackException $e) {
                    Log::channel('tripjack')->warning('listing_search_failed', [
                        'message' => $e->getMessage(),
                        'status' => $e instanceof TripJackApiException ? $e->status : null,
                        'errorCode' => $e instanceof TripJackApiException ? $e->errorCode : null,
                    ]);
                    // A 400 means TripJack rejected the search itself (e.g. a
                    // restricted nationality) — tell the guest what was wrong
                    // instead of implying an outage. "Sold out" (seen live,
                    // 2026-12-21, not as a 400) is no outage either.
                    $searchError = match (true) {
                        $e instanceof TripJackApiException && stripos($e->getMessage(), 'sold out') !== false => $singleHotel
                            ? 'This hotel is sold out for these dates and guests. Please try different dates, or enquire and our team will look for availability.'
                            : 'All hotels here are sold out for these dates and guests. Please try different dates, or enquire and our team will look for availability.',
                        $e instanceof TripJackApiException && (int) $e->status === 400 => 'We couldn’t search with these details: '.preg_replace('/^.*?:\s*/', '', $e->getMessage()),
                        default => 'Live pricing is temporarily unavailable for this search. Showing our curated listing instead — enquire for the latest rates.',
                    };
                }
            }

            $query = Hotel::query()
                ->visibleOnWebsite()
                ->when($searchDestination, fn ($q) => $q->whereIn('destination_id', $searchDestinationIds))
                ->when($category, fn ($q) => $q->where('category', $category))
                ->when($searchArea, fn ($q) => $q->where('address', 'LIKE', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $searchArea).'%'))
                ->when($searchPlace, fn ($q) => HotelArea::whereNear($q, $searchPlace->lat, $searchPlace->lng))
                ->when($singleHotel, fn ($q) => $q->whereKey($singleHotel->id))
                ->when($filters['name'] !== '', fn ($q) => $q->where('title', 'LIKE', '%'.$filters['name'].'%'))
                ->when($filters['tyt_select'], fn ($q) => $q->where('is_featured', true));

            // Price/meal/cancellation only exist on live options, so they narrow
            // the hid set; without live prices the whole catalogue is listed.
            if ($livePriced) {
                $matchingHids = $liveOptions->filter(function (array $option) use ($filters) {
                    $price = (float) ($option['customerPrice'] ?? 0);
                    $meal = Str::slug($option['mealBasis'] ?? 'none');

                    return ($filters['max_price'] <= 0 || ($price > 0 && $price <= $filters['max_price']))
                        && (! $filters['free_cancel'] || ($option['isRefundable'] ?? false))
                        && (empty($filters['meals']) || collect($filters['meals'])->contains(fn ($m) => str_contains($meal, $m)));
                })->keys()->all();

                $query->whereIn('tripjack_hotel_id', $matchingHids);
            }

            $starCounts = (clone $query)
                ->selectRaw('star_rating, COUNT(*) AS total')
                ->groupBy('star_rating')
                ->pluck('total', 'star_rating');

            $query->when($minRatings, fn ($q) => $q->whereIn('star_rating', $minRatings));
            $withCardData = ['destination', 'amenities', 'images' => Hotel::visibleImagesConstraint()];

            if (in_array($sort, ['price_asc', 'price_desc'], true) && $livePriced) {
                // Prices live in the cached TripJack result, not the DB, so order
                // the lightweight id list in PHP and load just this page's models.
                $ordered = (clone $query)->get(['id', 'tripjack_hotel_id'])
                    ->sortBy(fn ($h) => (float) ($liveOptions->get((string) $h->tripjack_hotel_id)['customerPrice'] ?? 0), SORT_REGULAR, $sort === 'price_desc')
                    ->pluck('id')
                    ->values();
                $perPage = 30;
                $page = \Illuminate\Pagination\Paginator::resolveCurrentPage();
                $pageIds = $ordered->slice(($page - 1) * $perPage, $perPage)->values();
                $pageHotels = Hotel::with($withCardData)->whereIn('id', $pageIds)->get()
                    ->sortBy(fn ($h) => $pageIds->search($h->id))
                    ->values();

                $hotelsPage = new \Illuminate\Pagination\LengthAwarePaginator($pageHotels, $ordered->count(), $perPage, $page, [
                    'path' => $request->url(),
                    'query' => $request->query(),
                ]);
            } else {
                if ($sort === 'stars') {
                    $query->orderByDesc('star_rating')->orderByDesc('rating_score')->orderByDesc('review_count');
                } elseif ($searchPlace) {
                    // Near an area or landmark: TYT Select first, then closest.
                    HotelArea::orderByDistance($query->orderByDesc('is_featured'), $searchPlace->lat, $searchPlace->lng);
                } else {
                    // Most Popular: TYT Select hotels first, then most booked on this
                    // site. Cancelled bookings still count (they were paid for);
                    // failed or abandoned checkouts don't. Price and star sorts
                    // don't lift TYT Select: cheapest first means cheapest first.
                    $query->withCount(['bookings as times_booked' => fn ($q) => $q->whereIn('status', ['confirmed', 'cancelled'])])
                        ->orderByDesc('is_featured')
                        ->orderByDesc('times_booked')
                        ->orderByDesc('star_rating')
                        ->orderByDesc('rating_score')
                        ->orderByDesc('review_count');
                }

                $hotelsPage = $query->with($withCardData)
                    ->orderBy('id')
                    ->paginate(30)
                    ->withQueryString();
            }

            if ($hotelsPage->currentPage() > $hotelsPage->lastPage()) {
                return redirect($hotelsPage->url($hotelsPage->lastPage()));
            }

            $hotels = $hotelsPage->getCollection();

            // Fetch room photos now for the hotels shown, so they are there
            // when the guest opens one (queued; most need nothing).
            if ($searchActive) {
                \App\Jobs\PrefetchRoomPhotos::dispatchFor($hotels);
            }
        }
        $nationalities = $this->tripjackNationalities($client);
        $destinations = $this->hotelSearchDestinations();

        return view('pages.hotels', compact(
            'hotels', 'hotelsPage', 'liveOptions', 'searchActive', 'hasSearched', 'searchError',
            'destinationQuery', 'checkIn', 'checkOut', 'adults', 'children', 'roomCount', 'childAges', 'roomConfig',
            'nationality', 'residence', 'nationalities', 'minRating', 'minRatings', 'destinations',
            'filters', 'starCounts', 'livePriced', 'sort', 'searchDestination', 'category', 'categoryTitle', 'searchPlace'
        ));
    }

    /**
     * Counts what a guest searched and what it opened (admin → Hotels →
     * Searches). Page 2, a filter or a new sort reloads the same search: it
     * is counted once (HotelSearch::SAME_SEARCH_MINUTES). Not for bots.
     */
    private function recordSearch(Request $request, string $typed, ?Destination $found, ?Hotel $hotel): void
    {
        if ($typed === '' || self::isBot($request)) {
            return;
        }
        try {
            [$target, $label] = match (true) {
                $hotel !== null => ['hotel:'.$hotel->id, $hotel->title.($hotel->destination ? ', '.trim($hotel->destination->name) : '')],
                $found === null => ['', null],
                // A real city; states, countries, areas and places are stand-ins keyed by their slug.
                $found->exists => ['city:'.$found->id, implode(', ', array_filter([trim($found->name), trim((string) $found->state)]))],
                default => [(string) $found->slug, trim($found->name)],
            };
            // A hotel picked from the box: its name is what was "typed".
            \App\Models\HotelSearch::record($typed, $target, $label);
        } catch (\Throwable $e) {
            // Counting must never break the search itself.
            Log::warning('hotel_search_record_failed', ['error' => Str::limit($e->getMessage(), 200)]);
        }
    }

    private static function isBot(Request $request): bool
    {
        $agent = (string) $request->userAgent();

        return $agent === '' || (bool) preg_match('/bot|crawl|spider|slurp|preview|fetch|curl|wget|python|headless|lighthouse/i', $agent);
    }

    /**
     * A hotel whose name was typed in the destination box instead of picked
     * from the suggestions: an exact title match, else the only partial one.
     */
    protected function hotelByTypedName(string $typed): ?Hotel
    {
        $exact = Hotel::visibleOnWebsite()->where('title', $typed)->first();
        if ($exact) {
            return $exact;
        }
        $matches = Hotel::visibleOnWebsite()->where('title', 'LIKE', '%'.$typed.'%')->limit(2)->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /**
     * Whole-city live pricing, cached per visitor so filtering, paging and
     * infinite scroll reuse one TripJack search. Per visitor, not shared: the
     * cached correlationId carries through that guest's Detail/Review/Book calls.
     *
     * @return array{correlationId: string, options: \Illuminate\Support\Collection<string, array>}
     */
    /**
     * Most hotels priced in one search (best rated first). TripJack takes 100
     * per request and we send 10 at a time, so 1,000 is one round (~12-15 s);
     * 2,000 was two rounds back to back (~28 s) — guests gave up waiting.
     */
    private const STATE_SEARCH_MAX_HOTELS = 1000;

    /** @param  array<int>  $destinationIds  one city, or every city of a state */
    /** Per visitor: TripJack's search id belongs to one guest's search journey. */
    private function cityListingCacheKey(array $destinationIds, string $checkIn, string $checkOut, array $rooms, string $nationality, ?Hotel $only = null, ?string $category = null, ?string $area = null, ?HotelArea $place = null): string
    {
        return 'hotel_city_search:'.session()->getId().':'.md5(json_encode([$destinationIds, $checkIn, $checkOut, $rooms, $nationality, $only?->id, $category, $area, $place?->id]));
    }

    private function cityListingSearch(TripJackListingSearch $listingSearch, array $destinationIds, string $checkIn, string $checkOut, array $rooms, string $nationality, ?Hotel $only = null, ?string $category = null, ?string $area = null, ?HotelArea $place = null): array
    {
        $cacheKey = $this->cityListingCacheKey($destinationIds, $checkIn, $checkOut, $rooms, $nationality, $only, $category, $area, $place);

        if ($cached = Cache::get($cacheKey)) {
            return ['correlationId' => $cached['correlationId'], 'options' => collect($cached['options'])];
        }

        // One property: price just that hotel, not the whole city.
        $hids = Hotel::visibleOnWebsite()
            ->whereIn('destination_id', $destinationIds)
            ->when($only, fn ($q) => $q->whereKey($only->id))
            // A home page collection: only its hotels, not their whole cities.
            ->when($category, fn ($q) => $q->where('category', $category))
            // An area: only hotels whose address mentions it.
            ->when($area, fn ($q) => $q->where('address', 'LIKE', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $area).'%'))
            // An area or landmark: only hotels within 5 km, the closest if there are very many.
            ->when($place, fn ($q) => HotelArea::orderByDistance(HotelArea::whereNear($q, $place->lat, $place->lng), $place->lat, $place->lng)->limit(self::STATE_SEARCH_MAX_HOTELS))
            ->whereNotNull('tripjack_hotel_id')
            ->when(! $place && ! $only, fn ($q) => $q->orderByRaw('star_rating IS NULL')->orderByDesc('star_rating')->orderBy('id')->limit(self::STATE_SEARCH_MAX_HOTELS))
            ->pluck('tripjack_hotel_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $result = $listingSearch->searchCity($hids, $checkIn, $checkOut, $rooms, nationality: $nationality);

        if ($result['batches'] > 0 && $result['failedBatches'] === $result['batches']) {
            $first = $result['firstError'] ?? null;
            if ($first) {
                // Carries TripJack's own status/reason (e.g. a 400 for a search
                // it rejects) so hotels() can tell the guest what to change.
                throw new TripJackApiException("Listing rejected: {$first['message']}", status: (int) $first['status'], errorCode: $first['errorCode'] ? (string) $first['errorCode'] : null);
            }
            throw new TripJackException('Every listing batch failed for destination(s) '.implode(',', $destinationIds));
        }

        if ($result['failedBatches'] > 0) {
            Log::channel('tripjack')->warning('city_listing_partial_failure', [
                'destination_ids' => $destinationIds,
                'batches' => $result['batches'],
                'failed' => $result['failedBatches'],
                'correlationId' => $result['correlationId'],
            ]);
        }

        // A partial result is cached only briefly so missing batches get retried soon.
        Cache::put($cacheKey, [
            'correlationId' => $result['correlationId'],
            'options' => $result['options']->all(),
        ], $result['failedBatches'] > 0 ? now()->addMinutes(2) : now()->addMinutes(15));

        return ['correlationId' => $result['correlationId'], 'options' => $result['options']];
    }

    /**
     * "Don't see your destination? Let us know" — saves the place the guest
     * typed for the team (Admin → Destination requests).
     */
    public function requestDestination(Request $request)
    {
        $data = $request->validate(['query' => ['required', 'string', 'min:2', 'max:100']]);
        \App\Models\DestinationRequest::record(strip_tags($data['query']), auth()->id());

        return response()->json(['ok' => true, 'message' => "Thanks! We've received your request and will review this destination."]);
    }

    /**
     * Powers the search bar's "city, area or property" autocomplete — matching
     * hotel titles as the guest types, alongside the destinations list already
     * rendered server-side. Kept separate from hotels() (and only queried via
     * AJAX once the guest has typed 2+ characters) rather than shipping every
     * hotel's title into the page up front, which would bloat every page load
     * just to support an autocomplete that's rarely all scrolled through.
     */
    public function hotelSearchSuggestions(Request $request)
    {
        $query = trim((string) $request->query('q', ''));

        if (mb_strlen($query) < 2) {
            return response()->json(['destinations' => [], 'hotels' => []]);
        }

        $q = mb_strtolower($query);

        // The same few words are typed by many guests: keep each answer for
        // 10 minutes so the box fills at once.
        $started = microtime(true);
        $built = false;
        $answer = \Illuminate\Support\Facades\Cache::remember('hotel-suggest:v5:'.Hotel::visibilityVersion().':'.md5($q), 600, function () use ($query, $q, &$built) {
            $built = true;

            return $this->buildSearchSuggestions($query, $q);
        });
        $this->logSlowSuggestion($query, $started, $built);

        // Nothing to suggest: a place the website may be missing (admin → Hotels → Searches).
        if ($answer['destinations'] === [] && $answer['hotels'] === [] && ! self::isBot($request)) {
            try {
                \App\Models\HotelSearch::recordNothingSuggested($query);
            } catch (\Throwable $e) {
                Log::warning('hotel_search_record_failed', ['error' => Str::limit($e->getMessage(), 200)]);
            }
        }

        return response()->json($answer);
    }

    /** Steps of the last buildSearchSuggestions() and how long each took (ms), for the slow-search log. */
    private array $suggestSteps = [];

    /** Over this many ms, a search-box answer is written to the log with where the time went. */
    public const SLOW_SUGGEST_MS = 1000;

    private function suggestStep(string $name, float $since): void
    {
        $this->suggestSteps[$name] = (int) round((microtime(true) - $since) * 1000);
    }

    /** A slow search-box answer: what was typed and which step took the time (storage/logs/laravel.log, "hotel_suggest_slow"). */
    private function logSlowSuggestion(string $query, float $started, bool $built): void
    {
        $ms = (int) round((microtime(true) - $started) * 1000);
        if ($ms < self::SLOW_SUGGEST_MS) {
            return;
        }
        Log::warning('hotel_suggest_slow', [
            'q' => Str::limit($query, 60),
            'ms' => $ms,
            'from_cache' => ! $built,
            'steps' => $this->suggestSteps,
            'engine' => \App\Services\Search\HotelSearchIndex::configured() ? 'meilisearch' : 'mysql',
        ]);
    }

    /**
     * "taj mus" → "+taj* +mus*" for MySQL's full-text search: every word,
     * each as a word start. Words under 3 letters are not in the index
     * (innodb_ft_min_token_size), nor are common words like "the".
     */
    private static function fullTextTerms(string $query): string
    {
        $skip = ['the', 'and', 'for', 'with', 'from', 'into', 'about', 'that', 'this', 'are', 'was', 'were', 'you', 'not', 'will', 'its', 'how', 'what', 'when', 'where', 'who', 'com', 'www'];
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_filter($words, fn ($w) => mb_strlen($w) >= 3 && ! in_array($w, $skip, true));

        return implode(' ', array_map(fn ($w) => '+'.$w.'*', array_slice(array_values($words), 0, 5)));
    }

    /** @return array{destinations: array<int, array<string, mixed>>, hotels: array<int, array<string, mixed>>} */
    private function buildSearchSuggestions(string $query, string $q): array
    {
        $this->suggestSteps = [];
        $t = microtime(true);
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $query);

        // Cities first, best match on top (like TripJack): "Goa" exactly,
        // then names starting with it, then a word starting with it, then
        // states/countries ("Rajasthan" lists Jaipur, Udaipur…), busiest first.
        // Hotels per city, counted in ONE grouped query and kept 10 minutes,
        // instead of a count per city on every keystroke.
        // Same rules as Hotel::visibleOnWebsite(), so "120 hotels" in the box
        // matches the count on the results page.
        // Fresh for 10 minutes; for a week after that the saved counts are
        // used at once and refreshed after the answer is sent, so a guest
        // waits for this whole-table count only after a city is switched on
        // or off, or the cache is cleared (it took ~1 minute under load).
        $hotelCounts = Cache::flexible('hotel-suggest:counts:v2:'.Hotel::visibilityVersion(), [600, 7 * 86400], fn () => Hotel::where('is_active', true)
            ->where(fn ($s) => $s->whereIn('star_rating', Hotel::allowedStarRatings())->orWhereNull('star_rating'))
            ->groupBy('destination_id')->selectRaw('destination_id, COUNT(*) AS n')->pluck('n', 'destination_id')->map(fn ($n) => (int) $n)->all());
        // The switched-on cities among them: worked out once an hour, not for
        // every new word (it took 0.3 s with thousands of cities, live 2026-12-28).
        $citiesWithHotels = collect(Cache::flexible('hotel-suggest:cities:'.Hotel::visibilityVersion(), [600, 7 * 86400], fn () => Destination::active()->whereIn('id', array_keys($hotelCounts))->pluck('id')->all()));
        $activeSet = array_flip($citiesWithHotels->all());

        // Hotels per state and per country (keys lower-case, as stateSearch()
        // and countrySearch() match them).
        $regionCounts = Cache::flexible('hotel-suggest:region-counts:'.Hotel::visibilityVersion(), [600, 7 * 86400], function () use ($hotelCounts, $citiesWithHotels) {
            $states = $countries = [];
            foreach (Destination::whereIn('id', $citiesWithHotels)->get(['id', 'state', 'country']) as $d) {
                $n = $hotelCounts[$d->id] ?? 0;
                $country = mb_strtolower(trim((string) $d->country));
                if (trim((string) $d->state) !== '') {
                    $key = mb_strtolower(trim($d->state)).'|'.$country;
                    $states[$key] = ($states[$key] ?? 0) + $n;
                }
                if ($country !== '') {
                    $countries[$country] = ($countries[$country] ?? 0) + $n;
                }
            }

            return ['states' => $states, 'countries' => $countries];
        });

        $this->suggestStep('counts', $t);
        $t = microtime(true);
        $popular = \App\Services\Search\HotelSearchIndex::bookedCounts();
        // What guests open most from this box (after bookings, which count more).
        $picks = \App\Models\HotelSearch::pickCounts();

        // Other names for a city ("banaras" → Varanasi, "ncr" → Delhi, Gurugram, Noida…).
        $aliasNames = array_map('mb_strtolower', self::aliasCities($q));

        // The search engine (Meilisearch: typos like "jaipr", hotels from 2
        // letters) picks the matching places and hotels when it is set up and
        // answering; otherwise ($engine null) MySQL finds them as before. The
        // ranking and the website's rules below are the same either way.
        $index = app(\App\Services\Search\HotelSearchIndex::class);
        $engine = $index->search($query);
        $this->suggestSteps['engine'] = $index->lastSearchMs;
        if ($engine === null && \App\Services\Search\HotelSearchIndex::configured()) {
            $this->suggestSteps['engine_failed'] = true; // Meilisearch did not answer: MySQL was used
        }

        // Cities: the name, or a word of it, starts with what was typed
        // ("ncr" must not find "San Pancrazio"); plus alias cities.
        $cityPos = $engine ? array_flip($engine['cityIds']) : [];
        // With the engine: just its cities (and alias cities), checked against
        // the switched-on list here; sending MySQL that whole list (thousands
        // of IDs) took 0.25 s.
        $destinations = ($engine
            ? Destination::whereIn('id', $engine['cityIds'])
                ->when($aliasNames, fn ($w) => $w->orWhereIn(\Illuminate\Support\Facades\DB::raw('LOWER(name)'), $aliasNames))
            : Destination::whereIn('id', $citiesWithHotels)->where(fn ($d) => $d->where('name', 'LIKE', $like.'%')
                    ->orWhere('name', 'LIKE', '% '.$like.'%')
                    // Cities of a matching state ("Kashmir" → Srinagar, Gulmarg…).
                    ->orWhere('state', 'LIKE', $like.'%')
                    ->orWhere('state', 'LIKE', '% '.$like.'%')
                    ->when($aliasNames, fn ($w) => $w->orWhereIn(\Illuminate\Support\Facades\DB::raw('LOWER(name)'), $aliasNames))))
            ->limit(200)
            ->get(['id', 'name', 'slug', 'state', 'country'])
            ->filter(fn ($d) => isset($activeSet[$d->id]))
            ->map(function ($d) use ($q, $aliasNames) {
                $alias = array_search(mb_strtolower(trim($d->name)), $aliasNames, true);
                $d->setAttribute('match_rank', $alias !== false ? 0 : self::matchRank($d->name, $q));
                $d->setAttribute('alias_pos', $alias === false ? 99 : $alias);

                return $d;
            })
            ->sortBy([
                fn ($a, $b) => $a->match_rank <=> $b->match_rank,
                fn ($a, $b) => $a->alias_pos <=> $b->alias_pos,
                // The search engine's order (it already weighs typos, bookings
                // and hotel counts); nothing when MySQL found them.
                fn ($a, $b) => ($cityPos[$a->id] ?? PHP_INT_MAX) <=> ($cityPos[$b->id] ?? PHP_INT_MAX),
                // Among equal matches: where guests book most, then search most, then most hotels.
                fn ($a, $b) => ($popular['cities'][$b->id] ?? 0) <=> ($popular['cities'][$a->id] ?? 0),
                fn ($a, $b) => ($picks['cities'][$b->id] ?? 0) <=> ($picks['cities'][$a->id] ?? 0),
                fn ($a, $b) => ($hotelCounts[$b->id] ?? 0) <=> ($hotelCounts[$a->id] ?? 0),
                fn ($a, $b) => strcmp($a->name, $b->name),
            ])
            ->take(6);
        $topCityIds = $destinations->pluck('id')->all();
        $destinations = $destinations->map(fn ($d) => self::destinationSuggestion($d) + ['type' => 'city', 'hotels' => $hotelCounts[$d->id] ?? 0, 'rank' => $d->match_rank, 'kind' => 2]);

        // Whole states ("Goa": TripJack has no city of that name, only
        // Panaji, Calangute…), so the state itself can be searched.
        $states = ($engine
            ? collect($engine['states'])->take(3)->map(fn ($s) => (object) ['state' => $s['name'], 'country' => $s['country']])
            : Destination::whereIn('id', $citiesWithHotels)
                ->whereNotNull('state')->where(fn ($s) => $s->where('state', 'LIKE', $like.'%')->orWhere('state', 'LIKE', '% '.$like.'%'))
                ->select('state', 'country')->distinct()->limit(3)->get())
            ->map(fn ($s) => [
                'name' => trim($s->state),
                'slug' => self::stateKey($s->state, $s->country),
                'state' => trim($s->state),
                'country' => $s->country,
                'subtitle' => 'State · all of '.trim($s->state).($s->country ? ', '.trim($s->country) : ''),
                'type' => 'state',
                'hotels' => $regionCounts['states'][mb_strtolower(trim($s->state)).'|'.mb_strtolower(trim((string) $s->country))] ?? 0,
                'rank' => self::matchRank($s->state, $q),
                'kind' => 1,
            ]);

        // Whole countries ("Thailand").
        $countries = ($engine
            ? collect($engine['countries'])->take(2)->map(fn ($c) => (object) ['country' => $c])
            : Destination::whereIn('id', $citiesWithHotels)
                ->whereNotNull('country')->where(fn ($s) => $s->where('country', 'LIKE', $like.'%')->orWhere('country', 'LIKE', '% '.$like.'%'))
                ->select('country')->distinct()->limit(2)->get())
            ->map(fn ($c) => [
                'name' => trim($c->country),
                'slug' => self::countryKey($c->country),
                'state' => null,
                'country' => trim($c->country),
                'subtitle' => 'Country · all of '.trim($c->country),
                'type' => 'country',
                'hotels' => $regionCounts['countries'][mb_strtolower(trim($c->country))] ?? 0,
                'rank' => self::matchRank($c->country, $q),
                'kind' => 0,
            ]);

        // Areas of a city ("Dadar West, Mumbai"), from hotel addresses: the
        // part of the address (between commas) where a word starts with
        // what was typed. Most hotels first.
        $this->suggestStep('cities', $t);
        $t = microtime(true);
        $areas = collect();
        if (mb_strlen($q) >= 3) {
            // With the search engine: the addresses of the hotels it matched
            // (it searches addresses too). The full-text search over every
            // hotel address took 3-36 s for short words ("the l", "the lo"),
            // live 2026-12-29: a prefix like "the*" matches most addresses.
            $addressHits = $engine
                ? ($engine['hotelIds'] ? Hotel::query()->where('is_active', true)->whereIn('id', $engine['hotelIds'])->get(['id', 'address', 'destination_id']) : collect())
                : (\Illuminate\Support\Facades\DB::getDriverName() === 'mysql' && ($terms = self::fullTextTerms($query)) !== ''
                ? Hotel::query()->where('is_active', true)->whereRaw('MATCH(title, address) AGAINST (? IN BOOLEAN MODE)', [$terms])->limit(400)->get(['id', 'address', 'destination_id'])
                : Hotel::query()->where('is_active', true)->where('address', 'LIKE', '%'.$like.'%')->limit(400)->get(['id', 'address', 'destination_id']));
            $wordStart = '/(^|[^\p{L}])'.preg_quote($q, '/').'/iu';
            $found = [];
            foreach ($addressHits as $h) {
                foreach (explode(',', (string) $h->address) as $part) {
                    $part = trim(preg_replace('/\s+/', ' ', $part));
                    if ($part === '' || mb_strlen($part) > 40 || preg_match('/\d{3,}/', $part) || ! preg_match($wordStart, $part)) {
                        continue;
                    }
                    $key = $h->destination_id.'|'.mb_strtolower($part);
                    $found[$key] ??= ['destination_id' => $h->destination_id, 'name' => $part, 'n' => 0];
                    $found[$key]['n']++;
                    break;
                }
            }
            $areaCities = Destination::whereIn('id', array_unique(array_column($found, 'destination_id')))->get(['id', 'name', 'state', 'country'])->keyBy('id');
            $areas = collect($found)
                ->filter(fn ($a) => isset($areaCities[$a['destination_id']]) && isset($activeSet[$a['destination_id']]))
                // Not the city/state/country itself ("Mumbai" in an address).
                ->reject(fn ($a) => in_array(mb_strtolower($a['name']), array_map(fn ($v) => mb_strtolower(trim((string) $v)), [$areaCities[$a['destination_id']]->name, $areaCities[$a['destination_id']]->state, $areaCities[$a['destination_id']]->country]), true))
                ->sortByDesc('n')
                ->take(4)
                ->map(function ($a) use ($areaCities, $q) {
                    $city = $areaCities[$a['destination_id']];
                    $name = mb_strtoupper($a['name']) === $a['name'] ? Str::title(mb_strtolower($a['name'])) : $a['name'];

                    return [
                        'name' => $name,
                        'slug' => self::areaKey($city->id, $name),
                        'state' => $city->state,
                        'country' => $city->country,
                        'subtitle' => 'Area in '.implode(', ', array_filter([trim($city->name), trim((string) $city->state)])),
                        'type' => 'area',
                        // Counted the way the results page filters an area.
                        'hotels' => Hotel::visibleOnWebsite()->where('destination_id', $city->id)
                            ->where('address', 'LIKE', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $name).'%')->count(),
                        'rank' => self::matchRank($name, $q),
                        'kind' => 3,
                    ];
                })
                // An area whose hotels are all hidden on the website would
                // open an empty results page.
                ->filter(fn ($a) => $a['hotels'] > 0)
                ->values();
        }

        $this->suggestStep('areas', $t);
        $t = microtime(true);

        // Areas and landmarks from OpenStreetMap ("Delhi Aerocity", "IGI
        // Airport", "Baga Beach"): with at least HotelArea::MIN_HOTELS hotels
        // within 5 km. One line per name and city (the map can have a
        // locality and a station of one name), the one with most hotels.
        $placeRows = $engine
            ? HotelArea::searchable()->whereIn('id', $engine['placeIds'])->with('destination:id,name,state,country')->get()
                ->sortBy(fn ($a) => array_search($a->id, $engine['placeIds'], true))
            : HotelArea::searchable()->with('destination:id,name,state,country')
                ->where(fn ($w) => $w->where('name', 'LIKE', $like.'%')->orWhere('name', 'LIKE', '% '.$like.'%'))
                ->orderByDesc('hotels_nearby')->limit(40)->get()
                // The ones guests open most first (stable: then most hotels).
                ->sortByDesc(fn ($a) => $picks['places'][$a->id] ?? 0);
        // Not one named like a city already listed ("Anjuna" the city, not
        // also the "Anjuna" locality next door).
        $cityNames = $destinations->map(fn ($d) => mb_strtolower($d['name']))->all();
        $places = $placeRows
            ->reject(fn ($a) => in_array(mb_strtolower($a->name), $cityNames, true))
            ->unique(fn ($a) => mb_strtolower($a->name).'|'.$a->destination_id)
            ->take(4)
            ->map(fn (HotelArea $a) => [
                'name' => $a->name,
                'slug' => $a->searchKey(),
                'state' => $a->destination?->state,
                'country' => $a->destination?->country,
                'subtitle' => ($a->kind === 'area' ? 'Area in ' : $a->kindLabel().' · ')
                    // "Bangkok", not "Bangkok, Bangkok".
                    .implode(', ', array_unique(array_filter([trim((string) $a->destination?->name), trim((string) $a->destination?->state)]))),
                'type' => $a->kind,
                'hotels' => $a->hotels_nearby,
                'rank' => self::matchRank($a->name, $q),
                'kind' => 3,
            ])
            ->values();
        // An address area of the same name as a map place: the map one only.
        $placeNames = $places->map(fn ($p) => mb_strtolower($p['name']))->all();
        $areas = $areas->reject(fn ($a) => in_array(mb_strtolower($a['name']), $placeNames, true))->values();

        // A "state" named like a listed city but with fewer hotels is not
        // the place guests mean: TripJack has a few Hatta / Madinat Zayed
        // hotels under a state "Dubai" (26 hotels), while the city Dubai
        // (state "Dubai Emirate") has 7,000+. Listed first as a state, it
        // opened 7 hotels for "Dubai". Its hotels stay under their own cities.
        $cityHotels = [];
        foreach ($destinations as $d) {
            $key = mb_strtolower($d['name']);
            $cityHotels[$key] = max($cityHotels[$key] ?? 0, $d['hotels']);
        }
        $states = $states->reject(fn ($s) => isset($cityHotels[mb_strtolower($s['name'])]) && $s['hotels'] < $cityHotels[mb_strtolower($s['name'])])->values();

        // Country → state → city → area (best match first within each).
        $destinations = $countries->concat($states)->concat($destinations)->concat($places)->concat($areas)
            ->sortBy([
                fn ($a, $b) => min($a['rank'], 2) <=> min($b['rank'], 2),
                fn ($a, $b) => $a['kind'] <=> $b['kind'],
            ])
            ->take(8)
            ->map(fn ($d) => collect($d)->except(['rank', 'kind'])->all())
            ->values();

        // Then hotels: by name first, then hotels in a matching city, then by
        // address (covers a locality, e.g. "Business Bay"). Higher stars first.
        // Same rules as Hotel::visibleOnWebsite(), but the switched-on cities
        // and the cities matching the words are looked up ONCE, instead of
        // once per hotel (that took ~5 s over thousands of hotels): $activeSet above.

        // Hotels number in the hundreds of thousands, so "contains" (LIKE
        // '%…%') over names and addresses took ~1.5 s. On MySQL the full-text
        // index (hotels_title_address_fulltext) finds them in milliseconds.
        $visible = fn () => Hotel::query()->where('is_active', true)
            ->where(fn ($s) => $s->whereIn('star_rating', Hotel::allowedStarRatings())->orWhereNull('star_rating'));
        $cols = ['id', 'title', 'slug', 'destination_id', 'star_rating', 'is_featured'];
        $this->suggestStep('map_places', $t);
        $t = microtime(true);

        $byText = new \Illuminate\Database\Eloquent\Collection;
        if ($engine) {
            $byText = $engine['hotelIds'] ? $visible()->whereIn('id', $engine['hotelIds'])->get($cols) : $byText;
        } elseif (\Illuminate\Support\Facades\DB::getDriverName() === 'mysql') {
            $terms = self::fullTextTerms($query);
            if ($terms !== '') {
                $byText = $visible()->whereRaw('MATCH(title, address) AGAINST (? IN BOOLEAN MODE)', [$terms])->limit(100)->get($cols);
            }
        } else {
            $byText = $visible()->where(fn ($h) => $h->where('title', 'LIKE', '%'.$like.'%')->orWhere('address', 'LIKE', '%'.$like.'%'))->limit(100)->get($cols);
        }
        // Hotels in the cities listed above (at most 5): the best-rated few
        // of each, read straight from the (destination_id, star_rating) index.
        // Sorting every hotel of a whole state (Goa: 100,000+) took ~0.8 s.
        $byCity = new \Illuminate\Database\Eloquent\Collection;
        foreach ($topCityIds as $cityId) {
            $byCity = $byCity->concat($visible()->where('destination_id', $cityId)->orderByDesc('star_rating')->limit(6)->get($cols));
        }
        // Plus their TYT Select hotels, whatever their stars.
        if ($topCityIds !== []) {
            $byCity = $byCity->concat($visible()->whereIn('destination_id', $topCityIds)->where('is_featured', true)->limit(6)->get($cols));
        }

        // Name matches first (starts with, then a word starts with, then
        // contains), then hotels in a matching city. Within each: TYT Select,
        // then the most booked, then higher stars.
        $titleRank = function (string $title) use ($q): int {
            $t = mb_strtolower($title);

            return str_starts_with($t, $q) ? 0 : (str_contains($t, ' '.$q) ? 1 : (str_contains($t, $q) ? 2 : 3));
        };
        $enginePos = $engine ? array_flip($engine['hotelIds']) : [];
        $hotels = $byText->concat($byCity)->unique('id')
            ->filter(fn ($h) => isset($activeSet[$h->destination_id]))
            ->sortBy([
                fn ($a, $b) => $titleRank($a->title) <=> $titleRank($b->title),
                // Found by the search engine: in its order (best match, then
                // TYT Select, most booked, stars), before the hotels that are
                // only in a matching city.
                fn ($a, $b) => ($enginePos[$a->id] ?? PHP_INT_MAX) <=> ($enginePos[$b->id] ?? PHP_INT_MAX),
                fn ($a, $b) => (int) $b->is_featured <=> (int) $a->is_featured,
                fn ($a, $b) => ($popular['hotels'][$b->id] ?? 0) <=> ($popular['hotels'][$a->id] ?? 0),
                fn ($a, $b) => ($picks['hotels'][$b->id] ?? 0) <=> ($picks['hotels'][$a->id] ?? 0),
                fn ($a, $b) => ($b->star_rating ?? -1) <=> ($a->star_rating ?? -1),
                fn ($a, $b) => strcmp($a->title, $b->title),
            ])
            ->take(6)
            ->load('destination')
            ->map(fn ($hotel) => [
                'title' => $hotel->title,
                'slug' => $hotel->slug,
                'city' => $hotel->destination?->name,
                'url' => route('hotel.details', $hotel->slug),
                'select' => (bool) $hotel->is_featured,
            ])
            ->values();

        $this->suggestStep('hotels', $t);

        return ['destinations' => $destinations->all(), 'hotels' => $hotels->all()];
    }

    public function wishlist(Request $request)
    {
        $featuredHotels = Hotel::with(['destination', 'images' => Hotel::visibleImagesConstraint()])
            ->visibleOnWebsite()
            ->where('is_featured', true)
            ->take(4)
            ->get();

        if ($featuredHotels->isEmpty()) {
            $featuredHotels = Hotel::with(['destination', 'images' => Hotel::visibleImagesConstraint()])
                ->visibleOnWebsite()
                ->latest()
                ->take(4)
                ->get();
        }

        $destinations = Destination::active()->orderBy('name')->take(8)->get();

        return view('pages.wishlist', compact('featuredHotels', 'destinations'));
    }

    public function wishlistLookup(Request $request)
    {
        // A wishlist is a handful of hotels; refuse oversized lists so one
        // request can't make the server look up thousands of rows.
        $request->validate(['slugs' => 'nullable|array|max:100', 'slugs.*' => 'string|max:255']);
        $slugs = (array) $request->input('slugs', []);
        if (empty($slugs)) {
            return response()->json(['hotels' => []]);
        }

        $hotels = Hotel::with(['destination', 'images' => Hotel::visibleImagesConstraint()])
            ->visibleOnWebsite()
            ->whereIn('slug', $slugs)
            ->get()
            ->map(function ($h) {
                return [
                    'id' => $h->id,
                    'slug' => $h->slug,
                    'title' => $h->title,
                    'destination' => $h->destination?->name ?? $h->address ?? '',
                    'stars' => (int) ($h->star_rating ?? 5),
                    'price' => $h->price_from ? '₹'.number_format($h->price_from) : 'Price on Request',
                    'image' => $h->featured_image ?: ($h->images->first()?->image_url ?? ''),
                    'url' => route('hotel.details', $h->slug),
                ];
            });

        return response()->json(['hotels' => $hotels]);
    }

    /** Set while a hotel's rooms count as refreshed today (page and prefetch share it). */
    public static function roomRefreshKey(Hotel $hotel): string
    {
        return 'hotel_rooms_refresh:'.$hotel->id;
    }

    /**
     * Room photos for the hotel page, asked by the page itself right after it
     * opens when some rooms have no photo yet: the hotel's rooms are read
     * from TripJack now (at most once a day per hotel), so the first guest
     * sees them too, not only the next one. Returns every saved room that
     * has a photo, by TripJack room id.
     */
    public function roomPhotos(string $slug, \App\Services\TripJack\TripJackHotelSync $sync): \Illuminate\Http\JsonResponse
    {
        $hotel = Hotel::visibleOnWebsite()->where('slug', $slug)->firstOrFail();

        if ($hotel->source === 'tripjack' && $hotel->tripjack_hotel_id
            && Cache::add(self::roomRefreshKey($hotel), 1, now()->addDay())) {
            try {
                $sync->refreshRoomPhotos($hotel);
            } catch (\Throwable $e) {
                Log::channel('tripjack')->warning('room_refresh_failed', ['hotel_id' => $hotel->id, 'message' => $e->getMessage()]);
            }
        }

        $url = fn (string $path) => \Illuminate\Support\Str::startsWith($path, ['http://', 'https://']) ? $path : \Illuminate\Support\Facades\Storage::disk('public')->url($path);
        $rooms = $hotel->roomTypes()->where('is_active', true)->whereNotNull('image_path')->whereNotNull('tripjack_room_code')->get()
            ->mapWithKeys(fn ($room) => [(string) $room->tripjack_room_code => [
                'images' => collect([$room->image_path])->concat($room->all_images)->filter()->unique()->map($url)->values()->all(),
            ]]);

        return response()->json(['rooms' => $rooms]);
    }

    public function hotelDetails($slug, Request $request, TripJackClient $client)
    {
        $hotel = Hotel::with(['destination', 'amenities', 'images' => Hotel::visibleImagesConstraint(), 'roomTypes', 'reviews'])
            ->visibleOnWebsite()
            ->where('slug', $slug)
            ->firstOrFail();

        // Room-type data now gets queued automatically as soon as a hotel is
        // created/updated (see TripJackHotelSync::upsertHotel()) and kept
        // fresh by a rolling resync command — this is just a safety net for
        // any hotel that slipped through both. Dispatches a background job
        // instead of fetching inline, so this guest's own page load never
        // waits on a TripJack call; they'll just see it on their next visit.
        if ($hotel->roomTypes->isEmpty()) {
            SyncHotelRoomTypes::dispatchIfNeeded($hotel);
        }

        $live = $this->liveRates($hotel, $request, $client, defer: (bool) config('services.tripjack.defer_hotel_rates'));
        ['checkIn' => $checkIn, 'checkOut' => $checkOut, 'adults' => $adults, 'children' => $children, 'roomCount' => $roomCount,
            'childAges' => $childAges, 'roomConfig' => $roomConfig, 'nationality' => $nationality, 'residence' => $residence] = $live['input'];
        [$liveOptions, $pricingError, $ratesDeferred] = [$live['liveOptions'], $live['pricingError'], $live['deferred']];
        // Same query as this page, so the rooms are priced for exactly these
        // dates and guests (and the same saved search).
        $ratesUrl = $ratesDeferred
            ? route('hotel.rooms', $hotel->slug).($request->getQueryString() ? '?'.$request->getQueryString() : '')
            : null;

        $destinations = $this->hotelSearchDestinations();

        // TripJack's pricing session lasts ~15 min, invisible to guests: a
        // room picked after it ran out is found again at its latest price
        // (HotelBookingController::reviewRoom).
        $nationalities = $this->tripjackNationalities(app(TripJackClient::class));

        return view('pages.hotel-details', compact(
            'hotel', 'liveOptions', 'pricingError', 'checkIn', 'checkOut', 'adults', 'children', 'roomCount', 'childAges', 'roomConfig', 'nationality', 'residence', 'nationalities', 'destinations', 'ratesDeferred', 'ratesUrl'
        ));
    }

    /**
     * The hotel page's rooms and booking-card price, priced live, as HTML to
     * drop into the page: the page itself opens without waiting for TripJack
     * and asks for this right after.
     */
    public function hotelRooms($slug, Request $request, TripJackClient $client): \Illuminate\Http\JsonResponse
    {
        $hotel = Hotel::with(['destination', 'roomTypes'])
            ->visibleOnWebsite()
            ->where('slug', $slug)
            ->firstOrFail();

        $live = $this->liveRates($hotel, $request, $client, defer: false);
        $data = $live['input'] + [
            'hotel' => $hotel,
            'liveOptions' => $live['liveOptions'],
            'pricingError' => $live['pricingError'],
            'destination' => $hotel->destination?->name ?? 'Unknown Location',
            'ratesDeferred' => false,
            // "Login to Book" must come back to the hotel page, not here.
            'pageUri' => route('hotel.details', $hotel->slug, false).($request->getQueryString() ? '?'.$request->getQueryString() : ''),
        ];

        return response()->json([
            'rooms' => view('partials.hotel-live-rooms', $data)->render(),
            'card' => view('partials.hotel-book-card-price', $data)->render(),
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Prices this hotel for the guest's search. With $defer, a search that
     * would be priced is not: it is reported as deferred so the page can
     * fetch it after it opens (hotelRooms).
     *
     * @return array{input: array, liveOptions: \Illuminate\Support\Collection, pricingError: ?string, deferred: bool}
     */
    private function liveRates(Hotel $hotel, Request $request, TripJackClient $client, bool $defer): array
    {
        $sessionSearch = session('tripjack_search') ?? [];
        $input = $this->hotelSearchInput($request, $sessionSearch);
        [$checkIn, $checkOut] = [$input['checkIn'], $input['checkOut']];
        $adults = $input['adults'];
        $children = $input['children'];
        $roomCount = $input['roomCount'];
        $childAges = $input['childAges'];
        $roomConfig = $input['roomConfig'];
        $nationality = $input['nationality'];
        $residence = $input['residence'];

        $liveOptions = collect();
        $pricingError = null;
        $correlationId = null;
        $deferred = false;

        if ($hotel->source === 'tripjack' && $hotel->tripjack_hotel_id && $input['error'] && ($checkIn || $request->has('check_in'))) {
            // Same validation as the search page — never price an invalid
            // search (it would be rejected, or price the wrong guests).
            $pricingError = $input['error'];
        } elseif ($defer && $hotel->source === 'tripjack' && $hotel->tripjack_hotel_id && $checkIn && $checkOut) {
            $deferred = true;
        } elseif ($hotel->source === 'tripjack' && $hotel->tripjack_hotel_id && $checkIn && $checkOut) {
            // TripJack: Detail must carry the Listing's correlationId, and its
            // dates/rooms/nationality must match that Listing call. Reuse it
            // only when this is still exactly the search that found the
            // hotel; any change (dates, guests, ages, nationality, another
            // destination) is a new search journey with a fresh id.
            $sameSearch = ! empty($sessionSearch['correlationId'])
                && in_array($hotel->destination_id, $sessionSearch['destination_ids'] ?? [$sessionSearch['destination_id'] ?? null], true)
                && ($sessionSearch['check_in'] ?? null) === $checkIn
                && ($sessionSearch['check_out'] ?? null) === $checkOut
                && (int) ($sessionSearch['adults'] ?? 0) === $adults
                && (int) ($sessionSearch['children'] ?? 0) === $children
                && (int) ($sessionSearch['rooms'] ?? 0) === $roomCount
                && array_values(array_map('intval', $sessionSearch['child_ages'] ?? [])) === $childAges
                && (string) ($sessionSearch['nationality'] ?? '106') === $nationality
                && ($sessionSearch['room_config'] ?? null) === $input['roomConfig']
                // An expired search id must not be reused (TripJack: "not
                // renewable — a new Search must be called").
                && now()->timestamp - (int) ($sessionSearch['searched_at'] ?? 0) < self::HOTEL_SESSION_SECONDS;
            $correlationId = $sameSearch ? $sessionSearch['correlationId'] : TripJackClient::newCorrelationId();

            try {
                $rooms = $this->roomsForSearch($input);
                $response = $client->pricing($hotel->tripjack_hotel_id, $checkIn, $checkOut, $rooms, $correlationId, nationality: $nationality);
                // Add the customer-facing price (TripJack's raw totalPrice + TYTLUXE markup)
                // to every option here, once, so every view downstream reads it rather than
                // re-deriving it from the raw TripJack price.
                $roomNights = HotelPricingService::roomNights($checkIn, $checkOut, $roomCount);
                $liveOptions = collect($response['options'] ?? [])
                    // TripJack: never show an option whose inventory is gone.
                    ->reject(fn ($option) => ($option['inventory']['available'] ?? true) === false)
                    ->values()
                    ->map(fn ($option) => $this->withCustomerPricing($option, $roomNights));
                $reviewHash = $response['reviewHash'] ?? null;

                session(["tripjack_pricing.{$hotel->tripjack_hotel_id}" => [
                    'correlationId' => $correlationId,
                    'reviewHash' => $reviewHash,
                    'hid' => $hotel->tripjack_hotel_id,
                    // Ties the room list to this search: a room picked in an
                    // older tab of the same hotel (other dates or guests) is
                    // refused in reviewRoom() with a clear message.
                    'search_token' => \Illuminate\Support\Str::random(16),
                    'check_in' => $checkIn,
                    'check_out' => $checkOut,
                    'adults' => $adults,
                    'children' => $children,
                    'rooms' => $roomCount,
                    // Carried into Review / the back link so a retry re-prices
                    // the same guests (H3-6/H3-7) instead of defaults.
                    'child_ages' => $childAges,
                    'room_config' => $input['roomConfig'],
                    'nationality' => $nationality,
                    'residence' => $residence,
                    // The price each option was shown at, so Review can tell
                    // the guest if it moved since they picked it.
                    'option_prices' => $liveOptions->mapWithKeys(fn ($o) => [($o['optionId'] ?? '') => $o['pricing']['totalPrice'] ?? null])->filter()->all(),
                    // When this session runs out, the same room is found again
                    // by pricing these guests anew (HotelBookingService::findSameRate).
                    'search_rooms' => $rooms,
                    'option_keys' => $liveOptions->mapWithKeys(fn ($o) => [($o['optionId'] ?? '') => \App\Services\HotelBookingService::optionKey($o)])->all(),
                    // TripJack's own docs: a search/pricing session is valid
                    // for ~15 minutes. Drives the on-page countdown so a
                    // guest never books off a price TripJack would silently
                    // reject as stale at Review time.
                    'fetched_at' => now()->timestamp,
                ]]);
            } catch (TripJackException $e) {
                Log::channel('tripjack')->warning('pricing_failed', ['hid' => $hotel->tripjack_hotel_id, 'message' => $e->getMessage()]);
                $pricingError = 'Live rates are temporarily unavailable for this hotel right now. Please try again in a moment.';
            }
        }

        return [
            'input' => compact('checkIn', 'checkOut', 'adults', 'children', 'roomCount', 'childAges', 'roomConfig', 'nationality', 'residence'),
            'liveOptions' => $liveOptions,
            'pricingError' => $pricingError,
            'deferred' => $deferred,
        ];
    }
}
