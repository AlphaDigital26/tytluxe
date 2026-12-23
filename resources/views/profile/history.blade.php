@extends('layouts.frontend')

@section('meta_title', 'My Trips | TYT Luxe')
@section('meta_description', 'Your hotel, flight, package and cruise bookings with TYT Luxe.')

@section('content')

<!-- Profile Hero Section -->
<section class="profile-hero" style="background-image: linear-gradient(to bottom, rgba(0,0,0,0.4), rgba(0,0,0,1)), url('{{ asset('assets/images/Carousel.webp') }}');">
    <div class="profile-hero-inner">
        <div class="profile-avatar-container">
            <img src="https://ui-avatars.com/api/?name={{ urlencode(auth()->user()->name) }}&color=c9a84c&background=111&size=120" alt="{{ auth()->user()->name }}" class="profile-avatar">
        </div>
        <h1 class="profile-name">{{ auth()->user()->name }}</h1>
    </div>
</section>

<!-- Profile Content Section -->
<section class="profile-content-section">

    <div class="history-container">
        <div class="history-grid">
            
                {{-- Category sidebar: filters every section (trips and enquiries) by type. --}}
                @php
                    $allBookings = $upcomingBookings->concat($pastBookings);
                    $userEnquiries = auth()->user()->enquiries()->with('package')->latest()->get();
                    $categories = [
                        'all' => ['All', 'fa-layer-group'],
                        'hotel' => ['Hotels', 'fa-hotel'],
                        'flight' => ['Flights', 'fa-plane'],
                        'cab' => ['Cabs', 'fa-taxi'],
                        'insurance' => ['Insurance', 'fa-shield-halved'],
                        'package' => ['Packages', 'fa-mountain-sun'],
                        'cruise' => ['Cruises', 'fa-ship'],
                    ];
                    $countFor = fn ($key) => $key === 'all'
                        ? $allBookings->count() + $userEnquiries->count()
                        : $allBookings->where('vertical', $key)->count() + $userEnquiries->where('vertical', $key)->count();
                    $tagFor = fn ($vertical) => $categories[$vertical] ?? ['Booking', 'fa-suitcase'];
                    $flightImage = '/assets/images/stock/photo-1436491865332-7a61a109cc05-700.webp';

                    // Everything the "View Details" popup shows, worded for the booking's type.
                    $detailsFor = function ($booking, string $title, string $location, string $imageUrl, string $guestsLabel) {
                        $day = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('D, d M Y') : null;
                        $clock = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('H:i') : null;
                        $money = fn ($v) => $v ? number_format((float) $v, 2) : null;
                        $isFlight = $booking->vertical === 'flight';

                        $facts = [];
                        if ($isFlight) {
                            $facts[] = ['Departure', $day($booking->flight_departure_date ?? $booking->check_in) ?? '—', 'calendar'];
                            if ($booking->flight_return_date) {
                                $facts[] = ['Return', $day($booking->flight_return_date), 'calendar'];
                            }
                            $facts[] = ['Travellers', $guestsLabel.($booking->pax_infants ? ', '.$booking->pax_infants.' Infant'.($booking->pax_infants > 1 ? 's' : '') : ''), 'people'];
                            if ($booking->flight_cabin_class) {
                                $facts[] = ['Cabin', ucwords(strtolower(str_replace('_', ' ', $booking->flight_cabin_class))), 'seat'];
                            }
                        } else {
                            $in = $booking->check_in ? \Carbon\Carbon::parse($booking->check_in) : null;
                            $out = $booking->check_out ? \Carbon\Carbon::parse($booking->check_out) : null;
                            $facts[] = [$booking->vertical === 'hotel' ? 'Check-in' : 'Starts', $day($in) ?? '—', 'calendar'];
                            if ($out && ! $out->isSameDay($in)) {
                                $facts[] = [$booking->vertical === 'hotel' ? 'Check-out' : 'Ends', $day($out), 'calendar'];
                            }
                            $facts[] = ['Guests', $guestsLabel, 'people'];
                            if ($booking->roomType?->name) {
                                $facts[] = ['Room', $booking->roomType->name, 'bed'];
                            } elseif ($in && $out && $in->diffInDays($out) > 0) {
                                $n = (int) $in->diffInDays($out);
                                $facts[] = ['Stay', $n.' night'.($n > 1 ? 's' : ''), 'moon'];
                            }
                        }

                        $flights = $isFlight ? collect($booking->flight_itinerary['segments'] ?? [])->map(fn ($s) => [
                            'airline' => ($s['airline'] ?? '') ?: ($s['airlineCode'] ?? ''),
                            'number' => trim(($s['airlineCode'] ?? '').' '.($s['flightNo'] ?? '')),
                            'from' => $s['from'] ?? '', 'fromCity' => $s['fromCity'] ?? '',
                            'to' => $s['to'] ?? '', 'toCity' => $s['toCity'] ?? '',
                            'departs' => $clock($s['departs'] ?? null), 'arrives' => $clock($s['arrives'] ?? null),
                            'date' => $day($s['departs'] ?? null),
                        ])->values()->all() : [];

                        $pnr = $isFlight ? collect($booking->tripjack_flight_pnr ?? [])->flatten()->filter()->unique()->implode(', ') : '';

                        return [
                            'reference' => $booking->reference,
                            'vertical' => $booking->vertical,
                            'title' => $title,
                            'location' => $isFlight
                                ? (['ONEWAY' => 'One way', 'RETURN' => 'Round trip', 'MULTI_CITY' => 'Multi-city'][strtoupper((string) $booking->flight_journey_type)] ?? 'Flight')
                                    .($booking->flight_international === null ? '' : ($booking->flight_international ? ' · International' : ' · Domestic'))
                                : $location,
                            'imageUrl' => $isFlight ? '/assets/images/stock/photo-1436491865332-7a61a109cc05-700.webp' : $imageUrl,
                            'status' => $booking->guestStatusLabel(),
                            'statusRaw' => $booking->status,
                            'facts' => $facts,
                            'flights' => $flights,
                            'pnr' => $pnr ?: null,
                            'baseLabel' => match ($booking->vertical) { 'flight' => 'Base fare', 'hotel' => 'Room charges', default => 'Base price' },
                            'total' => $money($booking->total_amount),
                            'baseAmount' => $money($booking->hotelPriceLines()['room']),
                            'taxAmount' => $money($booking->hotelPriceLines()['taxes']),
                            'discountAmount' => (float) $booking->discount_amount > 0 ? $money($booking->discount_amount) : null,
                            'currency' => $booking->currency === 'INR' || ! $booking->currency ? '₹' : $booking->currency.' ',
                            'leadGuestName' => $booking->lead_guest_name,
                            'guestEmail' => $booking->guest_email,
                            'guestPhone' => $booking->guest_phone,
                            'specialRequests' => $booking->special_requests,
                            'cancellationReason' => $booking->guestCancellationMessage(),
                            'policy' => $booking->guestCancellationPolicy(),
                            'invoiceUrl' => $booking->hasInvoice() ? route('hotel.booking.invoice', $booking->reference) : null,
                            'eticketUrl' => $booking->hasETicket() ? route('flight.booking.eticket', $booking->reference) : null,
                        ];
                    };
                @endphp
            <aside class="history-sidebar">
                <p class="history-sidebar-label">My Bookings</p>
                <div class="history-tabs" role="tablist" aria-label="Booking type" aria-orientation="vertical">
                    @foreach($categories as $key => [$label, $icon])
                        <button type="button" role="tab" class="history-tab {{ $key === 'all' ? 'active' : '' }}" data-filter="{{ $key }}" aria-selected="{{ $key === 'all' ? 'true' : 'false' }}">
                            <i class="fa-solid {{ $icon }}"></i> <span class="history-tab-label">{{ $label }}</span>
                            <span class="history-tab-count">{{ $countFor($key) }}</span>
                        </button>
                    @endforeach
                </div>
            </aside>

            <!-- MAIN COLUMN -->
            <div class="history-main">

                <!-- Upcoming Journeys -->
                <div class="history-section-title">
                    <h2>Upcoming Journeys</h2>
                </div>
                
                <div class="history-filter-group" data-empty-text="upcoming">
                @forelse($upcomingBookings as $booking)
                <div class="journey-card" data-vertical="{{ $booking->vertical }}">
                    @php
                        $imageUrl = '/assets/images/stock/photo-1512453979798-5ea266f8880c-600.webp';
                        $title = 'Booking ' . $booking->reference;
                        $location = '';
                        if ($booking->vertical === 'hotel' && $booking->hotel) {
                            $title = $booking->hotel->title;
                            $location = $booking->hotel->destination ? $booking->hotel->destination->name : '';
                            if ($booking->hotel->images->count() > 0) {
                                $imageUrl = str_starts_with($booking->hotel->images->first()->image_path, 'http') ? $booking->hotel->images->first()->image_path : Storage::disk('public')->url($booking->hotel->images->first()->image_path);
                            }
                        } elseif ($booking->vertical === 'package' && $booking->package) {
                            $title = $booking->package->title;
                            $location = $booking->package->destination ? $booking->package->destination->name : '';
                            $imageUrl = $booking->package->hero_image_url;
                        } elseif ($booking->vertical === 'flight') {
                            $title = 'Flight: ' . $booking->flight_route;
                            $imageUrl = $flightImage;
                        } elseif ($booking->vertical === 'cab') {
                            $title = 'Cab: ' . $booking->flight_route;
                        } elseif ($booking->vertical === 'insurance') {
                            $title = 'Travel Insurance: ' . ($booking->insurance_details['label'] ?? '');
                        }

                        $guestsLabel = $booking->pax_adults . ' Adult' . ($booking->pax_adults > 1 ? 's' : '');
                        if ($booking->pax_children) {
                            $guestsLabel .= ', ' . $booking->pax_children . ' Children';
                        }

                        $modalData = $detailsFor($booking, $title, $location, $imageUrl, $guestsLabel);

                        // Same eligibility rule BookingController@showCancellation enforces
                        // server-side — kept in sync so the button only appears when the
                        // cancel page would actually let the guest through.
                        $canCancel = $booking->vertical === 'package'
                            ? \App\Services\PackageBookingService::guestCanCancel($booking)
                            : ($booking->vertical === 'cab' ? \App\Services\CabBookingService::guestCanCancel($booking) : ($booking->vertical === 'insurance' ? \App\Services\InsuranceBookingService::guestCanCancel($booking) : $booking->status === 'confirmed'
                                && filled($booking->tripjack_booking_id)
                                && $booking->cancellation_requested_at === null
                                && ($booking->vertical === 'flight' ? \App\Support\FlightSettings::allowGuestCancel() && $booking->flightSupportsOnline('cancel') : \App\Support\HotelSettings::allowGuestCancel())));
                        // The popup's own Cancel button: same rule as the card's.
                        $modalData['cancelUrl'] = $canCancel ? route('hotel.booking.cancel.show', $booking->reference) : null;
                    @endphp
                    <img src="{{ $imageUrl }}" alt="{{ $title }}" class="journey-img">
                    <div class="journey-content">
                        <div class="journey-header">
                            <span>
                                <span class="history-type-tag"><i class="fa-solid {{ $tagFor($booking->vertical)[1] }}"></i> {{ \Illuminate\Support\Str::singular($tagFor($booking->vertical)[0]) }}</span>
                                <span class="status-badge">{{ $booking->guestStatusLabel() }}</span>
                            </span>
                            <span>
                                @if($booking->check_in && $booking->check_out)
                                    {{ \Carbon\Carbon::parse($booking->check_in)->format('M d') }} - {{ \Carbon\Carbon::parse($booking->check_out)->format('M d, Y') }}
                                @elseif($booking->check_in)
                                    {{ \Carbon\Carbon::parse($booking->check_in)->format('M d, Y') }}
                                @endif
                            </span>
                        </div>
                        <h3>{{ $title }}</h3>
                        <div class="journey-location">
                            @if($location)
                                <svg viewBox="0 0 24 24"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5s1.12-2.5 2.5-2.5 2.5 1.12 2.5 2.5-1.12 2.5-2.5 2.5z"/></svg>
                                {{ $location }}
                            @endif
                        </div>
                        <div class="journey-actions">
                            @if(in_array($booking->vertical, ['package', 'cab', 'insurance'], true))
                                <a href="{{ route('hotel.booking.confirmation', $booking->reference) }}" class="btn btn-primary journey-btn">View Details</a>
                                @if($booking->packageBalanceDue() && config('company.package_online_booking'))
                                    <a href="{{ route('package.balance', $booking->reference) }}" class="btn btn-primary journey-btn">Pay Balance</a>
                                @endif
                            @else
                                <button type="button" class="btn btn-primary journey-btn booking-details-trigger" data-booking='{{ json_encode($modalData, JSON_HEX_APOS | JSON_HEX_QUOT) }}'>View Details</button>
                            @endif
                            @if($canCancel)
                                <a href="{{ route('hotel.booking.cancel.show', $booking->reference) }}" class="journey-btn-cancel">Cancel Booking</a>
                            @endif
                        </div>
                    </div>
                </div>
                @empty
                @endforelse
                    <p class="history-empty" style="padding: 10px; color: #666;">You have no upcoming <span class="history-empty-type">journeys</span>.</p>
                </div>

                <!-- Enquiries -->
                <div class="history-section-title">
                    <h2>Your Enquiries</h2>
                </div>

                <div class="concierge-list history-filter-group">
                    @forelse($userEnquiries as $enquiry)
                        <div class="concierge-item" data-vertical="{{ $enquiry->vertical }}">
                            <div class="concierge-icon">
                                <i class="fa-solid fa-clipboard-list" style="font-size: 24px; color: var(--primary);"></i>
                            </div>
                            <div class="concierge-info">
                                @php
                                    $enqPackage = $enquiry->packageOrNull();
                                    $enqStage = [
                                        'new' => 'Sent — our expert will contact you shortly',
                                        'contacted' => 'We have contacted you',
                                        'quoted' => 'Quote sent',
                                        'converted' => 'Booked',
                                        'closed' => 'Closed',
                                    ][$enquiry->status] ?? ucfirst((string) $enquiry->status);
                                @endphp
                                <div class="concierge-title">
                                    @if($enqPackage)
                                        Enquiry: @if($enqPackage->is_active)<a href="{{ route('package.details', $enqPackage->slug) }}" style="color: inherit;">{{ $enqPackage->title }}</a>@else{{ $enqPackage->title }}@endif
                                    @else
                                        Enquiry for {{ ucfirst($enquiry->vertical) }}
                                    @endif
                                </div>
                                <div class="concierge-desc">
                                    ENQ-{{ $enquiry->id }} &bull; {{ $enqStage }}
                                    &bull; Sent {{ $enquiry->created_at?->format('d M Y') }}
                                    @if($enquiry->travel_date_from)
                                    &bull; Travel: {{ \Carbon\Carbon::parse($enquiry->travel_date_from)->format('d M Y') }}
                                    @endif
                                </div>
                            </div>
                        </div>
                    @empty
                    @endforelse
                    <p class="history-empty" style="padding: 10px; color: #666;">You have no <span class="history-empty-type"></span>enquiries yet.</p>
                </div>

                <!-- Past Journeys -->
                <div class="history-section-title">
                    <h2>Past Journeys</h2>
                </div>
                
                <div class="past-journeys-grid history-filter-group">
                    @forelse($pastBookings as $booking)
                        @php
                            $imageUrl = '/assets/images/stock/photo-1476514525535-07fb3b4ae5f1-600.webp';
                            $title = 'Booking ' . $booking->reference;
                            $location = '';
                            if ($booking->vertical === 'hotel' && $booking->hotel) {
                                $title = $booking->hotel->title;
                                $location = $booking->hotel->destination ? $booking->hotel->destination->name : '';
                                if ($booking->hotel->images->count() > 0) {
                                    $imageUrl = str_starts_with($booking->hotel->images->first()->image_path, 'http') ? $booking->hotel->images->first()->image_path : Storage::disk('public')->url($booking->hotel->images->first()->image_path);
                                }
                            } elseif ($booking->vertical === 'package' && $booking->package) {
                                $title = $booking->package->title;
                                $location = $booking->package->destination ? $booking->package->destination->name : '';
                                $imageUrl = $booking->package->hero_image_url;
                            } elseif ($booking->vertical === 'flight') {
                                $title = 'Flight: ' . $booking->flight_route;
                                $imageUrl = $flightImage;
                            } elseif ($booking->vertical === 'cab') {
                                $title = 'Cab: ' . $booking->flight_route;
                            } elseif ($booking->vertical === 'insurance') {
                                $title = 'Travel Insurance: ' . ($booking->insurance_details['label'] ?? '');
                            }

                            $guestsLabel = $booking->pax_adults . ' Adult' . ($booking->pax_adults > 1 ? 's' : '');
                            if ($booking->pax_children) {
                                $guestsLabel .= ', ' . $booking->pax_children . ' Children';
                            }

                            $modalData = $detailsFor($booking, $title, $location, $imageUrl, $guestsLabel);
                        @endphp
                        <div class="past-card" data-vertical="{{ $booking->vertical }}">
                            <img src="{{ $imageUrl }}" alt="{{ $title }}" class="past-img">
                            <div class="past-content">
                                <div class="journey-header">
                                    <span>
                                        <span class="history-type-tag"><i class="fa-solid {{ $tagFor($booking->vertical)[1] }}"></i> {{ \Illuminate\Support\Str::singular($tagFor($booking->vertical)[0]) }}</span>
                                        <span class="status-badge" style="background: var(--white-10); color: var(--white-60); border: 1px solid var(--border-color);">{{ $booking->guestStatusLabel() }}</span>
                                    </span>
                                    <span>
                                        @if($booking->check_in)
                                            {{ \Carbon\Carbon::parse($booking->check_in)->format('M Y') }}
                                        @endif
                                    </span>
                                </div>
                                <h3 style="font-size: 20px;">{{ $title }}</h3>
                                <div class="journey-location" style="margin-bottom: 0;">
                                    @if($location)
                                        <svg viewBox="0 0 24 24"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5s1.12-2.5 2.5-2.5 2.5 1.12 2.5 2.5-1.12 2.5-2.5 2.5z"/></svg>
                                        {{ $location }}
                                    @endif
                                </div>
                                @if($booking->vertical === 'insurance')
                                    {{-- Cover may still be running: the policy page has the certificates. --}}
                                    <a href="{{ route('hotel.booking.confirmation', $booking->reference) }}" class="btn btn-primary journey-btn" style="margin-top: 14px;">View Details</a>
                                @else
                                <button type="button" class="btn btn-primary journey-btn booking-details-trigger" style="margin-top: 14px;" data-booking='{{ json_encode($modalData, JSON_HEX_APOS | JSON_HEX_QUOT) }}'>View Details</button>
                                @endif
                            </div>
                        </div>
                    @empty
                    @endforelse
                    <p class="history-empty" style="padding: 10px; color: #666; grid-column: 1 / -1;">You have no past <span class="history-empty-type">journeys</span>.</p>
                </div>

            </div>
        </div>



    </div>
</section>

<!-- Booking Details Popup: filled by history.js from the card's data-booking.
     Phones: a sheet from the bottom with the buttons pinned under it. -->
<div id="bdModalBackdrop" class="bd-modal-backdrop" inert>
  <div class="bd-modal-card" role="dialog" aria-modal="true" aria-labelledby="bdModalTitle">
    <div class="bd-modal-head">
      <img id="bdModalImg" src="" alt="" aria-hidden="true">
      <button type="button" class="bd-modal-close" id="bdModalCloseBtn" aria-label="Close">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
      </button>
      <div class="bd-modal-head-text">
        <span class="bd-modal-status" id="bdModalStatus"></span>
        <h3 id="bdModalTitle"></h3>
        <p id="bdModalLocation"></p>
      </div>
    </div>

    <div class="bd-modal-body">
      <div class="bd-modal-refbar">
        <div>
          <div class="bd-modal-label">Booking reference</div>
          <div class="bd-modal-refcode" id="bdModalRef">—</div>
        </div>
        <div id="bdModalPnrWrap" hidden>
          <div class="bd-modal-label">Airline PNR</div>
          <div class="bd-modal-refcode" id="bdModalPnr">—</div>
        </div>
        <button type="button" class="bd-modal-copy" id="bdModalCopy">Copy</button>
      </div>

      <div class="bd-modal-notice" id="bdModalNotice" hidden></div>

      {{-- The one line that matters when cancelling: free until when, or not refundable. --}}
      <div class="bd-strip" id="bdStrip" hidden>
        <span class="bd-strip-icon" id="bdStripIcon" aria-hidden="true"></span>
        <div class="bd-strip-text">
          <p class="bd-strip-title" id="bdStripTitle"></p>
          <p class="bd-strip-sub" id="bdStripSub"></p>
        </div>
        <a href="#" class="bd-strip-cancel" id="bdStripCancel" hidden>Cancel booking</a>
      </div>

      <div class="bd-tabs" role="tablist" aria-label="Booking sections" id="bdTabs">
        <button type="button" role="tab" class="bd-tab" id="bdTab-overview" data-tab="overview" aria-controls="bdPanel-overview">Overview</button>
        <button type="button" role="tab" class="bd-tab" id="bdTab-cancel" data-tab="cancel" aria-controls="bdPanel-cancel">Cancellation<span class="bd-tab-long"> &amp; refund</span></button>
        <button type="button" role="tab" class="bd-tab" id="bdTab-terms" data-tab="terms" aria-controls="bdPanel-terms">Terms</button>
        <button type="button" role="tab" class="bd-tab" id="bdTab-payment" data-tab="payment" aria-controls="bdPanel-payment">Payment</button>
      </div>

      <div class="bd-panel" role="tabpanel" id="bdPanel-overview" aria-labelledby="bdTab-overview">
        <div class="bd-modal-flights" id="bdModalFlights" hidden></div>
        <div class="bd-modal-facts" id="bdModalFacts"></div>
        <div class="bd-modal-section" id="bdModalGuestSection" hidden>
          <div class="bd-modal-section-title">Booked by</div>
          <div class="bd-modal-value" id="bdModalGuestName">—</div>
          <div class="bd-modal-subvalue" id="bdModalGuestContact"></div>
        </div>
        <div class="bd-modal-section" id="bdModalRequestSection" hidden>
          <div class="bd-modal-section-title">Special requests</div>
          <div class="bd-modal-subvalue" id="bdModalRequestText"></div>
        </div>
      </div>

      <div class="bd-panel" role="tabpanel" id="bdPanel-cancel" aria-labelledby="bdTab-cancel" hidden>
        <div class="bd-cards" id="bdCards" hidden></div>
        <div class="bd-bar-wrap" id="bdBarWrap" hidden>
          <div class="bd-bar" id="bdBar"></div>
          <div class="bd-ticks" id="bdTicks"></div>
        </div>
        <div class="bd-ptable" id="bdPTableWrap" hidden>
          <div class="bd-ptable-scroll">
            <table>
              <thead><tr><th scope="col">Cancellation on or after</th><th scope="col">Cancellation on or before</th><th scope="col">Cancellation charges</th><th scope="col">You get back</th></tr></thead>
              <tbody id="bdPTableRows"></tbody>
            </table>
          </div>
          <ul class="bd-ptable-notes" id="bdPTableNotes"></ul>
        </div>
        <details class="bd-rules">
          <summary>How refunds work</summary>
          <ul id="bdRules"></ul>
          <p class="bd-rules-links">
            <a href="{{ route('cancellation') }}" id="bdPolicyLink" target="_blank" rel="noopener">Full cancellation &amp; refund policy</a>
            <a href="{{ route('terms') }}" target="_blank" rel="noopener">Terms &amp; conditions</a>
          </p>
        </details>
      </div>

      <div class="bd-panel" role="tabpanel" id="bdPanel-terms" aria-labelledby="bdTab-terms" hidden>
        {{-- The hotel's own rules from TripJack's booking details, then our general hotel terms. --}}
        <div id="bdInstructions"></div>
        <div class="bd-terms" id="bdTermsWrap">
          <h4 class="bd-terms-title">Terms &amp; conditions</h4>
          <ul id="bdTerms"></ul>
        </div>
      </div>

      <div class="bd-panel" role="tabpanel" id="bdPanel-payment" aria-labelledby="bdTab-payment" hidden>
        <div id="bdModalPriceRows"></div>
        <div class="bd-modal-price-row bd-modal-price-total" id="bdModalTotalWrap" hidden>
          <span id="bdModalTotalLabel">Total paid</span><span id="bdModalTotal">—</span>
        </div>
      </div>
    </div>

    <div class="bd-modal-foot">
      <a href="{{ route('contact') }}" class="bd-modal-help">Need help with this booking?</a>
      <div class="bd-modal-actions">
        <a href="#" id="bdFootCancel" class="bd-modal-btn bd-modal-btn--ghost bd-foot-cancel" hidden>Cancel booking</a>
        <a href="#" id="bdModalETicketLink" class="bd-modal-btn bd-modal-btn--ghost" hidden>E-Ticket</a>
        <a href="#" id="bdModalInvoiceLink" class="bd-modal-btn" hidden>Download invoice</a>
      </div>
    </div>
  </div>
</div>

@pageStyle('profile/history')

@pageScript('profile/history')
@endsection
