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
                    $userEnquiries = auth()->user()->enquiries;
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
                        } elseif ($booking->vertical === 'cab') {
                            $title = 'Cab: ' . $booking->flight_route;
                        } elseif ($booking->vertical === 'insurance') {
                            $title = 'Travel Insurance: ' . ($booking->insurance_details['label'] ?? '');
                        }

                        $guestsLabel = $booking->pax_adults . ' Adult' . ($booking->pax_adults > 1 ? 's' : '');
                        if ($booking->pax_children) {
                            $guestsLabel .= ', ' . $booking->pax_children . ' Children';
                        }

                        $modalData = [
                            'reference' => $booking->reference,
                            'title' => $title,
                            'location' => $location,
                            'imageUrl' => $imageUrl,
                            'status' => $booking->guestStatusLabel(),
                            'statusRaw' => $booking->status,
                            'checkIn' => $booking->check_in ? \Carbon\Carbon::parse($booking->check_in)->format('d M Y') : null,
                            'checkOut' => $booking->check_out ? \Carbon\Carbon::parse($booking->check_out)->format('d M Y') : null,
                            'guests' => $guestsLabel,
                            'roomType' => $booking->roomType->name ?? null,
                            'total' => $booking->total_amount ? number_format($booking->total_amount, 2) : null,
                            'baseAmount' => $booking->base_amount ? number_format($booking->base_amount, 2) : null,
                            'taxAmount' => $booking->tax_amount ? number_format($booking->tax_amount, 2) : null,
                            'discountAmount' => $booking->discount_amount ? number_format($booking->discount_amount, 2) : null,
                            'currency' => $booking->currency,
                            'leadGuestName' => $booking->lead_guest_name,
                            'guestEmail' => $booking->guest_email,
                            'guestPhone' => $booking->guest_phone,
                            'specialRequests' => $booking->special_requests,
                            'cancellationReason' => $booking->guestCancellationMessage(),
                            'invoiceUrl' => $booking->hasInvoice() ? route('hotel.booking.invoice', $booking->reference) : null,
                            'eticketUrl' => $booking->hasETicket() ? route('flight.booking.eticket', $booking->reference) : null,
                        ];

                        // Same eligibility rule BookingController@showCancellation enforces
                        // server-side — kept in sync so the button only appears when the
                        // cancel page would actually let the guest through.
                        $canCancel = $booking->vertical === 'package'
                            ? \App\Services\PackageBookingService::guestCanCancel($booking)
                            : ($booking->vertical === 'cab' ? \App\Services\CabBookingService::guestCanCancel($booking) : ($booking->vertical === 'insurance' ? \App\Services\InsuranceBookingService::guestCanCancel($booking) : $booking->status === 'confirmed'
                                && filled($booking->tripjack_booking_id)
                                && $booking->cancellation_requested_at === null
                                && ($booking->vertical === 'flight' ? \App\Support\FlightSettings::allowGuestCancel() && $booking->flightSupportsOnline('cancel') : \App\Support\HotelSettings::allowGuestCancel())));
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
                                @if($booking->packageBalanceDue())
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
                                <div class="concierge-title">Enquiry for {{ ucfirst($enquiry->vertical) }}</div>
                                <div class="concierge-desc">
                                    Status: {{ ucfirst($enquiry->status) }} 
                                    @if($enquiry->travel_date_from)
                                    &bull; Travel Date: {{ \Carbon\Carbon::parse($enquiry->travel_date_from)->format('M d, Y') }}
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
                            } elseif ($booking->vertical === 'cab') {
                                $title = 'Cab: ' . $booking->flight_route;
                            } elseif ($booking->vertical === 'insurance') {
                                $title = 'Travel Insurance: ' . ($booking->insurance_details['label'] ?? '');
                            }

                            $guestsLabel = $booking->pax_adults . ' Adult' . ($booking->pax_adults > 1 ? 's' : '');
                            if ($booking->pax_children) {
                                $guestsLabel .= ', ' . $booking->pax_children . ' Children';
                            }

                            $modalData = [
                                'reference' => $booking->reference,
                                'title' => $title,
                                'location' => $location,
                                'imageUrl' => $imageUrl,
                                'status' => $booking->guestStatusLabel(),
                                'statusRaw' => $booking->status,
                                'checkIn' => $booking->check_in ? \Carbon\Carbon::parse($booking->check_in)->format('d M Y') : null,
                                'checkOut' => $booking->check_out ? \Carbon\Carbon::parse($booking->check_out)->format('d M Y') : null,
                                'guests' => $guestsLabel,
                                'roomType' => $booking->roomType->name ?? null,
                                'total' => $booking->total_amount ? number_format($booking->total_amount, 2) : null,
                                'baseAmount' => $booking->base_amount ? number_format($booking->base_amount, 2) : null,
                                'taxAmount' => $booking->tax_amount ? number_format($booking->tax_amount, 2) : null,
                                'discountAmount' => $booking->discount_amount ? number_format($booking->discount_amount, 2) : null,
                                'currency' => $booking->currency,
                                'leadGuestName' => $booking->lead_guest_name,
                                'guestEmail' => $booking->guest_email,
                                'guestPhone' => $booking->guest_phone,
                                'specialRequests' => $booking->special_requests,
                                'cancellationReason' => $booking->guestCancellationMessage(),
                                'invoiceUrl' => $booking->hasInvoice() ? route('hotel.booking.invoice', $booking->reference) : null,
                                'eticketUrl' => $booking->hasETicket() ? route('flight.booking.eticket', $booking->reference) : null,
                            ];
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

<!-- Booking Details Popup -->
<div id="bdModalBackdrop" class="bd-modal-backdrop" inert>
  <div class="bd-modal-card" role="dialog" aria-modal="true" aria-labelledby="bdModalTitle">
    <button type="button" class="bd-modal-close" id="bdModalCloseBtn" aria-label="Close">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
    </button>
    <div class="bd-modal-img-wrap">
      <img id="bdModalImg" src="" alt="">
      <div class="bd-modal-img-overlay">
        <span class="bd-modal-status" id="bdModalStatus"></span>
        <h3 id="bdModalTitle"></h3>
        <p id="bdModalLocation"></p>
      </div>
    </div>
    <div class="bd-modal-body">
      <div class="bd-modal-grid">
        <div class="bd-modal-stat">
          <div class="bd-modal-stat-icon">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-6.5 8-12.5A8 8 0 004 9.5C4 15.5 12 22 12 22z"/><circle cx="12" cy="9.5" r="2.5"/></svg>
          </div>
          <div>
            <div class="bd-modal-label">Check-in</div>
            <div class="bd-modal-value" id="bdModalCheckin">—</div>
          </div>
        </div>
        <div class="bd-modal-stat">
          <div class="bd-modal-stat-icon">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-6.5 8-12.5A8 8 0 004 9.5C4 15.5 12 22 12 22z"/><circle cx="12" cy="9.5" r="2.5"/></svg>
          </div>
          <div>
            <div class="bd-modal-label">Check-out</div>
            <div class="bd-modal-value" id="bdModalCheckout">—</div>
          </div>
        </div>
        <div class="bd-modal-stat">
          <div class="bd-modal-stat-icon">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>
          </div>
          <div>
            <div class="bd-modal-label">Guests</div>
            <div class="bd-modal-value" id="bdModalGuests">—</div>
          </div>
        </div>
        <div class="bd-modal-stat" id="bdModalRoomWrap" hidden>
          <div class="bd-modal-stat-icon">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7v11m0-11a2 2 0 012-2h4a2 2 0 012 2m-8 0h18M9 7v11m9-11v11m0-11a2 2 0 012 2v9"/></svg>
          </div>
          <div>
            <div class="bd-modal-label">Room Type</div>
            <div class="bd-modal-value" id="bdModalRoom">—</div>
          </div>
        </div>
      </div>

      <div class="bd-modal-section" id="bdModalGuestSection" hidden>
        <div class="bd-modal-section-title">Booking Contact</div>
        <div class="bd-modal-value" id="bdModalGuestName">—</div>
        <div class="bd-modal-subvalue" id="bdModalGuestContact"></div>
      </div>

      <div class="bd-modal-section" id="bdModalRequestSection" hidden>
        <div class="bd-modal-section-title">Special Requests</div>
        <div class="bd-modal-subvalue" id="bdModalRequestText"></div>
      </div>

      <div class="bd-modal-section" id="bdModalCancelSection" hidden>
        <div class="bd-modal-section-title">Cancellation Note</div>
        <div class="bd-modal-subvalue" id="bdModalCancelText"></div>
      </div>

      <div class="bd-modal-section" id="bdModalPriceSection" hidden>
        <div class="bd-modal-section-title">Price Breakdown</div>
        <div class="bd-modal-price-row" id="bdModalBaseRow" hidden>
          <span>Room Charges</span><span id="bdModalBaseValue">—</span>
        </div>
        <div class="bd-modal-price-row" id="bdModalTaxRow" hidden>
          <span>Taxes &amp; Fees</span><span id="bdModalTaxValue">—</span>
        </div>
        <div class="bd-modal-price-row bd-modal-price-discount" id="bdModalDiscountRow" hidden>
          <span>Discount</span><span id="bdModalDiscountValue">—</span>
        </div>
      </div>

      <div class="bd-modal-footer">
        <div id="bdModalTotalWrap" hidden>
          <div class="bd-modal-label" id="bdModalTotalLabel">Total Paid</div>
          <div class="bd-modal-total" id="bdModalTotal">—</div>
        </div>
        <a href="#" id="bdModalETicketLink" class="bd-modal-btn" hidden>
          Download E-Ticket
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3v12m0 0l-4-4m4 4l4-4M4 19h16"/></svg>
        </a>
        <a href="#" id="bdModalInvoiceLink" class="bd-modal-btn" hidden>
          Download Invoice
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3v12m0 0l-4-4m4 4l4-4M4 19h16"/></svg>
        </a>
      </div>
      <div class="bd-modal-ref" id="bdModalRef"></div>
    </div>
  </div>
</div>

@pageStyle('profile/history')

@pageScript('profile/history')
@endsection
