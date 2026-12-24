<?php

namespace App\Models;

use App\Jobs\SyncHotelRegion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * An Indian state or a country whose hotels are pulled in from TripJack
 * automatically (App\Services\TripJack\HotelRegionSync). Switching it off
 * hides all its destinations and hotels from the website.
 */
class HotelRegion extends Model
{
    protected static function booted(): void
    {
        // Switched on/off: search suggestions must follow (\App\Models\Hotel::visibilityVersion()).
        static::saved(fn (self $m) => $m->wasRecentlyCreated || $m->wasChanged('is_active') ? \App\Models\Hotel::bumpVisibilityVersion() : null);
        static::deleted(fn () => \App\Models\Hotel::bumpVisibilityVersion());
    }

    protected $guarded = [];

    protected $casts = [
        'is_active' => 'boolean',
        'progress' => 'array',
        'last_synced_at' => 'datetime',
    ];

    public function destinations() { return $this->hasMany(Destination::class); }

    public function label(): string
    {
        $name = Str::title(strtolower($this->name));

        return $this->type === 'state' ? $name.', '.Str::title(strtolower($this->country_name)) : $name;
    }

    /** Starts a fresh sync of all its hotels in the background. */
    public function startSync(): void
    {
        $this->update(['sync_status' => 'pending', 'progress' => null, 'hotels_found' => 0, 'hotels_synced' => 0, 'last_error' => null]);
        SyncHotelRegion::dispatch($this->id);
    }

    /** Carries on a stopped sync from where it stopped. */
    public function resumeSync(): void
    {
        $this->update(['sync_status' => 'pending', 'last_error' => null]);
        SyncHotelRegion::dispatch($this->id);
    }

    /** The active region a hotel's city belongs to, if any (state wins over country). */
    public static function covering(string $countryName, ?string $state): ?self
    {
        $country = strtoupper(trim($countryName));

        return self::where('is_active', true)->where('country_name', $country)
            ->where(fn ($q) => $q->where('type', 'country')
                ->when(filled($state), fn ($q) => $q->orWhere(fn ($q) => $q->where('type', 'state')->where('name', strtoupper(trim((string) $state))))))
            ->orderByRaw("type = 'state' desc")
            ->first();
    }
}
