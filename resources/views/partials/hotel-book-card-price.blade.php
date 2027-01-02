{{-- Booking card title and price. Rendered in the page, or fetched after it
     opens with the rooms (HotelController::hotelRooms). --}}
<div id="hdBookCardPrice">
      @php
        $cheapestLive = ($liveOptions ?? collect())->isNotEmpty()
          ? ($liveOptions ?? collect())->sortBy('pricing.customerPrice')->first()
          : null;
        $cheapestRoomName = $cheapestLive ? \App\Support\RoomLabel::forOption($cheapestLive) : 'Deluxe Room';
        $calcNights = max(1, \Illuminate\Support\Carbon::parse($checkIn)->diffInDays(\Illuminate\Support\Carbon::parse($checkOut)));
      @endphp

      @if(!empty($ratesDeferred))
      <h2 class="hd-bc-title">Best available room</h2>
      <div class="hd-bc-price-wrap hd-rates-loading" role="status">
        <span class="hd-rates-spinner" aria-hidden="true"></span>
        <span>Checking live prices for your dates…</span>
      </div>
      @else
      <h2 class="hd-bc-title">{{ $cheapestRoomName ?: ($hotel->name ?? 'Deluxe Room') }}</h2>
      <div class="hd-bc-badge">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
        Best price available
      </div>

      @if($cheapestLive)
        @php
          $totPrice = (float)($cheapestLive['pricing']['customerPrice'] ?? 0);
          $curr = $cheapestLive['pricing']['currency'] ?? 'INR';
          $perNightPrice = round($totPrice / $calcNights / max(1, (int)$roomCount));
        @endphp
        <div class="hd-bc-price-wrap">
          <div class="hd-bc-price-row">
            <span class="hd-bc-currency">{{ $curr }}</span>
            <span class="hd-bc-amount">{{ number_format($totPrice) }}</span>
          </div>
          <div class="hd-bc-total-sub">
            Total for {{ $roomCount }} room{{ $roomCount > 1 ? 's' : '' }}, {{ $adults }} adult{{ $adults > 1 ? 's' : '' }}
          </div>
          <div class="hd-bc-per-night">
            Approx. {{ $curr }} {{ number_format($perNightPrice) }} / night
          </div>
        </div>
      @elseif(!empty($pricingError))
        <div class="hd-bc-price-wrap">
          <div style="padding: 14px; background: rgba(201,168,76,0.07); border: 1px solid rgba(201,168,76,0.28); border-radius: 10px;">
            <p style="font-family:'Jost',sans-serif; font-size:12.5px; color:rgba(255,255,255,0.65); line-height:1.5; margin:0;">{{ $pricingError }}</p>
          </div>
        </div>
      @else
        <div class="hd-bc-price-wrap">
          <div class="hd-bc-price-row">
            <span class="hd-bc-amount" style="font-size:24px;">Price on Request</span>
          </div>
          <div class="hd-bc-total-sub">
            Contact us for best bespoke rates on your dates
          </div>
        </div>
      @endif
      @endif
</div>
