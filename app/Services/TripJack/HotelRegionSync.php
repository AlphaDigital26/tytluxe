<?php

namespace App\Services\TripJack;

use App\Models\Destination;
use App\Models\HotelRegion;
use App\Models\TripjackCity;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Pulls every TripJack hotel of a hotel region into the website, creating
 * each city as a destination on the way.
 *
 *   state   (India): city by city, from the cached TripJack city list
 *   country:         TripJack's hotel list for the country, 2000 at a time
 *
 * Works in short runs: run() stops after a time budget and keeps its place
 * in the region's `progress`, so the next run carries on from there.
 */
class HotelRegionSync
{
    /** TripJack's limit for one hotel-content call. */
    protected const CONTENT_BATCH = 100;

    /** What admins see (plain words); the technical detail goes to the TripJack log. */
    public const SKIPPED_BATCH_MESSAGE = 'TripJack didn\'t send details for some hotels. They will be picked up next time.';

    public const STOPPED_MESSAGE = 'TripJack didn\'t respond for a while, so the sync paused. It will carry on by itself within 30 minutes, or press "Carry on".';

    /** @var array<string, Destination> */
    protected array $destinations = [];

    public function __construct(protected TripJackClient $client, protected TripJackHotelSync $hotelSync)
    {
    }

    /** @return bool true when the whole region has been synced */
    public function run(HotelRegion $region, int $budgetSeconds = 45): bool
    {
        $started = microtime(true);
        $progress = $region->progress ?? [];
        $region->update(['sync_status' => 'syncing']);

        while (microtime(true) - $started < $budgetSeconds) {
            if (! empty($progress['queue'])) {
                $chunk = array_splice($progress['queue'], 0, self::CONTENT_BATCH);
                $region->hotels_synced += $this->syncHotels($region, $chunk, $progress['city'] ?? null);
                $region->progress = $progress;
                $region->save();

                continue;
            }

            if (! $this->loadNextBatch($region, $progress)) {
                $region->update(['sync_status' => 'done', 'progress' => null, 'last_synced_at' => now(), 'last_error' => null]);

                return true;
            }
            $region->progress = $progress;
            $region->save();
        }

        return false;
    }

    /** Fills $progress['queue'] with the next TripJack hotel IDs; false when there are none left. */
    protected function loadNextBatch(HotelRegion $region, array &$progress): bool
    {
        if ($region->type === 'country') {
            $page = (int) ($progress['page'] ?? 0);
            if (isset($progress['pages']) && $page >= $progress['pages']) {
                return false;
            }
            $response = $this->client->fetchHotelMapping(countryName: $region->country_name, page: $page, size: 2000);
            $ids = array_map(fn ($row) => (string) $row['tjHotelId'], $response['hotels'] ?? []);
            $progress = ['page' => $page + 1, 'pages' => (int) ($response['pageable']['totalPages'] ?? 1), 'queue' => $ids, 'city' => null];
            $region->hotels_found += count($ids);

            return $ids !== [] || $progress['page'] < $progress['pages'];
        }

        // An Indian state: its cities one by one (a big city can take several pages).
        $cities = $this->stateCities($region);
        $index = (int) ($progress['city_index'] ?? 0);
        if ($index >= count($cities)) {
            return false;
        }
        $city = $cities[$index];
        $page = (int) ($progress['page'] ?? 0);
        $response = $this->client->fetchHotelMapping(regionIds: [(string) $city['id']], page: $page, size: 2000);
        $ids = array_map(fn ($row) => (string) $row['tjHotelId'], $response['hotels'] ?? []);
        $morePages = $page + 1 < (int) ($response['pageable']['totalPages'] ?? 1) && $ids !== [];

        $progress = [
            'city_index' => $morePages ? $index : $index + 1,
            'page' => $morePages ? $page + 1 : 0,
            'cities' => count($cities),
            'queue' => $ids,
            'city' => $city,
        ];
        $region->hotels_found += count($ids);

        return true;
    }

    /** @return array<int, array{id:int, name:string}> TripJack cities of a state, A to Z */
    protected function stateCities(HotelRegion $region): array
    {
        return TripjackCity::where('region_type', 'CITY')
            ->where('country_name', $region->country_name)
            ->where('full_region_name', 'LIKE', '%, '.$region->name.', '.$region->country_name)
            ->orderBy('city_name')->orderBy('city_region_id')
            ->get(['city_region_id', 'city_name'])
            ->map(fn ($c) => ['id' => (int) $c->city_region_id, 'name' => (string) $c->city_name])
            ->all();
    }

    /** @param  string[]  $ids  @return int hotels saved */
    protected function syncHotels(HotelRegion $region, array $ids, ?array $city): int
    {
        try {
            $details = collect($this->client->fetchHotelContent($ids)['hotels'] ?? [])->keyBy(fn ($d) => (string) ($d['tjHotelId'] ?? ''));
        } catch (\Throwable $e) {
            Log::channel('tripjack')->warning('hotel_region_content_failed', ['region' => $region->id, 'ids' => $ids, 'message' => $e->getMessage()]);
            $region->last_error = self::SKIPPED_BATCH_MESSAGE;

            return 0;
        }

        $saved = 0;
        foreach ($ids as $id) {
            $detail = $details->get($id);
            if (! $detail) {
                continue;
            }
            $address = $detail['locale']['address'] ?? [];
            $cityName = $city['name'] ?? ($address['city'] ?? null);
            if (! filled($cityName)) {
                continue;
            }
            // TripJack's per-city hotel lists sometimes include a hotel from
            // another city (a Shillong hotel listed under Bomdila). The
            // hotel's own address city wins when TripJack knows it as a city
            // of the same country/state.
            $own = $this->addressCity($region->country_name, $address, $city['name'] ?? null);
            // TripJack's city field itself wrong: the full address, across a state line only.
            if (! $own && $region->type === 'state') {
                $own = $this->cityFromFullAddress($region->country_name, (string) ($address['fulladdr'] ?? ''), $region->name);
            }
            if ($own) {
                $cityName = $own['name'];
            }
            $state = $region->type === 'state' && ! $own ? $region->name : ($own['state'] ?? $address['state'] ?? $address['statename'] ?? null);

            // One hotel TripJack sent odd data for is skipped (and logged for
            // the developer); it never stops the rest of the region.
            try {
                $destination = $this->destinationFor($region, $cityName, $state, $own['id'] ?? $city['id'] ?? null);
                $this->hotelSync->upsertHotel($detail, $destination->id);
                $saved++;
            } catch (\Throwable $e) {
                Log::channel('tripjack')->warning('hotel_region_hotel_skipped', ['region' => $region->id, 'tjHotelId' => $id, 'message' => $e->getMessage()]);
            }
        }

        return $saved;
    }

    /**
     * The website destination for a TripJack city, created when it's new.
     * An existing destination of the same city (e.g. one staff added by hand)
     * is reused and linked to the region rather than duplicated.
     */
    public function destinationFor(HotelRegion $region, string $cityName, ?string $state, ?int $tripjackRegionId = null): Destination
    {
        $cityName = trim($cityName);
        $country = Str::title(strtolower($region->country_name));
        $state = filled($state) ? Str::title(strtolower(trim($state))) : null;
        $tripjackRegionId ??= $this->cityRegionId($cityName, $region->country_name);

        $key = $tripjackRegionId ?: strtolower($cityName.'|'.$country);
        if (isset($this->destinations[$key])) {
            return $this->destinations[$key];
        }

        $destination = ($tripjackRegionId ? Destination::where('tripjack_region_id', $tripjackRegionId)->first() : null)
            ?? Destination::whereRaw('LOWER(name) = ?', [strtolower($cityName)])
                ->whereRaw('LOWER(country) = ?', [strtolower($country)])
                ->when($state, fn ($q) => $q->where(fn ($q) => $q->whereNull('state')->orWhereRaw('LOWER(state) = ?', [strtolower($state)])))
                ->when($tripjackRegionId, fn ($q) => $q->where(fn ($q) => $q->whereNull('tripjack_region_id')->orWhere('tripjack_region_id', $tripjackRegionId)))
                ->first();

        if ($destination) {
            $destination->fill([
                'hotel_region_id' => $destination->hotel_region_id ?? $region->id,
                'tripjack_region_id' => $destination->tripjack_region_id ?? $tripjackRegionId,
                'state' => $destination->state ?? $state,
                'for' => array_values(array_unique([...(array) ($destination->for ?? []), 'hotel'])),
            ]);
            if ($destination->isDirty()) {
                $destination->save();
            }

            return $this->destinations[$key] = $destination;
        }

        $base = Str::slug($cityName) ?: 'city';
        $slug = $base;
        foreach ([Str::slug((string) ($state ?? $country)), (string) ($tripjackRegionId ?: Str::lower(Str::random(5)))] as $suffix) {
            if (! Destination::where('slug', $slug)->exists()) {
                break;
            }
            $slug = $slug.'-'.$suffix;
        }

        return $this->destinations[$key] = Destination::create([
            'name' => Str::title(strtolower($cityName)),
            'slug' => $slug,
            'country' => $country,
            'state' => $state,
            'type' => 'city',
            'for' => ['hotel'],
            'is_active' => true,
            'hotel_region_id' => $region->id,
            'tripjack_region_id' => $tripjackRegionId,
        ]);
    }

    /**
     * The hotel's own city (locale.address.city) as a TripJack city, when it
     * differs from $listedCity and TripJack lists it as a city of the same
     * country. Null keeps the listed city.
     *
     * @return array{id:int, name:string}|null
     */
    public function addressCity(string $countryName, array $address, ?string $listedCity): ?array
    {
        $own = trim((string) ($address['city'] ?? ''));
        // mb_: strtolower leaves "Ü" as is, so Zürich / ZÜRICH looked different.
        if ($own === '' || ($listedCity !== null && mb_strtolower($own) === mb_strtolower(trim($listedCity)))) {
            return null;
        }
        // TripJack's city field is sometimes junk (a Manali hotel with city
        // "Berhampore"): only trust it when the full address names it too.
        $fullAddress = mb_strtolower((string) ($address['fulladdr'] ?? ''));
        if ($fullAddress === '' || ! str_contains($fullAddress, mb_strtolower($own))) {
            return null;
        }
        $matches = TripjackCity::where('region_type', 'CITY')
            ->whereRaw('LOWER(city_name) = ?', [strtolower($own)])
            ->where('country_name', strtoupper($countryName))
            ->orderBy('city_region_id')
            ->get(['city_region_id', 'city_name', 'full_region_name']);
        // Same name in two states (Udaipur, Rajasthan / Udaipur, Tripura):
        // take the one in the address's state.
        $state = $address['state'] ?? $address['statename'] ?? null;
        $match = (is_string($state) && $state !== ''
            ? $matches->first(fn ($c) => str_contains(strtoupper((string) $c->full_region_name), ', '.strtoupper(trim($state)).','))
            : null) ?? ($matches->count() === 1 ? $matches->first() : null);

        return $match ? ['id' => (int) $match->city_region_id, 'name' => (string) $match->city_name] : null;
    }

    /**
     * For hotels whose structured city is itself wrong (TripJack's city field
     * says Bomdila, its full address says "..., Shillong, Meghalaya, India").
     * Returns a TripJack city named in $fullAddress, only when the address
     * also names that city's state and that state differs from $savedState,
     * so a hill-town hotel whose address names the district town in the same
     * state (Mussoorie / Dehradun) is never moved.
     *
     * @return array{id:int, name:string, state:string}|null
     */
    public function cityFromFullAddress(string $countryName, string $fullAddress, ?string $savedState): ?array
    {
        $savedState = strtoupper(trim((string) $savedState));
        if ($savedState === '' || trim($fullAddress) === '') {
            return null;
        }
        $upperAddress = strtoupper($fullAddress);
        $found = [];
        foreach (array_filter(array_map('trim', explode(',', $fullAddress))) as $part) {
            if (strlen($part) < 3 || ctype_digit($part)) {
                continue;
            }
            $cities = TripjackCity::where('region_type', 'CITY')
                ->whereRaw('LOWER(city_name) = ?', [strtolower($part)])
                ->where('country_name', strtoupper($countryName))
                ->get(['city_region_id', 'city_name', 'full_region_name']);
            foreach ($cities as $c) {
                // "SHILLONG, MEGHALAYA, INDIA" -> MEGHALAYA
                $bits = array_map('trim', explode(',', strtoupper((string) $c->full_region_name)));
                $state = count($bits) >= 3 ? $bits[count($bits) - 2] : '';
                if ($state !== '' && $state !== $savedState && str_contains($upperAddress, $state)) {
                    $found[(int) $c->city_region_id] = ['id' => (int) $c->city_region_id, 'name' => (string) $c->city_name, 'state' => Str::title(strtolower($state))];
                }
            }
        }

        return count($found) === 1 ? reset($found) : null;
    }

    /** The state of a TripJack city ("SHILLONG, MEGHALAYA, INDIA" -> MEGHALAYA), or null. */
    public function stateOfCity(int $cityRegionId): ?string
    {
        $bits = array_map('trim', explode(',', (string) TripjackCity::where('city_region_id', $cityRegionId)->value('full_region_name')));

        return count($bits) >= 3 ? $bits[count($bits) - 2] : null;
    }

    /** The state a saved destination is in, from its TripJack city, else its own state field. */
    public function stateOf(Destination $destination): ?string
    {
        $full = $destination->tripjack_region_id
            ? TripjackCity::where('city_region_id', $destination->tripjack_region_id)->value('full_region_name')
            : null;
        if ($full) {
            $bits = array_map('trim', explode(',', (string) $full));
            if (count($bits) >= 3) {
                return $bits[count($bits) - 2];
            }
        }

        return $destination->state ?: null;
    }

    protected function cityRegionId(string $cityName, string $countryName): ?int
    {
        $id = TripjackCity::where('region_type', 'CITY')
            ->whereRaw('LOWER(city_name) = ?', [strtolower($cityName)])
            ->where('country_name', strtoupper($countryName))
            ->orderBy('city_region_id')
            ->value('city_region_id');

        return $id ? (int) $id : null;
    }
}
