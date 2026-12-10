@extends('layouts.frontend')

@section('meta_title', 'Cancel Booking ' . $booking->reference . ' | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com" />
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
@pageStyle('pages/package-booking-cancel')
@endpush

@section('content')
<div class="pk-wrap">
  <div class="pk-card">
    <h1 class="pk-title">Cancel this booking?</h1>
    <p class="pk-sub">{{ $booking->package->title }} · Booking no. {{ $booking->reference }}</p>

    @if($errors->any())
      <div class="pk-error" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="pk-row"><span>Travel dates</span><strong>{{ \Carbon\Carbon::parse($booking->check_in)->format('d M Y') }}{{ $booking->check_out ? ' – '.\Carbon\Carbon::parse($booking->check_out)->format('d M Y') : '' }}</strong></div>
    <div class="pk-row"><span>Travellers</span><strong>{{ $booking->packageTravellersLabel() }}</strong></div>
    <div class="pk-row"><span>Paid so far</span><strong>&#8377;{{ number_format($paid, 2) }}</strong></div>

    <div class="pk-policy">
      Your request goes to our team, who will confirm the cancellation and the refund under our
      <a href="{{ route('cancellation') }}" target="_blank" style="color:var(--gold);">cancellation policy</a>.
      Any refund is paid back to your original payment method. <strong>Your seats stay booked until our team confirms.</strong>
    </div>

    <form method="POST" action="{{ route('hotel.booking.cancel', $booking->reference) }}">
      @csrf
      <label class="pk-label" for="pkReason">Reason (optional)</label>
      <textarea class="pk-input" id="pkReason" name="reason" rows="3" maxlength="500">{{ old('reason') }}</textarea>
      <label class="pk-check">
        <input type="checkbox" name="confirm" value="1" required>
        <span>Yes, I want to cancel this booking.</span>
      </label>
      <button type="submit" class="pk-btn">Request Cancellation</button>
    </form>
    <a href="{{ route('hotel.booking.confirmation', $booking->reference) }}" class="pk-back">Keep my booking</a>
  </div>
</div>
@endsection
