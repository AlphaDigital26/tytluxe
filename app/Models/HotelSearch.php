<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What guests search in the hotel search box (admin → Hotels → Searches):
 * the text typed, what it opened and how often. Shows the places guests
 * look for that the website does not have yet, and puts what guests pick
 * most higher in the box (pickCounts()).
 *
 * target: "city:12", "state:Goa|India", "country:India", "area:12:Dadar",
 * "place:703" (an area or landmark from the map), "hotel:5", or '' when the
 * search found nothing.
 */
class HotelSearch extends Model
{
    protected $guarded = [];

    protected $casts = [
        'last_searched_at' => 'datetime',
        'searches' => 'integer',
    ];

    /** One guest's same search is counted once in this long (page 2, a filter, a new sort reload the page). */
    public const SAME_SEARCH_MINUTES = 30;

    /** Picks older than this no longer move a place up the box. */
    public const PICKS_DAYS = 90;

    /** Rows not searched again for this long are removed. */
    public const KEEP_DAYS = 365;

    public static function normalize(string $term): string
    {
        return mb_substr(mb_strtolower(trim(preg_replace('/\s+/u', ' ', strip_tags($term)))), 0, 100);
    }

    /** Counts one search; false when this guest already did it a moment ago (or there is nothing to count). */
    public static function record(string $term, string $target, ?string $label = null): bool
    {
        $term = self::normalize($term);
        if (mb_strlen($term) < 2) {
            return false;
        }
        $key = $term.'|'.$target;
        $now = now()->timestamp;
        $seen = array_filter((array) session('hotel_search_seen', []), fn ($at) => $at > $now - self::SAME_SEARCH_MINUTES * 60);
        if (isset($seen[$key])) {
            return false;
        }
        $seen[$key] = $now;
        session(['hotel_search_seen' => array_slice($seen, -50, null, true)]);

        $at = now();
        self::upsert(
            [['term' => $term, 'target' => $target, 'label' => $label ? mb_substr($label, 0, 150) : null, 'searches' => 1, 'last_searched_at' => $at, 'created_at' => $at, 'updated_at' => $at]],
            ['term', 'target'],
            // The latest name of what it opened ('label' as just sent).
            ['searches' => DB::raw('searches + 1'), 'label', 'last_searched_at', 'updated_at'],
        );

        return true;
    }

    /**
     * Typed in the box and nothing was suggested. Typing on ("zir" → "ziro")
     * or deleting letters replaces this guest's last such text, so one search
     * is one row, not one per letter.
     */
    public static function recordNothingSuggested(string $term): void
    {
        $term = self::normalize($term);
        if (mb_strlen($term) < 3) {
            return;
        }
        $last = session('hotel_search_typing');
        if (is_array($last) && $last['at'] > now()->timestamp - 120 && $last['term'] !== $term
            && (str_starts_with($term, $last['term']) || str_starts_with($last['term'], $term))) {
            self::forget($last['term'], '');
        }
        if (self::record($term, '', null)) {
            session(['hotel_search_typing' => ['term' => $term, 'at' => now()->timestamp]]);
        }
    }

    /** Takes back one count of this guest's search (and its "seen" mark). */
    private static function forget(string $term, string $target): void
    {
        $row = self::where('term', $term)->where('target', $target)->first();
        if ($row) {
            $row->searches > 1 ? $row->decrement('searches') : $row->delete();
        }
        $seen = (array) session('hotel_search_seen', []);
        unset($seen[$term.'|'.$target]);
        session(['hotel_search_seen' => $seen]);
    }

    /**
     * How often guests opened each place and hotel from the search box in the
     * last PICKS_DAYS days. Kept for an hour.
     *
     * @return array{cities: array<int, int>, places: array<int, int>, hotels: array<int, int>, states: array<string, int>, countries: array<string, int>}
     */
    public static function pickCounts(): array
    {
        return Cache::remember('hotel-suggest:picks', 3600, function () {
            $picks = ['cities' => [], 'places' => [], 'hotels' => [], 'states' => [], 'countries' => []];
            $rows = self::where('target', '!=', '')->where('last_searched_at', '>=', now()->subDays(self::PICKS_DAYS))
                ->groupBy('target')->selectRaw('target, SUM(searches) AS n')->pluck('n', 'target');
            foreach ($rows as $target => $n) {
                [$type, $rest] = array_pad(explode(':', (string) $target, 2), 2, '');
                $bucket = ['city' => 'cities', 'place' => 'places', 'hotel' => 'hotels', 'state' => 'states', 'country' => 'countries'][$type] ?? null;
                if (! $bucket) {
                    continue;
                }
                // States and countries by name, lower-case ("goa|india"), as the search box keys them.
                $id = in_array($bucket, ['states', 'countries'], true) ? mb_strtolower(trim($rest)) : (int) $rest;
                $picks[$bucket][$id] = ($picks[$bucket][$id] ?? 0) + (int) $n;
            }

            return $picks;
        });
    }
}
