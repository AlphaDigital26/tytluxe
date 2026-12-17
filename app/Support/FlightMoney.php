<?php

namespace App\Support;

/**
 * How flight amounts are written (founder, 2026-12-17: whole rupees
 * everywhere, e.g. "5,469").
 *
 * Flight prices are whole rupees since then (FlightPricingService::price()),
 * so they print without paise. An amount that really has paise — a refund,
 * or a booking made before the change — keeps them, so what we show is
 * always the exact money paid or refunded.
 */
class FlightMoney
{
    /** "5,469" — or "4,255.49" when the amount really has paise. */
    public static function format(float|int|string|null $amount): string
    {
        $amount = round((float) $amount, 2);

        return number_format($amount, fmod(abs($amount), 1.0) < 0.005 ? 0 : 2);
    }

    /**
     * A fare split into base and "taxes and fees" in whole rupees that add
     * up to the whole total: base is rounded, taxes is whatever is left.
     *
     * @return array{0: float, 1: float} [base, taxes]
     */
    public static function split(float $base, float $total): array
    {
        $base = round($base);

        return [$base, round($total) - $base];
    }
}
