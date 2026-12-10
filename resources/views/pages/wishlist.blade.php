@extends('layouts.frontend')

@section('meta_title', 'My Wishlist — Saved Luxury Stays & Sanctuaries | TYT Luxe')
@section('meta_robots', 'noindex, follow')
@section('meta_description', 'View and manage your curated wishlist of handpicked luxury hotels, boutique sanctuaries, and heritage stays across India and worldwide on TYT Luxe.')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com" />
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;0,700;1,400;1,600&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />

@pageStyle('pages/wishlist')
@endpush

@section('content')
<div class="wl-page-wrapper">

  <!-- ================= HERO ================= -->
  <section class="wl-hero">
    <div class="container">
      <div class="wl-hero-inner">
        <nav class="wl-breadcrumb" aria-label="Breadcrumb">
          <a href="{{ route('home') }}">Home</a>
          <span>&rsaquo;</span>
          <a href="{{ route('hotels') }}">Hotels</a>
          <span>&rsaquo;</span>
          <span>Wishlist</span>
        </nav>
        <span class="wl-kicker">Private Collection</span>
        <h1 class="wl-hero-title">Your Curated <span>Wishlist</span></h1>
        <p class="wl-hero-sub">
          Handpicked luxury sanctuaries, bespoke holiday packages, and flight experiences saved for your upcoming journeys.
        </p>
      </div>
    </div>
  </section>

  <!-- ================= MAIN SECTION ================= -->
  <section class="wl-content-section">
    <div class="container">
      <div class="wl-content-inner">

    <!-- Category Tabs -->
    <div class="wl-category-nav">
      <div class="wl-category-tabs" role="tablist" aria-label="Wishlist Categories">
        <button type="button" class="wl-tab-btn active" role="tab" id="wlTabHotels" aria-selected="true" onclick="switchWishlistTab('hotel')">
          <svg class="wl-tab-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M3 21h18M3 7v14M21 7v14M6 11h2M6 15h2M11 11h2M11 15h2M16 11h2M16 15h2M9 3h6v4H9z"/>
          </svg>
          <span>Hotels</span>
          <span class="wl-tab-badge" id="wlTabBadgeHotels">0</span>
        </button>

        <button type="button" class="wl-tab-btn" role="tab" id="wlTabPackages" aria-selected="false" onclick="switchWishlistTab('package')">
          <svg class="wl-tab-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <rect x="2" y="7" width="20" height="14" rx="2" ry="2"/>
            <path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>
          </svg>
          <span>Packages</span>
          <span class="wl-tab-badge" id="wlTabBadgePackages">0</span>
        </button>

        <button type="button" class="wl-tab-btn" role="tab" id="wlTabFlights" aria-selected="false" onclick="switchWishlistTab('flight')">
          <svg class="wl-tab-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M17.8 19.2 16 11l3.5-3.5C21 6 21.5 4 21 3c-1-.5-3 0-4.5 1.5L13 8 4.8 6.2c-.5-.1-.9.1-1.1.5l-.3.5c-.2.5-.1 1 .3 1.3L9 12l-2 3H4l-1 1 3 2 2 3 1-1v-3l3-2 3.5 5.3c.3.4.8.5 1.3.3l.5-.3c.4-.2.6-.6.5-1.1z"/>
          </svg>
          <span>Flights</span>
          <span class="wl-tab-badge" id="wlTabBadgeFlights">0</span>
        </button>
      </div>
    </div>

    <!-- Action Toolbar (Active when items exist) -->
    <div class="wl-toolbar" id="wlToolbar">
      <div class="wl-stats">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="var(--wl-gold)" stroke="currentColor" stroke-width="1.5">
          <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
        </svg>
        <span id="wlStatsLabel">Saved Properties:</span>
        <span class="wl-stats-badge" id="wlStatsCount">0</span>
      </div>

      <div class="wl-actions">
        <button type="button" class="wl-btn-clear" id="wlClearBtn" onclick="openClearModal()">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <polyline points="3 6 5 6 21 6"></polyline>
            <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
          </svg>
          <span id="wlClearBtnText">Clear Hotels</span>
        </button>

        <a href="{{ route('hotels') }}" class="wl-btn-explore" id="wlExploreBtn">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <circle cx="11" cy="11" r="8"></circle>
            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
          </svg>
          <span id="wlExploreBtnText">Explore More Hotels</span>
        </a>
      </div>
    </div>

    <!-- Wishlist Cards Grid -->
    <div class="wl-grid" id="wlGrid">
      {{-- Dynamically populated via tytWishlist in JS --}}
    </div>

    <!-- Empty State -->
    <div class="wl-empty" id="wlEmptyState">
      <div class="wl-empty-icon" id="wlEmptyIcon">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
          <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
        </svg>
      </div>
      <h2 class="wl-empty-title" id="wlEmptyTitle">Your Hotel Wishlist is Empty</h2>
      <p class="wl-empty-sub" id="wlEmptySub">
        You haven't saved any sanctuaries yet. As you browse our curated hotels and suites, tap the heart icon to curate your personal collection of dream stays.
      </p>
      <a href="{{ route('hotels') }}" class="wl-empty-cta" id="wlEmptyCta">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
          <circle cx="11" cy="11" r="8"></circle>
          <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
        </svg>
        <span id="wlEmptyCtaText">Discover Luxury Hotels</span>
      </a>

      <div class="wl-quick-destinations" id="wlEmptySuggestions">
        @if(isset($destinations) && $destinations->isNotEmpty())
        <div class="wl-dest-caption" id="wlEmptySuggCaption">Popular Luxury Destinations</div>
        <div class="wl-dest-chips" id="wlEmptyChips">
          @foreach($destinations as $dest)
            <a href="{{ route('hotels', ['destination' => $dest->name]) }}" class="wl-dest-chip">
              {{ $dest->name }}
            </a>
          @endforeach
        </div>
        @endif
      </div>
    </div>

    <!-- Recommended Stays Section (Always provides luxurious inspiration) -->
    @if(isset($featuredHotels) && $featuredHotels->isNotEmpty())
    <section class="wl-recom-section" id="wlRecomSection">
      <div class="wl-recom-header">
        <h2 class="wl-recom-title">Handpicked <span>Inspirations</span></h2>
        <p class="wl-recom-sub">Distinguished properties favored by TYT Luxe guests.</p>
      </div>

      <div class="wl-grid">
        @foreach($featuredHotels as $feat)
          @php
            $featImg = $feat->featured_image ?: ($feat->images->first()?->image_url ?? '');
            $featDest = $feat->destination?->name ?? $feat->locality ?? $feat->city ?? 'India';
            $featPrice = $feat->price_from ? '₹'.number_format($feat->price_from) : 'Price on Request';
            $featStars = (int) ($feat->star_rating ?? 5);
          @endphp
          <div class="wl-card">
            <div class="wl-card-media">
              @if($featImg)
                <img src="{{ $featImg }}" alt="{{ $feat->title }}" class="wl-card-img" loading="lazy" />
              @else
                <div style="width:100%; height:100%; background: #1c1c1c; display:flex; align-items:center; justify-content:center; color:rgba(255,255,255,0.25); font-size:12px; text-transform:uppercase;">Luxury Stay</div>
              @endif
              <div class="wl-card-gradient"></div>
              
              <div class="wl-rating-pill">
                ★ {{ $featStars }}-Star
              </div>

              {{-- Heart button on recommendation card --}}
              <button
                class="htl-heart js-wishlist-btn"
                type="button"
                aria-label="Save to wishlist"
                data-hotel-id="{{ $feat->id }}"
                data-hotel-slug="{{ $feat->slug }}"
                data-hotel-title="{{ $feat->title }}"
                data-hotel-image="{{ $featImg }}"
                data-hotel-destination="{{ $featDest }}"
                data-hotel-stars="{{ $featStars }}"
                data-hotel-price="{{ $featPrice }}"
                data-hotel-url="{{ route('hotel.details', $feat->slug) }}"
                onclick="tytWishlist.toggleFromButton(this, event);"
                style="top:14px; right:14px; width:34px; height:34px; background:rgba(0,0,0,0.65); backdrop-filter:blur(6px);">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path>
                </svg>
              </button>
            </div>

            <div class="wl-card-body">
              <a href="{{ route('hotel.details', $feat->slug) }}" class="wl-card-title">{{ $feat->title }}</a>
              <div class="wl-card-loc">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
                {{ $featDest }}
              </div>
              <div class="wl-card-divider"></div>
              <div class="wl-card-footer">
                <div class="wl-price-group">
                  <span class="wl-price-caption">Starting From</span>
                  <span class="wl-price-value">{{ $featPrice }}</span>
                </div>
                <a href="{{ route('hotel.details', $feat->slug) }}" class="wl-view-btn">
                  View Stay
                </a>
              </div>
            </div>
          </div>
        @endforeach
      </div>
    </section>
    @endif

      </div>
    </div>
  </section>
</div>

<!-- Clear Confirmation Modal -->
<div class="wl-modal-backdrop" id="wlClearModal" role="dialog" aria-modal="true" aria-labelledby="wlModalTitle">
  <div class="wl-modal-card">
    <h3 class="wl-modal-title" id="wlModalTitle">Clear Saved Hotels?</h3>
    <p class="wl-modal-desc" id="wlModalDesc">
      Are you sure you want to remove all saved hotels from your wishlist? This action cannot be undone.
    </p>
    <div class="wl-modal-btns">
      <button type="button" class="wl-modal-btn-cancel" onclick="closeClearModal()">Cancel</button>
      <button type="button" class="wl-modal-btn-confirm" id="wlModalConfirmBtn" onclick="confirmClearWishlist()">Yes, Clear Hotels</button>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
  // Server values for this page's script (assets/js/pages/wishlist.js).
  window.wishlistPage = {{ Js::from(['packagesUrl' => route('packages'), 'flightsUrl' => route('flights'), 'hotelsUrl' => route('hotels')]) }};
</script>
@pageScript('pages/wishlist')
@endpush
