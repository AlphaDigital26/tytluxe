<?php

namespace App\Services\TripJack;

use App\Jobs\SyncHotelRoomTypes;
use App\Models\Amenity;
use App\Models\Destination;
use App\Models\Hotel;
use App\Models\HotelImage;
use App\Models\RoomType;
use App\Models\TripjackCity;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TripJackHotelSync
{
    public function __construct(protected TripJackClient $client)
    {
    }

    /**
     * Re-syncs every already-synced TripJack hotel with the current mapping
     * logic (picks up new fields/fixes added since each hotel was last
     * synced). Reuses the tripjack_hotel_id already stored locally — no need
     * to re-discover hotel IDs via the city/region mapping endpoints.
     */
    public function resyncAll(?callable $onProgress = null): array
    {
        $hotels = Hotel::where('source', 'tripjack')
            ->whereNotNull('tripjack_hotel_id')
            ->orderBy('id')
            ->get(['id', 'tripjack_hotel_id', 'destination_id']);
        $hotelsByTjId = $hotels->keyBy('tripjack_hotel_id');
        $destinationNames = Destination::pluck('name', 'id');

        $stats = ['total' => $hotels->count(), 'synced' => 0, 'errors' => 0, 'city_mismatches' => []];

        // Bulk fetch 100 IDs at a time (TripJack's per-call cap) instead of
        // one static-detail call per hotel — a full re-sync hammering the API
        // one hotel at a time is what triggered TripJack's rate limiting and
        // a cascade of timeouts on a real run of this class of loop.
        foreach ($hotels->pluck('tripjack_hotel_id')->chunk(100) as $chunk) {
            try {
                $response = $this->client->fetchHotelContent($chunk->map('strval')->all());
                $detailsByHotelId = collect($response['hotels'] ?? [])->keyBy(fn ($d) => (string) ($d['tjHotelId'] ?? ''));
            } catch (\Throwable $e) {
                Log::channel('tripjack')->warning('resync_chunk_failed', ['tjHotelIds' => $chunk->all(), 'message' => $e->getMessage()]);
                $detailsByHotelId = collect();
            }

            foreach ($chunk as $tjHotelId) {
                $hotel = $hotelsByTjId->get($tjHotelId);
                $detail = $detailsByHotelId->get((string) $tjHotelId);

                if ($detail && $hotel) {
                    $this->upsertHotel($detail, $hotel->destination_id);
                    $stats['synced']++;

                    $mismatch = $this->detectCityMismatch($detail, $destinationNames[$hotel->destination_id] ?? null);
                    if ($mismatch) {
                        $stats['city_mismatches'][] = [
                            'hotel_id' => $hotel->id,
                            'title' => $detail['name'] ?? '(unknown)',
                            'assigned_destination' => $destinationNames[$hotel->destination_id] ?? '(unknown)',
                            'tripjack_city' => $mismatch,
                        ];
                        Log::channel('tripjack')->warning('city_mismatch_detected', end($stats['city_mismatches']));
                    }
                } else {
                    Log::channel('tripjack')->warning('resync_failed', ['tjHotelId' => $tjHotelId, 'message' => $detail ? 'local hotel not found' : 'no content returned']);
                    $stats['errors']++;
                }

                if ($onProgress) {
                    $onProgress($stats);
                }
            }
        }

        return $stats;
    }

    /**
     * Flags (never auto-corrects — a human should confirm) a hotel whose
     * TripJack-reported city no longer matches its assigned destination.
     * Compares TripJack's structured locale.address.city field, not the
     * free-text fulladdr — the free-text field routinely names the postal/
     * district town instead of the actual town (e.g. Mussoorie hotels listing
     * "Dehradun" as their address city), which produces constant false
     * positives; the structured city field correctly says "MUSSOORIE" for
     * those same hotels, confirmed against a real response.
     *
     * @return string|null  TripJack's city name when it looks mismatched, else null.
     */
    protected function detectCityMismatch(array $detail, ?string $destinationName): ?string
    {
        $tripjackCity = $detail['locale']['address']['city'] ?? null;
        if (! $tripjackCity || ! $destinationName) {
            return null;
        }

        return strtolower(trim($tripjackCity)) !== strtolower(trim($destinationName)) ? $tripjackCity : null;
    }

    /**
     * TripJack's own spelling of a country (Fetch Countries, uppercase), or
     * null when it doesn't know the name. Case-insensitive; list cached 1 day.
     */
    public function resolveCountry(string $countryName): ?string
    {
        $wanted = strtoupper(trim($countryName));

        return in_array($wanted, $this->knownCountries(), true) ? $wanted : null;
    }

    /** Closest TripJack country name to a mistyped one, for the error message. */
    public function suggestCountry(string $countryName): ?string
    {
        $wanted = strtoupper(trim($countryName));
        $best = null;
        $bestDistance = PHP_INT_MAX;
        foreach ($this->knownCountries() as $country) {
            $distance = levenshtein($wanted, $country);
            if ($distance < $bestDistance) {
                [$best, $bestDistance] = [$country, $distance];
            }
        }

        return $bestDistance <= max(3, (int) (strlen($wanted) / 3)) ? $best : null;
    }

    /** @return string[] */
    protected function knownCountries(): array
    {
        $countries = Cache::get('tripjack_hotel_countries');
        if (! $countries) {
            $countries = array_values(array_map('strtoupper', $this->client->fetchCountries()['hotelCountries'] ?? []));
            if ($countries) {
                Cache::put('tripjack_hotel_countries', $countries, now()->addDay());
            }
        }

        return $countries;
    }

    /**
     * Sync hotels for a city into the local `hotels` table.
     *
     * The country is checked against Fetch Countries first (a typo used to
     * return 0 hotels with success:true). Prefers the cached city region
     * (matched on city AND country); otherwise pages through the country's
     * Hotel ID Mapping, matching hotels by static content's
     * locale.address.city, until $limit are found or $maxCountryPages pages
     * have been read. The destination is only created once a hotel is
     * actually found, so a failed sync never leaves an empty destination.
     *
     * @return array{found:int, synced:int, skipped:int, errors:int, error?:string}
     */
    public function syncCity(string $cityName, string $countryName, int $limit = 20, int $maxCountryPages = 10, ?Destination $into = null): array
    {
        $stats = ['found' => 0, 'synced' => 0, 'skipped' => 0, 'errors' => 0];

        $country = $this->resolveCountry($countryName);
        if ($country === null) {
            $suggestion = $this->suggestCountry($countryName);
            $stats['error'] = "TripJack has no hotels for country \"{$countryName}\"."
                .($suggestion ? " Did you mean \"{$suggestion}\"?" : '');

            return $stats;
        }

        $destination = $into ?? Destination::where('slug', Str::slug($cityName))->first();
        $getDestinationId = function () use (&$destination, $cityName, $country) {
            $destination ??= Destination::create([
                'slug' => Str::slug($cityName),
                'name' => Str::title($cityName),
                'country' => Str::title(strtolower($country)),
                'type' => 'city',
                'for' => ['hotel'],
                'is_active' => true,
            ]);

            return $destination->id;
        };

        $tripjackCity = $this->findTripjackCity($cityName, $country);

        $pages = $tripjackCity
            ? [$this->hotelIdsByRegion((string) $tripjackCity->city_region_id, $limit)]
            : $this->hotelIdPagesByCountry($country, $maxCountryPages);

        foreach ($pages as $tjHotelIds) {
            $stats['found'] += count($tjHotelIds);

            // Bulk fetch 100 IDs at a time (TripJack's per-call cap) instead
            // of one static-detail call per hotel — single calls over a large
            // candidate list triggered TripJack's rate limiting.
            foreach (array_chunk($tjHotelIds, 100) as $chunk) {
                try {
                    $response = $this->client->fetchHotelContent(array_map('strval', $chunk));
                    $detailsByHotelId = collect($response['hotels'] ?? [])->keyBy(fn ($d) => (string) ($d['tjHotelId'] ?? ''));
                } catch (\Throwable $e) {
                    Log::channel('tripjack')->warning('static_content_chunk_failed', ['tjHotelIds' => $chunk, 'message' => $e->getMessage()]);
                    $stats['errors'] += count($chunk);

                    continue;
                }

                foreach ($chunk as $tjHotelId) {
                    $detail = $detailsByHotelId->get((string) $tjHotelId);
                    if (! $detail) {
                        $stats['errors']++;

                        continue;
                    }

                    $detailCity = $detail['locale']['address']['city'] ?? null;
                    if (! $tripjackCity && (! $detailCity || strtolower(trim($detailCity)) !== strtolower(trim($cityName)))) {
                        $stats['skipped']++;

                        continue;
                    }

                    $this->upsertHotel($detail, $getDestinationId());
                    $stats['synced']++;

                    if ($stats['synced'] >= $limit) {
                        return $stats;
                    }
                }
            }
        }

        return $stats;
    }

    /**
     * The TripJack region for a city in a given country. Names repeat across
     * countries (Hyderabad IN/PK) and within one (65 "Barrio Pueblo"s), so
     * the country must match, and an actual CITY-type region whose full name
     * starts with the city wins over other region types.
     */
    protected function findTripjackCity(string $cityName, string $country): ?TripjackCity
    {
        $city = strtolower(trim($cityName));

        return TripjackCity::whereRaw('LOWER(city_name) = ?', [$city])
            ->whereRaw('UPPER(country_name) = ?', [$country])
            ->get()
            ->sortByDesc(fn (TripjackCity $c) => (strtolower((string) $c->region_type) === 'city' ? 2 : 0)
                + (str_starts_with(strtolower((string) $c->full_region_name), $city) ? 1 : 0))
            ->first();
    }

    /** @return string[] */
    protected function hotelIdsByRegion(string $regionId, int $limit): array
    {
        $ids = [];
        $page = 0;

        do {
            $response = $this->client->fetchHotelMapping(regionIds: [$regionId], page: $page, size: min($limit, 2000));
            $rows = $response['hotels'] ?? [];
            foreach ($rows as $row) {
                $ids[] = $row['tjHotelId'];
            }
            $page++;
            $totalPages = $response['pageable']['totalPages'] ?? 1;
        } while (count($ids) < $limit && $page < $totalPages);

        return array_slice($ids, 0, $limit);
    }

    /**
     * Lazily yields one page (up to 2000 ids) of a country's hotels at a
     * time — the caller stops pulling once it has enough, so a big country
     * (India: 56 pages) isn't fetched in full, but isn't limited to page 0
     * either.
     *
     * @return \Generator<int, string[]>
     */
    protected function hotelIdPagesByCountry(string $countryName, int $maxPages): \Generator
    {
        $page = 0;
        do {
            $response = $this->client->fetchHotelMapping(countryName: $countryName, page: $page, size: 2000);
            $ids = array_map(fn ($row) => (string) $row['tjHotelId'], $response['hotels'] ?? []);
            if ($ids) {
                yield $ids;
            }
            $page++;
            $totalPages = (int) ($response['pageable']['totalPages'] ?? 1);
        } while ($ids && $page < $totalPages && $page < $maxPages);
    }

    /**
     * Canonical sub-section keys (lowercase, as they appear in TripJack's
     * JSON-encoded descriptions.default blob, or as inline "Label:" markers
     * in plain-text descriptions — both formats have been observed) mapped
     * to the heading shown under "About This Hotel". Order is display order.
     */
    protected const DESCRIPTION_SECTION_LABELS = [
        'location' => 'Location',
        'amenities' => 'Amenities',
        'rooms' => 'Rooms',
        'dining' => 'Dining',
        'business_amenities' => 'Business Amenities',
        'onsite_payments' => 'Onsite Payments',
        'spoken_languages' => 'Spoken Languages',
    ];

    /**
     * Same idea as DESCRIPTION_SECTION_LABELS, but these render as their own
     * full-width sections at the bottom of the hotel page instead of under
     * "About This Hotel" — they're property-wide notices, not part of the
     * hotel's description. Multiple candidate keys per label since TripJack's
     * naming isn't consistent across hotels (singular/plural, etc.).
     */
    protected const BOTTOM_SECTION_LABELS = [
        'attractions' => 'Attractions',
        'renovations' => 'Renovations',
    ];

    protected const OVERVIEW_KEYS = ['overview', 'general description', 'snippet', 'headline'];

    /**
     * TripJack's descriptions.default (and some policies fields) come in
     * three different shapes for the same logical content — confirmed across
     * real responses:
     *   1. Plain prose with no sub-sections at all.
     *   2. A JSON-encoded object, e.g. {"location": "...", "rooms": "...", ...}.
     *   3. Plain text with sub-sections concatenated inline as "Label: text"
     *      runs with no separator ("Location: ...Rooms: ...Attractions: ...") —
     *      seen on apartment-style listings; parsing this wrong is what caused
     *      the huge "Attractions" distance list to show up glued onto the end
     *      of the About This Hotel paragraph instead of its own section.
     * This is the single place that understands all three, splitting into an
     * overview paragraph + "About This Hotel" sub-sections + bottom-of-page
     * notices so every caller sees a consistent, already-separated result.
     *
     * @return array{overview: ?string, sections: array<string,string>, bottom: array<string,string>}
     */
    public function parseDescriptionBlob(?string $value): array
    {
        $result = ['overview' => null, 'sections' => [], 'bottom' => []];

        if (! is_string($value) || trim($value) === '') {
            return $result;
        }
        $value = trim($value);

        // Shape 2: JSON-encoded object of sub-sections.
        if (str_starts_with($value, '{')) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                $lowerMap = collect($decoded)->keyBy(fn ($v, $k) => strtolower((string) $k));

                foreach (self::DESCRIPTION_SECTION_LABELS as $key => $label) {
                    $text = $lowerMap->get($key);
                    if (! empty($text) && is_string($text)) {
                        $result['sections'][$label] = trim($text);
                    }
                }

                foreach (self::BOTTOM_SECTION_LABELS as $key => $label) {
                    $text = $lowerMap->get($key);
                    if (! empty($text) && is_string($text)) {
                        $result['bottom'][$label] = trim($text);
                    }
                }

                $overview = collect(self::OVERVIEW_KEYS)
                    ->map(fn ($key) => $lowerMap->get($key))
                    ->first(fn ($v) => ! empty($v) && is_string($v));

                // No dedicated overview key — fall back to any remaining
                // string value not already used above, rather than losing
                // the content entirely.
                if (! $overview && empty($result['sections']) && empty($result['bottom'])) {
                    $overview = collect($decoded)
                        ->filter(fn ($v) => is_string($v) && trim($v) !== '')
                        ->map(fn ($v) => trim($v))
                        ->first();
                }

                // TripJack sometimes wraps the *entire* inline-labelled blob
                // (Location: ...Rooms: ...Attractions: ...) inside a single
                // "General Description"/"overview" key instead of splitting
                // it into real JSON keys — re-run the plain-text splitter on
                // whatever overview text we found so those still come out as
                // their own sections instead of one giant paragraph.
                if ($overview) {
                    $this->mergePlainText(trim($overview), $result);
                }

                return $result;
            }

            // Undecodable JSON-looking string — fall through to plain-text
            // handling below rather than lose it.
        }

        // Shape 1 & 3: plain prose, optionally with inline "Label: ..." markers.
        $this->mergePlainText($value, $result);

        return $result;
    }

    /**
     * Splits plain text into labelled sub-sections (if any are present) and
     * merges them into $result in place; falls back to using the whole text
     * as the overview when no labels are found. Shared by both the JSON
     * "General Description" wrapper case and genuinely plain-text blobs.
     *
     * @param  array{overview: ?string, sections: array<string,string>, bottom: array<string,string>}  $result
     */
    protected function mergePlainText(string $text, array &$result): void
    {
        $inline = $this->splitInlineLabeledSections($text);

        if (empty($inline)) {
            $result['overview'] = $result['overview'] ?? $text;

            return;
        }

        foreach ($inline as $label => $sectionText) {
            $lowerLabel = strtolower($label);
            if (in_array($lowerLabel, self::OVERVIEW_KEYS, true)) {
                $result['overview'] = $result['overview'] ?? $sectionText;
            } elseif ($mapped = self::BOTTOM_SECTION_LABELS[$lowerLabel] ?? null) {
                $result['bottom'][$mapped] = $result['bottom'][$mapped] ?? $sectionText;
            } elseif ($mapped = self::DESCRIPTION_SECTION_LABELS[str_replace(' ', '_', $lowerLabel)] ?? null) {
                $result['sections'][$mapped] = $result['sections'][$mapped] ?? $sectionText;
            }
        }
    }

    /**
     * Splits text where TripJack has concatenated named sections inline with
     * no separator, e.g. "Location: ...Rooms: ...Attractions: ...", into a
     * label => text map (using each label's original casing as the key).
     * Returns [] when none of the known labels appear in the text.
     *
     * @return array<string, string>
     */
    protected function splitInlineLabeledSections(string $text): array
    {
        $labels = array_merge(
            array_map(fn ($l) => Str::title(str_replace('_', ' ', $l)), array_keys(self::DESCRIPTION_SECTION_LABELS)),
            array_map(fn ($l) => Str::title($l), array_keys(self::BOTTOM_SECTION_LABELS)),
            array_map(fn ($l) => Str::title($l), self::OVERVIEW_KEYS),
        );
        // Longest first, so "Business Amenities" matches before "Amenities" does.
        usort($labels, fn ($a, $b) => strlen($b) <=> strlen($a));

        $pattern = '/(?<![A-Za-z])('.implode('|', array_map(fn ($l) => preg_quote($l, '/'), $labels)).'):\s*/';
        $parts = preg_split($pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE);

        if (count($parts) < 3) {
            return [];
        }

        $sections = [];
        // $parts[0] is any text before the first label — usually empty; if
        // there's real content there it has no home, so it's dropped rather
        // than mislabeled.
        for ($i = 1; $i < count($parts); $i += 2) {
            $label = trim($parts[$i]);
            $content = trim($parts[$i + 1] ?? '');
            if ($content !== '') {
                $sections[$label] = $content;
            }
        }

        return $sections;
    }

    /**
     * TripJack's policies fields (mandatory_fees, special_instructions,
     * know_before_you_go) have the exact same quirk as descriptions.default:
     * for some (mostly apartment-style) listings they're themselves
     * JSON-encoded objects of sub-sections instead of plain text/HTML —
     * confirmed on a real response where mandatory_fees came back as
     * '{"Mandatory":"You\'ll be asked to pay..."}' rather than prose. These
     * are rendered with {!! !!} (raw HTML) on the hotel page, so storing the
     * undecoded JSON would show literal `{"key":"..."}` syntax to customers.
     *
     * @param  string[]  $preferredKeys  Tried first, in order; any other
     *                                   string-valued key is used as a fallback.
     */
    protected function unwrapJsonBlob(?string $value, array $preferredKeys = []): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        if (! str_starts_with(trim($value), '{')) {
            return trim($value);
        }

        $decoded = json_decode($value, true);
        if (! is_array($decoded)) {
            return trim($value); // undecodable — return as-is rather than lose it
        }

        $lowerMap = collect($decoded)->keyBy(fn ($v, $k) => strtolower((string) $k));

        $parts = collect($preferredKeys)
            ->map(fn ($key) => $lowerMap->get(strtolower($key)))
            ->filter(fn ($v) => ! empty($v) && is_string($v))
            ->map(fn ($v) => trim($v));

        // No preferred keys matched (TripJack's key naming isn't consistent
        // across hotels/fields) — fall back to every string value present.
        if ($parts->isEmpty()) {
            $parts = collect($decoded)->filter(fn ($v) => is_string($v) && trim($v) !== '')->map(fn ($v) => trim($v))->values();
        }

        $text = trim(implode("\n\n", $parts->unique()->all()));

        return $text !== '' ? $text : null;
    }

    /**
     * TripJack's docs claim checkInCheckOut times are 24h "HH:MM" strings,
     * but real responses have already been observed sending "3:00 PM"-style
     * 12h strings instead — another spot where their docs and live behavior
     * disagree. Accept either rather than trusting the docs' claimed format.
     */
    protected function formatClockTime(?string $time): ?string
    {
        if (! $time) {
            return null;
        }

        foreach (['H:i', 'g:i A', 'g:i a', 'h:i A'] as $format) {
            try {
                return \Illuminate\Support\Carbon::createFromFormat($format, trim($time))->format('g:i A');
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }

    /**
     * TripJack's free-text policy/description fields routinely concatenate
     * separate sentences or fee line-items with no separator at all —
     * confirmed on real responses like "...per stayA tax is imposed..." and
     * "...are:Al Maktoum Intl. Airport...". Rendered verbatim this reads as
     * one run-on wall of text. Inserts the missing boundary rather than
     * leaving guests to parse it themselves; a plain string in, so it's safe
     * to run on anything before it's stored.
     */
    protected function tidyGluedText(string $text): string
    {
        $text = trim($text);
        // Missing space after a colon that's immediately followed by text
        // (but not ":// " style URLs, which don't occur in this content).
        $text = preg_replace('/:(?=\S)/', ': ', $text);
        // A lowercase/digit character directly followed by an uppercase
        // letter starting a new word almost always means two sentences got
        // glued together with no punctuation between them at all.
        $text = preg_replace('/([a-z0-9])([A-Z][a-z])/', '$1. $2', $text);
        // Same glue, but the new sentence starts with a single-letter word
        // ("...per stayA tax is imposed...") — the capital letter is
        // followed by a space rather than a lowercase letter, so the rule
        // above misses it.
        $text = preg_replace('/([a-z0-9])([A-Z]) (?=[a-z])/', '$1. $2 ', $text);
        // Collapse the double/triple spaces TripJack uses as its own
        // internal separator once real punctuation exists to do that job.
        $text = preg_replace('/ {2,}/', ' ', $text);

        return trim($text);
    }

    /**
     * Fee/policy blobs (mandatory_fees, special_instructions,
     * know_before_you_go) are a run of distinct line-items glued into one
     * paragraph — reads far better as a bullet list. Splits on sentence
     * boundaries after tidying and renders as a <ul>; a single-sentence
     * blob just becomes a one-item list, which still reads fine.
     */
    protected function formatAsBulletList(?string $text): ?string
    {
        if ($text === null || trim($text) === '') {
            return $text;
        }

        $tidied = $this->tidyGluedText($text);
        $sentences = collect(preg_split('/(?<=[.!?])\s+(?=[A-Z0-9])/', $tidied))
            ->map(fn ($s) => trim($s))
            ->filter(fn ($s) => $s !== '')
            ->values();

        if ($sentences->count() <= 1) {
            return e($tidied);
        }

        return '<ul class="hd-fee-list">'.$sentences->map(fn ($s) => '<li>'.e($s).'</li>')->implode('').'</ul>';
    }

    /**
     * "Attractions" text is a very specific shape — an intro sentence,
     * then a long run of "Place Name - X km / Y mi" pairs, then a nearest-
     * airports sentence — that reads far better as a list than as prose.
     * Detects that shape and returns HTML with the places as a <ul>; returns
     * plain tidied text unchanged if the shape doesn't match (e.g. Renovations
     * notices, which are ordinary prose).
     */
    protected function formatPlaceList(string $text): string
    {
        $text = $this->tidyGluedText($text);

        // TripJack always opens with this exact disclaimer sentence — pull
        // it out explicitly first. Without this, the lazy place-name match
        // below (which has to allow "Dubai Intl. Airport" style periods in
        // real place names) greedily swallows this whole sentence as if it
        // were the first place's name, since both end in "...kilometer."
        // and "...mi" with no other delimiter between them.
        $leadingIntro = '';
        if (preg_match('/^(Distances are displayed to the nearest [\d.]+ miles? and kilometers?)\.\s*/i', $text, $m)) {
            $leadingIntro = trim($m[1]).'.';
            $text = trim(Str::after($text, $m[0]));
        }

        // Matches "Some Place Name - 1.2 km / 0.7 mi" repeated, stopping
        // before "The nearest airports are:" or end of string. Capped
        // length keeps a run of prose with no recognizable place boundary
        // from being swallowed whole as a single "place name".
        if (! preg_match_all('/([A-Za-z0-9][A-Za-z0-9 .,\'&()\/-]{1,70}?) - ([\d.]+ km \/ [\d.]+ mi)/', $text, $matches, PREG_SET_ORDER)) {
            $whole = trim($leadingIntro.' '.$text);

            return $whole === '' ? '' : '<p>'.e($whole).'</p>';
        }

        $intro = trim($leadingIntro.' '.trim(Str::before($text, $matches[0][0])));
        $afterPlaces = trim(Str::after($text, end($matches)[0]));

        $html = '';
        if ($intro !== '') {
            $html .= '<p style="margin-bottom:14px;">'.e($intro).'</p>';
        }

        $html .= '<ul class="hd-place-list">';
        foreach ($matches as $match) {
            $html .= '<li><span>'.e(trim($match[1])).'</span><span class="hd-place-list-dist">'.e($match[2]).'</span></li>';
        }
        $html .= '</ul>';

        if ($afterPlaces !== '') {
            // "The nearest airports are:X - .. Y - .." itself repeats the
            // same "Name - distance" shape — recurse once so it renders as
            // its own short list instead of a second run-on line.
            $html .= $this->formatPlaceList($afterPlaces);
        }

        return $html;
    }

    /**
     * Room-type images.links is keyed by a size tier — either a genuine
     * resolution ladder for ONE photo ("70px", "200px", ..., "1000px", or
     * "XL"/"XXL"), or the same tier repeated with a "_1", "_2", ... suffix
     * per photo when a caption group actually bundles several distinct
     * photos of the same subject (e.g. "XXL", "XXL_1", "XXL_2" are three
     * different room photos, not three resolutions of one photo — verified
     * against TripJack's real Expedia-sourced responses, not assumed).
     *
     * A repeated base key after stripping the "_N" suffix means separate
     * photos, so every href is kept. Distinct base keys mean a real
     * resolution ladder for a single photo, so only the largest is kept.
     *
     * @param  array<string, array{href?:string}>  $links
     * @return list<string>
     */
    protected function imageUrlsFromLinks(array $links): array
    {
        // One photo per "_N" suffix ("XXL", "XL" = photo 0; "XXL_1", "XL_1" =
        // photo 1 …), each in its biggest size. Keeping only one link when the
        // sizes were mixed dropped every photo but the first (TripJack showed
        // 5-6 photos of a room, we showed 1).
        return collect($links)
            ->map(fn ($link, $key) => $link + ['_key' => (string) $key])
            ->groupBy(fn ($link) => preg_match('/_(\d+)$/', $link['_key'], $m) ? (int) $m[1] : 0)
            ->sortKeys()
            ->map(fn ($group) => $this->bestLink($group->keyBy('_key')->all()))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The biggest photo in a links ladder: original, XXL, XL, L, Standard,
     * then the largest "NNNpx". Named sizes have no number in them, so the
     * old number-only sort could pick the small "Standard" one.
     *
     * @param  array<string, array{href?:string}>  $links
     */
    protected function bestLink(array $links): ?string
    {
        $named = ['original' => 100000, 'xxl' => 90000, 'xl' => 80000, 'l' => 70000, 'large' => 70000, 'standard' => 1, 'thumbnail' => 0];

        return collect($links)
            ->filter(fn ($link) => ! empty($link['href']))
            ->sortByDesc(function ($link, $key) use ($named) {
                $k = strtolower(preg_replace('/_\d+$/', '', (string) $key));

                return $named[$k] ?? (int) filter_var($k, FILTER_SANITIZE_NUMBER_INT);
            })
            ->pluck('href')
            ->first();
    }

    /**
     * TripJack fills in a generic gray stock graphic (St1.png, St4.png,
     * St6.png, ...) on static.tripjack.com when it has no real photo for a
     * room — the same handful of files repeated verbatim across unrelated
     * rooms and unrelated hotels. Treat these as "no photo", same as an
     * empty images array, so the page's own real-hotel-gallery fallback
     * kicks in instead of displaying a fake generic room graphic.
     */
    protected function isGenericTripjackPlaceholder(string $url): bool
    {
        return (bool) preg_match('#static\.tripjack\.com/img/HotelImages/St\d+\.png#i', $url);
    }

    /**
     * TripJack's docs claim bed_config.description is a ready-made summary
     * string ("1 King Bed, 2 Twin Beds"), but real responses only include
     * bed_count/bedroom_count/configuration[] with no description field —
     * build the summary ourselves from configuration[] instead.
     *
     * @param  array{configuration?: array<int, array{type?:string, quantity?:int}>}  $bedConfig
     */
    protected function bedTypeSummary(array $bedConfig): ?string
    {
        if (! empty($bedConfig['description'])) {
            return $bedConfig['description'];
        }

        $summary = collect($bedConfig['configuration'] ?? [])
            ->filter(fn ($c) => ! empty($c['type']))
            // A bed TripJack lists with quantity 0 isn't there; its site
            // skips it (Vivanta Kolkata's King room showed "0 Twin").
            ->reject(fn ($c) => isset($c['quantity']) && (int) $c['quantity'] < 1)
            // TripJack's site shows the bed size: "2 Twin" (type "TwinBed", size "Twin").
            ->map(fn ($c) => (int) ($c['quantity'] ?? 1).' '.trim(preg_replace('/(?<=[a-z])Bed$/', '', (string) ($c['size'] ?? $c['type']))))
            ->implode(', ');

        return $summary !== '' ? $summary : null;
    }

    /**
     * Upserts one hotel from a static-detail payload into an already-known
     * destination. Public so TripJackMappingSync can reuse the same
     * parsing/normalization logic for NEW/UPDATE mapping-sync rows.
     */
    public function upsertHotel(array $detail, int $destinationId): void
    {
        $tjHotelId = (string) ($detail['tjHotelId'] ?? '');
        if ($tjHotelId === '') {
            return;
        }

        $name = $detail['name'] ?? 'Unnamed Hotel';
        $starRating = (int) ($detail['star_rating'] ?? 0);
        $address = $detail['locale']['address']['fulladdr'] ?? '';
        $lat = $detail['locale']['coordinates']['lat'] ?? null;
        $lng = $detail['locale']['coordinates']['long'] ?? null;
        $parsed = $this->parseDescriptionBlob($detail['descriptions']['default'] ?? null);

        // TripJack's top-level descriptions.headline is unreliable as a
        // fallback: it's sometimes a genuine short tagline, but often the
        // exact same Location/Rooms paragraph already shown elsewhere,
        // verbatim — using it wholesale would duplicate that text under
        // "About This Hotel". Only fall back to it when descriptions.default
        // gave us literally nothing (no overview, no sections, no bottom
        // notices), so there's no existing content it could duplicate.
        $description = $parsed['overview'] ?: '';
        $descriptionSections = $parsed['sections'];
        $bottomSections = $parsed['bottom'];

        if ($description === '' && empty($descriptionSections) && empty($bottomSections)) {
            $headlineParsed = $this->parseDescriptionBlob($detail['descriptions']['headline'] ?? null);
            $description = $headlineParsed['overview'] ?: '';
            $descriptionSections = $headlineParsed['sections'];
            $bottomSections = $headlineParsed['bottom'];
        }

        // Attractions/renovations notices have also been observed living in
        // policy fields instead of descriptions.default — merge those in
        // too (descriptions.default takes precedence when both have a value).
        foreach ([$detail['policies']['know_before_you_go'] ?? null, $detail['policies']['special_instructions'] ?? null] as $policyBlob) {
            $bottomSections = array_merge($this->parseDescriptionBlob($policyBlob)['bottom'], $bottomSections);
        }

        $description = $description !== '' ? $this->tidyGluedText($description) : $description;
        $descriptionSections = collect($descriptionSections)->map(fn ($text) => $this->tidyGluedText($text))->all();
        $bottomSections = collect($bottomSections)->map(
            fn ($text, $label) => $label === 'Attractions' ? $this->formatPlaceList($text) : $this->tidyGluedText($text)
        )->all();

        $hotel = Hotel::firstOrNew(['tripjack_hotel_id' => $tjHotelId]);
        $unicaId = isset($detail['unicaId']) && $detail['unicaId'] !== '' ? (string) $detail['unicaId'] : null;

        // Same property already listed under another tjHotelId — don't
        // create a duplicate listing of it.
        if (! $hotel->exists && $unicaId !== null
            && Hotel::where('unica_id', $unicaId)->where('tripjack_hotel_id', '!=', $tjHotelId)->exists()) {
            Log::channel('tripjack')->info('hotel_sync_duplicate_unica_skipped', ['tjHotelId' => $tjHotelId, 'unicaId' => $unicaId]);

            return;
        }

        $hotel->fill(
            [
                'destination_id' => $destinationId,
                'unica_id' => $unicaId ?? $hotel->unica_id,
                // Kept within the columns' 255 characters (TripJack names can run long).
                'title' => Str::limit($name, 250, ''),
                'slug' => $hotel->slug ?? Str::slug(Str::limit($name, 180, '').'-'.$tjHotelId),
                'description' => $description ?: 'No description available.',
                'description_sections' => ! empty($descriptionSections) ? $descriptionSections : null,
                'bottom_sections' => ! empty($bottomSections) ? $bottomSections : null,
                // Home page collection: the admin's choice, never touched by a resync.
                'category' => $hotel->exists ? $hotel->category : null,
                'address' => $address,
                'lat' => $lat,
                'lng' => $lng,
                // Unrated properties stay null instead of a fake 3-star.
                'star_rating' => $starRating > 0 ? min(5, $starRating) : null,
                'price_from' => 0,
                'source' => 'tripjack',
                // New hotels show straight away; a resync never switches back
                // on a hotel the admin switched off (TripJack closing it still hides it).
                'is_active' => (bool) ($detail['is_active'] ?? true) && (! $hotel->exists || $hotel->is_active),
                'check_in_time' => $this->formatClockTime($detail['policies']['checkInCheckOut']['checkin_from'] ?? null) ?? $hotel->check_in_time ?? '2:00 PM',
                'check_out_time' => $this->formatClockTime($detail['policies']['checkInCheckOut']['checkout_from'] ?? null) ?? $hotel->check_out_time ?? '11:00 AM',
                'checkin_min_age' => is_numeric($detail['policies']['checkInCheckOut']['checkin_min_age'] ?? null) ? (int) $detail['policies']['checkInCheckOut']['checkin_min_age'] : null,
                'checkout_till' => $this->formatClockTime($detail['policies']['checkInCheckOut']['checkout_till'] ?? null),
                'mandatory_fees' => $this->formatAsBulletList($this->unwrapJsonBlob($detail['policies']['mandatory_fees'] ?? null, ['mandatory'])),
                'chain_name' => isset($detail['chain']['name']) ? Str::limit((string) $detail['chain']['name'], 250, '') : null,
                'house_rules' => ! empty($detail['policies']['houseRules']) ? $detail['policies']['houseRules'] : null,
                'special_instructions' => $this->formatAsBulletList($this->unwrapJsonBlob($detail['policies']['special_instructions'] ?? null, ['special instructions', 'instructions'])),
                'know_before_you_go' => $this->formatAsBulletList($this->unwrapJsonBlob($detail['policies']['know_before_you_go'] ?? null, ['know_before_you_go', 'house_rules'])),
            ]
        );
        $hotel->save();

        $images = collect($detail['images'] ?? [])
            ->map(function ($image) {
                $links = $image['links'] ?? [];
                $href = $this->bestLink($links);

                return $href ? ['url' => $href, 'caption' => $image['caption'] ?? null, 'hero' => (bool) ($image['is_hero_image'] ?? false)] : null;
            })
            ->filter()
            ->reject(fn ($image) => $this->isGenericTripjackPlaceholder($image['url']))
            ->values();

        if ($images->isNotEmpty()) {
            // Upsert by path (not delete-and-recreate) so an admin's
            // is_hidden choice on a photo survives every future resync —
            // only genuinely-removed TripJack URLs are deleted. Manually
            // added photos (non-http paths) are never touched here.
            $seenPaths = [];
            foreach ($images->values() as $index => $image) {
                $seenPaths[] = $image['url'];
                HotelImage::updateOrCreate(
                    ['hotel_id' => $hotel->id, 'path' => $image['url']],
                    [
                        'sort_order' => $image['hero'] ? 0 : $index + 1,
                        'alt_text' => $image['caption'],
                    ]
                );
            }

            $hotel->images()
                ->where('path', 'like', 'http%')
                ->whereNotIn('path', $seenPaths)
                ->delete();
        }

        $this->syncAmenities($hotel, $detail['amenities'] ?? []);
        $this->syncRoomTypes($hotel, $detail['rooms'] ?? []);

        // The bulk static-content payload's `rooms` map (just synced above)
        // is frequently empty — see syncRoomImagesFromStaticDetail()'s
        // docblock — so a hotel newly created/updated here often still has
        // zero room types. Queue the reliable single-hotel lookup instead of
        // leaving guests to see a room-less hotel until someone happens to
        // open it in the admin panel.
        if ($hotel->roomTypes()->count() === 0) {
            SyncHotelRoomTypes::dispatchIfNeeded($hotel);
        }
    }

    /**
     * Amenity names are deduped globally by name (the amenities table has a
     * unique constraint on it) — a TripJack amenity that already exists as a
     * manually-added one (e.g. "Free Wi-Fi") is reused rather than duplicated.
     *
     * @param  array<string, array{id:string, name:string}>  $amenitiesMap
     */
    protected function syncAmenities(Hotel $hotel, array $amenitiesMap): void
    {
        if (empty($amenitiesMap)) {
            return;
        }

        $byKey = null;
        $amenityIds = collect($amenitiesMap)
            ->pluck('name')
            ->filter()
            // TripJack sometimes lists a hotel's own (or a sister hotel's)
            // name as an amenity — "Shimla Mountain Resort" isn't a facility.
            ->reject(fn ($name) => Amenity::looksLikeHotelName($name, $hotel->title))
            // ...and sometimes bare numbers ("1", "2") — not facilities either.
            ->reject(fn ($name) => Amenity::isMeaningless($name))
            // "24 Hour Front Desk" and "24-hour front desk" are one amenity.
            ->unique(fn ($name) => Amenity::matchKey($name))
            ->map(function ($name) use (&$byKey) {
                $byKey ??= Amenity::where('type', 'hotel')->get(['id', 'name'])
                    ->mapWithKeys(fn (Amenity $a) => [Amenity::matchKey($a->name) => $a->id])->all();
                $key = Amenity::matchKey($name);

                return $byKey[$key] ??= Amenity::create(['name' => trim($name), 'type' => 'hotel'])->id;
            })
            ->values();

        $hotel->amenities()->sync($amenityIds);
    }

    /**
     * Cap on how many static room-type entries to sync per hotel. Live data
     * showed a large property can list 400+ entries — mostly rate-plan
     * variants of the same physical room ("Taj Club, Lounge Access" / "Taj
     * Club, 2 Single" / "Taj Club, Extra Bed" ...), not distinct room types.
     * Syncing all of them per hotel across the full catalogue would bloat
     * the table with low display-value rows and slow every hotel page. This
     * is a deliberate trade-off, not an oversight — raise it if you need
     * full fidelity for a specific hotel.
     */
    protected const MAX_ROOM_TYPES_PER_HOTEL = 1000; // was 40: big hotels (The Lodhi: 313) lost most rooms' photos

    /**
     * Syncs TripJack's static room-type catalogue (bed config, room photos,
     * occupancy, room-level amenities) into `room_types`. This is catalogue
     * content only — price/availability/cancellation always come from the
     * live Pricing/Review call, never from here (per TripJack's own docs:
     * static content "can be stale or incomplete for booking").
     *
     * @param  array<string, array>  $roomsMap
     */
    /**
     * Saves a hotel's rooms. $complete: the rooms are TripJack's whole list
     * (both content calls answered), so a room not in it is turned off and a
     * room it gives no photo loses its old one. A partial list (one call
     * only) just adds and updates: TripJack's two calls list different rooms
     * (Westin Goa: 0 in the bulk content, 173 in the single-hotel detail), so
     * one alone must not undo the other.
     */
    protected function syncRoomTypes(Hotel $hotel, array $roomsMap, bool $complete = false): void
    {
        if (empty($roomsMap)) {
            return;
        }

        if (count($roomsMap) > self::MAX_ROOM_TYPES_PER_HOTEL) {
            Log::channel('tripjack')->info('room_types_capped', [
                'hotel_id' => $hotel->id, 'available' => count($roomsMap), 'synced' => self::MAX_ROOM_TYPES_PER_HOTEL,
            ]);
            $roomsMap = array_slice($roomsMap, 0, self::MAX_ROOM_TYPES_PER_HOTEL, true);
        }

        $seenCodes = [];

        // Does this payload carry room photos at all? The bulk content does;
        // the single-hotel detail usually doesn't. When it does, it is the
        // truth: a room it gives no photo has none on TripJack either, so an
        // old photo saved for that room is cleared rather than kept.
        $payloadHasPhotos = $complete && collect($roomsMap)->contains(fn ($r) => ! empty($r['images']));

        foreach ($roomsMap as $room) {
            $tripjackRoomCode = trim((string) ($room['id'] ?? ''));
            // "0" is no id: no live rate can name that room, and every such
            // entry would land on one row (seen: "Run of House" with id 0).
            if ($tripjackRoomCode === '' || $tripjackRoomCode === '0') {
                continue;
            }
            $seenCodes[] = $tripjackRoomCode;

            $images = collect($room['images'] ?? [])
                ->flatMap(fn ($image) => $this->imageUrlsFromLinks($image['links'] ?? []))
                ->filter()
                ->reject(fn ($url) => $this->isGenericTripjackPlaceholder($url))
                ->unique()
                ->values();

            // TripJack's main photo: the block flagged "is_hero_image" (the
            // name TripJack really sends; "hero_image" is kept for older
            // payloads). TripJack's site shows it first; without this we
            // showed the first block's photo instead (Westin Goa Twin Room).
            $isHero = fn ($image) => filter_var($image['is_hero_image'] ?? $image['hero_image'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $heroImage = collect($room['images'] ?? [])->first($isHero);
            $heroUrl = $heroImage ? ($this->imageUrlsFromLinks($heroImage['links'] ?? [])[0] ?? null) : null;
            if ($heroUrl && $this->isGenericTripjackPlaceholder($heroUrl)) {
                $heroUrl = null;
            }
            $heroUrl ??= $images->first();
            // Main photo first, the rest in TripJack's order.
            if ($heroUrl) {
                $images = collect([$heroUrl])->concat($images)->unique()->values();
            }

            $roomAmenities = collect($room['amenities'] ?? [])->pluck('name')->filter()->values()->all();

            $occupancy = $room['occupancy']['max_allowed'] ?? [];
            // 0 here means "not provided by TripJack for this entry", not
            // "sleeps zero" — floor to a sane minimum rather than store it raw.
            $occupancyAdults = (int) ($occupancy['adults'] ?? 0);

            // Only what this payload actually has. TripJack's two content
            // endpoints differ: the single-hotel detail has no room photos,
            // and saving its empty values used to wipe the photos the bulk
            // content had given us — every room then showed "not available".
            $values = array_filter([
                'image_path' => $heroUrl,
                'images' => $images->isNotEmpty() ? $images->all() : null,
                'description' => $room['descriptions']['overview'] ?? null,
                // As TripJack's site shows it: "27.41 m² | 295.00 ft²" (or the one it has).
                'room_size' => collect([
                    ! empty($room['area']['square_meters']) ? number_format((float) $room['area']['square_meters'], 2, '.', '').' m²' : null,
                    ! empty($room['area']['square_feet']) ? number_format((float) $room['area']['square_feet'], 2, '.', '').' ft²' : null,
                ])->filter()->implode(' | ') ?: null,
                'bed_type' => $this->bedTypeSummary($room['bed_config'] ?? []) ?: null,
                'inclusions' => ! empty($roomAmenities) ? $roomAmenities : null,
            ], fn ($v) => $v !== null && $v !== '');
            if ($payloadHasPhotos && $images->isEmpty()) {
                $values['image_path'] = null;
                $values['images'] = null;
            }

            RoomType::updateOrCreate(
                ['hotel_id' => $hotel->id, 'tripjack_room_code' => $tripjackRoomCode],
                $values + [
                    'name' => $room['name'] ?? 'Room',
                    'occupancy_adults' => $occupancyAdults > 0 ? $occupancyAdults : 2,
                    'occupancy_children' => (int) ($occupancy['children'] ?? 0),
                    // TripJack's total, as its site shows; its clearly wrong
                    // numbers (250) give no badge rather than "Fits max. 370".
                    'max_guests' => ($total = (int) ($occupancy['total'] ?? 0)) >= 1 && $total <= RoomType::MAX_SENSIBLE_GUESTS ? $total : null,
                    'is_active' => true,
                ]
            );
        }

        // Deactivate room types no longer present in TripJack's catalogue
        // rather than deleting — preserves any admin overrides/history.
        if ($complete && ! empty($seenCodes)) {
            RoomType::where('hotel_id', $hotel->id)
                ->whereNotNull('tripjack_room_code')
                ->whereNotIn('tripjack_room_code', $seenCodes)
                ->update(['is_active' => false]);
        }
    }

    /**
     * Fetches real per-room data — including images, bed config, and
     * occupancy — via TripJack's single-hotel Static Detail API
     * (POST /hotel/static-detail), which routinely has full `rooms[]` data
     * (with images) for properties whose *bulk* fetchHotelContent() sync
     * returned an empty rooms map (see resyncAll()'s comment on why bulk
     * sync doesn't call this endpoint for every hotel — rate limiting).
     * Reuses syncRoomTypes()'s existing upsert/dedupe/deactivate logic
     * unchanged, so any stale rows from syncLiveRoomsFromPricing()'s
     * image-less `live-*` fallback are automatically deactivated once real
     * rows with real TripJack room ids land.
     *
     * Prefer this over syncLiveRoomsFromPricing() whenever possible — try
     * it first; only fall back to live-pricing-derived rooms if TripJack
     * genuinely has no static room content for this hotel either.
     *
     * @return array{synced:int, error:?string}
     */
    /**
     * A hotel's rooms and their photos, fresh from TripJack: the bulk content
     * and the single-hotel detail, saved together (syncRoomsFromBoth).
     *
     * @return array{rooms:int, with_photos:int, error:?string}
     */
    public function refreshRoomPhotos(Hotel $hotel): array
    {
        if ($hotel->source !== 'tripjack' || ! $hotel->tripjack_hotel_id) {
            return ['rooms' => 0, 'with_photos' => 0, 'error' => 'Not a TripJack-sourced hotel.'];
        }
        $error = null;
        $bulkRooms = null;
        try {
            $content = collect($this->client->fetchHotelContent([(string) $hotel->tripjack_hotel_id])['hotels'] ?? [])->first();
            $bulkRooms = $content['rooms'] ?? [];
        } catch (\Throwable $e) {
            $error = 'Hotel content: '.$e->getMessage();
        }
        $error ??= $this->syncRoomsFromBoth($hotel, $bulkRooms)['error'];

        return [
            'rooms' => $hotel->roomTypes()->count(),
            'with_photos' => $hotel->roomTypes()->whereNotNull('image_path')->count(),
            'error' => $error,
        ];
    }

    /**
     * Room photos for many hotels at once: one bulk content call per 100
     * hotels (TripJack's limit), so a nightly run of thousands stays under
     * its rate limits. Hotels the bulk content has no rooms for are left as
     * they are. Every hotel given is marked refreshed.
     *
     * @param  iterable<Hotel>  $hotels
     * @return array{hotels:int, with_rooms:int, failed_batches:int}
     */
    public function refreshRoomPhotosBulk(iterable $hotels): array
    {
        $done = $withRooms = $failed = 0;
        foreach (collect($hotels)->chunk(100) as $chunk) {
            try {
                $details = collect($this->client->fetchHotelContent($chunk->pluck('tripjack_hotel_id')->map('strval')->values()->all())['hotels'] ?? [])
                    ->keyBy(fn ($d) => (string) ($d['tjHotelId'] ?? $d['hid'] ?? $d['id'] ?? ''));
            } catch (\Throwable $e) {
                $failed++;
                Log::channel('tripjack')->warning('room_photos_bulk_failed', ['message' => $e->getMessage()]);
                usleep(2000000);

                continue;
            }
            foreach ($chunk as $hotel) {
                $rooms = $details->get((string) $hotel->tripjack_hotel_id)['rooms'] ?? [];
                try {
                    if ($this->syncRoomsFromBoth($hotel, $rooms)['rooms'] > 0) {
                        $withRooms++;
                    }
                } catch (\Throwable $e) {
                    Log::channel('tripjack')->warning('room_photos_single_failed', ['hotel_id' => $hotel->id, 'message' => $e->getMessage()]);
                }
                usleep(300000);
                $hotel->forceFill(['rooms_synced_at' => now()])->saveQuietly();
                $done++;
            }
            usleep(500000); // gentle on TripJack
        }

        return ['hotels' => $done, 'with_rooms' => $withRooms, 'failed_batches' => $failed];
    }

    /**
     * Both TripJack content calls, saved as one list: the bulk content's
     * rooms (given; null when that call failed) and the single-hotel
     * detail's (asked here). Rooms are joined by TripJack room id; a room's
     * photos are the detail's when it has any (TripJack's site uses it),
     * else the bulk content's. Only when both answered is the list complete
     * (see syncRoomTypes).
     *
     * @return array{rooms:int, error:?string}
     */
    protected function syncRoomsFromBoth(Hotel $hotel, ?array $bulkRooms): array
    {
        $detailRooms = null;
        $error = null;
        try {
            $detailRooms = $this->client->staticDetail($hotel->tripjack_hotel_id)['rooms'] ?? [];
        } catch (\Throwable $e) {
            Log::channel('tripjack')->warning('static_detail_room_sync_failed', ['hotel_id' => $hotel->id, 'message' => $e->getMessage()]);
            $error = 'TripJack static detail is temporarily unavailable for this hotel. Please try again shortly.';
        }

        $merged = [];
        foreach ([$bulkRooms ?? [], $detailRooms ?? []] as $rooms) {
            foreach ($rooms as $room) {
                $id = trim((string) ($room['id'] ?? ''));
                if ($id === '') {
                    continue;
                }
                $before = $merged[$id] ?? [];
                $merged[$id] = array_merge($before, array_filter($room, fn ($v) => $v !== null && $v !== '' && $v !== []));
                if (empty($room['images']) && ! empty($before['images'])) {
                    $merged[$id]['images'] = $before['images'];
                }
            }
        }

        // Complete only when both answered and at least one listed rooms.
        $complete = $bulkRooms !== null && $detailRooms !== null && $merged !== [];
        $this->syncRoomTypes($hotel, $merged, $complete);
        $hotel->forceFill(['rooms_synced_at' => now()])->saveQuietly();

        return ['rooms' => count($merged), 'error' => $error];
    }

    public function syncRoomImagesFromStaticDetail(Hotel $hotel): array
    {
        if ($hotel->source !== 'tripjack' || ! $hotel->tripjack_hotel_id) {
            return ['synced' => 0, 'error' => 'Not a TripJack-sourced hotel.'];
        }

        try {
            $response = $this->client->staticDetail($hotel->tripjack_hotel_id);
        } catch (\Throwable $e) {
            Log::channel('tripjack')->warning('static_detail_room_sync_failed', ['hotel_id' => $hotel->id, 'message' => $e->getMessage()]);

            return ['synced' => 0, 'error' => 'TripJack static detail is temporarily unavailable for this hotel. Please try again shortly.'];
        }

        $roomsMap = $response['rooms'] ?? [];
        $hotel->update(['rooms_synced_at' => now()]);

        if (empty($roomsMap)) {
            return ['synced' => 0, 'error' => 'TripJack has no static room content for this hotel either.'];
        }

        $this->syncRoomTypes($hotel, $roomsMap);

        return ['synced' => count($roomsMap), 'error' => null];
    }

    /**
     * Fallback for hotels whose TripJack static content has no room
     * catalogue at all (common — TripJack's own docs say static content
     * "can be stale or incomplete"; confirmed on real hotels that resync
     * cleanly but still return zero rooms). Calls the same live Pricing API
     * the public hotel page uses and derives admin-displayable room types
     * from the rate options it returns, since that's the only place this
     * hotel's rooms exist. Triggered on demand from the admin panel, not
     * during bulk resync, to avoid hammering the live pricing endpoint for
     * hundreds of hotels at once.
     *
     * Prefer syncRoomImagesFromStaticDetail() first — it returns real room
     * images, this does not (the live Pricing API has none). Only use this
     * when that one also comes back empty.
     *
     * @return array{synced:int, error:?string}
     */
    public function syncLiveRoomsFromPricing(Hotel $hotel): array
    {
        if ($hotel->source !== 'tripjack' || ! $hotel->tripjack_hotel_id) {
            return ['synced' => 0, 'error' => 'Not a TripJack-sourced hotel.'];
        }

        $checkIn = now()->addDay()->format('Y-m-d');
        $checkOut = now()->addDays(2)->format('Y-m-d');

        try {
            $response = $this->client->pricing(
                $hotel->tripjack_hotel_id,
                $checkIn,
                $checkOut,
                [['adults' => 2]],
                TripJackClient::newCorrelationId(),
            );
        } catch (\Throwable $e) {
            Log::channel('tripjack')->warning('live_room_sync_failed', ['hotel_id' => $hotel->id, 'message' => $e->getMessage()]);

            return ['synced' => 0, 'error' => 'Live rates are temporarily unavailable for this hotel. Please try again shortly.'];
        }

        $hotel->update(['rooms_synced_at' => now()]);

        $options = collect($response['options'] ?? []);
        if ($options->isEmpty()) {
            return ['synced' => 0, 'error' => 'TripJack returned no room options for this hotel and these dates.'];
        }

        // Group rate-plan variants (Breakfast/Non-Refundable/... of the same
        // physical room) under one room type, same as the public page does —
        // one row per distinct room name, not one per rate plan.
        $grouped = $options->groupBy(fn ($option) => collect($option['roomInfo'] ?? [])->pluck('name')->unique()->implode(' + ') ?: 'Standard Room');

        $seenCodes = [];
        foreach ($grouped as $roomName => $roomOptions) {
            $cheapest = $roomOptions->sortBy('pricing.totalPrice')->first();
            $roomInfo = collect($cheapest['roomInfo'] ?? [])->first();
            // TripJack's per-option `inclusions` array is routinely empty even
            // when the option clearly has one (e.g. "Breakfast") — that detail
            // lives in the separate `mealBasis` field instead. Fold both into
            // one inclusions list rather than losing mealBasis in a
            // description field nobody reads for TripJack-sourced rooms.
            $inclusions = collect($roomOptions)
                ->flatMap(fn ($o) => array_filter(array_merge(\App\Support\TripJackInclusions::split((array) ($o['inclusions'] ?? []))[0], [$o['mealBasis'] ?? null])))
                ->unique()
                ->values()
                ->all();
            // Prefer TripJack's own static room code (roomInfo[0].id) when
            // present — it's stable across resyncs — falling back to a name
            // slug only when TripJack omits it.
            $roomCode = 'live-'.($roomInfo['id'] ?? Str::slug($roomName));
            $seenCodes[] = $roomCode;

            RoomType::updateOrCreate(
                ['hotel_id' => $hotel->id, 'tripjack_room_code' => $roomCode],
                [
                    'name' => $roomName,
                    'occupancy_adults' => max(1, (int) ($roomInfo['adults'] ?? 2)),
                    'occupancy_children' => (int) ($roomInfo['children'] ?? 0),
                    'inclusions' => ! empty($inclusions) ? $inclusions : null,
                    'is_active' => true,
                ]
            );
        }

        RoomType::where('hotel_id', $hotel->id)
            ->whereNotNull('tripjack_room_code')
            ->where('tripjack_room_code', 'like', 'live-%')
            ->whereNotIn('tripjack_room_code', $seenCodes)
            ->update(['is_active' => false]);

        return ['synced' => count($seenCodes), 'error' => null];
    }
}
