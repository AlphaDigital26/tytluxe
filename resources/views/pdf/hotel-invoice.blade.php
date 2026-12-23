{{-- Online hotel booking invoice, in the same layout as the offline invoice
     (pdf/offline-invoice): meta top-right on black, INVOICE title, issuer
     left / guest right, one row per room, city + dates strip, then payment
     box + Gross / Net Amount. Included by pdf/invoice for hotels.
     dompdf has no flexbox: every side-by-side block is a <table>. --}}
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Invoice {{ $booking->invoiceNumber() }}</title>
<style>
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 10.5px; color: #333; padding: 20px 24px; }
  .sheet { background: #fff; border: 1px solid #e5d9b8; }
  .pad { padding: 14px 16px; }
  table { border-collapse: collapse; width: 100%; }

  .top td { vertical-align: middle; }
  .logo { height: 78px; }
  .meta { text-align: right; font-size: 11.5px; color: #e8c96b; line-height: 1.8; }
  .meta span { color: #fff; }
  .goldbar { height: 4px; background: #c9a84c; }

  .title { text-align: center; font-size: 16px; font-weight: bold; color: #b8944a; padding: 4px 0 8px; letter-spacing: 3px; }
  .parties td { vertical-align: top; font-size: 10.5px; line-height: 1.55; color: #555; }
  .parties .name { font-size: 14px; font-weight: bold; color: #171717; margin-bottom: 2px; }
  .parties .label { color: #b8944a; }

  .grid { background: #fff; margin-top: 14px; }
  .grid th { background: #171717; text-align: left; font-size: 10px; color: #e8c96b; padding: 8px 8px; border: 1px solid #171717; }
  .grid td { padding: 7px 8px; border: 1px solid #e5d9b8; vertical-align: middle; font-size: 10.5px; color: #444; }
  .grid tr.alt td { background: #fcf8ee; }
  .grid .num { white-space: nowrap; }

  .strip { background: #f6edd4; border: 1px solid #e5d9b8; border-top: none; }
  .strip td { padding: 9px 10px; font-size: 11px; color: #555; }
  .strip strong { color: #8a6d2f; }

  .bottom { margin-top: 16px; }
  .bottom > tbody > tr > td { vertical-align: top; }
  .price td { padding: 6px 0; font-size: 11.5px; color: #555; border-bottom: 1px solid #f0e8d2; }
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
  .terms li { margin-bottom: 2px; }
  .foot { text-align: center; font-size: 9.5px; color: #999; padding-top: 10px; }
</style>
</head>
<body>
  @php
    $logoPath = public_path('assets/images/tyt-logo.png');
    $logoSrc = file_exists($logoPath) ? 'data:image/png;base64,'.base64_encode(file_get_contents($logoPath)) : null;
    $n = fn ($v) => number_format((float) $v, 2);
    $cur = $booking->currency ?: 'INR';
    $date = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d-m-Y') : '—';
    $totals = $booking->invoiceTotals();
    $hotel = $booking->hotel;
    $nights = ($booking->check_in && $booking->check_out)
        ? max(1, (int) \Illuminate\Support\Carbon::parse($booking->check_in)->diffInDays(\Illuminate\Support\Carbon::parse($booking->check_out))) : 1;

    // One row per room, with the guests TripJack booked into it; older
    // bookings without that fall back to one room with every guest.
    $plural = fn ($c, $one, $many) => $c ? $c.' '.($c === 1 ? $one : $many) : null;
    $rooms = collect($booking->tripjack_room_traveller_payload ?? [])->map(function ($room) use ($plural) {
        $pax = collect($room['travellerInfo'] ?? []);

        return [
            'guests' => collect([
                $plural($pax->where('pt', 'ADULT')->count(), 'Adult', 'Adults'),
                $plural($pax->where('pt', 'CHILD')->count(), 'Child', 'Children'),
            ])->filter()->implode(', '),
            'pax' => $pax->map(fn ($t) => trim(($t['fN'] ?? '').' '.($t['lN'] ?? '')))->filter()->implode(', '),
        ];
    })->values();
    if ($rooms->isEmpty()) {
        $rooms = collect([[
            'guests' => collect([$plural((int) $booking->pax_adults, 'Adult', 'Adults'), $plural((int) $booking->pax_children, 'Child', 'Children')])->filter()->implode(', '),
            'pax' => $booking->travelers->pluck('full_name')->filter()->implode(', ') ?: $booking->lead_guest_name,
        ]]);
    }
    // Room charges and taxes split evenly across rooms (the last takes the paise), as offline.
    // Room Charges = TripJack's total incl. its management fee (Booking::hotelPriceLines).
    $lines = $booking->hotelPriceLines();
    $count = $rooms->count();
    $rateEach = floor($lines['room'] / $count * 100) / 100;
    $taxEach = floor($lines['taxes'] / $count * 100) / 100;
    $rooms = $rooms->map(fn ($r, $i) => $r + [
        'rate' => $i === $count - 1 ? $lines['room'] - $rateEach * ($count - 1) : $rateEach,
        'tax' => $i === $count - 1 ? $lines['taxes'] - $taxEach * ($count - 1) : $taxEach,
    ]);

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

    // TripJack's management fee (and ours, on older bookings) are shown as
    // "incl. above" lines only — already inside Taxes & Fees.
    $invMf = (float) $booking->tripjack_mf + (float) $booking->management_fee;
    $invMft = (float) $booking->tripjack_mft + (float) $booking->management_fee_gst;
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
            Confirmation No. - <span>{{ $booking->hotel_confirmation_number ?: '—' }}</span><br>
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
              Traveller: {{ $booking->lead_guest_name }}<br>
              <span class="label">GST Number:</span> {{ $guestGst['number'] }}<br>
            @else
              <div class="name">{{ $booking->lead_guest_name }}</div>
            @endif
            @if($booking->guest_email)<span class="label">Email:</span> {{ $booking->guest_email }}<br>@endif
            @if($booking->guest_phone)<span class="label">Phone:</span> {{ $booking->guest_phone }}@endif
          </td>
        </tr>
      </table>

      <table class="grid">
        <thead><tr><th>Hotel Name</th><th>Room Type</th><th>Guests</th><th>PAX Name</th><th>Nights</th><th>Rate</th><th>Taxes &amp; Fees</th></tr></thead>
        <tbody>
          @foreach($rooms as $k => $room)
            <tr class="{{ $k % 2 ? 'alt' : '' }}">
              <td style="width:15%;">{{ $hotel?->title ?? '—' }}</td>
              <td style="width:14%;"><strong>Room {{ $k + 1 }}</strong><br>{{ $booking->room_name ?? $booking->roomType?->name ?? '—' }}@if($booking->meal_basis)<br>{{ $booking->meal_basis }}@endif</td>
              <td class="num">{!! str_replace(', ', '<br>', e($room['guests'] ?: '—')) !!}</td>
              <td>{{ $room['pax'] ?: '—' }}</td>
              <td class="num">{{ $nights }}</td>
              <td class="num">{{ $n($room['rate']) }}</td>
              <td class="num">{{ $n($room['tax']) }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
      <table class="strip">
        <tr>
          <td><strong>City :</strong>{{ $hotel?->destination?->name ?? '' }}</td>
          <td style="text-align:center;"><strong>CheckIn :</strong> {{ $date($booking->check_in) }}</td>
          <td style="text-align:right;"><strong>Check Out :</strong> {{ $date($booking->check_out) }}</td>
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
              <tr><td>Room Charges</td><td class="r">{{ $cur }} {{ $n($lines['room']) }}</td></tr>
              <tr><td>Taxes &amp; Fees</td><td class="r">{{ $cur }} {{ $n($lines['taxes']) }}</td></tr>
              @if($invMf > 0)
                <tr><td>Management Fee <span style="color:#999; font-weight:normal;">(incl. above)</span></td><td class="r">{{ $cur }} {{ $n($invMf) }}</td></tr>
              @endif
              @if($invMft > 0)
                <tr><td>Management Fee Tax <span style="color:#999; font-weight:normal;">(incl. above)</span></td><td class="r">{{ $cur }} {{ $n($invMft) }}</td></tr>
              @endif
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
        <li>{{ $company['name'] }} acts strictly as an intermediary and shall not be deemed a principal service provider for the hotel stay.</li>
        <li>All bookings and services are governed by the respective hotel's terms, including its cancellation, check-in and check-out policies.</li>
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
