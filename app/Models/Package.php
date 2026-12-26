<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Package extends Model
{
    /** @use HasFactory<\Database\Factories\PackageFactory> */
    use HasFactory;

    /**
     * Deleting moves a package to the admin's Bin (deleted_at): hidden from
     * the website and lists, restorable for BIN_DAYS days, then erased by
     * packages:empty-bin. A package with bookings is never erased.
     */
    use SoftDeletes;

    /** Days a deleted package stays restorable in the Bin. */
    public const BIN_DAYS = 30;

    public function bookings() { return $this->hasMany(Booking::class); }

    /** Erasing it would blank the package name on guests' bookings and invoices. */
    public function canBeErased(): bool
    {
        return ! $this->bookings()->exists();
    }

    /** When the Bin erases this package (null when it isn't in the Bin). */
    public function erasesOn(): ?\Illuminate\Support\Carbon
    {
        return $this->deleted_at?->copy()->addDays(self::BIN_DAYS);
    }

    protected $guarded = [];

    /**
     * The web address is always a proper slug ("thailand-escape-4n-5d"):
     * a title typed in with spaces, dashes or "4N/5D" would give a page
     * nobody can open (the "/" splits the address).
     */
    public function setSlugAttribute(?string $value): void
    {
        $this->attributes['slug'] = \Illuminate\Support\Str::slug((string) $value) ?: 'package-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6));
    }

    /**
     * The Starting Price is optional: empty or ₹0 reads as null, so every
     * page shows "Price on Request" instead of "From ₹0".
     */
    protected function priceFrom(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(
            get: fn ($value) => $value !== null && (float) $value > 0 ? $value : null,
            set: fn ($value) => $value !== null && $value !== '' && (float) $value > 0 ? $value : null,
        );
    }

    /** Group quote, e.g. ['total' => 120000, 'travellers' => 6, 'perPerson' => 20000]; null when not set. */
    public function groupPrice(): ?array
    {
        $pax = (int) $this->total_travellers;
        $total = (float) $this->total_price;

        return $pax > 0 && $total > 0 ? ['total' => $total, 'travellers' => $pax, 'perPerson' => round($total / $pax)] : null;
    }

    protected $casts = [
        'departure_from' => 'array',
        'arrival_cities' => 'array',
        'notes' => 'array',
        'sharing_prices' => 'array',
        'online_booking' => 'boolean',
    ];

    /**
     * What a guest can pick, per person: the sharing prices (Quad/Triple/
     * Double…) when the package has them, else the one "Starting From" price.
     *
     * @return array<int, array{label: string, price: float}>
     */
    public function priceOptions(): array
    {
        $options = collect($this->sharing_prices ?? [])
            ->filter(fn ($o) => filled($o['label'] ?? null) && (float) ($o['price'] ?? 0) > 0)
            ->map(fn ($o) => ['label' => trim((string) $o['label']), 'price' => round((float) $o['price'], 2)])
            ->values()
            ->all();

        if ($options === [] && (float) $this->price_from > 0) {
            $options = [['label' => 'Per person', 'price' => round((float) $this->price_from, 2)]];
        }

        return $options;
    }

    /** Guests can book and pay on the website (group tours the client switched on). */
    /**
     * Only a guest with a fully paid booking of this package may review it
     * (not one who has paid only the booking amount, nor a cancelled one).
     */
    public function canBeReviewedBy(?int $userId): bool
    {
        if ($userId === null) {
            return false;
        }

        // Fully paid trips that have ended (return date, or departure when no return date).
        $tripsTaken = Booking::where('user_id', $userId)
            ->where('vertical', 'package')
            ->where('package_id', $this->id)
            ->where('status', 'confirmed')
            ->whereNull('cancellation_requested_at')
            ->where(fn ($q) => $q->whereNull('package_balance_amount')->orWhere('package_balance_amount', '<=', 0))
            ->where(fn ($q) => $q->whereDate('check_out', '<', today())
                ->orWhere(fn ($q) => $q->whereNull('check_out')->whereDate('check_in', '<', today())))
            ->count();

        // Trips booked offline: the team marked the guest's package enquiry
        // "Booked" (converted). Matched by account, or by the account's email
        // for enquiries the team typed in; reviewable once the trip date passed.
        $email = User::whereKey($userId)->value('email');
        $tripsTaken += Enquiry::where('vertical', 'package')
            ->where('reference_id', $this->id)
            ->where('status', 'converted')
            ->where(fn ($q) => $q->where('user_id', $userId)
                ->when(filled($email), fn ($q) => $q->orWhere(fn ($q) => $q->whereNull('user_id')->where('email', $email))))
            ->where(fn ($q) => $q->whereNull('travel_date_from')->orWhereDate('travel_date_from', '<', today()))
            ->count();

        // One review per trip taken.
        $reviewsWritten = $this->reviews()->where('user_id', $userId)->count();

        return $tripsTaken > $reviewsWritten;
    }

    public function acceptsOnlineBooking(): bool
    {
        return config('company.package_online_booking') && $this->online_booking && $this->is_active && $this->tour_type !== 'custom' && $this->priceOptions() !== [];
    }

    /** Departures still open for online booking, soonest first. */
    public function bookableDepartures()
    {
        return $this->departures->filter(fn (PackageDeparture $d) => $d->isOpenForBooking())->values();
    }

    public function destination()   { return $this->belongsTo(Destination::class); }
    public function inclusions()    { return $this->hasMany(PackageInclusion::class); }
    public function images()        { return $this->hasMany(PackageImage::class); }
    public function reviews()       { return $this->hasMany(Review::class, 'reference_id')->where('vertical', 'package'); }
    public function itineraryDays() { return $this->hasMany(PackageItineraryDay::class)->orderBy('sort_order')->orderBy('day_number'); }
    public function highlights()    { return $this->hasMany(PackageHighlight::class)->orderBy('sort_order'); }
    public function exclusions()    { return $this->hasMany(PackageExclusion::class)->orderBy('sort_order'); }
    public function departures()    { return $this->hasMany(PackageDeparture::class)->orderBy('start_date'); }
    public function stays()         { return $this->hasMany(PackageStay::class)->orderBy('sort_order'); }
    public function flights()       { return $this->hasMany(PackageFlight::class)->orderBy('sort_order'); }
    public function amenities()     { return $this->belongsToMany(Amenity::class, 'amenity_package'); }

    public function getHeroImageUrlAttribute()
    {
        if ($this->hero_bg_image) {
            if (\Illuminate\Support\Str::startsWith($this->hero_bg_image, 'http')) {
                return $this->hero_bg_image;
            }
            return \Illuminate\Support\Facades\Storage::disk('public')->url($this->hero_bg_image);
        }

        if ($this->images && $this->images->count() > 0) {
            return $this->images->first()->image_path;
        }

        return 'https://images.unsplash.com/photo-1585409677983-0f6c41ca9c3b?w=1800&q=85';
    }
}
