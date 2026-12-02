<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Destination;
use App\Models\Hotel;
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

        $hasSearched = $request->has('destination') || $request->has('hotel') || $request->has('check_in') || $request->has('min_rating');
        $searchActive = ($destinationQuery !== '' || $hotelSlug !== '') && $checkIn && $checkOut;
        $searchDestination = null;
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
                $searchDestination = Destination::active()
                    ->where(function ($q) use ($destinationQuery) {
                        $q->where('slug', Str::slug($destinationQuery))
                            ->orWhere('name', 'LIKE', "%{$destinationQuery}%");
                    })
                    ->first();

                if (! $searchDestination) {
                    $singleHotel = $this->hotelByTypedName($destinationQuery);
                    $searchDestination = $singleHotel?->destination;
                }
                if (! $searchDestination) {
                    $searchError = "We don't have hotels in \"{$destinationQuery}\" yet.";
                }
            } else {
                $searchError = 'Please choose a destination to see hotels.';
            }
        }

        // TripJack-style search: price the whole city once, keep only hotels with
        // live availability, then filter/sort/paginate that full result server-side
        // so every filter spans all pages. Only one page of models is ever loaded —
        // big cities have thousands of hotels, and loading them all with their
        // images exhausts PHP's 512MB memory limit.
        $filters = [
            'name' => trim((string) $request->query('name', '')),
            'free_cancel' => $request->boolean('free_cancel'),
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

        if ($searchDestination) {
            if ($input['error'] && ($searchActive || $request->has('check_in'))) {
                // Invalid search (past date, too many guests per room, missing
                // child age, …): say exactly what to change, and don't send
                // TripJack a request it would reject. The destination's hotels
                // are still listed below.
                $searchError = $input['error'];
            } elseif ($searchActive) {
                try {
                    $rooms = $this->roomsForSearch($input);
                    $result = $this->cityListingSearch($listingSearch, $searchDestination, $checkIn, $checkOut, $rooms, $nationality, $singleHotel);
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
                            'destination_id' => $searchDestination->id,
                            'check_in' => $checkIn,
                            'check_out' => $checkOut,
                            'correlationId' => $result['correlationId'],
                        ]);
                        $searchError = 'Live pricing is temporarily unavailable for these dates. The properties below are available to book — enquire and our team will confirm the best rate for you.';
                    }

                    session(['tripjack_search' => [
                        'correlationId' => $result['correlationId'],
                        'destination_id' => $searchDestination->id,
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
                    Log::channel('tripjack')->warning('listing_search_failed', ['message' => $e->getMessage()]);
                    // A 400 means TripJack rejected the search itself (e.g. a
                    // restricted nationality) — tell the guest what was wrong
                    // instead of implying an outage.
                    $searchError = $e instanceof TripJackApiException && (int) $e->status === 400
                        ? 'We couldn’t search with these details: '.preg_replace('/^.*?:\s*/', '', $e->getMessage())
                        : 'Live pricing is temporarily unavailable for this search. Showing our curated listing instead — enquire for the latest rates.';
                }
            }

            $query = Hotel::query()
                ->visibleOnWebsite()
                ->where('destination_id', $searchDestination->id)
                ->when($singleHotel, fn ($q) => $q->whereKey($singleHotel->id))
                ->when($filters['name'] !== '', fn ($q) => $q->where('title', 'LIKE', '%'.$filters['name'].'%'));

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
                } else {
                    // Most Popular: most booked on this site. Cancelled bookings still
                    // count (they were paid for); failed or abandoned checkouts don't.
                    $query->withCount(['bookings as times_booked' => fn ($q) => $q->whereIn('status', ['confirmed', 'cancelled'])])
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
        }
        $nationalities = $this->tripjackNationalities($client);
        $destinations = $this->hotelSearchDestinations();

        return view('pages.hotels', compact(
            'hotels', 'hotelsPage', 'liveOptions', 'searchActive', 'hasSearched', 'searchError',
            'destinationQuery', 'checkIn', 'checkOut', 'adults', 'children', 'roomCount', 'childAges', 'roomConfig',
            'nationality', 'residence', 'nationalities', 'minRating', 'minRatings', 'destinations',
            'filters', 'starCounts', 'livePriced', 'sort', 'searchDestination'
        ));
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
    private function cityListingSearch(TripJackListingSearch $listingSearch, Destination $destination, string $checkIn, string $checkOut, array $rooms, string $nationality, ?Hotel $only = null): array
    {
        $cacheKey = 'hotel_city_search:'.session()->getId().':'.md5(json_encode([$destination->id, $checkIn, $checkOut, $rooms, $nationality, $only?->id]));

        if ($cached = Cache::get($cacheKey)) {
            return ['correlationId' => $cached['correlationId'], 'options' => collect($cached['options'])];
        }

        // One property: price just that hotel, not the whole city.
        $hids = Hotel::visibleOnWebsite()
            ->where('destination_id', $destination->id)
            ->when($only, fn ($q) => $q->whereKey($only->id))
            ->whereNotNull('tripjack_hotel_id')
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
            throw new TripJackException('Every listing batch failed for destination '.$destination->id);
        }

        if ($result['failedBatches'] > 0) {
            Log::channel('tripjack')->warning('city_listing_partial_failure', [
                'destination_id' => $destination->id,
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
            return response()->json(['hotels' => []]);
        }

        // Matches on the hotel's own name, its full address (covers a
        // locality/area the guest types, e.g. "Business Bay"), or its
        // destination's city/state/country — so typing "Maharashtra" or
        // "Rajasthan" surfaces properties in that state, not just an exact
        // city/hotel name match.
        $hotels = Hotel::visibleOnWebsite()
            ->with('destination')
            ->where(function ($q) use ($query) {
                $q->where('title', 'LIKE', '%'.$query.'%')
                    ->orWhere('address', 'LIKE', '%'.$query.'%')
                    ->orWhereHas('destination', function ($dq) use ($query) {
                        $dq->where('name', 'LIKE', '%'.$query.'%')
                            ->orWhere('state', 'LIKE', '%'.$query.'%')
                            ->orWhere('country', 'LIKE', '%'.$query.'%');
                    });
            })
            ->orderBy('title')
            ->limit(6)
            ->get(['id', 'title', 'slug', 'destination_id'])
            ->map(fn ($hotel) => [
                'title' => $hotel->title,
                'slug' => $hotel->slug,
                'city' => $hotel->destination?->name,
                'url' => route('hotel.details', $hotel->slug),
            ])
            ->values();

        return response()->json(['hotels' => $hotels]);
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

        if ($hotel->source === 'tripjack' && $hotel->tripjack_hotel_id && $input['error'] && ($checkIn || $request->has('check_in'))) {
            // Same validation as the search page — never price an invalid
            // search (it would be rejected, or price the wrong guests).
            $pricingError = $input['error'];
        } elseif ($hotel->source === 'tripjack' && $hotel->tripjack_hotel_id && $checkIn && $checkOut) {
            // TripJack: Detail must carry the Listing's correlationId, and its
            // dates/rooms/nationality must match that Listing call. Reuse it
            // only when this is still exactly the search that found the
            // hotel; any change (dates, guests, ages, nationality, another
            // destination) is a new search journey with a fresh id.
            $sameSearch = ! empty($sessionSearch['correlationId'])
                && ($sessionSearch['destination_id'] ?? null) === $hotel->destination_id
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

        $destinations = $this->hotelSearchDestinations();

        // TripJack's pricing session lasts ~15 min, invisible to guests: a
        // room picked after it ran out is found again at its latest price
        // (HotelBookingController::reviewRoom).
        $nationalities = $this->tripjackNationalities(app(TripJackClient::class));

        return view('pages.hotel-details', compact(
            'hotel', 'liveOptions', 'pricingError', 'checkIn', 'checkOut', 'adults', 'children', 'roomCount', 'childAges', 'roomConfig', 'nationality', 'residence', 'nationalities', 'destinations'
        ));
    }
}
