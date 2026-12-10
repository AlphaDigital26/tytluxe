<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Travel insurance options the client controls from the admin's
 * Insurance → Insurance Settings page. A missing row (settings never saved)
 * falls back to the defaults here.
 */
class InsuranceSettings
{
    /** ₹ added per traveller on top of TripJack's premium. 0 = sell at the insurer's price and keep TripJack's commission. */
    public const DEFAULT_MARKUP = 0.0;

    public const DEFAULT_DISABLED_MESSAGE = 'Online travel insurance is paused for a short while. Please call or WhatsApp us and our team will arrange your cover.';

    /** @var array<string, mixed> values read during this request (bound as a scoped instance) */
    protected array $values = [];

    /**
     * Whether the Travel Insurance page is on the website at all. Off: the
     * page, its search and buying pages are not found, and its links are
     * hidden. Policies guests already bought keep working through
     * /booking/{reference}.
     */
    public static function pageVisible(): bool
    {
        return self::bool('insurance.page_visible', true);
    }

    public static function bookingEnabled(): bool
    {
        return self::bool('insurance.booking_enabled', true);
    }

    public static function disabledMessage(): string
    {
        return (string) (self::get('insurance.disabled_message') ?: self::DEFAULT_DISABLED_MESSAGE);
    }

    /** ₹ markup per insured traveller. */
    public static function markup(): float
    {
        $value = self::get('insurance.markup');

        return is_numeric($value) ? max(0.0, (float) $value) : self::DEFAULT_MARKUP;
    }

    public static function allowGuestCancel(): bool
    {
        return self::bool('insurance.allow_guest_cancel', true);
    }

    /** @param  array<string, mixed>  $values  key (without the "insurance." prefix) => value */
    public static function save(array $values): void
    {
        foreach ($values as $key => $value) {
            Setting::set('insurance.'.$key, is_bool($value) ? ($value ? '1' : '0') : (string) $value);
        }
        app()->forgetInstance(self::class);
    }

    protected static function bool(string $key, bool $default): bool
    {
        $value = self::get($key);

        return $value === null ? $default : $value === '1';
    }

    protected static function get(string $key): mixed
    {
        $store = app(self::class);
        if (! array_key_exists($key, $store->values)) {
            $store->values[$key] = Setting::get($key);
        }

        return $store->values[$key];
    }
}
