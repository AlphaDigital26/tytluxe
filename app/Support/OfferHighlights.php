<?php

namespace App\Support;

use App\Models\Offer;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Live offers shown around the website: the offers strip on Home / Flights /
 * Hotels and the welcome pop-up. Cached briefly — every page asks.
 */
class OfferHighlights
{
    public const CACHE_SECONDS = 300;

    public static function enabled(): bool
    {
        return Setting::get('offers_page.is_visible', '1') === '1';
    }

    /**
     * Cards for the strip, newest-first within the admin's order.
     *
     * @param  string|null  $category  flights | hotels | packages | cruises; null for all
     * @return array<int, array<string, mixed>>
     */
    public static function cards(?string $category = null, int $limit = 10): array
    {
        if (! self::enabled()) {
            return [];
        }

        return array_slice(array_values(array_filter(
            self::all(),
            fn (array $c) => $category === null || $c['category'] === $category,
        )), 0, $limit);
    }

    /** Offers the admin ticked "Show in the welcome pop-up" (at most 3). */
    public static function popup(): array
    {
        if (! self::enabled()) {
            return [];
        }

        return array_slice(array_values(array_filter(self::all(), fn (array $c) => $c['popup'] && ! $c['coming_soon'])), 0, 3);
    }

    /** Changes when an offer changes, so a browser that closed the pop-up sees new offers. */
    public static function popupVersion(): string
    {
        return substr(md5(json_encode(array_column(self::popup(), 'id'))), 0, 8);
    }

    public static function forget(): void
    {
        Cache::forget('offer-highlights');
    }

    /** @return array<int, array<string, mixed>> */
    protected static function all(): array
    {
        // Offers decorate pages: a database hiccup must never break the page.
        try {
            return self::load();
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    /** @return array<int, array<string, mixed>> */
    protected static function load(): array
    {
        return Cache::remember('offer-highlights', self::CACHE_SECONDS, fn () => Offer::active()
            ->withCount(['bookings' => fn ($q) => Offer::countsAsUse($q)])
            ->orderBy('sort_order')->orderByDesc('created_at')
            ->get()
            ->reject(fn (Offer $o) => $o->usage_limit && $o->bookings_count >= $o->usage_limit)
            ->map(fn (Offer $o) => [
                'id' => $o->id,
                'category' => $o->category_key,
                'title' => $o->title,
                'subtitle' => $o->subtitle,
                'description' => $o->description,
                'discount' => (float) $o->discount_value > 0 ? $o->discount_label : null,
                'code' => $o->promo_code,
                'coming_soon' => (bool) $o->coming_soon,
                'popup' => (bool) $o->show_in_popup,
                'valid_to' => $o->valid_to?->format('d M Y'),
                'valid_to_iso' => $o->valid_to?->toDateString(),
                'conditions' => collect([
                    (float) $o->discount_value > 0 ? $o->discount_detail : null,
                    (float) $o->min_order_value > 0 ? 'Min. booking ₹'.number_format((float) $o->min_order_value, 0) : null,
                    $o->first_booking_only ? 'First booking only' : null,
                    $o->category_key === 'flights' && in_array($o->flight_scope, ['domestic', 'international'], true) ? ucfirst($o->flight_scope).' flights' : null,
                ])->filter()->implode(' · '),
                'image' => $o->resolved_image,
            ])->values()->all());
    }
}
