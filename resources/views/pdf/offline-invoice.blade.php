{{-- Offline (team-booked) hotel/flight invoice, in the supplier-invoice layout:
     meta top-right, INVOICE title, issuer left / customer right, one row per
     room (hotels), city + dates strip, then Gross / Net Amount.
     dompdf has no flexbox: every side-by-side block is a <table>. --}}
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Invoice {{ $invoice->number }}</title>
<style>
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 10.5px; color: #333; padding: 28px 30px; }
  .sheet { background: #fff; border: 1px solid #e5d9b8; }
  .pad { padding: 14px 16px; }
  table { border-collapse: collapse; width: 100%; }

  /* Brand colours: black + gold, as on the website. */
  .top { background: #171717; }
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
  .grid th { background: #171717; text-align: left; font-size: 10px; color: #e8c96b; padding: 8px 8px; border: 1px solid #171717; }
  .grid td { padding: 9px 8px; border: 1px solid #e5d9b8; vertical-align: middle; font-size: 10.5px; color: #444; }
  .grid tr.alt td { background: #fcf8ee; }
  .grid .num { white-space: nowrap; }

  .strip { background: #f6edd4; border: 1px solid #e5d9b8; border-top: none; }
  .strip td { padding: 9px 10px; font-size: 11px; color: #555; }
  .strip strong { color: #8a6d2f; }

  .bottom { margin-top: 16px; }
  .bottom > tbody > tr > td { vertical-align: top; }
  .price td { padding: 7px 0; font-size: 11.5px; color: #555; border-bottom: 1px solid #f0e8d2; }
  .price td.r { text-align: right; color: #1a1a1a; }
  .price .incl { color: #aaa; font-size: 10px; }
  .price tr.disc td.r { color: #2e8b57; }
  .price tr.gross td { font-weight: bold; color: #171717; border-top: 1.5px solid #171717; border-bottom: none; padding-top: 10px; }
  .netbox { margin-top: 8px; }
  .netbox td { background: #171717; color: #fff; font-weight: bold; font-size: 13.5px; padding: 12px 14px; }
  .netbox td.r { text-align: right; color: #e8c96b; border-left: 1px solid #333; }
  .paybox { background: #fcf8ee; border: 1px solid #e5d9b8; border-left: 3px solid #c9a84c; padding: 10px 12px; font-size: 10.5px; color: #555; line-height: 1.6; }
  .paybox strong { color: #8a6d2f; }

  .note { font-size: 10px; color: #555; margin-top: 10px; }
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
    $d = $invoice->details ?? [];
    $isFlight = $invoice->type === 'flight';
    $n = fn ($v) => number_format((float) $v, 2);
    $date = fn ($v, $f = 'd-m-Y') => $v ? \Illuminate\Support\Carbon::parse($v)->format($f) : '—';
    $travellers = collect($invoice->travellers ?? [])->filter(fn ($t) => filled($t['name'] ?? null))->values();
    $paxName = fn ($t) => trim(($t['kind'] ?? 'Adult') === 'Adult' ? $t['name'] : $t['name'].' ('.$t['kind'].')');

    // Hotels: one line per room, guests grouped by their room number; the
    // base price and taxes split evenly across rooms (last room takes the paise).
    $rows = [];
    if (! $isFlight) {
        $nights = (! empty($d['check_in']) && ! empty($d['check_out']))
            ? max(1, (int) \Illuminate\Support\Carbon::parse($d['check_in'])->diffInDays(\Illuminate\Support\Carbon::parse($d['check_out']))) : 1;
        $rooms = max(1, (int) ($d['rooms'] ?? 1), (int) $travellers->max(fn ($t) => (int) ($t['room'] ?? 1)));
        $rate = floor($invoice->chargesLine() / $rooms * 100) / 100;
        $tax = floor($invoice->taxesLine() / $rooms * 100) / 100;
        for ($i = 1; $i <= $rooms; $i++) {
            $last = $i === $rooms;
            $inRoom = $travellers->filter(fn ($t) => max(1, (int) ($t['room'] ?? 1)) === $i);
            $count = fn ($kind, $one, $many) => ($c = $inRoom->filter(fn ($t) => ($t['kind'] ?? 'Adult') === $kind)->count()) ? $c.' '.($c === 1 ? $one : $many) : null;
            $rows[] = [
                'guests' => collect([$count('Adult', 'Adult', 'Adults'), $count('Child', 'Child', 'Children'), $count('Infant', 'Infant', 'Infants')])->filter()->implode(', '),
                'pax' => $travellers->filter(fn ($t) => max(1, (int) ($t['room'] ?? 1)) === $i)->map($paxName)->implode(', '),
                'rate' => $last ? $invoice->chargesLine() - $rate * ($rooms - 1) : $rate,
                'tax' => $last ? $invoice->taxesLine() - $tax * ($rooms - 1) : $tax,
            ];
        }
    }
    $gross = $invoice->chargesLine() + $invoice->taxesLine();
    $status = match (true) {
        $invoice->isCancelled() => 'Cancelled',
        $invoice->payment_status === 'paid' => 'Paid',
        $invoice->payment_status === 'partly_paid' => 'Partly paid',
        default => 'Payment due',
    };
  @endphp

  @if($invoice->isCancelled())
    <div style="position: fixed; top: 38%; left: 0; right: 0; text-align: center; font-size: 80px; font-weight: bold; color: rgba(184,59,59,0.12); letter-spacing: 8px;">CANCELLED</div>
  @endif

  <div class="sheet">
    <div class="pad" style="background:#171717;">
      <table class="top">
        <tr>
          <td>@if($logoSrc)<img src="{{ $logoSrc }}" class="logo" alt="Take Your Trip">@endif</td>
          <td class="meta">
            Invoice No. - <span>{{ $invoice->number }}</span><br>
            Invoice Date - <span>{{ $invoice->invoice_date->format('M d, Y') }}</span><br>
            @if($isFlight)
              PNR - <span>{{ ! empty($d['pnr']) ? strtoupper($d['pnr']) : '' }}</span><br>
            @else
              Confirmation No. - <span>{{ $d['confirmation_no'] ?? '' }}</span><br>
            @endif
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
            <div class="name">{{ $invoice->company_name ?: $invoice->customer_name }}</div>
            @if($invoice->company_name)<span class="label">Contact:</span> {{ $invoice->customer_name }}<br>@endif
            @if($invoice->customer_address){!! nl2br(e($invoice->customer_address)) !!}<br>@endif
            @if($invoice->company_gstin)<span class="label">GST Number:</span> {{ $invoice->company_gstin }}<br>@endif
            @if($invoice->customer_email)<span class="label">Email:</span> {{ $invoice->customer_email }}<br>@endif
            @if($invoice->customer_phone)<span class="label">Phone:</span> {{ $invoice->customer_phone }}@endif
          </td>
        </tr>
      </table>

      @if($isFlight)
        @php
          // One row per passenger, as on the supplier's ticket invoice. Fare
          // and taxes split evenly across passengers (last one takes the paise).
          $pax = $travellers->isEmpty() ? collect([['name' => '—', 'kind' => 'Adult']]) : $travellers;
          $cnt = $pax->count();
          $code = fn ($place) => preg_match('/\(([A-Z]{3})\)/i', (string) $place, $mm) ? strtoupper($mm[1]) : trim((string) $place);
          $sector = $code($d['from'] ?? '').'-'.$code($d['to'] ?? '').(($d['trip_type'] ?? '') === 'return' ? '-'.$code($d['from'] ?? '') : '');
          $fareEach = floor($invoice->chargesLine() / $cnt * 100) / 100;
          $taxEach = floor($invoice->taxesLine() / $cnt * 100) / 100;
          $kindCode = ['Adult' => 'A', 'Child' => 'C', 'Infant' => 'I'];
          $travel = ! empty($d['departure_date']) ? \Illuminate\Support\Carbon::parse($d['departure_date'])->format('M d, D') : '—';
        @endphp
        <table class="grid">
          <thead><tr><th>S No.</th><th>Ticket No.</th><th>PNR No.</th><th>Sectors</th><th>Flight</th><th>PAX Name</th><th>Travel Date</th><th>Base Fare</th><th>Taxes &amp; Fees</th><th>Total</th></tr></thead>
          <tbody>
            @foreach($pax->values() as $i => $t)
              @php
                $last = $i === $cnt - 1;
                $fare = $last ? $invoice->chargesLine() - $fareEach * ($cnt - 1) : $fareEach;
                $tax = $last ? $invoice->taxesLine() - $taxEach * ($cnt - 1) : $taxEach;
              @endphp
              <tr class="{{ $i % 2 ? 'alt' : '' }}">
                <td>{{ $i + 1 }}</td>
                <td>{{ $t['ticket_no'] ?? '—' }}</td>
                <td>{{ ! empty($d['pnr']) ? strtoupper($d['pnr']) : '—' }}</td>
                <td>{{ $sector }}</td>
                <td>{{ $d['flight_numbers'] ?? '—' }}</td>
                <td>{{ strtoupper($t['name']) }} ({{ $kindCode[$t['kind'] ?? 'Adult'] ?? 'A' }})</td>
                <td>{{ $travel }}</td>
                <td class="num">{{ $n($fare) }}</td>
                <td class="num">{{ $n($tax) }}</td>
                <td class="num">{{ $n($fare + $tax) }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
        <table class="strip">
          <tr>
            <td><strong>Route :</strong> {{ $d['from'] ?? '' }} &rarr; {{ $d['to'] ?? '' }}@if(($d['trip_type'] ?? '') === 'return') (Round trip)@elseif(($d['trip_type'] ?? '') === 'multicity') (Multi-city)@endif</td>
            <td><strong>Airline :</strong> {{ $d['airline'] ?? '—' }}@if(!empty($d['cabin'])) ({{ $d['cabin'] }})@endif</td>
            <td><strong>Departure :</strong> {{ $date($d['departure_date'] ?? null) }}</td>
            @if(!empty($d['return_date']))<td><strong>Return :</strong> {{ $date($d['return_date']) }}</td>@endif
          </tr>
        </table>
      @else
        <table class="grid">
          <thead><tr><th>Hotel Name</th><th>Room Type</th><th>Guests</th><th>PAX Name</th><th>Nights</th><th>Rate</th><th>Taxes &amp; Fees</th></tr></thead>
          <tbody>
            @foreach($rows as $k => $row)
              <tr class="{{ $k % 2 ? 'alt' : '' }}">
                <td style="width:15%;">{{ $d['hotel_name'] ?? '' }}</td>
                <td style="width:14%;"><strong>Room {{ $k + 1 }}</strong><br>{{ $d['room_type'] ?? '—' }}@if(!empty($d['meal_plan']))<br>{{ $d['meal_plan'] }}@endif</td>
                <td class="num">{!! str_replace(', ', '<br>', e($row['guests'] ?: '—')) !!}</td>
                <td>{{ $row['pax'] ?: '—' }}</td>
                <td class="num">{{ $nights }}</td>
                <td class="num">{{ $n($row['rate']) }}</td>
                <td class="num">{{ $n($row['tax']) }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
        <table class="strip">
          <tr>
            <td><strong>City :</strong>{{ $d['city'] ?? '' }}</td>
            <td style="text-align:center;"><strong>CheckIn :</strong> {{ $date($d['check_in'] ?? null) }}</td>
            <td style="text-align:right;"><strong>Check Out :</strong> {{ $date($d['check_out'] ?? null) }}</td>
          </tr>
        </table>
      @endif

      <table class="bottom">
        <tr>
          <td style="width:46%; padding-right:24px;">
            <div class="paybox">
              <strong>Payment status:</strong> {{ $status }}<br>
              @if($invoice->payment_status !== 'unpaid' && $invoice->payment_mode)
                <strong>Paid by:</strong> {{ \App\Models\OfflineInvoice::PAYMENT_MODES[$invoice->payment_mode] ?? $invoice->payment_mode }}@if($invoice->payment_date) on {{ $invoice->payment_date->format('d M Y') }}@endif<br>
                @if($invoice->payment_reference)<strong>Reference:</strong> {{ $invoice->payment_reference }}@endif
              @endif
            </div>
          </td>
          <td style="width:54%;">
            <table class="price">
              <tr><td>{{ $isFlight ? 'Air Fare' : 'Room Charges' }}</td><td class="r">INR {{ $n($invoice->chargesLine()) }}</td></tr>
              <tr><td>Taxes &amp; Fees</td><td class="r">INR {{ $n($invoice->taxesLine()) }}</td></tr>
              {{-- Same two rows as the website's hotel invoice (pdf/invoice).
                   The team types both amounts; they are "incl. above" only
                   and never change the total. --}}
              @if((float) $invoice->management_fee_line > 0)
                <tr><td>Management Fee <span style="color:#999; font-weight:normal;">(incl. above)</span></td><td class="r">INR {{ $n($invoice->management_fee_line) }}</td></tr>
              @endif
              @if((float) $invoice->management_fee_tax_line > 0)
                <tr><td>Management Fee Tax <span style="color:#999; font-weight:normal;">(incl. above)</span></td><td class="r">INR {{ $n($invoice->management_fee_tax_line) }}</td></tr>
              @endif
              @if((float) $invoice->discount > 0)
                <tr class="disc"><td>Discount</td><td class="r">&minus; INR {{ $n($invoice->discount) }}</td></tr>
              @endif
              <tr class="gross"><td>Gross Amount</td><td class="r">INR {{ $n($invoice->total) }}</td></tr>
            </table>
            <table class="netbox">
              @if($invoice->payment_status === 'paid')
                <tr><td>Net Amount Paid</td><td class="r">INR {{ $n($invoice->total) }}</td></tr>
              @else
                <tr><td>Amount Received</td><td class="r">INR {{ $n($invoice->amount_paid) }}</td></tr>
                <tr><td>Balance Due</td><td class="r">INR {{ $n($invoice->balanceDue()) }}</td></tr>
              @endif
            </table>
          </td>
        </tr>
      </table>

      @if($invoice->notes)
        <div class="note"><strong>Note:</strong> {{ $invoice->notes }}</div>
      @endif
      @if($invoice->isCancelled())
        <div class="note" style="color:#b83b3b;"><strong>This invoice was cancelled on {{ $invoice->cancelled_at->format('d M Y') }}.</strong>@if($invoice->cancel_reason) {{ $invoice->cancel_reason }}@endif</div>
      @endif
    </div>

    <div class="pad terms-wrap">
      <div class="terms-title">Terms &amp; Conditions :</div>
      <ol class="terms">
        <li>{{ $company['name'] }} acts strictly as an intermediary and shall not be deemed a principal service provider for {{ $isFlight ? 'the flight' : 'the hotel stay' }}.</li>
        <li>All bookings and services are governed by the respective {{ $isFlight ? 'airline\'s fare rules' : 'hotel\'s terms, including its cancellation, check-in and check-out policies' }}.</li>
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
