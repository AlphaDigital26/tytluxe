@extends('layouts.frontend')

@section('meta_title', 'Flight Bookings — Best Deals on Domestic & International Flights | TYT Luxe')
@section('meta_description', 'Book affordable domestic and international flights with TYT Luxe. Our travel experts find the best fares for Indian travellers. Call or WhatsApp '.$company['phone'].' for instant assistance.')

@push('styles')
@pageStyle('pages/flights')
@endpush

@section('content')

<div class="tyt-flights">

  <!-- HERO SLIDER -->
  <x-hero-carousel 
    :slides="[
      '/assets/images/stock/photo-1436491865332-7a61a109cc05-1600.webp',
      '/assets/images/stock/photo-1540339832862-474599807836-1600.webp',
      '/assets/images/stock/photo-1503221043305-f7498f8b7888-1600.webp',
      '/assets/images/stock/photo-1464037866556-6812c9d1c72e-1600.webp'
    ]"
    eyebrow="Flight Experiences"
    title="Fly the <em>Right Way</em>"
    subtitle="Domestic &amp; international flights, business class and beyond —<br>curated by real travel experts, not bots."
  />

  <!-- LIVE FLIGHT SEARCH (shared partial — also used as "Modify Search" on the results page) -->
  <div class="tyt-sb-outer">
    @if(\App\Support\FlightSettings::bookingEnabled())
      @include('partials.flight-search-widget')
    @else
      <div style="max-width:760px; margin:0 auto; padding:22px 26px; border-radius:14px; background:rgba(201,168,76,0.1); border:1px solid rgba(201,168,76,0.4); color:#f3e6c2; font-family:'Jost',sans-serif; font-size:15px; text-align:center;">
        {{ \App\Support\FlightSettings::disabledMessage() }}
      </div>
    @endif
  </div>

  <!-- FLIGHT OFFERS -->
  @include('partials.offers-strip', ['category' => 'flights', 'title' => 'Flight <em>Offers</em>'])

  <!-- FLIGHT CATEGORIES -->
  <div class="tyt-dark">
    <p class="tyt-label">Flight Experiences</p>
    <div class="tyt-head-row">
      <h2 class="tyt-title-light">Choose Your Journey</h2>
    </div>
    <div class="tyt-cards-6">
      <div class="tyt-img-card" onclick="location.href='#tyt-book-flight'">
        <img src="/assets/images/stock/photo-1436491865332-7a61a109cc05-700.webp" alt="Domestic Flights" loading="lazy"/>
        <div class="tyt-card-overlay"></div>
        <div class="tyt-card-label">Domestic Flights<div class="tyt-card-sub">Pan-India routes, best fares</div></div>
      </div>

      <div class="tyt-img-card" onclick="location.href='#tyt-book-flight'">
        <img src="/assets/images/stock/photo-1503221043305-f7498f8b7888-700.webp" alt="International Flights" loading="lazy"/>
        <div class="tyt-card-overlay"></div>
        <div class="tyt-card-label">International<div class="tyt-card-sub">Global destinations covered</div></div>
      </div>

      <div class="tyt-img-card" onclick="location.href='#tyt-book-flight'">
        <img src="/assets/images/stock/photo-1540339832862-474599807836-700.webp" alt="Business Class" loading="lazy"/>
        <div class="tyt-card-overlay"></div>
        <div class="tyt-card-label">Business Class<div class="tyt-card-sub">Lie-flat beds, premium lounges</div></div>
      </div>

      <div class="tyt-img-card" onclick="location.href='#tyt-book-flight'">
        <img src="/assets/images/stock/photo-1464037866556-6812c9d1c72e-700.webp" alt="First Class" loading="lazy"/>
        <div class="tyt-card-overlay"></div>
        <div class="tyt-card-label">First Class<div class="tyt-card-sub">Suite experience, concierge</div></div>
      </div>

      <div class="tyt-img-card" onclick="location.href='#tyt-book-flight'">
        <img src="/assets/images/stock/photo-1578474846511-04ba529f0b88-700.webp" alt="Charter Flights" loading="lazy"/>
        <div class="tyt-card-overlay"></div>
        <div class="tyt-card-label">Charter Flights<div class="tyt-card-sub">Private &amp; group aircraft</div></div>
      </div>

      <div class="tyt-img-card" onclick="location.href='#tyt-book-flight'">
        <img src="/assets/images/stock/photo-1569154941061-e231b4725ef1-700.webp" alt="Multi-City" loading="lazy"/>
        <div class="tyt-card-overlay"></div>
        <div class="tyt-card-label">Multi-City<div class="tyt-card-sub">Complex itineraries, seamless</div></div>
      </div>
    </div>
  </div>

  <!-- AIRLINE PARTNERS -->
  @php
    $airlines = [
      ['IndiGo', 'indigo.svg'],
      ['Air India', 'air_india.png'],
      ['SpiceJet', 'spicejet.png'],
      ['Emirates', 'emirates.svg'],
      ['Qatar Airways', 'qatar.svg'],
      ['Lufthansa', 'lufthansa.svg'],
      ['British Airways', 'british_airways.svg'],
      ['Etihad Airways', 'etihad.png'],
      ['Singapore Airlines', 'singapore.png'],
      ['Cathay Pacific', 'cathay.svg'],
    ];
  @endphp
  <div class="tyt-darker tyt-airlines">
    <p class="tyt-label">Our Airline Partners</p>
    <h2 class="tyt-title-light">All Major Airlines. <em>One Search.</em></h2>
    <div class="tyt-air-marquee">
      <div class="tyt-air-track">
        @foreach ([false, true] as $copy)
          @foreach ($airlines as [$name, $file])
            <div class="tyt-air-tile" @if($copy) aria-hidden="true" @endif>
              <img src="{{ asset('assets/images/airlines/'.$file) }}" alt="{{ $copy ? '' : $name }}" loading="lazy"/>
            </div>
          @endforeach
        @endforeach
      </div>
    </div>
  </div>

  <!-- FEATURES BAR -->
  <div class="tyt-feat-row">
    <div class="tyt-feat">
      <span class="tyt-feat-icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12l-8 8-9-9V3h8z"/><circle cx="7.5" cy="7.5" r="1.5"/></svg></span>
      <div><p class="tyt-feat-title">Zero Hidden Fees</p><p class="tyt-feat-desc">The price you see includes taxes and fees.</p></div>
    </div>
    <div class="tyt-feat">
      <span class="tyt-feat-icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 13a8 8 0 0116 0"/><path d="M4 13v4a2 2 0 002 2h1v-6H4zM20 13v4a2 2 0 01-2 2h-1v-6h3z"/></svg></span>
      <div><p class="tyt-feat-title">Real People, Real Help</p><p class="tyt-feat-desc">Call or WhatsApp us, Mon–Sat, <span style="white-space:nowrap">10 AM – 7 PM</span>.</p></div>
    </div>
    <div class="tyt-feat">
      <span class="tyt-feat-icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4v6h6"/><path d="M20 20v-6h-6"/><path d="M5 15a8 8 0 0013.5 3M19 9A8 8 0 005.5 6"/></svg></span>
      <div><p class="tyt-feat-title">Flexible Changes</p><p class="tyt-feat-desc">Help with rescheduling and cancellations.</p></div>
    </div>
    <div class="tyt-feat">
      <span class="tyt-feat-icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l2.6 5.6 6.1.7-4.5 4.2 1.2 6L12 16.6 6.6 19.5l1.2-6-4.5-4.2 6.1-.7z"/></svg></span>
      <div><p class="tyt-feat-title">Best Fares, Every Airline</p><p class="tyt-feat-desc">We compare fares across all airlines for you.</p></div>
    </div>
  </div>

</div>

@endsection

