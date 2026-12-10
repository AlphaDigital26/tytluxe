@extends('layouts.frontend')

@section('meta_title', 'Secure Payment — ' . $booking->package->title . ' | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com" />
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
@pageStyle('pages/package-payment')
@endpush

@section('content')
@php
  $isBalance = $purpose === \App\Services\PackageBookingService::PURPOSE_BALANCE;
  $dep = $booking->packageDeparture;
  $dates = $dep ? $dep->start_date->format('d M Y').' – '.$dep->end_date->format('d M Y') : \Carbon\Carbon::parse($booking->check_in)->format('d M Y');
@endphp
<div class="pay-wrap">
  @if(session('booking_error'))
    <div class="pay-error" role="alert">{{ session('booking_error') }}</div>
  @endif

  <div class="pay-card">
    <p class="pay-eyebrow">Secure Payment</p>

    @if(! $payment)
      {{-- Nothing was charged. --}}
      <h1 class="pay-title">Seats no longer available</h1>
      <p class="pay-sub">Sorry — the seats on this date were taken, or online booking has closed for it, before payment was made. <b style="color:#fff;">You have not been charged.</b> Please choose another date.</p>
      <a href="{{ route('package.checkout', $booking->package->slug) }}" class="pay-btn visible">Choose another date</a>
    @else
      <h1 class="pay-title">{{ $isBalance ? 'Pay Your Balance' : 'Complete Your Booking' }}</h1>
      <p class="pay-sub">{{ $booking->package->title }}<br>{{ $dates }} · {{ $booking->packageTravellersLabel() }}{{ $booking->package_option && $booking->package_option !== 'Per person' ? ' · '.$booking->package_option : '' }}</p>

      <div class="pay-rows">
        @if($isBalance)
          <div class="pay-row"><span>Balance due by</span><strong>{{ $booking->package_balance_due_on?->format('d M Y') }}</strong></div>
        @else
          <div class="pay-row"><span>{{ $booking->package_payment_plan === 'part' ? 'Booking amount now' : 'Paying in full' }}</span><strong>{{ $booking->package_payment_plan === 'part' ? 'Balance due by '.$booking->package_balance_due_on?->format('d M Y') : 'Nothing to pay later' }}</strong></div>
          <div class="pay-row"><span>Trip total (incl. taxes)</span><strong>&#8377;{{ number_format((float) $booking->base_amount + (float) $booking->tax_amount, 2) }}</strong></div>
        @endif
      </div>

      <p class="pay-amount">Amount Payable</p>
      <p class="pay-amount-value">&#8377;{{ number_format((float) $payment->amount, 2) }}</p>

      <div id="payWaiting">
        <div class="pay-spinner"></div>
        <p class="pay-status" id="payStatusText">Opening secure payment window…</p>
      </div>
      <p class="pay-error" id="payFailedNote" style="display:none; margin:16px 0 0;"></p>
      <button type="button" class="pay-btn" id="payRetryBtn">{{ $isBalance ? 'Pay Balance' : 'Retry Payment' }}</button>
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
        currency: @json($payment->currency ?? 'INR'),
        name: 'TYTLUXE',
        description: @json(($isBalance ? 'Balance — ' : '') . $booking->package->title),
        prefill: {
          name: @json($booking->lead_guest_name),
          email: @json($booking->guest_email),
          contact: @json($booking->guest_phone)
        },
        theme: { color: '#c9a84c' },
        handler: function (response) {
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
