<?php

namespace App\Services;

use App\Support\InsuranceSettings;

/**
 * What a guest pays for travel insurance: the insurer's premium as TripJack
 * quotes it (TF, its GST included) + our optional ₹ markup per traveller
 * + 5% GST on that markup, with Razorpay's ~2.36% fee grossed up on top —
 * the cab formula (CabPricingService).
 *
 * TripJack charges our wallet less than TF: its net fare (NF = TF − our
 * commission + TDS on it). The difference is TYT Luxe's commission.
 */
class InsurancePricingService
{
    protected const MARKUP_GST_RATE = 0.05;

    protected const RAZORPAY_EFFECTIVE_RATE = 0.0236;

    public static function markupFor(int $travellers): float
    {
        return round(InsuranceSettings::markup() * max(1, $travellers), 2);
    }

    /**
     * @return array{supplier: float, markup: float, gst: float, gateway: float, total: float}
     */
    public static function price(float $premium, float $markup): array
    {
        $premium = round(max(0, $premium), 2);
        $markup = round(max(0, $markup), 2);
        $gst = round($markup * self::MARKUP_GST_RATE, 2);
        $net = $premium + $markup + $gst;
        $total = $net > 0 ? round($net / (1 - self::RAZORPAY_EFFECTIVE_RATE), 2) : 0.0;

        return [
            'supplier' => $premium,
            'markup' => $markup,
            'gst' => $gst,
            'gateway' => round($total - $net, 2),
            'total' => $total,
        ];
    }
}
