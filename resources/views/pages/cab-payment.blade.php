@extends('layouts.frontend')

@section('meta_title', 'Secure Payment — Cab Booking | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@php
  $d = $booking->cab_details ?? [];
  $type = \App\Services\CabBookingService::JOURNEY_TYPES[$d['journeyType'] ?? ''] ?? 'Cab';
@endphp

@push('styles')
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&family=Jost:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
@pageStyle('pages/cab-payment')
@endpush

@section('content')
<div class="pay-wrap">
  @if(session('booking_error'))
    <div class="pay-error" role="alert">{{ session('booking_error') }}</div>
  @endif

  <div class="pay-card">
    <p class="pay-eyebrow">Secure Payment</p>

    @if(! $payment)
      <h1 class="pay-title">Pickup is too soon to book online</h1>
      <p class="pay-sub">Your pickup is now less than 2 hours away. <b style="color:#fff;">You have not been charged.</b> Please choose a later time, or call us on {{ $company['phone'] }} and we'll arrange it.</p>
      <a href="{{ route('cabs') }}" class="pay-btn visible">Search again</a>
    @else
      <h1 class="pay-title">Complete Your Booking</h1>
      <p class="pay-sub">{{ $d['option']['label'] ?? 'Cab' }} · {{ $type }}<br>{{ $booking->flight_route }}</p>

      <div class="pay-rows">
        <div class="pay-row"><span>Pickup</span><strong>{{ $booking->cab_pickup_at?->format('D, j M Y, g:i A') }}</strong></div>
        @if(!empty($d['returnAt']))
          <div class="pay-row"><span>Return</span><strong>{{ \Illuminate\Support\Carbon::parse($d['returnAt'])->format('D, j M Y, g:i A') }}</strong></div>
        @endif
        <div class="pay-row"><span>Lead passenger</span><strong>{{ $booking->lead_guest_name }} · {{ $booking->pax_adults }} {{ $booking->pax_adults == 1 ? 'passenger' : 'passengers' }}</strong></div>
      </div>

      <p class="pay-amount">Amount Payable</p>
      <p class="pay-amount-value">&#8377;{{ number_format((float) $payment->amount, 2) }}</p>

      <div id="payWaiting">
        <div class="pay-spinner"></div>
        <p class="pay-status" id="payStatusText">Opening secure payment window…</p>
      </div>
      <p class="pay-error" id="payFailedNote" style="display:none; margin:16px 0 0;"></p>
      <button type="button" class="pay-btn" id="payRetryBtn">Retry Payment</button>
    @endif

    <p class="pay-secure-note">Payments are processed securely by Razorpay. TYTLUXE never stores your card or bank details.</p>
  </div>
</div>

@if($payment)
<form method="POST" action="{{ route('payment.razorpay.callback') }}" id="payCallbackForm" style="display:none;">
  @csrf
  <input type="hidden" name="razorpay_payment_id" id="payFieldPaymentId">
  <input type="hidden" name="razorpay_order_id" id="payFieldOrderId">
  <input type="hidden" name="razorpay_signature" id="payFieldSignature">
</form>
@endif
@endsection

@if($payment)
@push('scripts')
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
  (function () {
    var statusText = document.getElementById('payStatusText');
    var waiting = document.getElementById('payWaiting');
    var retryBtn = document.getElementById('payRetryBtn');
    var failedNote = document.getElementById('payFailedNote');

    function openCheckout() {
      waiting.style.display = '';
      retryBtn.classList.remove('visible');
      failedNote.style.display = 'none';
      statusText.textContent = 'Opening secure payment window…';

      var rzp = new Razorpay({
        key: @json($razorpayKeyId),
        order_id: @json($payment->razorpay_order_id),
        amount: @json((int) round($payment->amount * 100)),
        currency: 'INR',
        name: 'TYTLUXE',
        description: @json('Cab — '.$booking->flight_route),
        prefill: {
          name: @json($booking->lead_guest_name),
          email: @json($booking->guest_email),
          contact: @json($booking->guest_phone)
        },
        theme: { color: '#c9a84c' },
        handler: function (response) {
          statusText.textContent = 'Payment received — booking your cab…';
          document.getElementById('payFieldPaymentId').value = response.razorpay_payment_id;
          document.getElementById('payFieldOrderId').value = response.razorpay_order_id;
          document.getElementById('payFieldSignature').value = response.razorpay_signature;
          document.getElementById('payCallbackForm').submit();
        },
        modal: {
          ondismiss: function () {
            waiting.style.display = 'none';
            retryBtn.classList.add('visible');
          }
        }
      });

      rzp.on('payment.failed', function (response) {
        waiting.style.display = 'none';
        retryBtn.classList.add('visible');
        failedNote.textContent = (response && response.error && response.error.description) || 'Your payment did not go through. Please try again.';
        failedNote.style.display = '';
      });

      rzp.open();
    }

    retryBtn.addEventListener('click', openCheckout);
    openCheckout();
  })();
</script>
@endpush
@endif
