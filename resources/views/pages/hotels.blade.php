@extends('layouts.frontend')

@section('meta_title', 'Luxury Hotels in India & Abroad | TYT Luxe')
@if(request()->query())
@section('meta_robots', 'noindex, follow')
@endif
@section('meta_description', 'Book handpicked luxury hotels in India and abroad with Take Your Trip (TYT Luxe): beach resorts, honeymoon stays and city hotels at live prices.')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com" />
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,400;1,600&family=Jost:wght@300;400;500;600&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">

@pageStyle('pages/hotels')
<style>
@keyframes htlCardIn {
  from { opacity: 0; transform: translateY(22px); }
  to   { opacity: 1; transform: translateY(0); }
}
</style>

@endpush

@section('content')

<!-- ===================================================
     HERO SLIDER
=================================================== -->
<x-hero-carousel
  :slides="[
    '/assets/images/stock/photo-1542314831-068cd1dbfeeb-1600.webp',
    '/assets/images/stock/photo-1571003123894-1f0594d2b5d9-1600.webp',
    '/assets/images/stock/photo-1564501049412-61c2a3083791-1600.webp',
    '/assets/images/stock/photo-1549294413-26f195200c16-1600.webp',
    '/assets/images/stock/photo-1520250497591-112f2f40a3f4-1600.webp'
  ]"
  eyebrow="Curated Collection"
  title="Handpicked Hotels &amp;<br><em>Luxury Stays</em>"
  subtitle="From Himalayan retreats to beachside escapes — every property personally vetted for comfort, luxury &amp; value."
/>

<!-- ===================================================
     TRUST BAR
=================================================== -->
<div class="htl-trust">
  <div class="htl-trust-inner">
    <div class="htl-trust-item"><span class="ti">★</span> Zero Hidden Fees</div>
    <div class="htl-trust-item"><span class="ti">★</span> Best Rate Guarantee</div>
    <div class="htl-trust-item"><span class="ti">★</span> 24/7 Support</div>
    <div class="htl-trust-item"><span class="ti">★</span> Flexible Changes</div>
    <div class="htl-trust-item"><span class="ti">★</span> Expert Curation</div>
  </div>
</div>

<!-- ===================================================
     HOTEL GRID
=================================================== -->
<section class="htl-section" id="hotels">
  <div class="htl-section-inner">
    <div class="htl-section-header">
      <p class="htl-eyebrow">Our Collection</p>
      <h2 class="htl-title">Find Your Perfect <em>Stay</em></h2>
      <p class="htl-desc">Every hotel in our collection is handpicked for its exceptional service, location and experience.</p>
    </div>
    <div class="htl-divider"><span>✦</span></div>

    <!-- Search -->
    <form class="htl-searchbar" role="search" method="GET" action="{{ route('hotels') }}#htlResults" id="htlSearchForm">
      <div class="htl-searchbar-row">

        <div class="htl-sb-field htl-sb-dest" id="htlDestField">
          <label class="htl-sb-label" for="htlDestinationSearch">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
            Destination
          </label>
          <div class="htl-dest-input-wrap">
            <input type="text" id="htlDestinationSearch" name="destination" placeholder="Where are you going?" autocomplete="off" value="{{ $destinationQuery ?? '' }}" required>
            <input type="hidden" id="htlDestinationSlug" name="dest" value="{{ request('dest', $searchDestination->slug ?? '') }}">
            <button type="button" class="htl-dest-clear" aria-label="Clear destination" hidden><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
            <svg class="htl-dest-chevron" width="10" height="10" viewBox="0 0 12 12"><path fill="currentColor" d="M6 8L1 3h10z"/></svg>
          </div>
          <div class="htl-dest-popover" id="htlDestPopover" onclick="event.stopPropagation()">
            {{-- Filled from this device's last searches (hotel-search-memory.js), only while the box is empty. --}}
            <div class="htl-dest-group-label" id="htlDestRecentLabel" hidden>Recent searches</div>
            <div class="htl-dest-list" id="htlDestRecentList"></div>
            <div class="htl-dest-group-label" id="htlDestGroupLabel" data-popular="Popular destinations" data-matches="Destinations">Popular destinations</div>
            {{-- The most popular few; typing searches every city on the server (hotels.js). --}}
            <div class="htl-dest-list" id="htlDestList">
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
            <div class="htl-dest-group-label" id="htlDestPropGroupLabel" hidden>Hotels</div>
            <div class="htl-dest-list" id="htlDestPropertyList"></div>
            <div class="htl-dest-no-results" id="htlDestNoResults" style="display:none;">
              No destinations found
            </div>
            @include('partials.dest-request', ['input' => 'htlDestinationSearch'])
          </div>
        </div>

        <div class="htl-sb-field" id="htlCheckInField">
          <label class="htl-sb-label" for="htlCheckIn">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
            Check-in
          </label>
          <input type="text" id="htlCheckIn" readonly placeholder="Select date" autocomplete="off" required>
        </div>

        <div class="htl-sb-field" id="htlCheckOutField" style="position:relative;">
          <span class="htl-sb-nights-badge" id="htlNightsBadge" hidden></span>
          <label class="htl-sb-label" for="htlCheckOut">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
            Check-out
          </label>
          <input type="text" id="htlCheckOut" readonly placeholder="Select date" autocomplete="off" required>
        </div>

        <input type="hidden" id="htlCheckInIso" name="check_in" value="{{ $checkIn ?? '' }}">
        <input type="hidden" id="htlCheckOutIso" name="check_out" value="{{ $checkOut ?? '' }}">
        <input type="text" id="htlDateRangePicker" aria-hidden="true" style="position:absolute; width:0; height:0; opacity:0; pointer-events:none;" tabindex="-1">

        <div class="htl-sb-field" id="htlGuestField">
          <label class="htl-sb-label">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            Rooms &amp; Guests
            <svg width="10" height="10" viewBox="0 0 12 12" style="margin-left:2px;"><path fill="currentColor" d="M6 8L1 3h10z"/></svg>
          </label>
          <span id="htlGuestSummary">{{ $roomCount ?? 1 }} Room, {{ $adults ?? 2 }} Adult{{ ($adults ?? 2) > 1 ? 's' : '' }}</span>

          <input type="hidden" id="htlAdults" name="adults" value="{{ $adults ?? 2 }}">
          <input type="hidden" id="htlChildren" name="children" value="{{ $children ?? 0 }}">
          <input type="hidden" id="htlRooms" name="rooms" value="{{ $roomCount ?? 1 }}">
          <input type="hidden" id="htlChildAges" name="child_ages" value="{{ implode(',', $childAges ?? []) }}">
          <input type="hidden" id="htlRoomConfig" name="room_config" value="{{ $roomConfig ?? '' }}">

          <div class="htl-guest-popover" id="htlGuestPopover" onclick="event.stopPropagation()">
            <div id="htlRoomBlocks"></div>
            <div class="htl-guest-actions">
              <button type="button" class="htl-guest-add-btn" id="htlAddRoomBtn">+ Add Room</button>
              <button type="button" class="htl-guest-apply-btn" id="htlGuestApplyBtn">Apply</button>
            </div>
          </div>
        </div>

        <button type="submit" class="htl-sb-submit">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
          Search
        </button>
      </div>

      <div class="htl-more-options">
        <span class="htl-mo-label">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="4" y1="21" x2="4" y2="14"></line><line x1="4" y1="10" x2="4" y2="3"></line><line x1="12" y1="21" x2="12" y2="12"></line><line x1="12" y1="8" x2="12" y2="3"></line><line x1="20" y1="21" x2="20" y2="16"></line><line x1="20" y1="12" x2="20" y2="3"></line><line x1="1" y1="14" x2="7" y2="14"></line><line x1="9" y1="8" x2="15" y2="8"></line><line x1="17" y1="16" x2="23" y2="16"></line></svg>
          More Options:
        </span>

        @if(empty($hasSearched))
        <div class="htl-mo-dropdown-wrap" id="htlRatingDropdownWrap">
          <button type="button" class="htl-mo-pill" id="htlRatingTrigger" aria-haspopup="listbox" aria-expanded="false" title="Filter by Minimum Star Rating">
            <span class="htl-mo-pill-tag">
              <svg viewBox="0 0 24 24" fill="currentColor"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
              Rating:
            </span>
            <span class="htl-mo-current-val" id="htlRatingCurrentVal">
              @if(($minRating ?? 0) == 0)
                Any
              @else
                {{ $minRating }} Stars
              @endif
            </span>
            <svg class="htl-mo-chevron" viewBox="0 0 12 12"><path fill="currentColor" d="M6 8L1 3h10z"/></svg>
          </button>

          <input type="hidden" name="min_rating" id="htlMinRatingInput" value="{{ $minRating ?? 0 }}">

          <div class="htl-mo-dropdown" id="htlRatingDropdown" role="listbox">
            <div class="htl-mo-opt {{ ($minRating ?? 0) == 0 ? 'selected' : '' }}" data-value="0" role="option">
              <span>Any Rating</span>
              <svg class="htl-mo-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
            </div>
            @for($r = 3; $r <= 5; $r++)
              <div class="htl-mo-opt {{ ($minRating ?? 0) == $r ? 'selected' : '' }}" data-value="{{ $r }}" role="option">
                <span>{{ $r }} Stars</span>
                <svg class="htl-mo-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              </div>
            @endfor
          </div>
        </div>
        @else
        <!-- Hidden input to preserve min_rating when doing a new search from the results page -->
        <input type="hidden" name="min_rating" id="hiddenMinRating" value="{{ $minRating ?? 0 }}">
        @endif

        @if(!empty($category))
        <input type="hidden" name="category" value="{{ $category }}">
        @endif
        @include('partials.hotel-country-pill', ['pillId' => 'htlNationality', 'name' => 'nationality', 'label' => 'Nationality', 'value' => $nationality ?? '106'])
        @include('partials.hotel-country-pill', ['pillId' => 'htlResidence', 'name' => 'residence', 'label' => 'Country of Residence', 'value' => $residence ?? '106'])
      </div>
    </form>

    @if(!empty($searchError))
    <div style="max-width:720px; margin:0 auto 28px; padding:14px 20px; border-radius:12px; background:rgba(201,168,76,0.08); border:1px solid var(--gold-dim); color:var(--white-60); font-family:'Jost',sans-serif; font-size:13px; text-align:center;">
      {{ $searchError }}
    </div>
    @endif

    <!-- Hotel offers: right under the search, until the guest has searched -->
    @if(empty($hasSearched))
      <div class="tyo-inline">
        @include('partials.offers-strip', ['category' => 'hotels', 'title' => 'Hotel <em>Offers</em>'])
      </div>
    @endif

    <!-- Hotel Grid or Results Layout -->
    @if(!empty($hasSearched))
    {{-- Always visible, above any (possibly collapsed-on-mobile) filters —
         the guest should immediately know how many hotels matched and
         where, without having to scroll past a filter panel first. --}}
    @php
      $hotelTotal = $hotelsPage ? $hotelsPage->total() : $hotels->count();
      $resultsPlace = $searchDestination->name ?? ($destinationQuery !== '' ? $destinationQuery : null);
      if (!empty($categoryTitle)) {
        $resultsPlace = $resultsPlace ? $categoryTitle.' in '.$resultsPlace : $categoryTitle;
      }
      $sortOptions = ['popular' => 'Most Popular'];
      if (!empty($livePriced)) {
        $sortOptions['price_asc'] = 'Price ( Lowest first )';
        $sortOptions['price_desc'] = 'Price ( Highest first )';
      }
      $sortOptions['stars'] = 'Star rating ( High to Low )';
      $currentSort = array_key_exists($sort ?? 'popular', $sortOptions) ? $sort : 'popular';
    @endphp
    <div class="htl-results-layout">
      <!-- Sidebar Filters -->
      <aside class="htl-sidebar" id="htlSidebar">
        <div class="htl-sidebar-title htl-sidebar-title-desktop">Filters</div>

        {{-- Mobile-only: a horizontal row of quick-filter pills (MakeMyTrip
             pattern) — each opens just its own filter group inline below the
             row, instead of the old single "Filters" button that expanded
             the entire panel at once. Reuses the exact same underlying
             groups/inputs desktop already renders, so there's no duplicated
             filter state to keep in sync — CSS just hides/shows them. --}}
        <div class="htl-filter-pill-row" id="htlFilterPillRow">
          <button type="button" class="htl-filter-pill" data-target="htlFilterGroupStars">
            Star Rating
            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
          </button>
          @if(!empty($livePriced))
          <button type="button" class="htl-filter-pill" data-target="htlFilterGroupPrice">
            Price
            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
          </button>
          <button type="button" class="htl-filter-pill" data-target="htlFilterGroupMeal">
            Meal Plan
            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
          </button>
          @endif
          <button type="button" class="htl-filter-pill" data-target="htlFilterGroupMore">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="4" y1="21" x2="4" y2="14"></line><line x1="4" y1="10" x2="4" y2="3"></line><line x1="12" y1="21" x2="12" y2="12"></line><line x1="12" y1="8" x2="12" y2="3"></line><line x1="20" y1="21" x2="20" y2="16"></line><line x1="20" y1="12" x2="20" y2="3"></line><line x1="1" y1="14" x2="7" y2="14"></line><line x1="9" y1="8" x2="15" y2="8"></line><line x1="17" y1="16" x2="23" y2="16"></line></svg>
            More Filters
            <span class="htl-filter-count-badge" id="htlFilterCountBadge" hidden>0</span>
          </button>
        </div>

        <div class="htl-sidebar-body" id="htlSidebarBody">

        <div class="htl-filter-group" id="htlFilterGroupSearch">
          <div class="htl-filter-title">Search by Name</div>
          <input type="text" id="htlSidebarNameSearch" value="{{ $filters['name'] ?? '' }}" placeholder="E.g. Taj Dubai..." style="width:100%; padding: 12px 14px; background:rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.1); border-radius: 8px; color:#fff; font-family:'Jost', sans-serif; outline:none;" autocomplete="off">
        </div>

        <div class="htl-filter-group" id="htlFilterGroupSelect">
          <div class="htl-filter-list">
            <label class="htl-filter-label">
              <input type="checkbox" id="sidebar_tyt_select" value="1" {{ !empty($filters['tyt_select']) ? 'checked' : '' }}>
              @include('partials.tyt-select-tag')
              <span>only</span>
            </label>
          </div>
        </div>

        <div class="htl-filter-group htl-accordion" id="htlFilterGroupStars">
          <button type="button" class="htl-filter-title htl-accordion-btn" aria-expanded="true">
            Star Rating
            <svg class="htl-accordion-chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
          </button>
          <div class="htl-accordion-body">
          <div class="htl-filter-list" id="htlRatingFilterGroup">
            <label class="htl-filter-label">
              <input type="checkbox" name="sidebar_rating_any" id="sidebarRatingAny" value="0" {{ empty($minRatings ?? []) ? 'checked' : '' }}>
              Any Rating
            </label>
            @foreach([5, 4, 3, 2, 1] as $r)
              @php $rCount = (int) (($starCounts ?? collect())->get($r) ?? 0); @endphp
              @if($r >= 3 || $rCount > 0 || in_array($r, $minRatings ?? []))
              <label class="htl-filter-label">
                <input type="checkbox" name="sidebar_rating" value="{{ $r }}" {{ in_array($r, $minRatings ?? []) ? 'checked' : '' }}>
                {{ $r }} {{ Str::plural('Star', $r) }}
                <span class="htl-filter-count">({{ number_format($rCount) }})</span>
              </label>
              @endif
            @endforeach
          </div>
          </div>
        </div>

        @if(!empty($livePriced))
        <div class="htl-filter-group htl-accordion" id="htlFilterGroupCancel">
          <button type="button" class="htl-filter-title htl-accordion-btn" aria-expanded="true">
            Cancellation Policy
            <svg class="htl-accordion-chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
          </button>
          <div class="htl-accordion-body">
          <div class="htl-filter-list">
            <label class="htl-filter-label">
              <input type="checkbox" id="sidebar_free_cancellation" value="true" {{ !empty($filters['free_cancel']) ? 'checked' : '' }}>
              Free Cancellation Available
            </label>
          </div>
          </div>
        </div>

        <div class="htl-filter-group htl-accordion" id="htlFilterGroupPrice">
          <button type="button" class="htl-filter-title htl-accordion-btn" aria-expanded="true">
            Price Range
            <svg class="htl-accordion-chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
          </button>
          <div class="htl-accordion-body">
          <div class="htl-filter-list">
             @php $maxPrice = ($filters['max_price'] ?? 0) > 0 ? min((int) $filters['max_price'], 250000) : 250000; @endphp
             <!-- Visual Slider -->
             <div style="margin-bottom: 12px; padding:0 2px;">
               <input type="range" id="filterPriceSlider" aria-label="Maximum price per night" min="0" max="250000" step="5000" value="{{ $maxPrice }}" style="width:100%; accent-color:var(--gold); cursor:pointer;">
               <div style="display:flex; justify-content:space-between; font-family:'Jost',sans-serif; font-size:12px; color:var(--white-60); margin-top:6px;">
                 <span>₹0</span>
                 <span id="filterPriceLabel">{{ $maxPrice >= 250000 ? '₹250,000+' : 'Up to ₹'.number_format($maxPrice) }}</span>
               </div>
             </div>
             <!-- Radio buckets (shortcuts) -->
             @foreach([250000 => 'Any Price', 10000 => 'Up to ₹10,000', 25000 => 'Up to ₹25,000', 50000 => 'Up to ₹50,000', 100000 => 'Up to ₹100,000'] as $pv => $pl)
             <label class="htl-filter-label">
              <input type="radio" name="sidebar_price" value="{{ $pv }}" {{ $maxPrice === $pv ? 'checked' : '' }}>
              {{ $pl }}
            </label>
             @endforeach
          </div>
          </div>
        </div>

        <div class="htl-filter-group htl-accordion" id="htlFilterGroupMeal">
          <button type="button" class="htl-filter-title htl-accordion-btn" aria-expanded="true">
            Meal Basis
            <svg class="htl-accordion-chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
          </button>
          <div class="htl-accordion-body">
          <div class="htl-filter-list" id="htlMealFilterGroup">
            @foreach(['room' => 'Room Only', 'breakfast' => 'Breakfast Included', 'half' => 'Half Board', 'full' => 'Full Board'] as $mv => $ml)
            <label class="htl-filter-label">
              <input type="checkbox" name="sidebar_meal" value="{{ $mv }}" {{ in_array($mv, $filters['meals'] ?? []) ? 'checked' : '' }}>
              {{ $ml }}
            </label>
            @endforeach
          </div>
          </div>
        </div>
        @endif

        </div>
      </aside>

      <!-- Main Results -->
      <main class="htl-results-main" id="htlResults">
        <div class="htl-sortbar">
          @if($hotelTotal > 1)
          <div class="htl-sort-wrap" id="htlSortWrap">
            <button type="button" class="htl-sort-trigger" id="htlSortTrigger" aria-haspopup="listbox" aria-expanded="false" aria-controls="htlSortMenu">
              <svg class="htl-sort-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 4v16M3 8l4-4 4 4M17 20V4M13 16l4 4 4-4"/></svg>
              <span class="htl-sort-label">Sort By:</span>
              <strong class="htl-sort-current">{{ $sortOptions[$currentSort] }}</strong>
            </button>
            <ul class="htl-sort-menu" id="htlSortMenu" role="listbox" aria-label="Sort hotels" hidden>
              @foreach($sortOptions as $value => $label)
                <li role="option" aria-selected="{{ $currentSort === $value ? 'true' : 'false' }}">
                  <button type="button" class="htl-sort-option {{ $currentSort === $value ? 'is-active' : '' }}" data-sort="{{ $value }}">{{ $label }}</button>
                </li>
              @endforeach
            </ul>
          </div>
          @endif
          <span class="htl-sortbar-count">
            Showing <strong>{{ number_format($hotelTotal) }}</strong> {{ Str::plural('hotel', $hotelTotal) }}@if($resultsPlace) for <strong>{{ $resultsPlace }}</strong>@endif
          </span>
          @if($hotelTotal > 0)
          {{-- Cards show as a grid by default; "List" is remembered in the
               browser. Set before the cards are drawn so they never jump. --}}
          <script>try{if(localStorage.getItem('tyt.hotelView')==='list')document.documentElement.setAttribute('data-htl-view','list');}catch(e){}</script>
          <div class="htl-view-toggle" role="group" aria-label="Show hotels as">
            <button type="button" class="htl-view-btn" data-view="grid" aria-pressed="true">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>Grid
            </button>
            <button type="button" class="htl-view-btn" data-view="list" aria-pressed="false">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/></svg>List
            </button>
          </div>
          @endif
        </div>

        <div class="htl-grid" id="htlGrid">

      @forelse($hotels as $hotel)
      @php
        $destination  = $hotel->destination?->name ?? 'Unknown';
        $slug         = Str::slug($destination);
        $images       = $hotel->images ?? collect();
        $imageCount   = $images->count();
        $firstImagePath = $imageCount > 0 ? $images->first()->path : null;
        // TripJack photos come as the 1000px "_z" file (1–2.5 MB each); a
        // listing card needs the 500px "_y" one (~10x smaller). The <img>
        // falls back to "_z" if a "_y" file is ever missing.
        $cardSize = fn (?string $url) => $url ? preg_replace('~^(https?://i\.travelapi\.com/.+)_z\.(jpe?g|png|webp)$~i', '$1_y.$2', $url) : $url;
        $firstImage   = $firstImagePath
                          ? $cardSize(Str::startsWith($firstImagePath, ['http://', 'https://']) ? $firstImagePath : Storage::disk('public')->url($firstImagePath))
                          : null;
        // Capped well below $imageCount (which can run into the dozens for a
        // synced TripJack hotel) — this is a listing-card preview slider, not
        // the full gallery on the detail page, and every card on the page
        // pays for however many URLs are embedded here.
        $galleryImages = $images->take(8)->map(
            fn ($img) => $cardSize(Str::startsWith($img->path, ['http://', 'https://']) ? $img->path : Storage::disk('public')->url($img->path))
        )->values();
        $stars        = min((int) $hotel->star_rating, 5);
        $liveOption   = ($liveOptions ?? collect())->get((string) $hotel->tripjack_hotel_id);
        $amenities    = $hotel->amenities ?? collect();
        $amenityNames = $amenities->pluck('name')->take(5)->implode('  ');
        $starLabel    = match(true) {
            $stars === 5 => '5-Star Hotel',
            $stars === 4 => '4-Star Hotel',
            $stars === 3 => '3-Star Hotel',
            $stars === 2 => '2-Star Hotel',
            $stars === 1 => '1-Star Hotel',
            default      => 'Hotel',
        };
      @endphp

@php
        $categoryLabel = match($hotel->category ?? '') {
            'beach_resort'    => '🏖️ Beach Resort',
            'city_luxury'     => '🏙️ City Luxury',
            'honeymoon'       => '💑 Honeymoon',
            'family_friendly' => '👨‍👩‍👧 Family',
            default           => null,
        };
      @endphp
      <a href="{{ route('hotel.details', array_filter([
            'slug' => $hotel->slug,
            'check_in' => $checkIn ?? null,
            'check_out' => $checkOut ?? null,
            'adults' => $adults ?? null,
            'children' => $children ?? null,
            'rooms' => $roomCount ?? null,
            'child_ages' => !empty($childAges) ? implode(',', $childAges) : null,
            'room_config' => $roomConfig ?? null,
            'nationality' => $nationality ?? null,
            'residence' => $residence ?? null,
         ])) }}"
         target="_blank" rel="noopener"
         class="htl-card"
         data-category="{{ $slug }}"
         data-name="{{ Str::slug($hotel->title) }}"
         data-location="{{ $slug }}"
         data-amenities="{{ Str::slug($amenityNames) }}"
         data-rating="{{ $stars }}"
         data-price="{{ $liveOption['customerPrice'] ?? 0 }}"
         data-cancellation="{{ ($liveOption['isRefundable'] ?? false) ? 'true' : 'false' }}"
         data-meal="{{ Str::slug($liveOption['mealBasis'] ?? 'none') }}"
         style="text-decoration: none;">

        <!-- Thumbnail -->
        <div class="htl-list-thumb htl-thumb-gallery" data-images="{{ $galleryImages->toJson() }}">
          @if($firstImage)
            <img class="htl-thumb-gallery-img" src="{{ $firstImage }}" alt="{{ $hotel->title }}, {{ $destination }}" loading="lazy" decoding="async" onerror="if(!this.dataset.big&&/_y\.(jpe?g|png|webp)$/i.test(this.src)){this.dataset.big=1;this.src=this.src.replace(/_y\.(jpe?g|png|webp)$/i,'_z.$1');}" style="width:100%; height:100%; object-fit:cover;" />
            @if($galleryImages->count() > 1)
              <button type="button" class="htl-thumb-gallery-btn htl-thumb-gallery-prev" aria-label="Previous photo" onclick="event.preventDefault(); event.stopPropagation();">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M15 18l-6-6 6-6"/></svg>
              </button>
              <button type="button" class="htl-thumb-gallery-btn htl-thumb-gallery-next" aria-label="Next photo" onclick="event.preventDefault(); event.stopPropagation();">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M9 18l6-6-6-6"/></svg>
              </button>
            @endif
          @else
            <div style="width:100%; height:100%; background:linear-gradient(135deg,#1c1c1c,#252525); display:flex; align-items:center; justify-content:center; flex-direction:column; gap:12px;">
              <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="rgba(201,168,76,0.25)" stroke-width="1.2"><path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
              <span style="font-family:'Jost',sans-serif; font-size:11px; color:rgba(255,255,255,0.2); letter-spacing:0.1em; text-transform:uppercase;">No Photo Yet</span>
            </div>
          @endif

          @if($hotel->is_featured)
            @include('partials.tyt-select-tag', ['class' => 'on-photo'])
          @endif

          {{-- Heart --}}
          <button class="htl-heart js-wishlist-btn"
            type="button"
            aria-label="Save to wishlist"
            data-hotel-id="{{ $hotel->id }}"
            data-hotel-slug="{{ $hotel->slug }}"
            data-hotel-title="{{ $hotel->title }}"
            data-hotel-image="{{ $firstImage ?? '' }}"
            data-hotel-destination="{{ $destination ?? '' }}"
            data-hotel-stars="{{ $stars }}"
            data-hotel-price="{{ !empty($liveOption['customerPrice']) ? '₹'.number_format($liveOption['customerPrice']) : (!empty($hotel->price_from) ? '₹'.number_format($hotel->price_from) : 'Price on Request') }}"
            data-hotel-url="{{ route('hotel.details', $hotel->slug) }}"
            onclick="event.preventDefault(); event.stopPropagation(); tytWishlist.toggleFromButton(this);"
            style="top:12px; right:12px; width:34px; height:34px; background:rgba(0,0,0,0.55); backdrop-filter:blur(6px); padding:0; margin:0; display:inline-flex; align-items:center; justify-content:center;">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:block; transform:translateY(1px);"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
          </button>

          {{-- Image counter bottom center — counts the slider's own (capped)
               photo set, not the hotel's full gallery, so it never shows a
               number higher than what's actually browsable here. --}}
          @if($galleryImages->count() > 0)
          <div class="htl-thumb-gallery-count" style="position:absolute; bottom:12px; left:50%; transform:translateX(-50%); background:rgba(0,0,0,0.65); color:#fff; font-family:'Jost',sans-serif; font-size:11px; font-weight:600; padding:4px 10px; border-radius:12px; z-index:2; backdrop-filter:blur(4px);">
            1 / {{ $galleryImages->count() }}
          </div>
          @endif
        </div>

        <!-- Middle: name, location, rating, meal/cancellation, amenities -->
        <div class="htl-list-mid">
          @if($stars > 0)
          {{-- Grid view shows the star badge above the name; list view keeps it on the right. --}}
          <div class="htl-card-rating-badge htl-grid-badge" aria-hidden="true">{{ $starLabel }}</div>
          @endif
          <div class="htl-list-title-row">
            <div class="htl-list-title" style="font-family:'Cormorant Garamond', serif; font-size:20px; font-weight:600; color:#fff; line-height:1.25;">{{ $hotel->title }}</div>

            <div class="htl-list-location" style="color:var(--white-60); font-family:'Jost',sans-serif; font-size:13.5px; display:flex; align-items:center; gap:5px; margin-top:4px;">
              <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
              {{ $destination }}
              {{-- Searched near an area or landmark: how far this hotel is. --}}
              @if(!empty($searchPlace) && $hotel->lat && $hotel->lng)
                @php $km = \App\Models\HotelArea::km($searchPlace->lat, $searchPlace->lng, (float) $hotel->lat, (float) $hotel->lng); @endphp
                <span class="htl-list-distance">· {{ $km < 1 ? (int) round($km * 1000, -1).' m' : number_format($km, 1).' km' }} from {{ $searchPlace->name }}</span>
              @endif
            </div>
          </div>

          <div style="height:1px; background:rgba(255,255,255,0.08); margin:14px 0;"></div>

          {{-- Meal & cancellation --}}
          <ul class="htl-list-tags" style="list-style:disc; margin-left:16px; padding-left:4px; font-family:'Jost',sans-serif; font-size:12.5px; color:var(--white-60); margin-bottom:10px;">
            @if($liveOption && !empty($liveOption['mealBasis']))
              <li>{{ $liveOption['mealBasis'] }}</li>
            @else
              <li>Room Only</li>
            @endif
            @if($liveOption && isset($liveOption['isRefundable']))
              @if($liveOption['isRefundable'])
                <li style="color:var(--green); font-weight:500;">
                  <span class="htl-cancel-policy-trigger"
                        data-cancellation='@json($liveOption["cancellation"] ?? null)'
                        data-refundable="true"
                        data-room-name="{{ $liveOption['roomName'] ?? 'Room' }}"
                        data-hotel-title="{{ $hotel->title }}"
                        data-checkin="{{ $checkIn ?? '' }}"
                        data-checkout="{{ $checkOut ?? '' }}"
                        data-price="{{ $liveOption['customerPrice'] ?? 0 }}"
                        style="cursor: pointer; display: inline-flex; align-items: center; gap: 4px; text-decoration: underline; text-underline-offset: 3px; text-decoration-color: rgba(74,222,128,0.4);"
                        title="Click to view Cancellation Policy">
                    Free Cancellation Available
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                  </span>
                </li>
              @else
                <li style="color:#f3a3a3;">
                  <span class="htl-cancel-policy-trigger"
                        data-cancellation='@json($liveOption["cancellation"] ?? null)'
                        data-refundable="false"
                        data-room-name="{{ $liveOption['roomName'] ?? 'Room' }}"
                        data-hotel-title="{{ $hotel->title }}"
                        data-checkin="{{ $checkIn ?? '' }}"
                        data-checkout="{{ $checkOut ?? '' }}"
                        data-price="{{ $liveOption['customerPrice'] ?? 0 }}"
                        style="cursor: pointer; display: inline-flex; align-items: center; gap: 4px; text-decoration: underline; text-underline-offset: 3px; text-decoration-color: rgba(243,163,163,0.4);"
                        title="Click to view Cancellation Policy">
                    Non-Refundable
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                  </span>
                </li>
              @endif
            @endif
          </ul>

          {{-- Amenity chips --}}
          @if($amenities->isNotEmpty())
          <div class="htl-list-amenities" data-extra-count="{{ max(0, $amenities->count() - 12) }}">
            @foreach($amenities->take(12) as $am)
              <span class="htl-amenity-chip" style="background:rgba(255,255,255,0.04); border:1px solid rgba(255,255,255,0.09); color:rgba(255,255,255,0.65); font-family:'Jost',sans-serif; font-size:11px; padding:4px 11px; border-radius:100px; white-space:nowrap;">{{ $am->name }}</span>
            @endforeach
            <span class="htl-amenity-more" style="display:none; color:var(--gold); font-family:'Jost',sans-serif; font-size:11px; padding:4px 4px; white-space:nowrap; flex-shrink:0;"></span>
          </div>
          @endif
        </div>

        <!-- Right: star rating label + price -->
        <div class="htl-list-side">
          @if($stars > 0)
          <div class="htl-card-rating-badge" title="{{ $starLabel }}">
            {{ $starLabel }}
          </div>
          @endif

          <div class="htl-list-price-row" style="font-family:'Jost',sans-serif;">
            @if($liveOption && $liveOption['customerPrice'])
              @php
                 // Carbon v3's diffInDays() is signed (unlike v2's always-absolute
                 // default) — calling it in the wrong order silently returned a
                 // negative number here, which max(1, ...) then floored to 1,
                 // making per-night always equal the total regardless of stay length.
                 $nights = max(1, abs(Carbon\Carbon::parse($checkIn ?? now())->diffInDays(Carbon\Carbon::parse($checkOut ?? now()->addDay()))));
                 $pricePerNight = round($liveOption['customerPrice'] / $nights);
              @endphp
              <div class="htl-list-price-text">
                <div style="font-size:12px; color:var(--white-60); margin-bottom:2px;">
                  ₹ {{ number_format($pricePerNight) }} <span style="font-size:10px;">/night</span>
                </div>
                <div style="font-size:22px; font-weight:700; color:#fff; line-height:1.1;">
                  ₹ {{ number_format($liveOption['customerPrice']) }}
                </div>
                <div style="font-size:11px; color:var(--white-60); margin-top:2px;">Total (incl. taxes)</div>
              </div>
              <div class="htl-req-btn" style="margin-top:12px; display:inline-flex;">View Deal</div>
            @else
              <div class="htl-list-price-text">
                <div style="font-size:16px; font-weight:600; color:var(--gold); line-height:1.1;">Price on Request</div>
                <div style="font-size:11px; color:var(--white-60); margin-top:4px;">Contact us for details</div>
              </div>
              <div class="htl-req-btn" style="margin-top:12px; display:inline-flex;">Enquire Now</div>
            @endif
          </div>
        </div>
      </a>

      {{-- Once, after the LAST card: it sits inside the loop, and printed
           after every card it made "load more" insert new hotels before the
           first copy (right under hotel #1), so they never showed at the end. --}}
      @if($loop->last)
      <div id="htlNoFilterResults" style="display:none; grid-column: 1 / -1; text-align: center; padding: 60px 40px; color: var(--white-60);">
        <div style="display:inline-flex; align-items:center; justify-content:center; width:64px; height:64px; border-radius:50%; background:rgba(201,168,76,0.1); color:var(--gold); margin-bottom:20px;">
          <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
        </div>
        <p style="font-family: 'Cormorant Garamond', serif; font-size: 1.8rem; color: #fff; margin-bottom: 12px;">No hotels match these filters</p>
        <p style="font-family: 'Jost', sans-serif; font-size: 14px; font-weight: 300;">Try adjusting or clearing your filters to see more stays.</p>
      </div>
      @endif

      @empty
        @if(empty($hasSearched))
        <div style="grid-column: 1 / -1; text-align: center; padding: 60px 40px; color: var(--white-60);">
          <div style="display:inline-flex; align-items:center; justify-content:center; width:64px; height:64px; border-radius:50%; background:rgba(201,168,76,0.1); color:var(--gold); margin-bottom:20px;">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
          </div>
          <p style="font-family: 'Cormorant Garamond', serif; font-size: 1.8rem; color: #fff; margin-bottom: 12px;">Discover Luxury Stays</p>
          <p style="font-family: 'Jost', sans-serif; font-size: 14px; font-weight: 300;">Enter your destination and dates above to find the perfect hotel for your next trip.</p>
        </div>
        @else
        <div style="grid-column: 1 / -1; text-align: center; padding: 60px 40px; color: var(--white-60);">
          <p style="font-family: 'Cormorant Garamond', serif; font-size: 1.8rem; color: #fff; margin-bottom: 12px;">No hotels found</p>
          <p style="font-family: 'Jost', sans-serif; font-size: 14px; font-weight: 300;">We couldn't find any hotels matching your search criteria. Try adjusting your filters or destination.</p>
        </div>
        @endif
      @endforelse

        </div>

        @if($hotelsPage && $hotelsPage->hasMorePages())
        <div class="htl-load-more" id="htlLoadMore" data-next-url="{{ $hotelsPage->nextPageUrl() }}">
          <span class="htl-load-more-spinner" aria-hidden="true"></span>
          <span class="htl-load-more-text" role="status">Loading more hotels…</span>
        </div>
        @endif
      </main>
    </div>
    @else
    <!-- Empty state wrapper when not searched -->
    <div class="htl-grid" id="htlGrid">
      @if(empty($hasSearched))
      <div style="grid-column: 1 / -1; text-align: center; padding: 60px 40px; color: var(--white-60);">
        <div style="display:inline-flex; align-items:center; justify-content:center; width:64px; height:64px; border-radius:50%; background:rgba(201,168,76,0.1); color:var(--gold); margin-bottom:20px;">
          <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
        </div>
        <p style="font-family: 'Cormorant Garamond', serif; font-size: 1.8rem; color: #fff; margin-bottom: 12px;">Discover Luxury Stays</p>
        <p style="font-family: 'Jost', sans-serif; font-size: 14px; font-weight: 300;">Enter your destination and dates above to find the perfect hotel for your next trip.</p>
      </div>
      @endif
    </div>
    @endif

  </div>
</section>


<!-- ===================================================
     FEATURED BANNER
=================================================== -->
<div class="htl-banner">
  <div class="htl-banner-inner">
    <div class="htl-banner-text">
      <p class="htl-eyebrow">Why Book With Us</p>
      <h2>More Than a Booking —<br><em>A Curated Experience</em></h2>
      <p class="htl-body">We don't just list hotels. We personally vet every property, negotiate the best rates and stay with you from enquiry to check-out. No hidden charges, no last-minute surprises.</p>
      <div class="htl-banner-btns">
        <a href="{{ $company['whatsapp'] }}" class="htl-btn-primary" target="_blank">WhatsApp Us Now</a>
      </div>
    </div>
    <div class="htl-banner-img">
      <img src="/assets/images/stock/photo-1564501049412-61c2a3083791-800.webp" alt="Luxury Hotel Lobby" loading="lazy" />
    </div>
  </div>
</div>

<!-- ===================================================
     WHY BOOK WITH TYT LUXE (same look as the Flights page's features bar)
=================================================== -->
<section class="htl-why" aria-labelledby="htlWhyTitle">
  <div class="htl-why-head">
    <p class="htl-why-eyebrow">Book with confidence</p>
    <h2 id="htlWhyTitle" class="htl-why-title">Why book with <em>TYT Luxe</em></h2>
    <span class="htl-why-line" aria-hidden="true"></span>
  </div>
  <div class="htl-why-row">
    <div class="htl-why-item">
      <span class="htl-why-num" aria-hidden="true">01</span>
      <div><p class="htl-why-name">One Clear Price</p><p class="htl-why-desc">The price you see includes taxes and charges. Nothing extra to pay later.</p></div>
    </div>
    <div class="htl-why-item">
      <span class="htl-why-num" aria-hidden="true">02</span>
      <div><p class="htl-why-name">Safe Payment</p><p class="htl-why-desc">UPI, cards and net banking through Razorpay. Full refund if a booking can't be confirmed.</p></div>
    </div>
    <div class="htl-why-item">
      <span class="htl-why-num" aria-hidden="true">03</span>
      <div><p class="htl-why-name">Confirmed Online</p><p class="htl-why-desc">Your hotel voucher arrives on email and stays in My Trips.</p></div>
    </div>
    <div class="htl-why-item">
      <span class="htl-why-num" aria-hidden="true">04</span>
      <div><p class="htl-why-name">Real People, Real Help</p><p class="htl-why-desc">Call or WhatsApp us, Mon–Sat, <span style="white-space:nowrap">10 AM – 7 PM</span>.</p></div>
    </div>
  </div>
</section>

{{-- Loading screen shown the moment Search is clicked (hotels.js clones it); the same as the server's searching screen. --}}
<template id="htlSearchingTpl">
@include('partials.hotel-search-skeleton', ['place' => '', 'summary' => ''])
</template>
@endsection

@push('scripts')
<script>
  // Came from the "Searching" screen (hotels-searching): keep the address
  // clean, so a shared or reloaded link is the plain search.
  (function () {
    var url = new URL(window.location.href);
    if (url.searchParams.has('searching')) {
      url.searchParams.delete('searching');
      history.replaceState(history.state, '', url.pathname + url.search + url.hash);
    }
  })();
</script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script>
  // Server values for this page's script (assets/js/pages/hotels.js).
  window.hotelsPage = {{ Js::from([
    'suggestionsUrl' => route('hotels.search-suggestions'),
    'hotelsUrl' => route('hotels'),
    'enquiryUrl' => route('enquiries.store'),
    'csrfToken' => csrf_token(),
    'whatsappUrl' => $company['whatsapp'],
    // A search that really ran, remembered in the guest's "Recent searches".
    'recentSearch' => ($searchActive && empty($searchError) && $destinationQuery !== '') ? $destinationQuery : null,
  ]) }};
</script>
@pageScript('partials/hotel-search-memory')
@pageScript('partials/dest-clear')
@pageScript('pages/hotels')
@endpush
