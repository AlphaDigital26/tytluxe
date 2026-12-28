<?php

namespace App\Services\Search;

use App\Models\Destination;
use App\Models\Hotel;
use App\Models\HotelArea;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Finds a city's areas and landmarks on OpenStreetMap (free map data) and
 * keeps them in hotel_areas with how many of our hotels are within 5 km.
 *
 * One request per city, for the box around that city's hotels: named
 * neighbourhoods and localities, airports, main railway stations, famous
 * sights and places of worship (ones with a Wikidata entry), and beaches.
 * Uses the public Overpass service, which asks for few requests at a time,
 * so cities are done one after another with a pause (hotels:sync-areas).
 */
class HotelAreaSync
{
    public const URL = 'https://overpass-api.de/api/interpreter';

    /** Each city's areas are fetched again after this many days. */
    public const REFRESH_DAYS = 30;

    /** Cities with fewer hotels than this are left at city level. */
    public const MIN_CITY_HOTELS = 5;

    /** Hotels further than this from the middle of their city are ignored for the box (wrong map pins). */
    private const CITY_SPREAD_KM = 40;

    /** Cities whose areas are due: never fetched first, then the oldest. */
    public function citiesDue(int $limit): Collection
    {
        return Destination::active()
            ->has('hotelsOnWebsite', '>=', self::MIN_CITY_HOTELS)
            ->where(fn ($q) => $q->whereNull('areas_synced_at')->orWhere('areas_synced_at', '<', now()->subDays(self::REFRESH_DAYS)))
            ->orderByRaw('areas_synced_at IS NOT NULL')->orderBy('areas_synced_at')->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Fetches and saves one city's areas and landmarks.
     *
     * @return int how many were found
     */
    public function syncCity(Destination $city): int
    {
        $startedAt = now();
        $box = $this->boxAround($city);
        if ($box === null) {
            $this->markDone($city);

            return 0;
        }

        $response = Http::withUserAgent('hotel-area-sync/1.0')
            ->asForm()->timeout(120)
            ->post(self::URL, ['data' => $this->query($box)]);
        if (! $response->successful()) {
            throw new \RuntimeException('OpenStreetMap (Overpass) answered HTTP '.$response->status().' for '.$city->name);
        }
        // A busy Overpass can answer 200 with no places and a "remark" saying
        // it ran out of time: not "this city has none", so try again later.
        if (str_contains(strtolower((string) $response->json('remark')), 'error')) {
            throw new \RuntimeException('OpenStreetMap (Overpass) did not finish for '.$city->name.': '.$response->json('remark'));
        }

        $skip = array_filter(array_map(fn ($v) => mb_strtolower(trim((string) $v)), [$city->name, $city->state, $city->country]));
        $found = 0;
        foreach ($response->json('elements') ?? [] as $element) {
            $place = $this->place($element);
            if (! $place || in_array(mb_strtolower($place['name']), $skip, true)) {
                continue;
            }
            $area = HotelArea::firstOrNew(['osm_key' => $place['osm_key']]);
            $area->destination_id ??= $city->id;
            $area->fill([
                'name' => $place['name'],
                'kind' => $place['kind'],
                'lat' => $place['lat'],
                'lng' => $place['lng'],
                'hotels_nearby' => HotelArea::whereNear(Hotel::visibleOnWebsite(), $place['lat'], $place['lng'])->count(),
            ]);
            $area->updated_at = now(); // also when nothing changed: marks it as still on the map
            $area->save();
            $found++;
        }

        // Gone from the map since last time (staff-hidden ones are kept, so they stay hidden).
        HotelArea::where('destination_id', $city->id)->where('is_hidden', false)->where('updated_at', '<', $startedAt)->delete();
        $this->markDone($city);

        return $found;
    }

    /**
     * The box (south, west, north, east) around a city's hotels, 5 km wider
     * on every side; null when it has no usable map pins.
     *
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    private function boxAround(Destination $city): ?array
    {
        $points = Hotel::visibleOnWebsite()->where('destination_id', $city->id)
            ->whereNotNull('lat')->whereNotNull('lng')->where('lat', '!=', 0)->where('lng', '!=', 0)
            ->get(['lat', 'lng'])->map(fn ($h) => [(float) $h->lat, (float) $h->lng]);
        if ($points->isEmpty()) {
            return null;
        }

        $midLat = $points->pluck(0)->median();
        $midLng = $points->pluck(1)->median();
        $near = $points->filter(fn ($p) => HotelArea::km($midLat, $midLng, $p[0], $p[1]) <= self::CITY_SPREAD_KM);
        $padLat = HotelArea::RADIUS_KM / 111.32;
        $padLng = $padLat / max(cos(deg2rad($midLat)), 0.01);

        return [
            round($near->min(0) - $padLat, 4), round($near->min(1) - $padLng, 4),
            round($near->max(0) + $padLat, 4), round($near->max(1) + $padLng, 4),
        ];
    }

    private function query(array $box): string
    {
        $b = implode(',', $box);

        return <<<OVERPASS
[out:json][timeout:90];
(
  node["place"~"^(suburb|neighbourhood|quarter|locality)$"]["name"]({$b});
  nwr["aeroway"="aerodrome"]["iata"]({$b});
  nwr["railway"="station"]["name"]["station"!~"^(subway|light_rail|monorail)$"]["usage"!="industrial"]({$b});
  nwr["tourism"="attraction"]["wikidata"]({$b});
  nwr["historic"]["wikidata"]({$b});
  nwr["amenity"="place_of_worship"]["wikidata"]({$b});
  nwr["natural"="beach"]["name"]({$b});
);
out center tags;
OVERPASS;
    }

    /**
     * One map entry as a place we can use, or null (no English name, no position).
     *
     * @return array{osm_key: string, name: string, kind: string, lat: float, lng: float}|null
     */
    private function place(array $e): ?array
    {
        $tags = $e['tags'] ?? [];
        $name = trim((string) ($tags['name:en'] ?? ''));
        if ($name === '') {
            $name = trim((string) ($tags['name'] ?? ''));
            // Only names guests can type on an English keyboard ("Karol Bagh", not "करोल बाग").
            if (! preg_match('/^[\p{Latin}\p{N}\s\'’\-.,&()\/]+$/u', $name)) {
                return null;
            }
        }
        $lat = $e['lat'] ?? $e['center']['lat'] ?? null;
        $lng = $e['lon'] ?? $e['center']['lon'] ?? null;
        if ($name === '' || mb_strlen($name) > 120 || $lat === null || $lng === null) {
            return null;
        }

        $kind = match (true) {
            isset($tags['aeroway']) => 'airport',
            isset($tags['railway']) => 'station',
            ($tags['natural'] ?? null) === 'beach' => 'beach',
            isset($tags['place']) => 'area',
            default => 'landmark',
        };

        return ['osm_key' => $e['type'].'/'.$e['id'], 'name' => $name, 'kind' => $kind, 'lat' => (float) $lat, 'lng' => (float) $lng];
    }

    private function markDone(Destination $city): void
    {
        // A plain update: saving the model would run its "switched on/off" hooks.
        DB::table('destinations')->where('id', $city->id)->update(['areas_synced_at' => now()]);
    }
}
