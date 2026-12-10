@extends('layouts.frontend')

@section('meta_title', 'Travel Journal — Luxury Travel Tips, Guides & Inspiration | TYT Luxe')
@section('meta_description', 'Read TYT Luxe Travel Journal for expert travel guides, destination inspiration, packing tips and insider advice on luxury hotels and cruises. Plan your next trip with confidence.')

@push('styles')
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;600;700&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
@pageStyle('pages/blog')
@endpush

@section('content')

{{-- ── HERO CAROUSEL ────────────────────────────────────────── --}}
<section class="blog-hero" id="blogHeroSlider">
  @if($trendingPosts->isNotEmpty())
    <div class="blog-slider-track">
      @foreach($trendingPosts as $post)
        <div class="blog-hero-slide" style="background-image: url('{{ $post->resolved_cover_image ?: '/assets/images/stock/photo-1476514525535-07fb3b4ae5f1-1600.webp' }}');">
          <div class="blog-hero-inner">
            <span class="blog-hero-badge">✦ {{ $post->is_trending ? 'Trending' : 'Featured Story' }}</span>
            <h1 class="blog-hero-title">{{ $post->title }}</h1>
            <div class="blog-hero-meta">
              @if($post->published_at)
                <span>
                  <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                  {{ $post->published_at->format('M j, Y') }}
                </span>
              @endif
              <span>
                <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                {{ $post->read_time_minutes }} min read
              </span>
              @if($post->category)
                <span>{{ $post->category->name }}</span>
              @endif
            </div>
            <a href="{{ route('blog.details', $post->slug) }}" class="hero-read-btn">
              Read Article
              <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
            </a>
          </div>
        </div>
      @endforeach
    </div>

    <div class="blog-slider-controls">
      @foreach($trendingPosts as $i => $post)
        <button class="blog-dot {{ $i === 0 ? 'active' : '' }}" data-index="{{ $i }}"></button>
      @endforeach
    </div>

  @else
    {{-- Fallback when no trending posts exist --}}
    <div class="hero-placeholder">
      <div class="hero-placeholder-inner">
        <h2>Travel Journal</h2>
        <p>No trending stories yet — add blog posts and mark them as Trending in the admin panel.</p>
      </div>
    </div>
  @endif
</section>

{{-- ── FILTER BAR ─────────────────────────────────── --}}
<nav class="filter-bar">
  <div class="filter-bar-inner">
    <div class="filter-tabs-container">
      <a class="filter-tab {{ !$activeCategory ? 'active' : '' }}" href="{{ route('blog') }}">All Blogs</a>
      @foreach($categories as $cat)
        <a class="filter-tab {{ $activeCategory === $cat->slug ? 'active' : '' }}" href="{{ route('blog', ['category' => $cat->slug]) }}">{{ $cat->name }}</a>
      @endforeach
    </div>
    <div class="filter-search">
      <i class="fa-solid fa-magnifying-glass search-icon"></i>
      <input type="text" placeholder="Search blogs..." id="blogSearchInput">
    </div>
  </div>
</nav>

{{-- ── MAIN CONTENT ────────────────────────────────── --}}
<div class="blog-page-wrap">
  <main>
    <p class="section-label">Latest Stories</p>
    <h2 class="section-title" id="sectionTitle">From Our Travel Journal</h2>

    <div class="blog-grid" id="blogGrid">
      @forelse($posts as $post)
        <a href="{{ route('blog.details', $post->slug) }}" class="blog-card" data-category="{{ $post->category?->slug ?? '' }}">
          <div class="blog-card-img-wrap">
            <img
              src="{{ $post->resolved_cover_image ?: '/assets/images/stock/photo-1476514525535-07fb3b4ae5f1-800.webp' }}"
              alt="{{ $post->title }}"
              loading="lazy"
            >
            @if($post->category)
              <span class="card-category-tag">{{ $post->category->name }}</span>
            @endif
          </div>
          <div class="blog-card-body">
            <div class="blog-card-meta">
              @if($post->published_at)
                <span>{{ $post->published_at->format('M j, Y') }}</span>
                <span class="dot"></span>
              @endif
              <span>{{ $post->read_time_minutes }} min read</span>
            </div>
            <h3 class="blog-card-title">{{ $post->title }}</h3>
            @if($post->excerpt)
              <p class="blog-card-excerpt">{{ $post->excerpt }}</p>
            @endif
            <span class="read-link">Read Article →</span>
          </div>
        </a>
      @empty
        <div class="empty-state">
          <svg width="48" height="48" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
            <path d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10l6 6v8a2 2 0 01-2 2z"/>
            <polyline points="17 21 17 13 7 13 7 21"/>
            <polyline points="7 3 7 8 15 8"/>
          </svg>
          <p>No blog posts yet. Add some from the admin panel!</p>
        </div>
      @endforelse
    </div>

    @if($posts->hasPages())
      <div class="blog-pagination">
        {{-- The simple list markup the .blog-pagination styles above are written for. --}}
        {{ $posts->onEachSide(1)->links('pagination::bootstrap-4') }}
      </div>
    @endif
  </main>
</div>

{{-- ── DESTINATIONS STRIP (only once some are featured) ── --}}
@if($destinations->isNotEmpty())
<section class="destinations-strip">
  <div class="destinations-strip-inner">
    <h2>Explore by Destination</h2>
    <p>Find travel stories, tips, and hidden gems across the world's most luxurious destinations.</p>
    <div class="dest-grid">
      @foreach($destinations as $dest)
        <div class="dest-card" data-dest="{{ $dest->name }}">
          @if($dest->resolved_image)
            <img src="{{ $dest->resolved_image }}" alt="{{ $dest->name }}" loading="lazy">
          @else
            <img src="/assets/images/stock/photo-1476514525535-07fb3b4ae5f1-600.webp" alt="{{ $dest->name }}" loading="lazy">
          @endif
          <div class="dest-card-overlay">
            <div>
              <span class="dest-card-name">{{ $dest->name }}</span>
              <span class="dest-card-count">{{ $dest->story_count }} {{ Str::plural('story', $dest->story_count) }}</span>
            </div>
          </div>
        </div>
      @endforeach
    </div>
  </div>
</section>
@endif

@push('scripts')
@pageScript('pages/blog')
@endpush

@endsection
