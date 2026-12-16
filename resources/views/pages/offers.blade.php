@extends('layouts.frontend')

@section('meta_title', 'Exclusive Travel Offers & Deals — Limited Time Discounts | TYT Luxe')
@section('meta_description', 'Explore exclusive limited-time travel deals and offers from TYT Luxe. Discover discounted luxury hotel packages, cruise deals and special promotions tailored for Indian travellers.')

@push('styles')
@pageStyle('pages/offers')
@endpush

@section('content')

<div class="offers-page-wrap">

{{-- HERO --}}
<x-hero-carousel
  :slides="$heroImages"
  :eyebrow="$heroEyebrow"
  :title="$heroTitle"
  :subtitle="$heroSubtitle"
  ctaText=""
  ctaLink=""
/>

@php
  $offerCount = collect($categories)->sum(fn ($c) => count($c['cards']));
  $catCounts = collect($categories)->mapWithKeys(fn ($c) => [$c['category_key'] => count($c['cards'])]);
  $photos = [
    'flights' => 'photo-1436491865332-7a61a109cc05-700.webp',
    'hotels' => 'photo-1566073771259-6a8506099945-1200.webp',
    'packages' => 'photo-1507525428034-b723cf961d3e-700.webp',
    'cruises' => 'photo-1548574505-5e239809ee19-1400.webp',
  ];
  $bookUrls = ['flights' => url('/flights'), 'hotels' => url('/hotels'), 'packages' => url('/packages'), 'cruises' => url('/cruises')];
@endphp

{{-- FILTER TABS (sticky) --}}
<div class="op-bar">
  <div class="op-bar-inner">
    <div class="filter-bar op-tabs" role="tablist">
      @foreach($filterTabs as $tab)
        @php $n = $tab['key'] === 'all' ? $offerCount : ($catCounts[$tab['key']] ?? 0); @endphp
        @if($tab['key'] === 'all' || $n > 0)
          <button type="button" role="tab" class="filter-btn {{ $loop->first ? 'active' : '' }}" onclick="filterOffers('{{ $tab['key'] }}', this)">
            {{ $tab['key'] === 'packages' ? 'Holidays' : $tab['label'] }} <small>{{ $n }}</small>
          </button>
        @endif
      @endforeach
    </div>
  </div>
</div>

@if($offerCount)
{{-- HOW IT WORKS --}}
<div class="op-steps" aria-label="How to use an offer">
  <div class="op-step"><span>1</span><div><b>Copy a code</b><small>Tap COPY on any offer below</small></div></div>
  <div class="op-step"><span>2</span><div><b>Search &amp; pick</b><small>Choose your flight, hotel or holiday</small></div></div>
  <div class="op-step"><span>3</span><div><b>Apply before paying</b><small>Paste it on the review page &amp; save</small></div></div>
</div>
@endif

{{-- EMPTY STATE (Shown via JS when active tab has 0 offers) --}}
<div class="offers-empty-state" id="dynamicEmptyState" style="display: {{ empty($categories) ? 'flex' : 'none' }};">
  <div class="oes-inner">
    <span class="oes-icon">🎁</span>
    <div class="oes-eyebrow">Stay Tuned</div>
    <h2 class="oes-heading">Exciting Offers are <em>Coming Soon</em></h2>
    <p class="oes-body">We're handpicking the finest deals on luxury hotels, cruises, flights &amp; packages — curated just for you. Check back shortly, or leave your number and we'll WhatsApp you the moment a deal drops.</p>
    <button class="oes-btn" onclick="openNotifyModal()">
      Notify Me When Deals Drop
    </button>
  </div>
</div>

@foreach($categories as $catIndex => $category)
  <section class="slider-section op-section" data-category="{{ $category['category_key'] }}">
    <div class="op-section-head">
      <div>
        @if(!empty($category['slider_label']))<div class="slider-label">{{ $category['slider_label'] }}</div>@endif
        @if(!empty($category['slider_title']))<h2 class="slider-title">{!! $category['slider_title'] !!}</h2>@endif
      </div>
      <span class="op-count">{{ count($category['cards']) }} {{ \Illuminate\Support\Str::plural('offer', count($category['cards'])) }}</span>
    </div>

    <div class="op-grid">
      @foreach($category['cards'] as $card)
        @php
          $cid = $loop->parent->index.'-'.$loop->index;
          $cat = $card['category'];
          $photo = $card['resolved_image'] ?: asset('assets/images/stock/'.($photos[$cat] ?? $photos['packages']));
          $chips = collect([
            !empty($card['min_order']) ? 'Min. booking '.$card['min_order'] : null,
            !empty($card['first_booking']) ? 'First booking only' : null,
            $card['flight_scope'] ?? null,
            !empty($card['destination']) ? $card['destination'].(!empty($card['duration']) ? ' · '.$card['duration'] : '') : null,
            !empty($card['price']) ? 'From '.$card['price'] : null,
          ])->filter();
        @endphp
        <article class="op-card">
          <div class="op-thumb">
            <span class="op-thumb-img" style="background-image:url('{{ $photo }}')"></span>
            @if(!empty($card['coming_soon']))
              <span class="op-flag op-flag-soon">Coming soon</span>
            @elseif(!empty($card['ends_soon']))
              <span class="op-flag">Ends soon</span>
            @endif
            @if(!empty($card['discount_label']))<span class="op-tag">{{ $card['discount_label'] }}</span>@endif
          </div>

          <div class="op-body">
            <p class="op-sub">{{ $card['subtitle'] ?: $category['slider_label'] }}</p>
            <h3 class="op-title">{{ $card['name'] }}</h3>
            @if(!empty($card['description']))<p class="op-desc">{{ $card['description'] }}</p>@endif
            @if($chips->isNotEmpty())
              <div class="op-chips">@foreach($chips as $chip)<span>{{ $chip }}</span>@endforeach</div>
            @endif

            @if(empty($card['coming_soon']) && !empty($card['promo_code']))
              <div class="op-code">
                <span>Use code</span><b>{{ $card['promo_code'] }}</b>
                <button type="button" onclick="copyCode(this, '{{ $card['promo_code'] }}')">COPY</button>
              </div>
            @endif
          </div>

          <div class="op-foot">
            <div class="op-meta">
              @if(!empty($card['valid_to']))<span>🕒 Valid till {{ $card['valid_to'] }}</span>@endif
              @if(!empty($card['terms']))
                <button type="button" class="op-tnc" onclick="openTermsModal('terms-{{ $cid }}', @js($card['name']))">T&amp;Cs apply</button>
                <div id="terms-{{ $cid }}" hidden>{!! $card['terms'] !!}</div>
              @endif
            </div>
            @if(!empty($card['coming_soon']))
              <button type="button" class="op-cta" onclick="openNotifyModal()">NOTIFY ME</button>
            @elseif(!empty($card['promo_code']) && $cat !== 'cruises')
              <a class="op-cta" href="{{ $bookUrls[$cat] ?? url('/') }}">BOOK NOW ›</a>
            @else
              <a class="op-cta" href="{{ $card['enquire_link'] ?? $ctaWhatsapp }}" target="_blank" rel="noopener">ENQUIRE ›</a>
            @endif
          </div>
        </article>
      @endforeach
    </div>
  </section>
@endforeach

{{-- NOTIFY MODAL (Always rendered as a popup) --}}
<div class="notify-modal" id="notifyModal" onclick="if(event.target===this) closeNotifyModal()">
  <div class="bottom-card">
    <button class="notify-modal-close" onclick="closeNotifyModal()" aria-label="Close">&times;</button>
    @if(!empty($ctaTag))<span class="bc-tag">{{ $ctaTag }}</span>@endif
    @if(!empty($ctaHeading))<h3>{!! $ctaHeading !!}</h3>@endif
    @if(!empty($ctaBody))<p>{{ $ctaBody }}</p>@endif
    <form class="notify-form" onsubmit="handleNotify(event)">
      <input type="tel" id="notifyPhone" placeholder="+91 XXXXX XXXXX" required>
      <button type="submit">Notify Me</button>
    </form>
    @if(!empty($ctaNotifyNote))<p class="notify-note">{{ $ctaNotifyNote }}</p>@endif
    <div class="or-row"><span>OR</span></div>
    <a href="{{ $ctaWhatsapp }}" target="_blank" class="wa-btn">
      <svg viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
      {{ $ctaWaLabel }}
    </a>
  </div>
</div>
</div>

{{-- TERMS MODAL --}}
<div class="notify-modal" id="termsModal" onclick="if(event.target===this) closeTermsModal()">
  <div class="bottom-card tnc-card" role="dialog" aria-modal="true" aria-labelledby="tncTitle">
    <button class="notify-modal-close" onclick="closeTermsModal()" aria-label="Close">&times;</button>
    <div class="tnc-head">
      <span class="tnc-icon" aria-hidden="true">📜</span>
      <div>
        <span class="bc-tag">Terms &amp; Conditions</span>
        <h3 id="tncTitle">Offer details</h3>
      </div>
    </div>
    <div class="tnc-scroll">
      <div id="termsContent"></div>
    </div>
    <button type="button" class="tnc-ok" onclick="closeTermsModal()">Got it</button>
  </div>
</div>

</div>{{-- .offers-page-wrap --}}

@endsection

@push('scripts')
<script>
  // Server values for this page's script (assets/js/pages/offers.js).
  window.offersPage = {{ Js::from(['enquiryUrl' => route('enquiries.store'), 'csrfToken' => csrf_token()]) }};
</script>
@pageScript('pages/offers')
@endpush
