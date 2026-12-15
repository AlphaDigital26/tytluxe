{{--
  Welcome pop-up with the offers ticked "Show in the welcome pop-up".

  When it opens (a few seconds after the page loads):
   1. Each time someone opens the website (logged in or not): once per
      browser session — on the first Home / Flights / Hotels / Packages page
      they see. Closing it keeps it away until the browser is closed and
      the site is opened again.
   2. Right after a guest logs in or registers: on the next page they see,
      even if they closed it earlier in the session.
  Never on payment, booking or cancellation pages (a pending "after login"
  pop-up waits for the next page where it may show).
--}}
@php
  $popBlocked = request()->routeIs('*payment*', '*.pay*', 'hotel.booking.*', 'flight.booking.*', '*cancel*', 'offers', 'login', 'register', 'password.*', 'verification.*');
  $popLanding = request()->routeIs('home', 'flights', 'hotels', 'packages*');
  $popAfterLogin = ! $popBlocked && auth()->check() && session()->pull('offers_popup_pending', false);
  $popCards = ! $popBlocked && ($popLanding || $popAfterLogin) ? \App\Support\OfferHighlights::popup() : [];
@endphp
@if($popCards)
{{-- Included from the layout, after <head> is out: load the styles here. --}}
<link rel="stylesheet" href="{{ asset('assets/css/components/offers-highlight.css') }}?v={{ filemtime(public_path('assets/css/components/offers-highlight.css')) }}">
<div class="tyo-pop" id="tyoPop" role="dialog" aria-modal="true" aria-labelledby="tyoPopTitle" data-force="{{ $popAfterLogin ? '1' : '0' }}">
  <div class="tyo-pop-box">
    <button type="button" class="tyo-pop-close" id="tyoPopClose" aria-label="Close offers">&times;</button>
    <div class="tyo-pop-hero">
      <p class="tyo-eyebrow">{{ $popAfterLogin ? 'Welcome, '.e(\Illuminate\Support\Str::of(auth()->user()->name)->before(' ')) : 'Just for you' }}</p>
      <h2 id="tyoPopTitle">Today's <em>Best Deals</em></h2>
    </div>
    <div class="tyo-pop-list">
      @foreach($popCards as $card)
        @include('partials.offer-card', ['card' => $card])
      @endforeach
    </div>
    <div class="tyo-pop-foot">
      <a href="{{ url('/offers') }}" class="tyo-pop-btn">See All Offers</a>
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
    // Once per visit: sessionStorage lasts until the browser (tab) is closed.
    try { if (!forced && sessionStorage.getItem(key)) return; } catch (e) {}

    var lastFocus = null;
    function close() {
      pop.classList.remove('open');
      document.removeEventListener('keydown', onKey);
      if (lastFocus && lastFocus.focus) lastFocus.focus();
    }
    function onKey(e) { if (e.key === 'Escape') close(); }

    setTimeout(function () {
      // Not over another open dialog (login, date picker …).
      if (document.querySelector('[aria-modal="true"].open:not(#tyoPop), .modal.show')) return;
      try { sessionStorage.setItem(key, '1'); } catch (e) {}
      lastFocus = document.activeElement;
      pop.classList.add('open');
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
