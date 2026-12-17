@extends('layouts.frontend')

@section('meta_title', 'Booking ' . $booking->reference . ' — ' . $booking->package->title . ' | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com" />
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;1,500&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
@pageStyle('pages/package-booking-confirmation')
@endpush

@section('content')
@php
  $start = \Carbon\Carbon::parse($booking->check_in);
  $end = $booking->check_out ? \Carbon\Carbon::parse($booking->check_out) : null;
  $paid = (float) $booking->payments->whereIn('status', \App\Models\Booking::PAID_PAYMENT_STATUSES)->sum('amount');
  $refunded = (float) $booking->payments->sum('refund_amount');
  $balanceTotal = $balanceCharge['total'] ?? 0;
  $fullAmount = $paid + $balanceTotal;
  $percent = $fullAmount > 0 ? max(4, min(100, round($paid / $fullAmount * 100))) : 0;
  $cancelling = $booking->status === 'confirmed' && $booking->cancellation_requested_at !== null;
  $confirmed = $booking->status === 'confirmed';
  $daysToGo = $confirmed ? (int) today()->diffInDays($start, false) : null;
  $nights = $end ? $start->diffInDays($end) : null;
  $initials = fn ($name) => collect(preg_split('/\s+/', trim($name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');

  [$statusClass, $statusIcon, $statusText, $headline] = match (true) {
      $cancelling => ['warn', 'fa-hourglass-half', 'Cancellation requested', 'We\'re reviewing your cancellation'],
      $confirmed && $balanceCharge !== null => ['ok', 'fa-circle-check', 'Seats booked', 'Your seats are booked!'],
      $confirmed => ['ok', 'fa-circle-check', 'Fully paid', 'Your trip is confirmed!'],
      $booking->status === 'cancelled' => ['bad', 'fa-circle-xmark', 'Cancelled', 'This booking is cancelled'],
      $booking->status === 'refunded' => ['bad', 'fa-rotate-left', 'Refunded', 'Seats were not available'],
      $booking->status === 'failed_needs_review' => ['warn', 'fa-hourglass-half', 'Under review', 'We\'re checking your booking'],
      default => ['warn', 'fa-credit-card', 'Payment pending', 'Complete your payment'],
  };
  $subtitle = match (true) {
      $booking->status === 'refunded' => 'The seats were taken before your payment went through, so we refunded you in full. It can take 5–7 business days to reach your account.',
      $booking->status === 'failed_needs_review' => 'Your payment was received and our team is giving it a quick check. We\'ll contact you shortly.',
      in_array($booking->status, ['pending_payment', 'payment_failed'], true) => 'Your seats are not booked until payment is complete.',
      default => $booking->guestCancellationMessage(),
  };
@endphp

<div class="pb">
  @if(session('booking_success'))<div class="pb-alert ok" role="status">{{ session('booking_success') }}</div>@endif
  @if(session('booking_error'))<div class="pb-alert bad" role="alert">{{ session('booking_error') }}</div>@endif

  {{-- Hero --}}
  <section class="pb-hero" style="background-image: url('{{ $booking->package->hero_image_url }}');">
    <div class="pb-hero-body">
      <span class="pb-status {{ $statusClass }}"><i class="fa-solid {{ $statusIcon }}"></i> {{ $statusText }}</span>
      <h1 class="pb-title">{{ $headline }}</h1>
      <p class="pb-subtitle">{{ $subtitle ?: $booking->package->title }}</p>
      <div class="pb-meta">
        <span class="pb-chip"><i class="fa-solid fa-suitcase-rolling"></i> {{ $booking->package->title }}</span>
        <span class="pb-chip"><i class="fa-regular fa-calendar"></i> {{ $start->format('d M') }}{{ $end ? ' – '.$end->format('d M Y') : ' '.$start->format('Y') }}</span>
        <span class="pb-chip"><i class="fa-solid fa-user-group"></i> {{ $booking->packageTravellersLabel() }}</span>
        @if($booking->package_option && $booking->package_option !== 'Per person')
          <span class="pb-chip"><i class="fa-solid fa-bed"></i> {{ $booking->package_option }}</span>
        @endif
        <span class="pb-chip"><i class="fa-solid fa-hashtag"></i> {{ $booking->reference }}</span>
      </div>
    </div>
  </section>

  <div class="pb-grid">
    <div>
      {{-- Payment --}}
      <div class="pb-card">
        <p class="pb-card-label">Payment</p>
        @if(in_array($booking->status, ['pending_payment', 'payment_failed'], true))
          <div class="pb-due" style="margin-top:0;">
            <div class="pb-due-text">Finish paying to book your seats.<small>Seats are held for a short time only.</small></div>
            @if(config('company.package_online_booking'))
              <a href="{{ route('hotel.payment.show', $booking->reference) }}" class="pb-btn">Complete Payment</a>
            @else
              <a href="{{ config('company.package_enquiry_whatsapp') }}?text={{ urlencode('Hi! I need help with my package booking '.$booking->reference.'.') }}" target="_blank" rel="noopener" class="pb-btn">Contact us to pay</a>
            @endif
          </div>
        @else
          <div class="pb-pay-head">
            <div>
              <div class="pb-big">&#8377;{{ number_format($paid, 0) }}</div>
              <div class="pb-of">paid{{ $balanceCharge ? ' of ₹'.number_format($fullAmount, 0) : '' }}</div>
            </div>
            @if($refunded > 0)
              <div class="pb-of" style="text-align:right;">&#8377;{{ number_format($refunded, 0) }} refunded</div>
            @endif
          </div>
          @if($balanceCharge)
            <div class="pb-bar" role="progressbar" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100"><span style="width: {{ $percent }}%"></span></div>
            <div class="pb-bar-legend"><span>Paid <strong>{{ $percent }}%</strong></span><span>Remaining <strong>&#8377;{{ number_format($balanceTotal, 0) }}</strong></span></div>
            <div class="pb-due">
              <div class="pb-due-text">
                Pay &#8377;{{ number_format($balanceTotal, 2) }} by <strong>{{ $booking->package_balance_due_on?->format('D, d M') }}</strong>
                <small>Unpaid by departure? The booking is cancelled and the booking amount is not refunded.</small>
              </div>
              @if(config('company.package_online_booking'))
                <a href="{{ route('package.balance', $booking->reference) }}" class="pb-btn">Pay Balance Now</a>
              @else
                <a href="{{ config('company.package_enquiry_whatsapp') }}?text={{ urlencode('Hi! I would like to pay the balance for my package booking '.$booking->reference.'.') }}" target="_blank" rel="noopener" class="pb-btn">Contact us to pay</a>
              @endif
            </div>
          @elseif($confirmed && ! $cancelling)
            <div class="pb-paid-full"><i class="fa-solid fa-circle-check"></i> Fully paid — nothing more to pay.</div>
          @endif
        @endif
      </div>

      {{-- Travellers --}}
      <div class="pb-card">
        <p class="pb-card-label">Who's going</p>
        <div class="pb-people">
          @foreach($booking->travelers as $i => $t)
            <div class="pb-person">
              <div class="pb-avatar">{{ $initials($t->full_name) }}</div>
              <div>
                <div class="pb-person-name">{{ $t->full_name }}@if($i === 0)<span class="pb-lead">Lead</span>@endif</div>
                <div class="pb-person-sub">{{ $t->age ? $t->age.' yrs' : '' }}{{ $t->age && $t->gender ? ' · ' : '' }}{{ $t->gender ? ucfirst($t->gender) : '' }}{{ $t->traveler_type === 'infant' ? ' · Infant (free)' : '' }}</div>
              </div>
            </div>
          @endforeach
        </div>
        <div class="pb-contact">
          <span><i class="fa-regular fa-envelope"></i>{{ $booking->guest_email }}</span>
          <span><i class="fa-solid fa-phone"></i>+{{ $booking->guest_phone_code }} {{ $booking->guest_phone }}</span>
        </div>
        @if($booking->special_requests)
          <p class="pb-step-sub" style="margin-top:12px;"><i class="fa-regular fa-comment" style="color:var(--gold);margin-right:6px;"></i>{{ $booking->special_requests }}</p>
        @endif
      </div>
    </div>

    <div>
      {{-- Countdown --}}
      @if($confirmed && ! $cancelling && $daysToGo !== null && $daysToGo >= 0)
        <div class="pb-card pb-countdown">
          <p class="pb-card-label">Your trip starts in</p>
          <div class="pb-countdown-num">{{ $daysToGo === 0 ? 'Today' : $daysToGo }}</div>
          <div class="pb-countdown-txt">{{ $daysToGo === 0 ? 'Have a wonderful trip!' : ($daysToGo === 1 ? 'day' : 'days').' · '.$start->format('l, d M') }}</div>
        </div>
      @endif

      {{-- What happens next --}}
      @if($confirmed)
        <div class="pb-card">
          <p class="pb-card-label">What happens next</p>
          <ol class="pb-steps">
            <li class="pb-step done">
              <span class="pb-dot"><i class="fa-solid fa-check"></i></span>
              <div class="pb-step-title">Seats booked</div>
              <div class="pb-step-sub">{{ $booking->created_at->format('d M Y') }}</div>
            </li>
            @if($booking->package_payment_plan === 'part')
              <li class="pb-step {{ $balanceCharge ? 'now' : 'done' }}">
                <span class="pb-dot">@if($balanceCharge) 2 @else <i class="fa-solid fa-check"></i> @endif</span>
                <div class="pb-step-title">{{ $balanceCharge ? 'Pay the balance' : 'Balance paid' }}</div>
                <div class="pb-step-sub">{{ $balanceCharge ? 'By '.$booking->package_balance_due_on?->format('d M Y') : 'All settled' }}</div>
              </li>
            @endif
            <li class="pb-step {{ ! $balanceCharge && ! $cancelling ? 'now' : '' }}">
              <span class="pb-dot"><i class="fa-solid fa-paper-plane"></i></span>
              <div class="pb-step-title">Trip details from our team</div>
              <div class="pb-step-sub">A few days before departure</div>
            </li>
            <li class="pb-step">
              <span class="pb-dot"><i class="fa-solid fa-mountain-sun"></i></span>
              <div class="pb-step-title">Your trip begins</div>
              <div class="pb-step-sub">{{ $start->format('D, d M Y') }}{{ $nights ? ' · '.$nights.' night'.($nights > 1 ? 's' : '') : '' }}</div>
            </li>
          </ol>
        </div>
      @endif
    </div>
  </div>

  {{-- Actions --}}
  <div class="pb-actions">
    @if($booking->hasInvoice())
      <a href="{{ route('hotel.booking.invoice', $booking->reference) }}" class="pb-action"><i class="fa-solid fa-file-invoice"></i><span>Download Invoice<small>PDF for your records</small></span></a>
    @endif
    <a href="{{ route('package.details', $booking->package->slug) }}" class="pb-action"><i class="fa-solid fa-route"></i><span>View Itinerary<small>Day-by-day plan</small></span></a>
    <a href="{{ route('history') }}" class="pb-action"><i class="fa-solid fa-suitcase"></i><span>My Trips<small>All your bookings</small></span></a>
    @if($canCancel)
      <a href="{{ route('hotel.booking.cancel.show', $booking->reference) }}" class="pb-action danger"><i class="fa-solid fa-xmark"></i><span>Cancel Booking<small>Until {{ $cancelDeadline->format('d M Y') }}</small></span></a>
    @endif
  </div>

  <p class="pb-help">
    Need help? Call or WhatsApp <a href="{{ $company['whatsapp'] }}" target="_blank">{{ $company['phone'] }}</a> and quote <strong style="color:#fff;">{{ $booking->reference }}</strong>.
    @if($confirmed && ! $canCancel && ! $cancelling)
      <br>Online cancellation has closed ({{ \App\Services\PackageBookingService::CANCEL_DAYS_BEFORE }} days before departure).
    @endif
  </p>
</div>
@endsection
