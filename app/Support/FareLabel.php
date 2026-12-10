<?php

namespace App\Support;

/**
 * Guest-facing name of a TripJack fare type (the API's fareIdentifier).
 * Uses the names TripJack's own portal shows where they differ from the
 * code, e.g. OFFER_FARE_WITH_PNR is "Instant Offer Fare" there.
 */
class FareLabel
{
    /** fareIdentifier => name shown to guests. */
    protected const NAMES = [
        'OFFER_FARE_WITH_PNR' => 'Instant Offer Fare',
        'TJ_FLEX' => 'Flex',
    ];

    /** Words kept in capitals: they are abbreviations. */
    protected const ACRONYMS = ['SME', 'NDC', 'TJ', 'LCC', 'GDS', 'SOTO', 'SOTI'];

    public static function for(?string $fareIdentifier): string
    {
        $id = strtoupper(trim((string) $fareIdentifier)) ?: 'PUBLISHED';

        return self::NAMES[$id] ?? collect(explode('_', $id))
            ->map(fn ($w) => in_array($w, self::ACRONYMS, true) ? $w : ucfirst(strtolower($w)))
            ->implode(' ');
    }

    /** As a badge ending in "Fare", e.g. "Published Fare", without doubling it. */
    public static function withFare(?string $fareIdentifier): string
    {
        $label = self::for($fareIdentifier);

        return str_ends_with($label, 'Fare') ? $label : $label.' Fare';
    }
}
