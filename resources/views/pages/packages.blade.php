@extends('layouts.frontend')

@section('meta_title')
Travel Packages - Domestic & International Holiday Packages | TYT Luxe
@endsection

@section('meta_description')
Discover curated domestic and international travel packages with TYT Luxe. Honeymoon specials, family packages, adventure trips and luxury getaways - all tailored for Indian travellers.
@endsection

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com" />
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,400;1,600&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />

@pageStyle('pages/packages')
@endpush

@section('content')

<!-- HERO -->
<x-hero-carousel 
  :slides="[
    '/assets/images/stock/photo-1476514525535-07fb3b4ae5f1-1600.webp',
    '/assets/images/stock/photo-1571003123894-1f0594d2b5d9-1600.webp'
  ]"
  eyebrow="Exclusive Travel Packages"
  title="Curated Journeys<br><em>Unforgettable Memories</em>"
  subtitle="Discover hand-picked itineraries designed for the ultimate luxury experience"
  ctaText="Explore Packages"
  ctaLink="#packages-list"
/>

<!-- TRUST BAR -->
<div class="pkg-trust">
  <div class="pkg-trust-inner">
    <div class="pkg-trust-item"><i class="fa-solid fa-check-circle"></i> Curated Experiences</div>
    <div class="pkg-trust-item"><i class="fa-solid fa-star"></i> Premium Support</div>
    <div class="pkg-trust-item"><i class="fa-solid fa-shield-halved"></i> Seamless Booking</div>
    <div class="pkg-trust-item"><i class="fa-solid fa-globe"></i> 50+ Destinations</div>
  </div>
</div>

<!-- PACKAGES SECTION -->
<div class="pkg-page" id="packages-list">
  <section class="pkg-section">
    <div class="pkg-section-inner">

      <div class="pkg-header">
        <div class="pkg-eyebrow">Our Collection</div>
        <h2 class="pkg-title">Discover <em>Your Next</em> Adventure</h2>
        <p class="pkg-desc">Choose your journey - explore iconic international destinations or uncover the hidden gems of incredible India.</p>
      </div>

      <!-- CATEGORY TABS -->
      <div class="cat-tabs-wrap" role="tablist" aria-label="Package Categories">
        <button class="cat-tab active" id="tab-domestic" role="tab" aria-selected="true" aria-controls="panel-domestic" onclick="switchTab('domestic')">
          <i class="fa-solid fa-map-location-dot"></i> Domestic
        </button>
        <button class="cat-tab" id="tab-international" role="tab" aria-selected="false" aria-controls="panel-international" onclick="switchTab('international')">
          <i class="fa-solid fa-earth-americas"></i> International
        </button>
        <button class="cat-tab" id="tab-spiritual" role="tab" aria-selected="false" aria-controls="panel-spiritual" onclick="switchTab('spiritual')">
          <i class="fa-solid fa-om"></i> Spiritual
        </button>
      </div>

      <!-- DOMESTIC PANEL -->
      <div class="cat-panel active" id="panel-domestic" role="tabpanel" aria-labelledby="tab-domestic">
        
        @php
          $domesticStates = $packages->where('region_type', 'domestic')->pluck('destination.name')->filter()->unique();
        @endphp
        @if($domesticStates->count() > 0)
        <div class="state-filter-wrap">
          <button class="state-tab active" data-state="all" onclick="filterState('domestic', 'all')">All Destinations</button>
          @foreach($domesticStates as $state)
            <button class="state-tab" data-state="{{ Str::slug($state) }}" onclick="filterState('domestic', '{{ Str::slug($state) }}')">{{ $state }}</button>
          @endforeach
        </div>
        @endif

        <div id="grid-domestic" data-active-state="all">
          @foreach(['group' => 'Group Packages', 'custom' => 'Custom Packages', 'all' => 'All Packages'] as $type => $title)
            @php
              $typePackages = $type === 'all' 
                ? $packages->where('region_type', 'domestic') 
                : $packages->where('region_type', 'domestic')->where('tour_type', $type);
            @endphp
            @if($typePackages->isNotEmpty())
              <h3 class="pkg-title pkg-type-heading" data-tour-type="{{ $type }}" style="font-size: 1.8rem; margin: 40px 0 20px; text-align: left;">{{ $title }}</h3>
              <div class="dest-grid type-section-grid" data-tour-type="{{ $type }}">
                @foreach($typePackages as $pkg)
                <div class="dest-card" data-state="{{ Str::slug($pkg->destination?->name) }}" onclick="openDrawer({{ $pkg->id }})" tabindex="0" role="button"
                  aria-label="View {{ $pkg->title }} package details"
                  onkeydown="if(event.key==='Enter'||event.key===' ') openDrawer({{ $pkg->id }})">
                  <div class="dest-card-img" style="background-image: url('{{ $pkg->hero_image_url }}')"></div>
                  <div class="pkg-tour-type-pill">{{ ucfirst($pkg->tour_type) }}</div>
                  <button type="button" class="pkg-heart-btn js-wishlist-btn"
                    aria-label="Save {{ $pkg->title }} to wishlist"
                    data-type="package"
                    data-badge="{{ $pkg->duration_nights ? $pkg->duration_nights.'N/'.($pkg->duration_nights + 1).'D' : 'Custom' }}"
                    data-hotel-id="pkg-{{ $pkg->id }}"
                    data-hotel-slug="{{ $pkg->slug }}"
                    data-hotel-title="{{ $pkg->title }}"
                    data-hotel-image="{{ $pkg->hero_image_url }}"
                    data-hotel-destination="{{ $pkg->destination?->name ?? 'India' }}"
                    data-hotel-stars="5"
                    data-hotel-price="{{ $pkg->price_from ? 'From ₹'.number_format((float) $pkg->price_from) : 'Price on Request' }}"
                    data-hotel-url="{{ route('package.details', $pkg->slug) }}"
                    onclick="event.stopPropagation(); tytWishlist.toggleFromButton(this, event);">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                      <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path>
                    </svg>
                  </button>
                  <div class="dest-card-overlay"></div>
                  <div class="dest-card-content">
                    <div class="dest-card-country">
                      <i class="fa-solid fa-location-dot"></i> {{ $pkg->destination?->name }}
                    </div>
                    <div class="dest-card-name">{{ $pkg->title }}</div>
                    <div class="dest-card-meta">
                      <div class="dest-meta-row">
                        @if($pkg->duration_nights)
                        <span class="dest-meta-item"><i class="fa-regular fa-clock"></i> {{ $pkg->duration_nights }}N/{{ $pkg->duration_nights + 1 }}D</span>
                        @endif
                        @php
                          $dep = !empty($pkg->departure_from) ? (is_array($pkg->departure_from) ? implode(', ', $pkg->departure_from) : $pkg->departure_from) : null;
                          $arr = !empty($pkg->arrival_cities) ? (is_array($pkg->arrival_cities) ? implode(', ', $pkg->arrival_cities) : $pkg->arrival_cities) : $pkg->destination?->name;
                        @endphp
                        <span class="dest-meta-item">
                          <i class="fa-solid fa-location-dot"></i> 
                          @if($dep && $arr)
                            {{ $dep }} - {{ $arr }}
                          @elseif($dep)
                            {{ $dep }}
                          @elseif($arr)
                            {{ $arr }}
                          @endif
                        </span>
                      </div>
                      <div class="dest-meta-row">
                        @if(filled($pkg->departure_note))
                          <span class="dest-meta-item"><i class="fa-regular fa-calendar"></i> {{ $pkg->departure_note }}</span>
                        @elseif($pkg->tour_type == 'custom')
                          <span class="dest-meta-item"><i class="fa-regular fa-calendar"></i> Any date of your choice</span>
                        @else
                          @php
                             $firstDate = $pkg->departures ? ($pkg->departures->where('start_date', '>=', now()->format('Y-m-d'))->sortBy('start_date')->first() ?? $pkg->departures->first()) : null;
                          @endphp
                          @if($firstDate)
                             <span class="dest-meta-item"><i class="fa-regular fa-calendar"></i> {{ \Carbon\Carbon::parse($firstDate->start_date)->format('d M') }} - {{ \Carbon\Carbon::parse($firstDate->end_date)->format('d M Y') }}</span>
                          @else
                             <span class="dest-meta-item"><i class="fa-regular fa-calendar"></i> Specific Dates</span>
                          @endif
                        @endif
                      </div>
                      <div class="dest-meta-row" style="margin-top: 4px;">
                        <span class="dest-meta-price" style="color:var(--gold);">
                          @if($pkg->price_from)
                            From &#8377;{{ number_format($pkg->price_from) }} <span style="font-size: 10px; font-weight: 400; color: var(--white-60); margin-left: 4px;">(inclusive of all taxes)</span>
                          @else
                            {{ $pkg->tour_type === 'custom' ? 'Custom Package · Price on Request' : 'Price on Request' }}
                          @endif
                        </span>
                      </div>
                    </div>
                    <div class="dest-card-cta">Explore Package <i class="fa-solid fa-arrow-right"></i></div>
                  </div>
                </div>
                @endforeach
              </div>
            @endif
          @endforeach

          @if($packages->where('region_type', 'domestic')->isEmpty())
          <p style="color:var(--white-60); font-family:'Jost',sans-serif; grid-column:1/-1; text-align:center; padding:48px 0;">
            Domestic packages coming soon. Stay tuned!
          </p>
          @endif
        </div>
      </div>

      <!-- INTERNATIONAL PANEL -->
      <div class="cat-panel" id="panel-international" role="tabpanel" aria-labelledby="tab-international">
        
        @php
          $intlStates = $packages->where('region_type', 'international')->pluck('destination.name')->filter()->unique();
        @endphp
        @if($intlStates->count() > 0)
        <div class="state-filter-wrap">
          <button class="state-tab active" data-state="all" onclick="filterState('international', 'all')">All Destinations</button>
          @foreach($intlStates as $state)
            <button class="state-tab" data-state="{{ Str::slug($state) }}" onclick="filterState('international', '{{ Str::slug($state) }}')">{{ $state }}</button>
          @endforeach
        </div>
        @endif

        <div id="grid-international" data-active-state="all">
          @foreach(['group' => 'Group Packages', 'custom' => 'Custom Packages', 'all' => 'All Packages'] as $type => $title)
            @php
              $typePackages = $type === 'all' 
                ? $packages->where('region_type', 'international') 
                : $packages->where('region_type', 'international')->where('tour_type', $type);
            @endphp
            @if($typePackages->isNotEmpty())
              <h3 class="pkg-title pkg-type-heading" data-tour-type="{{ $type }}" style="font-size: 1.8rem; margin: 40px 0 20px; text-align: left;">{{ $title }}</h3>
              <div class="dest-grid type-section-grid" data-tour-type="{{ $type }}">
                @foreach($typePackages as $pkg)
                <div class="dest-card" data-state="{{ Str::slug($pkg->destination?->name) }}" onclick="openDrawer({{ $pkg->id }})" tabindex="0" role="button"
                  aria-label="View {{ $pkg->title }} package details"
                  onkeydown="if(event.key==='Enter'||event.key===' ') openDrawer({{ $pkg->id }})">
                  <div class="dest-card-img" style="background-image: url('{{ $pkg->hero_image_url }}')"></div>
                  <div class="pkg-tour-type-pill">{{ ucfirst($pkg->tour_type) }}</div>
                  <button type="button" class="pkg-heart-btn js-wishlist-btn"
                    aria-label="Save {{ $pkg->title }} to wishlist"
                    data-type="package"
                    data-badge="{{ $pkg->duration_nights ? $pkg->duration_nights.'N/'.($pkg->duration_nights + 1).'D' : 'Custom' }}"
                    data-hotel-id="pkg-{{ $pkg->id }}"
                    data-hotel-slug="{{ $pkg->slug }}"
                    data-hotel-title="{{ $pkg->title }}"
                    data-hotel-image="{{ $pkg->hero_image_url }}"
                    data-hotel-destination="{{ $pkg->destination?->name ?? 'International' }}"
                    data-hotel-stars="5"
                    data-hotel-price="{{ $pkg->price_from ? 'From ₹'.number_format((float) $pkg->price_from) : 'Price on Request' }}"
                    data-hotel-url="{{ route('package.details', $pkg->slug) }}"
                    onclick="event.stopPropagation(); tytWishlist.toggleFromButton(this, event);">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                      <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path>
                    </svg>
                  </button>
                  <div class="dest-card-overlay"></div>
                  <div class="dest-card-content">
                    <div class="dest-card-country">
                      <i class="fa-solid fa-location-dot"></i> {{ $pkg->destination?->name }}
                    </div>
                    <div class="dest-card-name">{{ $pkg->title }}</div>
                    <div class="dest-card-meta">
                      <div class="dest-meta-row">
                        @if($pkg->duration_nights)
                        <span class="dest-meta-item"><i class="fa-regular fa-clock"></i> {{ $pkg->duration_nights }}N/{{ $pkg->duration_nights + 1 }}D</span>
                        @endif
                        @php
                          $dep = !empty($pkg->departure_from) ? (is_array($pkg->departure_from) ? implode(', ', $pkg->departure_from) : $pkg->departure_from) : null;
                          $arr = !empty($pkg->arrival_cities) ? (is_array($pkg->arrival_cities) ? implode(', ', $pkg->arrival_cities) : $pkg->arrival_cities) : $pkg->destination?->name;
                        @endphp
                        <span class="dest-meta-item">
                          <i class="fa-solid fa-location-dot"></i> 
                          @if($dep && $arr)
                            {{ $dep }} - {{ $arr }}
                          @elseif($dep)
                            {{ $dep }}
                          @elseif($arr)
                            {{ $arr }}
                          @endif
                        </span>
                      </div>
                      <div class="dest-meta-row">
                        @if(filled($pkg->departure_note))
                          <span class="dest-meta-item"><i class="fa-regular fa-calendar"></i> {{ $pkg->departure_note }}</span>
                        @elseif($pkg->tour_type == 'custom')
                          <span class="dest-meta-item"><i class="fa-regular fa-calendar"></i> Any date of your choice</span>
                        @else
                          @php
                             $firstDate = $pkg->departures ? ($pkg->departures->where('start_date', '>=', now()->format('Y-m-d'))->sortBy('start_date')->first() ?? $pkg->departures->first()) : null;
                          @endphp
                          @if($firstDate)
                             <span class="dest-meta-item"><i class="fa-regular fa-calendar"></i> {{ \Carbon\Carbon::parse($firstDate->start_date)->format('d M') }} - {{ \Carbon\Carbon::parse($firstDate->end_date)->format('d M Y') }}</span>
                          @else
                             <span class="dest-meta-item"><i class="fa-regular fa-calendar"></i> Specific Dates</span>
                          @endif
                        @endif
                      </div>
                      <div class="dest-meta-row" style="margin-top: 4px;">
                        <span class="dest-meta-price" style="color:var(--gold);">
                          @if($pkg->price_from)
                            From &#8377;{{ number_format($pkg->price_from) }} <span style="font-size: 10px; font-weight: 400; color: var(--white-60); margin-left: 4px;">(inclusive of all taxes)</span>
                          @else
                            {{ $pkg->tour_type === 'custom' ? 'Custom Package · Price on Request' : 'Price on Request' }}
                          @endif
                        </span>
                      </div>
                    </div>
                    <div class="dest-card-cta">Explore Package <i class="fa-solid fa-arrow-right"></i></div>
                  </div>
                </div>
                @endforeach
              </div>
            @endif
          @endforeach

          @if($packages->where('region_type', 'international')->isEmpty())
          <p style="color:var(--white-60); font-family:'Jost',sans-serif; grid-column:1/-1; text-align:center; padding:48px 0;">
            International packages coming soon. Stay tuned!
          </p>
          @endif
        </div>
      </div>

      <!-- SPIRITUAL PANEL -->
      <div class="cat-panel" id="panel-spiritual" role="tabpanel" aria-labelledby="tab-spiritual">
        
        @php
          $spiritualStates = $packages->where('region_type', 'spiritual')->pluck('destination.name')->filter()->unique();
        @endphp
        @if($spiritualStates->count() > 0)
        <div class="state-filter-wrap">
          <button class="state-tab active" data-state="all" onclick="filterState('spiritual', 'all')">All Destinations</button>
          @foreach($spiritualStates as $state)
            <button class="state-tab" data-state="{{ Str::slug($state) }}" onclick="filterState('spiritual', '{{ Str::slug($state) }}')">{{ $state }}</button>
          @endforeach
        </div>
        @endif

        <div id="grid-spiritual" data-active-state="all">
          @foreach(['group' => 'Group Packages', 'custom' => 'Custom Packages', 'all' => 'All Packages'] as $type => $title)
            @php
              $typePackages = $type === 'all' 
                ? $packages->where('region_type', 'spiritual') 
                : $packages->where('region_type', 'spiritual')->where('tour_type', $type);
            @endphp
            @if($typePackages->isNotEmpty())
              <h3 class="pkg-title pkg-type-heading" data-tour-type="{{ $type }}" style="font-size: 1.8rem; margin: 40px 0 20px; text-align: left;">{{ $title }}</h3>
              <div class="dest-grid type-section-grid" data-tour-type="{{ $type }}">
                @foreach($typePackages as $pkg)
                <div class="dest-card" data-state="{{ Str::slug($pkg->destination?->name) }}" onclick="openDrawer({{ $pkg->id }})" tabindex="0" role="button"
                  aria-label="View {{ $pkg->title }} package details"
                  onkeydown="if(event.key==='Enter'||event.key===' ') openDrawer({{ $pkg->id }})">
                  <div class="dest-card-img" style="background-image: url('{{ $pkg->hero_image_url }}')"></div>
                  <div class="pkg-tour-type-pill">{{ ucfirst($pkg->tour_type) }}</div>
                  <button type="button" class="pkg-heart-btn js-wishlist-btn"
                    aria-label="Save {{ $pkg->title }} to wishlist"
                    data-type="package"
                    data-badge="{{ $pkg->duration_nights ? $pkg->duration_nights.'N/'.($pkg->duration_nights + 1).'D' : 'Custom' }}"
                    data-hotel-id="pkg-{{ $pkg->id }}"
                    data-hotel-slug="{{ $pkg->slug }}"
                    data-hotel-title="{{ $pkg->title }}"
                    data-hotel-image="{{ $pkg->hero_image_url }}"
                    data-hotel-destination="{{ $pkg->destination?->name ?? 'India' }}"
                    data-hotel-stars="5"
                    data-hotel-price="{{ $pkg->price_from ? 'From ₹'.number_format((float) $pkg->price_from) : 'Price on Request' }}"
                    data-hotel-url="{{ route('package.details', $pkg->slug) }}"
                    onclick="event.stopPropagation(); tytWishlist.toggleFromButton(this, event);">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                      <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path>
                    </svg>
                  </button>
                  <div class="dest-card-overlay"></div>
                  <div class="dest-card-content">
                    <div class="dest-card-country">
                      <i class="fa-solid fa-location-dot"></i> {{ $pkg->destination?->name }}
                    </div>
                    <div class="dest-card-name">{{ $pkg->title }}</div>
                    <div class="dest-card-meta">
                      <div class="dest-meta-row">
                        @if($pkg->duration_nights)
                        <span class="dest-meta-item"><i class="fa-regular fa-clock"></i> {{ $pkg->duration_nights }}N/{{ $pkg->duration_nights + 1 }}D</span>
                        @endif
                        @php
                          $dep = !empty($pkg->departure_from) ? (is_array($pkg->departure_from) ? implode(', ', $pkg->departure_from) : $pkg->departure_from) : null;
                          $arr = !empty($pkg->arrival_cities) ? (is_array($pkg->arrival_cities) ? implode(', ', $pkg->arrival_cities) : $pkg->arrival_cities) : $pkg->destination?->name;
                        @endphp
                        <span class="dest-meta-item">
                          <i class="fa-solid fa-location-dot"></i> 
                          @if($dep && $arr)
                            {{ $dep }} - {{ $arr }}
                          @elseif($dep)
                            {{ $dep }}
                          @elseif($arr)
                            {{ $arr }}
                          @endif
                        </span>
                      </div>
                      <div class="dest-meta-row">
                        @if(filled($pkg->departure_note))
                          <span class="dest-meta-item"><i class="fa-regular fa-calendar"></i> {{ $pkg->departure_note }}</span>
                        @elseif($pkg->tour_type == 'custom')
                          <span class="dest-meta-item"><i class="fa-regular fa-calendar"></i> Any date of your choice</span>
                        @else
                          @php
                             $firstDate = $pkg->departures ? ($pkg->departures->where('start_date', '>=', now()->format('Y-m-d'))->sortBy('start_date')->first() ?? $pkg->departures->first()) : null;
                          @endphp
                          @if($firstDate)
                             <span class="dest-meta-item"><i class="fa-regular fa-calendar"></i> {{ \Carbon\Carbon::parse($firstDate->start_date)->format('d M') }} - {{ \Carbon\Carbon::parse($firstDate->end_date)->format('d M Y') }}</span>
                          @else
                             <span class="dest-meta-item"><i class="fa-regular fa-calendar"></i> Specific Dates</span>
                          @endif
                        @endif
                      </div>
                      <div class="dest-meta-row" style="margin-top: 4px;">
                        <span class="dest-meta-price" style="color:var(--gold);">
                          @if($pkg->price_from)
                            From &#8377;{{ number_format($pkg->price_from) }} <span style="font-size: 10px; font-weight: 400; color: var(--white-60); margin-left: 4px;">(inclusive of all taxes)</span>
                          @else
                            {{ $pkg->tour_type === 'custom' ? 'Custom Package · Price on Request' : 'Price on Request' }}
                          @endif
                        </span>
                      </div>
                    </div>
                    <div class="dest-card-cta">Explore Package <i class="fa-solid fa-arrow-right"></i></div>
                  </div>
                </div>
                @endforeach
              </div>
            @endif
          @endforeach

          @if($packages->where('region_type', 'spiritual')->isEmpty())
          <p style="color:var(--white-60); font-family:'Jost',sans-serif; grid-column:1/-1; text-align:center; padding:48px 0;">
            Spiritual packages coming soon. Stay tuned!
          </p>
          @endif
        </div>
      </div>

    </div>
  </section>
</div>

<!-- ===== PACKAGE DETAIL DRAWER ===== -->
<div class="pkg-drawer-backdrop" id="drawerBackdrop" onclick="closeDrawer()"></div>
<aside class="pkg-drawer" id="pkgDrawer" role="dialog" aria-modal="true" aria-labelledby="drawerTitle">

  <!-- Hero Image Area -->
  <div class="pkg-drawer-hero">
    <img class="pkg-drawer-hero-img" id="drawerImg" src="" alt="">
    <div class="pkg-drawer-hero-overlay"></div>
    <button class="pkg-drawer-close" onclick="closeDrawer()" aria-label="Close package details">
      <i class="fa-solid fa-xmark"></i>
    </button>
    <div class="pkg-drawer-hero-content">
      <div class="pkg-drawer-eyebrow" id="drawerEyebrow"></div>
      <div class="pkg-drawer-title" id="drawerTitle"></div>
    </div>
  </div>

  <!-- Scrollable Body -->
  <div class="pkg-drawer-body">
    <!-- Pills -->
    <div class="pkg-drawer-pills" id="drawerPills"></div>

    <!-- Description -->
    <p class="pkg-drawer-desc" id="drawerDesc"></p>

    <!-- Inclusions -->
    <div class="pkg-drawer-section-title">What's Included</div>
    <ul class="pkg-inc-list" id="drawerInclusions"></ul>

    <!-- Price & Duration -->
    <div class="pkg-price-row">
      <div>
        <div id="drawerPriceBox">
          <div class="pkg-price-from">Starting From</div>
          <div class="pkg-price-val"><span class="curr">&#8377;</span><span id="drawerPrice"></span> <span style="font-size: 13px; font-weight: 500; color: var(--white-80); margin-left: 6px;">(inclusive of all taxes)</span></div>
          <div class="pkg-price-pp">per person</div>
        </div>
        {{-- No price set (usually a custom tour): say so instead of "₹0". --}}
        <div id="drawerNoPriceBox" hidden>
          <div class="pkg-price-from" id="drawerNoPriceLabel">Custom Package</div>
          <div class="pkg-price-val" style="font-size: 22px;">Price on Request</div>
          <div class="pkg-price-pp">Tailored to your dates, group size &amp; budget</div>
        </div>
      </div>
      <div class="pkg-duration-badge">
        <div style="font-size:10px;letter-spacing:.1em;text-transform:uppercase;color:var(--white-60);margin-bottom:4px;">Duration</div>
        <strong id="drawerDuration"></strong>
      </div>
    </div>

    <!-- Actions -->
    <div class="pkg-drawer-actions">
      <a id="drawerViewBtn" href="#" class="pkg-drawer-btn">
        <i class="fa-solid fa-compass" style="margin-right:8px;"></i> View Full Itinerary
      </a>
      <a id="drawerWhatsApp" href="#" target="_blank" class="pkg-drawer-btn-outline">
        <i class="fa-brands fa-whatsapp" style="margin-right:8px;"></i> WhatsApp Us
      </a>
    </div>
  </div>
</aside>

@php
$pkgJsonData = [];
foreach($packages as $p) {
    $pkgJsonData[] = [
        'id'        => $p->id,
        'category'  => $p->category,
        'title'     => $p->title,
        'nights'    => $p->duration_nights,
        'price'     => $p->price_from > 0 ? (float) $p->price_from : null,
        'custom'    => $p->tour_type === 'custom',
        'short_desc'=> $p->short_desc ?? '',
        'country'   => $p->destination?->name,
        'image'     => $p->hero_image_url,
        'inclusions'=> $p->inclusions->map(fn($i) => $i->label ?? $i->name ?? $i->title)->filter()->values()->toArray(),
        'detailUrl' => route('package.details', ['slug' => $p->slug]),
    ];
}
@endphp
<script>
  // Server values for this page's script (assets/js/pages/packages.js).
  window.packagesPage = {{ Js::from(['packages' => $pkgJsonData, 'whatsappUrl' => $company['whatsapp']]) }};
</script>
@pageScript('pages/packages')

@endsection


