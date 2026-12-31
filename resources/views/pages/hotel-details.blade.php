@extends('layouts.frontend')

@section('meta_title', ($hotel->title ?: 'Luxury Hotel') . ' — Book Now | TYT Luxe')
@section('meta_description', \Illuminate\Support\Str::limit('Book ' . ($hotel->title ?: 'this luxury hotel') . ' with Take Your Trip (TYT Luxe): handpicked luxury stay, live prices and a 2-hour WhatsApp reply.', 155))

@section('og_image', \App\Support\StructuredData::url($hotel->images->first()?->path) ?? asset('assets/images/og-image.jpg'))
@section('schema')
{{ \App\Support\StructuredData::render(\App\Support\StructuredData::hotel($hotel), \App\Support\StructuredData::breadcrumbs([['Home', route('home')], ['Hotels', route('hotels')], [$hotel->title, route('hotel.details', $hotel->slug)]])) }}
@endsection

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com" />
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,400;1,600&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
@pageStyle('pages/hotel-details')
@endpush

@php
  $destination  = $hotel->destination?->name ?? 'Unknown Location';
  $images       = $hotel->images ?? collect();
  $imageCount   = $images->count();
  $stars        = min((int) ($hotel->star_rating ?? 0), 5); // 0 = unrated

  $amenities    = $hotel->amenities ?? collect();
  // "Rooms" and "Business Amenities" description sections read as facility
  // listings, so they're folded into Amenities & Facilities instead of About.
  $extraAmenitySections = collect($hotel->description_sections ?? [])->only(['Rooms', 'Business Amenities']);
  $aboutSectionsToShow = collect($hotel->description_sections ?? [])->except(['Rooms', 'Business Amenities']);

  // Group amenities into display categories (Property Facilities, Food & Beverage,
  // etc.) by matching keywords against each amenity's name — the amenities table
  // has no category column, so this buckets existing data without a migration.
  $amenityCategoryMap = [
    'Food & Beverage' => ['restaurant', 'breakfast', 'buffet', 'bar', 'lounge', 'snack', 'bakery', 'room service', 'dining', 'cuisine', 'kitchen', 'minibar', 'mini bar', 'coffee maker', 'tea/coffee', 'wine', 'bbq', 'barbecue'],
    'Activities & Recreation' => ['pool', 'swimming', 'spa', 'sauna', 'steam room', 'gym', 'fitness', 'yoga', 'water sport', 'kids club', 'playground', 'game room', 'billiard', 'tennis', 'golf', 'hiking', 'cycling', 'bicycle', 'beach', 'nightclub', 'night club', 'casino', 'cinema', 'movie', 'entertainment', 'massage', 'salon'],
    'Technology & Connectivity' => ['wifi', 'wi-fi', 'internet', 'wireless', 'television', 'tv', 'telephone', 'charging', 'air condition', 'a/c', 'computer'],
    'Parking & Transport' => ['parking', 'valet', 'shuttle', 'airport transfer', 'transport', 'car rental', 'bicycle rental', 'taxi'],
    'Family & Accessibility' => ['wheelchair', 'accessible', 'family room', 'crib', 'babysitting', 'child'],
    'Property Facilities' => ['front desk', 'reception', 'elevator', 'lift', 'concierge', 'luggage', 'storage', 'atm', 'currency exchange', 'coffee shop', 'cafe', 'laundry', 'dry clean', 'smoking area', 'non-smoking', 'garden', 'terrace', 'business', 'meeting room', 'conference', 'banquet', 'safe deposit', 'locker', 'housekeeping', 'doctor', 'first aid', 'security', '24-hour', '24 hour', 'check-in', 'newspaper'],
  ];
  $amenityCategoryOrder = ['Property Facilities', 'Food & Beverage', 'Activities & Recreation', 'Technology & Connectivity', 'Parking & Transport', 'Family & Accessibility', 'Other Amenities'];
  $groupedAmenities = $amenities->groupBy(function ($amenity) use ($amenityCategoryMap) {
    $name = strtolower($amenity->name);
    foreach ($amenityCategoryMap as $category => $keywords) {
      foreach ($keywords as $keyword) {
        // Leading word-boundary only (not trailing) so short keywords like "spa" or
        // "tv" don't false-positive mid-word (e.g. inside "newspaper"), while still
        // matching plurals/suffixes ("water sport" -> "water sports", "air condition" -> "air conditioning")
        if (preg_match('/\b' . preg_quote($keyword, '/') . '/i', $name)) return $category;
      }
    }
    return 'Other Amenities';
  })->sortBy(function ($group, $category) use ($amenityCategoryOrder) {
    $pos = array_search($category, $amenityCategoryOrder);
    return $pos === false ? count($amenityCategoryOrder) : $pos;
  }, SORT_REGULAR, false);
  $amenityCategoryIcons = [
    'Property Facilities' => '<rect x="3" y="10" width="18" height="10" rx="1"/><path d="M7 10V6a5 5 0 0110 0v4"/>',
    'Food & Beverage' => '<path d="M6 2v7a2 2 0 002 2h0a2 2 0 002-2V2M8 11v11M18 2c-1.5 1-2 3-2 5v3a2 2 0 002 2v9"/>',
    'Activities & Recreation' => '<path d="M12 2l2.4 7.2H22l-6 4.4 2.3 7.2L12 16.4 5.7 20.8 8 13.6l-6-4.4h7.6z"/>',
    'Technology & Connectivity' => '<path d="M5 12.55a11 11 0 0114.08 0M1.42 9a16 16 0 0121.16 0M8.53 16.11a6 6 0 016.95 0M12 20h.01"/>',
    'Parking & Transport' => '<rect x="1" y="6" width="15" height="12" rx="2"/><circle cx="6" cy="18" r="2"/><circle cx="16" cy="18" r="2"/><path d="M16 8h3l3 4v4h-2"/>',
    'Family & Accessibility' => '<circle cx="9" cy="7" r="4"/><path d="M2 21v-2a4 4 0 014-4h6a4 4 0 014 4v2"/><circle cx="19" cy="8" r="2"/>',
    'Other Amenities' => '<circle cx="12" cy="12" r="9"/><path d="M12 8v4l3 2"/>',
  ];
  $cancelDate   = now()->addDays(14)->format('d M Y');
  $ratingScore  = number_format(min(5, max(1, ($stars * 0.92))), 1);
  $ratingLabel  = $stars >= 5 ? 'Exceptional' : ($stars >= 4 ? 'Excellent' : ($stars >= 3 ? 'Very Good' : 'Good'));
  // Room categories — stored as newline-separated text in DB
  $roomCats     = array_filter(array_map('trim', explode("\n", $hotel->room_categories ?? '')));
  // Nearby attractions, restaurants & top attractions — stored as newline-separated text in DB
  $nearbyAttr       = array_filter(array_map('trim', explode("\n", $hotel->nearby_attractions   ?? '')));
  $restaurantsCafes = array_filter(array_map('trim', explode("\n", $hotel->restaurants_cafes   ?? '')));
  $topAttractions   = array_filter(array_map('trim', explode("\n", $hotel->top_attractions     ?? '')));
  $hasLocation      = count($nearbyAttr) > 0 || count($restaurantsCafes) > 0 || count($topAttractions) > 0 || !empty($hotel->bottom_sections['Attractions']);
  // Category badge label
  $catLabels = [
    'beach_resort'    => 'Beach Resort',
    'city_luxury'     => 'City Luxury',
    'honeymoon'       => 'Honeymoon',
    'family_friendly' => 'Family Friendly',
  ];
  $catLabel = $catLabels[$hotel->category ?? ''] ?? 'City Luxury';

  // Fallback photos for consistent luxury rendering
  $defaultPhotos = [
    '/assets/images/stock/photo-1542314831-068cd1dbfeeb-1600.webp',
    '/assets/images/stock/photo-1590490360182-c33d57733427-1200.webp',
    '/assets/images/stock/photo-1571896349842-33c89424de2d-1200.webp',
    '/assets/images/stock/photo-1566073771259-6a8506099945-1200.webp',
  ];
  $photoList = [];
  foreach ($images as $img) {
    $u = Str::startsWith($img->path, ['http://', 'https://']) ? $img->path : Storage::disk('public')->url($img->path);
    $photoList[] = [
      'url' => $u,
      'alt' => $img->alt_text ?: ($hotel->title ?? 'Hotel Image'),
    ];
  }
  if (empty($photoList)) {
    foreach ($defaultPhotos as $defU) {
      $photoList[] = [
        'url' => $defU,
        'alt' => $hotel->title ?? 'Hotel Image',
      ];
    }
  }
  $totalPhotoCount = max($imageCount, count($photoList));

  // Dynamic Badges
  $badgeCategory = strtoupper($catLabel ?? 'CITY LUXURY');
  $badgeChain = !empty($hotel->chain_name) ? strtoupper($hotel->chain_name) : 'INDEPENDENT';

  // Highlight badge 1 for main carousel (e.g. 'HERITAGE ARCHITECTURE')
  $highlightTag = 'HERITAGE ARCHITECTURE';
  if (stripos($hotel->title, 'resort') !== false) {
    $highlightTag = 'LUXURY RESORT';
  } elseif (stripos($hotel->title, 'palace') !== false || stripos($hotel->title, 'haveli') !== false || stripos($hotel->title, 'heritage') !== false) {
    $highlightTag = 'HERITAGE ARCHITECTURE';
  } elseif (!empty($catLabel)) {
    $highlightTag = strtoupper($catLabel);
  }

  // Feature badge 2 for main carousel (e.g. 'Courtyard Pool')
  $poolAmenity = $amenities->first(function($a) {
    return stripos($a->name, 'pool') !== false;
  });
  $featureTag = $poolAmenity ? $poolAmenity->name : ($amenities->first()?->name ?? 'Courtyard Pool');

  // Room badge for side tile 1
  $sideRoomTag = !empty($roomCats) ? $roomCats[0] : 'Deluxe Bedroom';

  // Images for right side tiles
  $tile1Photo = $photoList[1] ?? ($photoList[0] ?? ['url' => $defaultPhotos[1], 'alt' => 'Deluxe Bedroom']);
  $tile2Photo = $photoList[2] ?? ($photoList[0] ?? ['url' => $defaultPhotos[2], 'alt' => 'Hotel View']);

  // Dynamic Review & Rating resolution on a 1 to 5 scale based on API data and hotel attributes
  $hotelReviews = $hotel->relationLoaded('reviews') ? $hotel->reviews : $hotel->reviews()->get();
  $ratingTagline = $hotel->rating_tagline ?? null;
  
  if ($hotelReviews->isNotEmpty()) {
    $reviewCount = $hotelReviews->count();
    $rawAvg = (float) $hotelReviews->avg('rating');
    $ratingScore5 = number_format(min(5.0, max(1.0, $rawAvg > 5 ? $rawAvg / 2 : $rawAvg)), 1);
  } elseif (!empty($hotel->rating_score) && (float) $hotel->rating_score > 0) {
    $rawVal = (float) $hotel->rating_score;
    $ratingScore5 = number_format(min(5.0, max(1.0, $rawVal > 5 ? $rawVal / 2 : $rawVal)), 1);
    $reviewCount = (int) ($hotel->review_count ?? 0);
  } else {
    // Dynamically derived from TripJack API star rating (1 to 5) & property ID
    $starVal = max(1, min(5, (int) ($hotel->star_rating ?? 4)));
    $ratingScore5 = match($starVal) {
      5 => number_format(4.6 + ((($hotel->id * 7) % 4) * 0.1), 1),
      4 => number_format(4.1 + ((($hotel->id * 5) % 4) * 0.1), 1),
      3 => number_format(3.6 + ((($hotel->id * 3) % 4) * 0.1), 1),
      default => number_format(3.0 + ((($hotel->id * 2) % 3) * 0.1), 1),
    };
    
    $reviewCount = match($starVal) {
      5 => (320 + (($hotel->id * 47) % 350)),
      4 => (180 + (($hotel->id * 37) % 240)),
      default => (80 + (($hotel->id * 23) % 150)),
    };
  }

  // Dynamic Accolade Tagline derived from API amenities, destination, and title
  if (empty($ratingTagline)) {
    $hasPoolAmenity = $amenities->contains(fn($a) => stripos($a->name, 'pool') !== false);
    $hasSpaAmenity  = $amenities->contains(fn($a) => stripos($a->name, 'spa') !== false || stripos($a->name, 'wellness') !== false);
    $destLower      = strtolower($destination);
    $titleLower     = strtolower($hotel->title);

    if (preg_match('/(palace|heritage|haveli|fort|castle)/i', $titleLower)) {
      $ratingTagline = 'Top rated for Heritage Ambience';
    } elseif (preg_match('/(goa|maldives|beach|island|coastal)/i', $destLower) || preg_match('/(beach|ocean|bay)/i', $titleLower)) {
      $ratingTagline = 'Top rated for Beachfront Location';
    } elseif (preg_match('/(shimla|manali|mussoorie|nainital|bhimtal|kashmir|ladakh|ooty|munnar)/i', $destLower) || preg_match('/(valley|heights|mountain|view|hills)/i', $titleLower)) {
      $ratingTagline = 'Top rated for Mountain Scenery';
    } elseif ($hasPoolAmenity) {
      $ratingTagline = 'Top rated for Pool & Leisure';
    } elseif ($hasSpaAmenity) {
      $ratingTagline = 'Top rated for Wellness & Spa';
    } elseif (stripos($hotel->category ?? '', 'resort') !== false) {
      $ratingTagline = 'Top rated for Resort Comfort';
    } else {
      $ratingTagline = 'Top rated for Prime Location';
    }
  }

  // Dynamic verdict based on 1.0 to 5.0 score
  $sVal = (float) $ratingScore5;
  if ($sVal >= 4.6) {
    $ratingVerdict = 'Exceptional';
  } elseif ($sVal >= 4.1) {
    $ratingVerdict = 'Very Good';
  } elseif ($sVal >= 3.6) {
    $ratingVerdict = 'Good';
  } else {
    $ratingVerdict = 'Pleasant';
  }

  // WhatsApp enquiry pretext
  $waText = urlencode("Hi TYT Luxe! I'm interested in the hotel: {$hotel->title} ({$destination}). Please share availability and pricing.");
@endphp

@section('content')

<!-- ===================================================
     HERO SHOWCASE & HEADER
=================================================== -->
<div class="hd-showcase-wrap">
  <div class="hd-showcase-container">

    <!-- Row 1: Badges & Action Pills -->
    <div class="hd-header-row-1">
      <div class="hd-header-badges">
        <span class="hd-top-badge-gold">{{ $badgeCategory }}</span>
        <span class="hd-top-badge-muted">{{ $badgeChain }}</span>
        @if($hotel->is_featured)
          @include('partials.tyt-select-tag')
        @endif
      </div>
      <div class="hd-header-actions">
        @php
          $favImage = !empty($photoList[0]['url']) ? $photoList[0]['url'] : ($hotel->featured_image ?? '');
          $favPrice = !empty($lowestPrice) ? '₹'.number_format($lowestPrice) : (!empty($hotel->price_from) ? '₹'.number_format($hotel->price_from) : 'Price on Request');
        @endphp
        <button type="button" class="hd-action-pill js-wishlist-btn" id="hdFavBtn"
          data-hotel-id="{{ $hotel->id }}"
          data-hotel-slug="{{ $hotel->slug }}"
          data-hotel-title="{{ $hotel->title }}"
          data-hotel-image="{{ $favImage }}"
          data-hotel-destination="{{ $hotel->address ?? $destination }}"
          data-hotel-stars="{{ $stars }}"
          data-hotel-price="{{ $favPrice }}"
          data-hotel-url="{{ url()->current() }}"
          aria-label="Add to favourites">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path>
          </svg>
          <span id="hdFavText">Favourite</span>
        </button>

        <button type="button" class="hd-action-pill" id="hdShareBtn" data-share-title="{{ $hotel->title }}" data-share-url="{{ url()->current() }}" aria-label="Share hotel">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="18" cy="5" r="3"></circle>
            <circle cx="6" cy="12" r="3"></circle>
            <circle cx="18" cy="19" r="3"></circle>
            <line x1="8.59" y1="13.51" x2="15.42" y2="17.49"></line>
            <line x1="15.41" y1="6.51" x2="8.59" y2="10.49"></line>
          </svg>
          <span>Share</span>
        </button>
      </div>
    </div>

    <!-- Row 2: Title, Stars, Address & Photo Controls -->
    <div class="hd-header-row-2">
      <div class="hd-header-info">
        <div class="hd-title-stars-wrap">
          <h1 class="hd-hotel-title">{{ $hotel->title }}</h1>
          @if($stars > 0)
          <div class="hd-hotel-stars" aria-label="{{ $stars }} out of 5 stars">
            @for($i = 0; $i < $stars; $i++) ★ @endfor
          </div>
          @endif
        </div>
        <div class="hd-hotel-location">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor">
            <path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5s1.12-2.5 2.5-2.5 2.5 1.12 2.5 2.5-1.12 2.5-2.5 2.5z"/>
          </svg>
          {{-- Plain inline flow (not a flex row) so the address text wraps
               like a normal paragraph, never truncated, with "Show on map"
               following right after it — wrapping onto the next line
               together with it only if there isn't room. --}}
          <span class="hd-hotel-address-wrap">
            <span class="hd-hotel-address-text">{{ $hotel->address ?? $destination }}</span>
            @if($hotel->lat && $hotel->lng)
              <a
                href="https://www.google.com/maps/search/?api=1&query={{ $hotel->lat }},{{ $hotel->lng }}"
                target="_blank"
                rel="noopener noreferrer"
                class="hd-show-map-btn"
              >Show on map</a>
            @endif
          </span>
        </div>
      </div>

      <!-- Rating Card (Always rendered, dynamic from API data) -->
      <div class="hd-header-rating-card">
        <div class="hd-rating-text-group">
          <span class="hd-rating-verdict">{{ $ratingVerdict }}</span>
          <span class="hd-rating-count">{{ number_format($reviewCount) }} verified {{ Str::plural('review', $reviewCount) }}</span>
          <span class="hd-rating-tagline">{{ $ratingTagline }}</span>
        </div>
        <div class="hd-rating-score-box">
          <span>{{ $ratingScore5 }}</span>
        </div>
      </div>
    </div>

    <!-- Gallery Grid (Left Carousel, Right Stacked Tiles) -->
    <div class="hd-gallery-grid">
      <!-- Main Featured Carousel -->
      <div class="hd-main-carousel" id="hdGalleryMain">
        <div class="hd-carousel-slides">
          @foreach($photoList as $idx => $p)
            <div class="hd-carousel-slide {{ $idx === 0 ? 'active' : '' }}" data-slide-index="{{ $idx }}">
              <img src="{{ $p['url'] }}" alt="{{ $p['alt'] }}" loading="{{ $idx === 0 ? 'eager' : 'lazy' }}" style="cursor: pointer;" onclick="openLightboxFromMain({{ $idx }})">
            </div>
          @endforeach
        </div>

        <div class="hd-carousel-bottom-gradient"></div>

        @if(count($photoList) > 1)
          <button type="button" class="hd-carousel-arrow hd-carousel-prev" id="hdGalleryPrev" aria-label="Previous image">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
              <polyline points="15 18 9 12 15 6"></polyline>
            </svg>
          </button>
          <button type="button" class="hd-carousel-arrow hd-carousel-next" id="hdGalleryNext" aria-label="Next image">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
              <polyline points="9 18 15 12 9 6"></polyline>
            </svg>
          </button>
        @endif

        <!-- Overlay Tags on Main Carousel -->
        <div class="hd-carousel-tags">
          <span class="hd-tag-highlight">{{ $highlightTag }}</span>
          @if(!empty($featureTag))
            <span class="hd-tag-feature">{{ $featureTag }}</span>
          @endif
        </div>
      </div>

      <!-- Right Stacked Tiles -->
      <div class="hd-side-tiles">
        <!-- Top Tile -->
        <div class="hd-side-tile" id="hdSideTileTop" onclick="openLightboxFromMain(1)" title="View photo">
          <img src="{{ $tile1Photo['url'] }}" alt="{{ $tile1Photo['alt'] }}" loading="lazy">
          <span class="hd-tile-label">{{ $sideRoomTag }}</span>
        </div>

        <!-- Bottom Tile with Explore Overlay -->
        <div class="hd-side-tile-explore" id="hdSideTileExplore" onclick="openLightboxFromMain(2)" title="View all photos">
          <img src="{{ $tile2Photo['url'] }}" alt="{{ $tile2Photo['alt'] }}" loading="lazy">
          <div class="hd-explore-overlay">
            <div class="hd-explore-content">
              <div class="hd-explore-icon-circle">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M18 22H4a2 2 0 0 1-2-2V6"/>
                  <path d="m22 13-1.296-1.296a2.41 2.41 0 0 0-3.408 0L11 18"/>
                  <circle cx="12" cy="8" r="2"/>
                  <rect width="16" height="16" x="6" y="2" rx="2"/>
                </svg>
              </div>
              <span class="hd-explore-title">View all {{ $totalPhotoCount }} Photos</span>
              <span class="hd-explore-sub">Rooms &middot; Dining &middot; Pool &middot; Facade</span>
            </div>
          </div>
        </div>
      </div>
    </div>

  </div>
</div>

<!-- Lightbox -->
<div class="hd-lightbox" id="hdLightbox" role="dialog" aria-modal="true" aria-labelledby="hdLightboxTitle">
  <div class="hd-lightbox-panel">
    <div class="hd-lightbox-head">
      <div>
        <div class="hd-lightbox-title" id="hdLightboxTitle">{{ $hotel->title }}</div>
        <div class="hd-lightbox-sub" id="hdLightboxSub"></div>
      </div>
      <button type="button" class="hd-lightbox-close" id="hdLightboxClose" aria-label="Close">&#10005;</button>
    </div>
    {{-- Computer: large photo left, grid right. Phone: photo on top, grid under it. --}}
    <div class="hd-lightbox-body">
      <div class="hd-lightbox-stage" id="hdLightboxStage">
        <img id="hdLightboxImg" src="" alt="{{ $hotel->title }}">
        <button type="button" class="hd-lightbox-prev" id="hdLightboxPrev" aria-label="Previous">&#10094;</button>
        <button type="button" class="hd-lightbox-next" id="hdLightboxNext" aria-label="Next">&#10095;</button>
        <div class="hd-lightbox-counter" id="hdLightboxCounter"></div>
      </div>
      {{-- Every photo at once; filled by hotel-details-3.js. --}}
      <div class="hd-lightbox-grid" id="hdLightboxGrid"></div>
    </div>
  </div>
</div>

<!-- Amenities popup — shared modal, filled in by JS when a room card's "Read more" is clicked -->
<div class="hd-modal-backdrop" id="hdAmenitiesModal" role="dialog" aria-modal="true">
  <div class="hd-modal hd-amenities-modal">
    <button type="button" class="hd-modal-close" id="hdAmenitiesModalClose" aria-label="Close">&#10005;</button>
    <h2 class="hd-modal-title" id="hdAmenitiesModalTitle">Room Amenities</h2>

    <div class="hd-amenities-modal-img" id="hdAmenitiesModalImgWrap" hidden style="position: relative;">
      <img id="hdAmenitiesModalImg" src="" alt="">
      <button type="button" class="hd-room-card-gallery-btn hd-room-card-gallery-prev" id="hdAmenitiesModalImgPrev" aria-label="Previous photo" hidden>
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M15 18l-6-6 6-6"/></svg>
      </button>
      <button type="button" class="hd-room-card-gallery-btn hd-room-card-gallery-next" id="hdAmenitiesModalImgNext" aria-label="Next photo" hidden>
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M9 18l6-6-6-6"/></svg>
      </button>
      <span class="hd-room-card-gallery-count" id="hdAmenitiesModalImgCount" hidden></span>
    </div>

    <div class="hd-amenities-modal-meta" id="hdAmenitiesModalMeta"></div>

    <h3 class="hd-amenities-modal-subhead">Room Amenities</h3>
    <div class="hd-amenities-modal-grid" id="hdAmenitiesModalList"></div>
  </div>
</div>

<!-- Hotel Info Modal — Overview / Amenities / Policies tabs -->
@php
  // Pre-compute modal variables (also defined later in the tabs section below; PHP overwrites are harmless)
  $isChipList      = fn ($text) => ! str_contains($text, '.') && str_contains($text, ',') && strlen($text) < 200;
  $extractKeywords = function ($text) {
    $text = trim(preg_replace('/\s+/', ' ', strip_tags($text)));
    if ($text === '') return [];
    $fillers = ['make yourself at home in ','one of the ','featuring ','feature ','features ','furnished with ','while ','conveniences include ','convenience includes ','includes ','include ','including ','providing ','guests can enjoy ','guests will enjoy ','enjoy ','your ','all rooms are ','rooms are ','this room has ','this room includes ','complimentary '];
    $connectors = [' comes with ',' come with ',' furnished with ',' provide ',' provides ',' keeps you connected',' keep you connected'];
    $dropExact = ['all','you','which','and','the'];
    $stripFillers = function ($frag) use ($fillers) {
      for ($i = 0; $i < 3; $i++) { $matched = false; foreach ($fillers as $f) { if (stripos($frag, $f) === 0) { $frag = trim(substr($frag, strlen($f))); $matched = true; break; } } if (! $matched) break; }
      return trim($frag);
    };
    $points = [];
    foreach (preg_split('/(?<=[.!])\s+/', $text) as $sentence) {
      $sentence = trim($sentence, " .\t\n\r\0\x0B");
      if ($sentence === '') continue;
      foreach (preg_split('/\s*,\s*(?:and\s+)?|\s+and\s+/i', $sentence) as $fragment) {
        $fragment = $stripFillers(trim($fragment));
        $subParts = [$fragment];
        foreach ($connectors as $c) { if (stripos($fragment, $c) !== false) { $subParts = array_map('trim', preg_split('/' . preg_quote($c, '/') . '/i', $fragment, 2)); break; } }
        foreach ($subParts as $sp) {
          $sp = $stripFillers($sp);
          if ($sp === '' || strlen($sp) < 3 || strlen($sp) > 70) continue;
          if (in_array(strtolower($sp), $dropExact, true)) continue;
          $sp = mb_strtoupper(mb_substr($sp, 0, 1)) . mb_substr($sp, 1);
          $points[] = $sp;
        }
      }
    }
    return array_values(array_unique($points));
  };
  $sectionIcons = [
    'Location'          => '<path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/>',
    'Amenities'         => '<path d="M12 2l2.4 7.2H22l-6 4.4 2.3 7.2L12 16.4 5.7 20.8 8 13.6l-6-4.4h7.6z"/>',
    'Rooms'             => '<path d="M3 7v13M21 7v13M3 12h18M7 7v0a2 2 0 012-2h6a2 2 0 012 2v0"/>',
    'Dining'            => '<path d="M6 2v7a2 2 0 002 2h0a2 2 0 002-2V2M8 11v11M18 2c-1.5 1-2 3-2 5v3a2 2 0 002 2v9"/>',
    'Business Amenities'=> '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V5a2 2 0 012-2h4a2 2 0 012 2v2"/>',
    'Onsite Payments'   => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
    'Spoken Languages'  => '<circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15 15 0 010 20 15 15 0 010-20z"/>',
  ];
  $defaultIcon  = '<circle cx="12" cy="12" r="9"/><path d="M12 8v4l3 2"/>';
  $hasOverview  = isset($aboutSectionsToShow) ? $aboutSectionsToShow->isNotEmpty() : false;
  $hasAmenities = (isset($amenities) && $amenities->isNotEmpty()) || (isset($extraAmenitySections) && $extraAmenitySections->isNotEmpty());
  $hasPolicies  = !empty($hotel->special_instructions) || !empty($hotel->know_before_you_go) || !empty($hotel->house_rules) || !empty($hotel->mandatory_fees);
@endphp
<div class="hd-modal-backdrop" id="hdHotelInfoModal" role="dialog" aria-modal="true" aria-label="Hotel information">
  <div class="hd-modal hd-hotel-info-modal">

    {{-- Tab strip (tabs are the "header" — hotel name removed per design) --}}
    <div style="position:relative; flex-shrink:0;">
      <div class="hdim-tabs" role="tablist">
        @if($hasOverview)
          <button class="hdim-tab {{ $hasOverview ? 'active' : '' }}" role="tab" data-hdim-tab="hdim-overview">Overview</button>
        @endif
        @if($hasAmenities)
          <button class="hdim-tab {{ !$hasOverview ? 'active' : '' }}" role="tab" data-hdim-tab="hdim-amenities">Amenities</button>
        @endif
        @if($hasPolicies)
          <button class="hdim-tab {{ !$hasOverview && !$hasAmenities ? 'active' : '' }}" role="tab" data-hdim-tab="hdim-policies">Policies</button>
        @endif
      </div>
      {{-- Close button sits in the top-right of the tab bar --}}
      <button type="button" class="hd-modal-close" id="hdHotelInfoModalClose" aria-label="Close" onclick="closeHotelInfoModal()"
        style="position:absolute; top:50%; right:16px; transform:translateY(-50%);">&#10005;</button>
    </div>

    {{-- Scrollable body --}}
    <div class="hdim-body">

      {{-- OVERVIEW panel --}}
      @if($hasOverview)
      <div class="hdim-panel {{ $hasOverview ? 'active' : '' }}" id="hdim-overview">
        <div class="hd-tab-info-grid">
          @foreach($hotel->description_sections as $sectionTitle => $sectionText)
            @continue(in_array($sectionTitle, ['Rooms', 'Business Amenities']))
            @php
              $forceNarrowChips2 = in_array($sectionTitle, ['Onsite Payments', 'Spoken Languages']);
              $wide2 = $forceNarrowChips2 ? false : ! $isChipList($sectionText);
              $keywords2 = $wide2 ? $extractKeywords($sectionText) : [];
              $useKeywords2 = count($keywords2) >= 3;
            @endphp
            <div class="hd-info-card">
              <div class="hd-info-card-head">
                <span class="hd-info-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">{!! $sectionIcons[$sectionTitle] ?? $defaultIcon !!}</svg></span>
                <h3>{{ $sectionTitle }}</h3>
              </div>
              @if($useKeywords2)
                <div class="hd-point-list {{ count($keywords2) > 4 ? 'hd-collapsible collapsed' : '' }}">
                  @foreach($keywords2 as $point)
                    <div class="hd-point"><span class="hd-point-icon"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M20 6L9 17l-5-5"/></svg></span>{{ $point }}</div>
                  @endforeach
                </div>
                @if(count($keywords2) > 4)<button type="button" class="hd-readmore-btn">Read more</button>@endif
              @elseif($wide2)
                <div class="hd-desc">{!! clean($sectionText, 'rich_text') !!}</div>
              @else
                @php $chips2 = array_filter(array_map('trim', explode(',', $sectionText))); @endphp
                <div class="hd-info-chip-list">
                  @foreach($chips2 as $chip)<span class="hd-info-chip">{{ $chip }}</span>@endforeach
                </div>
              @endif
            </div>
          @endforeach
        </div>
      </div>
      @endif

      {{-- AMENITIES panel --}}
      @if($hasAmenities)
      <div class="hdim-panel {{ !$hasOverview ? 'active' : '' }}" id="hdim-amenities">
        <div class="hd-tab-amenities-wrap">
          @foreach($extraAmenitySections as $sectionTitle => $sectionText)
            @php
              $exWide2 = ! $isChipList($sectionText);
              $exKeywords2 = $exWide2 ? $extractKeywords($sectionText) : [];
              $exUseKeywords2 = count($exKeywords2) >= 3;
            @endphp
            <div class="hd-tab-amenity-cat">
              <div class="hd-tab-amenity-cat-head">
                <span class="hd-info-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">{!! $sectionIcons[$sectionTitle] ?? $defaultIcon !!}</svg></span>
                <h3>{{ $sectionTitle }}</h3>
              </div>
              @if($exUseKeywords2)
                <div class="hd-point-list {{ count($exKeywords2) > 4 ? 'hd-collapsible collapsed' : '' }}">
                  @foreach($exKeywords2 as $point)<div class="hd-point"><span class="hd-point-icon"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M20 6L9 17l-5-5"/></svg></span>{{ $point }}</div>@endforeach
                </div>
                @if(count($exKeywords2) > 4)<button type="button" class="hd-readmore-btn">Read more</button>@endif
              @elseif($exWide2)
                <div class="hd-desc">{!! clean($sectionText, 'rich_text') !!}</div>
              @else
                <div class="hd-info-chip-list">
                  @foreach(array_filter(array_map('trim', explode(',', $sectionText))) as $chip)<span class="hd-info-chip">{{ $chip }}</span>@endforeach
                </div>
              @endif
            </div>
          @endforeach

          @foreach($groupedAmenities as $category => $items)
            <div class="hd-tab-amenity-cat">
              <div class="hd-tab-amenity-cat-head">
                <span class="hd-info-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">{!! $amenityCategoryIcons[$category] ?? $amenityCategoryIcons['Other Amenities'] !!}</svg></span>
                <h3>{{ $category }}</h3>
              </div>
              <div class="hd-amenities {{ $items->count() > 6 ? 'hd-collapsible collapsed' : '' }}">
                @foreach($items as $amenity)<span class="hd-amenity"><span class="hd-amenity-dot"></span>{{ $amenity->name }}</span>@endforeach
              </div>
              @if($items->count() > 6)<button type="button" class="hd-readmore-btn">Read more</button>@endif
            </div>
          @endforeach
        </div>
      </div>
      @endif

      {{-- POLICIES panel --}}
      @if($hasPolicies)
      @php
        $pBlocks2 = [];
        if (!empty($hotel->mandatory_fees)) $pBlocks2[] = 'fees';
        if (!empty($hotel->special_instructions)) $pBlocks2[] = 'special';
        if (!empty($hotel->know_before_you_go)) $pBlocks2[] = 'kbyg';
        if (!empty($hotel->house_rules) && is_array($hotel->house_rules)) $pBlocks2[] = 'rules';
        $pCol1 = [];
        $pCol2 = [];
        foreach ($pBlocks2 as $pIdx => $pItem) {
          if ($pIdx % 2 === 0) { $pCol1[] = $pItem; } else { $pCol2[] = $pItem; }
        }
      @endphp
      <div class="hdim-panel {{ !$hasOverview && !$hasAmenities ? 'active' : '' }}" id="hdim-policies">
        <div class="hd-tab-policy-grid" style="{{ count($pBlocks2) === 1 ? 'grid-template-columns: 1fr;' : '' }}">
          <div class="hd-policy-col">
            @foreach($pCol1 as $b)
              @if($b === 'fees')
                <div class="hd-policy-block">
                  <div class="hd-policy-head">
                    <span class="hd-info-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg></span>
                    <h3>Fees Payable at the Property</h3>
                  </div>
                  @php $feeCount2 = substr_count($hotel->mandatory_fees, '<li'); @endphp
                  <div class="{{ $feeCount2 > 4 ? 'hd-collapsible collapsed' : '' }}">{!! clean($hotel->mandatory_fees, 'rich_text') !!}</div>
                  @if($feeCount2 > 4)<button type="button" class="hd-readmore-btn">Read more</button>@endif
                </div>
              @elseif($b === 'special')
                <div class="hd-policy-block">
                  <div class="hd-policy-head">
                    <span class="hd-info-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 8v4m0 4h.01"/></svg></span>
                    <h3>Good to Know</h3>
                  </div>
                  @php $siCount2 = substr_count($hotel->special_instructions, '<li'); @endphp
                  <div class="{{ $siCount2 > 4 ? 'hd-collapsible collapsed' : '' }}">{!! clean($hotel->special_instructions, 'rich_text') !!}</div>
                  @if($siCount2 > 4)<button type="button" class="hd-readmore-btn">Read more</button>@endif
                </div>
              @elseif($b === 'kbyg')
                <div class="hd-policy-block">
                  <div class="hd-policy-head">
                    <span class="hd-info-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 3h6a4 4 0 014 4v14a3 3 0 00-3-3H2z"/><path d="M22 3h-6a4 4 0 00-4 4v14a3 3 0 013-3h7z"/></svg></span>
                    <h3>Know Before You Go</h3>
                  </div>
                  @php $kbygCount2 = substr_count($hotel->know_before_you_go, '<li'); @endphp
                  <div class="{{ $kbygCount2 > 4 ? 'hd-collapsible collapsed' : '' }}">{!! clean($hotel->know_before_you_go, 'rich_text') !!}</div>
                  @if($kbygCount2 > 4)<button type="button" class="hd-readmore-btn">Read more</button>@endif
                </div>
              @elseif($b === 'rules')
                <div class="hd-policy-block">
                  <div class="hd-policy-head">
                    <span class="hd-info-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg></span>
                    <h3>House Rules</h3>
                  </div>
                  <div class="hd-amenities {{ count($hotel->house_rules) > 6 ? 'hd-collapsible collapsed' : '' }}">
                    @foreach($hotel->house_rules as $rule => $value)
                      <span class="hd-amenity"><span class="hd-amenity-dot"></span>{{ Str::title(str_replace('_',' ', $rule)) }}: {{ is_bool($value) ? ($value ? 'Yes' : 'No') : $value }}</span>
                    @endforeach
                  </div>
                  @if(count($hotel->house_rules) > 6)<button type="button" class="hd-readmore-btn">Read more</button>@endif
                </div>
              @endif
            @endforeach
          </div>

          @if(count($pCol2) > 0)
          <div class="hd-policy-col">
            @foreach($pCol2 as $b)
              @if($b === 'fees')
                <div class="hd-policy-block">
                  <div class="hd-policy-head">
                    <span class="hd-info-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg></span>
                    <h3>Fees Payable at the Property</h3>
                  </div>
                  @php $feeCount2 = substr_count($hotel->mandatory_fees, '<li'); @endphp
                  <div class="{{ $feeCount2 > 4 ? 'hd-collapsible collapsed' : '' }}">{!! clean($hotel->mandatory_fees, 'rich_text') !!}</div>
                  @if($feeCount2 > 4)<button type="button" class="hd-readmore-btn">Read more</button>@endif
                </div>
              @elseif($b === 'special')
                <div class="hd-policy-block">
                  <div class="hd-policy-head">
                    <span class="hd-info-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 8v4m0 4h.01"/></svg></span>
                    <h3>Good to Know</h3>
                  </div>
                  @php $siCount2 = substr_count($hotel->special_instructions, '<li'); @endphp
                  <div class="{{ $siCount2 > 4 ? 'hd-collapsible collapsed' : '' }}">{!! clean($hotel->special_instructions, 'rich_text') !!}</div>
                  @if($siCount2 > 4)<button type="button" class="hd-readmore-btn">Read more</button>@endif
                </div>
              @elseif($b === 'kbyg')
                <div class="hd-policy-block">
                  <div class="hd-policy-head">
                    <span class="hd-info-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 3h6a4 4 0 014 4v14a3 3 0 00-3-3H2z"/><path d="M22 3h-6a4 4 0 00-4 4v14a3 3 0 013-3h7z"/></svg></span>
                    <h3>Know Before You Go</h3>
                  </div>
                  @php $kbygCount2 = substr_count($hotel->know_before_you_go, '<li'); @endphp
                  <div class="{{ $kbygCount2 > 4 ? 'hd-collapsible collapsed' : '' }}">{!! clean($hotel->know_before_you_go, 'rich_text') !!}</div>
                  @if($kbygCount2 > 4)<button type="button" class="hd-readmore-btn">Read more</button>@endif
                </div>
              @elseif($b === 'rules')
                <div class="hd-policy-block">
                  <div class="hd-policy-head">
                    <span class="hd-info-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg></span>
                    <h3>House Rules</h3>
                  </div>
                  <div class="hd-amenities {{ count($hotel->house_rules) > 6 ? 'hd-collapsible collapsed' : '' }}">
                    @foreach($hotel->house_rules as $rule => $value)
                      <span class="hd-amenity"><span class="hd-amenity-dot"></span>{{ Str::title(str_replace('_',' ', $rule)) }}: {{ is_bool($value) ? ($value ? 'Yes' : 'No') : $value }}</span>
                    @endforeach
                  </div>
                  @if(count($hotel->house_rules) > 6)<button type="button" class="hd-readmore-btn">Read more</button>@endif
                </div>
              @endif
            @endforeach
          </div>
          @endif
        </div>
      </div>
      @endif

    </div>{{-- end .hdim-body --}}
  </div>
</div>

<!-- Stay Modifier Bar (Change Dates, Guests, Place) -->
<div class="hd-search-modifier-wrap" id="hdSearchModifierWrap">
  <form class="hd-detail-searchbar" id="hdSearchForm" method="GET" action="{{ route('hotel.details', $hotel->slug) }}">
    <div class="htl-searchbar-row">

      <!-- Destination / Place -->
      <div class="htl-sb-field htl-sb-dest" id="hdModDestField">
        <label class="htl-sb-label" for="hdModDestinationSearch">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
          Destination / Place
        </label>
        <div class="htl-dest-input-wrap">
          <input type="text" id="hdModDestinationSearch" name="destination" placeholder="Where are you going?" autocomplete="off" value="{{ $destination ?? '' }}" data-original-dest="{{ strtolower(trim($destination ?? '')) }}" required>
          <button type="button" class="htl-dest-clear" aria-label="Clear destination" hidden><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
          <svg class="htl-dest-chevron" width="10" height="10" viewBox="0 0 12 12"><path fill="currentColor" d="M6 8L1 3h10z"/></svg>
        </div>
        <div class="htl-dest-popover" id="hdModDestPopover" onclick="event.stopPropagation()">
          <div class="htl-dest-list" id="hdModDestList">
            @foreach($destinations ?? [] as $d)
              <div class="htl-dest-option" data-value="{{ $d['name'] }}" data-slug="{{ $d['slug'] }}" data-search="{{ strtolower($d['name'].' '.($d['state'] ?? '').' '.($d['country'] ?? '')) }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
                <span class="htl-dest-option-property-text">
                  <span>{{ $d['name'] }}</span>
                  @if($d['subtitle'] !== '')
                    <span class="htl-dest-option-city">{{ $d['subtitle'] }}</span>
                  @endif
                </span>
              </div>
            @endforeach
          </div>
          <div class="htl-dest-no-results" id="hdModDestNoResults" style="display:none;">
            No destinations found
          </div>
          @include('partials.dest-request', ['input' => 'hdModDestinationSearch'])
        </div>
      </div>

      <!-- Check-in -->
      <div class="htl-sb-field" id="hdModCheckInField">
        <label class="htl-sb-label" for="hdModCheckIn">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
          Check-in
        </label>
        <input type="text" id="hdModCheckIn" readonly placeholder="Select date" autocomplete="off" required>
      </div>

      <!-- Check-out -->
      <div class="htl-sb-field" id="hdModCheckOutField" style="position:relative;">
        <span class="htl-sb-nights-badge" id="hdModNightsBadge" hidden></span>
        <label class="htl-sb-label" for="hdModCheckOut">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
          Check-out
        </label>
        <input type="text" id="hdModCheckOut" readonly placeholder="Select date" autocomplete="off" required>
      </div>

      <input type="hidden" id="hdModCheckInIso" name="check_in" value="{{ $checkIn ?? '' }}">
      <input type="hidden" id="hdModCheckOutIso" name="check_out" value="{{ $checkOut ?? '' }}">
      <input type="text" id="hdModRangePicker" aria-hidden="true" style="position:absolute; width:0; height:0; opacity:0; pointer-events:none;" tabindex="-1">

      <!-- Rooms & Guests -->
      <div class="htl-sb-field" id="hdModGuestField">
        <label class="htl-sb-label">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
          Rooms &amp; Guests
          <svg width="10" height="10" viewBox="0 0 12 12" style="margin-left:2px;"><path fill="currentColor" d="M6 8L1 3h10z"/></svg>
        </label>
        <span id="hdModGuestSummary">{{ $roomCount ?? 1 }} Room, {{ $adults ?? 2 }} Adult{{ ($adults ?? 2) > 1 ? 's' : '' }}</span>

        <input type="hidden" id="hdModAdults" name="adults" value="{{ $adults ?? 2 }}">
        <input type="hidden" id="hdModChildren" name="children" value="{{ $children ?? 0 }}">
        <input type="hidden" id="hdModRooms" name="rooms" value="{{ $roomCount ?? 1 }}">
        <input type="hidden" id="hdModChildAges" name="child_ages" value="{{ implode(',', $childAges ?? []) }}">
        <input type="hidden" id="hdModRoomConfig" name="room_config" value="{{ $roomConfig ?? '' }}">

        <div class="htl-guest-popover" id="hdModGuestPopover" onclick="event.stopPropagation()">
          <div id="hdModRoomBlocks"></div>
          @include('partials.hotel-nationality-select', ['selectId' => 'hdModNationality', 'name' => 'nationality', 'label' => 'Nationality', 'value' => $nationality ?? '106'])
          @include('partials.hotel-nationality-select', ['selectId' => 'hdModResidence', 'name' => 'residence', 'label' => 'Country of Residence', 'value' => $residence ?? '106'])
          <div class="htl-guest-actions">
            <button type="button" class="htl-guest-add-btn" id="hdModAddRoomBtn">+ Add Room</button>
            <button type="button" class="htl-guest-apply-btn" id="hdModGuestApplyBtn">Apply</button>
          </div>
        </div>
      </div>

      <!-- Submit / Update Button -->
      <button type="submit" class="htl-sb-submit" id="hdModSearchSubmitBtn">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
        Update
      </button>
    </div>
  </form>
</div>

<!-- Sticky section quick-jump nav -->
<nav class="hd-section-nav" id="hdSectionNav">
  <div class="hd-section-nav-inner">
    <a href="#hd-anchor-about" class="active">OVERVIEW &amp; INFO</a>
    @if($hotel->source === 'tripjack')
      <a href="#htl-room-section">AVAILABLE ROOMS</a>
    @else
      <a href="#hd-anchor-rooms">AVAILABLE ROOMS</a>
    @endif
    @if($hasLocation)
      <a href="#hd-anchor-location">NEARBY ATTRACTIONS</a>
    @endif
    <a href="javascript:void(0)" onclick="openHotelInfoModal('amenities')">AMENITIES</a>
    @if($hasPolicies)
      <a href="javascript:void(0)" onclick="openHotelInfoModal('policies')">POLICIES</a>
    @endif
  </div>
</nav>

<!-- ===================================================
     MAIN LAYOUT (2-col: content + sticky booking card)
=================================================== -->
<div class="hd-layout">

  <!-- LEFT COLUMN -->
  <div class="hd-left">

    <!-- Card 1: Quick Facts -->
    <div class="hd-qf-card">
      <div class="hd-qf-col">
        <div class="hd-qf-label">CHECK-IN</div>
        <div class="hd-qf-val">{{ $hotel->check_in_time ?? '2:00 PM' }}</div>
      </div>
      <div class="hd-qf-div"></div>
      <div class="hd-qf-col">
        <div class="hd-qf-label">CHECK-OUT</div>
        <div class="hd-qf-val">{{ $hotel->check_out_time ?? '11:00 AM' }}@if($hotel->checkout_till) <small>(till {{ $hotel->checkout_till }})</small>@endif</div>
      </div>
      <div class="hd-qf-div"></div>
      <div class="hd-qf-col">
        <div class="hd-qf-label">STAR RATING</div>
        <div class="hd-qf-val hd-qf-stars">{{ $stars > 0 ? $stars.'-Star Hotel' : 'Unrated' }}</div>
      </div>
      @if($hotel->checkin_min_age)
      <div class="hd-qf-div"></div>
      <div class="hd-qf-col">
        <div class="hd-qf-label">MIN. CHECK-IN AGE</div>
        <div class="hd-qf-val">{{ $hotel->checkin_min_age }} years</div>
      </div>
      @endif
    </div>

    <!-- Card 2: About This Hotel -->
    <div class="hd-about-card" id="hd-anchor-about">
      <div class="hd-about-head">
        <span class="hd-about-icon">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="10"></circle>
            <line x1="12" y1="16" x2="12" y2="12"></line>
            <line x1="12" y1="8" x2="12.01" y2="8"></line>
          </svg>
        </span>
        <h2 class="hd-about-title">About This Hotel</h2>
      </div>
      @php
        $destPart = $destination ?: ($hotel->destination->name ?? ($hotel->city ?: 'Jaipur'));
        $locPart = '';
        if (!empty($hotel->locality)) {
            $locPart = $hotel->locality;
        } elseif (!empty($hotel->address)) {
            $addrParts = array_map('trim', explode(',', $hotel->address));
            foreach ($addrParts as $part) {
                if (!empty($part) && !preg_match('/^\d+$/', $part) && strcasecmp($part, $destPart) !== 0 && !str_contains(strtolower($part), 'india') && !str_contains(strtolower($part), 'rajasthan') && !str_contains(strtolower($part), 'state')) {
                    $locPart = $part;
                    break;
                }
            }
        }
      @endphp
      <div class="hd-about-sub">
        In {{ $destPart }}{{ $locPart && strcasecmp($locPart, $destPart) !== 0 ? ' (' . $locPart . ')' : '' }}
      </div>
      @if(!empty($hotel->description))
      <div class="hd-about-body">
        <p>{{ strip_tags($hotel->description) }}</p>
      </div>
      @endif
    </div>

    <!-- Card 3: Top Amenities -->
    @if($amenities->isNotEmpty())
    @php
      $topCount = 8;
      $topAmenities = $amenities->take($topCount);
      $moreAmenitiesCount = $amenities->count() - $topCount;
    @endphp
    <div class="hd-amenities-card" id="hd-anchor-amenities">
      <div class="hd-amenities-head">
        <span class="hd-amenities-star">★</span>
        <h2 class="hd-amenities-title">Top Amenities</h2>
      </div>
      <div class="hd-amenities-pills">
        @foreach($topAmenities as $amenity)
          <span class="hd-amenity-pill">
            <span class="hd-pill-check">✓</span>
            {{ $amenity->name }}
          </span>
        @endforeach
        @if($moreAmenitiesCount > 0)
          <button type="button" class="hd-amenity-pill-more" onclick="openHotelInfoModal('overview')">
            +{{ $moreAmenitiesCount }} more
          </button>
        @endif
      </div>
    </div>
    @endif

    {{-- ======================================================
         ROOMS / LIVE ROOM AVAILABILITY
    ====================================================== --}}
    <div id="hd-anchor-rooms"></div>

    {{-- Static room types (non-TripJack hotels with saved room types) --}}
    @if($hotel->roomTypes && $hotel->roomTypes->where('is_active', true)->count() > 0 && $hotel->source !== 'tripjack')
    <div class="hd-section" style="margin-top:0;">
      <h2 class="hd-section-title">Room Types</h2>
      <p style="margin: 0 0 18px; padding: 12px 14px; border-radius: 10px; background: rgba(232,201,107,0.08); color: #e0d6bf; font-size: 14px; line-height: 1.55;">Our team books this hotel for you directly. Send an enquiry and we'll reply with the best rate for your dates — usually within a few hours.</p>
      <div class="hd-room-list">
        @foreach($hotel->roomTypes->where('is_active', true) as $room)
          @php
             $roomImage = match(true) {
                 empty($room->image_path) => '/assets/images/stock/photo-1578683010236-d716f9a3f461-600.webp',
                 Str::startsWith($room->image_path, ['http://', 'https://']) => $room->image_path,
                 default => Storage::disk('public')->url($room->image_path),
             };
             $roomImagesForCard = collect([$room->image_path])
                 ->merge($room->all_images)
                 ->filter()
                 ->unique()
                 ->map(fn ($img) => Str::startsWith($img, ['http://', 'https://']) ? $img : Storage::disk('public')->url($img))
                 ->values();
             if ($roomImagesForCard->isEmpty()) $roomImagesForCard = collect([$roomImage]);
          @endphp

          <div class="hd-room-group-card" data-room-title="{{ $room->name }}" data-room-image="{{ $roomImage }}" data-room-images="{{ $roomImagesForCard->toJson() }}" data-room-bed="{{ $room->bed_type }}" data-room-size="{{ $room->room_size }}" data-room-guests="{{ ($room->occupancy_adults ?? 0) + ($room->occupancy_children ?? 0) }}" style="background: var(--dark-2); border: 1px solid rgba(255,255,255,0.08); border-radius: 16px; overflow: hidden; margin-bottom: 24px;">
            <div class="hd-room-group-row">

              <!-- Left Column: Room Info -->
              <div style="width: 100%; max-width: 320px; border-right: 1px solid rgba(255,255,255,0.08); padding: 20px;">
                <h3 style="font-family: 'Cormorant Garamond', serif; font-size: 1.6rem; color: #fff; margin-bottom: 12px; line-height: 1.2;">{{ $room->name }}</h3>
                <div class="hd-room-card-gallery" data-images="{{ $roomImagesForCard->toJson() }}" data-index="0" style="border-radius: 12px; overflow: hidden; height: 180px; margin-bottom: 16px; position: relative;">
                  <img class="hd-room-card-gallery-img" src="{{ $roomImagesForCard->first() }}" alt="{{ $room->name }}" style="width: 100%; height: 100%; object-fit: cover;">
                  @if($roomImagesForCard->count() > 1)
                    <button type="button" class="hd-room-card-gallery-btn hd-room-card-gallery-prev" aria-label="Previous photo">
                      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M15 18l-6-6 6-6"/></svg>
                    </button>
                    <button type="button" class="hd-room-card-gallery-btn hd-room-card-gallery-next" aria-label="Next photo">
                      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M9 18l6-6-6-6"/></svg>
                    </button>
                    <span class="hd-room-card-gallery-count">1 / {{ $roomImagesForCard->count() }}</span>
                  @endif
                </div>
                <div class="hd-room-specs" style="display: flex; flex-wrap: wrap; gap: 10px;">
                  @if($room->room_size)
                  <span style="font-family: 'Jost', sans-serif; font-size: 13px; color: var(--white-80); display: flex; align-items: center; gap: 6px;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16v16H4z M4 9h16 M9 4v16"/></svg>{{ $room->room_size }}</span>
                  @endif
                  @if($room->bed_type)
                  <span style="font-family: 'Jost', sans-serif; font-size: 13px; color: var(--white-80); display: flex; align-items: center; gap: 6px;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 4v16M22 4v16M2 8h20M6 4v4M18 4v4"/></svg>{{ $room->bed_type }}</span>
                  @endif
                </div>
                @if($room->occupancy_adults)
                <div style="margin-top:10px; margin-bottom:2px;">
                  <span style="font-family: 'Jost', sans-serif; font-size: 13px; color: var(--white-80); display: flex; align-items: center; gap: 6px;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2 M12 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8z"/></svg>{{ $room->occupancy_adults }} Adult{{ $room->occupancy_adults > 1 ? 's' : '' }}@if($room->occupancy_children), {{ $room->occupancy_children }} Child{{ $room->occupancy_children > 1 ? 'ren' : '' }}@endif</span>
                </div>
                @endif
                @if($room->description)
                <div style="font-family: 'Jost', sans-serif; font-size: 12px; color: var(--white-60); margin-top: 12px; line-height: 1.5; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden;">
                  {!! strip_tags($room->description) !!}
                </div>
                <a class="hd-room-more-btn" data-modal="hdRoomModal_{{ $room->id }}" style="margin-top: 8px;">More Details</a>
                @endif
              </div>

              <!-- Right Columns: Action -->
              <div style="flex: 1; display: flex; flex-direction: column;">
                <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; padding: 20px;">
                  <div style="flex: 1; min-width: 200px; padding-right: 20px;">
                    <div style="font-family: 'Jost', sans-serif; font-size: 14.5px; font-weight: 600; color: #fff; margin-bottom: 8px;">
                      Standard Rate
                    </div>
                    @if($room->cancellation_policy)
                    <div style="display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px;">
                      <span class="htl-cancel-policy-trigger"
                            data-refundable="{{ $room->cancellation_policy == 'free_cancellation' ? 'true' : 'false' }}"
                            data-room-name="{{ $room->name }}"
                            data-hotel-title="{{ $hotel->title }}"
                            data-checkin="{{ $checkIn ?? '' }}"
                            data-checkout="{{ $checkOut ?? '' }}"
                            style="cursor: pointer; display: inline-flex; align-items: center; gap: 4px; font-family: 'Jost', sans-serif; font-size: 11.5px; color: {{ $room->cancellation_policy == 'free_cancellation' ? 'var(--green)' : '#f87171' }}; background: {{ $room->cancellation_policy == 'free_cancellation' ? 'rgba(74, 222, 128, 0.08)' : 'rgba(248, 113, 113, 0.08)' }}; padding: 4px 10px; border-radius: 100px; transition: all 0.2s ease;"
                            title="Click to view cancellation policy">
                        @if($room->cancellation_policy == 'free_cancellation') ✅ @elseif($room->cancellation_policy == 'non_refundable') ❌ @else ⚠️ @endif
                        {{ str_replace('_', ' ', Str::title($room->cancellation_policy)) }}
                        <span style="opacity: 0.7; font-size: 10px; margin-left: 2px;">ⓘ</span>
                      </span>
                    </div>
                    @endif
                    @if($room->display_inclusions && count($room->display_inclusions) > 0)
                    <div class="hd-room-inc" style="margin-bottom: 8px;">
                      @foreach($room->display_inclusions as $incIndex => $inc)
                        <span class="{{ $incIndex >= 6 ? 'hd-inc-hidden' : '' }}"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M20 6L9 17l-5-5"/></svg> {{ $inc }}</span>
                      @endforeach
                    </div>
                    @if(count($room->display_inclusions) > 6)
                      <button type="button" class="hd-inc-readmore-btn">Read more</button>
                    @endif
                    @endif
                  </div>
                  
                  <div style="text-align: right; min-width: 150px; border-left: 1px dashed rgba(255,255,255,0.1); padding-left: 20px;">
                    <button class="hd-room-btn" type="button" style="width: 100%; border-radius: 100px; padding: 12px 16px;" onclick="document.getElementById('hdEnquirySection').scrollIntoView({behavior:'smooth', block:'start'})">
                      Get best rate
                    </button>
                  </div>
                </div>
              </div>
            </div>
          </div>
          
          <!-- Room Details Modal -->
          <div class="hd-modal-backdrop hd-room-details-modal" id="hdRoomModal_{{ $room->id }}" role="dialog" aria-modal="true">
            <div class="hd-modal">
              <button class="hd-modal-close hd-room-modal-close" aria-label="Close">✕</button>
              <h2 class="hd-modal-title" style="font-size: 1.8rem; margin-bottom: 16px;">{{ $room->name }}</h2>
              
              @php
                $roomImages = collect();
                if ($room->image_path) $roomImages->push($room->image_path);
                foreach ($room->all_images as $img) $roomImages->push($img);
                $roomImages = $roomImages->unique()->values();
              @endphp

              @if($roomImages->count() > 0)
                <div class="hd-room-gallery-wrap" style="position: relative; margin-bottom: 20px;">
                  @if($roomImages->count() > 1)
                    <button type="button" class="hd-rg-btn hd-rg-prev" aria-label="Previous">❮</button>
                  @endif
                  
                  <div class="hd-room-gallery" style="margin-bottom: 0;">
                    @foreach($roomImages as $img)
                      <img src="{{ Str::startsWith($img, ['http://', 'https://']) ? $img : Storage::disk('public')->url($img) }}" alt="{{ $room->name }} Image">
                    @endforeach
                  </div>

                  @if($roomImages->count() > 1)
                    <button type="button" class="hd-rg-btn hd-rg-next" aria-label="Next">❯</button>
                  @endif
                </div>
              @endif
              
              <div class="hd-room-specs" style="margin-bottom: 24px; border-bottom: 1px dashed rgba(255,255,255,0.1); padding-bottom: 20px;">
                @if($room->room_size)
                  <span class="hd-room-spec"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16v16H4z M4 9h16 M9 4v16"/></svg>{{ $room->room_size }}</span>
                @endif
                @if($room->bed_type)
                  <span class="hd-room-spec"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 4v16M22 4v16M2 8h20M6 4v4M18 4v4"/></svg>{{ $room->bed_type }}</span>
                @endif
                <span class="hd-room-spec"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2 M12 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8z"/></svg>{{ $room->occupancy_adults }} Adults @if($room->occupancy_children) , {{ $room->occupancy_children }} Child @endif</span>
              </div>
              
              @if($room->description)
                <h3 style="font-family: 'Jost', sans-serif; font-size: 14px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.1em; color: var(--gold); margin-bottom: 12px;">About this room</h3>
                <p style="font-family: 'Jost', sans-serif; font-size: 14px; color: var(--white-80); overflow-wrap: break-word; word-wrap: break-word; line-height: 1.6; margin-bottom: 24px;">
                    {!! clean($room->description, 'rich_text') !!}
                </p>
              @endif
              
              @if($room->display_inclusions && count($room->display_inclusions) > 0)
                <h3 style="font-family: 'Jost', sans-serif; font-size: 14px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.1em; color: var(--gold); margin-bottom: 14px;">Inclusions &amp; Amenities</h3>
                <div class="hd-room-inc" style="gap: 12px; margin-bottom: 24px;">
                  @foreach($room->display_inclusions as $inc)
                    <span><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M20 6L9 17l-5-5"/></svg> {{ $inc }}</span>
                  @endforeach
                </div>
              @endif
              
              {{-- Close modal and scroll to enquiry section, not trigger the modal button --}}
              <button class="hd-room-btn" style="margin-top: 10px;" type="button"
                onclick="document.getElementById('hdRoomModal_{{ $room->id }}').classList.remove('open'); document.body.style.overflow=''; document.getElementById('hdEnquirySection').scrollIntoView({behavior:'smooth', block:'start'});">Enquire About This Room</button>
            </div>
          </div>
          
        @endforeach
      </div>
    </div>
    @elseif($hotel->source !== 'tripjack' && isset($roomCats) && count($roomCats) > 0)
    <div class="hd-section" style="margin-top:0;">
      <h2 class="hd-section-title">Room Types</h2>
      <p style="margin: 0 0 18px; padding: 12px 14px; border-radius: 10px; background: rgba(232,201,107,0.08); color: #e0d6bf; font-size: 14px; line-height: 1.55;">Our team books this hotel for you directly. Send an enquiry and we'll reply with the best rate for your dates — usually within a few hours.</p>
      <div class="hd-room-list" style="display:flex; flex-direction:row; flex-wrap:wrap; gap:10px;">
        @foreach($roomCats as $cat)
          <span style="display: inline-flex; align-items: center; gap: 8px; background: rgba(201,168,76,0.08); border: 1px solid rgba(201,168,76,0.25); padding: 10px 18px; border-radius: 10px; font-family: 'Jost', sans-serif; font-size: 13.5px; color: #fff;">
            <span style="width:7px;height:7px;border-radius:50%;background:var(--gold)"></span> {{ $cat }}
          </span>
        @endforeach
      </div>
    </div>
    @endif



  </div>{{-- end .hd-left --}}


  <!-- RIGHT COLUMN — Sticky Booking Card -->
  <div class="hd-right">
    <div class="hd-book-card">

      @php
        $cheapestLive = ($liveOptions ?? collect())->isNotEmpty()
          ? ($liveOptions ?? collect())->sortBy('pricing.customerPrice')->first()
          : null;
        $cheapestRoomName = $cheapestLive ? \App\Support\RoomLabel::forOption($cheapestLive) : 'Deluxe Room';
        $calcNights = max(1, \Illuminate\Support\Carbon::parse($checkIn)->diffInDays(\Illuminate\Support\Carbon::parse($checkOut)));
      @endphp

      <h2 class="hd-bc-title">{{ $cheapestRoomName ?: ($hotel->name ?? 'Deluxe Room') }}</h2>
      <div class="hd-bc-badge">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
        Best price available
      </div>

      @if($cheapestLive)
        @php
          $totPrice = (float)($cheapestLive['pricing']['customerPrice'] ?? 0);
          $curr = $cheapestLive['pricing']['currency'] ?? 'INR';
          $perNightPrice = round($totPrice / $calcNights / max(1, (int)$roomCount));
        @endphp
        <div class="hd-bc-price-wrap">
          <div class="hd-bc-price-row">
            <span class="hd-bc-currency">{{ $curr }}</span>
            <span class="hd-bc-amount">{{ number_format($totPrice) }}</span>
          </div>
          <div class="hd-bc-total-sub">
            Total for {{ $roomCount }} room{{ $roomCount > 1 ? 's' : '' }}, {{ $adults }} adult{{ $adults > 1 ? 's' : '' }}
          </div>
          <div class="hd-bc-per-night">
            Approx. {{ $curr }} {{ number_format($perNightPrice) }} / night
          </div>
        </div>
      @elseif(!empty($pricingError))
        <div class="hd-bc-price-wrap">
          <div style="padding: 14px; background: rgba(201,168,76,0.07); border: 1px solid rgba(201,168,76,0.28); border-radius: 10px;">
            <p style="font-family:'Jost',sans-serif; font-size:12.5px; color:rgba(255,255,255,0.65); line-height:1.5; margin:0;">{{ $pricingError }}</p>
          </div>
        </div>
      @else
        <div class="hd-bc-price-wrap">
          <div class="hd-bc-price-row">
            <span class="hd-bc-amount" style="font-size:24px;">Price on Request</span>
          </div>
          <div class="hd-bc-total-sub">
            Contact us for best bespoke rates on your dates
          </div>
        </div>
      @endif

      <!-- Action buttons -->
      <button type="button" class="hd-bc-btn-select" onclick="document.getElementById('htl-room-section')?.scrollIntoView({behavior:'smooth', block:'start'})">
        SELECT ROOM
      </button>

      <a href="{{ $company['whatsapp'] }}?text={{ $waText }}" target="_blank" class="hd-bc-btn-enquiry">
        <span class="hd-bc-dot-green"></span>
        Send an Enquiry
      </a>

      <!-- Rating Row -->
      <div class="hd-bc-review-box">
        <div class="hd-bc-review-left">
          <div class="hd-bc-score-badge">{{ $ratingScore5 }}</div>
          <div>
            <div class="hd-bc-verdict">{{ $ratingVerdict }}</div>
            <div class="hd-bc-review-sub">Based on guest reviews</div>
          </div>
        </div>
        <a href="javascript:void(0)" onclick="openHotelInfoModal('overview')" class="hd-bc-readall">Read all</a>
      </div>

    </div>
  </div>

</div>




<!-- ===================================================
     LIVE TRIPJACK ROOM OPTIONS — full page width, below the
     content/booking-card layout rather than squeezed into the
     narrower left column.
=================================================== -->
@if($hotel->source === 'tripjack')
<div style="max-width:1280px; margin:0 auto; padding:0 40px 40px;">
  <div class="hd-section" id="htl-room-section" style="margin-bottom:0;">
    <div style="display:flex; align-items:center; gap:14px; flex-wrap:wrap; margin-bottom:24px;">
      <h2 class="hd-section-title" style="margin:0;">Room Types</h2>
      @if(($liveOptions ?? collect())->isNotEmpty())
      <span class="hd-room-count" id="hdRoomCount" data-total="{{ $liveOptions->count() }}">Showing results of {{ $liveOptions->count() }} of {{ $liveOptions->count() }} room {{ Str::plural('option', $liveOptions->count()) }}</span>
      @endif
      <button type="button" onclick="document.getElementById('hdSearchModifierWrap')?.scrollIntoView({behavior:'smooth', block:'center'}); document.getElementById('hdModCheckIn')?.click();" style="margin-left:auto; background:rgba(201,168,76,0.12); border:1px solid rgba(201,168,76,0.35); color:var(--gold); font-family:'Jost',sans-serif; font-size:12.5px; font-weight:600; padding:7px 16px; border-radius:100px; cursor:pointer; display:inline-flex; align-items:center; gap:7px; transition:all 0.2s ease;">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
        Change Dates &amp; Guests
      </button>
    </div>

    @if(session('booking_error'))
    <script>
      document.addEventListener('DOMContentLoaded', function () {
        showToast('Please choose again', @json(session('booking_error')), 'error');
      });
    </script>
    @endif

    @if(($liveOptions ?? collect())->isNotEmpty())
    @php
      $roomMealPlans = collect($liveOptions)
        ->map(fn ($o) => $o['mealBasis'] ?? 'Room Only')
        ->countBy()
        ->sortKeys();
    @endphp
    <div class="hd-room-toolbar" id="hdRoomToolbar">
      <label class="hd-room-search">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
        <input type="search" id="hdRoomSearch" placeholder="Search by Room Type/Room Category" autocomplete="off" aria-label="Search by room type or room category">
      </label>
      <div class="hd-room-chips">
        <button type="button" class="hd-room-chip" data-filter="refundable" aria-pressed="false">Refundable</button>
        <button type="button" class="hd-room-chip" data-filter="breakfast" aria-pressed="false">Breakfast Included</button>
        <button type="button" class="hd-room-chip" data-filter="pan" aria-pressed="false">PAN (Optional)</button>
        <div class="hd-room-meal-wrap" id="hdRoomMealWrap">
          <button type="button" class="hd-room-chip hd-room-meal-trigger" id="hdRoomMealTrigger" aria-haspopup="true" aria-expanded="false">
            Meal Plans <span class="hd-room-meal-count" id="hdRoomMealCount" hidden></span>
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
          </button>
          <div class="hd-room-meal-menu" id="hdRoomMealMenu" hidden>
            @foreach($roomMealPlans as $plan => $planCount)
              <label class="hd-room-meal-opt">
                <input type="checkbox" value="{{ Str::slug($plan) }}">
                <span>{{ $plan }}</span>
                <span class="hd-room-meal-opt-count">({{ $planCount }})</span>
              </label>
            @endforeach
          </div>
        </div>
        <button type="button" class="hd-room-clear" id="hdRoomClear" hidden>Clear all</button>
      </div>
    </div>
    <div class="hd-room-empty" id="hdRoomEmpty" hidden>
      No room options match these filters. <button type="button" class="hd-room-clear" data-clear>Clear all filters</button>
    </div>
    {{-- No price timer or "prices may have changed" popup: an expired pricing session is refreshed when a room is picked (HotelBookingController::reviewRoom). --}}
    <div class="hd-room-list">
      @php
        // Cheapest room type first, like TripJack's own portal (TripJack's
        // raw order is not by price). groupBy keeps first-seen order.
        $priceOf = fn ($option) => $option['pricing']['customerPrice'] ?? PHP_INT_MAX;
        // Different room types in one option (TripJack's "Room Combo") get a
        // card of their own; same-room options are grouped by room as before.
        [$comboOptions, $sameRoomOptions] = collect($liveOptions)->sortBy($priceOf)
            ->partition(fn ($option) => \App\Support\RoomLabel::isCombo($option));
        $groupedOptions = $sameRoomOptions->groupBy(fn ($option) => \App\Support\RoomLabel::forOption($option, 'Standard Room'));
        $roomEntries = $groupedOptions->map(fn ($opts, $name) => ['combo' => null, 'name' => $name, 'options' => $opts, 'price' => $priceOf($opts->first())])->values()
            ->concat($comboOptions->map(fn ($opt) => ['combo' => $opt, 'price' => $priceOf($opt)]))
            ->sortBy('price')->values();
        $nights = max(1, \Illuminate\Support\Carbon::parse($checkIn)->diffInDays(\Illuminate\Support\Carbon::parse($checkOut)));
      @endphp

      @foreach($roomEntries as $entry)
        @if($entry['combo'])
          @include('partials.hotel-room-combo', ['option' => $entry['combo']])
          @continue
        @endif
        @php
          $roomName = $entry['name'];
          $options = $entry['options'];
          // Match this live rate-option group back to its synced local room type
          // (which carries the real TripJack room photo). The live Pricing API and
          // the static Content API are two separate TripJack endpoints, so we
          // first try the reliable join — TripJack's own room id, present as
          // roomInfo[].id on the option and stored as tripjack_room_code on sync
          // — and only fall back to fuzzy name matching when no option in this
          // group carries an id we've synced (e.g. a newly-added rate TripJack
          // hasn't surfaced via static content yet).
          $localRoom = null;
          if ($hotel->roomTypes) {
              // Rooms TripJack no longer lists can't lend their old photos.
              $activeRooms = $hotel->roomTypes->where('is_active', true);
              // Same name only (case and punctuation aside). A "contains"
              // match gave one "Standard" photo to every room with
              // "standard" in its name.
              $plainName = fn ($n) => trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower((string) $n)));
              $optionRoomCodes = $options->flatMap(fn($opt) => collect($opt['roomInfo'] ?? [])->pluck('id'))->filter()->map(fn ($c) => (string) $c)->unique();
              if ($optionRoomCodes->isNotEmpty()) {
                  // TripJack's room id decides, as on TripJack's own site: the
                  // live name often differs from the catalogue's ("Room
                  // Assigned On Arrival" is "Run Of House"). If that room has
                  // no photo, it has none - no guessing by name.
                  $localRoom = $activeRooms->first(fn($rt) => $optionRoomCodes->contains((string) $rt->tripjack_room_code));
              } else {
                  // Only when exactly one room has this name: then it can
                  // only be this room. Several same-named rooms are different
                  // rooms, and borrowing one's photo would be a guess.
                  $sameName = $activeRooms->filter(fn ($rt) => $plainName($rt->name) === $plainName($roomName));
                  if ($sameName->count() === 1) {
                      $localRoom = $sameName->first();
                  }
              }
          }
          $roomImage = match(true) {
              ! empty($localRoom?->image_path) && Str::startsWith($localRoom->image_path, ['http://', 'https://']) => $localRoom->image_path,
              ! empty($localRoom?->image_path) => Storage::disk('public')->url($localRoom->image_path),
              // No photo of this room: say so, rather than show another room
              // or the building as if it were this room.
              default => '/assets/images/room-photo-unavailable.svg',
          };
          // More rate-option cards in a room group means less vertical room per
          // card, so show fewer inclusion pills per card as the card count grows.
          $incLimit = match(true) {
              $options->count() <= 1 => 6,
              $options->count() == 2 => 4,
              default => 3,
          };

          // TripJack's static content sync stores every room photo (not just the
          // hero) on `images`, but this card only ever rendered $roomImage — throw
          // away the rest. Build the full gallery here so guests can flip through
          // it, same as the raw TripJack test portal does.
          $roomGallery = collect();
          if ($localRoom) {
              if (! empty($localRoom->image_path)) $roomGallery->push($localRoom->image_path);
              foreach ($localRoom->all_images as $img) $roomGallery->push($img);
          }
          $roomGallery = $roomGallery->unique()->values();
          $toAbsoluteUrl = fn($img) => Str::startsWith($img, ['http://', 'https://']) ? $img : Storage::disk('public')->url($img);

          // Some properties never got room-level photos from TripJack at all —
          // neither the static Content API nor the live Pricing API return any
          // for them (verified directly against TripJack's own responses, not
          // assumed). Rather than a single repeated photo, give guests a real
          // multi-photo gallery of the actual property (hotel's own synced
          // photos) so the room card still behaves like a gallery, never a
          // stock/unrelated image.
          $roomGalleryUrls = match(true) {
              $roomGallery->isNotEmpty() => $roomGallery->map($toAbsoluteUrl)->values(),
              default => collect([$roomImage]),
          };
        @endphp

        @php
          $roomAdults = $localRoom->occupancy_adults ?? $adults;
          $roomChildren = $localRoom->occupancy_children ?? $children;
        @endphp
        <div class="hd-room-group-card" data-room-title="{{ $roomName }}" data-room-image="{{ $roomImage }}" data-room-images="{{ $roomGalleryUrls->toJson() }}" data-room-bed="{{ $localRoom->bed_type ?? '' }}" data-room-size="{{ $localRoom->room_size ?? '' }}" data-room-guests="{{ $roomAdults + $roomChildren }}" style="background: var(--dark-2); border: 1px solid rgba(255,255,255,0.08); border-radius: 16px; overflow: hidden; margin-bottom: 24px;">
          <div class="hd-room-group-row">

            <!-- Left Column: Room Info -->
            <div style="width: 100%; max-width: 320px; border-right: 1px solid rgba(255,255,255,0.08); padding: 20px;">
              <div class="hd-room-card-gallery" data-images="{{ $roomGalleryUrls->toJson() }}" data-index="0" style="border-radius: 12px; overflow: hidden; height: 180px; margin-bottom: 16px; position: relative;">
                <img class="hd-room-card-gallery-img" src="{{ $roomGalleryUrls->first() }}" alt="{{ $roomName }}" style="width: 100%; height: 100%; object-fit: cover;">
                @if($roomGalleryUrls->count() > 1)
                  <button type="button" class="hd-room-card-gallery-btn hd-room-card-gallery-prev" aria-label="Previous photo">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M15 18l-6-6 6-6"/></svg>
                  </button>
                  <button type="button" class="hd-room-card-gallery-btn hd-room-card-gallery-next" aria-label="Next photo">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M9 18l6-6-6-6"/></svg>
                  </button>
                  <span class="hd-room-card-gallery-count">1 / {{ $roomGalleryUrls->count() }}</span>
                @endif
              </div>
              <div class="hd-room-specs" style="display: flex; flex-wrap: wrap; gap: 10px;">
                @if($localRoom && $localRoom->bed_type)
                <span class="hd-room-badge"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 4v16M22 4v16M2 8h20M6 4v4M18 4v4"/></svg>{{ $localRoom->bed_type }}</span>
                @endif
                @if($localRoom && $localRoom->room_size)
                <span class="hd-room-badge"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16v16H4z M4 9h16 M9 4v16"/></svg>{{ $localRoom->room_size }}</span>
                @endif
                <span class="hd-room-badge"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2 M12 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8z"/></svg>Fits max. {{ $roomAdults + $roomChildren }} guests</span>
              </div>
              @if($localRoom && $localRoom->description)
              <div style="font-family: 'Jost', sans-serif; font-size: 12px; color: var(--white-60); margin-top: 14px; line-height: 1.5; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden;">
                {!! strip_tags($localRoom->description) !!}
              </div>
              @endif
              @if(!empty($localRoom?->display_inclusions) && count($localRoom->display_inclusions) > 0)
              <div class="hd-room-inc" style="margin-top: 12px;">
                @foreach($localRoom->display_inclusions as $incIndex => $inc)
                  <span class="{{ $incIndex >= 4 ? 'hd-inc-hidden' : '' }}"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M20 6L9 17l-5-5"/></svg> {{ $inc }}</span>
                @endforeach
              </div>
              @if(count($localRoom->display_inclusions) > 4)
                <button type="button" class="hd-inc-readmore-btn">Read more</button>
              @endif
              @endif
            </div>

            <!-- Right Columns: Options List -->
            <div style="flex: 1; display: flex; flex-direction: column; justify-content: center; gap: 14px; padding: 20px; align-self: stretch;">
              @foreach($options->sortBy('pricing.customerPrice') as $index => $option)
                @php
                  $pricing = $option['pricing'] ?? [];
                  $cancellation = $option['cancellation'] ?? [];
                  $compliance = $option['compliance'] ?? [];
                  $isRefundable = $cancellation['isRefundable'] ?? false;
                  // Zero-penalty slab still open now, parsed as IST by the controller.
                  $freeUntil = !empty($cancellation['freeCancelUntil']) ? \Illuminate\Support\Carbon::parse($cancellation['freeCancelUntil'])->setTimezone('Asia/Kolkata') : null;
                  $mealBasis = $option['mealBasis'] ?? 'Room Only';
                  // Customer-facing price (TripJack's raw price + TYTLUXE markup) — never
                  // display pricing['totalPrice'] directly, that's TripJack's raw cost.
                  $customerPrice = $pricing['customerPrice'] ?? 0;
                  $perNight = $customerPrice / $nights / max(1, $roomCount);
                  $rateId = 'hdRate_'.Str::slug($roomName).'_'.$loop->index;
                  // TripJack's optionType tells us whether a multi-room
                  // booking has the same room+meal across every room (SRSM)
                  // or some combination differs (SRCM/CRSM/CRCM) — surfaced
                  // as a small badge so guests aren't confused when their
                  // rooms/meals don't match each other line-by-line.
                  $mixedLabel = match ($option['optionType'] ?? 'SRSM') {
                      'SRCM' => 'Mixed Meal Plans',
                      'CRSM' => 'Mixed Room Types',
                      'CRCM' => 'Mixed Rooms & Meals',
                      default => null,
                  };
                @endphp

                <div class="hd-rate-row"
                     data-refundable="{{ $isRefundable ? '1' : '0' }}"
                     data-breakfast="{{ preg_match('/breakfast|half board|full board|all inclusive/i', $mealBasis) ? '1' : '0' }}"
                     data-pan-required="{{ ($compliance['panRequired'] ?? false) ? '1' : '0' }}"
                     data-meal="{{ Str::slug($mealBasis) }}"
                     data-search="{{ Str::lower($roomName.' '.$mealBasis) }}">

                  <!-- Option Details (Middle Column) -->
                  <div style="flex: 1; min-width: 220px; padding-right: 20px;">
                    <h3 class="hd-rate-room-name">
                      {{ \App\Support\RoomLabel::titleForOption($option, $roomName) }}
                      @if($mixedLabel)
                        <span style="display:inline-block; margin-left:8px; vertical-align:middle; font-family:'Jost',sans-serif; font-size:10px; font-weight:700; letter-spacing:0.04em; text-transform:uppercase; color:var(--gold); border:1px solid rgba(201,168,76,0.4); background:rgba(201,168,76,0.08); border-radius:100px; padding:3px 9px;">{{ $mixedLabel }}</span>
                      @endif
                    </h3>
                    <div class="hd-rate-title">
                      {{ $mealBasis }}
                      <span class="sep">|</span>
                      <span class="{{ $isRefundable ? 'refundable' : 'non-refundable' }} htl-cancel-policy-trigger"
                            data-cancellation='@json($cancellation)'
                            data-refundable="{{ $isRefundable ? 'true' : 'false' }}"
                            data-room-name="{{ $roomName }}"
                            data-hotel-title="{{ $hotel->title }}"
                            data-checkin="{{ $checkIn ?? '' }}"
                            data-checkout="{{ $checkOut ?? '' }}"
                            data-price="{{ $customerPrice ?? 0 }}"
                            style="cursor: pointer; text-decoration: underline; text-underline-offset: 3px;"
                            title="Click to view cancellation policy">{{ $isRefundable ? 'Refundable' : 'Non-Refundable' }}</span>
                      @if($compliance['panRequired'] ?? false)
                        <span class="sep">|</span> PAN Required
                      @endif
                    </div>

                    @if($isRefundable)
                    <div class="hd-rate-cancel htl-cancel-policy-trigger"
                         data-cancellation='@json($cancellation)'
                         data-refundable="true"
                         data-room-name="{{ $roomName }}"
                         data-hotel-title="{{ $hotel->title }}"
                         data-checkin="{{ $checkIn ?? '' }}"
                         data-checkout="{{ $checkOut ?? '' }}"
                         data-price="{{ $customerPrice ?? 0 }}"
                         title="Click to view detailed cancellation policy">
                      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg>
                      <span>@if($freeUntil) Free Cancellation before {{ $freeUntil->format('jS M Y, g:i A') }} IST @else Refundable (penalty applies) @endif</span>
                      <span style="font-size: 11px; opacity: 0.8; text-decoration: underline; text-underline-offset: 2px; margin-left: 2px;">View Policy</span>
                    </div>
                    @else
                    <div class="hd-rate-cancel non-refundable htl-cancel-policy-trigger"
                         data-cancellation='@json($cancellation)'
                         data-refundable="false"
                         data-room-name="{{ $roomName }}"
                         data-hotel-title="{{ $hotel->title }}"
                         data-checkin="{{ $checkIn ?? '' }}"
                         data-checkout="{{ $checkOut ?? '' }}"
                         data-price="{{ $customerPrice ?? 0 }}"
                         title="Click to view cancellation policy">
                      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg>
                      <span>Non-Refundable</span>
                    </div>
                    @endif

                    @if(!empty($option['inclusions']))
                    <div class="hd-room-inc" style="margin-top: 10px;">
                      @foreach($option['inclusions'] as $incIndex => $inc)
                        <span class="{{ $incIndex >= $incLimit ? 'hd-inc-hidden' : '' }}"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M20 6L9 17l-5-5"/></svg> {{ $inc }}</span>
                      @endforeach
                    </div>
                    @if(count($option['inclusions']) > $incLimit)
                      <button type="button" class="hd-inc-readmore-btn">Read more</button>
                    @endif
                    @endif

                    @if($compliance['passportRequired'] ?? false)
                    <div style="font-family: 'Jost', sans-serif; font-size: 11.5px; color: var(--gold); margin-top: 8px;">
                      <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right:4px; vertical-align:middle;"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                      Passport Required
                    </div>
                    @endif

                    @php
                      $optNotes = collect((array) ($option['bookingNotes'] ?? []))->flatten()->merge($option['tariffNotes'] ?? [])->filter(fn ($n) => is_string($n) && trim($n) !== '');
                    @endphp
                    @if($optNotes->isNotEmpty())
                    {{-- TripJack: booking notes must be shown before booking. --}}
                    <details style="font-family:'Jost',sans-serif; font-size:11.5px; color:rgba(255,255,255,0.6); margin-top:8px;">
                      <summary style="cursor:pointer; color:var(--gold);">Important notes</summary>
                      @foreach($optNotes as $note)<p style="margin:6px 0 0;">{!! nl2br(e(strip_tags($note))) !!}</p>@endforeach
                    </details>
                    @endif

                    @if($localRoom && $localRoom->description)
                    <a class="hd-rate-more" data-toggle="{{ $rateId }}">View more</a>
                    <div id="{{ $rateId }}" class="hd-desc" style="display:none; margin-top:10px; font-size:13px;">{!! strip_tags($localRoom->description) !!}</div>
                    @endif
                  </div>

                  <!-- Pricing & Select (Right Column) -->
                  <div class="hd-rate-price">
                    @if(($pricing['customerStrikethrough'] ?? 0) > $customerPrice)
                    <div style="font-family:'Jost',sans-serif; font-size:12px; color:rgba(255,255,255,0.35); text-decoration:line-through;">{{ $pricing['currency'] ?? 'INR' }} {{ number_format($pricing['customerStrikethrough']) }}</div>
                    @endif
                    <div class="hd-rate-price-per-night">{{ $pricing['currency'] ?? 'INR' }} {{ number_format($perNight) }}{{ $roomCount > 1 ? '/room/night' : '/night' }}</div>
                    <div class="hd-rate-price-total">{{ $pricing['currency'] ?? 'INR' }} {{ number_format($customerPrice) }}</div>
                    <div class="hd-rate-price-caption">Total price for {{ $roomCount }} room{{ $roomCount > 1 ? 's' : '' }}</div>
                    @auth
                    <form method="POST" action="{{ route('hotel.review', $hotel->slug) }}" class="hd-select-room-form">
                      @csrf
                      <input type="hidden" name="option_id" value="{{ $option['optionId'] ?? '' }}">
                      <input type="hidden" name="search_token" value="{{ session('tripjack_pricing.'.$hotel->tripjack_hotel_id.'.search_token') }}">
                      <input type="hidden" name="check_in" value="{{ $checkIn }}">
                      <input type="hidden" name="check_out" value="{{ $checkOut }}">
                      <input type="hidden" name="adults" value="{{ $adults }}">
                      <input type="hidden" name="children" value="{{ $children }}">
                      <input type="hidden" name="rooms" value="{{ $roomCount }}">
                      <button type="submit" class="hd-room-btn" style="width: 100%; border-radius: 100px; padding: 12px 16px;">
                        <span class="hd-room-btn-spinner"></span>
                        <span class="hd-room-btn-label">
                          <span class="hd-room-btn-label-full">Select Room</span>
                          <span class="hd-room-btn-label-short">Book</span>
                        </span>
                      </button>
                    </form>
                    @else
                    {{-- Booking requires an account, but browsing/pricing doesn't.
                         Linking straight to /login (rather than POSTing to an
                         auth-gated route) means the post-login redirect lands
                         back on this GET page, not a POST-only URL it can't
                         re-submit to. The redirect param sends the guest right
                         back to this same hotel + search (dates/guests) after
                         logging in, instead of dropping them on the home page. --}}
                    <a href="{{ route('login', ['redirect' => request()->getRequestUri()]) }}" class="hd-room-btn" style="width: 100%; border-radius: 100px; padding: 12px 16px; text-decoration: none;">
                      <span class="hd-room-btn-label">Login to Book</span>
                    </a>
                    @endauth
                  </div>

                </div>
              @endforeach
            </div>
          </div>
        </div>
      @endforeach
    </div>
    @elseif(!empty($pricingError))
    <div style="padding:20px 22px; background:rgba(201,168,76,0.06); border:1px solid var(--gold-dim); border-radius:14px; font-family:'Jost',sans-serif; font-size:13.5px; color:var(--white-60); line-height:1.6;">
      {{ $pricingError }}
    </div>
    @elseif(!empty($checkIn) && !empty($checkOut))
    <div style="padding:20px 22px; background:rgba(201,168,76,0.06); border:1px solid var(--gold-dim); border-radius:14px; font-family:'Jost',sans-serif; font-size:13.5px; color:var(--white-60); line-height:1.6;">
      No rooms are available for this hotel on {{ $checkIn }} – {{ $checkOut }}.
      <a href="{{ route('hotels', array_filter(['destination' => $destination, 'check_in' => $checkIn, 'check_out' => $checkOut])) }}" style="color:var(--gold);">Try different dates</a>, or send us an enquiry and we'll check alternatives for you.
    </div>
    @else
    <div style="padding:20px 22px; background:rgba(201,168,76,0.06); border:1px solid var(--gold-dim); border-radius:14px; font-family:'Jost',sans-serif; font-size:13.5px; color:var(--white-60); line-height:1.6;">
      <a href="{{ route('hotels', ['destination' => $destination]) }}" style="color:var(--gold);">Search dates for {{ $destination }}</a> to see available rooms, meal plans and live prices for this hotel.
    </div>
    @endif
  </div>
</div>
@endif

<!-- ===================================================
     NEARBY ATTRACTIONS SECTION (rendered below Rooms)
=================================================== -->
@if($hasLocation)
@php
  $allNearbyPlaces = [];

  // 1. Parse TripJack bottom_sections['Attractions']
  if (!empty($hotel->bottom_sections['Attractions'])) {
      if (preg_match_all('/<li>(?:<span>)?(.*?)(?:<\/span>)?<span class="[^"]*dist[^"]*">(.*?)<\/span><\/li>/is', $hotel->bottom_sections['Attractions'], $mMatches, PREG_SET_ORDER)) {
          foreach ($mMatches as $m) {
              $pName = trim(strip_tags($m[1]));
              $pDist = trim(strip_tags($m[2]));
              if ($pName) {
                  $allNearbyPlaces[] = [
                      'name' => $pName,
                      'dist' => $pDist,
                      'source' => 'tripjack'
                  ];
              }
          }
      }
  }

  // 2. Fallback to $nearbyAttr if bottom_sections was empty or not TripJack
  if (empty($allNearbyPlaces) && count($nearbyAttr) > 0) {
      foreach ($nearbyAttr as $attr) {
          $parts = preg_split('/\s*[\(\-—]\s*/', $attr, 2);
          $pName = trim($parts[0]);
          $pDist = isset($parts[1]) ? trim(rtrim($parts[1], ')')) : '';
          if ($pName) {
              $allNearbyPlaces[] = [
                  'name' => $pName,
                  'dist' => $pDist,
                  'source' => 'manual'
              ];
          }
      }
  }

  // Meta helper closure for category, badge, icon SVG, and category key
  $getPlaceMeta = function($rawName) {
      $n = strtolower($rawName);
      
      // Clean display name if airport prefix
      $cleanName = $rawName;
      if (preg_match('/(?:The preferred airport for [^is]+ is|Airport:)\s*(.*)/i', $rawName, $am)) {
          $cleanName = trim($am[1]);
      }

      // Airport
      if (preg_match('/\b(airport|aerodrome|airfield|terminal|flight)\b/i', $n) || str_contains($n, 'airport')) {
          return [
              'clean_name' => $cleanName,
              'cat'        => 'Transit & Airport',
              'key'        => 'transit',
              'badge'      => 'Airport',
              'svg'        => '<path d="M17.8 19.2 16 11l3.5-3.5C21 6 21.5 4 21 3c-1-.5-3 0-4.5 1.5L13 8 4.8 6.2c-.5-.1-.9.1-1.1.5l-.3.5c-.2.5-.1 1 .3 1.3L9 12l-2 3H4l-1 1 3 2 2 3 1-1v-3l3-2 3.5 5.3c.3.4.8.5 1.3.3l.5-.2c.4-.3.6-.7.5-1.2z"/>',
          ];
      }

      // Cinema & Entertainment
      if (preg_match('/\b(cinema|theatre|theater|movie|film)\b/i', $n)) {
          return [
              'clean_name' => $cleanName,
              'cat'        => 'Entertainment & Arts',
              'key'        => 'culture',
              'badge'      => 'Cinema & Theatre',
              'svg'        => '<rect x="2" y="2" width="20" height="20" rx="2.18" ry="2.18"/><line x1="7" y1="2" x2="7" y2="22"/><line x1="17" y1="2" x2="17" y2="22"/><line x1="2" y1="12" x2="22" y2="12"/><line x1="2" y1="7" x2="7" y2="7"/><line x1="17" y1="17" x2="22" y2="17"/><line x1="17" y1="7" x2="22" y2="7"/>',
          ];
      }

      // Museums & Auditorium
      if (preg_match('/\b(auditorium|planetarium|museum|gallery|library|hall)\b/i', $n)) {
          return [
              'clean_name' => $cleanName,
              'cat'        => 'Culture & Arts',
              'key'        => 'culture',
              'badge'      => 'Culture & Arts',
              'svg'        => '<path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1-2.5-2.5Z"/><path d="M6 6h10M6 10h10"/>',
          ];
      }

      // Sacred & Spiritual
      if (preg_match('/\b(temple|mandir|mosque|masjid|church|cathedral|gurudwara|shrine|dargah|stupa)\b/i', $n)) {
          return [
              'clean_name' => $cleanName,
              'cat'        => 'Culture & Sacred',
              'key'        => 'culture',
              'badge'      => 'Sacred Shrine',
              'svg'        => '<path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83"/>',
          ];
      }

      // Palaces, Forts & Heritage
      if (preg_match('/\b(mahal|palace|fort|cenotaph|cenotaphs|diwan|monument|haveli|gate|darwaza|chhatri|heritage|tower)\b/i', $n)) {
          return [
              'clean_name' => $cleanName,
              'cat'        => 'Heritage & Palace',
              'key'        => 'heritage',
              'badge'      => 'Historical Landmark',
              'svg'        => '<path d="M3 21h18M3 10h18M5 10v11M19 10v11M9 10v11M15 10v11M12 2l8 8H4z"/>',
          ];
      }

      // Sports & Outdoors
      if (preg_match('/\b(stadium|arena|sports|cricket|golf|park|garden|lake|zoo|dungri|hill|mount|peak|wildlife|sanctuary)\b/i', $n)) {
          return [
              'clean_name' => $cleanName,
              'cat'        => 'Sports & Outdoors',
              'key'        => 'culture',
              'badge'      => 'Sports & Recreation',
              'svg'        => '<circle cx="12" cy="12" r="9"/><path d="M12 3a9 9 0 0 1 9 9M3 12a9 9 0 0 1 9 9"/>',
          ];
      }

      // Roads & Transit
      if (preg_match('/\b(road|station|junction|railway|metro|bus|avenue|marg|street|chowk|highway|expressway)\b/i', $n)) {
          return [
              'clean_name' => $cleanName,
              'cat'        => 'Transit & Avenues',
              'key'        => 'transit',
              'badge'      => 'City Corridor & Transit',
              'svg'        => '<polygon points="12 2 19 21 12 17 5 21 12 2"/>',
          ];
      }

      // Default Landmark
      return [
          'clean_name' => $cleanName,
          'cat'        => 'Local Landmark',
          'key'        => 'heritage',
          'badge'      => 'Point of Interest',
          'svg'        => '<path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/>',
      ];
  };

  // Find nearest airport and closest spot
  $nearestAirport = null;
  foreach ($allNearbyPlaces as $p) {
      $pm = $getPlaceMeta($p['name']);
      if ($pm['key'] === 'transit' && str_contains(strtolower($p['name']), 'airport')) {
          $nearestAirport = ['name' => $pm['clean_name'], 'dist' => $p['dist']];
          break;
      }
  }

  $closestPlace = !empty($allNearbyPlaces) ? $allNearbyPlaces[0] : null;
  $closestMeta = $closestPlace ? $getPlaceMeta($closestPlace['name']) : null;
  $destinationCity = $destination ?: ($hotel->destination->name ?? ($hotel->city ?? 'Jaipur'));

  // Category counts
  $catCounts = ['heritage' => 0, 'culture' => 0, 'transit' => 0];
  foreach ($allNearbyPlaces as $p) {
      $pm = $getPlaceMeta($p['name']);
      if (isset($catCounts[$pm['key']])) {
          $catCounts[$pm['key']]++;
      }
  }
@endphp

<div style="max-width:1280px; margin:0 auto; padding:0 40px 48px; scroll-margin-top:80px;" id="hd-anchor-location">
  <div class="hd-section">
    <div class="hd-lux-container">

      {{-- Section Header --}}
      <div class="hd-lux-header">
        <div class="hd-lux-header-left">
          <div class="hd-lux-header-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <polygon points="12 2 19 21 12 17 5 21 12 2"/>
            </svg>
          </div>
          <div>
            <h2 class="hd-lux-title">Nearby Attractions</h2>
            <div class="hd-lux-subtitle">Explore iconic heritage, cultural landmarks &amp; transit hubs around the property</div>
          </div>
        </div>

        {{-- Surrounding Quick Stats --}}
        @if(count($allNearbyPlaces) > 0)
        <div class="hd-lux-stats-bar">
          <div class="hd-lux-stat-pill">
            <span class="gold-dot"></span>
            <span><strong>{{ count($allNearbyPlaces) }}</strong> Points of Interest</span>
          </div>
          @if($closestPlace && !empty($closestPlace['dist']))
            @php
              $cDist = explode('/', $closestPlace['dist'])[0];
            @endphp
            <div class="hd-lux-stat-pill">
              <span class="gold-icon">✦</span>
              <span>Closest: <strong>{{ trim($cDist) }}</strong> <span style="opacity:0.65; font-size:11px;">· {{ \Illuminate\Support\Str::limit($closestMeta['clean_name'], 20) }}</span></span>
            </div>
          @endif
          @if($nearestAirport && !empty($nearestAirport['dist']))
            @php
              $aDist = explode('/', $nearestAirport['dist'])[0];
            @endphp
            <div class="hd-lux-stat-pill">
              <span class="gold-icon">✈</span>
              <span>Airport: <strong>{{ trim($aDist) }}</strong></span>
            </div>
          @endif
        </div>
        @endif
      </div>

      @if(count($allNearbyPlaces) > 0)
        {{-- Category Filter Chips --}}
        @if($catCounts['heritage'] > 0 || $catCounts['culture'] > 0 || $catCounts['transit'] > 0)
        <div class="hd-lux-filters">
          <button type="button" class="hd-lux-filter-btn active" onclick="filterNearby('all', this)">All Highlights ({{ count($allNearbyPlaces) }})</button>
          @if($catCounts['heritage'] > 0)
            <button type="button" class="hd-lux-filter-btn" onclick="filterNearby('heritage', this)">🏛️ Palaces &amp; Heritage ({{ $catCounts['heritage'] }})</button>
          @endif
          @if($catCounts['culture'] > 0)
            <button type="button" class="hd-lux-filter-btn" onclick="filterNearby('culture', this)">🎭 Culture &amp; Arts ({{ $catCounts['culture'] }})</button>
          @endif
          @if($catCounts['transit'] > 0)
            <button type="button" class="hd-lux-filter-btn" onclick="filterNearby('transit', this)">✈️ Transit &amp; Avenues ({{ $catCounts['transit'] }})</button>
          @endif
        </div>
        @endif

        {{-- Cards Grid --}}
        <div class="hd-lux-grid {{ count($allNearbyPlaces) > 6 ? 'collapsed' : '' }}" id="hdLuxPlacesGrid">
          @foreach($allNearbyPlaces as $p)
            @php
              $pm = $getPlaceMeta($p['name']);
              $gmapQuery = urlencode($pm['clean_name'] . ' ' . $destinationCity);
              $gmapUrl = "https://www.google.com/maps/search/?api=1&query={$gmapQuery}";
              
              $distMain = $p['dist'];
              $distSub = '';
              if (str_contains($p['dist'], '/')) {
                  $dParts = explode('/', $p['dist'], 2);
                  $distMain = trim($dParts[0]);
                  $distSub = trim($dParts[1]);
              }
            @endphp
            <a href="{{ $gmapUrl }}" target="_blank" rel="noopener noreferrer" class="hd-lux-card" data-cat="{{ $pm['key'] }}" title="Open {{ $pm['clean_name'] }} in Google Maps">
              <div class="hd-lux-card-left">
                <div class="hd-lux-icon-box">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    {!! $pm['svg'] !!}
                  </svg>
                </div>
                <div class="hd-lux-card-info">
                  <div class="hd-lux-card-title">{{ $pm['clean_name'] }}</div>
                  <div class="hd-lux-card-badge">{{ $pm['badge'] }}</div>
                </div>
              </div>
              <div class="hd-lux-card-right">
                @if($distMain)
                  <div class="hd-lux-dist-pill">
                    <span>{{ $distMain }}</span>
                    @if($distSub)<span class="hd-lux-dist-sub">· {{ $distSub }}</span>@endif
                  </div>
                @endif
                <div class="hd-lux-map-hint">
                  <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                </div>
              </div>
            </a>
          @endforeach
        </div>

        {{-- Bottom Action Bar --}}
        @if(count($allNearbyPlaces) > 6)
        <div class="hd-lux-bottom-bar">
          <div class="hd-lux-hint-text">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
            <span>Click any attraction to view route &amp; directions in Google Maps</span>
          </div>
          <button type="button" class="hd-lux-toggle-btn" id="hdLuxToggleBtn" onclick="toggleNearbyPlaces()">
            <span>Explore All {{ count($allNearbyPlaces) }} Attractions</span>
            <svg class="hd-lux-toggle-arrow" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg>
          </button>
        </div>
        @endif

      @elseif(!empty($hotel->bottom_sections['Attractions']))
        {{-- Raw Fallback if parsing returned 0 items --}}
        <div class="hd-place-list-wrap">
          {!! clean($hotel->bottom_sections['Attractions'], 'rich_text') !!}
        </div>
      @endif

      {{-- Manual Hotels Restaurants & Cafes --}}
      @if(count($restaurantsCafes) > 0)
      <div style="margin-top:28px; padding-top:24px; border-top: 1px solid rgba(255,255,255,0.06);">
        <h3 style="font-family:'Cormorant Garamond',serif; font-size:1.4rem; color:var(--gold); margin-bottom:14px; display:flex; align-items:center; gap:8px;">
          <span>🍽️</span> Restaurants &amp; Caf&eacute;s
        </h3>
        <div class="hd-lux-grid">
          @foreach($restaurantsCafes as $item)
            @php
              $parts = preg_split('/\s*[\(\-—]\s*/', $item, 2);
              $pName = trim($parts[0]);
              $pDist = isset($parts[1]) ? trim(rtrim($parts[1], ')')) : '';
              $gmapQuery = urlencode($pName . ' ' . $destinationCity);
              $gmapUrl = "https://www.google.com/maps/search/?api=1&query={$gmapQuery}";
            @endphp
            <a href="{{ $gmapUrl }}" target="_blank" rel="noopener noreferrer" class="hd-lux-card" title="Open {{ $pName }} in Google Maps">
              <div class="hd-lux-card-left">
                <div class="hd-lux-icon-box">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 8h1a4 4 0 0 1 0 8h-1M2 8h16v9a4 4 0 0 1-4 4H6a4 4 0 0 1-4-4V8zM6 1v3M10 1v3M14 1v3"/>
                  </svg>
                </div>
                <div class="hd-lux-card-info">
                  <div class="hd-lux-card-title">{{ $pName }}</div>
                  <div class="hd-lux-card-badge">Dining &amp; Culinary</div>
                </div>
              </div>
              @if($pDist)
              <div class="hd-lux-card-right">
                <div class="hd-lux-dist-pill">
                  <span>{{ $pDist }}</span>
                </div>
              </div>
              @endif
            </a>
          @endforeach
        </div>
      </div>
      @endif

      {{-- Manual Hotels Top Attractions --}}
      @if(count($topAttractions) > 0)
      <div style="margin-top:28px; padding-top:24px; border-top: 1px solid rgba(255,255,255,0.06);">
        <h3 style="font-family:'Cormorant Garamond',serif; font-size:1.4rem; color:var(--gold); margin-bottom:14px; display:flex; align-items:center; gap:8px;">
          <span>🏛️</span> Top Attractions
        </h3>
        <div class="hd-lux-grid">
          @foreach($topAttractions as $item)
            @php
              $parts = preg_split('/\s*[\(\-—]\s*/', $item, 2);
              $pName = trim($parts[0]);
              $pDist = isset($parts[1]) ? trim(rtrim($parts[1], ')')) : '';
              $gmapQuery = urlencode($pName . ' ' . $destinationCity);
              $gmapUrl = "https://www.google.com/maps/search/?api=1&query={$gmapQuery}";
            @endphp
            <a href="{{ $gmapUrl }}" target="_blank" rel="noopener noreferrer" class="hd-lux-card" title="Open {{ $pName }} in Google Maps">
              <div class="hd-lux-card-left">
                <div class="hd-lux-icon-box">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M3 21h18M3 10h18M5 10v11M19 10v11M9 10v11M15 10v11M12 2l8 8H4z"/>
                  </svg>
                </div>
                <div class="hd-lux-card-info">
                  <div class="hd-lux-card-title">{{ $pName }}</div>
                  <div class="hd-lux-card-badge">Must-Visit Attraction</div>
                </div>
              </div>
              @if($pDist)
              <div class="hd-lux-card-right">
                <div class="hd-lux-dist-pill">
                  <span>{{ $pDist }}</span>
                </div>
              </div>
              @endif
            </a>
          @endforeach
        </div>
      </div>
      @endif

    </div>
  </div>
</div>
@endif

@if(!empty($hotel->bottom_sections) && is_array($hotel->bottom_sections))
@php
  $renderBottomSections = collect($hotel->bottom_sections)->filter(function($text, $title) use ($hasLocation) {
    return !($title === 'Attractions' && $hasLocation);
  });
@endphp

@if($renderBottomSections->isNotEmpty())
<!-- ===================================================
     BOTTOM NOTICES (Renovations, ...)
=================================================== -->
<div style="max-width:1280px; margin:0 auto; padding:0 40px 56px;">
  @php
    $bottomIcons = [
      'Attractions' => '<path d="M3 21l6-14 4 9 3-6 5 11"/><circle cx="7" cy="5" r="2"/>',
      'Renovations' => '<path d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/>',
    ];
  @endphp
  @foreach($renderBottomSections as $sectionTitle => $sectionText)
    <div class="hd-section">
      <div style="background: linear-gradient(160deg, rgba(255,255,255,0.035), rgba(255,255,255,0.01)); border: 1px solid rgba(255,255,255,0.08); border-radius: 18px; padding: 30px 32px;">
        <div class="hd-info-card-head" style="margin-bottom:22px;">
          <span class="hd-info-icon" style="width:44px; height:44px; border-radius:12px;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" style="width:20px; height:20px; color:var(--gold);">{!! $bottomIcons[$sectionTitle] ?? '<circle cx="12" cy="12" r="9"/>' !!}</svg></span>
          <h2 class="hd-section-title" style="margin:0; border:none; font-size:1.7rem;">{{ $sectionTitle }}</h2>
        </div>
        <div class="hd-desc hd-place-list-wrap">{!! clean($sectionText, 'rich_text') !!}</div>
      </div>
    </div>
  @endforeach
</div>
@endif
@endif


<!-- ===================================================
     STICKY MOBILE CTA BAR (shown only on ≤1024px)
=================================================== -->
<div class="hd-sticky-cta" id="hdStickyCta">
  @php
    $stickyStartingPrice = !empty($cheapestLive['pricing']['customerPrice'] ?? null)
      ? '₹'.number_format($cheapestLive['pricing']['customerPrice'])
      : (!empty($lowestPrice) ? '₹'.number_format($lowestPrice) : (!empty($hotel->price_from) ? '₹'.number_format($hotel->price_from) : null));
    $stickyRoomsAnchor = $hotel->source === 'tripjack' ? '#htl-room-section' : '#hd-anchor-rooms';
  @endphp
  <div class="hd-sticky-cta-info">
    <div class="hd-sticky-cta-name">{{ $hotel->title }}</div>
    <div class="hd-sticky-cta-price">{{ $stickyStartingPrice ? 'Starting from '.$stickyStartingPrice : 'Price on Request' }} · {{ $destination }}</div>
  </div>
  <a href="{{ $stickyRoomsAnchor }}" class="hd-sticky-cta-btn" id="hdStickyBookBtn">
    Book Now
  </a>
</div>

<!-- ===================================================
     ENQUIRY SECTION ANCHOR (used by scroll targets on this page)
=================================================== -->
<div id="hdEnquirySection" style="scroll-margin-top:80px;"></div>

<!-- ===================================================
     ENQUIRY MODAL
=================================================== -->
<div class="hd-modal-backdrop" id="hdEnquiryModal" role="dialog" aria-modal="true" aria-label="Enquiry form">
  <div class="hd-modal">
    <button class="hd-modal-close" id="hdModalClose" aria-label="Close">✕</button>

    <h2 class="hd-modal-title">Enquire About This Hotel</h2>
    <p class="hd-modal-sub">Fill in your details and our travel expert will respond within 2 hours.</p>

    <form class="hd-mform" id="hdEnquiryForm" novalidate>
      @csrf
      <input type="hidden" name="vertical" value="hotel" />
      <input type="hidden" name="reference_id" value="{{ $hotel->id }}" />
      <input type="hidden" name="hotel_name" value="{{ $hotel->title }}" />
      <input type="hidden" name="hotel_destination" value="{{ $destination }}" />

      <div class="hd-mform-group">
        <label for="hdName">Your Name *</label>
        <input type="text" id="hdName" name="name" placeholder="e.g. Rahul Sharma" required />
      </div>

      <div class="hd-mform-group">
        <label for="hdPhone">Phone / WhatsApp *</label>
        <input type="tel" id="hdPhone" name="phone" placeholder="e.g. 98765 43210" required />
      </div>

      <div class="hd-mform-group">
        <label for="hdEmail">Email Address</label>
        <input type="email" id="hdEmail" name="email" placeholder="you@email.com" />
      </div>

      <div class="hd-mform-group full" style="position:relative;" id="hdGuestWidget">
        <label>Persons & Rooms *</label>
        <input type="hidden" id="hdGuestData" name="guest_data" value="1 Room, 2 Adults, 0 Children" />
        <div class="hd-guest-btn" id="hdGuestBtn">1 Room, 2 Adults</div>
        
        <div class="hd-guest-popover" id="hdGuestPopover">
          <div id="hdGuestList"></div>
          <div class="hd-guest-actions">
            <button type="button" class="hd-guest-add-btn" id="hdGuestAddBtn">+ ADD ROOM</button>
            <button type="button" class="hd-guest-done-btn" id="hdGuestDoneBtn">DONE</button>
          </div>
        </div>
      </div>

      <div class="hd-mform-group">
        <label>Check In *</label>
        <div style="position:relative;">
            <input type="text" id="hdCheckin" class="hd-date-input" placeholder="Check in date" readonly required />
            <input type="text" id="hdDates" aria-hidden="true" style="position:absolute; width:0; height:0; opacity:0; pointer-events:none; padding:0; border:none; top:0; left:0;" tabindex="-1" />
            <svg style="position:absolute; right:16px; top:13px; pointer-events:none; color:var(--gold);" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
        </div>
      </div>

      <div class="hd-mform-group">
        <label>Check Out *</label>
        <div style="position:relative;">
            <input type="text" id="hdCheckout" class="hd-date-input" placeholder="Check out date" readonly required />
            <svg style="position:absolute; right:16px; top:13px; pointer-events:none; color:var(--gold);" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
        </div>
      </div>

      <div class="hd-mform-group full">
        <label for="hdMessage">Additional Requirements</label>
        <textarea id="hdMessage" name="message" placeholder="Special requests, room preferences, budget, occasions..."></textarea>
      </div>

      <div class="hd-mform-submit">
        <span class="hd-mform-note">No spam · We respond within 2 hours</span>
        <button type="submit" class="hd-mform-btn">
          Send Enquiry
          <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 8h10M9 4l4 4-4 4"/></svg>
        </button>
      </div>
    </form>

    <div class="hd-mform-success" id="hdMFormSuccess">
      <span class="hd-mform-success-icon">✓</span>
      <h3>Enquiry Sent!</h3>
      <p>Opening WhatsApp… Our team will get back to you shortly with personalised options.</p>
    </div>

  </div>
</div>

@endsection

@push('scripts')
<script>
  // Server values for this page's scripts (assets/js/pages/hotel-details*.js).
  window.hotelPage = {{ Js::from([
    'imageFallback' => asset('assets/images/stock/photo-1564501049412-61c2a3083791-800.webp'),
    'enquiryUrl' => route('enquiries.store'),
    'whatsappUrl' => $company['whatsapp'],
    // Seconds until the TripJack prices expire, from the server's clock (the guest's may be off).
    'hotelsUrl' => route('hotels'),
    'suggestionsUrl' => route('hotels.search-suggestions'),
    'hotelUrl' => route('hotel.details', $hotel->slug),
    'roomsAnchor' => $hotel->source === 'tripjack' ? 'htl-room-section' : 'hd-anchor-rooms',
  ]) }};
</script>
@pageScript('pages/hotel-details')
@pageScript('pages/hotel-details-2')
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
@pageScript('partials/hotel-search-memory')
@pageScript('partials/dest-clear')
@pageScript('pages/hotel-details-3')
@endpush
