<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * An area or landmark guests can search hotels near ("Delhi Aerocity",
 * "Indira Gandhi International Airport", "India Gate"), from OpenStreetMap.
 * Picking it lists the hotels within RADIUS_KM, closest first.
 */
class HotelArea extends Model
{
    /** "Near" = within this distance (founder's choice, 2026-12-26). */
    public const RADIUS_KM = 5;

    /** Suggested in the search box only with at least this many hotels nearby. */
    public const MIN_HOTELS = 5;

    public const KINDS = [
        'area' => 'Area',
        'airport' => 'Airport',
        'station' => 'Railway station',
        'landmark' => 'Landmark',
        'beach' => 'Beach',
    ];

    protected $guarded = [];

    protected $casts = [
        'lat' => 'float',
        'lng' => 'float',
        'hotels_nearby' => 'integer',
        'is_hidden' => 'boolean',
    ];

    public function destination()
    {
        return $this->belongsTo(Destination::class);
    }

    /** The ones guests can pick: not hidden, enough hotels, city switched on. */
    public function scopeSearchable(Builder $query): Builder
    {
        return $query->where('is_hidden', false)
            ->where('hotels_nearby', '>=', self::MIN_HOTELS)
            ->whereHas('destination', fn ($d) => $d->active());
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? 'Area';
    }

    /** The search key sent as ?dest= ("place:12"). */
    public function searchKey(): string
    {
        return 'place:'.$this->id;
    }

    /**
     * Hotels within $km of a point. First narrowed by a latitude/longitude
     * box (uses the lat/lng index), then by distance, worked out with plain
     * arithmetic (one degree ≈ 111.32 km; longitude shrinks with latitude),
     * which MySQL and SQLite both do.
     */
    public static function whereNear(Builder $hotels, float $lat, float $lng, float $km = self::RADIUS_KM): Builder
    {
        $dLat = $km / 111.32;
        $cos = max(cos(deg2rad($lat)), 0.01);
        $dLng = $dLat / $cos;

        return $hotels->whereBetween('lat', [$lat - $dLat, $lat + $dLat])
            ->whereBetween('lng', [$lng - $dLng, $lng + $dLng])
            ->whereRaw('((lat - ?) * (lat - ?) + ((lng - ?) * ?) * ((lng - ?) * ?)) <= ?', [$lat, $lat, $lng, $cos, $lng, $cos, $dLat * $dLat]);
    }

    /** Closest first (same arithmetic as whereNear()). */
    public static function orderByDistance(Builder $hotels, float $lat, float $lng): Builder
    {
        $cos = max(cos(deg2rad($lat)), 0.01);

        return $hotels->orderByRaw('((lat - ?) * (lat - ?) + ((lng - ?) * ?) * ((lng - ?) * ?))', [$lat, $lat, $lng, $cos, $lng, $cos]);
    }

    /** Straight-line distance in km between two points. */
    public static function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }
}
