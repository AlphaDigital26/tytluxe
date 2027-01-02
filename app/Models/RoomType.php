<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RoomType extends Model
{
    /** @use HasFactory<\Database\Factories\RoomTypeFactory> */
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'inclusions' => 'array',
        'images' => 'array',
        'manual_images' => 'array',
        'hidden_images' => 'array',
        'is_active' => 'boolean',
    ];

    public function hotel() { return $this->belongsTo(Hotel::class); }

    /** More than this is TripJack's bad data (seen: 250), not a room. */
    public const MAX_SENSIBLE_GUESTS = 16;

    /**
     * "Fits max. N guests", as on TripJack's site: TripJack's total. Rooms
     * saved before the total was kept fall back to the adults (TripJack's
     * total usually equals them) until their next refresh. Null = no badge.
     */
    public function getGuestLimitAttribute(): ?int
    {
        $limit = $this->max_guests ?: (int) $this->occupancy_adults;

        return $limit >= 1 && $limit <= self::MAX_SENSIBLE_GUESTS ? $limit : null;
    }

    /**
     * Bed label as on TripJack's site: "2 Twin", not "2 TwinBed", and no
     * "0 Twin" (a bed TripJack lists with quantity 0, which its site skips).
     * Also tidies rooms saved before these fixes. Null = no badge.
     */
    public function getBedLabelAttribute(): ?string
    {
        if (! $this->bed_type) {
            return null;
        }
        $label = collect(explode(',', $this->bed_type))
            ->map(fn ($part) => trim(preg_replace('/(?<=[a-z])Bed\b/', '', $part)))
            ->reject(fn ($part) => $part === '' || preg_match('/^0+\s/', $part))
            ->implode(', ');

        return $label !== '' ? $label : null;
    }

    /**
     * View badge, as on TripJack's site ("Forest" for "King Room, Forest
     * View"): the admin's view name, else the word before "View" in the
     * room's name. Not for "Non Lake View" or a bare "View".
     */
    public static function viewFromName(?string $name): ?string
    {
        // "<not> <word> View": "Non Lake View" is no view.
        if (! preg_match('/(\b(?:non|no)[\s-]+)?\b([a-z]+)\s+views?\b/i', (string) $name, $m) || $m[1] !== '') {
            return null;
        }
        $word = strtolower($m[2]);

        return in_array($word, ['with', 'room', 'and', 'a'], true) ? null : ucfirst($word);
    }

    public function getViewLabelAttribute(): ?string
    {
        return $this->view_name ?: self::viewFromName($this->name);
    }

    /** Inclusions to show as pills: TripJack's long tariff-note text left out (TripJackInclusions). */
    public function getDisplayInclusionsAttribute(): array
    {
        return \App\Support\TripJackInclusions::split((array) ($this->inclusions ?? []))[0];
    }

    /**
     * `images` (TripJack API sync) and `manual_images` (admin uploads via
     * Filament) are stored separately so they never clobber each other —
     * see the manual_images migration for why. Every place on the site
     * that displays a room's gallery should read this, not either column
     * directly, so API and manual photos always coexist — minus whatever
     * the admin has hidden via `hidden_images` (see its migration).
     */
    public function getAllImagesAttribute(): array
    {
        $hidden = collect($this->hidden_images ?? []);

        return collect($this->images ?? [])
            ->reject(fn ($url) => $hidden->contains($url))
            ->merge($this->manual_images ?? [])
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
