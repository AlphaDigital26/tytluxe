@extends('layouts.frontend')

@section('meta_title', 'Cancel Booking — ' . $booking->hotel->title . ' | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@push('styles')
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
@pageStyle('pages/booking-cancel')
@endpush

@section('content')
<div class="cx-wrap">
  <p class="cx-eyebrow">Cancel Booking</p>
  <h1 class="cx-title">Are you sure?</h1>
  <p class="cx-sub">Review what cancelling this booking means before you confirm — this can't be undone.</p>

  @if(session('booking_error'))
  <div class="cx-error">⚠️ {{ session('booking_error') }}</div>
  @endif

  <div class="cx-card">
    <div class="cx-line"><span>Booking Reference</span><span>{{ $booking->reference }}</span></div>
    <div class="cx-line"><span>Hotel</span><span>{{ $booking->hotel?->title }}</span></div>
    <div class="cx-line"><span>Check-in</span><span>{{ \Illuminate\Support\Carbon::parse($booking->check_in)->format('d M Y') }}</span></div>
    <div class="cx-line"><span>Check-out</span><span>{{ \Illuminate\Support\Carbon::parse($booking->check_out)->format('d M Y') }}</span></div>
    <div class="cx-line"><span>Amount Paid</span><span>{{ $booking->currency }} {{ number_format($booking->total_amount, 2) }}</span></div>
  </div>

  @if($penalty === null)
    <div class="cx-refund-box unknown">
      <p class="cx-refund-label">Estimated Refund</p>
      <p class="cx-refund-amount">Unable to estimate</p>
      <p class="cx-refund-note">We couldn't determine the cancellation policy for this booking right now. If you proceed, our team will confirm your exact refund amount after reviewing the hotel's policy.</p>
    </div>
  @elseif($penalty['amount'] <= 0.0)
    <div class="cx-refund-box good">
      <p class="cx-refund-label">Estimated Refund</p>
      <p class="cx-refund-amount">{{ $booking->currency }} {{ number_format($estimatedRefund, 2) }}</p>
      @if($booking->cancellation_fee !== null)
      <p class="cx-refund-note">You're within the free-cancellation window — you get back what you paid, less the online payment charge of {{ $booking->currency }} {{ number_format((float) $booking->razorpay_recovery, 2) }} and our cancellation fee of {{ $booking->currency }} {{ number_format((float) $booking->cancellation_fee, 2) }} (₹50 + 18% GST per room per night). The refund is issued automatically to your original payment method within 5–7 business days.</p>
      @else
      <p class="cx-refund-note">You're within the free-cancellation window — you get back what you paid, less the non-refundable {{ $booking->management_fee !== null ? ($booking->vertical === 'hotel' ? 'service charges' : 'management fee') : 'cancellation fee' }} of {{ $booking->currency }} {{ number_format($booking->freeCancellationFee(), 2) }}. The refund is issued automatically to your original payment method within 5–7 business days.</p>
      @endif
    </div>
  @else
    <div class="cx-refund-box bad">
      <p class="cx-refund-label">Estimated Refund</p>
      <p class="cx-refund-amount">{{ $booking->currency }} {{ number_format($estimatedRefund, 2) }}</p>
      <p class="cx-refund-note">A cancellation charge applies at this stage per the hotel's policy. You get back the amount the hotel refunds{{ $booking->cancellation_fee !== null ? ', less our cancellation fee of '.$booking->currency.' '.number_format((float) $booking->cancellation_fee, 2).' (₹50 + 18% GST per room per night)' : '' }}; our service fee{{ $booking->cancellation_fee !== null ? ' and the online payment charge are' : ' is' }} not refundable. The refund is issued automatically to your original payment method once the hotel confirms the cancellation.</p>
    </div>
  @endif

  <form method="POST" action="{{ route('hotel.booking.cancel', $booking->reference) }}" id="cxForm">
    @csrf
    <div class="cx-actions">
      <a href="{{ route('hotel.booking.confirmation', $booking->reference) }}" class="cx-btn cx-btn-back">Keep My Booking</a>
      <button type="submit" class="cx-btn cx-btn-confirm" id="cxConfirmBtn">Confirm Cancellation</button>
    </div>
  </form>
</div>
@endsection

@push('scripts')
<script>
  document.getElementById('cxForm').addEventListener('submit', function () {
    var btn = document.getElementById('cxConfirmBtn');
    btn.disabled = true;
    btn.textContent = 'Cancelling…';
  });
</script>
@endpush
