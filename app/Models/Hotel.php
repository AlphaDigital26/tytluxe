<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Hotel extends Model
{
    /** @use HasFactory<\Database\Factories\HotelFactory> */
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'house_rules' => 'array',
        'description_sections' => 'array',
        'bottom_sections' => 'array',
        'rating_score' => 'float',
        'review_count' => 'integer',
        // Shown to admins and guests as "TYT Select" (hand-picked hotels).
        'is_featured' => 'boolean',
    ];

    public function destination() { return $this->belongsTo(Destination::class); }
    public function roomTypes() { return $this->hasMany(RoomType::class); }
    public function images() { return $this->hasMany(HotelImage::class); }
    public function amenities() { return $this->belongsToMany(Amenity::class); }
    public function reviews() { return $this->hasMany(Review::class, 'reference_id')->where('vertical', 'hotel')->where('is_published', true); }
    public function bookings() { return $this->hasMany(Booking::class); }

    /**
     * The star ratings currently allowed to show on the public site, set by
     * the admin in Hotel Listing Settings. Admin/Filament queries never use
     * this — only the public-facing scope below does — so admins can still
     * see and manage every hotel regardless of this filter.
     */
    /**
     * Changes whenever what guests may see changes (star ratings allowed, a
     * city or hotel region switched on or off). Search-suggestion answers kept
     * on the server and in the browser carry it, so a hotel switched on shows
     * in the search box at once instead of after their 10 minutes.
     */
    public static function visibilityVersion(): string
    {
        return (string) \Illuminate\Support\Facades\Cache::rememberForever('hotel-visibility:v', fn () => (string) time());
    }

    public static function bumpVisibilityVersion(): void
    {
        \Illuminate\Support\Facades\Cache::forever('hotel-visibility:v', (string) hrtime(true));

        // The search engine's lists change too: the next scheduled
        // hotels:search-index run (every 5 minutes) sends everything again.
        // Not a queued job: sending 800k+ hotels takes minutes, longer than
        // the queue worker allows a job (every rebuild timed out, live 2026-12-28).
        \App\Services\Search\HotelSearchIndex::requestRebuild();
    }

    public static function allowedStarRatings(): array
    {
        return Setting::getJson('hotel_listing.allowed_star_ratings', [1, 2, 3, 4, 5]);
    }

    /**
     * Active hotels whose star rating is currently allowed on the website.
     * Use this (instead of a bare `where('is_active', true)`) everywhere a
     * hotel is queried for public display.
     */
    public function scopeVisibleOnWebsite($query)
    {
        // Unrated (null star_rating) hotels are not excluded by the star filter.
        // A hotel also disappears when the admin switches off its destination
        // or the hotel region (state/country) that destination came from.
        return $query->where('is_active', true)
            ->where(fn ($q) => $q->whereIn('star_rating', static::allowedStarRatings())->orWhereNull('star_rating'))
            ->whereHas('destination', fn ($d) => $d->active());
    }

    /**
     * Constrains an eager-loaded `images` relation to what customers should
     * see (admin can hide a synced TripJack photo without deleting it — see
     * TripJackHotelSync::upsertHotel). Use as `Hotel::with(['images' =>
     * Hotel::visibleImagesConstraint()])` everywhere images are shown
     * publicly; admin/Filament queries should keep using the bare `images`
     * relation so hidden photos still show up for management there.
     */
    public static function visibleImagesConstraint(): \Closure
    {
        return fn ($query) => $query->where('is_hidden', false)->orderBy('sort_order');
    }
}
