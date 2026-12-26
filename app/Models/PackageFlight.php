<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One flight a package includes ("Your Flights" on the package page). */
class PackageFlight extends Model
{
    public const LEGS = [
        'onward' => 'Onward',
        'return' => 'Return',
        'one_way' => 'One way',
        'round_trip' => 'Round trip',
        'internal' => 'In-trip flight',
    ];

    public function isRoundTrip(): bool
    {
        return $this->leg === 'round_trip';
    }

    protected $guarded = [];

    protected $casts = ['arrives_next_day' => 'boolean'];

    public function package()
    {
        return $this->belongsTo(Package::class);
    }

    public function legLabel(): string
    {
        return self::LEGS[$this->leg] ?? 'Flight';
    }

    /** "DEL" when a code is set, else the city ("New Delhi"). */
    public function fromLabel(): string
    {
        return filled($this->from_code) ? strtoupper($this->from_code) : $this->from_city;
    }

    public function toLabel(): string
    {
        return filled($this->to_code) ? strtoupper($this->to_code) : $this->to_city;
    }
}
