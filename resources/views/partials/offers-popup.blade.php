{{--
  Welcome pop-up with the offers ticked "Show in the welcome pop-up".

  When it opens (a few seconds after the page loads):
   1. Each time someone opens the website (logged in or not): once per
      browser session — on the first Home / Flights / Hotels / Packages page
      they see.
   2. Right after a guest logs in or registers: on the next page they see,
      even if they closed it earlier in the session.
  Never on payment, booking or cancellation pages.

  Look: a sale banner like the big travel sites — headline and countdown on
  the left, coupon tiles on the right. From 1 to 25 December it is the
  Christmas design (snow, holly, red & green); otherwise the gold design.
--}}
@php
  $popBlocked = request()->routeIs('*payment*', '*.pay*', 'hotel.booking.*', 'flight.booking.*', '*cancel*', 'offers', 'login', 'register', 'password.*', 'verification.*');
  $popLanding = request()->routeIs('home', 'flights', 'hotels', 'packages*');
  $popAfterLogin = ! $popBlocked && auth()->check() && session()->pull('offers_popup_pending', false);
  // One offer only: the first ticked one by "Position in the list".
  $popCards = ! $popBlocked && ($popLanding || $popAfterLogin) ? array_slice(\App\Support\OfferHighlights::popup(), 0, 1) : [];

  $xmas = now()->month === 12 && now()->day <= 25;
  // Countdown to the last day of the chosen offers (end of that day).
  $popEnds = collect($popCards)->pluck('valid_to_iso')->filter()->max();
  $popEndsAt = $popEnds ? \Illuminate\Support\Carbon::parse($popEnds)->endOfDay() : null;
  $catIcon = ['flights' => '✈', 'hotels' => '🏨', 'cruises' => '🚢', 'packages' => '🌴'];
  $catName = ['flights' => 'Flight', 'hotels' => 'Hotel', 'cruises' => 'Cruise', 'packages' => 'Holiday'];
  $firstName = auth()->check() ? \Illuminate\Support\Str::of((string) auth()->user()->name)->before(' ') : '';
@endphp
@if($popCards)
{{-- Included from the layout, after <head> is out: load the styles here. --}}
<link rel="stylesheet" href="{{ asset('assets/css/components/offers-highlight.css') }}?v={{ filemtime(public_path('assets/css/components/offers-highlight.css')) }}">
<div class="tyo-pop {{ $xmas ? 'tyo-xmas' : '' }}" id="tyoPop" role="dialog" aria-modal="true" aria-labelledby="tyoPopTitle" data-force="{{ $popAfterLogin ? '1' : '0' }}">
  <div class="tyo-pop-box">
    <button type="button" class="tyo-pop-close" id="tyoPopClose" aria-label="Close offers">&times;</button>

    <div class="tyo-pop-hero">
      @if($xmas)
        <div class="tyo-snow" aria-hidden="true">@for($i = 0; $i < 18; $i++)<span style="--x:{{ ($i * 37) % 100 }}%;--d:{{ 6 + ($i % 5) }}s;--s:{{ 0.6 + ($i % 3) * 0.3 }};--delay:-{{ $i * 0.7 }}s">❄</span>@endfor</div>
        <svg class="tyo-holly" viewBox="0 0 120 70" aria-hidden="true"><path d="M60 38c-10-22-38-26-52-12 14 2 18 10 16 20 10-8 24-10 36-8z" fill="#1f7a3f"/><path d="M60 38c10-22 38-26 52-12-14 2-18 10-16 20-10-8-24-10-36-8z" fill="#2c9a52"/><circle cx="52" cy="42" r="7" fill="#d4202c"/><circle cx="66" cy="44" r="7" fill="#e0303b"/><circle cx="59" cy="33" r="7" fill="#c51a25"/><circle cx="50" cy="40" r="2" fill="#fff" opacity=".6"/></svg>
      @endif
      <p class="tyo-pop-eyebrow">{{ $popAfterLogin && $firstName ? 'Welcome, '.$firstName.'!' : ($xmas ? '🎄 Christmas Sale' : 'Limited Time Deals') }}</p>
      <h2 id="tyoPopTitle">
        @if($xmas)Merry <em>Christmas</em><br>Savings!@else Today's <em>Best Deals</em>@endif
      </h2>
      <p class="tyo-pop-sub">{{ $xmas ? 'Unwrap exclusive savings on flights & hotels — this festive season only.' : 'Handpicked offers on flights, hotels & holidays.' }}</p>

      @if($popEndsAt && $popEndsAt->isFuture())
        <div class="tyo-countdown" data-ends="{{ $popEndsAt->timestamp }}" data-now="{{ now()->timestamp }}">
          <span class="tyo-cd-label">Ends {{ $popEndsAt->format('j M') }} · in</span>
          <span class="tyo-cd-units">
            <span><b data-cd="d">0</b><small>days</small></span>
            <span><b data-cd="h">00</b><small>hrs</small></span>
            <span><b data-cd="m">00</b><small>min</small></span>
            <span><b data-cd="s">00</b><small>sec</small></span>
          </span>
        </div>
      @endif
    </div>

    <div class="tyo-pop-side">
      @if($xmas)
        {{-- Hanging baubles. --}}
        <div class="tyo-baubles" aria-hidden="true">
          <span class="tyo-bauble" style="--l:6%;--len:14px;--c:#e8b84a;--s:.8;--delay:-.3s"></span>
          <span class="tyo-bauble" style="--l:17%;--len:26px;--c:#d4202c;--s:1.1;--delay:0s"></span>
          <span class="tyo-bauble" style="--l:29%;--len:18px;--c:#1f7a3f;--s:.9;--delay:-1.5s"></span>
          <span class="tyo-bauble" style="--l:40%;--len:30px;--c:#e8b84a;--s:1.15;--delay:-1.2s"></span>
          <span class="tyo-bauble" style="--l:52%;--len:12px;--c:#d4202c;--s:.75;--delay:-2.1s"></span>
          <span class="tyo-bauble" style="--l:63%;--len:24px;--c:#1f7a3f;--s:1.05;--delay:-.6s"></span>
          <span class="tyo-bauble" style="--l:74%;--len:16px;--c:#c0c6cf;--s:.85;--delay:-1.8s"></span>
        </div>
      @endif
      <p class="tyo-pop-side-title">{{ $xmas ? 'Your Christmas gifts 🎁' : 'Offers for you' }}</p>
      <div class="tyo-coupons">
        @foreach($popCards as $i => $card)
          <div class="tyo-coupon tyo-c{{ $i % 3 }}">
            <span class="tyo-coupon-icon" aria-hidden="true">{{ $catIcon[$card['category']] ?? '🎁' }}</span>
            <span class="tyo-coupon-body">
              <span class="tyo-coupon-kind">{{ $catName[$card['category']] ?? 'Travel' }} Discount Coupon</span>
              <span class="tyo-coupon-value">{{ $card['discount'] ?? $card['title'] }}</span>
              @if($card['conditions'])<span class="tyo-coupon-cond">{{ $card['conditions'] }}</span>@endif
              @if($card['code'])
                <span class="tyo-coupon-code">{{ $card['code'] }}
                  <button type="button" class="tyo-copy" data-code="{{ $card['code'] }}" aria-label="Copy code {{ $card['code'] }}">COPY</button>
                </span>
              @endif
            </span>
          </div>
        @endforeach
      </div>
      <a href="{{ url('/offers') }}" class="tyo-pop-btn">{{ $xmas ? 'Explore Christmas Deals' : 'See All Offers' }} »</a>
      <p class="tyo-pop-tc">Apply the code on the review page before payment. T&amp;Cs apply.</p>
      @if($xmas)<p class="tyo-pop-wish" aria-hidden="true">🎄 Merry Christmas from TYT Luxe 🎄</p>@endif
    </div>
  </div>
</div>
@include('partials.offers-script')
@push('scripts')
<script>
  (function () {
    var pop = document.getElementById('tyoPop');
    if (!pop) return;
    var key = 'tyoOffersPopupShown';
    var forced = pop.getAttribute('data-force') === '1';
    // The corner offer ad (partials.offers-corner) waits for this pop-up:
    // it appears only once this one is closed, or won't open at all.
    var done = function () { window.tyoPopDone = true; document.dispatchEvent(new Event('tyo:popup-done')); };
    // Once per visit: sessionStorage lasts until the browser (tab) is closed.
    try { if (!forced && sessionStorage.getItem(key)) { done(); return; } } catch (e) {}
    window.tyoPopPending = true;

    // Countdown (server clock, so a wrong PC clock doesn't matter).
    var cd = pop.querySelector('.tyo-countdown');
    var timer = null;
    if (cd) {
      var endsIn = parseInt(cd.dataset.ends, 10) - parseInt(cd.dataset.now, 10);
      var start = Date.now();
      var pad = function (n) { return (n < 10 ? '0' : '') + n; };
      var tick = function () {
        var left = Math.max(0, endsIn - Math.floor((Date.now() - start) / 1000));
        cd.querySelector('[data-cd="d"]').textContent = Math.floor(left / 86400);
        cd.querySelector('[data-cd="h"]').textContent = pad(Math.floor(left % 86400 / 3600));
        cd.querySelector('[data-cd="m"]').textContent = pad(Math.floor(left % 3600 / 60));
        cd.querySelector('[data-cd="s"]').textContent = pad(left % 60);
      };
      tick();
    }

    var lastFocus = null;
    function close() {
      pop.classList.remove('open');
      clearInterval(timer);
      document.removeEventListener('keydown', onKey);
      if (lastFocus && lastFocus.focus) lastFocus.focus();
      done();
    }
    function onKey(e) { if (e.key === 'Escape') close(); }

    setTimeout(function () {
      // Not over another open dialog (login, date picker …).
      if (document.querySelector('[aria-modal="true"].open:not(#tyoPop), .modal.show')) { done(); return; }
      try { sessionStorage.setItem(key, '1'); } catch (e) {}
      lastFocus = document.activeElement;
      pop.classList.add('open');
      if (cd) timer = setInterval(tick, 1000);
      document.getElementById('tyoPopClose').focus();
      document.addEventListener('keydown', onKey);
    }, forced ? 1200 : 3000);

    document.getElementById('tyoPopClose').addEventListener('click', close);
    pop.addEventListener('click', function (e) { if (e.target === pop) close(); });
    pop.querySelector('.tyo-pop-btn').addEventListener('click', close);
  })();
</script>
@endpush
@endif
