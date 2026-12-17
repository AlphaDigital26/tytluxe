{{--
  One offer card ($card from OfferHighlights), laid out like MakeMyTrip's:
  photo | category, title, one line; then code · T&C's Apply · BOOK NOW.
  The whole card opens the booking page.
--}}
@php
  $cat = $card['category'];
  $catLabel = ['flights' => 'Flights', 'hotels' => 'Hotels', 'cruises' => 'Cruises', 'packages' => 'Holidays'][$cat] ?? ucfirst($cat);
  $photo = $card['image'] ?: asset('assets/images/stock/'.([
      'flights' => 'photo-1436491865332-7a61a109cc05-700.webp',
      'hotels' => 'photo-1566073771259-6a8506099945-1200.webp',
      'packages' => 'photo-1507525428034-b723cf961d3e-700.webp',
      'cruises' => 'photo-1548574505-5e239809ee19-1400.webp',
  ][$cat] ?? 'photo-1507525428034-b723cf961d3e-700.webp'));
  $bookUrl = url(['flights' => '/flights', 'hotels' => '/hotels', 'cruises' => '/cruises', 'packages' => '/packages'][$cat] ?? '/offers');
  // Packages are booked offline: the card leads to packages with the code
  // remembered, so the guest can quote it in their enquiry.
  $isPackageOffer = $cat === 'packages';
  if ($isPackageOffer && $card['code'] && ! $card['coming_soon']) {
      $bookUrl = url('/packages').'?offer='.urlencode($card['code']);
  }
  $endsSoon = ! empty($card['valid_to_iso']) && now()->diffInDays(\Illuminate\Support\Carbon::parse($card['valid_to_iso']), false) <= 3;
@endphp
<article class="tyo-card" data-cat="{{ $cat }}">
  <a class="tyo-card-link" href="{{ $bookUrl }}" aria-label="{{ $card['title'] }} — book now"></a>
  <div class="tyo-card-main">
    <div class="tyo-thumb">
      <span class="tyo-thumb-img" style="background-image:url('{{ $photo }}')"></span>
      @if($endsSoon)<span class="tyo-thumb-flag">Ends soon</span>@endif
      @if($card['discount'])<span class="tyo-thumb-tag">{{ $card['discount'] }}</span>@endif
    </div>
    <div class="tyo-info">
      <p class="tyo-cat">{{ $card['subtitle'] ?: $catLabel }}</p>
      <h3 class="tyo-card-title">{{ $card['title'] }}</h3>
      @if($card['description'] || $card['conditions'])
        <p class="tyo-card-desc">{{ $card['description'] ?: $card['conditions'] }}</p>
      @endif
      @if($card['coming_soon'])
        <span class="tyo-code tyo-soon">Dropping soon</span>
      @elseif($card['code'])
        <span class="tyo-code">Code: <b>{{ $card['code'] }}</b><button type="button" class="tyo-copy" data-code="{{ $card['code'] }}" aria-label="Copy code {{ $card['code'] }}">COPY</button></span>
      @endif
      @if($isPackageOffer && $card['code'] && ! $card['coming_soon'])
        <p class="tyo-card-desc" style="margin-top:6px;">Mention this code when you enquire &mdash; our team applies it to your quote.</p>
      @endif
    </div>
  </div>
  <div class="tyo-card-foot">
    <span class="tyo-tnc">@if($card['valid_to'])<span aria-hidden="true">🕒</span> Till {{ \Illuminate\Support\Str::beforeLast($card['valid_to'], ' ') }} · @endif T&amp;C's apply</span>
    <span class="tyo-book">{{ $isPackageOffer ? 'ENQUIRE NOW' : 'BOOK NOW' }}</span>
  </div>
</article>
