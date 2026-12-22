<?php

namespace App\Support;

/**
 * Display name for a TripJack option's rooms. Same room type in every room →
 * just that name; a mixed-room option (CRSM/CRCM) → "Room 1: Deluxe |
 * Room 2: Standard", as TripJack recommends, so the guest can see which
 * room gets which type (a joined "Deluxe + Standard" hid that).
 */
class RoomLabel
{
    public static function forOption(array $option, string $fallback = ''): string
    {
        $names = collect($option['roomInfo'] ?? [])->pluck('name')->map(fn ($n) => trim((string) $n))->filter()->values();

        if ($names->isEmpty()) {
            return $fallback;
        }
        if ($names->unique()->count() === 1) {
            return $names->first();
        }

        return $names->map(fn ($name, $i) => 'Room '.($i + 1).': '.$name)->implode(' | ');
    }

    /** TripJack's "Room Combo": different room types in one option (CRSM/CRCM). */
    public static function isCombo(array $option): bool
    {
        return collect($option['roomInfo'] ?? [])->pluck('name')->map(fn ($n) => strtolower(trim((string) $n)))->filter()->unique()->count() > 1;
    }

    /**
     * Title on the hotel page, as TripJack's portal shows it: the same room
     * in every room of a 2-room search → "2 x Standard Double Room"; one room
     * → just the name; mixed rooms keep "Room 1: … | Room 2: …".
     */
    public static function titleForOption(array $option, string $fallback = ''): string
    {
        $names = collect($option['roomInfo'] ?? [])->pluck('name')->map(fn ($n) => trim((string) $n))->filter()->values();

        if ($names->count() > 1 && $names->unique()->count() === 1) {
            return $names->count().' x '.$names->first();
        }

        return self::forOption($option, $fallback);
    }
}
