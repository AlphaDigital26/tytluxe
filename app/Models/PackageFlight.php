<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One flight a package includes ("Your Flights" on the package page and in the itinerary PDF). */
class PackageFlight extends Model
{
    public const LEGS = [
        'onward' => 'Onward',
        'return' => 'Return',
        'one_way' => 'One way',
        'round_trip' => 'Round trip',
        'internal' => 'In-trip flight',
    ];

    protected $guarded = [];

    /** A changed flight makes the package's saved itinerary PDF stale. */
    protected $touches = ['package'];

    protected $casts = ['arrives_next_day' => 'boolean', 'return_arrives_next_day' => 'boolean'];

    public function package()
    {
        return $this->belongsTo(Package::class);
    }

    public function legLabel(): string
    {
        return self::LEGS[$this->leg] ?? 'Flight';
    }

    public function isRoundTrip(): bool
    {
        return $this->leg === 'round_trip';
    }

    /**
     * What to draw, one entry per flight: a round trip gives its outbound
     * and its return (the outbound's cities reversed unless the return has its
     * own airports, with the return's own day, number, times and stops); every other row gives one.
     *
     * @return array<int, array<string, mixed>>
     */
    public function segments(): array
    {
        $from = filled($this->from_code) ? strtoupper($this->from_code) : $this->from_city;
        $to = filled($this->to_code) ? strtoupper($this->to_code) : $this->to_city;
        $out = [
            'label' => $this->isRoundTrip() ? 'Outbound' : null,
            'day' => $this->day_number, 'number' => $this->flight_number,
            'from' => $from, 'fromCity' => filled($this->from_code) ? $this->from_city : null,
            'to' => $to, 'toCity' => filled($this->to_code) ? $this->to_city : null,
            'departs' => $this->departs_at, 'arrives' => $this->arrives_at, 'nextDay' => (bool) $this->arrives_next_day,
            'duration' => $this->duration, 'stops' => $this->stops,
        ];
        if (! $this->isRoundTrip()) {
            return [$out];
        }

        // The way back: its own airports when set (flying home from another
        // city), else the outbound's reversed.
        [$backFrom, $backFromCity] = filled($this->return_from_city)
            ? [filled($this->return_from_code) ? strtoupper($this->return_from_code) : $this->return_from_city, filled($this->return_from_code) ? $this->return_from_city : null]
            : [$out['to'], $out['toCity']];
        [$backTo, $backToCity] = filled($this->return_to_city)
            ? [filled($this->return_to_code) ? strtoupper($this->return_to_code) : $this->return_to_city, filled($this->return_to_code) ? $this->return_to_city : null]
            : [$out['from'], $out['fromCity']];

        return [$out, [
            'label' => 'Return',
            'day' => $this->return_day_number, 'number' => $this->return_flight_number,
            'from' => $backFrom, 'fromCity' => $backFromCity,
            'to' => $backTo, 'toCity' => $backToCity,
            'departs' => $this->return_departs_at, 'arrives' => $this->return_arrives_at, 'nextDay' => (bool) $this->return_arrives_next_day,
            'duration' => $this->return_duration, 'stops' => $this->return_stops,
        ]];
    }
}
