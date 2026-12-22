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
        $discount = (float) $booking->discount_amount;

        return round((float) $booking->total_amount + $discount + self::paymentChargeSaving((string) $booking->vertical, $discount), 2);
    }

    /**
     * Razorpay takes its 2.36% from what the guest actually pays, so a
     * discount also lowers the payment charge built into the price: the
     * guest saves discount ÷ (1 − 2.36%) in all, not just the discount
     * (₹100 off → ₹2.42 less payment charge too). Same as the offline
     * invoice, which grosses up the amount due after the discount. Whole
     * rupees on flights, like their prices.
     */
    public static function paymentChargeSaving(string $vertical, float $discount): float
    {
        if ($discount <= 0) {
            return 0.0;
        }
        $rate = HotelPricingService::formula()['razorpayRate'];
        $saving = $discount * $rate / (1 - $rate);

        return $vertical === 'flight' ? (float) round($saving) : round($saving, 2);
    }

    /** The price after a code: full price − discount − the payment charge on it. */
    public static function priceAfter(string $vertical, float $fullPrice, float $discount): float
    {
        return round($fullPrice - $discount - self::paymentChargeSaving($vertical, $discount), 2);
    }

    /**
     * Flight prices are whole rupees (founder, 2026-12-17), so a flight
     * discount is too — rounded down, so the price stays whole and the
     * guest never gets more off than the code allows.
     */
    protected static function wholeForFlights(string $vertical, float $discount): float
    {
        return $vertical === 'flight' ? floor(round($discount, 2)) : round($discount, 2);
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
     * The discount a code gives on a price (review pages, before a booking
     * exists), capped at $maxDiscount — our markup on it.
     *
     * @return array{offer: Offer, discount: float}
     *
     * @throws RuntimeException with a message for the guest
     */
    public function quote(string $code, string $vertical, float $fullPrice, float $maxDiscount, ?User $user, ?bool $international = null): array
    {
        $offer = Offer::findByCode($code);
        if (! $offer) {
            throw new RuntimeException('This promo code is not valid.');
        }
        if ($reason = $offer->rejectionReason($user, $vertical, $fullPrice, $international)) {
            throw new RuntimeException($reason);
        }
        $discount = self::wholeForFlights($vertical, min($offer->calculateAppliedDiscount($fullPrice), max(0.0, $maxDiscount)));
        if ($discount <= 0) {
            throw new RuntimeException('This promo code gives no discount on this booking.');
        }

        return ['offer' => $offer, 'discount' => $discount];
    }

    /**
     * Codes the guest can tap on a review page: live codes for this kind of
     * booking, each with what it would save (or why it can't be used).
     *
     * @return array<int, array{code: string, title: string, label: string, saving: float, reason: ?string}>
     */
    public function available(string $vertical, float $fullPrice, float $maxDiscount, ?User $user, ?bool $international = null): array
    {
        $category = array_search($vertical, Offer::CATEGORY_VERTICAL, true);

        return Offer::active()->where('category_key', $category)->whereNotNull('promo_code')->where('coming_soon', false)
            ->orderBy('sort_order')->limit(6)->get()
            ->map(function (Offer $o) use ($vertical, $fullPrice, $maxDiscount, $user, $international) {
                $reason = $o->rejectionReason($user, $vertical, $fullPrice, $international);
                if ($reason === 'This code has been fully used.') {
                    return null;
                }

                return [
                    'code' => $o->promo_code,
                    'title' => $o->title,
                    'label' => $o->discount_label,
                    'saving' => $reason ? 0.0 : self::wholeForFlights($vertical, min($o->calculateAppliedDiscount($fullPrice), max(0.0, $maxDiscount))),
                    'reason' => $reason,
                ];
            })->filter()->sortByDesc('saving')->values()->all();
    }

    /** Remembers the code chosen on a review page until the booking is made. */
    public static function remember(string $vertical, ?string $code): void
    {
        $code ? session()->put("review_promo.$vertical", ['code' => strtoupper(trim($code)), 'at' => now()->timestamp])
              : session()->forget("review_promo.$vertical");
    }

    /** The code chosen on the review page (within the last hour), if any. */
    public static function remembered(string $vertical): ?string
    {
        $saved = session("review_promo.$vertical");

        return $saved && now()->timestamp - (int) ($saved['at'] ?? 0) < 3600 ? $saved['code'] : null;
    }

    /**
     * Payment page of a booking just made: applies the code chosen on the
     * review page. Returns an error for the guest if it no longer applies.
     */
    public function applyRemembered(Booking $booking, ?User $user): ?string
    {
        $code = self::canUseCodes($booking) && ! $booking->offer_id ? self::remembered($booking->vertical) : null;
        if (! $code) {
            return null;
        }
        session()->forget("review_promo.{$booking->vertical}");
        try {
            $this->apply($booking, $code, $user);

            return null;
        } catch (RuntimeException $e) {
            return "Promo code $code could not be applied: ".$e->getMessage();
        }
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

        $discount = self::wholeForFlights($booking->vertical, min($offer->calculateAppliedDiscount($full), self::maxDiscount($booking)));
        if ($discount <= 0) {
            throw new RuntimeException('This promo code gives no discount on this booking.');
        }

        $this->set($booking, $offer->id, $discount);

        return $discount;
    }

    /**
     * Before payment: checks a code already on this booking is still within
     * its limits, counting every OTHER booking that used it. Stops one
     * once-per-guest code being paid on two bookings (e.g. an old payment
     * page reopened after another booking used the code). Drops the code,
     * and the discount, when it no longer fits.
     *
     * @return string|null a message for the guest when the code was removed
     */
    public function recheckApplied(Booking $booking): ?string
    {
        if (! $booking->offer_id || ! self::canUseCodes($booking)) {
            return null;
        }
        $offer = Offer::find($booking->offer_id);
        $others = fn (?int $userId = null) => $offer
            ? Offer::countsAsUse($offer->bookings())->whereKeyNot($booking->id)
                ->when($userId, fn ($q) => $q->where('user_id', $userId))->count()
            : 0;

        $reason = match (true) {
            ! $offer || ! $offer->is_active => 'it is no longer available.',
            $offer->usage_limit && $others() >= $offer->usage_limit => 'it has been fully used.',
            $booking->user_id && $offer->per_user_limit && $others($booking->user_id) >= $offer->per_user_limit => 'you have already used it on another booking.',
            default => null,
        };
        if (! $reason) {
            return null;
        }
        $code = $offer?->promo_code;
        $this->set($booking, null, 0.0);

        return 'Promo code '.($code ? $code.' ' : '').'was removed because '.$reason;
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

    /**
     * The invoice keeps "Discount" at the code's own amount; the payment
     * charge it saves comes off the booking's Razorpay recovery and so off
     * "Taxes & Fees" (tax_amount), keeping base + taxes − discount = total.
     */
    protected function set(Booking $booking, ?int $offerId, float $discount): void
    {
        $vertical = (string) $booking->vertical;
        $full = self::fullPrice($booking);
        // Undo the saving of any code already on it, then take the new one.
        $change = self::paymentChargeSaving($vertical, (float) $booking->discount_amount) - self::paymentChargeSaving($vertical, $discount);
        $booking->forceFill([
            'offer_id' => $offerId,
            'discount_amount' => round($discount, 2),
            'total_amount' => self::priceAfter($vertical, $full, $discount),
            'razorpay_recovery' => round((float) $booking->razorpay_recovery + $change, 2),
            'tax_amount' => round((float) $booking->tax_amount + $change, 2),
        ])->saveQuietly();
    }

    /** Whether any flight on the booking leaves or lands outside India (null: unknown). */
    public static function isInternational(Booking $booking): ?bool
    {
        return self::tripsInternational($booking->flight_segments_payload['fareSource']['response']['tripInfos'] ?? null);
    }

    /** Same, from TripJack's tripInfos (a review draft's response). */
    public static function tripsInternational($trips): ?bool
    {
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
