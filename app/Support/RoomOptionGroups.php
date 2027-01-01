<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The hotel page's room list, arranged as on TripJack's own site:
 *  - one card per room (TripJack's room id; the name only when there is none),
 *  - inside a card, offers for the same room name, meal plan, refund rule and
 *    PAN rule are one offer: the cheapest shows, the rest go under
 *    "More options (n)" (TripJack sends one per supplier),
 *  - a mixed-room option (Room Combo) is a card of its own,
 *  - everything cheapest first.
 */
class RoomOptionGroups
{
    /**
     * @param  Collection<int, array>  $options  live options, with pricing.customerPrice
     * @return array{entries: Collection, total: int, mealPlans: Collection}
     */
    public static function build(Collection $options): array
    {
        $price = fn ($option) => $option['pricing']['customerPrice'] ?? PHP_INT_MAX;

        [$combos, $sameRoom] = $options->sortBy($price)->values()
            ->partition(fn ($option) => RoomLabel::isCombo($option));

        $cards = $sameRoom->groupBy(fn ($option) => self::roomKey($option))
            ->map(function (Collection $opts) use ($price) {
                $opts = $opts->values();

                return [
                    'combo' => null,
                    'name' => RoomLabel::forOption($opts->first(), 'Standard Room'),
                    'options' => $opts,
                    // Each set: [cheapest, ...same offer from other suppliers].
                    'sets' => $opts->groupBy(fn ($option) => self::offerKey($option))->map->values()->values(),
                    'price' => $price($opts->first()),
                ];
            })->values();

        $combos = $combos->groupBy(fn ($option) => self::offerKey($option))
            ->map(fn (Collection $set) => [
                'combo' => $set->first(),
                // The same combo from other suppliers: under "More options".
                'comboExtras' => $set->slice(1)->values(),
                'price' => $price($set->first()),
            ])
            ->values();

        $entries = $cards->concat($combos)->sortBy('price')->values();

        // What the guest can pick: one per set, one per combo.
        $shown = $cards->flatMap(fn ($card) => $card['sets']->map->first())
            ->concat($combos->pluck('combo'));

        return [
            'entries' => $entries,
            'total' => $shown->count(),
            'mealPlans' => $shown->map(fn ($o) => $o['mealBasis'] ?? 'Room Only')->countBy()->sortKeys(),
        ];
    }

    /** The room: TripJack's room id(s); the name only when there is no id. */
    public static function roomKey(array $option): string
    {
        $ids = collect($option['roomInfo'] ?? [])->pluck('id')
            ->map(fn ($id) => trim((string) $id))
            ->reject(fn ($id) => $id === '' || $id === '0')
            ->unique()->sort()->values();

        return $ids->isNotEmpty()
            ? 'id:'.$ids->implode(',')
            : 'name:'.self::plain(RoomLabel::forOption($option, 'Standard Room'));
    }

    /** The same offer: room name, meal plan, refundable or not, PAN needed or not. */
    public static function offerKey(array $option): string
    {
        return implode('|', [
            self::plain(RoomLabel::titleForOption($option, 'Standard Room')),
            self::plain($option['mealBasis'] ?? 'Room Only'),
            ($option['cancellation']['isRefundable'] ?? false) ? 'r' : 'n',
            ($option['compliance']['panRequired'] ?? false) ? 'p' : '-',
        ]);
    }

    private static function plain(?string $text): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower((string) $text)));
    }
}
