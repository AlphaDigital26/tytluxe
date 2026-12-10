@extends('layouts.frontend')

@section('meta_title', 'Booking Confirmation | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@php
  // Payment now happens before TripJack's Book call, so $booking->status is
  // the reliable source of truth — payment_failed/refunded/failed_needs_review
  // have no corresponding $liveStatus at all (no tripjack_booking_id exists
  // yet, or the booking was refunded after a late TripJack failure).
  $paymentFailed = $booking->status === 'payment_failed';
  // A cancellation can sit as TripJack's CANCELLATION_PENDING for days before
  // it resolves offline — status stays 'confirmed' the whole time, so this
  // has to be its own branch rather than folded into $terminalGood.
  $cancellationPending = $booking->cancellation_requested_at !== null && $booking->status !== 'cancelled';
  $terminalGood = $booking->status === 'confirmed' && ! $cancellationPending;
  $terminalBad = in_array($booking->status, ['refunded', 'failed_needs_review', 'cancelled'], true);
  $canRequestCancellation = $booking->status === 'confirmed' && ! $cancellationPending
      && $booking->check_in && \Illuminate\Support\Carbon::parse($booking->check_in)->isFuture();
  // Hotel Settings → "Guests can cancel online" off: point the guest to support instead.
  $cancelViaSupport = $canRequestCancellation && ! \App\Support\HotelSettings::allowGuestCancel();
  $canRequestCancellation = $canRequestCancellation && ! $cancelViaSupport;
@endphp

@if($stillPolling)
<meta http-equiv="refresh" content="5;url={{ route('hotel.booking.confirmation', $booking->reference) }}?polling_since={{ $pollingSince }}">
@endif

@push('styles')
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
@pageStyle('pages/booking-confirmation')
@endpush

@section('content')
<div class="bc-wrap">

  {{-- Step completion bar --}}
  <div class="tyt-stepper" style="display:flex; align-items:center; gap:0; margin-bottom:36px; font-family:'Jost',sans-serif; font-size:11px; font-weight:600; letter-spacing:0.08em; text-transform:uppercase; max-width:480px; margin-left:auto; margin-right:auto;">
    <div style="display:flex; align-items:center; gap:8px; color:rgba(255,255,255,0.35);">
      <span style="width:22px; height:22px; border-radius:50%; background:rgba(255,255,255,0.1); border:1px solid rgba(255,255,255,0.2); display:flex; align-items:center; justify-content:center; font-size:10px; flex-shrink:0;">✓</span>
      <span class="tyt-stepper-label">Choose Room</span>
    </div>
    <div class="tyt-stepper-connector" style="flex:1; height:1px; background:rgba(201,168,76,0.3); margin:0 12px; min-width:14px;"></div>
    <div style="display:flex; align-items:center; gap:8px; color:rgba(255,255,255,0.35);">
      <span style="width:22px; height:22px; border-radius:50%; background:rgba(255,255,255,0.1); border:1px solid rgba(255,255,255,0.2); display:flex; align-items:center; justify-content:center; font-size:10px; flex-shrink:0;">✓</span>
      <span class="tyt-stepper-label">Guest Details</span>
    </div>
    <div class="tyt-stepper-connector" style="flex:1; height:1px; background:rgba(201,168,76,0.3); margin:0 12px; min-width:14px;"></div>
    <div style="display:flex; align-items:center; gap:8px; color:{{ $terminalGood ? '#4ade80' : ($terminalBad ? '#f3a3a3' : '#c9a84c') }};">
      <span style="width:22px; height:22px; border-radius:50%; background:{{ $terminalGood ? 'rgba(74,222,128,0.12)' : ($terminalBad ? 'rgba(220,80,80,0.08)' : 'rgba(201,168,76,0.1)') }}; border:1px solid {{ $terminalGood ? '#4ade80' : ($terminalBad ? '#f3a3a3' : '#c9a84c') }}; display:flex; align-items:center; justify-content:center; font-size:10px; flex-shrink:0;">{{ $terminalGood ? '✓' : ($terminalBad ? '!' : '3') }}</span>
      <span class="tyt-stepper-label">Confirmed</span>
    </div>
  </div>

  @if($paymentFailed)
    <div class="bc-icon-ring bad">⚠️</div>
    <h1 class="bc-title">Payment Not Completed</h1>
    <p class="bc-sub">Your payment could not be completed, so this booking hasn't been confirmed. Nothing has been charged — you can retry payment below.</p>
  @elseif($booking->status === 'refunded')
    <div class="bc-icon-ring bad">⚠️</div>
    <h1 class="bc-title">Booking Failed — Refund Issued</h1>
    <p class="bc-sub">The hotel couldn't confirm this booking after payment. We've automatically refunded you in full — it should reflect in your account within 5–7 business days.</p>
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
    <p class="bc-sub">We've submitted your cancellation request to the hotel. Some cancellations are processed offline and can take a little while to finalise — this page will show "Booking Cancelled" once it's done. No need to keep refreshing.</p>
  @elseif($booking->status === 'pending_confirmation')
    <div class="bc-icon-ring pending">⏳</div>
    <h1 class="bc-title">Awaiting Hotel Confirmation</h1>
    <p class="bc-sub">Your payment was successful and the booking has been sent to the hotel, which hasn't confirmed it yet. We keep checking automatically and will email you once it's confirmed — if the hotel can't confirm, you'll be refunded in full.</p>
  @elseif($terminalGood)
    <div class="bc-icon-ring good">✅</div>
    <h1 class="bc-title">Booking Confirmed!</h1>
    <p class="bc-sub">Your payment was successful and your room is booked. A confirmation email is on its way to you.</p>
  @else
    <div class="bc-icon-ring pending">⏳</div>
    <h1 class="bc-title">Confirming Your Payment…</h1>
    <p class="bc-sub">This can take a few seconds. This page refreshes itself automatically — no need to resubmit anything.</p>
  @endif

  @if($stillPolling)
  <div class="bc-polling-bar"><div class="bc-polling-bar-fill"></div></div>
  <p class="bc-polling-note">Checking again in a few seconds…</p>
  @endif

</div>

@php
  // diffInDays() returns a float — comparing that against the int 1 with
  // !== always fails (1.0 !== 1), which was silently breaking the "1 Night"
  // vs "2 Nights" singular/plural check below. Cast once here.
  $nights = ($booking->check_in && $booking->check_out)
      ? (int) \Illuminate\Support\Carbon::parse($booking->check_in)->diffInDays(\Illuminate\Support\Carbon::parse($booking->check_out))
      : null;
  $heroImage = $booking->hotel?->images?->first()?->image_path;
  if ($heroImage && ! str_starts_with($heroImage, 'http')) {
      $heroImage = \Illuminate\Support\Facades\Storage::disk('public')->url($heroImage);
  }
@endphp

<div class="bd-wrap">

  @if($heroImage)
  <div class="bd-hero">
    <img src="{{ $heroImage }}" alt="{{ $booking->hotel?->title }}">
    <div class="bd-hero-caption">
      <h2>{{ $booking->hotel?->title }}</h2>
      @if($booking->hotel?->address)
      <p>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5s1.12-2.5 2.5-2.5 2.5 1.12 2.5 2.5-1.12 2.5-2.5 2.5z"/></svg>
        {{ $booking->hotel->address }}
      </p>
      @endif
    </div>
  </div>
  @endif

  <div class="bd-grid">
    {{-- ── Main column ─────────────────────────────────────────────── --}}
    <div>

      <div class="bd-panel">
        <div class="bd-panel-title">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
          Your Stay
        </div>
        <div class="bd-stay-dates">
          <div>
            <div class="bd-stat-label">Check-in</div>
            <div class="bd-stat-value">{{ \Illuminate\Support\Carbon::parse($booking->check_in)->format('d M Y') }}</div>
          </div>
          @if($nights !== null)
          <div class="bd-stay-duration" aria-hidden="true">
            <span>{{ $nights }} Night{{ $nights !== 1 ? 's' : '' }}</span>
            <div class="bd-stay-duration-line"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/></svg></div>
          </div>
          @endif
          <div style="text-align:right;">
            <div class="bd-stat-label">Check-out</div>
            <div class="bd-stat-value">{{ \Illuminate\Support\Carbon::parse($booking->check_out)->format('d M Y') }}</div>
          </div>
        </div>

        <div class="bd-stay-grid" style="margin-top:20px;">
          <div>
            <div class="bd-stat-label">Guests</div>
            <div class="bd-stat-value">{{ $booking->pax_adults }} Adult{{ $booking->pax_adults > 1 ? 's' : '' }}@if($booking->pax_children), {{ $booking->pax_children }} Child(ren) @endif</div>
          </div>
        </div>

        @if($booking->roomType)
        <div class="bd-room-name">{{ $booking->roomType->name }}</div>
        @if(is_array($booking->roomType->inclusions) && count($booking->roomType->inclusions))
        <div class="bd-chip-row">
          @foreach($booking->roomType->inclusions as $inclusion)
          <span class="bd-chip">{{ $inclusion }}</span>
          @endforeach
        </div>
        @endif
        @elseif($booking->room_name)
        <div class="bd-room-name">{{ $booking->room_name }}</div>
        @endif
        @if($booking->meal_basis)
        <div class="bd-chip-row" style="margin-top:8px;"><span class="bd-chip">{{ $booking->meal_basis }}</span></div>
        @endif
      </div>

      <div class="bd-panel">
        <div class="bd-panel-title">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>
          Guests
        </div>
        @foreach($booking->travelers as $traveler)
        <div class="bd-guest-row">
          <div class="bd-guest-avatar">{{ strtoupper(substr($traveler->full_name, 0, 1)) }}</div>
          <div>
            <div class="bd-guest-name">{{ $traveler->full_name }}</div>
            <div class="bd-guest-tag">{{ $traveler->traveler_type }}</div>
          </div>
        </div>
        @endforeach
      </div>

      @if($booking->special_requests)
      <div class="bd-panel">
        <div class="bd-panel-title">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>
          Special Requests
        </div>
        <p class="bd-note">{{ $booking->special_requests }}</p>
      </div>
      @endif

      @if($booking->hotel)
      <div class="bd-panel">
        <div class="bd-panel-title">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6"/></svg>
          Hotel Information
        </div>
        @if($booking->hotel->address)
        <div class="bd-addr">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5s1.12-2.5 2.5-2.5 2.5 1.12 2.5 2.5-1.12 2.5-2.5 2.5z"/></svg>
          <span>
            {{ $booking->hotel->address }}
            @if($booking->hotel->lat && $booking->hotel->lng)
            <a class="bd-map-link" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query={{ $booking->hotel->lat }},{{ $booking->hotel->lng }}">
              View on map →
            </a>
            @endif
          </span>
        </div>
        @endif

        @if($booking->hotel->amenities && $booking->hotel->amenities->count())
        {{-- How many chips actually fit per row depends on each chip's text
             width and the viewport, so a fixed PHP cutoff (used to be a flat
             10) can't reliably land "+N more" at the end of row 3 — some
             combinations spilled it onto its own 4th row. JS below measures
             the real rendered rows and hides/reveals chips accordingly. --}}
        <div class="bd-chip-row" style="margin-top:16px;" data-bd-amenity-row>
          @foreach($booking->hotel->amenities as $amenity)
          <span class="bd-chip">{{ $amenity->name }}</span>
          @endforeach
          <button type="button" class="bd-chip bd-chip-more" data-bd-amenity-toggle hidden
                  style="cursor:pointer; border:1px solid rgba(201,168,76,0.35); color:var(--gold); background:rgba(201,168,76,0.08); font-family:'Jost',sans-serif;">
          </button>
        </div>
        @endif

        <div class="bd-times-row">
          <div>
            <div class="bd-stat-label">Check-in Time</div>
            <div class="bd-stat-value">{{ $booking->hotel->check_in_time }}</div>
          </div>
          <div>
            <div class="bd-stat-label">Check-out Time</div>
            <div class="bd-stat-value">{{ $booking->hotel->check_out_time }}</div>
          </div>
        </div>
      </div>
      @endif

    </div>

    {{-- ── Sidebar ──────────────────────────────────────────────────── --}}
    <div class="bd-sidebar-sticky">

      <div class="bd-panel">
        <div class="bd-panel-title">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
          Price Summary
        </div>
        <div class="bd-price-row"><span>Base Amount</span><span>{{ $booking->currency }} {{ number_format($booking->base_amount, 2) }}</span></div>
        @if($booking->tax_amount > 0)
        <div class="bd-price-row"><span>Taxes & Fees</span><span>{{ $booking->currency }} {{ number_format($booking->tax_amount, 2) }}</span></div>
        @endif
        @if($booking->discount_amount > 0)
        <div class="bd-price-row discount"><span>Discount</span><span>&minus; {{ $booking->currency }} {{ number_format($booking->discount_amount, 2) }}</span></div>
        @endif
        <div class="bd-price-row total"><span>Total Paid</span><span>{{ $booking->currency }} {{ number_format($booking->total_amount, 2) }}</span></div>
      </div>

      <div class="bd-panel">
        <div class="bd-panel-title">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 12l2 2 4-4M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
          Booking Details
        </div>
        <div class="bc-line"><span>Reference</span><span>{{ $booking->reference }}</span></div>
        @if($booking->hotel_confirmation_number)
        <div class="bc-line"><span>Hotel Confirmation No.</span><span>{{ $booking->hotel_confirmation_number }}</span></div>
        @endif
        <div class="bc-line"><span>Booked On</span><span>{{ $booking->created_at->format('d M Y') }}</span></div>
        @if($booking->tripjack_hold_expires_at)
        <div class="bc-line"><span>Hold Expires</span><span>{{ \Illuminate\Support\Carbon::parse($booking->tripjack_hold_expires_at)->format('d M Y, h:i A') }}</span></div>
        @endif
        <div class="bc-line">
          <span>Status</span>
          <span class="bc-status {{ ($terminalBad || $paymentFailed) ? 'bad' : ($terminalGood ? 'good' : 'pending') }}">
            {{ $booking->guestStatusLabel() }}
          </span>
        </div>
      </div>

      @if($terminalGood)
      <div class="bc-next">
        <strong>What happens next:</strong> we've emailed your booking details and invoice to {{ $booking->guest_email }}. No further action is needed from you.
      </div>
      @endif

      @if($booking->hasInvoice())
      <div style="margin-top:16px;">
        <a href="{{ route('hotel.booking.invoice', $booking->reference) }}"
           style="display:flex; align-items:center; justify-content:center; gap:8px; padding:13px 24px; border-radius:100px;
                  background:rgba(255,255,255,0.06); border:1px solid rgba(255,255,255,0.15); color:#fff;
                  font-family:'Jost',sans-serif; font-size:12.5px; font-weight:600; letter-spacing:0.06em;
                  text-transform:uppercase; text-decoration:none; transition:all 0.28s ease;"
           onmouseover="this.style.background='rgba(255,255,255,0.12)'" onmouseout="this.style.background='rgba(255,255,255,0.06)'">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4M7 10l5 5 5-5M12 15V3"/></svg>
          Download Invoice
        </a>
      </div>
      @endif

      @if($canRequestCancellation)
      <div style="margin-top:16px;">
        <a href="{{ route('hotel.booking.cancel.show', $booking->reference) }}"
           style="display:flex; align-items:center; justify-content:center; gap:8px; padding:13px 24px; border-radius:100px;
                  background:transparent; border:1px solid rgba(220,80,80,0.35); color:#f3a3a3;
                  font-family:'Jost',sans-serif; font-size:12px; font-weight:600; letter-spacing:0.06em;
                  text-transform:uppercase; text-decoration:none; transition:all 0.28s ease;"
           onmouseover="this.style.background='rgba(220,80,80,0.08)'" onmouseout="this.style.background='transparent'">
          Cancel Booking
        </a>
      </div>
      @endif

      @if($cancelViaSupport)
      <p style="margin-top:16px; text-align:center; font-family:'Jost',sans-serif; font-size:13px; color:rgba(255,255,255,0.6);">{{ \App\Support\HotelSettings::contactUsMessage() }}</p>
      @endif

      @if($paymentFailed)
      <div style="margin-top:16px;">
        <a href="{{ route('hotel.payment.show', $booking->reference) }}"
           style="display:flex; align-items:center; justify-content:center; gap:8px; padding:15px 24px; border-radius:100px;
                  background:linear-gradient(90deg, #c9a84c, #e8c96b); color:#0d0d0d;
                  font-family:'Jost',sans-serif; font-size:12.5px; font-weight:800; letter-spacing:0.1em;
                  text-transform:uppercase; text-decoration:none;">
          Retry Payment
        </a>
      </div>
      @endif

      {{-- Post-confirmation navigation — users shouldn't be stranded --}}
      <div style="display:flex; flex-direction:column; gap:10px; margin-top:16px;">
        <a href="{{ route('hotels') }}"
           style="display:flex; align-items:center; justify-content:center; gap:8px; padding:13px 24px; border-radius:100px;
                  background:rgba(201,168,76,0.12); border:1px solid rgba(201,168,76,0.3); color:#c9a84c;
                  font-family:'Jost',sans-serif; font-size:12.5px; font-weight:600; letter-spacing:0.08em;
                  text-transform:uppercase; text-decoration:none; transition:all 0.28s ease;"
           onmouseover="this.style.background='rgba(201,168,76,0.2)'" onmouseout="this.style.background='rgba(201,168,76,0.12)'">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
          Browse More Hotels
        </a>
        <a href="{{ route('history') }}"
           style="display:flex; align-items:center; justify-content:center; gap:8px; padding:13px 24px; border-radius:100px;
                  background:transparent; border:1px solid rgba(255,255,255,0.15); color:rgba(255,255,255,0.55);
                  font-family:'Jost',sans-serif; font-size:12.5px; font-weight:500; letter-spacing:0.08em;
                  text-transform:uppercase; text-decoration:none; transition:all 0.28s ease;"
           onmouseover="this.style.borderColor='rgba(255,255,255,0.35)'; this.style.color='rgba(255,255,255,0.85)'"
           onmouseout="this.style.borderColor='rgba(255,255,255,0.15)'; this.style.color='rgba(255,255,255,0.55)'">
          Back to My Trips
        </a>
      </div>

    </div>
  </div>
</div>

@push('scripts')
@pageScript('pages/booking-confirmation')
@endpush
@endsection
