<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Offer;
use App\Models\User;
use RuntimeException;

/**
 * Applies an offer's promo code to a flight or hotel booking awaiting
 * payment: total_amount drops by discount_amount and offer_id records the
 * code, so the Razorpay order, invoice and refunds all use the amount paid.
 *
 * The discount never exceeds our own markup on the booking (margin + its
 * GST): TripJack's fare and the payment charge are always covered, so a
 * code can never sell below cost (founder, 2026-12-15).
 */
class PromoCodeService
{
    public const VERTICALS = ['flight', 'hotel'];

    /** What the booking costs without any code. */
    public static function fullPrice(Booking $booking): float
    {
        return round((float) $booking->total_amount + (float) $booking->discount_amount, 2);
    }

    /** The most any code can take off this booking: our markup on it. */
    public static function maxDiscount(Booking $booking): float
    {
        return round(max(0.0, (float) $booking->margin_amount + (float) $booking->gst_on_margin), 2);
    }

    public static function canUseCodes(Booking $booking): bool
    {
        return in_array($booking->vertical, self::VERTICALS, true)
            && in_array($booking->status, ['pending_payment', 'payment_failed'], true);
    }

    /**
     * @return float the discount given
     *
     * @throws RuntimeException with a message for the guest
     */
    public function apply(Booking $booking, string $code, ?User $user): float
    {
        if (! self::canUseCodes($booking)) {
            throw new RuntimeException('A promo code can no longer be added to this booking.');
        }

        $offer = Offer::findByCode($code);
        if (! $offer) {
            throw new RuntimeException('This promo code is not valid.');
        }

        $full = self::fullPrice($booking);
        $reason = $offer->rejectionReason($user, $booking->vertical, $full, $booking->vertical === 'flight' ? self::isInternational($booking) : null);
        // This booking itself counts as a use while it's being paid for.
        if ($reason && $booking->offer_id === $offer->id && in_array($reason, ['This code has been fully used.', 'You have already used this code.'], true)) {
            $reason = null;
        }
        if ($reason) {
            throw new RuntimeException($reason);
        }

        $discount = min($offer->calculateAppliedDiscount($full), self::maxDiscount($booking));
        if ($discount <= 0) {
            throw new RuntimeException('This promo code gives no discount on this booking.');
        }

        $this->set($booking, $offer->id, $discount);

        return $discount;
    }

    public function remove(Booking $booking): void
    {
        if (self::canUseCodes($booking) && $booking->offer_id) {
            $this->set($booking, null, 0.0);
        }
    }

    /**
     * After a reprice (total_amount set back to the full new price): applies
     * the same code again on the new price, or drops it if no longer valid.
     */
    public function reapplyAfterReprice(Booking $booking): void
    {
        $offer = $booking->offer_id ? Offer::find($booking->offer_id) : null;
        $booking->forceFill(['discount_amount' => 0])->saveQuietly();
        if (! $offer) {
            $booking->forceFill(['offer_id' => null])->saveQuietly();

            return;
        }
        try {
            $this->apply($booking, (string) $offer->promo_code, $booking->user);
        } catch (RuntimeException) {
            $booking->forceFill(['offer_id' => null])->saveQuietly();
        }
    }

    protected function set(Booking $booking, ?int $offerId, float $discount): void
    {
        $full = self::fullPrice($booking);
        $booking->forceFill([
            'offer_id' => $offerId,
            'discount_amount' => round($discount, 2),
            'total_amount' => round($full - $discount, 2),
        ])->saveQuietly();
    }

    /** Whether any flight on the booking leaves or lands outside India (null: unknown). */
    public static function isInternational(Booking $booking): ?bool
    {
        $trips = $booking->flight_segments_payload['fareSource']['response']['tripInfos'] ?? null;
        if (! is_array($trips) || $trips === []) {
            return null;
        }

        foreach ($trips as $trip) {
            if (FlightPricingService::legIsInternational($trip['sI'] ?? [])) {
                return true;
            }
        }

        return false;
    }
}
