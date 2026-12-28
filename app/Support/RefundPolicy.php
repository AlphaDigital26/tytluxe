<?php

namespace App\Support;

/**
 * Flights use flightCancellation() below since 2026-12-15; the rest of this
 * note is the rule hotels still follow.
 *
 * How much a guest gets back when they cancel (business rule, 2026-10-08):
 *
 * - With a cancellation penalty: exactly what TripJack refunds us — our
 *   markup is not refunded (TripJack refunds 20,000 → guest gets 20,000).
 * - Free cancellation (TripJack refunds us its whole price): everything the
 *   guest paid, minus a flat fee.
 *
 * The flat fee (2026-10-13): our management fee alone — none on new hotel
 * or flight bookings since 2026-12-09 (₹0, so a full refund); older bookings
 * keep the ₹50 hotel / ₹100 flight they were charged — its GST IS refunded (₹3,059 paid → ₹3,009 back). The fee is
 * never refunded in any case. Older bookings without it keep a flat
 * FREE_CANCELLATION_FEE (30,000 paid → 29,900).
 *
 * A booking that fails after payment (airline/hotel couldn't confirm it) is
 * not a cancellation — it is still refunded in full, elsewhere.
 */
class RefundPolicy
{
    public const FREE_CANCELLATION_FEE = 100.0;

    /**
     * @param  float  $paid  what the guest paid us for what is being cancelled
     * @param  float  $supplierCost  TripJack's price for it
     * @param  float  $supplierRefund  what TripJack refunds us
     * @param  float|null  $managementFee  Booking::nonRefundableFee() — null on older bookings
     */
    public static function cancellationRefund(float $paid, float $supplierCost, float $supplierRefund, ?float $managementFee = null): float
    {
        if ($paid <= 0 || $supplierRefund <= 0) {
            return 0.0;
        }

        $keep = $managementFee ?? self::FREE_CANCELLATION_FEE;

        if (self::isFreeCancellation($supplierCost, $supplierRefund)) {
            return round(max(0.0, $paid - $keep), 2);
        }

        return round(max(0.0, min($paid - ($managementFee ?? 0.0), $supplierRefund)), 2);
    }

    /** Flights: our cancellation fee per passenger, before its 18% GST (founder, 2026-12-15). */
    public const FLIGHT_CANCELLATION_FEE = 100.0;

    public const FLIGHT_CANCELLATION_FEE_GST_RATE = 0.18;

    /** ₹118 per passenger (₹100 + 18% GST). */
    public static function flightCancellationFee(int $passengers): float
    {
        return round(max(0, $passengers) * self::FLIGHT_CANCELLATION_FEE * (1 + self::FLIGHT_CANCELLATION_FEE_GST_RATE), 2);
    }

    /**
     * Flights (founder, 2026-12-15): a guest cancellation refunds our whole
     * markup too. The guest loses only the airline's charges, the online
     * payment charge (Razorpay keeps its fee) and our ₹118 per passenger —
     * also on a free cancellation, where it is called a portal fee.
     *
     *   refund = TripJack's refund + markup − ₹118 × passengers
     *
     * The payment charge is lost simply by not being part of that sum (the
     * guest paid TripJack's price + markup + payment charge); it must not be
     * subtracted again. Fixed 2026-12-22: until then it was taken off twice.
     * $gateway is only returned, for the cancel page's breakdown.
     *
     * For part of a booking, markup and payment charge are that part's share.
     * Never more than $stillRefundable, never below zero.
     *
     * @return array{refund: float, airline_charges: float, gateway: float, fee: float, free: bool}
     */
    public static function flightCancellation(float $supplierPart, float $supplierRefund, float $markup, float $gateway, int $passengers, float $stillRefundable): array
    {
        $fee = self::flightCancellationFee($passengers);
        $airlineCharges = round(max(0.0, $supplierPart - $supplierRefund), 2);
        $refund = $supplierRefund > 0 || $markup > 0
            ? round(max(0.0, min($stillRefundable, $supplierRefund + $markup - $fee)), 2)
            : 0.0;

        return [
            'refund' => $refund,
            'airline_charges' => $airlineCharges,
            'gateway' => round($gateway, 2),
            'fee' => $fee,
            'free' => $airlineCharges < 0.01,
        ];
    }

    /** TripJack gives back its whole price — nothing was kept as a penalty. */
    public static function isFreeCancellation(float $supplierCost, float $supplierRefund): bool
    {
        return $supplierCost > 0 && $supplierRefund >= $supplierCost - 0.01;
    }

    /** Hotels: our cancellation fee per room per night, before its 18% GST (founder, 2026-12-28). */
    public const HOTEL_CANCELLATION_FEE = 50.0;

    public const HOTEL_CANCELLATION_FEE_GST_RATE = 0.18;

    /** ₹59 per room per night (₹50 + 18% GST): 3 rooms × 5 nights = ₹885. */
    public static function hotelCancellationFee(int $roomNights): float
    {
        return round(max(1, $roomNights) * self::HOTEL_CANCELLATION_FEE * (1 + self::HOTEL_CANCELLATION_FEE_GST_RATE), 2);
    }

    /**
     * Hotels: TripJack refunds its price minus the hotel's penalty.
     *
     * Bookings made since 2026-12-28 carry $cancellationFee (founder): on
     * every cancellation, free or not, the guest also loses that fee and
     * the online payment charge ($gateway, Razorpay keeps its fee), like
     * flights. Our markup is still kept when the hotel charges a penalty:
     *
     *   free:    refund = paid − payment charge − fee
     *   penalty: refund = TripJack's refund − fee (at most the free amount)
     *
     * Older bookings ($cancellationFee null) keep their rule
     * (cancellationRefund()).
     */
    public static function hotelRefund(float $paid, float $tripjackPrice, float $penalty, ?float $managementFee = null, ?float $cancellationFee = null, float $gateway = 0.0): float
    {
        $supplierRefund = max(0.0, $tripjackPrice - $penalty);
        if ($cancellationFee === null) {
            return self::cancellationRefund($paid, $tripjackPrice, $supplierRefund, $managementFee);
        }
        if ($paid <= 0 || $supplierRefund <= 0) {
            return 0.0;
        }

        $mostBack = $paid - max(0.0, $gateway) - $cancellationFee - ($managementFee ?? 0.0);

        return round(max(0.0, self::isFreeCancellation($tripjackPrice, $supplierRefund)
            ? $mostBack
            : min($mostBack, $supplierRefund - $cancellationFee)), 2);
    }
}
