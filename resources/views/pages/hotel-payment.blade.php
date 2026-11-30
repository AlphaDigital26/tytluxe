@extends('layouts.frontend')

@section('meta_title', 'Secure Payment — ' . $booking->hotel->title . ' | TYT Luxe')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com" />
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet" />
@pageStyle('pages/hotel-payment')
@endpush

@section('content')
@php
  $rateExpired = $rateExpired ?? false;
  $rateExpiresAt = $rateExpiresAt ?? null;
@endphp
<div class="pay-wrap">
  @if(session('booking_error'))
  <div class="pay-error">⚠️ {{ session('booking_error') }}</div>
  @endif

  <div class="pay-card">
    <p class="pay-eyebrow">Secure Payment</p>
    <h1 class="pay-title">{{ $rateExpired ? 'Rate Hold Expired' : 'Complete Your Booking' }}</h1>
    <p class="pay-hotel">{{ $booking->hotel->title }}</p>

    @if($rateExpired)
      {{-- Nothing was charged; paying now would only end in a refund. --}}
      <p class="pay-status" style="margin-bottom:22px;">The hotel only holds a confirmed rate for a short time, and this one ran out before payment. <b style="color:#fff;">You have not been charged.</b> Please select the room again to get the latest price.</p>
      <a href="{{ route('hotel.details', ['slug' => $booking->hotel->slug, 'check_in' => $booking->check_in ? \Illuminate\Support\Carbon::parse($booking->check_in)->format('Y-m-d') : null, 'check_out' => $booking->check_out ? \Illuminate\Support\Carbon::parse($booking->check_out)->format('Y-m-d') : null]) }}" class="pay-retry-btn visible" style="text-decoration:none; text-align:center;">Select Room Again</a>
    @else
      <p class="pay-amount">Amount Payable</p>
      <p class="pay-amount-value">&#8377;{{ number_format((float) $payment->amount, 2) }}</p>

      @if($rateExpiresAt)
      {{-- Same limit the server enforces (rate re-confirmed when the
           booking was created, never past TripJack's own deadline). --}}
      <p class="pay-deadline" id="payDeadlineNote" data-expires="{{ $rateExpiresAt }}" data-now="{{ now()->timestamp }}"></p>
      @endif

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

    // Countdown to the same limit the server enforces. With 30 s or less
    // left, payment is stopped (Razorpay closed, no re-open): a payment
    // finishing after the hold would fail at Book and need a refund.
    var deadlineNote = document.getElementById('payDeadlineNote');
    var secsLeftAtLoad = deadlineNote ? parseInt(deadlineNote.dataset.expires, 10) - parseInt(deadlineNote.dataset.now, 10) : null;
    var loadedAt = Date.now();
    function secsLeft() { return secsLeftAtLoad === null ? Infinity : secsLeftAtLoad - (Date.now() - loadedAt) / 1000; }
    function rateRunningOut() { return secsLeft() <= 30; }
    function stopPayment() {
      if (paid) return; // already paid — let the confirmation finish
      if (rzp) { try { rzp.close(); } catch (e) {} }
      document.querySelectorAll('.razorpay-container, .razorpay-backdrop').forEach(function (el) { el.style.display = 'none'; });
      waiting.style.display = 'none';
      retryBtn.classList.remove('visible');
      failedNote.textContent = '⚠️ The rate hold has run out, so payment was stopped. You have not been charged — please select the room again.';
      failedNote.style.display = '';
      if (deadlineNote) { deadlineNote.textContent = 'Rate hold expired.'; deadlineNote.classList.add('pay-deadline-urgent'); }
    }
    if (deadlineNote) {
      (function tick() {
        if (rateRunningOut()) { stopPayment(); return; }
        var s = Math.round(secsLeft());
        deadlineNote.textContent = 'Complete payment within ' + Math.floor(s / 60) + 'm ' + (s % 60) + 's to keep this rate.';
        deadlineNote.classList.toggle('pay-deadline-urgent', s < 120);
        setTimeout(tick, 1000);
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
    openCheckout();
  })();
</script>
@endpush
@endunless
