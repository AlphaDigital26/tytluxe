@extends('layouts.frontend')

@section('meta_title', ($package->title ?? 'Travel Package') . ' — Get a Quote | TYT Luxe')
@section('meta_description', \Illuminate\Support\Str::limit('Book the ' . ($package->title ?? 'luxury travel package') . ' with Take Your Trip (TYT Luxe): curated itinerary, handpicked stays and personal service.', 155))

@section('og_image', \App\Support\StructuredData::url($package->hero_image_url) ?? asset('assets/images/og-image.jpg'))
@section('schema')
{{ \App\Support\StructuredData::render(\App\Support\StructuredData::package($package), \App\Support\StructuredData::breadcrumbs([['Home', route('home')], ['Packages', route('packages')], [$package->title, route('package.details', $package->slug)]])) }}
@endsection

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com" />
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,400;1,600&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />

@pageStyle('pages/package-details')
@endpush

@section('content')
@php
    $heroImage = $package->hero_image_url;

    // Reviews are only for guests who have fully paid for this package.
    $hasBooked = $package->canBeReviewedBy(auth()->id());

    $publishedReviews = isset($package->reviews)
        ? $package->reviews->where('is_published', true)
        : collect();

    // Online booking (group tours the client switched on in the admin).
    $onlineBooking = $package->acceptsOnlineBooking();
    $bookableDepartures = $onlineBooking ? $package->bookableDepartures() : collect();
    $priceOptions = $package->priceOptions();
@endphp

{{-- ===== HERO ===== --}}
<section class="pd-hero" id="overview">
  <div class="pd-hero-bg" style="background-image: url('{{ $heroImage }}');"></div>
  <div class="pd-hero-overlay"></div>
  <div class="pd-hero-content">
    <a href="{{ route('packages') }}" class="pd-back-btn">
      <i class="fa-solid fa-arrow-left"></i> All Packages
    </a>
    @if($package->hero_eyebrow)
      <div class="pd-eyebrow">{{ $package->hero_eyebrow }}</div>
    @elseif($package->destination)
      <div class="pd-eyebrow">{{ $package->destination->name }}</div>
    @endif
    <h1 class="pd-hero-title">{!! nl2br(e($package->title)) !!}</h1>
    @if (session('error'))
        <div style="background: rgba(192, 57, 43, 0.9); color: white; padding: 15px 20px; border-radius: 8px; margin-bottom: 20px; font-family: 'Jost', sans-serif; font-weight: 500;">
            <i class="fas fa-exclamation-triangle" style="margin-right: 8px;"></i> {{ session('error') }}
        </div>
    @endif
    <div class="pd-hero-pills">
      @if($package->duration_nights)
        <div class="pd-pill"><i class="fa-regular fa-moon"></i> {{ $package->duration_nights }} Night{{ $package->duration_nights > 1 ? 's' : '' }}</div>
        <div class="pd-pill"><i class="fa-solid fa-sun"></i> {{ $package->duration_nights + 1 }} Days</div>
      @endif
      @if(!empty($package->departure_from))
        <div class="pd-pill"><i class="fa-solid fa-bus"></i> {{ is_array($package->departure_from) ? implode(', ', $package->departure_from) : $package->departure_from }} Departure</div>
      @endif
      @if($package->meals_info)
        <div class="pd-pill"><i class="fa-solid fa-utensils"></i> {{ $package->meals_info }}</div>
      @endif
      @if($package->price_from)
        <div class="pd-pill gold-pill"><i class="fa-solid fa-indian-rupee-sign"></i> Starting &#8377;{{ number_format($package->price_from, 0) }}</div>
      @endif
    </div>
  </div>
</section>

{{-- ===== STICKY NAV ===== --}}
<nav class="pd-sticky-nav">
  <div class="pd-sticky-nav-inner">
    <a href="#overview" class="pd-nav-link active">Overview</a>
    @if($package->itineraryDays && $package->itineraryDays->count() > 0)
      <a href="#itinerary" class="pd-nav-link">Itinerary</a>
    @endif
    @if($package->stays->isNotEmpty())
      <a href="#stays" class="pd-nav-link">Stays</a>
    @endif
    @if($package->flights->isNotEmpty())
      <a href="#flights" class="pd-nav-link">Flights</a>
    @endif
    @if(filled($package->departure_note) || $package->departures->isNotEmpty())
      <a href="#dates" class="pd-nav-link">Dates</a>
    @endif
    @if($package->inclusions && $package->inclusions->count() > 0)
      <a href="#inclusions" class="pd-nav-link">Inclusions</a>
    @endif
    <a href="#booking" class="pd-nav-link">Booking</a>
    <a href="#contact" class="pd-nav-link">Contact</a>
    @if($package->images && $package->images->count() > 0)
      <a href="#gallery" class="pd-nav-link">Gallery</a>
    @endif
  </div>
</nav>

{{-- ===== MAIN CONTENT ===== --}}
<div class="pd-page">
  <div class="pd-container">
    <div class="pd-layout">

      {{-- ===== LEFT / MAIN ===== --}}
      <div>

        {{-- ABOUT --}}
        <div class="pd-section" id="about">
          <div class="pd-section-label">Discover</div>
          <h2 class="pd-section-title">About <em>{{ $package->title }}</em></h2>
          <div class="pd-about-text">
            {!! nl2br(e($package->description)) !!}
          </div>

          @if($package->highlights && $package->highlights->count() > 0)
            <div class="pd-highlights">
              @foreach($package->highlights as $hl)
                <div class="pd-highlight-card">
                  <div class="pd-highlight-icon"><i class="{{ $hl->icon }}"></i></div>
                  <div class="pd-highlight-title">{{ $hl->title }}</div>
                  <div class="pd-highlight-desc">{{ $hl->description }}</div>
                </div>
              @endforeach
            </div>
          @endif
        </div>

        {{-- ITINERARY --}}
        @if($package->itineraryDays && $package->itineraryDays->count() > 0)
          <div class="pd-section" id="itinerary">
            <div class="pd-section-label">Day by Day</div>
            <h2 class="pd-section-title">Your <em>Itinerary</em></h2>
            <div class="pd-itinerary">
              @foreach($package->itineraryDays as $day)
                <div class="pd-day-card">
                  <div class="pd-day-left">
                    <div class="pd-day-num-wrap">
                      <span>{{ $day->day_number == 0 ? 'DEP' : 'DAY ' . $day->day_number }}</span>
                    </div>
                    <div class="pd-day-line"></div>
                  </div>
                  <div class="pd-day-right">
                    <div class="pd-day-tag">{{ $day->day_number == 0 ? 'Departure' : 'Day ' . $day->day_number }}</div>
                    <div class="pd-day-title">{{ $day->title }}</div>
                    <div class="pd-day-body">{{ $day->description }}</div>
                    @if($day->chips && count($day->chips) > 0)
                      <div class="pd-day-chips">
                        @foreach($day->chips as $chip)
                          <div class="pd-day-chip"><i class="fa-solid fa-location-pin"></i> {{ $chip }}</div>
                        @endforeach
                      </div>
                    @endif
                  </div>
                </div>
              @endforeach
            </div>
          </div>
        @endif

        {{-- WHERE YOU'LL STAY — the package's hotels/camps in trip order
             (admin: package → "Hotels & Stays" tab). --}}
        @if($package->stays->isNotEmpty())
          @php
            $stayNights = $package->stays->sum('nights');
            $stayPlaces = $package->stays->map(fn ($s) => $s->displayLocation())->filter()->unique(fn ($p) => mb_strtolower($p))->values();
            $stayDays = \App\Models\PackageStay::dayPlan($package->stays->values()->all());
          @endphp
          <div class="pd-section" id="stays">
            <div class="pd-section-label">Your Hotels</div>
            <h2 class="pd-section-title">Where You'll <em>Stay</em></h2>
            <p class="pd-stay-summary">{{ collect([
              $package->stays->count().' '.($package->stays->count() === 1 ? 'stay' : 'stays'),
              $stayNights ? $stayNights.' '.($stayNights === 1 ? 'night' : 'nights') : null,
              $stayPlaces->implode(', ') ?: null,
            ])->filter()->implode(' · ') }}</p>
            <div class="pd-stays">
              @foreach($package->stays->values() as $i => $stay)
                @php
                  $photo = $stay->imageUrl();
                  $stars = $stay->displayStars();
                  $url = $stay->hotelUrl();
                @endphp
                <article class="pd-stay">
                  <div class="pd-stay-photo">
                    {{-- Icon underneath: shows when there is no photo or its link is broken. --}}
                    <div class="pd-stay-photo-empty"><i class="fa-solid {{ $stay->stay_type === 'camp' ? 'fa-campground' : 'fa-hotel' }}"></i></div>
                    @if($photo)
                      <img src="{{ $photo }}" alt="{{ $stay->displayName() }}" loading="lazy" onerror="this.remove()">
                    @endif
                    @if($stay->nights)
                      <span class="pd-stay-nights">{{ $stay->nights }} {{ $stay->nights === 1 ? 'NIGHT' : 'NIGHTS' }}</span>
                    @endif
                  </div>
                  <div class="pd-stay-body">
                    <div class="pd-stay-top">
                      <span class="pd-stay-type">{{ $stay->typeLabel() }}</span>
                      @if($stars)
                        <span class="pd-stay-stars" aria-label="{{ $stars }} star">{{ str_repeat('★', $stars) }}</span>
                      @endif
                    </div>
                    <div class="pd-stay-name">{{ $stay->displayName() }}</div>
                    @if($stay->or_similar)
                      <div class="pd-stay-similar">Subject to availability</div>
                    @endif
                    @if($place = $stay->displayLocation())
                      <div class="pd-stay-place"><i class="fa-solid fa-location-dot"></i>{{ $place }}</div>
                    @endif
                    @php
                      $checkIn = $stay->checkInTime();
                      $checkOut = $stay->checkOutTime();
                    @endphp
                    @php
                      $days = $stayDays[$i] ?? null;
                      $dayLabel = $stay->stayDatesLabel($days);
                    @endphp
                    @if($stay->check_in_date)
                      {{-- Dates picked: one clear check-in / check-out row, each with its time. --}}
                      <div class="pd-stay-dates">
                        <div class="pd-stay-date">
                          <span class="pd-stay-date-label">Check-in</span>
                          <span class="pd-stay-date-val">{{ $stay->check_in_date->format('D, j M') }}@if($checkIn) <small>· {{ $checkIn }}</small>@endif</span>
                        </div>
                        @if($stay->check_out_date)
                          <i class="fa-solid fa-arrow-right-long pd-stay-date-arrow" aria-hidden="true"></i>
                          <div class="pd-stay-date">
                            <span class="pd-stay-date-label">Check-out</span>
                            <span class="pd-stay-date-val">{{ $stay->check_out_date->format('D, j M') }}@if($checkOut) <small>· {{ $checkOut }}</small>@endif</span>
                          </div>
                        @endif
                      </div>
                      @php
                        $dayLabel = $checkIn = $checkOut = null;
                      @endphp
                    @endif
                    @if($dayLabel || $stay->room_type || $stay->meal_plan || $checkIn || $checkOut)
                      <div class="pd-stay-facts">
                        @if($dayLabel)<span class="pd-stay-fact"><i class="fa-regular fa-calendar"></i> {{ $dayLabel }}</span>@endif
                        @if($stay->room_type)<span class="pd-stay-fact"><i class="fa-solid fa-bed"></i> {{ $stay->room_type }}</span>@endif
                        @if($stay->meal_plan)<span class="pd-stay-fact"><i class="fa-solid fa-utensils"></i> {{ $stay->meal_plan }}</span>@endif
                        @if($checkIn)<span class="pd-stay-fact"><i class="fa-solid fa-right-to-bracket"></i> Check-in {{ $checkIn }}</span>@endif
                        @if($checkOut)<span class="pd-stay-fact"><i class="fa-solid fa-right-from-bracket"></i> Check-out {{ $checkOut }}</span>@endif
                      </div>
                    @endif
                    @if($stay->note)
                      <div class="pd-stay-note">{{ $stay->note }}</div>
                    @endif
                    @if($url)
                      <a href="{{ $url }}" class="pd-stay-link" target="_blank" rel="noopener">View hotel <i class="fa-solid fa-arrow-right-long"></i></a>
                    @endif
                  </div>
                </article>
              @endforeach
            </div>
          </div>
        @endif

        {{-- YOUR FLIGHTS — flights the package includes, in trip order
             (admin: package → "Flights" tab). --}}
        @if($package->flights->isNotEmpty())
          <div class="pd-section" id="flights">
            <div class="pd-section-label">Getting There</div>
            <h2 class="pd-section-title">Your <em>Flights</em></h2>
            <p class="pd-stay-summary">{{ $package->flights->count() }} {{ $package->flights->count() === 1 ? 'flight' : 'flights' }} included</p>
            <div class="pd-flights">
              @foreach($package->flights as $flight)
                <article class="pd-flight">
                  @php $segments = $flight->segments(); $round = count($segments) > 1; @endphp
                  <div class="pd-flight-head">
                    <span class="pd-flight-leg">{{ strtoupper($flight->legLabel()) }}</span>
                    @if(! $round && filled($flight->day_number))<span class="pd-flight-day">Day {{ $flight->day_number }}</span>@endif
                    @if($flight->airline || (! $round && $flight->flight_number))
                      <span class="pd-flight-airline">{{ collect([$flight->airline, $round ? null : $flight->flight_number])->filter()->implode(' · ') }}</span>
                    @endif
                  </div>
                  @foreach($segments as $seg)
                    <div class="pd-flight-route">
                      <div class="pd-flight-end">
                        <div class="pd-flight-code">{{ $seg['from'] }}</div>
                        @if($seg['fromCity'])<div class="pd-flight-city">{{ $seg['fromCity'] }}</div>@endif
                        @if($seg['departs'])<div class="pd-flight-time">{{ $seg['departs'] }}</div>@endif
                      </div>
                      <div class="pd-flight-mid">
                        @if($round && (filled($seg['day']) || $seg['number']))<span class="pd-flight-meta">{{ collect([filled($seg['day']) ? 'Day '.$seg['day'] : null, $seg['number']])->filter()->implode(' · ') }}</span>@endif
                        @if($seg['duration'])<span>{{ $seg['duration'] }}</span>@endif
                        <div class="pd-flight-line"><i class="fa-solid fa-plane"></i></div>
                        @if($seg['stops'])<span>{{ $seg['stops'] }}</span>@endif
                      </div>
                      <div class="pd-flight-end pd-flight-end--to">
                        <div class="pd-flight-code">{{ $seg['to'] }}</div>
                        @if($seg['toCity'])<div class="pd-flight-city">{{ $seg['toCity'] }}</div>@endif
                        @if($seg['arrives'])<div class="pd-flight-time">{{ $seg['arrives'] }}@if($seg['nextDay'])<sup>+1</sup>@endif</div>@endif
                      </div>
                    </div>
                  @endforeach
                  @if($flight->cabin || $flight->cabin_bag || $flight->checkin_bag)
                    <div class="pd-stay-facts pd-flight-facts">
                      @if($flight->cabin)<span class="pd-stay-fact"><i class="fa-solid fa-couch"></i> {{ $flight->cabin }}</span>@endif
                      @if($flight->cabin_bag)<span class="pd-stay-fact"><i class="fa-solid fa-suitcase-rolling"></i> Cabin {{ $flight->cabin_bag }}</span>@endif
                      @if($flight->checkin_bag)<span class="pd-stay-fact"><i class="fa-solid fa-suitcase"></i> Check-in {{ $flight->checkin_bag }}</span>@endif
                    </div>
                  @endif
                </article>
              @endforeach
            </div>
            <p class="pd-flight-note">Flight times are indicative and may change. Exact flights are confirmed when you book.</p>
          </div>
        @endif

        {{-- TRAVEL DATES — one card per departure: upcoming first, then past ones
             faded as "Booking closed". Month buttons show one month at a time. --}}
        @php
          [$future, $past] = $package->departures->filter(fn ($d) => $d->start_date)->partition(fn ($d) => $d->start_date->gte(today()));
          $allDates = $future->sortBy('start_date')->values()->concat($past->sortByDesc('start_date')->values());
          $months = $allDates->groupBy(fn ($d) => $d->start_date->format('M Y'));
          $firstMonth = $months->keys()->first();
          $fromPrice = $priceOptions ? min(array_column($priceOptions, 'price')) : (float) $package->price_from;
        @endphp
        @if(filled($package->departure_note))
          {{-- Weekly packages: the admin's one sentence instead of the calendar. --}}
          <div class="pd-section" id="dates">
            <div class="pd-section-label">Plan Your Trip</div>
            <h2 class="pd-section-title">Travel <em>Dates</em></h2>
            <div class="pd-dep-note">
              <i class="fa-regular fa-calendar-check"></i>
              <span>{{ $package->departure_note }}</span>
            </div>
          </div>
        @elseif($allDates->isNotEmpty())
          <div class="pd-section" id="dates">
            <div class="pd-section-label">Plan Your Trip</div>
            <h2 class="pd-section-title">Travel <em>Dates</em></h2>

            @if($months->count() > 1)
              <div class="pd-month-chips" role="tablist" aria-label="Choose a month">
                @foreach($months as $month => $list)
                  <button type="button" role="tab" class="pd-month-chip {{ $month === $firstMonth ? 'active' : '' }}" data-month="{{ \Illuminate\Support\Str::slug($month) }}" aria-selected="{{ $month === $firstMonth ? 'true' : 'false' }}">{{ $month }}</button>
                @endforeach
              </div>
            @endif

            <div class="pd-departures">
              @foreach($allDates as $date)
                @php
                  $start = $date->start_date;
                  $end = $date->end_date;
                  $nights = $end ? $start->diffInDays($end) : null;
                  $open = $onlineBooking && $date->isOpenForBooking();
                  $left = $onlineBooking ? $date->seatsLeft() : null;
                  $total = $date->total_seats;
                  $isPast = $start->lt(today());
                  $soldOut = ! $isPast && $left === 0;
                  $closed = $isPast || ($onlineBooking && ! $soldOut && ! $open);
                  $fillPct = ($total && $left !== null) ? max(6, min(100, round(($total - $left) / $total * 100))) : null;
                  $price = $fromPrice + (float) $date->extra_price;
                @endphp
                <div class="pd-dep {{ $soldOut || $closed ? 'is-off' : '' }}" data-month="{{ \Illuminate\Support\Str::slug($start->format('M Y')) }}" @if($months->count() > 1 && $start->format('M Y') !== $firstMonth) hidden @endif>
                  <div class="pd-dep-cal">
                    <span class="pd-dep-mon">{{ $start->format('M') }}</span>
                    <span class="pd-dep-day">{{ $start->format('d') }}</span>
                    <span class="pd-dep-dow">{{ $start->format('D') }}</span>
                  </div>

                  <div class="pd-dep-info">
                    <div class="pd-dep-range">
                      {{ $start->format('D, d M') }} <i class="fa-solid fa-arrow-right-long"></i> {{ $end?->format('D, d M') }}
                    </div>
                    <div class="pd-dep-tags">
                      @if($nights)<span><i class="fa-regular fa-moon"></i> {{ $nights }}N / {{ $nights + 1 }}D</span>@endif
                      @if((float) $date->extra_price > 0 && ! $closed)<span class="pd-dep-peak"><i class="fa-solid fa-fire"></i> Peak date</span>@endif
                      @if($soldOut)<span class="pd-dep-bad">Sold out</span>
                      @elseif($closed)<span class="pd-dep-bad">Booking closed</span>
                      @elseif($left !== null && $left <= 5)<span class="pd-dep-hot">Only {{ $left }} seat{{ $left === 1 ? '' : 's' }} left</span>
                      @elseif($left !== null)<span>{{ $left }} seats left</span>
                      @endif
                    </div>
                    @if($fillPct !== null && ! $closed)
                      <div class="pd-dep-bar" title="{{ $total - $left }} of {{ $total }} seats booked"><span style="width: {{ $fillPct }}%"></span></div>
                    @endif
                  </div>

                  <div class="pd-dep-cta">
                    @if($onlineBooking && $price > 0 && ! $closed && ! $soldOut)
                      <div class="pd-dep-price"><small>from</small> &#8377;{{ number_format($price, 0) }}<small>/person</small></div>
                    @endif
                    @if($open)
                      <a href="{{ route('package.checkout', ['slug' => $package->slug, 'departure' => $date->id]) }}" class="pd-dep-btn">Select</a>
                    @elseif(! $onlineBooking && ! $isPast)
                      <button type="button" class="pd-dep-btn pd-dep-btn-ghost js-pkg-enquire" data-date="{{ $start->format('Y-m-d') }}">Enquire</button>
                    @endif
                  </div>
                </div>
              @endforeach
            </div>
            @if($months->count() > 1)
              <script>
                document.querySelectorAll('.pd-month-chip').forEach(function (chip) {
                  chip.addEventListener('click', function () {
                    document.querySelectorAll('.pd-month-chip').forEach(function (c) {
                      c.classList.toggle('active', c === chip);
                      c.setAttribute('aria-selected', c === chip ? 'true' : 'false');
                    });
                    document.querySelectorAll('.pd-dep').forEach(function (d) { d.hidden = d.dataset.month !== chip.dataset.month; });
                  });
                });
              </script>
            @endif
          </div>
        @endif

        {{-- INCLUSIONS & EXCLUSIONS --}}
        @if(($package->inclusions && $package->inclusions->count() > 0) || ($package->exclusions && $package->exclusions->count() > 0))
          <div class="pd-section" id="inclusions">
            <div class="pd-section-label">What's Covered</div>
            <h2 class="pd-section-title">Inclusions & <em>Exclusions</em></h2>
            <div class="pd-inc-exc">
              @if($package->inclusions && $package->inclusions->count() > 0)
                <div class="pd-inc-box">
                  <div class="pd-box-title">✓ What's Included</div>
                  <ul class="pd-inc-list">
                    @foreach($package->inclusions as $inc)
                      <li><i class="fa-solid fa-check-circle"></i> <span>{{ $inc->label ?? $inc->name ?? $inc->title }}
                        @if($inc->category === 'hotel' && $package->stays->isNotEmpty())
                          · <a href="#stays" class="pd-inc-stay-link">See the hotels</a>
                        @endif
                      </span></li>
                    @endforeach
                  </ul>
                </div>
              @endif
              @if($package->exclusions && $package->exclusions->count() > 0)
                <div class="pd-exc-box">
                  <div class="pd-box-title">✗ What's Excluded</div>
                  <ul class="pd-exc-list">
                    @foreach($package->exclusions as $exc)
                      <li><i class="fa-solid fa-times-circle"></i> <span>{{ $exc->label ?? $exc->name ?? $exc->title }}</span></li>
                    @endforeach
                  </ul>
                </div>
              @endif
            </div>
          </div>
        @endif

        {{-- BOOKING NOTES --}}
        <div class="pd-section" id="booking">
          <div class="pd-section-label">How to Book</div>
          <h2 class="pd-section-title">Book Your <em>Spot</em></h2>
          <div class="pd-note">
            @if($onlineBooking && $bookableDepartures->isNotEmpty())
              Pick your travel date and room sharing, add your travellers and pay securely online.
              @if($package->booking_amount)
                Reserve your seat with a booking amount of <strong style="color:var(--gold);">&#8377;{{ number_format($package->booking_amount, 0) }} per person</strong> (+ GST) and pay the balance up to {{ \App\Services\PackageBookingService::BALANCE_DUE_DAYS_BEFORE }} days before departure — or pay in full now.
              @endif
              Prefer to talk first? Reach out to us on WhatsApp.
            @else
              Send us an enquiry with your preferred date and number of travellers. Our travel expert will call or WhatsApp you with the final price and help you book &mdash; nothing to pay online.
            @endif
          </div>
          @if($onlineBooking)
          <div class="pd-payment-grid">
            <div class="pd-payment-card">
              <i class="fa-solid fa-building-columns"></i>
              <div class="pd-payment-card-label">Bank Transfer</div>
            </div>
            <div class="pd-payment-card">
              <i class="fa-brands fa-google-pay"></i>
              <div class="pd-payment-card-label">GPay / PhonePe</div>
            </div>
            <div class="pd-payment-card">
              <i class="fa-solid fa-mobile-screen-button"></i>
              <div class="pd-payment-card-label">Paytm / UPI</div>
            </div>
          </div>
          @endif
          <div style="display:flex;gap:16px;flex-wrap:wrap;">
            @if($onlineBooking && $bookableDepartures->isNotEmpty())
              <a href="{{ route('package.checkout', $package->slug) }}" class="pd-btn" style="max-width:260px;">
                <i class="fa-solid fa-calendar-check"></i> Book Online
              </a>
            @else
              <button type="button" class="pd-btn js-pkg-enquire" style="max-width:260px;border:none;cursor:pointer;">
                <i class="fa-solid fa-file-invoice"></i> Get Quote
              </button>
            @endif
            <a href="{{ $company['whatsapp'] }}" target="_blank" class="pd-btn-outline" style="max-width:260px;">
              <i class="fa-brands fa-whatsapp"></i> WhatsApp Us
            </a>
          </div>
        </div>

        {{-- CONTACT --}}
        <div class="pd-section" id="contact" style="border-bottom:none;">
          <div class="pd-section-label">Get in Touch</div>
          <h2 class="pd-section-title">Contact <em>TYTLuxe</em></h2>
          <div class="pd-note">
            <strong style="color:#fff;">Ready to book?</strong> Reach out to us and our team will get back to you promptly. We specialise in thoughtfully designed tour and travel packages, customised to your unique preferences and pace.
          </div>
          <div class="pd-contact-grid">
            <div class="pd-contact-card">
              <div class="pd-contact-title">Contact Details</div>
              <div class="pd-contact-item"><i class="fa-solid fa-phone"></i> {{ $company['phone'] }}</div>
              <div class="pd-contact-item"><i class="fa-solid fa-envelope"></i> {{ $company['email'] }}</div>
              <div class="pd-contact-item"><i class="fa-solid fa-globe"></i> www.tytluxe.in</div>
              <div class="pd-contact-item"><i class="fa-solid fa-location-dot"></i> {{ $company['address'] }}</div>
            </div>
            <div class="pd-contact-card">
              <div class="pd-contact-title">Why TYTLuxe?</div>
              <div class="pd-contact-item"><i class="fa-solid fa-bolt"></i> Seamless &amp; Exciting Travel</div>
              <div class="pd-contact-item"><i class="fa-solid fa-sliders"></i> Tailored Packages for your pace</div>
              <div class="pd-contact-item"><i class="fa-solid fa-earth-asia"></i> Versatile Destinations</div>
              <div class="pd-contact-item"><i class="fa-solid fa-magnifying-glass"></i> Attention to Every Detail</div>
            </div>
          </div>
        </div>

      </div>

      {{-- ===== SIDEBAR ===== --}}
      <div>
        <div class="pd-sidebar-wrap">

          {{-- Price Card --}}
          <div class="pd-sidebar-card">
            <div class="pd-price-card-top">
              @php
                $taxNote = $onlineBooking ? '+ 5% GST' : 'Final price on enquiry';
                $fromCity = !empty($package->departure_from) ? ' (ex. ' . (is_array($package->departure_from) ? implode(', ', $package->departure_from) : $package->departure_from) . ')' : '';
                $fromPrice = $onlineBooking ? min(array_column($priceOptions, 'price')) : (float) $package->price_from;
                $group = $package->groupPrice();
              @endphp
              @if($fromPrice > 0 || $group)
                <div class="pd-price-label">Starting From</div>
                <div class="pd-price-val"><span class="curr">&#8377;</span>{{ number_format($fromPrice > 0 ? $fromPrice : $group['perPerson'], 0) }} <span style="font-size: 13px; font-weight: 500; color: var(--white-80); margin-left: 6px;">per person</span></div>
                <div class="pd-price-pp">{{ $taxNote }}{{ $fromCity }}</div>
                @if($group)
                  <div class="pd-price-pp" style="margin-top: 6px; color: var(--gold, #c9a84c);">Total &#8377;{{ number_format($group['total']) }} for {{ $group['travellers'] }} {{ $group['travellers'] === 1 ? 'traveller' : 'travellers' }}</div>
                @endif
              @else
                <div class="pd-price-label">Pricing</div>
                <div class="pd-price-val" style="font-size: 22px;">Price on Request</div>
                <div class="pd-price-pp">Send an enquiry for a quote</div>
              @endif
            </div>
            <div class="pd-price-card-body">
              @if($package->duration_nights)
                <div class="pd-price-row"><span>Duration</span><strong>{{ $package->duration_nights }} Nights / {{ $package->duration_nights + 1 }} Days</strong></div>
                <div class="pd-price-divider"></div>
              @endif
              @if($onlineBooking && $package->booking_amount)
                <div class="pd-price-row"><span>Booking Amount</span><strong>&#8377;{{ number_format($package->booking_amount, 0) }} / person</strong></div>
                <div class="pd-price-divider"></div>
              @endif
              @if(!empty($package->departure_from))
                <div class="pd-price-row"><span>Departure</span><strong>{{ is_array($package->departure_from) ? implode(', ', $package->departure_from) : $package->departure_from }}</strong></div>
                <div class="pd-price-divider"></div>
              @endif
              @if($package->flights->isNotEmpty())
                <div class="pd-price-row"><span>Flights</span><strong>Included</strong></div>
                <div class="pd-price-divider"></div>
              @endif
              @if($package->meals_info)
                <div class="pd-price-row"><span>Meals</span><strong>{{ $package->meals_info }}</strong></div>
              @endif
              @if($onlineBooking && $package->booking_amount)
                <div class="pd-booking-badge">
                  <i class="fa-solid fa-tag" style="margin-right:6px;"></i> Book now for &#8377;{{ number_format($package->booking_amount, 0) }} to confirm your seat
                </div>
              @endif
              @if($onlineBooking && $bookableDepartures->isNotEmpty())
                {{-- Pick date, sharing and travellers here; the checkout page takes the rest. --}}
                <form method="GET" action="{{ route('package.checkout', $package->slug) }}" class="pd-book-form">
                  @if(count($priceOptions) > 1)
                    <label class="pd-book-label" for="pdBookOption">Room sharing</label>
                    <select name="option" id="pdBookOption" class="pd-form-select">
                      @foreach($priceOptions as $opt)
                        <option value="{{ $opt['label'] }}">{{ $opt['label'] }} — &#8377;{{ number_format($opt['price'], 0) }} / person</option>
                      @endforeach
                    </select>
                  @endif
                  <label class="pd-book-label" for="pdBookDeparture">Travel date</label>
                  <select name="departure" id="pdBookDeparture" class="pd-form-select">
                    @foreach($bookableDepartures as $dep)
                      @php $left = $dep->seatsLeft(); @endphp
                      <option value="{{ $dep->id }}">{{ $dep->start_date->format('d M Y') }} – {{ $dep->end_date->format('d M') }}{{ $left !== null ? ' · '.$left.' seat'.($left === 1 ? '' : 's').' left' : '' }}{{ (float) $dep->extra_price > 0 ? ' · +₹'.number_format($dep->extra_price, 0) : '' }}</option>
                    @endforeach
                  </select>
                  <label class="pd-book-label" for="pdBookTravellers">Travellers</label>
                  <input type="number" name="travellers" id="pdBookTravellers" class="pd-form-select" min="1" max="{{ \App\Services\PackageBookingService::MAX_TRAVELLERS }}" value="1">
                  <button type="submit" class="pd-btn" style="width:100%;border:none;cursor:pointer;margin-top:14px;">
                    <i class="fa-solid fa-calendar-check"></i> Book Now
                  </button>
                </form>
              @elseif($onlineBooking)
                <div class="pd-booking-badge">All current departures are full or closed. Message us to join the waitlist.</div>
              @else
                <button type="button" class="pd-btn js-pkg-enquire" style="width:100%;border:none;cursor:pointer;">
                  <i class="fa-solid fa-file-invoice"></i> Get Quote
                </button>
              @endif
              <a href="{{ $company['whatsapp'] }}" target="_blank" class="pd-btn-outline">
                <i class="fa-brands fa-whatsapp"></i> WhatsApp Us
              </a>
                @auth
                  <a href="{{ route('package.download', ['slug' => $package->slug]) }}" onclick="if (typeof showToast === 'function') showToast('Download Started', 'Your itinerary PDF is downloading now!', 'success')" class="pd-btn-outline" target="_blank" download>
                    <i class="fa-solid fa-download"></i> Download Itinerary
                  </a>
                @else
                  <button type="button" onclick="document.getElementById('itineraryDownloadModal').style.display='flex'" class="pd-btn-outline">
                    <i class="fa-solid fa-download"></i> Download Itinerary
                  </button>
                @endauth
            </div>
          </div>

          {{-- Quick Info Card --}}
          @php
            // "Stay" line: what the admin typed, else a summary of the stays.
            $stayLine = $package->stay_info ?: ($package->stays->isNotEmpty()
              ? $package->stays->map(fn ($s) => $s->displayName())->take(2)->implode(', ').($package->stays->count() > 2 ? ' + '.($package->stays->count() - 2).' more' : '')
              : null);
          @endphp
          @if($package->destination || $package->transport_info || $stayLine)
            <div class="pd-sidebar-card">
              <div class="pd-price-card-body">
                <div class="pd-section-label" style="margin-bottom:16px;">Quick Info</div>
                <div class="pd-info-list">
                  @if($package->destination)
                    <div class="pd-info-row">
                      <div class="pd-info-icon"><i class="fa-solid fa-location-dot"></i></div>
                      <div><div class="pd-info-label">Destination</div><div class="pd-info-val">{{ $package->destination->name }}</div></div>
                    </div>
                  @endif
                  @if($package->duration_nights)
                    <div class="pd-info-row">
                      <div class="pd-info-icon"><i class="fa-solid fa-moon"></i></div>
                      <div><div class="pd-info-label">Duration</div><div class="pd-info-val">{{ $package->duration_nights }} Nights · {{ $package->duration_nights + 1 }} Days</div></div>
                    </div>
                  @endif
                  @if($package->transport_info)
                    <div class="pd-info-row">
                      <div class="pd-info-icon"><i class="fa-solid fa-bus"></i></div>
                      <div><div class="pd-info-label">Transport</div><div class="pd-info-val">{{ $package->transport_info }}</div></div>
                    </div>
                  @endif
                  @if($stayLine)
                    <div class="pd-info-row">
                      <div class="pd-info-icon"><i class="fa-solid fa-hotel"></i></div>
                      <div><div class="pd-info-label">Stay</div><div class="pd-info-val">{{ $stayLine }}@if($package->stays->isNotEmpty()) · <a href="#stays" class="pd-inc-stay-link">see hotels</a>@endif</div></div>
                    </div>
                  @endif
                  @if($package->meals_info)
                    <div class="pd-info-row">
                      <div class="pd-info-icon"><i class="fa-solid fa-utensils"></i></div>
                      <div><div class="pd-info-label">Meals</div><div class="pd-info-val">{{ $package->meals_info }}</div></div>
                    </div>
                  @endif
                </div>
              </div>
            </div>
          @endif

        </div>
      </div>

    </div>
  </div>
</div>

{{-- ===== GALLERY — Scrapbook Style ===== --}}
@if($package->images && $package->images->count() > 0)
@php
  $galleryItems = $package->images->map(function($img) use ($package) {
    return [
      'image_url' => Str::startsWith($img->image_path, 'http')
                      ? $img->image_path
                      : Storage::disk('public')->url($img->image_path),
      'title'   => $img->alt_text ?? $package->title,
      'caption' => $img->alt_text ?? 'A beautiful memory',
    ];
  });
@endphp
<div id="gallery">
  <x-scrapbook-gallery
    :items="$galleryItems"
    label="Memories"
    heading="Digital"
    em="Journal"
  />
</div>
@endif

@if($publishedReviews->count() > 0 || $hasBooked)
{{-- ===== REVIEWS ===== --}}
<div class="pd-page" style="padding: 80px 0; background: var(--dark-3);">
  <div class="pd-container">
    <div class="pd-section-label" style="text-align:center;margin-bottom:12px;">Experiences</div>
    <h2 class="pd-section-title" style="text-align:center;margin-bottom:10px;">Traveller <em>Reviews</em></h2>

    @if($publishedReviews->count() > 0)
      @php
        $avgRating = number_format($publishedReviews->avg('rating'), 1);
      @endphp
      <div style="text-align:center; margin-bottom:40px; color:var(--white-80); font-family:'Jost',sans-serif;">
        <span style="font-size:2rem; font-weight:bold; color:var(--gold);">★ {{ $avgRating }}</span> / 5
        <br>
        Based on {{ $publishedReviews->count() }} verified reviews
      </div>
    @else
      <div style="margin-bottom:40px;"></div>
    @endif

    @if(session('success'))
      <div class="pd-alert pd-alert-success" style="max-width:700px;margin:0 auto 24px;">{{ session('success') }}</div>
    @endif
    @if(session('error'))
      <div class="pd-alert pd-alert-error" style="max-width:700px;margin:0 auto 24px;">{{ session('error') }}</div>
    @endif

    @if($hasBooked)
      <div class="pd-review-form" style="max-width:700px;margin:0 auto 40px;">
        <h3>Write a Review</h3>
        <form action="{{ route('package.reviews.store', $package->slug) }}" method="POST" enctype="multipart/form-data">
          @csrf
          
          <div class="pd-form-group">
            <label class="pd-form-label">Review Title (Optional)</label>
            <input type="text" name="title" class="pd-form-input" placeholder="e.g. Unforgettable Experience!">
          </div>

          <div style="display:grid; grid-template-columns: 1fr 1fr; gap:20px;">
            <div class="pd-form-group">
              <label class="pd-form-label">Overall Rating *</label>
              <select name="rating" required class="pd-form-select">
                <option value="5">★★★★★ Excellent</option>
                <option value="4">★★★★☆ Very Good</option>
                <option value="3">★★★☆☆ Average</option>
                <option value="2">★★☆☆☆ Poor</option>
                <option value="1">★☆☆☆☆ Terrible</option>
              </select>
            </div>
            <div class="pd-form-group">
              <label class="pd-form-label">Guide/Service (Optional)</label>
              <select name="rating_guide" class="pd-form-select">
                <option value="">-- Select --</option>
                <option value="5">5 - Excellent</option>
                <option value="4">4 - Good</option>
                <option value="3">3 - Average</option>
                <option value="2">2 - Poor</option>
                <option value="1">1 - Terrible</option>
              </select>
            </div>
            <div class="pd-form-group">
              <label class="pd-form-label">Accommodation (Optional)</label>
              <select name="rating_accommodation" class="pd-form-select">
                <option value="">-- Select --</option>
                <option value="5">5 - Excellent</option>
                <option value="4">4 - Good</option>
                <option value="3">3 - Average</option>
                <option value="2">2 - Poor</option>
                <option value="1">1 - Terrible</option>
              </select>
            </div>
            <div class="pd-form-group">
              <label class="pd-form-label">Itinerary (Optional)</label>
              <select name="rating_itinerary" class="pd-form-select">
                <option value="">-- Select --</option>
                <option value="5">5 - Excellent</option>
                <option value="4">4 - Good</option>
                <option value="3">3 - Average</option>
                <option value="2">2 - Poor</option>
                <option value="1">1 - Terrible</option>
              </select>
            </div>
          </div>

          <div class="pd-form-group">
            <label class="pd-form-label">Your Review *</label>
            <textarea name="body" rows="4" required class="pd-form-textarea" placeholder="Share your experience..."></textarea>
          </div>
          
          <div class="pd-form-group">
            <label class="pd-form-label">Upload Photos (Optional, Max 2MB each)</label>
            <input type="file" name="images[]" multiple accept="image/*" class="pd-form-input" style="padding: 10px; background: rgba(255,255,255,0.05); color: #fff;">
          </div>

          <button type="submit" class="pd-btn" style="max-width:220px;">Submit Review</button>
        </form>
      </div>
    @endif

    @if($publishedReviews->count() > 0)
      <div style="max-width:700px;margin:0 auto;">
        @foreach($publishedReviews->sortByDesc('is_featured') as $review)
          <div class="pd-review-item" style="border: 1px solid var(--border-color); padding: 24px; border-radius: 8px; margin-bottom: 24px; background: rgba(255,255,255,0.02); position: relative;">
            <div class="pd-review-header" style="margin-bottom: 12px;">
              <span class="pd-review-name" style="font-size: 1.1rem; font-weight: 500;">{{ $review->author_name }}</span>
              <span class="pd-review-stars" style="color: var(--gold);">
                @for($i=1; $i<=5; $i++)
                  <i class="fa-{{ $i <= $review->rating ? 'solid' : 'regular' }} fa-star"></i>
                @endfor
              </span>
            </div>
            
            @if($review->title)
                <h4 style="color: #fff; margin-bottom: 10px; font-size: 1.2rem;">{{ $review->title }}</h4>
            @endif

            <div class="pd-review-body-container" style="margin-bottom: 15px;">
                <div class="pd-review-text" style="color: var(--white-80); line-height: 1.6; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; transition: all 0.3s ease;">
                    {{ $review->body }}
                </div>
                @if(strlen($review->body) > 150)
                    <span onclick="toggleReviewText(this)" style="color: var(--gold); cursor: pointer; font-size: 0.9rem; font-weight: 500; display: inline-block; margin-top: 5px;">Read more</span>
                @endif
            </div>
            
            @if($review->images && is_array($review->images) && count($review->images) > 0)
                <div style="display: flex; gap: 10px; margin-bottom: 15px; flex-wrap: wrap;">
                    @foreach($review->images as $img)
                        <img src="{{ Storage::disk('public')->url($img) }}" alt="Review Photo" style="width: 120px; height: 90px; object-fit: cover; border-radius: 4px; cursor: pointer; transition: transform 0.2s;" onmouseover="this.style.transform='scale(1.05)'" onmouseout="this.style.transform='scale(1)'" onclick="openReviewImageModal(this.src)">
                    @endforeach
                </div>
            @endif

            @if($review->admin_reply)
                <div style="background: rgba(0,0,0,0.3); border-left: 3px solid var(--gold); padding: 15px; margin-top: 15px; border-radius: 4px;">
                    <strong style="color: var(--gold); display: block; margin-bottom: 5px; font-size: 0.9rem;">Response from TYT Luxe</strong>
                    <p style="color: var(--white-80); margin: 0; font-size: 0.95rem;">{{ $review->admin_reply }}</p>
                </div>
            @endif
          </div>
        @endforeach
      </div>
    @endif
  </div>
</div>
@endif

{{-- Guest Download Modal --}}
<div id="itineraryDownloadModal" style="display: none; position: fixed; z-index: 10000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.8); align-items: center; justify-content: center;">
  <div style="background: var(--dark-3); padding: 40px; border-radius: 8px; max-width: 450px; width: 90%; border: 1px solid var(--gold); position: relative;">
    <span onclick="closeItineraryModal()" style="position: absolute; top: 15px; right: 25px; font-size: 28px; cursor: pointer; color: var(--gold);">&times;</span>
    <h3 style="color: var(--gold); margin-bottom: 15px; font-family: 'Cinzel', serif; font-size: 1.5rem;">Download Itinerary</h3>
    <p style="color: var(--white-80); margin-bottom: 25px; font-size: 0.95rem; line-height: 1.5;">Please enter your details to download the detailed itinerary for this package.</p>

    {{-- Inline feedback message --}}
    <div id="itineraryModalMsg" style="display:none; padding: 12px 16px; border-radius: 6px; margin-bottom: 16px; font-family: 'Jost', sans-serif; font-size: 14px;"></div>

    <form id="itineraryDownloadForm">
      @csrf
      <input type="text" name="name" id="idf_name" required placeholder="Your Name"
        style="width: 100%; padding: 14px; margin-bottom: 12px; background: rgba(255,255,255,0.05); border: 1px solid var(--white-20); color: #fff; border-radius: 4px; font-family: 'Jost', sans-serif;">
      <input type="tel" name="phone" id="idf_phone" required placeholder="Your Phone Number"
        style="width: 100%; padding: 14px; margin-bottom: 12px; background: rgba(255,255,255,0.05); border: 1px solid var(--white-20); color: #fff; border-radius: 4px; font-family: 'Jost', sans-serif;">
      <input type="email" name="email" id="idf_email" required placeholder="Your Email Address"
        style="width: 100%; padding: 14px; margin-bottom: 20px; background: rgba(255,255,255,0.05); border: 1px solid var(--white-20); color: #fff; border-radius: 4px; font-family: 'Jost', sans-serif;">
      <button type="submit" id="idf_submit" class="pd-btn" style="width: 100%; cursor: pointer;">
        <i class="fa-solid fa-download"></i> <span id="idf_btn_text">Download Now</span>
      </button>
    </form>
  </div>
</div>

<script>
function closeItineraryModal() {
  document.getElementById('itineraryDownloadModal').style.display = 'none';
  // Reset feedback when closing
  var msg = document.getElementById('itineraryModalMsg');
  msg.style.display = 'none';
  msg.textContent = '';
}

// Close when clicking the dark backdrop
document.getElementById('itineraryDownloadModal').addEventListener('click', function(e) {
  if (e.target === this) closeItineraryModal();
});

document.getElementById('itineraryDownloadForm').addEventListener('submit', function(e) {
  e.preventDefault();

  var form    = this;
  var btn     = document.getElementById('idf_submit');
  var btnText = document.getElementById('idf_btn_text');
  var msg     = document.getElementById('itineraryModalMsg');

  // Show loading state
  btn.disabled = true;
  btnText.textContent = 'Downloading PDF…';
  msg.style.display = 'none';

  var csrfToken  = form.querySelector('input[name="_token"]').value;
  var formData   = new FormData(form);

  fetch('{{ route('package.download.guest', $package->slug) }}', {
    method: 'POST',
    headers: {
      'X-CSRF-TOKEN': csrfToken,
      'X-Requested-With': 'XMLHttpRequest', // Lets Laravel detect this as an AJAX request
      'Accept': 'application/pdf, application/json', // validation errors come back as JSON
    },
    body: formData,
  })
  .then(function(response) {
    if (response.status === 429) {
      throw new Error('Too many requests. Please wait a minute and try again.');
    }
    if (response.status === 422) {
      // Show the first problem with what was typed (e.g. an invalid phone number).
      return response.json().then(function(data) {
        var errors = (data && data.errors) || {};
        var first = Object.keys(errors).map(function(k) { return errors[k][0]; })[0];
        throw new Error(first || 'Please check your details and try again.');
      });
    }
    if (!response.ok) {
      return response.text().then(function() {
        throw new Error('PDF generation failed. Please try again shortly.');
      });
    }
    // Guard: if the response is not a PDF (e.g. an HTML redirect/error page),
    // reject it so we never save a corrupt file to disk.
    var contentType = response.headers.get('content-type') || '';
    if (!contentType.includes('pdf')) {
      throw new Error('PDF generation failed. Please try again shortly.');
    }
    return response.blob();
  })
  .then(function(blob) {
    // Trigger browser download of the PDF blob
    var url      = URL.createObjectURL(blob);
    var anchor   = document.createElement('a');
    anchor.href  = url;
    anchor.download = '{{ $package->slug }}-itinerary.pdf';
    document.body.appendChild(anchor);
    anchor.click();
    document.body.removeChild(anchor);
    URL.revokeObjectURL(url);

    // Close modal immediately and show bottom-right toast notification
    closeItineraryModal();
    form.reset();
    if (typeof showToast === 'function') {
      showToast('Download Started', 'Your itinerary PDF is downloading now!', 'success');
    }
  })
  .catch(function(error) {
    msg.style.cssText = 'display:block; background:rgba(224,92,92,0.15); border:1px solid #e05c5c; color:#e05c5c;';
    msg.textContent = '✗ ' + error.message;
  })
  .finally(function() {
    btn.disabled = false;
    btnText.textContent = 'Download Now';
  });
});
</script>

{{-- Image Modal --}}
<div id="reviewImageModal" style="display: none; position: fixed; z-index: 9999; left: 0; top: 0; width: 100%; height: 100%; overflow: auto; background-color: rgba(0,0,0,0.9); align-items: center; justify-content: center;">
  <span onclick="closeReviewImageModal()" style="position: absolute; top: 20px; right: 35px; color: #f1f1f1; font-size: 40px; font-weight: bold; cursor: pointer;">&times;</span>
  <img id="reviewModalImage" alt="Traveller review photo, enlarged" style="max-width: 90%; max-height: 90%; object-fit: contain; border-radius: 8px; box-shadow: 0 4px 20px rgba(0,0,0,0.5);">
</div>

{{-- ===== PACKAGE ENQUIRY (packages are booked offline by the team) ===== --}}
@php
  $enqDates = $package->departures
      ->filter(fn ($d) => $d->start_date && $d->start_date->isFuture())
      ->sortBy('start_date')->take(12);
@endphp
<div class="pd-enq-backdrop" id="pdEnqModal" hidden>
  <div class="pd-enq-card" role="dialog" aria-modal="true" aria-labelledby="pdEnqTitle">
    <button type="button" class="pd-enq-close" id="pdEnqClose" aria-label="Close">&times;</button>

    <div id="pdEnqFormWrap">
      <h3 id="pdEnqTitle">Get a quote for this trip</h3>
      <p class="pd-enq-sub">{{ $package->title }}@if($package->duration_nights) &middot; {{ $package->duration_nights }}N/{{ $package->duration_nights + 1 }}D @endif</p>

      <div class="pd-enq-error" id="pdEnqError" hidden></div>

      <form id="pdEnqForm" novalidate>
        @csrf
        <input type="hidden" name="vertical" value="package">
        <input type="hidden" name="reference_id" value="{{ $package->id }}">
        {{-- Spam trap: hidden from people, bots fill it in. --}}
        <div style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
        <div class="pd-enq-grid">
          <label>Full name<input type="text" name="name" required maxlength="100" autocomplete="name" value="{{ auth()->user()->name ?? '' }}"></label>
          <label>Mobile (WhatsApp)<input type="tel" name="phone" required maxlength="20" autocomplete="tel" inputmode="tel" value="{{ auth()->user()->phone ?? '' }}"></label>
          <label class="pd-enq-wide">Email <small>(optional)</small><input type="email" name="email" maxlength="150" autocomplete="email" value="{{ auth()->user()->email ?? '' }}"></label>
          <label>Preferred date
            @if($enqDates->isNotEmpty())
              <select name="checkin" id="pdEnqDate">
                <option value="">Flexible</option>
                @foreach($enqDates as $d)
                  <option value="{{ $d->start_date->format('Y-m-d') }}">{{ $d->start_date->format('D, d M Y') }}</option>
                @endforeach
              </select>
            @else
              <input type="date" name="checkin" id="pdEnqDate" min="{{ today()->addDay()->format('Y-m-d') }}">
            @endif
          </label>
          <div class="pd-enq-pax">
            <label>Adults<input type="number" name="adults" min="1" max="50" value="2"></label>
            <label>Children<input type="number" name="children" min="0" max="20" value="0"></label>
          </div>
          <label class="pd-enq-wide">Offer code <small>(optional)</small><input type="text" name="offer_code" id="pdEnqOffer" maxlength="40" autocomplete="off" placeholder="e.g. HOLIDAY10" style="text-transform: uppercase;"></label>
          <label class="pd-enq-wide">Anything we should know? <small>(optional)</small><textarea name="message" rows="3" maxlength="800" placeholder="e.g. honeymoon, departure city, hotel preference"></textarea></label>
        </div>
        <button type="submit" class="pd-btn pd-enq-submit" id="pdEnqSubmit"><i class="fa-solid fa-file-invoice"></i> Get My Quote</button>
        <p class="pd-enq-note">Our travel expert will call or WhatsApp you with the best price. No payment now.</p>
      </form>
    </div>

    <div id="pdEnqDone" hidden>
      <div class="pd-enq-done-icon"><i class="fa-solid fa-check"></i></div>
      <h3>Enquiry received</h3>
      <p class="pd-enq-note">Thank you! Our travel expert will contact you shortly. Your reference is <strong id="pdEnqRef"></strong>.</p>
      <p class="pd-enq-note">Tap below to send your enquiry on WhatsApp for a faster reply.</p>
      <a href="#" target="_blank" rel="noopener" class="pd-btn pd-enq-wa" id="pdEnqWa"><i class="fa-brands fa-whatsapp"></i> Send on WhatsApp</a>
    </div>
  </div>
</div>
<script>
  window.pdEnquiry = {
    url: @json(route('enquiries.store')),
    whatsapp: @json(config('company.package_enquiry_whatsapp')),
    title: @json($package->title),
    link: @json(route('package.details', $package->slug)),
  };
</script>

@pageScript('pages/package-details')

{{-- GSAP carousel is auto-initialised from app.js (DOMContentLoaded listener) --}}

@endsection
