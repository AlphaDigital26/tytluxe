@extends('layouts.frontend')

@section('meta_title', 'Secure Payment — ' . $booking->hotel->title . ' | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com" />
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
@pageStyle('pages/hotel-payment')
@endpush

@section('content')
@php
  $rateExpired = $rateExpired ?? false;
  $rateExpiresAt = $rateExpiresAt ?? null;
  $priceChange = $priceChange ?? null;
  $hotelUrl = route('hotel.details', ['slug' => $booking->hotel->slug, 'check_in' => $booking->check_in ? \Illuminate\Support\Carbon::parse($booking->check_in)->format('Y-m-d') : null, 'check_out' => $booking->check_out ? \Illuminate\Support\Carbon::parse($booking->check_out)->format('Y-m-d') : null]);
@endphp
<div class="pay-wrap">
  @if(session('booking_error'))
  <div class="pay-error">⚠️ {{ session('booking_error') }}</div>
  @endif

  <div class="pay-card">
    <p class="pay-eyebrow">Secure Payment</p>
    <h1 class="pay-title">{{ $rateExpired ? 'Room No Longer Available' : 'Complete Your Booking' }}</h1>
    <p class="pay-hotel">{{ $booking->hotel->title }}</p>

    @if($rateExpired)
      {{-- Nothing was charged; paying now would only end in a refund. --}}
      <p class="pay-status" style="margin-bottom:22px;">Hotel rates change often, and this room is no longer available at that rate. <b style="color:#fff;">You have not been charged.</b> Please choose again to see the latest prices.</p>
      <a href="{{ $hotelUrl }}" class="pay-retry-btn visible" style="text-decoration:none; text-align:center;">Choose Again</a>
    @else
      <p class="pay-amount">Amount Payable</p>
      <p class="pay-amount-value">&#8377;{{ number_format((float) $payment->amount, 2) }}</p>

      @include('partials.promo-code')

      {{-- The rate's TripJack session, for the script below only: guests never see a timer. --}}
      @if($rateExpiresAt)<div id="payRateHold" data-expires="{{ $rateExpiresAt }}" data-now="{{ now()->timestamp }}" hidden></div>@endif
      @include('partials.flight-price-changed', ['priceChange' => $priceChange, 'resultsUrl' => $hotelUrl, 'backLabel' => 'Choose another room', 'changeNote' => 'Hotel rates change often, so we checked the latest price for this same room.', 'continueId' => 'payPriceContinue', 'continueLabel' => 'Pay ₹'.number_format((float) $payment->amount, 2)])

      <div id="payWaiting">
        <div class="pay-spinner"></div>
        <p class="pay-status" id="payStatusText">Opening secure payment window…</p>
      </div>

      <p class="pay-error" id="payFailedNote" style="display:none; margin-top:16px; margin-bottom:0;"></p>

      <button type="button" class="pay-retry-btn" id="payRetryBtn">Retry Payment</button>
    @endif

    <p class="pay-secure-note">Payments are processed securely by Razorpay. TYTLUXE never stores your card or bank details.</p>
  </div>
</div>

@unless($rateExpired)
<form method="POST" action="{{ route('payment.razorpay.callback') }}" id="payCallbackForm" style="display:none;">
  @csrf
  <input type="hidden" name="razorpay_payment_id" id="payFieldPaymentId">
  <input type="hidden" name="razorpay_order_id" id="payFieldOrderId">
  <input type="hidden" name="razorpay_signature" id="payFieldSignature">
</form>
@endunless
@endsection

@unless($rateExpired)
@push('scripts')
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
  (function () {
    var statusText = document.getElementById('payStatusText');
    var waiting = document.getElementById('payWaiting');
    var retryBtn = document.getElementById('payRetryBtn');
    var failedNote = document.getElementById('payFailedNote');
    var rzp = null;
    var paid = false;

    // Seconds left on the rate's TripJack session (server clock), never shown
    // to the guest. With 30 s or less left, Razorpay is closed and the page
    // reloads: the server gets this room's latest price (same price: payment
    // simply carries on), since a payment finishing after it would fail at Book.
    var hold = document.getElementById('payRateHold');
    var secsLeftAtLoad = hold ? parseInt(hold.dataset.expires, 10) - parseInt(hold.dataset.now, 10) : null;
    var loadedAt = Date.now();
    function secsLeft() { return secsLeftAtLoad === null ? Infinity : secsLeftAtLoad - (Date.now() - loadedAt) / 1000; }
    function rateRunningOut() { return secsLeft() <= 30; }
    var refreshing = false;
    function stopPayment() {
      if (paid || refreshing) return; // already paid — let the confirmation finish
      refreshing = true;
      if (rzp) { try { rzp.close(); } catch (e) {} }
      document.querySelectorAll('.razorpay-container, .razorpay-backdrop').forEach(function (el) { el.style.display = 'none'; });
      retryBtn.classList.remove('visible');
      failedNote.style.display = 'none';
      waiting.style.display = '';
      statusText.textContent = 'Checking the latest price…';
      window.location.reload();
    }
    if (secsLeftAtLoad !== null) {
      (function watch() {
        if (rateRunningOut()) { stopPayment(); return; }
        setTimeout(watch, 1000);
      })();
    }

    function openCheckout() {
      if (rateRunningOut()) { stopPayment(); return; }
      waiting.style.display = '';
      retryBtn.classList.remove('visible');
      failedNote.style.display = 'none';
      statusText.textContent = 'Opening secure payment window…';

      rzp = new Razorpay({
        key: @json($razorpayKeyId),
        order_id: @json($payment->razorpay_order_id),
        amount: @json((int) round($payment->amount * 100)),
        currency: @json($payment->currency ?? 'INR'),
        name: 'TYTLUXE',
        description: @json($booking->hotel->title),
        prefill: {
          name: @json($booking->lead_guest_name),
          email: @json($booking->guest_email),
          contact: @json($booking->guest_phone)
        },
        theme: { color: '#c9a84c' },
        handler: function (response) {
          paid = true;
          statusText.textContent = 'Payment received — confirming your booking…';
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
        var desc = (response && response.error && response.error.description) || 'Your payment did not go through. Please try again.';
        failedNote.textContent = '⚠️ ' + desc;
        failedNote.style.display = '';
      });

      rzp.open();
    }

    retryBtn.addEventListener('click', openCheckout);
    // A new price is shown first: payment opens from the popup's Pay button.
    var priceContinue = document.getElementById('payPriceContinue');
    if (priceContinue) {
      waiting.style.display = 'none';
      priceContinue.addEventListener('click', openCheckout);
    } else if (document.getElementById('promoBox')) {
      // Time to add a promo code first: payment opens from the Pay button.
      waiting.style.display = 'none';
      retryBtn.textContent = 'Pay ₹{{ number_format((float) $payment->amount, 2) }}';
      retryBtn.classList.add('visible');
    } else {
      openCheckout();
    }
  })();
</script>
@endpush
@endunless
