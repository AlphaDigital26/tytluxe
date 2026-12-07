<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Test or live TripJack, per product, switched from the admin
 * (TripJack Live Switch page). Both API keys live only in .env:
 *
 *   TRIPJACK_API_KEY       test (UAT) key
 *   TRIPJACK_LIVE_API_KEY  live key
 *
 * A product is live when its switch is on and the live key is set. The old
 * TRIPJACK_ENV=production still makes everything live, as before.
 */
class TripJackMode
{
    public const PRODUCTS = [
        'hotel' => 'Hotels',
        'flight' => 'Flights',
        'cab' => 'Cabs',
        'insurance' => 'Travel Insurance',
    ];

    public static function liveKeySet(): bool
    {
        return filled(config('services.tripjack.live.api_key'));
    }

    /** The whole site was put live through .env (TRIPJACK_ENV=production). */
    public static function liveByEnv(): bool
    {
        return config('services.tripjack.env') === 'production';
    }

    public static function switchedOn(string $product): bool
    {
        return (bool) Setting::get(self::settingKey($product), false);
    }

    public static function setSwitch(string $product, bool $on): void
    {
        Setting::set(self::settingKey($product), $on ? '1' : '0');
    }

    public static function isLive(string $product): bool
    {
        return self::liveByEnv() || (self::liveKeySet() && self::switchedOn($product));
    }

    public static function apiKey(string $product): string
    {
        return (string) (self::isLive($product) && self::liveKeySet()
            ? config('services.tripjack.live.api_key')
            : config('services.tripjack.api_key'));
    }

    /**
     * A TripJack setting for the product's current mode, e.g.
     * value('hotel', 'hms_base_url') or value('cab', 'cab.agent_id').
     * Live values sit under services.tripjack.live with the same path.
     */
    public static function value(string $product, string $key): mixed
    {
        $useLive = self::isLive($product) && ! self::liveByEnv();

        return config('services.tripjack.'.($useLive ? 'live.' : '').$key);
    }

    protected static function settingKey(string $product): string
    {
        abort_unless(isset(self::PRODUCTS[$product]), 500, "Unknown TripJack product {$product}");

        return 'tripjack_live_'.$product;
    }
}
