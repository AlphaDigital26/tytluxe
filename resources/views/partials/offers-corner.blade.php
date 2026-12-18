{{--
  Corner offer ad (bottom-right of every website page).

  - On Flights / Hotels pages only flight / hotel offers. Elsewhere the offers ticked "Show in the welcome pop-up"; if none are ticked,
    the latest live offers.
  - On every website page (not maintenance / error pages), straight away as
    the page opens. Rotates through the offers every few seconds.
  - Waits for the welcome pop-up (partials.offers-popup): it opens only once
    that is closed, never on top of it.
  - × shrinks it to a small "Offers" tab for the rest of the visit (12 hours,
    every page and tab); it never opens by itself again. The tab opens it.
--}}
@php
  // On the Flights / Hotels pages that kind of offer first; if there is
  // none, every live offer, so the ad is on every page.
  $adAll = \App\Support\OfferHighlights::popup() ?: \App\Support\OfferHighlights::cards(null, 4);
  $adCat = request()->routeIs('flights*') ? 'flights' : (request()->routeIs('hotel*') ? 'hotels' : null);
  $adCards = $adCat
      ? (array_values(array_filter($adAll, fn ($c) => $c['category'] === $adCat)) ?: \App\Support\OfferHighlights::cards($adCat, 4) ?: $adAll)
      : $adAll;
  $adXmas = now()->month === 12 && now()->day <= 25;
  $adIcon = ['flights' => '✈', 'hotels' => '🏨', 'cruises' => '🚢', 'packages' => '🌴'];
  $adName = ['flights' => 'Flights', 'hotels' => 'Hotels', 'cruises' => 'Cruises', 'packages' => 'Holidays'];
@endphp
@if($adCards)
<link rel="stylesheet" href="{{ asset('assets/css/components/offers-highlight.css') }}?v={{ filemtime(public_path('assets/css/components/offers-highlight.css')) }}">
<aside class="tyo-ad {{ $adXmas ? 'tyo-xmas' : '' }}" id="tyoAd" aria-label="Offers">
  <div class="tyo-ad-card">
    <button type="button" class="tyo-ad-close" id="tyoAdClose" aria-label="Hide offers">&times;</button>
    <div class="tyo-ad-top">
      @if($adXmas)
        <div class="tyo-ad-snow" aria-hidden="true">@for($i = 0; $i < 10; $i++)<span style="--x:{{ ($i * 41) % 100 }}%;--d:{{ 4 + ($i % 4) }}s;--delay:-{{ $i * 0.6 }}s">❄</span>@endfor</div>
      @endif
      <span class="tyo-ad-ribbon">{{ $adXmas ? '🎁 Christmas Sale' : '🔥 Limited Deal' }}</span>
      <p class="tyo-ad-headline">{{ $adXmas ? 'Unwrap your savings!' : 'Grab it before it\'s gone!' }}</p>
    </div>
    <div class="tyo-ad-slides">
      @foreach($adCards as $i => $card)
        <div class="tyo-ad-slide{{ $i === 0 ? ' active' : '' }}">
          <div class="tyo-ad-row">
            <span class="tyo-ad-icon" aria-hidden="true">{{ $adIcon[$card['category']] ?? '🎁' }}</span>
            <span class="tyo-ad-body">
              <span class="tyo-ad-kind">On {{ $adName[$card['category']] ?? 'Travel' }}</span>
              <span class="tyo-ad-value">{{ $card['discount'] ?? $card['title'] }}</span>
            </span>
          </div>
          @if($card['conditions'])<p class="tyo-ad-cond">{{ $card['conditions'] }}</p>@endif
          @if($card['code'])
            <div class="tyo-ad-coupon">
              <span class="tyo-ad-code"><small>Use code</small>{{ $card['code'] }}</span>
              <button type="button" class="tyo-copy" data-code="{{ $card['code'] }}" aria-label="Copy code {{ $card['code'] }}">COPY</button>
            </div>
          @endif
          @if(! empty($card['valid_to_iso']))
            <p class="tyo-ad-ends">⏳ Valid till {{ \Illuminate\Support\Carbon::parse($card['valid_to_iso'])->format('j M') }}</p>
          @endif
        </div>
      @endforeach
    </div>
    @if(count($adCards) > 1)
      <div class="tyo-ad-dots">@foreach($adCards as $i => $card)<button type="button" class="{{ $i === 0 ? 'active' : '' }}" data-ad-go="{{ $i }}" aria-label="Offer {{ $i + 1 }}"></button>@endforeach</div>
    @endif
    <a href="{{ url('/offers') }}" class="tyo-ad-btn">View all offers »</a>
  </div>
  <button type="button" class="tyo-ad-tab" id="tyoAdTab" aria-label="Show offers">🎁 <span>Offers</span></button>
</aside>
@include('partials.offers-script')
@push('scripts')
<script>
  (function () {
    var ad = document.getElementById('tyoAd');
    if (!ad) return;
    var key = 'tyoOffersAdHidden';
    var slides = ad.querySelectorAll('.tyo-ad-slide');
    var dots = ad.querySelectorAll('[data-ad-go]');
    var cur = 0, rot = null;

    function go(n) {
      slides[cur].classList.remove('active'); if (dots[cur]) dots[cur].classList.remove('active');
      cur = (n + slides.length) % slides.length;
      slides[cur].classList.add('active'); if (dots[cur]) dots[cur].classList.add('active');
    }
    function startRot() { if (slides.length > 1 && !rot) rot = setInterval(function () { go(cur + 1); }, 5000); }
    function stopRot() { clearInterval(rot); rot = null; }
    dots.forEach(function (d) { d.addEventListener('click', function () { stopRot(); go(+d.dataset.adGo); startRot(); }); });
    ad.addEventListener('mouseenter', stopRot);
    ad.addEventListener('mouseleave', startRot);

    function show(mode) { ad.classList.remove('open', 'mini'); ad.classList.add(mode); if (mode === 'open') startRot(); else stopRot(); }
    // Closed once = stays a small tab on every page and every tab of the
    // site for the visit (12 hours), never popping open again by itself.
    var HIDE_MS = 12 * 60 * 60 * 1000;
    document.getElementById('tyoAdClose').addEventListener('click', function () {
      show('mini');
      try { localStorage.setItem(key, String(Date.now())); } catch (e) {}
    });
    document.getElementById('tyoAdTab').addEventListener('click', function () {
      show('open');
      try { localStorage.removeItem(key); } catch (e) {}
    });

    var hidden = false;
    try {
      var at = parseInt(localStorage.getItem(key) || '0', 10);
      hidden = at > 0 && Date.now() - at < HIDE_MS;
    } catch (e) {}

    if (hidden) { show('mini'); return; }
    // Only after the welcome pop-up has been closed (or isn't opening on
    // this page): never both at once.
    if (document.getElementById('tyoPop') && !window.tyoPopDone) {
      document.addEventListener('tyo:popup-done', function () { show('open'); }, { once: true });
    } else {
      show('open');
    }
  })();
</script>
@endpush
@endif
