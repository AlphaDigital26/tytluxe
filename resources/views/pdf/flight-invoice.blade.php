{{-- Online flight booking invoice, in the same layout as the offline
     invoice (pdf/offline-invoice): meta top-right on black, INVOICE title,
     issuer left / guest right, one row per passenger, route strip, then
     payment box + Gross / Net Amount. Included by pdf/invoice for flights.
     dompdf has no flexbox: every side-by-side block is a <table>. --}}
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Invoice {{ $booking->invoiceNumber() }}</title>
<style>
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 10.5px; color: #333; padding: 28px 30px; }
  .sheet { background: #fff; border: 1px solid #e5d9b8; }
  .pad { padding: 14px 16px; }
  table { border-collapse: collapse; width: 100%; }

  .top td { vertical-align: middle; }
  .logo { height: 90px; }
  .meta { text-align: right; font-size: 11.5px; color: #e8c96b; line-height: 1.8; }
  .meta span { color: #fff; }
  .goldbar { height: 4px; background: #c9a84c; }

  .title { text-align: center; font-size: 16px; font-weight: bold; color: #b8944a; padding: 4px 0 8px; letter-spacing: 3px; }
  .parties td { vertical-align: top; font-size: 10.5px; line-height: 1.55; color: #555; }
  .parties .name { font-size: 14px; font-weight: bold; color: #171717; margin-bottom: 2px; }
  .parties .label { color: #b8944a; }

  .grid { background: #fff; margin-top: 14px; }
  .grid th { background: #171717; text-align: left; font-size: 9.5px; color: #e8c96b; padding: 8px 6px; border: 1px solid #171717; }
  .grid td { padding: 9px 6px; border: 1px solid #e5d9b8; vertical-align: middle; font-size: 10px; color: #444; }
  .grid tr.alt td { background: #fcf8ee; }
  .grid .num { white-space: nowrap; }
  /* Three more charge columns: a little smaller so the row still fits A4. */
  .grid.wide th { font-size: 8px; padding: 7px 4px; }
  .grid.wide td { font-size: 8.5px; padding: 8px 4px; }

  .strip { background: #f6edd4; border: 1px solid #e5d9b8; border-top: none; }
  .strip td { padding: 9px 10px; font-size: 11px; color: #555; }
  .strip strong { color: #8a6d2f; }

  .bottom { margin-top: 16px; }
  .bottom > tbody > tr > td { vertical-align: top; }
  .price td { padding: 7px 0; font-size: 11.5px; color: #555; border-bottom: 1px solid #f0e8d2; }
  .price td.r { text-align: right; color: #1a1a1a; }
  .price tr.disc td.r { color: #2e8b57; }
  .price tr.gross td { font-weight: bold; color: #171717; border-top: 1.5px solid #171717; border-bottom: none; padding-top: 10px; }
  .netbox { margin-top: 8px; }
  .netbox td { background: #171717; color: #fff; font-weight: bold; font-size: 13.5px; padding: 12px 14px; }
  .netbox td.r { text-align: right; color: #e8c96b; border-left: 1px solid #333; }
  .paybox { background: #fcf8ee; border: 1px solid #e5d9b8; border-left: 3px solid #c9a84c; padding: 10px 12px; font-size: 10.5px; color: #555; line-height: 1.6; }
  .paybox strong { color: #8a6d2f; }

  .terms-wrap { border-top: 3px solid #c9a84c; background: #faf7f0; }
  .terms-title { font-size: 13px; font-weight: bold; color: #8a6d2f; margin-bottom: 6px; }
  .terms { padding-left: 22px; font-size: 10px; color: #555; line-height: 1.5; }
  .terms li { margin-bottom: 4px; }
  .foot { text-align: center; font-size: 9.5px; color: #999; padding-top: 10px; }
</style>
</head>
<body>
  @php
    $logoPath = public_path('assets/images/tyt-logo.png');
    $logoSrc = file_exists($logoPath) ? 'data:image/png;base64,'.base64_encode(file_get_contents($logoPath)) : null;
    // No ".00" (flight prices are whole rupees); real paise are kept.
    $n = fn ($v) => \App\Support\FlightMoney::format($v);
    $cur = $booking->currency ?: 'INR';
    $totals = $booking->invoiceTotals();

    // Segments from Booking Details; bookings ticketed before those were
    // stored fall back to the searched legs (route + date only).
    $segments = collect($booking->flight_itinerary['segments'] ?? []);
    if ($segments->isEmpty()) {
        $segments = collect($booking->flight_legs ?? [])->map(fn ($l) => [
            'from' => $l['src'] ?? '', 'to' => $l['dest'] ?? '', 'departs' => $l['departureDate'] ?? null,
        ]);
    }
    $cities = $segments->flatMap(fn ($s) => [($s['from'] ?? '') => $s['fromCity'] ?? '', ($s['to'] ?? '') => $s['toCity'] ?? ''])->filter();
    $place = fn ($code) => ($cities[$code] ?? null) ? $cities[$code].' ('.$code.')' : $code;

    $pnrs = collect($booking->tripjack_flight_pnr ?? [])->filter()->unique()->values();
    $pnrText = $pnrs->implode(', ');
    $sectors = $segments->map(fn ($s) => ($s['from'] ?? '').'-'.($s['to'] ?? ''))->implode(', ') ?: $booking->flight_route;
    $flightNos = $segments->map(fn ($s) => trim(($s['airlineCode'] ?? '').' '.($s['flightNo'] ?? '')))->filter()->unique()->implode(', ');
    $travelDates = $segments->pluck('departs')->filter()->push($segments->isEmpty() ? $booking->flight_departure_date : null)->filter()
        ->map(fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('M d, D'))->unique()->implode(', ');
    $airlines = $segments->pluck('airline')->filter()->unique()->implode(', ');
    $cabin = ucwords(strtolower(str_replace('_', ' ', ($segments->first()['cabin'] ?? null) ?: ($booking->flight_cabin_class ?: 'Economy'))));

    // Route: the first searched leg (onward), else the first and last segment.
    $legs = collect($booking->flight_legs ?? []);
    $journey = strtoupper((string) $booking->flight_journey_type);
    $routeFrom = $legs->first()['src'] ?? ($segments->first()['from'] ?? '');
    $routeTo = $journey === 'MULTI_CITY' ? ($legs->last()['dest'] ?? '') : ($legs->first()['dest'] ?? ($segments->last()['to'] ?? ''));
    $route = $routeFrom && $routeTo ? $place($routeFrom).' → '.$place($routeTo) : ($booking->flight_route ?? '—');
    $route .= ['RETURN' => ' (Round trip)', 'MULTI_CITY' => ' (Multi-city)'][$journey] ?? '';

    // One row per passenger. Base Fare is the airline's base fare; Taxes &
    // Fees is everything else on that passenger (airline taxes + our
    // charges), so each row adds up to what they paid (flightFareRows()).
    $paxFares = $booking->flight_segments_payload['paxFares'] ?? [];
    // Seats, meals and baggage picked while booking get their own Baggage /
    // Meal / Seat Charges columns, as on TripJack's invoice; fast forward
    // and the like stay in Taxes & Fees.
    $rows = collect($booking->flightFareRows())->map(function ($r) use ($paxFares) {
        $base = empty($r['addons']) ? min((float) $r['total'], (float) ($paxFares[strtoupper($r['type'])]['base'] ?? $r['base'])) : (float) $r['base'];
        $c = $r['charges'] ?? [];
        $extras = (float) ($c['baggage'] ?? 0) + (float) ($c['meal'] ?? 0) + (float) ($c['seat'] ?? 0);
        return $r + ['air' => round($base, 2), 'taxes' => round((float) $r['total'] - $base - $extras, 2),
            'baggage' => (float) ($c['baggage'] ?? 0), 'meal' => (float) ($c['meal'] ?? 0), 'seat' => (float) ($c['seat'] ?? 0)];
    });
    $chargeCols = $rows->contains(fn ($r) => isset($r['charges']));
    if ($rows->isEmpty()) {
        // Older bookings without the saved fare split: share the booking's
        // fare and fees evenly (the last passenger takes the paise).
        $pax = collect($booking->flightPassengers());
        $pax = $pax->isEmpty() ? collect([['name' => $booking->lead_guest_name, 'type' => 'Adult', 'tickets' => []]]) : $pax;
        $cnt = $pax->count();
        $airEach = floor((float) $booking->base_amount / $cnt * 100) / 100;
        $taxEach = floor((float) $booking->tax_amount / $cnt * 100) / 100;
        $rows = $pax->values()->map(function ($p, $i) use ($cnt, $airEach, $taxEach, $booking) {
            $last = $i === $cnt - 1;
            $air = $last ? round((float) $booking->base_amount - $airEach * ($cnt - 1), 2) : $airEach;
            $tax = $last ? round((float) $booking->tax_amount - $taxEach * ($cnt - 1), 2) : $taxEach;
            return $p + ['air' => $air, 'taxes' => $tax, 'total' => round($air + $tax, 2)];
        });
    }
    $airTotal = $rows->sum('air');
    $taxTotal = $rows->sum('taxes');
    $chargeTotals = $chargeCols ? array_filter([
        'Baggage Charges' => $rows->sum('baggage'),
        'Meal Charges' => $rows->sum('meal'),
        'Seat Charges' => $rows->sum('seat'),
    ], fn ($v) => $v > 0) : [];

    $cancelled = $booking->status === 'cancelled';
    $status = match (true) {
        $totals['paid'] <= 0 => 'Payment due',
        $totals['refunded'] >= $totals['paid'] => 'Refunded',
        $totals['refunded'] > 0 => 'Partly refunded',
        default => 'Paid',
    };
    $payment = $booking->payments()->whereIn('status', \App\Models\Booking::PAID_PAYMENT_STATUSES)->oldest()->first();
    $method = $payment?->isOffline() ? 'Paid to our team' : ([
        'upi' => 'UPI', 'card' => 'Card', 'netbanking' => 'Net banking', 'wallet' => 'Wallet', 'emi' => 'EMI', 'paylater' => 'Pay later',
    ][$payment?->raw_response['method'] ?? ''] ?? 'Online payment');
    $kindCode = ['Adult' => 'A', 'Child' => 'C', 'Infant' => 'I'];
  @endphp

  @if($cancelled)
    <div style="position: fixed; top: 38%; left: 0; right: 0; text-align: center; font-size: 80px; font-weight: bold; color: rgba(184,59,59,0.12); letter-spacing: 8px;">CANCELLED</div>
  @endif

  <div class="sheet">
    <div class="pad" style="background:#171717;">
      <table class="top">
        <tr>
          <td>@if($logoSrc)<img src="{{ $logoSrc }}" class="logo" alt="Take Your Trip">@endif</td>
          <td class="meta">
            Invoice No. - <span>{{ $booking->invoiceNumber() }}</span><br>
            Booking Ref. - <span>{{ $booking->reference }}</span><br>
            Invoice Date - <span>{{ $booking->created_at->format('M d, Y') }}</span><br>
            PNR - <span>{{ $pnrText ?: '—' }}</span><br>
            Payment - <span>{{ $status }}</span>
          </td>
        </tr>
      </table>
    </div>
    <div class="goldbar"></div>

    <div style="background:#fff;" class="pad">
      <div class="title">INVOICE</div>
      <table class="parties">
        <tr>
          <td style="width:44%;">
            <div class="name">Take Your Trip</div>
            {{ $company['address_line1'] }}<br>
            {{ $company['address_line2'] }}<br>
            <span class="label">GST Number:</span> {{ $company['gstin'] }}<br>
            <span class="label">Email:</span> {{ $company['email'] }}<br>
            <span class="label">Phone:</span> {{ $company['phone'] }}
          </td>
          <td style="width:12%;"></td>
          <td style="width:44%; text-align:right;">
            @if($guestGst = $booking->guestGst())
              <div class="name">{{ $guestGst['name'] ?: $booking->lead_guest_name }}</div>
              <span class="label">GST Number:</span> {{ $guestGst['number'] }}<br>
              <span class="label">Traveller:</span> {{ $booking->lead_guest_name }}<br>
            @else
              <div class="name">{{ $booking->lead_guest_name }}</div>
            @endif
            @if($booking->guest_email)<span class="label">Email:</span> {{ $booking->guest_email }}<br>@endif
            @if($booking->guest_phone)<span class="label">Phone:</span> {{ $booking->guest_phone }}@endif
          </td>
        </tr>
      </table>

      <table class="grid{{ $chargeCols ? ' wide' : '' }}">
        <thead><tr><th>S No.</th><th>Ticket No.</th><th>PNR No.</th><th>Sectors</th><th>Flight</th><th>PAX Name</th><th>Travel Date</th><th>Base Fare</th><th>Taxes &amp; Fees</th>@if($chargeCols)<th>Baggage Charges</th><th>Meal Charges</th><th>Seat Charges</th>@endif<th>Total</th></tr></thead>
        <tbody>
          @foreach($rows->values() as $i => $row)
            <tr class="{{ $i % 2 ? 'alt' : '' }}">
              @if(! empty($row['addons']))
                <td></td>
                <td colspan="6">{{ $row['name'] }}</td>
              @else
                <td>{{ $i + 1 }}</td>
                <td>{{ collect($row['tickets'] ?? [])->filter()->unique()->implode(', ') ?: '—' }}</td>
                <td>{{ $pnrText ?: '—' }}</td>
                <td>{{ $sectors ?: '—' }}</td>
                <td>{{ $flightNos ?: '—' }}</td>
                <td>{{ strtoupper($row['name']) }} ({{ $kindCode[$row['type']] ?? 'A' }})</td>
                <td>{{ $travelDates ?: '—' }}</td>
              @endif
              <td class="num">{{ $n($row['air']) }}</td>
              <td class="num">{{ $n($row['taxes']) }}</td>
              @if($chargeCols)
                <td class="num">{{ $n($row['baggage'] ?? 0) }}</td>
                <td class="num">{{ $n($row['meal'] ?? 0) }}</td>
                <td class="num">{{ $n($row['seat'] ?? 0) }}</td>
              @endif
              <td class="num">{{ $n($row['total']) }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
      <table class="strip">
        <tr>
          <td><strong>Route :</strong> {{ $route }}</td>
          <td><strong>Airline :</strong> {{ $airlines ?: '—' }} ({{ $cabin }})</td>
          <td><strong>Departure :</strong> {{ $booking->flight_departure_date ? \Illuminate\Support\Carbon::parse($booking->flight_departure_date)->format('d-m-Y') : '—' }}</td>
          @if($booking->flight_return_date)<td><strong>Return :</strong> {{ \Illuminate\Support\Carbon::parse($booking->flight_return_date)->format('d-m-Y') }}</td>@endif
        </tr>
      </table>

      <table class="bottom">
        <tr>
          <td style="width:46%; padding-right:24px;">
            <div class="paybox">
              <strong>Payment status:</strong> {{ $status }}<br>
              @if($payment)
                <strong>Paid by:</strong> {{ $method }} on {{ $payment->created_at->format('d M Y') }}<br>
              @endif
              @if($cancelled)
                <strong>Booking:</strong> Cancelled
              @endif
            </div>
          </td>
          <td style="width:54%;">
            <table class="price">
              <tr><td>Air Fare</td><td class="r">{{ $cur }} {{ $n($airTotal) }}</td></tr>
              <tr><td>Taxes &amp; Fees</td><td class="r">{{ $cur }} {{ $n($taxTotal) }}</td></tr>
              @foreach($chargeTotals as $label => $amount)
                <tr><td>{{ $label }}</td><td class="r">{{ $cur }} {{ $n($amount) }}</td></tr>
              @endforeach
              @if((float) $booking->discount_amount > 0)
                <tr class="disc"><td>Discount</td><td class="r">&minus; {{ $cur }} {{ $n($booking->discount_amount) }}</td></tr>
              @endif
              <tr class="gross"><td>Gross Amount</td><td class="r">{{ $cur }} {{ $n($booking->total_amount) }}</td></tr>
              @foreach($totals['extras'] as $label => $amount)
                <tr><td>{{ $label }}</td><td class="r">{{ $cur }} {{ $n($amount) }}</td></tr>
              @endforeach
              @if($totals['refunded'] > 0)
                <tr><td>Total Paid</td><td class="r">{{ $cur }} {{ $n($totals['paid']) }}</td></tr>
                <tr class="disc"><td>Refunded</td><td class="r">&minus; {{ $cur }} {{ $n($totals['refunded']) }}</td></tr>
              @endif
            </table>
            <table class="netbox">
              <tr><td>Net Amount Paid</td><td class="r">{{ $cur }} {{ $n($totals['net']) }}</td></tr>
            </table>
          </td>
        </tr>
      </table>
    </div>

    <div class="pad terms-wrap">
      <div class="terms-title">Terms &amp; Conditions :</div>
      <ol class="terms">
        <li>{{ $company['name'] }} acts strictly as an intermediary and shall not be deemed a principal service provider for the flight.</li>
        <li>All bookings and services are governed by the respective airline's fare rules.</li>
        <li>The Company shall not be liable for supplier acts, omissions, delays, schedule changes, overbooking or force majeure events.</li>
        <li>Refunds, if any, shall be processed only upon receipt of funds from the concerned supplier.</li>
        <li>Any discrepancy in this invoice must be reported within 7 days of the invoice date.</li>
        <li>This is a computer-generated invoice and does not require a physical signature.</li>
      </ol>
      <div class="foot">{{ $company['name'] }} &bull; {{ $company['email'] }} &bull; {{ $company['phone'] }}</div>
    </div>
  </div>
</body>
</html>
