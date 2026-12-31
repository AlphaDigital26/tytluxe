<?php

namespace App\Models;

use App\Observers\BookingObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[ObservedBy([BookingObserver::class])]
class Booking extends Model
{
    /** @use HasFactory<\Database\Factories\BookingFactory> */
    use HasFactory;

    protected $fillable = [
        'reference', 'user_id', 'guest_email', 'guest_phone', 'guest_phone_code', 'vertical',
        'hotel_id', 'package_id', 'room_type_id', 'room_name', 'meal_basis',
        'tripjack_gst_type', 'tripjack_gst_info',
        'tripjack_booking_id', 'hotel_confirmation_number', 'tripjack_hold_id', 'tripjack_hold_expires_at',
        'tripjack_option_id', 'tripjack_room_traveller_payload', 'tripjack_rate_source', 'cancellation_policy', 'hotel_instructions', 'tripjack_confirm_attempted_at',
        'check_in', 'check_out', 'flight_route', 'pax_adults', 'pax_children', 'pax_infants',
        'flight_journey_type', 'flight_international', 'flight_cabin_class', 'flight_fare_identifier',
        'flight_departure_date', 'flight_return_date', 'flight_segments_payload',
        'tripjack_flight_pnr', 'tripjack_flight_ticket_numbers',
        'flight_ssr_options_cache', 'flight_ssr_pending_selection', 'flight_ssr_amendment_ids',
        'flight_ssr_confirmed', 'flight_ssr_amount_paid', 'flight_ssr_status',
        'flight_legs', 'flight_itinerary', 'flight_partial_amendments', 'flight_reissued_at', 'flight_reissue_history',
        'flight_reissue_pending',
        'lead_guest_name', 'special_requests',
        'base_amount', 'tax_amount', 'discount_amount', 'total_amount',
        'tripjack_total_price', 'gst_slab', 'margin_amount', 'gst_on_margin', 'razorpay_recovery',
        'tripjack_mf', 'tripjack_mft', 'management_fee', 'management_fee_gst', 'cancellation_fee',
        'currency', 'offer_id', 'status', 'cancellation_reason', 'cancellation_requested_at', 'flight_cancel_amendment_id', 'admin_note',
        'manual_refund_due_at', 'admin_refund_amount',
        'package_departure_id', 'package_option', 'package_price_per_person', 'package_payment_plan',
        'package_balance_amount', 'package_balance_due_on', 'package_balance_reminded_at',
        'cab_pickup_at', 'cab_details',
        'insurance_details',
    ];

    protected $casts = [
        'manual_refund_due_at' => 'datetime',
        'tripjack_room_traveller_payload' => 'array',
        'tripjack_rate_source' => 'array',
        'cancellation_policy' => 'array',
        'hotel_instructions' => 'array',
        'tripjack_gst_info' => 'array',
        'flight_segments_payload' => 'array',
        'tripjack_flight_pnr' => 'array',
        'tripjack_flight_ticket_numbers' => 'array',
        'flight_ssr_options_cache' => 'array',
        'flight_ssr_pending_selection' => 'array',
        'flight_ssr_amendment_ids' => 'array',
        'flight_ssr_confirmed' => 'array',
        'flight_legs' => 'array',
        'flight_itinerary' => 'array',
        'flight_partial_amendments' => 'array',
        'flight_reissue_history' => 'array',
        'flight_reissue_pending' => 'array',
        'flight_reissued_at' => 'datetime',
        'tripjack_hold_expires_at' => 'datetime',
        'cancellation_requested_at' => 'datetime',
        'flight_departure_date' => 'date',
        'flight_return_date' => 'date',
        'package_balance_due_on' => 'date',
        'package_balance_reminded_at' => 'datetime',
        'cab_pickup_at' => 'datetime',
        'cab_details' => 'array',
        'insurance_details' => 'array',
        'whatsapp_ticket_sent_at' => 'datetime',
    ];

    public function user() { return $this->belongsTo(User::class); }
    public function agent() { return $this->belongsTo(User::class, 'agent_id'); }
    public function travelers() { return $this->hasMany(BookingTraveler::class); }
    public function payments() { return $this->hasMany(Payment::class); }
    public function package() { return $this->belongsTo(Package::class)->withTrashed(); } // still named on bookings after it is deleted
    public function packageDeparture() { return $this->belongsTo(PackageDeparture::class); }

    /** "2 travellers + 1 infant (free)" — package travellers as guests read them. */
    public function packageTravellersLabel(): string
    {
        $n = (int) $this->pax_adults;
        $inf = (int) $this->pax_infants;

        return $n.' traveller'.($n === 1 ? '' : 's').($inf ? ' + '.$inf.' infant'.($inf === 1 ? '' : 's').' (free)' : '');
    }

    /**
     * TripJack's Airline Automation Coverage Matrix: airlines whose
     * cancellation, date change and add-ons can't be done online through
     * TripJack — staff handle them with the airline.
     */
    public const FLIGHT_AIRLINES_OFFLINE = [
        'FZ', // flydubai
        'G9', '3O', '3L', // Air Arabia (and Maroc / Abu Dhabi)
        'VJ', 'VZ', // VietJet Air, Thai VietJet Air
        'TR', 'TZ', // Scoot
        'XY', // Flynas
        'PC', // Pegasus
        'K6', // Cambodia Angkor Air
        'DT', // TAAG Angola
    ];

    /** Matrix: cancellation online, but no date change or add-ons. */
    public const FLIGHT_AIRLINES_CANCEL_ONLY = ['S5', '9I']; // Star Air, Alliance Air

    /** @return string[] airline codes on this flight booking */
    public function flightAirlineCodes(): array
    {
        return collect($this->flight_itinerary['segments'] ?? [])->pluck('airlineCode')->filter()->unique()->values()->all();
    }

    /**
     * Whether TripJack can do this change online for the booking's
     * airline(s): 'cancel', 'reschedule' or 'extras'. Airlines missing from
     * the matrix are allowed (TripJack's own reply decides).
     */
    public function flightSupportsOnline(string $what): bool
    {
        $codes = $this->flightAirlineCodes();
        if (array_intersect($codes, self::FLIGHT_AIRLINES_OFFLINE)) {
            return false;
        }

        return $what === 'cancel' || ! array_intersect($codes, self::FLIGHT_AIRLINES_CANCEL_ONLY);
    }

    /** After this long on the payment page without paying, the guest has left. */
    public const ABANDONED_AFTER_MINUTES = 60;

    /**
     * Started booking, reached the payment page and never paid — long enough
     * ago that it's not someone paying right now. Fare and seat holds are
     * shorter than this, so nothing is still held for them.
     */
    public function paymentAbandoned(): bool
    {
        return $this->status === 'pending_payment' && $this->created_at
            && $this->created_at->lt(now()->subMinutes(self::ABANDONED_AFTER_MINUTES));
    }

    /** A package booked with a booking amount whose balance is still unpaid. */
    public function packageBalanceDue(): bool
    {
        return $this->vertical === 'package' && $this->status === 'confirmed'
            && $this->cancellation_requested_at === null && (float) $this->package_balance_amount > 0;
    }
    public function hotel() { return $this->belongsTo(Hotel::class); }
    public function roomType() { return $this->belongsTo(RoomType::class); }

    /**
     * admin_note with $note added on the end — staff add their own notes
     * here, so automatic notes must never replace what is already there.
     */
    public function adminNoteWith(string $note): string
    {
        return trim(($this->admin_note ? $this->admin_note."\n" : '').$note);
    }

    /** Payment statuses where the guest's money was actually taken (some may since be refunded). */
    public const PAID_PAYMENT_STATUSES = ['captured', 'refunded', 'partially_refunded'];

    /**
     * An invoice exists only once the guest has paid something — never for
     * an unpaid hold (on_hold, hold_expired, or a hold released before
     * payment), a pending payment or a failed one.
     */
    public function hasInvoice(): bool
    {
        return $this->payments()->whereIn('status', self::PAID_PAYMENT_STATUSES)->exists();
    }

    /**
     * Hotels and flights get a GST invoice number (TYT/HTL/2026-27/0003) when
     * their first payment is captured, in the same series as offline
     * invoices. Bookings paid before numbering began keep their reference.
     */
    public function assignInvoiceNumber(): void
    {
        if ($this->invoice_number || ! in_array($this->vertical, ['hotel', 'flight'], true)) {
            return;
        }

        $this->forceFill(['invoice_number' => \App\Support\InvoiceNumber::next(now(), $this->vertical)])->saveQuietly();
    }

    /**
     * Hotels: "Room Charges" is TripJack's total (its rate + its management
     * fee and the GST on it) — the Gross / Net Amount on TripJack's own
     * invoice, and what the team types as the hotel price on an offline
     * invoice. "Taxes & Fees" is the rest: our markup, its GST and the
     * payment charge. Same total either way. Older bookings without
     * TripJack's total keep the stored split.
     *
     * @return array{room: float, taxes: float}
     */
    public function hotelPriceLines(): array
    {
        $base = (float) $this->base_amount;
        $taxes = (float) $this->tax_amount;
        $tripjack = (float) $this->tripjack_total_price;
        if ($this->vertical !== 'hotel' || $tripjack <= 0 || $tripjack > $base + $taxes) {
            return ['room' => round($base, 2), 'taxes' => round($taxes, 2)];
        }

        return ['room' => round($tripjack, 2), 'taxes' => round($base + $taxes - $tripjack, 2)];
    }

    /** The number printed on the invoice. */
    public function invoiceNumber(): string
    {
        return $this->invoice_number ?: $this->reference;
    }

    /** "Invoice-TYT-HTL-2026-27-0003.pdf", or "invoice-TYTABC123.pdf" before numbering. */
    public function invoiceFileName(): string
    {
        return $this->invoice_number
            ? 'Invoice-'.str_replace('/', '-', $this->invoice_number).'.pdf'
            : "invoice-{$this->reference}.pdf";
    }

    /**
     * What reschedules changed TripJack's cost by: each one's reissue TF
     * (negative for a much cheaper new flight). Taken from TripJack's own
     * amounts, not the guest's payments, which also hold our service
     * charge, its GST and the gateway fee.
     */
    public function reissueSupplierCost(): float
    {
        return round((float) collect($this->flight_reissue_history ?? [])
            ->sum(fn ($h) => (float) ($h['amountPaid'] ?? 0)), 2);
    }

    /**
     * The guest company's GST details given at checkout (business travel),
     * for "Billed To" on our invoice. Null when none were given.
     *
     * @return array{number: string, name: string}|null
     */
    public function guestGst(): ?array
    {
        $info = $this->tripjack_gst_info;

        return filled($info['gstNumber'] ?? null)
            ? ['number' => (string) $info['gstNumber'], 'name' => (string) ($info['registeredName'] ?? '')]
            : null;
    }

    /**
     * A flight e-ticket exists once the airline has ticketed the booking
     * (PNR received) and only while it stands — not after cancellation.
     */
    public function hasETicket(): bool
    {
        return $this->vertical === 'flight' && $this->status === 'confirmed'
            && $this->cancellation_requested_at === null && filled($this->tripjack_flight_pnr);
    }

    /**
     * Flight passengers with their ticket numbers by sector ("DEL-BOM"),
     * for the e-ticket. Tickets come from tripjack_flight_ticket_numbers
     * ([{name, tickets}]), else the itinerary's tickets keyed by name.
     *
     * @return array<int, array{name: string, type: string, tickets: array<string, string>}>
     */
    public function flightPassengers(): array
    {
        $stored = collect($this->tripjack_flight_ticket_numbers ?? []);
        $byName = $this->flight_itinerary['tickets'] ?? [];

        return collect($this->flight_segments_payload['travellerInfo'] ?? [])->map(function (array $t) use ($stored, $byName) {
            $name = trim(preg_replace('/\s+/', ' ', ($t['ti'] ?? '').' '.($t['fN'] ?? '').' '.($t['lN'] ?? '')));
            $entry = $stored->first(fn ($e) => is_array($e) && strcasecmp($e['name'] ?? '', $name) === 0);

            return [
                'name' => $name,
                // First + last name, lower case: how flightAddons() names them.
                'key' => strtolower(trim(preg_replace('/\s+/', ' ', ($t['fN'] ?? '').' '.($t['lN'] ?? '')))),
                'type' => ucfirst(strtolower($t['pt'] ?? 'adult')),
                'tickets' => (array) ($entry['tickets'] ?? $byName[strtoupper(trim(($t['fN'] ?? '').' '.($t['lN'] ?? '')))] ?? []),
            ];
        })->all();
    }

    /**
     * Every seat, meal and extra bag on a flight booking, one entry each,
     * for the e-ticket and invoice. Those picked while booking come from
     * flight_segments_payload.addons (with sector and price); bookings made
     * before that was saved fall back to the codes sent to TripJack (no
     * sector or price). Extras added later (later = true) come from each
     * successful Add SSR amendment, with sector and price looked up in the
     * options shown to the guest at the time.
     *
     * @return array<int, array{name: string, sector: string, kind: string, label: string, amount: ?float, later: bool}>
     */
    public function flightAddons(): array
    {
        $payload = $this->flight_segments_payload ?? [];
        $ssrNames = $payload['ssrNames'] ?? [];
        $key = fn ($first, $last) => strtolower(trim(preg_replace('/\s+/', ' ', $first.' '.$last)));
        $items = [];

        if (isset($payload['addons'])) {
            foreach ((array) $payload['addons'] as $a) {
                $items[] = [
                    'name' => $key($a['fN'] ?? '', $a['lN'] ?? ''), 'sector' => (string) ($a['sector'] ?? ''),
                    'kind' => (string) ($a['kind'] ?? ''), 'label' => (string) ($a['label'] ?? ''),
                    'amount' => isset($a['amount']) ? (float) $a['amount'] : null, 'later' => false,
                ];
            }
        } else {
            foreach ($payload['travellerInfo'] ?? [] as $t) {
                foreach (['ssrBaggageInfos' => 'baggage', 'ssrMealInfos' => 'meal', 'ssrSeatInfos' => 'seat'] as $field => $kind) {
                    foreach ((array) ($t[$field] ?? []) as $s) {
                        if (! empty($s['code'])) {
                            $items[] = [
                                'name' => $key($t['fN'] ?? '', $t['lN'] ?? ''), 'sector' => '', 'kind' => $kind,
                                'label' => $kind === 'seat' ? $s['code'] : preg_replace('/ \([^)]*\)$/', '', \App\Support\FlightAddonNames::name($s['code'], $ssrNames)),
                                'amount' => null, 'later' => false,
                            ];
                        }
                    }
                }
            }
        }

        // Sector and prices of the extras offered after booking, by segment ID.
        $offered = [];
        foreach ($this->flight_ssr_options_cache ?? [] as $group) {
            foreach ($group['segments'] ?? [] as $seg) {
                $prices = [];
                foreach ($seg['travellers'] ?? [] as $tr) {
                    foreach (['baggageOptions', 'mealOptions'] as $list) {
                        foreach ($tr[$list] ?? [] as $o) {
                            $prices[$o['code'] ?? ''] ??= ['desc' => $o['desc'] ?? null, 'amount' => $o['amount'] ?? null];
                        }
                    }
                }
                foreach ($seg['seatMap']['sInfo'] ?? [] as $s) {
                    $prices[$s['code'] ?? ''] ??= ['desc' => null, 'amount' => $s['amount'] ?? null];
                }
                $offered[(string) ($seg['id'] ?? '')] = ['sector' => ($seg['from'] ?? '').'-'.($seg['to'] ?? ''), 'prices' => $prices];
            }
        }

        foreach ($this->flight_ssr_confirmed ?? [] as $record) {
            if (($record['status'] ?? null) !== 'SUCCESS') {
                continue;
            }
            foreach ((array) ($record['details'] ?? []) as $segment) {
                $seg = $offered[(string) ($segment['sI'] ?? $segment['id'] ?? '')] ?? null;
                foreach ((array) ($segment['tI'] ?? []) as $t) {
                    foreach (['baggage' => ['ssrBaggageInfos'], 'meal' => ['ssrMeaInfos', 'ssrMealInfos'], 'seat' => ['ssrSeatInfos']] as $kind => $fields) {
                        foreach ($fields as $field) {
                            $list = (array) ($t[$field] ?? []);
                            foreach (isset($list['code']) ? [$list] : $list as $s) {
                                if (! is_array($s) || empty($s['code'])) {
                                    continue;
                                }
                                $known = $seg['prices'][$s['code']] ?? [];
                                $items[] = [
                                    'name' => $key($t['fN'] ?? '', $t['lN'] ?? ''), 'sector' => $seg['sector'] ?? '', 'kind' => $kind,
                                    'label' => $kind === 'seat' ? $s['code'] : (string) ($s['desc'] ?? $known['desc'] ?? preg_replace('/ \([^)]*\)$/', '', \App\Support\FlightAddonNames::name($s['code'], $ssrNames))),
                                    'amount' => isset($s['amount']) ? (float) $s['amount'] : (isset($known['amount']) ? (float) $known['amount'] : null),
                                    'later' => true,
                                ];
                            }
                        }
                    }
                }
            }
        }

        return $items;
    }

    /**
     * The flight invoice's per-passenger lines: Base Fare is TripJack's fare
     * for that passenger, Other Taxes is our share on top: their markup + its
     * GST, the Razorpay charge (by share of the amount) and the management
     * fee + GST (split equally). Seats/meals/baggage picked at booking sit on
     * their passenger's line (in base, itemised in `charges`), or for older
     * bookings are one more line. Rounding paise go on the last passenger, so the lines
     * add up to base_amount, tax_amount and total_amount exactly.
     * Empty for bookings made before the fare split was saved (paxFares).
     *
     * @return array<int, array{name: string, type: string, tickets: array, base: float, other: float, total: float, addons?: bool}>
     */
    public function flightFareRows(): array
    {
        $fares = $this->flight_segments_payload['paxFares'] ?? [];
        if ($this->vertical !== 'flight' || ! $fares) {
            return [];
        }

        $rows = [];
        foreach ($this->flightPassengers() as $p) {
            $fare = $fares[strtoupper($p['type'])] ?? null;
            if (! $fare) {
                return [];
            }
            $rows[] = $p + ['base' => (float) $fare['total'], 'markup' => (float) ($fare['markup'] ?? 0)];
        }
        $addons = round((float) $this->base_amount - array_sum(array_column($rows, 'base')), 2);

        // Add-ons picked while booking go on their passenger's line, split
        // into baggage, meal and seat charges as TripJack's invoice does —
        // when they account for the whole add-on amount (else one line).
        $picked = collect($this->flightAddons())->where('later', false);
        $charges = [];
        foreach ($rows as $i => $row) {
            $mine = $picked->where('name', $row['key']);
            $charges[$i] = [
                'baggage' => round((float) $mine->where('kind', 'baggage')->sum('amount'), 2),
                'meal' => round((float) $mine->where('kind', 'meal')->sum('amount'), 2),
                'seat' => round((float) $mine->where('kind', 'seat')->sum('amount'), 2),
                'other' => round((float) $mine->whereNotIn('kind', ['baggage', 'meal', 'seat'])->sum('amount'), 2),
            ];
        }
        $matched = array_sum(array_map('array_sum', $charges));
        if ($addons >= 1 && $matched > 0 && abs($matched - $addons) < 1) {
            foreach ($rows as $i => &$row) {
                $row['charges'] = $charges[$i];
                $row['base'] += array_sum($charges[$i]);
            }
            unset($row);
            // Paise between the saved prices and the booking's amount.
            $rows[count($rows) - 1]['base'] += round((float) $this->base_amount - array_sum(array_column($rows, 'base')), 2);
            $addons = 0;
        }

        if ($addons >= 1) {
            $rows[] = ['name' => 'Seats, meals & baggage', 'type' => '', 'tickets' => [], 'base' => $addons, 'markup' => 0.0, 'addons' => true];
        }

        $passengers = count($this->flight_segments_payload['travellerInfo'] ?? []) ?: 1;
        $margin = (float) $this->margin_amount;
        $markupSum = array_sum(array_column($rows, 'markup'));
        $gstRate = $margin > 0 ? (float) $this->gst_on_margin / $margin : 0.0;
        $mgmt = (float) $this->management_fee + (float) $this->management_fee_gst;

        foreach ($rows as &$row) {
            $isPax = empty($row['addons']);
            // The booking's saved margin is what was charged; the saved
            // per-type markup only says how it splits between passengers.
            $row['markup'] = $markupSum > 0 ? $margin * $row['markup'] / $markupSum : ($isPax ? $margin / $passengers : 0.0);
            $row['pre'] = $row['base'] + $row['markup'] * (1 + $gstRate);
        }
        unset($row);
        $preSum = array_sum(array_column($rows, 'pre')) ?: 1;

        $result = [];
        foreach ($rows as $row) {
            $other = $row['markup'] * (1 + $gstRate)
                + (float) $this->razorpay_recovery * $row['pre'] / $preSum
                + (empty($row['addons']) ? $mgmt / $passengers : 0.0);
            unset($row['markup'], $row['pre']);
            $result[] = $row + ['other' => round($other, 2)];
        }

        $lastPax = count($result) - 1 - (empty(end($result)['addons']) ? 0 : 1);
        $result[$lastPax]['other'] = round($result[$lastPax]['other'] + (float) $this->tax_amount - array_sum(array_column($result, 'other')), 2);

        return array_map(fn ($r) => $r + ['total' => round($r['base'] + $r['other'], 2)], $result);
    }

    /**
     * flightFareRows() as the flight invoice prints them, the same split as
     * the website (My Trips, review page): `air` (Base Fare) is TripJack's
     * fare for that passenger, airline taxes included; `taxes` (Taxes &
     * Fees) our charges on top of it; `baggage`/`meal`/`seat` the add-ons
     * picked while booking. Empty for bookings without the saved fare split.
     *
     * @return list<array<string, mixed>>
     */
    public function flightInvoiceRows(): array
    {
        return array_map(function ($r) {
            $c = $r['charges'] ?? [];
            $extras = (float) ($c['baggage'] ?? 0) + (float) ($c['meal'] ?? 0) + (float) ($c['seat'] ?? 0);

            return $r + ['air' => round((float) $r['base'] - $extras, 2), 'taxes' => round((float) $r['other'], 2),
                'baggage' => (float) ($c['baggage'] ?? 0), 'meal' => (float) ($c['meal'] ?? 0), 'seat' => (float) ($c['seat'] ?? 0)];
        }, $this->flightFareRows());
    }

    /**
     * What a free cancellation keeps (hotels and flights): our management
     * fee alone — its GST is refunded. Bookings made before the fee existed
     * keep the old ₹100.
     */
    public function freeCancellationFee(): float
    {
        return $this->nonRefundableFee() ?? \App\Support\RefundPolicy::FREE_CANCELLATION_FEE;
    }

    /**
     * Our earning (before GST) after any promo discount, for the admin lists.
     * A promo comes out of our whole markup, its GST included, so the GST
     * shrinks with it: earning = margin × (what is left of markup + GST) ÷
     * (markup + GST). Hotel ₹1,000 + ₹180 GST, ₹500 promo → ₹576.27.
     */
    public function earningAfterPromo(): float
    {
        $margin = (float) $this->margin_amount;
        $withGst = $margin + (float) $this->gst_on_margin;
        $discount = (float) $this->discount_amount;

        if ($discount <= 0 || $withGst <= 0) {
            return round($margin, 2);
        }

        return round(max(0.0, $margin * ($withGst - $discount) / $withGst), 2);
    }

    /**
     * For RefundPolicy: our management fee (without its GST) — never
     * refunded on any cancellation. Null on bookings made before the fee
     * existed (they keep the older refund rule).
     */
    public function nonRefundableFee(): ?float
    {
        return $this->management_fee !== null ? round((float) $this->management_fee, 2) : null;
    }

    /**
     * What the guest gets back if this hotel booking is cancelled with the
     * hotel charging $penalty (0 = free cancellation), out of $paid — the
     * one rule for the automatic refund, the cancel page, My Trips and the
     * admin (RefundPolicy::hotelRefund()).
     */
    public function hotelRefundFor(float $paid, float $penalty): float
    {
        return \App\Support\RefundPolicy::hotelRefund(
            $paid,
            (float) $this->tripjack_total_price,
            $penalty,
            $this->nonRefundableFee(),
            $this->cancellation_fee !== null ? (float) $this->cancellation_fee : null,
            (float) $this->razorpay_recovery,
        );
    }

    /**
     * Money actually paid and refunded on this booking, for the invoice.
     * total_amount is only the original booking; seats/meals/baggage bought
     * later (flight_ssr) and reschedule charges (flight_reissue) are their
     * own payments, and refunds sit on each payment's refund_amount.
     *
     * @return array{extras: array<string, float>, paid: float, refunded: float, net: float}
     */
    public function invoiceTotals(): array
    {
        $paid = $this->payments()->whereIn('status', self::PAID_PAYMENT_STATUSES)->get();
        $extras = array_filter([
            'Seats, meals & baggage added later' => round((float) $paid->where('purpose', 'flight_ssr')->sum('amount'), 2),
            'Reschedule charges' => round((float) $paid->where('purpose', 'flight_reissue')->sum('amount'), 2),
        ]);
        $paidTotal = round((float) $paid->sum('amount'), 2);
        $refunded = round((float) $paid->sum('refund_amount'), 2);

        return [
            'extras' => $extras,
            'paid' => $paidTotal,
            'refunded' => $refunded,
            'net' => round($paidTotal - $refunded, 2),
        ];
    }

    /**
     * The cancellation & refund tab of the My Trips popup (hotels and
     * flights), see GuestCancellationPolicy.
     */
    public function guestCancellationPolicy(): ?array
    {
        return \App\Support\GuestCancellationPolicy::for($this);
    }

    /** Booking status in the guest's words (raw values like "failed_needs_review" are for staff). */
    public function guestStatusLabel(): string
    {
        if ($this->status === 'confirmed' && $this->cancellation_requested_at !== null) {
            return 'Cancellation in progress';
        }

        return match ($this->status) {
            'pending_payment' => 'Awaiting payment',
            'payment_failed' => 'Payment failed',
            'pending_confirmation' => 'Awaiting hotel confirmation',
            'confirmed' => 'Confirmed',
            'cancelled' => 'Cancelled',
            'refunded' => 'Not booked — refunded',
            'failed_needs_review' => 'Under review',
            'on_hold' => 'Held — payment pending',
            'hold_expired' => 'Hold expired',
            default => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }

    /**
     * What the guest is told about a cancellation. cancellation_reason is
     * written for staff (it can hold "needs manual review" or a raw Razorpay
     * error), so guests get this plain wording instead. Null when the
     * booking isn't cancelled or being cancelled.
     */
    public function guestCancellationMessage(): ?string
    {
        if ($this->status === 'confirmed' && $this->cancellation_requested_at !== null) {
            return 'Your cancellation request is being processed. Once it is complete, any refund due goes back to your original payment method.';
        }
        if ($this->status !== 'cancelled') {
            return null;
        }

        $reason = strtolower((string) $this->cancellation_reason);
        $refunded = (float) $this->payments()->sum('refund_amount');

        return match (true) {
            str_starts_with($reason, 'hold released by guest') => 'You released this held fare before paying, so no payment was taken.',
            str_starts_with($reason, 'hold released') => 'This held fare was released before payment, so no payment was taken. Please contact us if you would still like to travel.',
            str_contains($reason, 'manual') => 'This booking has been cancelled. Our team is processing your refund and it will be paid back to your original payment method. We will contact you if we need anything.',
            $refunded > 0 => sprintf('This booking has been cancelled and %s %s has been refunded to your original payment method. It can take 5–7 business days to show in your account.', $this->currency ?: 'INR', number_format($refunded, 2)),
            str_contains($reason, 'no refund') => 'This booking has been cancelled. Under the cancellation policy for this booking, no refund is due.',
            default => 'This booking has been cancelled. If a refund is due, it will be paid back to your original payment method.',
        };
    }
}
