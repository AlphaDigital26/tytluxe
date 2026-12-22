{{-- Flights and hotels have their own layout (same design as the offline invoice). --}}
@if($booking->vertical === 'flight')
@include('pdf.flight-invoice')
@elseif($booking->vertical === 'hotel' && $booking->hotel)
@include('pdf.hotel-invoice')
@else
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Invoice {{ $booking->reference }}</title>
<style>
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 11.5px; color: #262626; padding: 34px 40px; }

  /* ===== Header ===== */
  /* dompdf has no flexbox support at all, so every `display: flex` in this
     file was silently ignored — the logo/address and the invoice meta
     block, meant to sit at opposite ends of one row, instead stacked one
     above the other as plain blocks. Real HTML <table>s are what dompdf
     actually lays out reliably side-by-side. */
  table.inv-header { width: 100%; border-collapse: collapse; padding-bottom: 20px; border-bottom: 2px solid #c9a84c; margin-bottom: 24px; }
  table.inv-header td { vertical-align: middle; padding: 0; }
  .inv-logo { height: 58px; display: block; }
  .inv-meta { text-align: right; }
  .inv-title { font-size: 21px; font-weight: bold; color: #171717; text-transform: uppercase; letter-spacing: 3px; margin-bottom: 10px; }
  .inv-meta-line { display: flex; justify-content: flex-end; gap: 8px; font-size: 10.5px; color: #999; margin-top: 5px; text-transform: uppercase; letter-spacing: 0.4px; }
  .inv-meta-line strong { color: #1a1a1a; font-size: 11px; text-transform: none; letter-spacing: normal; min-width: 110px; text-align: right; }

  /* ===== Party blocks (plain bordered boxes, like a wholesale-style invoice) ===== */
  /* Same dompdf flexbox gap as the header above — these were meant to sit
     side by side as two columns but silently stacked instead. A table. */
  table.inv-parties { width: 100%; border-collapse: collapse; border: 1px solid #ccc; margin-bottom: 22px; }
  .inv-party { width: 50%; padding: 12px 16px; vertical-align: top; }
  .inv-party + .inv-party { border-left: 1px solid #ccc; }
  .inv-party-title { font-size: 9.5px; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; color: #b8944a; margin-bottom: 7px; }
  .inv-party-name { font-size: 13.5px; font-weight: bold; color: #1a1a1a; margin-bottom: 3px; }
  .inv-party-line { font-size: 10.5px; color: #666; line-height: 1.5; }

  .inv-status-badge { display: inline-block; margin-top: 8px; padding: 3px 11px; border-radius: 3px; font-size: 9.5px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5px; }
  .inv-status-good { background: #eafaf1; color: #1a7a4a; }
  .inv-status-bad { background: #fdeeee; color: #b83b3b; }
  .inv-status-neutral { background: #f4f0e6; color: #8a6d2f; }

  /* ===== Itemized table — full bordered grid, like the sample ===== */
  .inv-section-title { font-size: 9.5px; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; color: #b8944a; margin-bottom: 8px; }
  table.inv-table { width: 100%; border-collapse: collapse; margin-bottom: 0; border: 1px solid #ccc; }
  table.inv-table thead th {
    background: #171717; color: #e8c96b; text-align: left; font-size: 9.5px; text-transform: uppercase;
    letter-spacing: 0.5px; padding: 8px 10px; border: 1px solid #171717;
  }
  table.inv-table thead th.right { text-align: right; }
  table.inv-table tbody td { padding: 9px 10px; border: 1px solid #ddd; font-size: 11px; vertical-align: top; }
  table.inv-table tbody td.right { text-align: right; }
  /* Ten columns on A4 portrait: smaller type, tighter cells. */
  table.inv-fare-table thead th { font-size: 7.5px; padding: 6px 5px; letter-spacing: 0.2px; }
  table.inv-fare-table tbody td { font-size: 8.5px; padding: 6px 5px; }
  /* Table, not flex + gap — dompdf doesn't support either, so the old
     flex row rendered with no real spacing between items (everything
     ran together). A table's cells give dompdf real, reliable columns. */
  table.inv-stay-strip { width: 100%; border-collapse: collapse; border: 1px solid #ccc; border-top: none; margin-bottom: 22px; }
  table.inv-stay-strip td { padding: 10px 14px; border-right: 1px solid #eee; }
  table.inv-stay-strip td:last-child { border-right: none; }
  .inv-stay-label { display: block; font-size: 8.5px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.6px; color: #b8944a; margin-bottom: 3px; }
  .inv-stay-value { font-size: 11px; color: #1a1a1a; font-weight: bold; }

  /* ===== Charges summary ===== */
  /* Same dompdf flexbox gap — `justify-content: flex-end` never applied,
     so this table rendered flush left instead of pushed to the right.
     A fixed-width table with `margin-left: auto` is the dompdf-safe way
     to right-align a block-level element. */
  .inv-summary-wrap { margin-bottom: 22px; }
  table.inv-price-table { width: 290px; margin-left: auto; }
  .inv-price-table td { padding: 6px 0; font-size: 11.5px; color: #555; }
  .inv-price-table td.right { text-align: right; color: #1a1a1a; }
  .inv-price-table tr.discount td.right { color: #2e8b57; }
  .inv-price-table tr.gross td { border-top: 1px solid #ddd; padding-top: 10px; font-weight: bold; color: #1a1a1a; }
  .inv-price-table tr.gross td.right { padding-top: 10px; }
  .inv-price-table tr.total td {
    background: #171717; color: #fff; font-weight: bold; font-size: 14px; padding: 11px 12px; border-radius: 6px 0 0 6px;
  }
  .inv-price-table tr.total td.right { background: #171717; color: #e8c96b; border-radius: 0 6px 6px 0; padding: 11px 12px; }

  /* ===== Terms ===== */
  .inv-terms-title { font-size: 9.5px; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; color: #b8944a; margin-bottom: 8px; padding-top: 14px; border-top: 1px solid #eee; }
  .inv-terms { font-size: 9px; color: #999; line-height: 1.6; padding-left: 14px; }
  .inv-terms li { margin-bottom: 3px; }

  .inv-footer { margin-top: 24px; padding-top: 14px; border-top: 1px solid #eee; font-size: 10px; color: #999; text-align: center; line-height: 1.6; }
</style>
</head>
<body>

  @php
    $logoPath = public_path('assets/images/tyt-logo.png');
    $logoSrc = file_exists($logoPath) ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath)) : null;
    $statusClass = in_array($booking->status, ['confirmed'], true) ? 'inv-status-good'
        : (in_array($booking->status, ['refunded', 'cancelled', 'failed_needs_review'], true) ? 'inv-status-bad' : 'inv-status-neutral');
    $nights = ($booking->check_in && $booking->check_out)
        ? max(1, (int) \Illuminate\Support\Carbon::parse($booking->check_in)->diffInDays(\Illuminate\Support\Carbon::parse($booking->check_out)))
        : 1;
    $guestsCount = $booking->pax_adults + ($booking->pax_children ?? 0);
    $isFlight = $booking->vertical === 'flight';
    if ($isFlight) {
        $guestsCount += (int) $booking->pax_infants;
    }
    $totals = $booking->invoiceTotals();
    // Flights keep their travellers on the booking (Book's travellerInfo),
    // not as booking_travelers rows.
    $isCab = $booking->vertical === 'cab';
    $isInsurance = $booking->vertical === 'insurance';
    $invoiceGuests = $isInsurance
        ? collect($booking->insurance_details['travellers'] ?? [])->map(fn ($t) => ['name' => trim(($t['title'] ?? '').' '.$t['firstName'].' '.$t['lastName']), 'type' => 'Insured traveller'])
        : ($isCab
        ? collect([['name' => $booking->lead_guest_name, 'type' => 'Lead passenger ('.(int) $booking->pax_adults.' travelling)']])
        : ($isFlight
        ? collect($booking->flight_segments_payload['travellerInfo'] ?? [])->map(fn ($t) => [
            'name' => trim(preg_replace('/\s+/', ' ', ($t['ti'] ?? '').' '.($t['fN'] ?? '').' '.($t['lN'] ?? ''))),
            'type' => ucfirst(strtolower($t['pt'] ?? 'adult')),
        ])
        : $booking->travelers->map(fn ($t) => ['name' => $t->full_name, 'type' => ucfirst($t->traveler_type)])));
    // Flight fare per passenger (see Booking::flightFareRows()); older
    // bookings have no saved fare split and keep the plain name/type list.
    $fareRows = $isFlight ? $booking->flightFareRows() : [];
    $money = fn ($v) => number_format((float) $v, 2);
  @endphp

  <table class="inv-header">
    <tr>
      <td>
        @if($logoSrc)
          <img src="{{ $logoSrc }}" alt="TYT Luxe" class="inv-logo">
        @else
          <div style="font-size:22px;font-weight:bold;color:#0d0d0d;letter-spacing:1px;">TYTLUXE</div>
        @endif
      </td>
      <td class="inv-meta">
        <div class="inv-title">Invoice</div>
        <div class="inv-meta-line">Invoice No <strong>{{ $booking->reference }}</strong></div>
        <div class="inv-meta-line">Invoice Date <strong>{{ now()->format('d M Y') }}</strong></div>
        <div class="inv-meta-line">Booking Reference <strong>{{ $booking->reference }}</strong></div>
      </td>
    </tr>
  </table>

  <table class="inv-parties">
    <tr>
    <td class="inv-party">
      <div class="inv-party-title">Issued By</div>
      <div class="inv-party-name">{{ $company['legal_name'] }}</div>
      <div class="inv-party-line">
        {{ $company['address_line1'] }}<br>
        {{ $company['address_line2'] }}
      </div>
      <div class="inv-party-line" style="margin-top:6px;">
        {{ $company['email'] }} &bull; {{ $company['phone'] }}
      </div>
      <div class="inv-party-line" style="margin-top:6px;">
        GSTIN: <strong style="color:#1a1a1a;">{{ $company['gstin'] }}</strong>
      </div>
    </td>
    <td class="inv-party">
      <div class="inv-party-title">Billed To</div>
      @if($guestGst = $booking->guestGst())
        <div class="inv-party-name">{{ $guestGst['name'] }}</div>
        <div class="inv-party-line">
          GSTIN: <strong style="color:#1a1a1a;">{{ $guestGst['number'] }}</strong>
        </div>
        <div class="inv-party-line">Traveller: {{ $booking->lead_guest_name }}</div>
      @else
        <div class="inv-party-name">{{ $booking->lead_guest_name }}</div>
      @endif
      @if($booking->guest_email)
        <div class="inv-party-line">{{ $booking->guest_email }}</div>
      @endif
      @if($booking->guest_phone)
        <div class="inv-party-line">{{ $booking->guest_phone }}</div>
      @endif
      <span class="inv-status-badge {{ $statusClass }}">{{ $booking->guestStatusLabel() }}</span>
    </td>
    </tr>
  </table>

  @if($booking->hotel)
  <div class="inv-section-title">Booking Details</div>
  <table class="inv-table">
    <thead>
      <tr>
        <th>Hotel Name</th>
        <th>Room Type</th>
        <th>Guest(s)</th>
        <th class="right">Nights</th>
        <th class="right">Amount</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td>
          <strong>{{ $booking->hotel->title }}</strong><br>
          <span style="color:#999;">{{ $booking->hotel->address }}</span>
        </td>
        <td>
          {{ $booking->room_name ?? $booking->roomType->name ?? '—' }}
          @if($booking->meal_basis)<br><span style="color:#999;">{{ $booking->meal_basis }}</span>@endif
        </td>
        <td>
          {{ $booking->lead_guest_name }}
          @if($booking->travelers->count() > 1)
            &amp; {{ $booking->travelers->count() - 1 }} other{{ $booking->travelers->count() - 1 > 1 ? 's' : '' }}
          @endif
        </td>
        <td class="right">{{ $nights }}</td>
        <td class="right">{{ $booking->currency }} {{ number_format($booking->base_amount, 2) }}</td>
      </tr>
    </tbody>
  </table>
  <table class="inv-stay-strip">
    <tr>
      <td><span class="inv-stay-label">City</span><span class="inv-stay-value">{{ $booking->hotel->destination->name ?? '—' }}</span></td>
      <td><span class="inv-stay-label">Check-in</span><span class="inv-stay-value">{{ \Illuminate\Support\Carbon::parse($booking->check_in)->format('d M Y') }}</span></td>
      <td><span class="inv-stay-label">Check-out</span><span class="inv-stay-value">{{ \Illuminate\Support\Carbon::parse($booking->check_out)->format('d M Y') }}</span></td>
      <td><span class="inv-stay-label">Booked On</span><span class="inv-stay-value">{{ $booking->created_at->format('d M Y') }}</span></td>
    </tr>
  </table>
  @endif

  @if($booking->vertical === 'flight')
  <div class="inv-section-title">Booking Details</div>
  <table class="inv-table">
    <thead>
      <tr>
        <th>Route</th>
        <th>Journey Type</th>
        <th>Cabin Class</th>
        <th class="right">Passenger(s)</th>
        <th class="right">Amount</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td><strong>{{ $booking->flight_route }}</strong></td>
        <td>{{ ['ONEWAY' => 'One Way', 'RETURN' => 'Round Trip', 'MULTI_CITY' => 'Multi City'][strtoupper((string) $booking->flight_journey_type)] ?? ucwords(strtolower(str_replace('_', ' ', $booking->flight_journey_type ?? '—'))) }}</td>
        <td>{{ ucwords(strtolower(str_replace('_', ' ', $booking->flight_cabin_class ?? '—'))) }}</td>
        <td class="right">{{ collect(['A' => $booking->pax_adults, 'C' => $booking->pax_children, 'I' => $booking->pax_infants])->filter(fn ($n) => (int) $n > 0)->map(fn ($n, $k) => (int) $n.$k)->implode(' ') ?: $guestsCount }}</td>
        <td class="right">{{ $booking->currency }} {{ number_format($booking->total_amount, 2) }}</td>
      </tr>
    </tbody>
  </table>
  <table class="inv-stay-strip">
    <tr>
      <td><span class="inv-stay-label">Departure</span><span class="inv-stay-value">{{ $booking->flight_departure_date ? \Illuminate\Support\Carbon::parse($booking->flight_departure_date)->format('d M Y') : '—' }}</span></td>
      @if($booking->flight_return_date)
      <td><span class="inv-stay-label">Return</span><span class="inv-stay-value">{{ \Illuminate\Support\Carbon::parse($booking->flight_return_date)->format('d M Y') }}</span></td>
      @endif
      <td><span class="inv-stay-label">Booked On</span><span class="inv-stay-value">{{ $booking->created_at->format('d M Y') }}</span></td>
    </tr>
  </table>
  @endif

  @if($isInsurance)
  @php $ins = $booking->insurance_details ?? []; $insPolicies = collect($ins['live']['policies'] ?? [])->pluck('policyId')->filter(); @endphp
  <div class="inv-section-title">Booking Details</div>
  <table class="inv-table">
    <thead>
      <tr>
        <th>Travel Insurance</th>
        <th>Cover</th>
        <th class="right">Travellers</th>
        <th class="right">Amount</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td><strong>{{ $ins['option']['insurer'] ?? 'Travel insurance' }} · {{ $ins['option']['coverage'] ?? '' }}</strong><br><span style="color:#999;">{{ $ins['label'] ?? '' }}@if($insPolicies->isNotEmpty()) · Policy {{ $insPolicies->implode(', ') }}@endif</span></td>
        <td>{{ \Illuminate\Support\Carbon::parse($booking->check_in)->format('d M Y') }} – {{ \Illuminate\Support\Carbon::parse($booking->check_out)->format('d M Y') }}</td>
        <td class="right">{{ (int) $booking->pax_adults }}</td>
        <td class="right">{{ $booking->currency }} {{ number_format($booking->base_amount, 2) }}</td>
      </tr>
    </tbody>
  </table>
  @endif

  @if($isCab)
  @php $cab = $booking->cab_details ?? []; @endphp
  <div class="inv-section-title">Booking Details</div>
  <table class="inv-table">
    <thead>
      <tr>
        <th>Cab</th>
        <th>Pickup</th>
        <th>Drop</th>
        <th class="right">Passengers</th>
        <th class="right">Amount</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td><strong>{{ $cab['option']['label'] ?? 'Cab' }}</strong><br><span style="color:#999;">{{ \App\Services\CabBookingService::JOURNEY_TYPES[$cab['journeyType'] ?? ''] ?? '' }} · {{ !empty($cab['roundTrip']) ? 'Round trip' : 'One way' }}</span></td>
        <td>{{ $cab['from'] ?? '—' }}</td>
        <td>{{ $cab['to'] ?? '—' }}</td>
        <td class="right">{{ (int) $booking->pax_adults }}</td>
        <td class="right">{{ $booking->currency }} {{ number_format($booking->base_amount, 2) }}</td>
      </tr>
    </tbody>
  </table>
  <table class="inv-stay-strip">
    <tr>
      <td><span class="inv-stay-label">Pickup</span><span class="inv-stay-value">{{ $booking->cab_pickup_at?->format('d M Y, g:i A') ?? '—' }}</span></td>
      @if(!empty($cab['returnAt']))
      <td><span class="inv-stay-label">Return</span><span class="inv-stay-value">{{ \Illuminate\Support\Carbon::parse($cab['returnAt'])->format('d M Y, g:i A') }}</span></td>
      @endif
      <td><span class="inv-stay-label">Booked On</span><span class="inv-stay-value">{{ $booking->created_at->format('d M Y') }}</span></td>
    </tr>
  </table>
  @endif

  @if($booking->vertical === 'package' && $booking->package)
  <div class="inv-section-title">Booking Details</div>
  <table class="inv-table">
    <thead>
      <tr>
        <th>Package</th>
        <th>Room Sharing</th>
        <th class="right">Travellers</th>
        <th class="right">Per Person</th>
        <th class="right">Amount</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td><strong>{{ $booking->package->title }}</strong></td>
        <td>{{ $booking->package_option ?: '—' }}</td>
        <td class="right">{{ $booking->pax_adults }}{{ $booking->pax_infants ? ' + '.$booking->pax_infants.' infant (free)' : '' }}</td>
        <td class="right">{{ $booking->currency }} {{ number_format((float) $booking->package_price_per_person, 2) }}</td>
        <td class="right">{{ $booking->currency }} {{ number_format($booking->base_amount, 2) }}</td>
      </tr>
    </tbody>
  </table>
  <table class="inv-stay-strip">
    <tr>
      <td><span class="inv-stay-label">Departure</span><span class="inv-stay-value">{{ \Illuminate\Support\Carbon::parse($booking->check_in)->format('d M Y') }}</span></td>
      @if($booking->check_out)
      <td><span class="inv-stay-label">Return</span><span class="inv-stay-value">{{ \Illuminate\Support\Carbon::parse($booking->check_out)->format('d M Y') }}</span></td>
      @endif
      <td><span class="inv-stay-label">Booked On</span><span class="inv-stay-value">{{ $booking->created_at->format('d M Y') }}</span></td>
    </tr>
  </table>
  @endif

  @if($fareRows)
  <div class="inv-section-title">Passengers &amp; Fare Details</div>
  <table class="inv-table inv-fare-table" style="margin-bottom:22px;">
    <thead>
      <tr>
        <th>#</th>
        <th>Passenger</th>
        <th>Ticket No.</th>
        <th>PNR</th>
        <th>Sectors</th>
        <th class="right">Base Fare</th>
        <th class="right">Other Taxes (incl. GST)</th>
        <th class="right">Total</th>
      </tr>
    </thead>
    <tbody>
      @foreach($fareRows as $i => $row)
        <tr>
          @if(! empty($row['addons']))
          <td></td>
          <td colspan="4">{{ $row['name'] }}</td>
          @else
          <td>{{ $i + 1 }}</td>
          <td>{{ $row['name'] }} <span style="color:#999;">({{ substr($row['type'], 0, 1) }})</span></td>
          <td>{{ collect($row['tickets'])->filter()->unique()->implode(', ') ?: 'NA' }}</td>
          <td>{{ collect($booking->tripjack_flight_pnr ?? [])->filter()->unique()->implode(', ') ?: '—' }}</td>
          <td>{{ $booking->flight_route }}</td>
          @endif
          <td class="right">{{ $money($row['base']) }}</td>
          <td class="right">{{ $money($row['other']) }}</td>
          <td class="right"><strong>{{ $money($row['total']) }}</strong></td>
        </tr>
      @endforeach
      <tr>
        <td colspan="5" class="right"><strong>Total ({{ $booking->currency }})</strong></td>
        <td class="right"><strong>{{ $money(array_sum(array_column($fareRows, 'base'))) }}</strong></td>
        <td class="right"><strong>{{ $money(array_sum(array_column($fareRows, 'other'))) }}</strong></td>
        <td class="right"><strong>{{ $money(array_sum(array_column($fareRows, 'total'))) }}</strong></td>
      </tr>
    </tbody>
  </table>
  <div style="font-size:8.5px; color:#999; margin:-16px 0 22px;">A = Adult, C = Child, I = Infant. Base Fare is the airline fare including airline taxes. Other Taxes include our service fee, GST, payment gateway charges and management fee.</div>
  @else
  <div class="inv-section-title">Guests</div>
  <table class="inv-table" style="margin-bottom:22px;">
    <thead>
      <tr><th>Name</th><th class="right">Type</th></tr>
    </thead>
    <tbody>
      @foreach($invoiceGuests as $guest)
        <tr>
          <td>{{ $guest['name'] }}</td>
          <td class="right">{{ $guest['type'] }}</td>
        </tr>
      @endforeach
    </tbody>
  </table>
  @endif

  @if($booking->vertical === 'package')
  {{-- Packages: our own service, GST 5% on the package price; the online
       payment charge is added to each payment (booking amount, balance). --}}
  @php $balanceDue = $booking->packageBalanceDue() ? \App\Services\PackagePricingService::charge((float) $booking->package_balance_amount) : null; @endphp
  <div class="inv-summary-wrap">
    <table class="inv-price-table">
      <tr><td>Package Price</td><td class="right">{{ $booking->currency }} {{ number_format($booking->base_amount, 2) }}</td></tr>
      <tr><td>GST (5%)</td><td class="right">{{ $booking->currency }} {{ number_format($booking->tax_amount, 2) }}</td></tr>
      <tr class="gross"><td>Trip Total</td><td class="right">{{ $booking->currency }} {{ number_format((float) $booking->base_amount + (float) $booking->tax_amount, 2) }}</td></tr>
      @if((float) $booking->razorpay_recovery > 0)
      <tr><td>Online Payment Charges</td><td class="right">{{ $booking->currency }} {{ number_format($booking->razorpay_recovery, 2) }}</td></tr>
      @endif
      <tr class="gross"><td>Total Paid</td><td class="right">{{ $booking->currency }} {{ number_format($totals['paid'], 2) }}</td></tr>
      @if($totals['refunded'] > 0)
      <tr class="discount"><td>Refunded</td><td class="right">&minus; {{ $booking->currency }} {{ number_format($totals['refunded'], 2) }}</td></tr>
      @endif
      <tr class="total"><td>Net Amount Paid</td><td class="right">{{ $booking->currency }} {{ number_format($totals['net'], 2) }}</td></tr>
      @if($balanceDue)
      <tr><td>Balance Due by {{ $booking->package_balance_due_on?->format('d M Y') }} <span style="color:#999; font-weight:normal;">(incl. GST)</span></td><td class="right">{{ $booking->currency }} {{ number_format($balanceDue['base'] + $balanceDue['gst'], 2) }}</td></tr>
      @endif
    </table>
  </div>
  @elseif($isFlight)
  {{-- Flights: the per-passenger table above breaks the price down, so
       only what was paid (and any later charges or refunds). --}}
  <div class="inv-summary-wrap">
    <table class="inv-price-table">
      @foreach($totals['extras'] as $label => $amount)
      <tr><td>{{ $label }}</td><td class="right">{{ $booking->currency }} {{ number_format($amount, 2) }}</td></tr>
      @endforeach
      @if($totals['refunded'] > 0)
      <tr><td>Total Paid</td><td class="right">{{ $booking->currency }} {{ number_format($totals['paid'], 2) }}</td></tr>
      <tr class="discount"><td>Refunded</td><td class="right">&minus; {{ $booking->currency }} {{ number_format($totals['refunded'], 2) }}</td></tr>
      @endif
      <tr class="total"><td>Net Amount Paid</td><td class="right">{{ $booking->currency }} {{ number_format($totals['net'], 2) }}</td></tr>
    </table>
  </div>
  @else
  <div class="inv-summary-wrap">
    <table class="inv-price-table">
      <tr>
        <td>{{ $isFlight ? 'Air Fare (incl. airline taxes)' : ($isCab ? 'Cab Fare (incl. operator taxes)' : ($isInsurance ? 'Insurance Premium (incl. insurer GST)' : 'Room Charges')) }}</td>
        <td class="right">{{ $booking->currency }} {{ number_format($booking->base_amount, 2) }}</td>
      </tr>
      @if($booking->tax_amount > 0)
      <tr>
        <td>{{ $isFlight ? 'Service & Convenience Fee' : ($isCab || $isInsurance ? 'Service Fee & GST' : 'Taxes & Fees') }}</td>
        <td class="right">{{ $booking->currency }} {{ number_format($booking->tax_amount, 2) }}</td>
      </tr>
      @endif
      @if($booking->discount_amount > 0)
      <tr class="discount">
        <td>Discount</td>
        <td class="right">&minus; {{ $booking->currency }} {{ number_format($booking->discount_amount, 2) }}</td>
      </tr>
      @endif
      {{-- TripJack's docs require Management Fee and Management Fee Tax to
           be shown as their own line items, not folded silently into Taxes
           & Fees above — both are already included in the totals, so these
           two rows are informational only and don't add to the total. --}}
      {{-- Hotels add our own management fee (+ GST) to TripJack's. The
           offline invoice (pdf/offline-invoice) prints the same two rows. --}}
      @php
        $invMf = (float) $booking->tripjack_mf + (float) $booking->management_fee;
        $invMft = (float) $booking->tripjack_mft + (float) $booking->management_fee_gst;
      @endphp
      @if($invMf > 0)
      <tr>
        <td>Management Fee <span style="color:#999; font-weight:normal;">(incl. above)</span></td>
        <td class="right">{{ $booking->currency }} {{ number_format($invMf, 2) }}</td>
      </tr>
      @endif
      @if($invMft > 0)
      <tr>
        <td>Management Fee Tax <span style="color:#999; font-weight:normal;">(incl. above)</span></td>
        <td class="right">{{ $booking->currency }} {{ number_format($invMft, 2) }}</td>
      </tr>
      @endif
      <tr class="gross">
        <td>{{ $totals['extras'] ? 'Booking Amount' : 'Gross Amount' }}</td>
        <td class="right">{{ $booking->currency }} {{ number_format($booking->total_amount, 2) }}</td>
      </tr>
      @foreach($totals['extras'] as $label => $amount)
      <tr>
        <td>{{ $label }}</td>
        <td class="right">{{ $booking->currency }} {{ number_format($amount, 2) }}</td>
      </tr>
      @endforeach
      @if($totals['extras'] || $totals['refunded'] > 0)
      <tr class="gross">
        <td>Total Paid</td>
        <td class="right">{{ $booking->currency }} {{ number_format($totals['paid'], 2) }}</td>
      </tr>
      @endif
      @if($totals['refunded'] > 0)
      <tr class="discount">
        <td>Refunded</td>
        <td class="right">&minus; {{ $booking->currency }} {{ number_format($totals['refunded'], 2) }}</td>
      </tr>
      @endif
      <tr class="total">
        <td>Net Amount Paid</td>
        <td class="right">{{ $booking->currency }} {{ number_format($totals['net'], 2) }}</td>
      </tr>
    </table>
  </div>
  @endif

  <div class="inv-terms-title">Terms &amp; Conditions</div>
  <ol class="inv-terms">
    @if($booking->vertical === 'package')
    <li>The balance must be paid {{ \App\Services\PackageBookingService::BALANCE_DUE_DAYS_BEFORE }} days before departure. If it is not paid before departure, the booking is cancelled and the booking amount is not refundable.</li>
    <li>Cancellations can be requested up to {{ \App\Services\PackageBookingService::CANCEL_DAYS_BEFORE }} days before departure; refunds are confirmed by TYT Luxe under its cancellation policy.</li>
    @elseif($isInsurance)
    <li>This policy is issued by the insurer named above through TYT Luxe's insurance partner, and cover is governed by the insurer's policy wording and certificate of insurance.</li>
    <li>TYT Luxe acts as a facilitator; claims are made directly with the insurer or its assistance partner using the details on the certificate.</li>
    @elseif($isCab)
    <li>This cab is provided through TYT Luxe's ground transport partners and is governed by the operator's waiting time, luggage and cancellation policies shown at booking.</li>
    <li>Extra stops, route changes, extra waiting or excess luggage may be charged separately by the operator.</li>
    @elseif($isFlight)
    <li>This booking is fulfilled through TYT Luxe's airline supply partners and is governed by the operating airline's fare rules, including its cancellation, change and baggage policies.</li>
    <li>TYT Luxe acts as a booking facilitator; the airline remains the carrier responsible for the flight, check-in and boarding.</li>
    @else
    <li>This booking is fulfilled through TYT Luxe's hotel supply partners and is governed by the respective property's cancellation and check-in policies.</li>
    <li>TYT Luxe acts as a booking facilitator; the hotel remains the principal service provider for stay-related services.</li>
    @endif
    <li>Refunds, where applicable, are processed to the original payment method and may take 5-7 business days to reflect.</li>
    <li>Any discrepancy in this invoice must be reported within 7 days of the invoice date.</li>
    <li>This is a computer-generated invoice and does not require a physical signature.</li>
  </ol>

  <div class="inv-footer">
    TYT Luxe &bull; {{ $company['email'] }} &bull; {{ $company['phone'] }} &bull; Booking Reference: {{ $booking->reference }}
  </div>

</body>
</html>
@endif
