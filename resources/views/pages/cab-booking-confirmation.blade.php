@extends('layouts.frontend')

@section('meta_title', 'Cab Booking '.$booking->reference.' | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@php
  $d = $booking->cab_details ?? [];
  $o = $d['option'] ?? [];
  $live = $d['live'] ?? [];
  $type = \App\Services\CabBookingService::JOURNEY_TYPES[$d['journeyType'] ?? ''] ?? 'Cab';
  $cancelling = $booking->status === 'confirmed' && $booking->cancellation_requested_at !== null;
  $ride = strtoupper((string) ($live['rideStatus'] ?? ''));
  $completed = in_array($ride, ['COMPLETED', 'ENDED', 'FINISHED'], true);
  $onTrip = in_array($ride, ['STARTED', 'ONGOING', 'IN_PROGRESS', 'ARRIVED', 'DRIVER_ASSIGNED', 'ON_THE_WAY'], true);
  [$eyebrow, $title, $sub, $tone] = match (true) {
      $cancelling => ['Cancellation in progress', 'We\'re cancelling your cab', $booking->guestCancellationMessage(), 'gold'],
      $booking->status === 'confirmed' => ['Booking confirmed', 'Your cab is booked', 'Confirmation sent to '.$booking->guest_email.'. Your driver\'s details are shared before pickup.', 'green'],
      $booking->status === 'failed_needs_review' => ['Payment received', 'We\'re confirming your cab', 'Your payment went through and our team is confirming your cab with the operator. We\'ll email you shortly — there\'s no need to pay again.', 'gold'],
      $booking->status === 'refunded' => ['Not booked — refunded', 'We couldn\'t book this cab', 'The cab could not be confirmed after your payment, so we refunded you in full. It can take 5–7 business days to show in your account.', 'red'],
      $booking->status === 'cancelled' => ['Cancelled', 'This booking is cancelled', $booking->guestCancellationMessage(), 'red'],
      default => ['Awaiting payment', 'Complete your payment', 'Your cab isn\'t booked yet. Complete the payment to confirm it.', 'gold'],
  };
  $steps = [
      ['Paid', $booking->hasInvoice()],
      ['Confirmed', $booking->status === 'confirmed'],
      ['Driver on the way', $onTrip || $completed],
      ['Trip completed', $completed],
  ];
@endphp

@push('styles')
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&family=Jost:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
@pageStyle('pages/cab-booking-confirmation')
@endpush

@section('content')
<div class="cb-wrap">
  @if(session('booking_success'))<div class="cb-flash ok" role="status">{{ session('booking_success') }}</div>@endif
  @if(session('booking_error'))<div class="cb-flash err" role="alert">{{ session('booking_error') }}</div>@endif

  <div class="cb-head">
    <div class="cb-icon {{ $tone }}" aria-hidden="true">{{ $tone === 'green' ? '✓' : ($tone === 'red' ? '!' : '…') }}</div>
    <p class="cb-eyebrow">{{ $eyebrow }}</p>
    <h1 class="cb-title">{{ $title }}</h1>
    @if($sub)<p class="cb-sub">{{ $sub }}</p>@endif
    <div class="cb-ref">Booking ID <strong>{{ $booking->reference }}</strong></div>
  </div>

  @if($booking->status === 'confirmed' && ! $cancelling)
    <section class="cb-section">
      <h2>Status</h2>
      <ol class="cb-steps">
        @foreach($steps as [$label, $done])
          <li class="{{ $done ? 'done' : '' }}">{{ $label }}</li>
        @endforeach
      </ol>
    </section>
  @endif

  <section class="cb-section">
    <h2>Trip Details</h2>
    <div class="cb-grid">
      <div><div class="cb-k">Pickup</div>{{ $d['from'] ?? '' }}<div class="cb-v-sub">{{ $booking->cab_pickup_at?->format('D, j M Y, g:i A') }}@if(!empty($d['passenger']['flightNumber'])) · Flight {{ strtoupper($d['passenger']['flightNumber']) }}@endif</div></div>
      <div><div class="cb-k">Drop</div>{{ $d['to'] ?? '' }}<div class="cb-v-sub">@if(!empty($d['returnAt']))Return {{ \Illuminate\Support\Carbon::parse($d['returnAt'])->format('D, j M Y, g:i A') }}@else{{ $type }} · One way @endif</div></div>
      <div><div class="cb-k">Vehicle</div>{{ $o['label'] ?? 'Cab' }}<div class="cb-v-sub">{{ $o['similar'] ?? '' }}</div></div>
      <div><div class="cb-k">Passenger</div>{{ $booking->lead_guest_name }} · {{ $booking->pax_adults }} {{ $booking->pax_adults == 1 ? 'traveller' : 'travellers' }}<div class="cb-v-sub">Amount paid &#8377;{{ number_format((float) $booking->total_amount, 2) }}</div></div>
      @if($booking->status === 'confirmed' && ! $cancelling)
        <div class="cb-note">
          @if(($d['journeyType'] ?? '') === 'airport_transfer')Your driver will meet you at the arrivals gate with a name placard. @endif
          Need help? Call or WhatsApp us on {{ $company['phone'] }}{{ !empty($live['helpline']) ? ', or the operator\'s 24/7 helpline in your confirmation email' : '' }}.
        </div>
      @endif
    </div>
  </section>

  <div class="cb-actions">
    @if(in_array($booking->status, ['pending_payment', 'payment_failed'], true))
      <a href="{{ route('hotel.payment.show', $booking->reference) }}" class="cb-btn gold">Complete Payment</a>
    @endif
    @if($booking->status === 'confirmed' && ! $cancelling && !empty($live['trackingLink']))
      <a href="{{ $live['trackingLink'] }}" class="cb-btn gold" target="_blank" rel="noopener noreferrer">Track Driver</a>
    @endif
    @if($booking->hasInvoice())
      <a href="{{ route('hotel.booking.invoice', $booking->reference) }}" class="cb-btn line">Download Invoice</a>
    @endif
    @if($canCancel)
      <a href="{{ route('hotel.booking.cancel.show', $booking->reference) }}" class="cb-btn red">Cancel Booking</a>
    @endif
    <a href="{{ route('history') }}" class="cb-btn line">My Trips</a>
  </div>
</div>
@endsection
