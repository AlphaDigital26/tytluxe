@extends('layouts.frontend')

@section('meta_title', 'Cancel Travel Insurance '.$booking->reference.' | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@php
  $d = $booking->insurance_details ?? [];
  $from = \Illuminate\Support\Carbon::parse($booking->check_in);
@endphp

@push('styles')
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&family=Jost:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
@pageStyle('pages/insurance-booking-cancel')
@endpush

@section('content')
<div class="cc-wrap">
  <div class="cc-card">
    <p class="cc-eyebrow">Cancel policy</p>
    <h1 class="cc-title">Cancel your travel insurance?</h1>
    <p class="cc-sub">{{ $d['option']['insurer'] ?? 'Travel insurance' }} · {{ $d['label'] ?? '' }}<br>Cover starts {{ $from->format('D, j M Y') }} · {{ $booking->pax_adults }} {{ $booking->pax_adults == 1 ? 'traveller' : 'travellers' }} · Booking ID {{ $booking->reference }}</p>

    <div class="cc-line"><span>You paid</span><span>&#8377;{{ number_format((float) $booking->total_amount, 2) }}</span></div>
    @if($quote)
      <div class="cc-line total"><span>Refund if you cancel now</span><span>&#8377;{{ number_format($quote['refund'], 2) }}</span></div>
      <div class="cc-policy">Cancelling ends the cover for every traveller on this policy.</div>
      @if($quote['refund'] > 0)
        <p class="cc-sub" style="margin:0;">The online payment charge (&#8377;{{ number_format((float) $booking->razorpay_recovery, 2) }}) can't be refunded. The refund goes back to your original payment method in 5–7 business days.</p>
      @endif
    @else
      <div class="cc-warn">We couldn't fetch the refund amount from the insurer right now. Please try again in a few minutes, or contact us.</div>
    @endif

    @if($quote)
      <form method="POST" action="{{ route('hotel.booking.cancel', $booking->reference) }}" id="insCancelForm">
        @csrf
        <label class="cc-check"><input type="checkbox" name="confirm" value="1" required> <span>Yes, cancel this policy. I understand this can't be undone.</span></label>
        @error('confirm')<p class="cc-error">{{ $message }}</p>@enderror
        <button type="submit" class="cc-btn">Cancel Policy</button>
      </form>
    @endif
    <a href="{{ route('hotel.booking.confirmation', $booking->reference) }}" class="cc-back">Keep my policy</a>
  </div>
</div>
@endsection

@push('scripts')
<script>
  var insCancelForm = document.getElementById('insCancelForm');
  if (insCancelForm) insCancelForm.addEventListener('submit', function () {
    var b = this.querySelector('.cc-btn');
    setTimeout(function () { b.disabled = true; b.textContent = 'Cancelling…'; }, 0);
  });
</script>
@endpush
