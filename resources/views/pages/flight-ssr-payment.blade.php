@extends('layouts.frontend')

@section('meta_title', 'Secure Payment — Flight Extras | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com" />
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
@pageStyle('pages/flight-ssr-payment')
@endpush

@section('content')
<div class="pay-wrap">
  @if(session('booking_error'))
  <div class="pay-error">⚠️ {{ session('booking_error') }}</div>
  @endif

  <div class="pay-card">
    <p class="pay-eyebrow">Secure Payment</p>
    @php
      // Shared by extras and reschedules — shows what makes up the amount.
      $isReschedule = $payment->purpose === 'flight_reissue';
      $money = fn ($v) => '₹'.\App\Support\FlightMoney::format($v);
      $lines = $isReschedule
          ? (function () use ($booking) {
              $p = \App\Services\FlightPricingService::reschedule((float) ($booking->flight_reissue_pending['amount'] ?? 0));
              return [['Airline fare difference & change fees', $p['tripjack']], ['Reschedule service charge', $p['service_fee']], ['GST on service charge (18%)', $p['gst']], ['Online payment charges', $p['gateway']]];
          })()
          : [['Seats, meals & baggage', (float) ($booking->flight_ssr_pending_selection['tripjackAmount'] ?? $payment->amount)],
             ['Online payment charges', round((float) $payment->amount - (float) ($booking->flight_ssr_pending_selection['tripjackAmount'] ?? $payment->amount), 2)]];
    @endphp
    <h1 class="pay-title">{{ $isReschedule ? 'Confirm Your Reschedule' : 'Confirm Your Extras' }}</h1>
    <p class="pay-hotel">{{ $booking->flight_route }} &middot; {{ $isReschedule ? 'New flight date' : 'Seats, Meals & Baggage' }}</p>

    <div style="max-width:360px; margin:0 auto 18px; font-size:13px; color:var(--white-60); text-align:left;">
      @foreach($lines as [$label, $value])
        @if($value != 0)
          <div style="display:flex; justify-content:space-between; gap:16px; padding:4px 0;"><span>{{ $label }}</span><span>{{ $money($value) }}</span></div>
        @endif
      @endforeach
    </div>

    <p class="pay-amount">Amount Payable</p>
    <p class="pay-amount-value">{{ $payment->currency ?? 'INR' }} {{ \App\Support\FlightMoney::format($payment->amount) }}</p>

    <div id="payWaiting">
      <div class="pay-spinner"></div>
      <p class="pay-status" id="payStatusText">Opening secure payment window…</p>
    </div>

    <p class="pay-error" id="payFailedNote" style="display:none; margin-top:16px; margin-bottom:0;"></p>

    <button type="button" class="pay-retry-btn" id="payRetryBtn">Retry Payment</button>

    <p class="pay-secure-note">Payments are processed securely by Razorpay. TYTLUXE never stores your card or bank details.</p>
  </div>
</div>

<form method="POST" action="{{ route('payment.razorpay.callback') }}" id="payCallbackForm" style="display:none;">
  @csrf
  <input type="hidden" name="razorpay_payment_id" id="payFieldPaymentId">
  <input type="hidden" name="razorpay_order_id" id="payFieldOrderId">
  <input type="hidden" name="razorpay_signature" id="payFieldSignature">
</form>
@endsection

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
        description: @json('Flight extras — '.$booking->flight_route),
        prefill: {
          name: @json($booking->lead_guest_name),
          email: @json($booking->guest_email),
          contact: @json($booking->guest_phone)
        },
        theme: { color: '#c9a84c' },
        handler: function (response) {
          statusText.textContent = 'Payment received — applying your extras…';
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
