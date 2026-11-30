@extends('layouts.frontend')

@section('meta_title', 'Cab Booking — Airport Transfers, Outstation & Local Cabs | TYT Luxe')
@section('meta_description', 'Book chauffeur-driven cabs with TYT Luxe: airport pickups and drops, outstation trips and local rides, with all-inclusive prices and free cancellation up to 24 hours before pickup.')

@push('styles')
@pageStyle('pages/cabs')
@endpush

@section('content')
<div class="tyt-cabs">
  {{-- TODO(client): swap these for car / chauffeur photos when available. --}}
  <x-hero-carousel
    :slides="[
      '/assets/images/stock/photo-1476514525535-07fb3b4ae5f1-1600.webp',
      '/assets/images/stock/photo-1500375592092-40eb2168fd21-1600.webp',
      '/assets/images/stock/photo-1507525428034-b723cf961d3e-1600.webp'
    ]"
    eyebrow="Chauffeured Cabs"
    title="Arrive in <em>Comfort</em>"
    subtitle="Airport transfers, outstation trips and local rides —<br>professional drivers, all-inclusive prices."
  />

  <div class="cab-sb-outer" id="book-cab">
    @if(session('booking_error'))
      <div class="cab-flash" role="alert">{{ session('booking_error') }}</div>
    @endif
    @if($errors->any())
      <div class="cab-flash" role="alert">{{ $errors->first() }}</div>
    @endif
    @if($bookingEnabled)
      @include('partials.cab-search-widget')
    @else
      <div class="cab-notice">{{ $disabledMessage }}</div>
    @endif
  </div>

  @if($bookingEnabled)
  <div class="cab-extras">
    {{-- Recent searches: filled from this browser's history by the script below. --}}
    <section class="cab-recent" id="cabRecent" hidden aria-labelledby="cabRecentTitle">
      <div class="cab-sec-head">
        <h2 id="cabRecentTitle">Recent searches</h2>
        <button type="button" class="cab-link-btn" id="cabRecentClear">Clear</button>
      </div>
      <div class="cab-recent-list" id="cabRecentList"></div>
    </section>

    @if(!empty($upcomingFlights))
      <section class="cab-flights" aria-labelledby="cabFlightsTitle">
        <div class="cab-sec-head">
          <h2 id="cabFlightsTitle">Your upcoming flights</h2>
          <span class="cab-sec-sub">Add an airport pickup for when you land</span>
        </div>
        <div class="cab-table-wrap">
          <table class="cab-table">
            <thead>
              <tr><th scope="col">Booking ID</th><th scope="col">Passenger</th><th scope="col">Flight</th><th scope="col">Lands</th><th scope="col"><span class="sr-only">Action</span></th></tr>
            </thead>
            <tbody>
              @foreach($upcomingFlights as $f)
                <tr>
                  <td><a href="{{ route('hotel.booking.confirmation', $f['reference']) }}">{{ $f['reference'] }}</a></td>
                  <td>{{ $f['name'] }}</td>
                  <td>{{ $f['route'] }}<div class="cab-td-sub">{{ $f['airport'] }}</div></td>
                  <td>{{ $f['arrives']->format('D, j M Y') }}<div class="cab-td-sub">{{ $f['arrives']->format('g:i A') }}</div></td>
                  <td class="cab-td-act"><a class="cab-add-btn" href="{{ route('cabs', $f['cabQuery']) }}#book-cab"><i class="fa-solid fa-car-side" aria-hidden="true"></i> Add Cab</a></td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </section>
    @endif
  </div>
  @endif

  <div class="tyt-dark">
   <div class="cab-inner">
    <p class="tyt-label">Cab Services</p>
    <h2 class="tyt-title-light">Where Can We Take You?</h2>
    <div class="cab-kinds">
      <a href="#book-cab" class="cab-kind" data-journey="airport_transfer">
        <span class="cab-kind-icon"><i class="fa-solid fa-plane-arrival" aria-hidden="true"></i></span>
        <h3>Airport Transfers</h3>
        <p>Pickup from or drop to the airport. Your driver tracks your flight and waits for you at arrivals with a name card.</p>
        <span class="cab-kind-cta">Book airport cab <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span>
      </a>
      <a href="#book-cab" class="cab-kind" data-journey="outstation">
        <span class="cab-kind-icon"><i class="fa-solid fa-route" aria-hidden="true"></i></span>
        <h3>Outstation</h3>
        <p>City to city, one way or return. Ideal for weekend getaways and business trips, with no hidden charges.</p>
        <span class="cab-kind-cta">Book outstation cab <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span>
      </a>
      <a href="#book-cab" class="cab-kind" data-journey="local">
        <span class="cab-kind-icon"><i class="fa-solid fa-city" aria-hidden="true"></i></span>
        <h3>Local</h3>
        <p>Rides within the city — meetings, shopping, dinners or sightseeing, in a clean, comfortable car.</p>
        <span class="cab-kind-cta">Book local cab <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span>
      </a>
    </div>
   </div>
  </div>

  <div class="tyt-feat-wrap"><div class="tyt-feat-row">
    <div class="tyt-feat"><span class="tyt-feat-icon"><i class="fa-solid fa-indian-rupee-sign" aria-hidden="true"></i></span><div><p class="tyt-feat-title">All-inclusive prices</p><p class="tyt-feat-desc">Tolls, taxes and driver charges included in the price you see.</p></div></div>
    <div class="tyt-feat"><span class="tyt-feat-icon"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i></span><div><p class="tyt-feat-title">Free cancellation</p><p class="tyt-feat-desc">Most cabs can be cancelled free before pickup.</p></div></div>
    <div class="tyt-feat"><span class="tyt-feat-icon"><i class="fa-solid fa-location-dot" aria-hidden="true"></i></span><div><p class="tyt-feat-title">Live driver tracking</p><p class="tyt-feat-desc">Follow your driver on the map once your cab is on the way.</p></div></div>
    <div class="tyt-feat"><span class="tyt-feat-icon"><i class="fa-solid fa-headset" aria-hidden="true"></i></span><div><p class="tyt-feat-title">24/7 support</p><p class="tyt-feat-desc">Call or WhatsApp us any time: {{ $company['phone'] }}.</p></div></div>
  </div></div>
</div>
@endsection

@push('scripts')
<script>
  // Recent searches (saved by the search bar in this browser).
  (function () {
    var box = document.getElementById('cabRecent');
    if (!box) return;
    var list;
    try { list = JSON.parse(localStorage.getItem('tytCabRecent') || '[]'); } catch (e) { return; }
    if (!list.length) return;
    var short = function (p) { return (p || '').split(',')[0].trim(); };
    var types = { airport_transfer: 'Airport', outstation: 'Outstation', local: 'Local' };
    var minLead = Date.now() + {{ \App\Services\CabBookingService::MIN_LEAD_MINUTES }} * 60000;
    var wrap = document.getElementById('cabRecentList');
    list.forEach(function (r) {
      var when = r.pickup ? new Date(r.pickup) : null;
      var past = !when || when.getTime() < minLead;
      var card = document.createElement('button');
      card.type = 'button';
      card.className = 'cab-recent-card';
      var top = document.createElement('div'); top.className = 'cab-recent-top';
      var route = document.createElement('span'); route.className = 'cab-recent-route'; route.textContent = short(r.from) + ' → ' + short(r.to);
      var tag = document.createElement('span'); tag.className = 'cab-recent-tag'; tag.textContent = (types[r.journey] || 'Cab') + ' · ' + (r.trip === 'roundtrip' ? 'Round trip' : 'One way');
      top.appendChild(route); top.appendChild(tag);
      var meta = document.createElement('div'); meta.className = 'cab-recent-meta';
      meta.textContent = (when ? when.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' }) + ', ' + when.toLocaleTimeString('en-GB', { hour: 'numeric', minute: '2-digit', hour12: true }) : '') + ' · ' + (r.passengers || 1) + ' passengers · ' + (r.bags || 0) + ' bags';
      var note = document.createElement('div'); note.className = 'cab-recent-meta past';
      if (past) note.textContent = 'Date has passed — pick a new time';
      card.appendChild(top); card.appendChild(meta); if (past) card.appendChild(note);
      card.addEventListener('click', function () {
        var q = Object.assign({}, r);
        if (past) { delete q.pickup; delete q.return; location.href = @json(route('cabs')) + '?' + new URLSearchParams(q) + '#book-cab'; return; }
        location.href = @json(route('cabs.search')) + '?' + new URLSearchParams(q);
      });
      wrap.appendChild(card);
    });
    box.hidden = false;
    document.getElementById('cabRecentClear').addEventListener('click', function () {
      try { localStorage.removeItem('tytCabRecent'); } catch (e) {}
      box.hidden = true;
    });
  })();

  // A service card picks that cab type in the search bar and takes the guest there.
  document.querySelectorAll('.cab-kind[data-journey]').forEach(function (card) {
    card.addEventListener('click', function () {
      var radio = document.querySelector('.cab-sb input[name="journey"][value="' + card.dataset.journey + '"]');
      if (radio) radio.checked = true;
      setTimeout(function () { var f = document.getElementById('cabFrom'); if (f) f.focus({ preventScroll: true }); }, 400);
    });
  });
</script>
@endpush
