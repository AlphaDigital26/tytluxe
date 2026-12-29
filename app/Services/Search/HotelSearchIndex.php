<?php

namespace App\Services\Search;

use App\Models\Destination;
use App\Models\Hotel;
use App\Models\HotelArea;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The hotel search box's search engine (Meilisearch): finds places and hotels
 * as the guest types, with typos ("jaipr" → Jaipur) and from 2 letters.
 *
 * Two lists are kept in Meilisearch:
 * - places: every city with hotels on the website, plus whole states and
 *   countries, each with its hotel count, and the areas and landmarks
 *   from the map (HotelArea) with enough hotels nearby;
 * - hotels: every hotel shown on the website.
 *
 * Only the matching IDs come from here; HotelController still reads the
 * hotels and cities from MySQL and applies the website's rules, so a hotel
 * switched off a minute ago is never suggested. When Meilisearch is not set
 * up, or does not answer, search() returns null and the box uses MySQL.
 */
class HotelSearchIndex
{
    /** After a failed call, Meilisearch is left alone this long (seconds). */
    private const PAUSE_AFTER_FAILURE = 60;

    private const DOWN_KEY = 'hotel-search-index:down';

    /** Start of the last update run: the next run sends hotels changed since. */
    private const SINCE_KEY = 'hotel-search-index:since';

    private const CHUNK = 2000;

    /**
     * Words left out when matching places (not hotels): "the phi phi" listed
     * The Exumas, The Hague... above Ko Phi Phi, and "zostel hotel goa" a
     * place named Hotel. Hotel names keep them ("The Lodhi").
     */
    public const PLACE_STOP_WORDS = ['the', 'a', 'an', 'and', 'of', 'in', 'at', 'by', 'near', 'hotel', 'hotels', 'resort', 'resorts', 'spa', 'inn', 'stay', 'stays', '&'];

    /** How long the last search() took (ms), for the slow-search log. */
    public ?int $lastSearchMs = null;

    /** "the phi phi" → "phi phi"; unchanged when nothing else is left ("the"). */
    public static function placeQuery(string $query): string
    {
        $words = preg_split('/\s+/u', trim($query)) ?: [];
        $kept = array_values(array_filter($words, fn ($w) => ! in_array(mb_strtolower($w), self::PLACE_STOP_WORDS, true)));

        return $kept === [] ? trim($query) : implode(' ', $kept);
    }

    /** Set when many hotels were shown or hidden at once (Hotel::bumpVisibilityVersion()). */
    private const REBUILD_KEY = 'hotel-search-index:rebuild';

    /** When everything was last sent again. */
    private const LAST_FRESH_KEY = 'hotel-search-index:last-fresh';

    /** A requested rebuild waits until the last one is at least this old (minutes): a region sync can switch on dozens of cities in a row. */
    public const REBUILD_GAP_MINUTES = 15;

    /** Asks the next scheduled run to send everything again. */
    public static function requestRebuild(): void
    {
        if (self::configured()) {
            Cache::forever(self::REBUILD_KEY, true);
        }
    }

    /** A rebuild was asked for and the last one is old enough. */
    public static function rebuildDue(): bool
    {
        if (! Cache::get(self::REBUILD_KEY)) {
            return false;
        }
        $last = Cache::get(self::LAST_FRESH_KEY);

        return ! $last || now()->diffInMinutes(\Illuminate\Support\Carbon::parse($last), true) >= self::REBUILD_GAP_MINUTES;
    }

    /** Bookings per hotel for this run, read once (not once per hotel). */
    private array $bookedHotels = [];

    /** How often guests opened each place and hotel from the box (HotelSearch::pickCounts()). */
    private array $picks = [];

    /** Told how many hotels have been sent so far (the command prints it). */
    private ?\Closure $progress = null;

    public static function configured(): bool
    {
        return filled(config('services.meilisearch.host'));
    }

    public function hotelsIndex(): string
    {
        return config('services.meilisearch.prefix', 'tyt_').'hotels';
    }

    public function placesIndex(): string
    {
        return config('services.meilisearch.prefix', 'tyt_').'places';
    }

    /**
     * Places and hotels matching what was typed, best first, or null when
     * the engine is off or failed (the caller then searches MySQL).
     *
     * @return array{cityIds: array<int>, states: array<int, array{name: string, country: ?string}>, countries: array<int, string>, placeIds: array<int>, hotelIds: array<int>}|null
     */
    public function search(string $query): ?array
    {
        if (! self::configured() || Cache::get(self::DOWN_KEY)) {
            return null;
        }

        $started = microtime(true);
        try {
            $response = $this->http(1.5)->post('/multi-search', ['queries' => [
                ['indexUid' => $this->placesIndex(), 'q' => self::placeQuery($query), 'limit' => 40],
                ['indexUid' => $this->hotelsIndex(), 'q' => $query, 'limit' => 60, 'attributesToRetrieve' => ['id']],
            ]]);
            if (! $response->successful()) {
                throw new \RuntimeException('HTTP '.$response->status().': '.Str::limit($response->body(), 300));
            }
        } catch (\Throwable $e) {
            $this->lastSearchMs = (int) round((microtime(true) - $started) * 1000);
            $this->pause('search', $e);

            return null;
        }
        $this->lastSearchMs = (int) round((microtime(true) - $started) * 1000);

        $places = $response->json('results.0.hits') ?? [];
        $hotels = $response->json('results.1.hits') ?? [];

        return [
            'cityIds' => array_values(array_map(fn ($h) => (int) $h['destination_id'], array_filter($places, fn ($h) => ($h['type'] ?? '') === 'city'))),
            'states' => array_values(array_map(fn ($h) => ['name' => (string) $h['name'], 'country' => $h['country'] ?? null], array_filter($places, fn ($h) => ($h['type'] ?? '') === 'state'))),
            'countries' => array_values(array_map(fn ($h) => (string) $h['name'], array_filter($places, fn ($h) => ($h['type'] ?? '') === 'country'))),
            // Areas and landmarks from the map (HotelArea IDs).
            'placeIds' => array_values(array_map(fn ($h) => (int) $h['place_id'], array_filter($places, fn ($h) => isset(HotelArea::KINDS[$h['type'] ?? ''])))),
            'hotelIds' => array_map(fn ($h) => (int) $h['id'], $hotels),
        ];
    }

    /**
     * Brings Meilisearch up to date. $fresh: everything is sent again and
     * anything not sent is removed. Otherwise only hotels changed since the
     * last run (shown ones updated, hidden ones removed); the places list,
     * which is small, is always rebuilt.
     *
     * @return array{places: int, hotels: int, removed: int, fresh: bool}
     */
    public function sync(bool $fresh = false, ?\Closure $progress = null): array
    {
        $this->progress = $progress;
        $this->bookedHotels = self::bookedCounts()['hotels'];
        $this->picks = \App\Models\HotelSearch::pickCounts();
        $startedAt = now();
        $since = Cache::get(self::SINCE_KEY);
        $fresh = $fresh || ! $since;
        $run = (int) $startedAt->getTimestampMs();
        if ($fresh) {
            // Changes asked for from now on need another rebuild; earlier ones are covered by this one.
            Cache::forget(self::REBUILD_KEY);
            Cache::forever(self::LAST_FRESH_KEY, $startedAt->toDateTimeString());
        }

        $this->configure();
        $places = $this->syncPlaces($run);
        [$hotels, $removed] = $fresh ? $this->syncAllHotels($run) : $this->syncChangedHotels($since, $run);

        // A little overlap, so a hotel saved during this run is sent again next time.
        Cache::forever(self::SINCE_KEY, $startedAt->copy()->subMinute()->toDateTimeString());

        return ['places' => $places, 'hotels' => $hotels, 'removed' => $removed, 'fresh' => $fresh];
    }

    /** How the two lists are searched and ranked (Meilisearch keeps it; sending it again changes nothing). */
    public function configure(): void
    {
        $this->send('patch', '/indexes/'.$this->placesIndex().'/settings', [
            'searchableAttributes' => ['name', 'state', 'country'],
            'displayedAttributes' => ['id', 'type', 'destination_id', 'place_id', 'name', 'state', 'country', 'hotels'],
            'filterableAttributes' => ['run', 'type'],
            // Built-in order first; among equal matches, where guests book
            // most, then search most, then places with more hotels.
            'rankingRules' => ['words', 'typo', 'proximity', 'attribute', 'exactness', 'booked:desc', 'picked:desc', 'hotels:desc'],
            'typoTolerance' => ['minWordSizeForTypos' => ['oneTypo' => 4, 'twoTypos' => 8]],
        ]);
        $this->send('patch', '/indexes/'.$this->hotelsIndex().'/settings', [
            // Name and address only. With city, state and country too, "goa"
            // or "india" matched hundreds of thousands of hotels (slow, and a
            // much bigger index); the box adds the best hotels of each
            // matching city itself (HotelController, $byCity).
            'searchableAttributes' => ['title', 'address'],
            'displayedAttributes' => ['id'],
            'filterableAttributes' => ['run', 'destination_id'],
            // Among equal matches: TYT Select, then the most booked, the most
            // opened from the box, then more stars.
            'rankingRules' => ['words', 'typo', 'proximity', 'attribute', 'exactness', 'is_featured:desc', 'booked:desc', 'picked:desc', 'star_rating:desc'],
            'typoTolerance' => ['minWordSizeForTypos' => ['oneTypo' => 4, 'twoTypos' => 8]],
        ]);
    }

    private function syncPlaces(int $run): int
    {
        $counts = Hotel::visibleOnWebsite()->groupBy('destination_id')
            ->selectRaw('destination_id, COUNT(*) AS n')->pluck('n', 'destination_id')->map(fn ($n) => (int) $n)->all();

        $booked = self::bookedCounts()['cities'];
        $docs = $states = $countries = [];
        foreach (Destination::active()->whereIn('id', array_keys($counts))->get(['id', 'name', 'state', 'country']) as $city) {
            $n = $counts[$city->id] ?? 0;
            $state = trim((string) $city->state);
            $country = trim((string) $city->country);
            $docs[] = ['id' => 'c'.$city->id, 'type' => 'city', 'destination_id' => $city->id, 'name' => trim($city->name),
                'state' => $state ?: null, 'country' => $country ?: null, 'hotels' => $n, 'booked' => $booked[$city->id] ?? 0, 'picked' => $this->picks['cities'][$city->id] ?? 0, 'run' => $run];
            if ($state !== '') {
                $key = mb_strtolower($state).'|'.mb_strtolower($country);
                $states[$key] ??= ['id' => 's'.md5($key), 'type' => 'state', 'destination_id' => 0, 'name' => $state,
                    'state' => $state, 'country' => $country ?: null, 'hotels' => 0, 'booked' => 0, 'picked' => $this->picks['states'][$key] ?? 0, 'run' => $run];
                $states[$key]['hotels'] += $n;
                $states[$key]['booked'] += $booked[$city->id] ?? 0;
            }
            if ($country !== '') {
                $key = mb_strtolower($country);
                $countries[$key] ??= ['id' => 'n'.md5($key), 'type' => 'country', 'destination_id' => 0, 'name' => $country,
                    'state' => null, 'country' => $country, 'hotels' => 0, 'booked' => 0, 'picked' => $this->picks['countries'][$key] ?? 0, 'run' => $run];
                $countries[$key]['hotels'] += $n;
                $countries[$key]['booked'] += $booked[$city->id] ?? 0;
            }
        }
        $docs = array_merge($docs, array_values($states), array_values($countries));

        // Areas and landmarks: found by their name only (a state or country
        // in them would make "goa" list every area of Goa).
        HotelArea::searchable()->select(['id', 'name', 'kind', 'destination_id', 'hotels_nearby'])
            ->chunkById(self::CHUNK, function ($areas) use (&$docs, $run) {
                foreach ($areas as $a) {
                    $docs[] = ['id' => 'p'.$a->id, 'type' => $a->kind, 'destination_id' => $a->destination_id, 'place_id' => $a->id,
                        'name' => $a->name, 'state' => null, 'country' => null, 'hotels' => $a->hotels_nearby, 'booked' => 0, 'picked' => $this->picks['places'][$a->id] ?? 0, 'run' => $run];
                }
            });

        foreach (array_chunk($docs, self::CHUNK) as $chunk) {
            $this->send('post', '/indexes/'.$this->placesIndex().'/documents?primaryKey=id', $chunk);
        }
        // Places no longer there (city switched off, last hotel gone).
        $this->send('post', '/indexes/'.$this->placesIndex().'/documents/delete', ['filter' => 'run != '.$run]);

        return count($docs);
    }

    /** @return array{0: int, 1: int} hotels sent, hotels removed */
    private function syncAllHotels(int $run): array
    {
        $sent = 0;
        Hotel::visibleOnWebsite()
            ->select(['id', 'title', 'address', 'destination_id', 'star_rating', 'is_featured'])
            ->chunkById(self::CHUNK, function ($hotels) use ($run, &$sent) {
                $this->send('post', '/indexes/'.$this->hotelsIndex().'/documents?primaryKey=id', $hotels->map(fn ($h) => $this->hotelDocument($h, $run))->all());
                $sent += $hotels->count();
                if ($this->progress) {
                    ($this->progress)($sent);
                }
            });
        // Everything not sent in this run is no longer on the website.
        $this->send('post', '/indexes/'.$this->hotelsIndex().'/documents/delete', ['filter' => 'run != '.$run]);

        return [$sent, 0];
    }

    /** @return array{0: int, 1: int} hotels sent, hotels removed */
    private function syncChangedHotels(string $since, int $run): array
    {
        $sent = $removed = 0;
        Hotel::query()->where('updated_at', '>=', $since)->select(['id'])
            ->chunkById(self::CHUNK, function ($changed) use ($run, &$sent, &$removed) {
                $ids = $changed->pluck('id')->all();
                $shown = Hotel::visibleOnWebsite()->whereIn('id', $ids)
                    ->get(['id', 'title', 'address', 'destination_id', 'star_rating', 'is_featured']);
                if ($shown->isNotEmpty()) {
                    $this->send('post', '/indexes/'.$this->hotelsIndex().'/documents?primaryKey=id', $shown->map(fn ($h) => $this->hotelDocument($h, $run))->all());
                    $sent += $shown->count();
                }
                $hidden = array_values(array_diff($ids, $shown->pluck('id')->all()));
                if ($hidden !== []) {
                    $this->send('post', '/indexes/'.$this->hotelsIndex().'/documents/delete-batch', $hidden);
                    $removed += count($hidden);
                }
            });

        return [$sent, $removed];
    }

    /** @return array<string, mixed> */
    private function hotelDocument(Hotel $hotel, int $run): array
    {
        return [
            'id' => $hotel->id,
            'title' => (string) $hotel->title,
            'address' => Str::limit((string) $hotel->address, 200, ''),
            'destination_id' => $hotel->destination_id,
            'star_rating' => (int) $hotel->star_rating,
            'is_featured' => $hotel->is_featured ? 1 : 0,
            'booked' => $this->bookedHotels[$hotel->id] ?? 0,
            'picked' => $this->picks['hotels'][$hotel->id] ?? 0,
            'run' => $run,
        ];
    }

    /**
     * How often guests booked each hotel, and each city, in the last year
     * (paid bookings, cancelled ones too): puts the places guests actually
     * book higher in the search box. Kept for an hour.
     *
     * @return array{hotels: array<int, int>, cities: array<int, int>}
     */
    public static function bookedCounts(): array
    {
        return Cache::remember('hotel-suggest:booked', 3600, function () {
            $byHotel = \App\Models\Booking::where('vertical', 'hotel')->whereNotNull('hotel_id')
                ->whereIn('status', ['confirmed', 'cancelled'])->where('created_at', '>=', now()->subYear())
                ->groupBy('hotel_id')->selectRaw('hotel_id, COUNT(*) AS n')->pluck('n', 'hotel_id')->map(fn ($n) => (int) $n)->all();
            $byCity = [];
            foreach (Hotel::whereIn('id', array_keys($byHotel))->pluck('destination_id', 'id') as $hotelId => $cityId) {
                $byCity[$cityId] = ($byCity[$cityId] ?? 0) + $byHotel[$hotelId];
            }

            return ['hotels' => $byHotel, 'cities' => $byCity];
        });
    }

    /** A write to Meilisearch (it queues the work and answers at once). */
    private function send(string $method, string $path, array $body): void
    {
        $response = $this->http(30)->{$method}($path, $body);
        if (! $response->successful()) {
            throw new \RuntimeException("Meilisearch {$method} {$path}: HTTP ".$response->status().': '.Str::limit($response->body(), 300));
        }
    }

    private function http(float $timeout): PendingRequest
    {
        $request = Http::baseUrl(rtrim((string) config('services.meilisearch.host'), '/'))
            ->acceptJson()->asJson()->connectTimeout(min($timeout, 1))->timeout($timeout);
        $key = config('services.meilisearch.key');

        return filled($key) ? $request->withToken($key) : $request;
    }

    private function pause(string $what, \Throwable $e): void
    {
        Cache::put(self::DOWN_KEY, true, self::PAUSE_AFTER_FAILURE);
        Log::warning('meilisearch_'.$what.'_failed', ['error' => Str::limit($e->getMessage(), 300)]);
    }
}
