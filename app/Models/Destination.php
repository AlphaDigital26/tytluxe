<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Destination extends Model
{
    protected static function booted(): void
    {
        // Switched on/off: search suggestions must follow (\App\Models\Hotel::visibilityVersion()).
        // Not when a city is created: a region sync creates hundreds, each
        // with no hotels yet, and every bump threw away all saved search-box
        // answers, the sitemap and the search engine's lists at once (a new
        // word in the box took 25-56 s while countries synced, live 2026-12-28).
        // Its hotels reach the box with the hourly hotel counts.
        static::saved(fn (self $m) => $m->wasChanged('is_active') ? \App\Models\Hotel::bumpVisibilityVersion() : null);
        static::deleted(fn () => \App\Models\Hotel::bumpVisibilityVersion());
    }

    /** @use HasFactory<\Database\Factories\DestinationFactory> */
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'for' => 'array',
    ];

    // ── Relationships ──────────────────────────────────────────────────────────
    public function hotels()          { return $this->hasMany(Hotel::class); }
    public function hotelsOnWebsite() { return $this->hasMany(Hotel::class)->where('is_active', true); }
    public function cruises()         { return $this->hasMany(Cruise::class); }
    public function packages()        { return $this->hasMany(Package::class); }
    public function hotelRegion()     { return $this->belongsTo(HotelRegion::class); }

    // ── Scopes ─────────────────────────────────────────────────────────────────
    public function scopeForHotels($query)   { return $query->whereJsonContains('for', 'hotel'); }
    public function scopeForCruises($query)  { return $query->whereJsonContains('for', 'cruise'); }
    public function scopeForPackages($query) { return $query->whereJsonContains('for', 'package'); }
    /** Switched on, and so is the hotel region it came from (if any). */
    public function scopeActive($query)
    {
        return $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('hotel_region_id')
                ->orWhereHas('hotelRegion', fn ($r) => $r->where('is_active', true)));
    }
}
