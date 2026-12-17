@extends('layouts.frontend')

@section('meta_title', 'Reschedule Flight — ' . $booking->flight_route . ' | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@php
  $legs = $legs ?? [];
  $options = $options ?? null;
  $legIndex = $legIndex ?? null;
  $newDate = $newDate ?? null;
@endphp

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com" />
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
@pageStyle('pages/flight-reissue')
@endpush

@section('content')
<div class="rx-wrap">
  <p class="rx-eyebrow">Reschedule Flight</p>
  <h1 class="rx-title">Change Your Travel Date</h1>
  <p class="rx-sub">{{ $booking->flight_route }} &middot; Booking {{ $booking->reference }} — you can reschedule this booking once. Any fare difference plus the airline's reschedule fee will apply.</p>

  @if(session('booking_error') || ($searchError ?? null))
  <div class="rx-error">⚠️ {{ session('booking_error') ?? $searchError }}</div>
  @endif

  <div class="rx-card">
    <form method="POST" action="{{ route('flights.reissue.search', $booking->reference) }}">
      @csrf
      <div class="rx-field">
        <label>Which flight?</label>
        <select name="leg_index" required>
          @foreach($legs as $i => $leg)
            <option value="{{ $i }}" {{ (int) $legIndex === $i ? 'selected' : '' }}>{{ $leg['src'] }} → {{ $leg['dest'] }} (currently {{ \Carbon\Carbon::parse($leg['departureDate'])->format('d M Y') }})</option>
          @endforeach
        </select>
      </div>
      <div class="rx-field">
        <label>New Travel Date</label>
        <input type="date" name="new_date" value="{{ $newDate }}" min="{{ now()->addDay()->toDateString() }}" required>
      </div>
      <button type="submit" class="rx-btn">Find New Flights</button>
    </form>
  </div>

  @if(is_array($options))
    @if(empty($options))
      <p class="rx-note">No flights found for this date. Try a different date.</p>
    @else
      <form method="POST" action="{{ route('flights.reissue.review', $booking->reference) }}" id="rxReviewForm">
        @csrf
        <input type="hidden" name="leg_index" value="{{ $legIndex }}">
        @foreach($options as $option)
          @php
            $dep = \Carbon\Carbon::parse($option['depTime']);
            $arr = \Carbon\Carbon::parse($option['arrTime']);
            $dayDiff = $dep->copy()->startOfDay()->diffInDays($arr->copy()->startOfDay());
            $stops = $option['stops'] ?? 0;
            $bd = $option['breakdown'] ?? null;
            $money = fn ($v) => '₹'.\App\Support\FlightMoney::format($v);
            // What the guest actually pays (or gets back): TripJack's amount +
            // our service charge + GST + payment charges.
            $guest = \App\Services\FlightPricingService::reschedule((float) $option['amountPayable']);
          @endphp
          <label class="rx-option">
            <div class="rx-option-top">
              <input type="radio" name="price_id" value="{{ $option['id'] }}" required>
              <img class="rx-option-logo" src="https://images.kiwi.com/airlines/64/{{ $option['airlineCode'] }}.png" alt="" loading="lazy" onerror="this.style.visibility='hidden'">
              <div class="rx-option-main">
                <div class="rx-option-airline">{{ $option['airlineName'] ?? '' ?: $option['airlineCode'] }}</div>
                <div class="rx-option-sub">{{ $option['flightNos'] ?? ($option['airlineCode'].' '.($option['flightNo'] ?? '')) }}</div>
              </div>
              @if($guest['total'] < 0)
                <div class="rx-option-price" style="color:#4ade80;">₹{{ number_format(abs($guest['total'])) }}<small>back to you</small></div>
              @else
                <div class="rx-option-price">₹{{ number_format($guest['total']) }}<small>to pay</small></div>
              @endif
            </div>
            <div class="rx-option-times">
              <span>{{ $dep->format('H:i') }} <small>{{ $option['from'] ?? '' }}</small></span>
              <span class="rx-option-path">
                @if(! empty($option['duration'])){{ intdiv($option['duration'], 60) }}h {{ $option['duration'] % 60 }}m · @endif
                {{ $stops === 0 ? 'Non-stop' : $stops.' stop'.($stops > 1 ? 's' : '').(! empty($option['via']) ? ' via '.$option['via'] : '') }}
              </span>
              <span>{{ $arr->format('H:i') }}@if($dayDiff > 0)<sup>+{{ $dayDiff }}</sup>@endif <small>{{ $option['to'] ?? '' }}</small></span>
            </div>
            <div class="rx-option-sub" style="margin-left:31px;">{{ $dep->format('D, j M Y') }}</div>
            @if($bd)
              <details class="rx-breakdown">
                <summary>Price breakdown</summary>
                <div class="rx-breakdown-rows">
                  <div class="rx-breakdown-row"><span>Fare &amp; tax difference</span><span>{{ $money($bd['fareDifference']) }}</span></div>
                  @if($bd['airlineFee'] > 0)<div class="rx-breakdown-row"><span>Airline reschedule fee</span><span>{{ $money($bd['airlineFee']) }}</span></div>@endif
                  @if($bd['serviceFee'] > 0)<div class="rx-breakdown-row"><span>Supplier reschedule fee</span><span>{{ $money($bd['serviceFee']) }}</span></div>@endif
                  @if($bd['ancillaryRefund'] > 0)<div class="rx-breakdown-row credit"><span>Refund for earlier seats/meals/baggage</span><span>− {{ $money($bd['ancillaryRefund']) }}</span></div>@endif
                  <div class="rx-breakdown-row"><span>TYT Luxe service charge</span><span>{{ $money($guest['service_fee']) }}</span></div>
                  <div class="rx-breakdown-row"><span>GST on service charge (18%)</span><span>{{ $money($guest['gst']) }}</span></div>
                  @if($guest['gateway'] > 0)<div class="rx-breakdown-row"><span>Online payment charges</span><span>{{ $money($guest['gateway']) }}</span></div>@endif
                  @if($guest['total'] < 0)
                    <div class="rx-breakdown-row total credit"><span>Refunded to you (all travellers)</span><span>{{ $money(abs($guest['total'])) }}</span></div>
                  @else
                    <div class="rx-breakdown-row total"><span>Total to pay (all travellers)</span><span>{{ $money($guest['total']) }}</span></div>
                  @endif
                </div>
              </details>
            @endif
          </label>
        @endforeach
        <p class="rx-note">Prices cover all travellers on this booking. The fare is re-confirmed with the airline when you continue, and the payment page shows the exact amount before you pay. A ₹{{ number_format(\App\Services\FlightPricingService::RESCHEDULE_SERVICE_FEE) }} service charge (+ GST) applies to each reschedule. If the new flight is cheaper than all the charges, there's nothing to pay and the difference is refunded to your original payment method (5–7 business days).</p>
        <button type="submit" class="rx-btn">Continue</button>
      </form>
    @endif
  @endif
</div>
@endsection
