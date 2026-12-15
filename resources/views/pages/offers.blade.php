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

{{-- FILTER TABS --}}
<div class="filter-bar">
  @foreach($filterTabs as $tab)
    <button
      class="filter-btn {{ $loop->first ? 'active' : '' }}"
      onclick="filterOffers('{{ $tab['key'] }}', this)"
    >{{ $tab['label'] }}</button>
  @endforeach
</div>

{{-- ── DYNAMIC OFFER CATEGORIES ── --}}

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
    @php
      $trackId = $category['category_key'] . '-track';
      $dotsId  = $category['category_key'] . '-dots';
    @endphp

    @if($catIndex > 0)
      <div class="s-divider"><span>✦</span></div>
    @endif

    <div class="slider-section" data-category="{{ $category['category_key'] }}">

      <div class="slider-header">
        <div>
          @if(!empty($category['slider_label']))
            <div class="slider-label">{{ $category['slider_label'] }}</div>
          @endif
          @if(!empty($category['slider_title']))
            <div class="slider-title">{!! $category['slider_title'] !!}</div>
          @endif
        </div>
        <div class="slider-arrows">
          <button class="arrow-btn" onclick="slide('{{ $trackId }}',-1)" aria-label="Previous">&#8592;</button>
          <button class="arrow-btn" onclick="slide('{{ $trackId }}', 1)" aria-label="Next">&#8594;</button>
        </div>
      </div>

      <div class="slider-track" id="{{ $trackId }}">
        @foreach($category['cards'] as $card)
          <div class="offer-card">
            
            @if(!empty($card['coming_soon']))
              <div class="coupon-soon-ribbon">Coming Soon</div>
            @endif

            <div class="coupon-left">
              <h3 class="coupon-title">{{ $card['name'] }}</h3>
              <div class="coupon-subtitle">{{ $card['subtitle'] ?? $category['slider_label'] ?? '' }}</div>
              <div class="coupon-desc-wrap">
                <p class="coupon-desc" id="desc-{{ $loop->parent->index }}-{{ $loop->index }}" style="display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;">
                  @if(!empty($card['destination']) || !empty($card['duration']))
                    <strong>{{ $card['destination'] ?? '' }} {{ !empty($card['duration']) ? '('.$card['duration'].')' : '' }}</strong><br>
                  @endif
                  @if(!empty($card['description']))
                    {{ $card['description'] }}<br>
                  @endif
                  @if(!empty($card['price']))
                    From {{ $card['price'] }}.
                  @endif
                  @if(!empty($card['discount_label']))
                    <span style="color: var(--green);">{{ $card['discount_label'] }}</span>
                  @endif
                  @if(!empty($card['min_order']) || !empty($card['first_booking']) || !empty($card['flight_scope']))
                    <br><small>{{ collect([
                      !empty($card['min_order']) ? 'On bookings of '.$card['min_order'].' or more' : null,
                      !empty($card['first_booking']) ? 'First booking only' : null,
                      $card['flight_scope'] ?? null,
                    ])->filter()->implode(' · ') }}.</small>
                  @endif
                </p>
                <div style="display: flex; gap: 10px; align-items: center; margin-top: 4px;">
                   <button class="read-more-btn" style="margin-top:0;" onclick="toggleDesc('desc-{{ $loop->parent->index }}-{{ $loop->index }}', this)">Read more</button>
                   @if(!empty($card['terms']))
                     <button class="terms-btn" onclick="openTermsModal('terms-{{ $loop->parent->index }}-{{ $loop->index }}')">*T&Cs apply</button>
                     <div id="terms-{{ $loop->parent->index }}-{{ $loop->index }}" style="display:none;">{!! $card['terms'] !!}</div>
                   @endif
                </div>
              </div>
            </div>

            @if(!empty($card['coming_soon']))
              <div class="coupon-right">
                <div class="coupon-use">STATUS</div>
                <div class="coupon-code" style="font-size: 11px; color: var(--gold);">DROPPING SOON</div>
                <button class="coupon-btn" onclick="openNotifyModal()">NOTIFY ME</button>
              </div>
            @elseif(!empty($card['promo_code']))
              <div class="coupon-right">
                <div class="coupon-use">USE CODE</div>
                <div class="coupon-code" id="code-{{ $loop->parent->index }}-{{ $loop->index }}">{{ $card['promo_code'] }}</div>
                <button class="coupon-btn" onclick="copyCode(this, '{{ $card['promo_code'] }}')">COPY CODE</button>
              </div>
            @else
              <div class="coupon-right">
                <div class="coupon-use">VALID TILL</div>
                <div class="coupon-code" style="font-size: 11px;">{{ $card['valid_to'] ?? 'LIMITED' }}</div>
                <a href="{{ $card['enquire_link'] ?? $ctaWhatsapp }}" class="coupon-btn" target="_blank" rel="noopener">ENQUIRE</a>
              </div>
            @endif

          </div>
        @endforeach
      </div>

      @if(count($category['cards']) > 1)
        <div class="slider-dots" id="{{ $dotsId }}">
          @foreach($category['cards'] as $di => $__)
            <div class="dot {{ $di === 0 ? 'active' : '' }}" onclick="scrollToDot('{{ $trackId }}', {{ $di }})"></div>
          @endforeach
        </div>
      @endif

    </div>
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
  <div class="bottom-card" style="max-width: 600px; text-align: left;">
    <button class="notify-modal-close" onclick="closeTermsModal()" aria-label="Close">&times;</button>
    <span class="bc-tag">Important Information</span>
    <h3 style="margin-bottom: 1.5rem;">Terms &amp; Conditions</h3>
    <div id="termsContent" style="font-size: 13px; color: var(--w80); line-height: 1.6; max-height: 50vh; overflow-y: auto; padding-right: 1rem;">
       {{-- Content injected via JS --}}
    </div>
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
