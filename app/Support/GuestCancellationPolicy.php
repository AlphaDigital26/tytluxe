<?php

namespace App\Support;

use App\Models\Booking;
use App\Services\FlightBookingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The cancellation & refund tab of the My Trips "View Details" popup, worked
 * out on the server so the popup only draws it:
 *
 *  - strip: one line at the top ("Free cancellation till … · 38 days left"),
 *    only while the booking can still be cancelled;
 *  - cards: "If you cancel today" and the next stage, in what the guest
 *    gets back (RefundPolicy, the same rule the cancel page uses);
 *  - bar: the slabs from booking to check-in, with a Today pin;
 *  - rows: the slab table, "You get back" per slab;
 *  - rules + link to the full policy.
 *
 * Hotel slabs come from bookings.cancellation_policy (saved at booking).
 * Older hotel bookings only know refundable or not (the rate's option key);
 * flights know the fare's refund type. Times are IST.
 */
class GuestCancellationPolicy
{
    private const TZ = 'Asia/Kolkata';

    /**
     * Hotel terms shown in My Trips, from TripJack's voucher (2026-12-23)
     * less its own lines (its ₹20 service fee, TJ Cash, COVID).
     */
    public const HOTEL_TERMS = [
        'Your booking is confirmed. However, your name will be listed in the hotel\'s reservation system closer to your arrival date.',
        'Guest photo ID must be presented at the time of check-in.',
        'A credit card or cash deposit may be required for extra services at the time of check-in.',
        'All extra charges are borne by the guest directly before departure.',
        'Extra-person and/or extra-bed charges may apply and vary depending on the property\'s policy.',
        'If the guest\'s arrival is delayed or postponed for any reason, additional charges are borne by the guest.',
        'If the residency or nationality chosen at booking is incorrect, additional charges may apply, borne by the guest and paid to the hotel at check-in or check-out.',
        'Special requests (bed type, smoking room, early check-in, late check-out, etc.) are subject to availability at check-in and are not guaranteed at the time of booking.',
        'Full cancellation charges apply on early check-out unless otherwise specified.',
        'Hotels may not permit unmarried or unrelated couples; it is at the hotel management\'s discretion to allow or cancel the booking. No refund applies if the hotel refuses check-in.',
        'City tax and resort fee (if any) are to be paid directly to the hotel.',
        'If your booking includes a complimentary car transfer, inform the hotel of your travel details 24 hours before check-in.',
        'Any additional GST payment is to be paid to the hotel directly by the guest.',
        'As per RBI guidelines, for foreign nationals a passport copy of the guest is mandatory. Please send us a scanned copy of the guest\'s passport; failure to comply may result in cancellation of the booking without notice.',
    ];

    public static function for(Booking $booking): ?array
    {
        return match ($booking->vertical) {
            'hotel' => self::hotel($booking),
            'flight' => self::flight($booking),
            default => null,
        };
    }

    /** Can the guest still cancel it (so "if you cancel today" means something)? */
    private static function live(Booking $booking): bool
    {
        $start = $booking->vertical === 'flight' ? ($booking->flight_departure_date ?? $booking->check_in) : $booking->check_in;

        return $booking->status === 'confirmed'
            && $booking->cancellation_requested_at === null
            && $start !== null
            && Carbon::parse(Carbon::parse($start)->format('Y-m-d'), self::TZ)->endOfDay()->isFuture();
    }

    private static function ist($v): ?Carbon
    {
        try {
            return $v ? Carbon::parse($v, self::TZ) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function money(float $v): string
    {
        return '₹'.number_format($v, 2);
    }

    private static function hotel(Booking $booking): array
    {
        $policy = $booking->cancellation_policy;
        $key = (string) ($booking->tripjack_rate_source['option_key'] ?? '');
        if (! is_array($policy) && $key !== '') {
            $policy = ['isRefundable' => str_ends_with($key, '|refundable'), 'penalties' => []];
        }

        $now = now(self::TZ);
        $when = fn (?Carbon $d) => $d ? $d->format('j M Y, g:i A') : '—';
        $paid = (float) $booking->total_amount;

        // What the guest gets back for a hotel charge, by the cancel page's
        // rule; null when we can't work it out (no TripJack price saved).
        $back = fn (float $charge) => (float) $booking->tripjack_total_price > 0
            ? $booking->hotelRefundFor($paid, $charge)
            : null;

        $slabs = collect($policy['penalties'] ?? [])
            ->map(function ($p) use ($back, $paid) {
                $charge = (float) ($p['amount'] ?? 0);
                $amount = $back($charge);
                $kind = match (true) {
                    $charge <= 0 => 'free',
                    $amount !== null && $amount <= 0 => 'none',
                    default => 'partial',
                };

                return [
                    'from' => self::ist($p['from'] ?? null),
                    'to' => self::ist($p['to'] ?? null),
                    'charge' => $charge,
                    // The charge as the guest sees it: what they paid less what comes back.
                    'chargeLabel' => $amount === null ? self::money($charge) : self::money(max(0.0, $paid - $amount)),
                    'back' => $amount,
                    'kind' => $kind,
                    'backLabel' => match (true) {
                        $kind === 'none' => 'No refund',
                        $amount === null => $charge <= 0 ? 'Full refund' : 'Hotel keeps '.self::money($charge),
                        $amount >= $paid - 0.01 => 'Full refund',
                        default => self::money($amount),
                    },
                ];
            })
            ->filter(fn ($s) => $s['from'] && $s['to'])
            ->values();

        $refundable = ! empty($policy['isRefundable']) && ($slabs->isEmpty() || $slabs->contains('kind', '!=', 'none'));
        $free = $slabs->firstWhere('kind', 'free');
        $tone = match (true) {
            ! is_array($policy) => null,
            ! $refundable => 'bad',
            $free && $free['to']->isFuture() => $free['to']->diffInHours($now, true) < 48 ? 'warn' : 'ok',
            default => 'warn',
        };

        // A non-refundable rate with no slabs saved: one "no refund" stage
        // from booking to check-in.
        $checkIn = $booking->check_in ? Carbon::parse(Carbon::parse($booking->check_in)->format('Y-m-d'), self::TZ) : null;
        if ($tone === 'bad' && $slabs->isEmpty() && $checkIn) {
            $slabs = collect([[
                'from' => ($booking->created_at ?? $now)->copy()->setTimezone(self::TZ), 'to' => $checkIn,
                'charge' => $paid, 'chargeLabel' => self::money($paid), 'back' => 0.0, 'kind' => 'none', 'backLabel' => 'No refund',
            ]]);
        }

        $live = self::live($booking) && $tone !== null;
        $current = $slabs->first(fn ($s) => $now->betweenIncluded($s['from'], $s['to']))
            ?? ($slabs->isNotEmpty() && $now->lt($slabs->first()['from']) ? $slabs->first() : null);
        $next = $current ? $slabs->first(fn ($s) => $s['from']->gte($current['to']) && $s !== $current) : null;

        // Our fee kept on any cancellation (bookings since 2026-12-28), with the online payment charge.
        $fee = $booking->cancellation_fee !== null ? (float) $booking->cancellation_fee : null;
        $cardFor = fn (array $s, string $label) => [
            'label' => $label,
            'value' => match (true) {
                $s['kind'] === 'none' => 'No refund',
                $s['back'] === null => $s['kind'] === 'free' ? 'Full refund' : 'Charges apply',
                default => self::money($s['back']).' back',
            },
            'note' => match ($s['kind']) {
                'free' => $fee !== null ? 'Less the online payment charge and our '.self::money($fee).' cancellation fee' : 'Full refund to your original payment method',
                'none' => 'The hotel keeps the full room charge',
                default => $s['back'] === null ? 'The hotel keeps '.self::money($s['charge']) : 'The hotel keeps its cancellation charge',
            },
            'tone' => ['free' => 'ok', 'partial' => 'warn', 'none' => 'bad'][$s['kind']],
        ];

        $strip = null;
        $cards = [];
        if ($live) {
            $backNow = $current ? ($current['back'] === null ? null : ($current['back'] >= $paid - 0.01 ? 'the full amount' : self::money($current['back']))) : null;
            $strip = match (true) {
                $tone === 'bad' => ['title' => 'Non-refundable rate', 'sub' => 'Cancelling this booking gives no refund.'],
                $free && $free['to']->isFuture() => [
                    'title' => 'Free cancellation till '.$when($free['to']).' IST',
                    'sub' => self::timeLeft($now, $free['to']).($backNow ? ' · cancel today and get '.$backNow.' back' : ''),
                ],
                $free !== null => ['title' => 'Free cancellation ended on '.$when($free['to']).' IST', 'sub' => $current && $current['kind'] === 'none' ? 'Cancelling now gives no refund.' : ($backNow ? 'Cancel today and get '.$backNow.' back.' : 'The hotel\'s cancellation charges apply.')],
                default => ['title' => 'Refundable rate', 'sub' => 'The hotel\'s cancellation charges apply. The exact refund is shown before you confirm.'],
            };
            if ($current) {
                $cards[] = $cardFor($current, 'If you cancel today');
                if ($next) {
                    $cards[] = $cardFor($next, 'After '.$current['to']->format('j M, g:i A'));
                }
            }
        }

        return [
            'tone' => $tone,
            'strip' => $strip,
            'cards' => $cards,
            'bar' => self::bar($booking, $slabs, $live ? $now : null, $checkIn),
            'rows' => $slabs->map(fn ($s) => [
                'from' => $when($s['from']),
                'to' => $when($s['to']),
                'charge' => $s['chargeLabel'],
                'back' => $s['backLabel'],
                'tone' => ['free' => 'ok', 'partial' => 'warn', 'none' => 'bad'][$s['kind']],
                'now' => $live && $s === $current,
                'past' => $s['to']->isPast(),
            ])->all(),
            'notes' => [
                'No Show will attract full cancellation charge unless otherwise specified.',
                'Early check out will attract full cancellation charge unless otherwise specified.',
                'All times are IST.',
            ],
            'instructions' => $booking->hotel_instructions ?: [],
            'terms' => self::HOTEL_TERMS,
            'rules' => $fee !== null ? [
                'Cancelled within the free-cancellation period: you get back what you paid, less the online payment charge and our cancellation fee of '.self::money($fee).' (₹50 + 18% GST per room per night).',
                'Cancelled after it: the hotel keeps its cancellation charge and you get back what the hotel refunds, less our '.self::money($fee).' cancellation fee. Our service charge and the online payment charge are not refunded.',
                'Refunds go back to your original payment method; banks usually take 5–7 working days to show them.',
            ] : [
                'Cancelled within the free-cancellation period: you get back the full amount you paid.',
                'Cancelled after it: the hotel keeps its cancellation charge and you get back what the hotel refunds. Our service charge is not refunded.',
                'Refunds go back to your original payment method; banks usually take 5–7 working days to show them.',
            ],
            'url' => route('cancellation').'#hotels',
        ];
    }

    private static function timeLeft(Carbon $now, Carbon $until): string
    {
        $days = (int) floor($now->diffInDays($until, true));

        return $days < 1 ? 'Less than a day left' : $days.' '.($days === 1 ? 'day' : 'days').' left';
    }

    /**
     * The slabs as a bar from booking to check-in. Each stage gets at least
     * 18% of the width so its label fits; the Today pin is placed inside its
     * own stage by how far through that stage today is.
     */
    private static function bar(Booking $booking, Collection $slabs, ?Carbon $now, ?Carbon $checkIn): ?array
    {
        if ($slabs->isEmpty()) {
            return null;
        }

        $start = ($booking->created_at ?? $slabs->first()['from'])->copy()->setTimezone(self::TZ);
        $end = $slabs->last()['to'];
        if ($checkIn && $checkIn->gt($end)) {
            $end = $checkIn;
        }

        $parts = $slabs->map(function ($s) use ($start, $end) {
            $from = $s['from']->max($start);
            $to = $s['to']->min($end);

            return ['from' => $from, 'to' => $to, 'kind' => $s['kind'], 'secs' => max(0, $from->diffInSeconds($to, false))];
        })->filter(fn ($p) => $p['secs'] > 0)->values();
        if ($parts->isEmpty()) {
            return null;
        }

        $total = $parts->sum('secs');
        $shares = $parts->map(fn ($p) => max(0.18, $p['secs'] / $total));
        $sum = $shares->sum();
        $shares = $shares->map(fn ($s) => $s / $sum)->values();

        $labels = ['free' => 'Free cancellation', 'partial' => 'Partial refund', 'none' => 'No refund'];
        $segments = [];
        $ticks = [['label' => 'Booked '.$start->format('j M Y'), 'pct' => 0]];
        $today = null;
        $cum = 0.0;
        foreach ($parts as $i => $p) {
            $segments[] = ['label' => $labels[$p['kind']], 'kind' => $p['kind'], 'share' => round($shares[$i] * 100, 2)];
            if ($now && $today === null && $now->betweenIncluded($p['from'], $p['to'])) {
                $today = $cum + $shares[$i] * ($p['from']->diffInSeconds($now) / max(1, $p['secs']));
            }
            $cum += $shares[$i];
            if ($i < $parts->count() - 1) {
                $ticks[] = ['label' => $p['to']->format('j M Y, g:i A'), 'pct' => round($cum * 100, 2)];
            }
        }
        $ticks[] = ['label' => ($checkIn && $end->equalTo($checkIn) ? 'Check-in ' : '').$end->format('j M Y'), 'pct' => 100];
        if ($now && $today === null && $now->lt($parts->first()['from'])) {
            $today = 0.0;
        }

        return ['segments' => $segments, 'ticks' => $ticks, 'today' => $today === null ? null : round($today * 100, 2)];
    }

    private static function flight(Booking $booking): array
    {
        $type = $booking->flight_itinerary['refundType']
            ?? FlightBookingService::itinerarySummary($booking->flight_segments_payload['fareSource']['response'] ?? [])['refundType']
            ?? null;
        [$tone, $title] = match ($type === null ? null : (int) $type) {
            0 => ['bad', 'Non-refundable fare'],
            1 => ['ok', 'Refundable fare'],
            2 => ['warn', 'Partially refundable fare'],
            default => [null, null],
        };

        return [
            'tone' => $tone,
            'strip' => $tone && self::live($booking) ? [
                'title' => $title,
                'sub' => $tone === 'bad' ? 'Little or no refund on cancellation.' : 'The airline\'s cancellation charges apply. The exact refund is shown before you confirm.',
            ] : null,
            'cards' => [],
            'bar' => null,
            'rows' => [],
            'notes' => [],
            'instructions' => [],
            'terms' => [],
            'rules' => [
                'Airline cancellation charges follow the airline\'s fare rules. The exact refund is shown to you before you confirm a cancellation.',
                'You get back what the airline refunds plus our full service charge, less the online payment charge and a fee of ₹118 per passenger (₹100 + 18% GST).',
                'If the airline cancels the flight, you get back everything you paid, except any non-refundable fee shown at booking.',
                'Refunds go back to your original payment method; banks usually take 5–7 working days to show them.',
            ],
            'url' => route('cancellation').'#flights',
        ];
    }
}
