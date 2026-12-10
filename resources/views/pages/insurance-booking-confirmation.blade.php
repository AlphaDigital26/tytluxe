@extends('layouts.frontend')

@section('meta_title', 'Travel Insurance '.$booking->reference.' | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@php
  $d = $booking->insurance_details ?? [];
  $o = $d['option'] ?? [];
  $live = $d['live'] ?? [];
  $policies = collect($live['policies'] ?? [])->keyBy('id');
  $from = \Illuminate\Support\Carbon::parse($booking->check_in);
  $to = \Illuminate\Support\Carbon::parse($booking->check_out);
  $cancelling = $booking->status === 'confirmed' && $booking->cancellation_requested_at !== null;
  $deadline = \App\Services\InsuranceBookingService::cancelDeadline($booking);
  [$eyebrow, $title, $sub, $tone] = match (true) {
      $cancelling => ['Cancellation in progress', 'We\'re cancelling your policy', $booking->guestCancellationMessage(), 'gold'],
      $booking->status === 'confirmed' => ['Policy issued', 'You\'re covered', 'Your policy documents have been sent to '.$booking->guest_email.'. You can also download each traveller\'s certificate below.', 'green'],
      $booking->status === 'failed_needs_review' => ['Payment received', 'We\'re issuing your policy', 'Your payment went through and our team is confirming your policy with the insurer. We\'ll email you shortly — there\'s no need to pay again.', 'gold'],
      $booking->status === 'refunded' => ['Not issued — refunded', 'We couldn\'t issue this policy', 'The insurer could not issue the policy after your payment, so we refunded you in full. It can take 5–7 business days to show in your account.', 'red'],
      $booking->status === 'cancelled' => ['Cancelled', 'This policy is cancelled', $booking->guestCancellationMessage(), 'red'],
      default => ['Awaiting payment', 'Complete your payment', 'Your policy isn\'t issued yet. Complete the payment to get covered.', 'gold'],
  };
@endphp

@push('styles')
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&family=Jost:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
@pageStyle('pages/insurance-booking-confirmation')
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

  <section class="cb-section">
    <h2>Policy Details</h2>
    <div class="cb-grid">
      <div><div class="cb-k">Plan</div>{{ $o['insurer'] ?? 'Travel insurance' }} · {{ $o['coverage'] ?? '' }}@if(!empty($live['productIdentifier'])) · {{ $live['productIdentifier'] }}@endif<div class="cb-v-sub">{{ $d['label'] ?? '' }}</div></div>
      <div><div class="cb-k">Cover</div>{{ $from->format('D, j M Y') }} – {{ $to->format('D, j M Y') }}<div class="cb-v-sub">Amount paid &#8377;{{ number_format((float) $booking->total_amount, 2) }}</div></div>
    </div>
  </section>

  <section class="cb-section">
    <h2>Travellers</h2>
    <div class="cb-grid">
      @foreach($d['travellers'] ?? [] as $t)
        @php $p = $policies->get($t['id']); @endphp
        <div>
          <div class="cb-k">Traveller {{ $t['id'] }}</div>
          {{ trim(($t['title'] ?? '').' '.$t['firstName'].' '.$t['lastName']) }}
          <div class="cb-v-sub">
            Born {{ \Illuminate\Support\Carbon::parse($t['dob'])->format('j M Y') }}
            @if(!empty($p['policyId'])) · Policy no. <strong>{{ $p['policyId'] }}</strong>@endif
          </div>
          @if($booking->status === 'confirmed' && ! $cancelling && !empty($p['hasCertificate']))
            <a class="cb-cert" href="{{ route('insurance.certificate', [$booking->reference, $t['id']]) }}" target="_blank" rel="noopener"><i class="fa-solid fa-file-arrow-down" aria-hidden="true"></i> Download certificate</a>
          @endif
        </div>
      @endforeach
      @if($booking->status === 'confirmed' && ! $cancelling)
        <div class="cb-note">
          In an emergency abroad, call the 24/7 assistance number on your certificate first.
          @if($deadline && $deadline->isFuture()) You can cancel online until {{ $deadline->format('D, j M Y, g:i A') }}. @endif
          Need help? Call or WhatsApp us on {{ $company['phone'] }}.
          @if(!empty($live['tnc']['insurance'])) <a href="{{ $live['tnc']['insurance'] }}" target="_blank" rel="noopener noreferrer">Policy terms</a>.@endif
        </div>
      @endif
    </div>
  </section>

  <div class="cb-actions">
    @if(in_array($booking->status, ['pending_payment', 'payment_failed'], true))
      <a href="{{ route('hotel.payment.show', $booking->reference) }}" class="cb-btn gold">Complete Payment</a>
    @endif
    @if($booking->hasInvoice())
      <a href="{{ route('hotel.booking.invoice', $booking->reference) }}" class="cb-btn line">Download Invoice</a>
    @endif
    @if($canCancel)
      <a href="{{ route('hotel.booking.cancel.show', $booking->reference) }}" class="cb-btn red">Cancel Policy</a>
    @endif
    <a href="{{ route('history') }}" class="cb-btn line">My Trips</a>
  </div>
</div>
@endsection
