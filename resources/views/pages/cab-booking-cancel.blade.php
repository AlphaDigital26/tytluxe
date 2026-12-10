@extends('layouts.frontend')

@section('meta_title', 'Cancel Cab Booking '.$booking->reference.' | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@php $d = $booking->cab_details ?? []; @endphp

@push('styles')
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&family=Jost:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
@pageStyle('pages/cab-booking-cancel')
@endpush

@section('content')
<div class="cc-wrap">
  <div class="cc-card">
    <p class="cc-eyebrow">Cancel booking</p>
    <h1 class="cc-title">Cancel your cab?</h1>
    <p class="cc-sub">{{ $d['option']['label'] ?? 'Cab' }} · {{ $booking->flight_route }}<br>Pickup {{ $booking->cab_pickup_at?->format('D, j M Y, g:i A') }} · Booking ID {{ $booking->reference }}</p>

    <div class="cc-line"><span>You paid</span><span>&#8377;{{ number_format((float) $booking->total_amount, 2) }}</span></div>
    @if($quote)
      <div class="cc-line total"><span>Refund if you cancel now</span><span>&#8377;{{ number_format($quote['refund'], 2) }}</span></div>
      @if($quote['description'])<div class="cc-policy">{{ $quote['description'] }}</div>@endif
      @if($quote['refund'] > 0)
        <p class="cc-sub" style="margin:0;">The online payment charge (&#8377;{{ number_format((float) $booking->razorpay_recovery, 2) }}) can't be refunded. The refund goes back to your original payment method in 5–7 business days.</p>
      @endif
    @else
      <div class="cc-warn">We couldn't fetch the refund amount right now. If you cancel, the refund follows the cab's cancellation policy shown when you booked.</div>
    @endif

    <form method="POST" action="{{ route('hotel.booking.cancel', $booking->reference) }}" id="cabCancelForm">
      @csrf
      <label class="cc-check"><input type="checkbox" name="confirm" value="1" required> <span>Yes, cancel this cab. I understand this can't be undone.</span></label>
      @error('confirm')<p class="cc-error">{{ $message }}</p>@enderror
      <button type="submit" class="cc-btn">Cancel Cab</button>
    </form>
    <a href="{{ route('hotel.booking.confirmation', $booking->reference) }}" class="cc-back">Keep my booking</a>
  </div>
</div>
@endsection

@push('scripts')
<script>
  document.getElementById('cabCancelForm').addEventListener('submit', function () {
    var b = this.querySelector('.cc-btn');
    setTimeout(function () { b.disabled = true; b.textContent = 'Cancelling…'; }, 0);
  });
</script>
@endpush
