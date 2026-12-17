@extends('layouts.frontend')

@section('meta_title', 'Booking Confirmation | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@php
  $paymentFailed = $booking->status === 'payment_failed';
  $cancellationPending = $booking->cancellation_requested_at !== null && $booking->status !== 'cancelled';
  $terminalGood = $booking->status === 'confirmed' && ! $cancellationPending;
  $terminalBad = in_array($booking->status, ['refunded', 'failed_needs_review', 'cancelled'], true);
  $canRequestCancellation = $booking->status === 'confirmed' && ! $cancellationPending
      && $booking->flight_departure_date && \Illuminate\Support\Carbon::parse($booking->flight_departure_date)->isFuture();
  // Flight Settings → "Guests can cancel online" off: the guest is pointed to support instead.
  // Off in Flight Settings, or an airline TripJack can't cancel online.
  $cancelViaSupport = $canRequestCancellation && (! \App\Support\FlightSettings::allowGuestCancel() || ! $booking->flightSupportsOnline('cancel'));
  $canRequestCancellation = $canRequestCancellation && ! $cancelViaSupport;
  $pnr = $booking->tripjack_flight_pnr ?? [];
  $ticketNumbers = $booking->tripjack_flight_ticket_numbers ?? [];
@endphp

@if($stillPolling)
<meta http-equiv="refresh" content="5;url={{ route('hotel.booking.confirmation', $booking->reference) }}?polling_since={{ $pollingSince }}">
@endif

@push('styles')
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
@pageStyle('pages/flight-booking-confirmation')
@endpush

@section('content')
<div class="bc-wrap">

  {{-- Messages from actions that redirect here (fare change,
       extras unavailable, …) — previously flashed but never shown. --}}
  @if(session('booking_error'))
    <div class="bc-notice" role="alert">⚠️ {{ session('booking_error') }}</div>
  @endif
  @if(session('booking_success'))
    <div class="bc-notice" role="status" style="border-color:rgba(74,222,128,0.4); color:#bbf7d0;">✓ {{ session('booking_success') }}</div>
  @endif

  @if($paymentFailed)
    <div class="bc-icon-ring bad">⚠️</div>
    <h1 class="bc-title">Payment Not Completed</h1>
    <p class="bc-sub">Your payment could not be completed, so this booking hasn't been confirmed. Nothing has been charged — you can retry payment below.</p>
  @elseif($booking->status === 'refunded')
    <div class="bc-icon-ring bad">⚠️</div>
    <h1 class="bc-title">Booking Failed — Refund Issued</h1>
    <p class="bc-sub">The airline couldn't confirm this booking after payment. We've automatically refunded you in full — it should reflect in your account within 5–7 business days.</p>
  @elseif($booking->status === 'failed_needs_review')
    <div class="bc-icon-ring bad">⚠️</div>
    <h1 class="bc-title">We're Reviewing Your Booking</h1>
    <p class="bc-sub">Something went wrong confirming this booking after payment. Our team has been alerted and will reach out shortly to resolve this, including a refund if needed.</p>
  @elseif($booking->status === 'cancelled')
    <div class="bc-icon-ring bad">⚠️</div>
    <h1 class="bc-title">Booking Cancelled</h1>
    <p class="bc-sub">{{ $booking->guestCancellationMessage() }}</p>
  @elseif($cancellationPending)
    <div class="bc-icon-ring pending">⏳</div>
    <h1 class="bc-title">Cancellation In Progress</h1>
    <p class="bc-sub">We've submitted your cancellation request to the airline. This is processed offline and can take a little while to finalise — this page will show "Booking Cancelled" once it's done. No need to keep refreshing.</p>
    @if($booking->cancellation_requested_at->lt(now()->subMinutes(10)))
    <p class="bc-sub">This is taking longer than usual with the airline — our team has been notified and is following it up. Your refund will be processed automatically as soon as the airline confirms.</p>
    @endif
  @elseif($terminalGood)
    <div class="bc-icon-ring good">✅</div>
    <h1 class="bc-title">Booking Confirmed!</h1>
    <p class="bc-sub">Your payment was successful and your flight is booked. A confirmation email is on its way to you.</p>
  @else
    <div class="bc-icon-ring pending">⏳</div>
    <h1 class="bc-title">Confirming Your Booking…</h1>
    <p class="bc-sub">This can take a few seconds. This page refreshes itself automatically — no need to resubmit anything.</p>
  @endif

  @if($stillPolling)
  <div class="bc-polling-bar"><div class="bc-polling-bar-fill"></div></div>
  <p class="bc-polling-note">Checking again in a few seconds…</p>
  @endif

</div>

<div class="bd-wrap">

  <div class="bd-panel">
    <div class="bd-panel-title">Your Flight</div>
    <div class="bd-route">{{ $booking->flight_route }}</div>
    <div class="bd-stay-grid" style="margin-top:14px;">
      <div>
        <div class="bd-stat-label">Departure</div>
        <div class="bd-stat-value">{{ $booking->flight_departure_date ? \Illuminate\Support\Carbon::parse($booking->flight_departure_date)->format('d M Y') : '—' }}</div>
      </div>
      @if($booking->flight_return_date)
      <div>
        <div class="bd-stat-label">Return</div>
        <div class="bd-stat-value">{{ \Illuminate\Support\Carbon::parse($booking->flight_return_date)->format('d M Y') }}</div>
      </div>
      @endif
      <div>
        <div class="bd-stat-label">Passengers</div>
        <div class="bd-stat-value">{{ $booking->pax_adults }} Adult{{ $booking->pax_adults > 1 ? 's' : '' }}@if($booking->pax_children), {{ $booking->pax_children }} Child(ren) @endif@if($booking->pax_infants), {{ $booking->pax_infants }} Infant(s) @endif</div>
      </div>
    </div>
  </div>

  @if(count($pnr) || count($ticketNumbers))
  <div class="bd-panel">
    <div class="bd-panel-title">PNR & Ticketing</div>
    @foreach($pnr as $segmentKey => $pnrNumber)
    <div class="bc-line"><span>PNR ({{ $segmentKey }})</span><span>{{ $pnrNumber }}</span></div>
    @endforeach
    {{-- Per traveller: [{name, tickets: {"DEL-BOM": "098…"}}]. Bookings
         ticketed before that was stored hold one traveller's
         {"DEL-BOM": "098…"} map — still shown, keyed by sector. --}}
    @foreach($ticketNumbers as $key => $entry)
      @if(is_array($entry))
        @foreach(($entry['tickets'] ?? []) as $sector => $ticketNumber)
        <div class="bc-line"><span>Ticket — {{ $entry['name'] ?? 'Traveller' }}{{ count($entry['tickets']) > 1 ? ' ('.$sector.')' : '' }}</span><span>{{ $ticketNumber }}</span></div>
        @endforeach
      @else
        <div class="bc-line"><span>Ticket ({{ $key }})</span><span>{{ $entry }}</span></div>
      @endif
    @endforeach
  </div>
  @endif

  @if($booking->travelers && $booking->travelers->count())
  <div class="bd-panel">
    <div class="bd-panel-title">Travellers</div>
    @foreach($booking->travelers as $traveler)
    <div class="bc-line"><span>{{ $traveler->full_name }}</span><span style="text-transform:capitalize;">{{ $traveler->traveler_type }}</span></div>
    @endforeach
  </div>
  @endif

  <div class="bd-panel">
    <div class="bd-panel-title">Price Summary</div>
    <div class="bd-price-row total"><span>Total Paid</span><span>{{ $booking->currency }} {{ \App\Support\FlightMoney::format($booking->total_amount) }}</span></div>
  </div>

  @if($booking->vertical === 'flight' && count($booking->flight_partial_amendments ?? []))
  <div class="bd-panel">
    <div class="bd-panel-title">Amendments</div>
    @foreach($booking->flight_partial_amendments as $amendment)
      <div class="bc-line">
        <span>{{ ucwords(strtolower(str_replace('_', ' ', $amendment['type']))) }} &middot; {{ \Illuminate\Support\Carbon::parse($amendment['resolvedAt'])->format('d M Y') }}</span>
        <span>
          @if($amendment['outcome'] === 'REJECTED') Rejected
          @elseif($amendment['outcome'] === 'SUCCESS') Refunded {{ $booking->currency }} {{ \App\Support\FlightMoney::format($amendment['refundAmount']) }}
          @else Processed — refund pending manual review
          @endif
        </span>
      </div>
    @endforeach
  </div>
  @endif

  <div class="bd-panel">
    <div class="bd-panel-title">Booking Details</div>
    <div class="bc-line"><span>Reference</span><span>{{ $booking->reference }}</span></div>
    <div class="bc-line"><span>Booked On</span><span>{{ $booking->created_at->format('d M Y') }}</span></div>
    <div class="bc-line">
      <span>Status</span>
      <span class="bc-status {{ ($terminalBad || $paymentFailed) ? 'bad' : ($terminalGood ? 'good' : 'pending') }}">
        {{ $booking->guestStatusLabel() }}
      </span>
    </div>
  </div>

  @if($terminalGood)
  <div class="bc-next">
    <strong>What happens next:</strong> we'll email you your airline PNR, each passenger's ticket number and your invoice as soon as the airline issues the tickets (usually within minutes). No further action is needed from you.
  </div>
  @endif

  @pageStyle('pages/flight-booking-confirmation-2')

  @if($paymentFailed)
  <div style="margin-top:20px;">
    <a href="{{ route('hotel.payment.show', $booking->reference) }}" class="bca-btn primary">Retry Payment</a>
  </div>
  @endif

  @if($booking->hasETicket() || $booking->hasInvoice())
  <p class="bca-title">Your documents</p>
  <div class="bca-docs">
    @if($booking->hasETicket())
      <a href="{{ route('flight.booking.eticket', $booking->reference) }}" class="bca-btn primary">&#8681; Download E-Ticket</a>
    @endif
    @if($booking->hasInvoice())
      <a href="{{ route('hotel.booking.invoice', $booking->reference) }}" class="bca-btn ghost">&#8681; Download Invoice</a>
    @endif
  </div>
  @endif

  @php
    $showExtras = $booking->vertical === 'flight' && $terminalGood && \App\Support\FlightSettings::allowGuestExtras() && $booking->flightSupportsOnline('extras');
    $showReschedule = $booking->vertical === 'flight' && $terminalGood && $booking->flight_reissued_at === null && \App\Support\FlightSettings::allowGuestReschedule() && $booking->flightSupportsOnline('reschedule');
    $showPolicy = $booking->vertical === 'flight' && $terminalGood;
    // Travel insurance for this flight (TripJack embedded cover), until the guest has bought it.
    $showInsurance = $booking->vertical === 'flight' && $terminalGood && \App\Support\InsuranceSettings::bookingEnabled()
        && collect(\App\Services\InsuranceBookingService::upcomingFlights((int) $booking->user_id))->contains('reference', $booking->reference);
  @endphp
  @if($showExtras || $showReschedule || $showPolicy || $showInsurance || $canRequestCancellation)
  <p class="bca-title">Manage your trip</p>
  <div class="bca-grid">
    @if($showExtras)
      <a href="{{ route('flights.extras.show', $booking->reference) }}" class="bca-card">
        <span class="bca-icon" aria-hidden="true">&#128186;</span>
        <span><b>Add Seats, Meals &amp; Baggage</b><span class="d">Pick a seat, pre-book a meal or add extra bags.</span></span>
      </a>
    @endif
    @if($showReschedule)
      <a href="{{ route('flights.reissue.show', $booking->reference) }}" class="bca-card">
        <span class="bca-icon" aria-hidden="true">&#128197;</span>
        <span><b>Reschedule Flight</b><span class="d">Move your trip to another date or flight.</span></span>
      </a>
    @endif
    @if($showInsurance && \App\Support\InsuranceSettings::pageVisible())
      <a href="{{ route('insurance', \App\Services\InsuranceBookingService::flightSearchQuery($booking)) }}#buy-insurance" class="bca-card">
        <span class="bca-icon" aria-hidden="true">&#128737;</span>
        <span><b>Add Travel Insurance</b><span class="d">Cover medical emergencies, lost bags and delays on this trip.</span></span>
      </a>
    @endif
    @if($showPolicy)
      <a href="{{ route('flights.fare-rules.show', $booking->reference) }}" class="bca-card">
        <span class="bca-icon" aria-hidden="true">&#128203;</span>
        <span><b>Cancellation &amp; Change Policy</b><span class="d">See the charges before you change or cancel.</span></span>
      </a>
    @endif
    @if($canRequestCancellation)
      <a href="{{ route('hotel.booking.cancel.show', $booking->reference) }}" class="bca-card danger">
        <span class="bca-icon" aria-hidden="true">&#10005;</span>
        <span><b>Cancel Booking</b><span class="d">Cancel this trip and see your refund amount.</span></span>
      </a>
    @endif
  </div>
  @endif

  @if($cancelViaSupport)
  <p style="margin-top:16px; text-align:center; font-family:'Jost',sans-serif; font-size:13px; color:rgba(255,255,255,0.6);">
    Need to cancel or change this booking? {{ \App\Support\FlightSettings::contactUsMessage() }}
  </p>
  @endif

  <div class="bca-links">
    <a href="{{ route('flights.search') }}">&#9992; Search more flights</a>
    <a href="{{ route('history') }}">&#8592; Back to my trips</a>
  </div>

</div>
@endsection
