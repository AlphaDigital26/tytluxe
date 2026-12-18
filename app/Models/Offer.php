<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Offer extends Model
{
    /** @use HasFactory<\Database\Factories\OfferFactory> */
    use HasFactory, \App\Traits\ResolvesVerticalReference;

    /** Offers-page tab => the booking vertical its code applies to (null: enquiry only). */
    public const CATEGORY_VERTICAL = [
        'flights' => 'flight',
        'hotels' => 'hotel',
        'packages' => 'package',
        'cruises' => null,
    ];

    /** Paid booking statuses where a code counts as used. */
    public const USED_STATUSES = ['confirmed', 'completed', 'failed_needs_review'];

    /**
     * Bookings where the code counts as used: paid, or on the payment page
     * right now (an unpaid booking older than an hour has been left).
     */
    public static function countsAsUse($bookings)
    {
        return $bookings->where(fn ($q) => $q->whereIn('status', self::USED_STATUSES)
            ->orWhere(fn ($q) => $q->whereIn('status', ['pending_payment', 'payment_failed'])
                ->where('created_at', '>=', now()->subMinutes(Booking::ABANDONED_AFTER_MINUTES))));
    }

    protected $guarded = [];

    protected $casts = [
        'valid_from'   => 'date',
        'valid_to'     => 'date',
        'is_active'    => 'boolean',
        'coming_soon'  => 'boolean',
        'show_in_popup' => 'boolean',
        'discount_value' => 'decimal:2',
        'sort_order'   => 'integer',
        'is_upto'      => 'boolean',
        'min_order_value' => 'decimal:2',
        'max_discount' => 'decimal:2',
        'usage_limit' => 'integer',
        'per_user_limit' => 'integer',
        'first_booking_only' => 'boolean',
        'upto_options' => 'array',
    ];

    protected static function booted(): void
    {
        // Codes are matched case-insensitively; store them one way.
        static::saving(function (Offer $offer) {
            $offer->promo_code = filled($offer->promo_code) ? strtoupper(trim($offer->promo_code)) : null;
            // FLAT has no ceiling. UP TO: a % with a ceiling, or (₹) a set
            // amount under the "UP TO" amount shown.
            if (! $offer->is_upto) {
                $offer->max_discount = null;
            } elseif ($offer->discount_type !== 'fixed') {
                $offer->discount_type = 'percentage';
            }
            // Required column the admin form never asked for — follows the tab.
            $offer->applies_to_vertical = match ($offer->category_key) {
                'flights' => 'flight', 'hotels' => 'hotel', 'cruises' => 'cruise', 'packages' => 'package', default => 'all',
            };
        });
        static::saved(fn () => \App\Support\OfferHighlights::forget());
        static::deleted(fn () => \App\Support\OfferHighlights::forget());
    }

    // ── Relationships ────────────────────────────────────────────────

    public function enquiry() { return $this->belongsTo(Enquiry::class); }
    public function agent()   { return $this->belongsTo(User::class, 'agent_id'); }
    public function bookings() { return $this->hasMany(Booking::class); }

    // ── Helpers ──────────────────────────────────────────────────────

    /**
     * Returns the resolved public image URL:
     * uploaded file takes priority over external URL.
     */
    public function getResolvedImageAttribute(): ?string
    {
        if ($this->image_path && Storage::disk('public')->exists($this->image_path)) {
            return Storage::disk('public')->url($this->image_path);
        }
        return $this->image_url ?: null;
    }

    /**
     * The two kinds of offer:
     *  - FLAT: a set discount — "FLAT ₹500 OFF" (₹ amount) or "FLAT 10% OFF"
     *    (percentage of the booking, no ceiling).
     *  - UP TO: a percentage of the booking with a ceiling — "UP TO ₹2,000 OFF"
     *    (10% off, never more than ₹2,000).
     */
    public function isUpto(): bool
    {
        return (bool) $this->is_upto;
    }

    /** What guests read: "FLAT ₹500 OFF", "FLAT 10% OFF", "UP TO ₹2,000 OFF". */
    public function getDiscountLabelAttribute(): string
    {
        if ($this->isUpto()) {
            if ($this->discount_type === 'fixed') {
                // Shows the "UP TO" amount; gives discount_value (set by the admin).
                return 'UP TO ₹'.number_format((float) max($this->max_discount, $this->discount_value), 0).' OFF';
            }

            return (float) $this->max_discount > 0
                ? 'UP TO ₹'.number_format((float) $this->max_discount, 0).' OFF'
                : 'UP TO '.$this->percentText().' OFF';
        }

        return $this->discount_type === 'percentage'
            ? 'FLAT '.$this->percentText().' OFF'
            : 'FLAT ₹'.number_format((float) $this->discount_value, 0).' OFF';
    }

    /** The small print under the label: how the discount is worked out. */
    public function getDiscountDetailAttribute(): ?string
    {
        if ($this->isUpto() && $this->discount_type === 'percentage') {
            return $this->percentText().' off'.((float) $this->max_discount > 0 ? ', max ₹'.number_format((float) $this->max_discount, 0) : '');
        }

        return null;
    }

    private function percentText(): string
    {
        return rtrim(rtrim(number_format((float) $this->discount_value, 2, '.', ''), '0'), '.').'%';
    }

    /** The booking vertical this offer's code is for (null: cannot be applied online). */
    public function vertical(): ?string
    {
        return self::CATEGORY_VERTICAL[$this->category_key] ?? null;
    }

    /**
     * The ₹ discount on an order of $orderValue — the same every time:
     * FLAT: the ₹ amount or the % of the order; UP TO: the % of the order,
     * no more than the ceiling (max_discount),
     * never more than the order itself. 0 below the minimum order value.
     */
    public function calculateAppliedDiscount($orderValue = 0): float
    {
        $orderValue = (float) $orderValue;
        if ($orderValue <= 0 || ((float) $this->min_order_value > 0 && $orderValue < (float) $this->min_order_value)) {
            return 0.0;
        }

        $discount = $this->discount_type === 'percentage'
            ? $orderValue * (float) $this->discount_value / 100
            : (float) $this->discount_value;

        if ($this->isUpto() && (float) $this->max_discount > 0) {
            $discount = min($discount, (float) $this->max_discount);
        }

        return round(min($discount, $orderValue), 2);
    }

    /** Bookings that used this code (paid or being paid). */
    public function timesUsed(?int $userId = null): int
    {
        return self::countsAsUse($this->bookings())
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->count();
    }

    /**
     * Why this code can't be used on this order, in words for the guest —
     * or null when it can.
     *
     * @param  bool|null  $international  flights only: whether the trip is international
     */
    public function rejectionReason(?User $user, string $vertical, float $orderValue, ?bool $international = null): ?string
    {
        $today = now()->toDateString();

        if (! $this->is_active || $this->coming_soon || blank($this->promo_code)) {
            return 'This code is not active.';
        }
        if ($this->valid_from && $this->valid_from->toDateString() > $today) {
            return 'This code starts on '.$this->valid_from->format('d M Y').'.';
        }
        if ($this->valid_to && $this->valid_to->toDateString() < $today) {
            return 'This code has expired.';
        }
        if ($this->vertical() !== $vertical) {
            return 'This code is not valid for this booking.';
        }
        // A domestic- or international-only code needs to know which this is:
        // when the route can't be told, it isn't given (never guessed).
        if ($vertical === 'flight' && $this->flight_scope !== 'all'
            && ($international === null || $this->flight_scope !== ($international ? 'international' : 'domestic'))) {
            return 'This code is only for '.$this->flight_scope.' flights.';
        }
        if ((float) $this->min_order_value > 0 && $orderValue < (float) $this->min_order_value) {
            return 'This code needs a booking of at least ₹'.number_format((float) $this->min_order_value, 0).'.';
        }
        if ($this->usage_limit && $this->timesUsed() >= $this->usage_limit) {
            return 'This code has been fully used.';
        }
        if ($user && $this->per_user_limit && $this->timesUsed($user->id) >= $this->per_user_limit) {
            return 'You have already used this code.';
        }
        if ($this->first_booking_only && $user
            && Booking::where('user_id', $user->id)->whereIn('status', ['confirmed', 'completed'])->exists()) {
            return 'This code is only for your first booking.';
        }

        return null;
    }

    /** Finds an offer by its code, ignoring case and spaces. */
    public static function findByCode(?string $code): ?self
    {
        $code = strtoupper(trim((string) $code));

        return $code === '' ? null : static::where('promo_code', $code)->first();
    }

    /**
     * Scopes
     */
    public function scopeActive(Builder $query): Builder
    {
        $today = now()->toDateString();

        return $query->where('is_active', true)
            ->where('valid_to', '>=', $today)
            ->where(fn ($q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', $today)->orWhere('coming_soon', true));
    }
}
