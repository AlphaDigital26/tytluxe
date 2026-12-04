@extends('layouts.frontend')

@section('meta_title', 'Travel Insurance — Single Trip, Student & Annual Cover | TYT Luxe')
@section('meta_description', 'Buy travel insurance online with TYT Luxe: medical emergencies, lost baggage, flight delays and trip cancellation covered. Single-trip, student and annual multi-trip plans, with your policy emailed instantly.')

@push('styles')
@pageStyle('pages/insurance')
@endpush

@section('content')
<div class="tyt-ins">
  {{-- TODO(client): swap these for travel / airport photos when available. --}}
  <x-hero-carousel
    :slides="[
      '/assets/images/stock/photo-1500375592092-40eb2168fd21-1600.webp',
      '/assets/images/stock/photo-1476514525535-07fb3b4ae5f1-1600.webp',
      '/assets/images/stock/photo-1507525428034-b723cf961d3e-1600.webp'
    ]"
    eyebrow="Travel Insurance"
    title="Travel <em>Worry-Free</em>"
    subtitle="Medical emergencies, lost bags and cancelled flights covered —<br>your policy emailed the moment you pay."
  />

  <div class="ins-sb-outer" id="buy-insurance">
    @if(session('booking_error'))
      <div class="ins-flash" role="alert">{{ session('booking_error') }}</div>
    @endif
    @if($errors->any())
      <div class="ins-flash" role="alert">{{ $errors->first() }}</div>
    @endif
    @if($bookingEnabled)
      @include('partials.insurance-search-widget')
    @else
      <div class="ins-notice">{{ $disabledMessage }}</div>
    @endif
  </div>

  @if($bookingEnabled && !empty($upcomingFlights))
    <section class="ins-flights" aria-labelledby="insFlightsTitle">
      <div class="ins-sec-head">
        <h2 id="insFlightsTitle">Your upcoming flights</h2>
        <span class="ins-sec-sub">Add travel insurance for the dates you fly</span>
      </div>
      <div class="ins-table-wrap">
        <table class="ins-table">
          <thead>
            <tr><th scope="col">Booking ID</th><th scope="col">Flight</th><th scope="col">Dates</th><th scope="col">Travellers</th><th scope="col"><span class="sr-only">Action</span></th></tr>
          </thead>
          <tbody>
            @foreach($upcomingFlights as $f)
              <tr>
                <td><a href="{{ route('hotel.booking.confirmation', $f['reference']) }}">{{ $f['reference'] }}</a></td>
                <td>{{ $f['route'] }}</td>
                <td>{{ $f['departs']->format('D, j M Y') }}@if($f['returns'])<div class="ins-td-sub">Return {{ $f['returns']->format('D, j M Y') }}</div>@endif</td>
                <td>{{ $f['travellers'] }}</td>
                <td class="ins-td-act"><a class="ins-add-btn" href="{{ route('insurance', $f['query']) }}#buy-insurance"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Add Insurance</a></td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </section>
  @endif

  <div class="tyt-dark">
   <div class="ins-inner">
    <p class="tyt-label">Choose Your Cover</p>
    <h2 class="tyt-title-light">A Plan for Every Kind of Trip</h2>
    <div class="ins-kinds">
      <a href="#buy-insurance" class="ins-kind" data-plan="single">
        <span class="ins-kind-icon"><i class="fa-solid fa-plane-departure" aria-hidden="true"></i></span>
        <h3>Single Trip</h3>
        <p>Cover for one holiday or business trip, from the day you leave until you're home. Abroad or within India.</p>
        <span class="ins-kind-cta">Cover my trip <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span>
      </a>
      <a href="#buy-insurance" class="ins-kind" data-plan="student">
        <span class="ins-kind-icon"><i class="fa-solid fa-graduation-cap" aria-hidden="true"></i></span>
        <h3>Student</h3>
        <p>Long-stay cover for studying abroad, from one month to two years, for students aged 18 to 45.</p>
        <span class="ins-kind-cta">Cover my studies <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span>
      </a>
      <a href="#buy-insurance" class="ins-kind" data-plan="annual">
        <span class="ins-kind-icon"><i class="fa-solid fa-earth-asia" aria-hidden="true"></i></span>
        <h3>Annual Multi-Trip</h3>
        <p>Travel often? One policy covers every trip for a whole year, each up to 30, 45 or 60 days.</p>
        <span class="ins-kind-cta">Cover my year <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span>
      </a>
    </div>
   </div>
  </div>

  <section class="ins-covers" aria-labelledby="insCoversTitle">
    <div class="ins-inner">
      <p class="tyt-label">What's Covered</p>
      <h2 class="tyt-title-light" id="insCoversTitle">Help When Plans Go Wrong</h2>
      <div class="ins-cover-grid">
        <div class="ins-cover"><i class="fa-solid fa-kit-medical" aria-hidden="true"></i><h3>Medical emergencies</h3><p>Hospital bills, emergency treatment and medical evacuation abroad.</p></div>
        <div class="ins-cover"><i class="fa-solid fa-suitcase-rolling" aria-hidden="true"></i><h3>Baggage</h3><p>Checked-in bags that are lost or delayed by the airline.</p></div>
        <div class="ins-cover"><i class="fa-solid fa-plane-circle-xmark" aria-hidden="true"></i><h3>Trip cancellation</h3><p>Costs when a trip is cancelled, cut short or interrupted.</p></div>
        <div class="ins-cover"><i class="fa-solid fa-user-shield" aria-hidden="true"></i><h3>Personal accident</h3><p>Cover for accidental injury during your travels.</p></div>
      </div>
      <p class="ins-fine">Exactly what's covered, and up to how much, depends on the plan. You can see every benefit before you buy.</p>
    </div>
  </section>

  <div class="tyt-feat-wrap"><div class="tyt-feat-row">
    <div class="tyt-feat"><span class="tyt-feat-icon"><i class="fa-solid fa-bolt" aria-hidden="true"></i></span><div><p class="tyt-feat-title">Instant policy</p><p class="tyt-feat-desc">Your certificate of insurance is ready to download as soon as you pay.</p></div></div>
    <div class="tyt-feat"><span class="tyt-feat-icon"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i></span><div><p class="tyt-feat-title">Trusted insurers</p><p class="tyt-feat-desc">Plans from leading Indian insurers, with 24/7 worldwide assistance.</p></div></div>
    <div class="tyt-feat"><span class="tyt-feat-icon"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i></span><div><p class="tyt-feat-title">Cancel before you go</p><p class="tyt-feat-desc">Change of plans? Cancel online up to 24 hours before cover starts.</p></div></div>
    <div class="tyt-feat"><span class="tyt-feat-icon"><i class="fa-solid fa-headset" aria-hidden="true"></i></span><div><p class="tyt-feat-title">24/7 support</p><p class="tyt-feat-desc">Call or WhatsApp us any time: {{ $company['phone'] }}.</p></div></div>
  </div></div>
</div>
@endsection

@push('scripts')
<script>
  // A plan card picks that plan in the search bar and takes the guest there.
  document.querySelectorAll('.ins-kind[data-plan]').forEach(function (card) {
    card.addEventListener('click', function () {
      var radio = document.querySelector('.ins-sb input[name="plan"][value="' + card.dataset.plan + '"]');
      if (radio) { radio.checked = true; radio.dispatchEvent(new Event('change')); }
      setTimeout(function () { var f = document.getElementById('insDestInput'); if (f && !f.disabled) f.focus({ preventScroll: true }); }, 400);
    });
  });
</script>
@endpush
