@extends('layouts.frontend')

@section('meta_title', 'Secure Payment — ' . $booking->flight_route . ' | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com" />
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
@pageStyle('pages/flight-payment')
@endpush

@php
  $fareExpired = $fareExpired ?? false;
  $fareExpiresAt = $fareExpiresAt ?? null;
  $resultsUrl = $resultsUrl ?? route('flights.search');
  $priceChange = $priceChange ?? null;
@endphp

@section('content')
<div class="pay-wrap">
  @if(session('booking_error'))
  <div class="pay-error">⚠️ {{ session('booking_error') }}</div>
  @endif

  <div class="pay-card">
    <p class="pay-eyebrow">Secure Payment</p>
    <h1 class="pay-title">{{ $fareExpired ? 'Fare No Longer Available' : 'Complete Your Booking' }}</h1>
    <p class="pay-hotel">{{ $booking->flight_route }}</p>

    @if($fareExpired)
      {{-- Nothing was charged; paying now would only end in a refund. --}}
      <p class="pay-status" style="margin-bottom:22px;">Airline fares change often, and this flight is no longer available at that fare. <b style="color:#fff;">You have not been charged.</b> Please choose your flight again to see the latest fares.</p>
      <a href="{{ $resultsUrl }}" class="pay-search-btn">Choose Another Flight</a>
    @else
      {{-- The fare hold, for the script below only: guests never see a timer. --}}
      @if($fareExpiresAt)<div id="payFareHold" data-expires="{{ (int) $fareExpiresAt }}" data-now="{{ now()->timestamp }}" hidden></div>@endif
      @include('partials.flight-price-changed', ['priceChange' => $priceChange, 'resultsUrl' => $resultsUrl, 'continueId' => 'payPriceContinue', 'continueLabel' => 'Pay ₹'.number_format((float) $payment->amount, 2)])

      <p class="pay-amount">Amount Payable</p>
      <p class="pay-amount-value">&#8377;{{ number_format((float) $payment->amount, 2) }}</p>

      @include('partials.promo-code')

      <div id="payWaiting">
        <div class="pay-spinner"></div>
        <p class="pay-status" id="payStatusText">Opening secure payment window…</p>
      </div>

      <p class="pay-error" id="payFailedNote" style="display:none; margin-top:16px; margin-bottom:0;"></p>
      <p class="pay-status" id="payClosedNote" style="display:none;">Payment window closed — you have not been charged.</p>

      <button type="button" class="pay-retry-btn" id="payRetryBtn">Pay &#8377;{{ number_format((float) $payment->amount, 2) }}</button>
    @endif

    <p class="pay-secure-note">Payments are processed securely by Razorpay. TYTLUXE never stores your card or bank details.</p>
  </div>
</div>

@unless($fareExpired)
<form method="POST" action="{{ route('payment.razorpay.callback') }}" id="payCallbackForm" style="display:none;">
  @csrf
  <input type="hidden" name="razorpay_payment_id" id="payFieldPaymentId">
  <input type="hidden" name="razorpay_order_id" id="payFieldOrderId">
  <input type="hidden" name="razorpay_signature" id="payFieldSignature">
</form>
@endunless
@endsection

@unless($fareExpired)
@push('scripts')
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
  (function () {
    var statusText = document.getElementById('payStatusText');
    var waiting = document.getElementById('payWaiting');
    var retryBtn = document.getElementById('payRetryBtn');
    var failedNote = document.getElementById('payFailedNote');
    var closedNote = document.getElementById('payClosedNote');
    var payLabel = retryBtn.textContent;
    var rzp = null;
    var paid = false;

    // Seconds left on the reviewed fare's hold (server clock), or null when
    // this payment has no such limit. Never shown to the guest.
    var hold = document.getElementById('payFareHold');
    var secsLeftAtLoad = hold ? parseInt(hold.dataset.expires, 10) - parseInt(hold.dataset.now, 10) : null;
    var loadedAt = Date.now();
    function secsLeft() { return secsLeftAtLoad === null ? Infinity : secsLeftAtLoad - (Date.now() - loadedAt) / 1000; }

    // Too little time to finish paying: the airline would refuse the
    // booking after payment. Close Razorpay and reload: the server gets
    // this flight's latest fare (same price: payment simply carries on).
    function fareRunningOut() { return secsLeft() <= 30; }
    var refreshing = false;
    function refreshFare() {
      if (paid || refreshing) return; // already paid — let the confirmation go through
      refreshing = true;
      if (rzp) { try { rzp.close(); } catch (e) {} }
      // Belt and braces: if Checkout didn't close (e.g. mid-load), remove its overlay too.
      document.querySelectorAll('.razorpay-container, .razorpay-backdrop').forEach(function (el) { el.style.display = 'none'; });
      retryBtn.classList.remove('visible');
      failedNote.style.display = 'none';
      closedNote.style.display = 'none';
      waiting.style.display = '';
      statusText.textContent = 'Checking the latest fare…';
      window.location.reload();
    }
    if (secsLeftAtLoad !== null) {
      (function watch() {
        if (fareRunningOut()) { refreshFare(); return; }
        setTimeout(watch, 1000);
      })();
    }

    function openCheckout() {
      if (fareRunningOut()) { refreshFare(); return; }
      waiting.style.display = '';
      retryBtn.classList.remove('visible');
      failedNote.style.display = 'none';
      closedNote.style.display = 'none';
      statusText.textContent = 'Opening secure payment window…';

      rzp = new Razorpay({
        key: @json($razorpayKeyId),
        order_id: @json($payment->razorpay_order_id),
        amount: @json((int) round($payment->amount * 100)),
        currency: @json($payment->currency ?? 'INR'),
        name: 'TYTLUXE',
        description: @json($booking->flight_route),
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
            if (paid) return;
            waiting.style.display = 'none';
            // Closing the window isn't a failure: offer a plain Pay button,
            // unless a real failure was already reported.
            if (failedNote.style.display === 'none') {
              closedNote.style.display = '';
              retryBtn.textContent = payLabel;
            }
            retryBtn.classList.add('visible');
          }
        }
      });

      rzp.on('payment.failed', function (response) {
        waiting.style.display = 'none';
        closedNote.style.display = 'none';
        retryBtn.textContent = 'Try Payment Again';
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
      retryBtn.classList.add('visible');
    } else {
      openCheckout();
    }
  })();
</script>
@endpush
@endunless
