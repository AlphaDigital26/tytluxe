@extends('layouts.frontend')

@section('meta_title', $post->title . ' | TYT Luxe Travel Journal')
@section('meta_description', Str::limit(strip_tags($post->excerpt ?? $post->body), 160))

@section('og_type', 'article')
@section('og_image', \App\Support\StructuredData::url($post->resolved_cover_image) ?? asset('assets/images/og-image.jpg'))
@section('schema')
{{ \App\Support\StructuredData::render(\App\Support\StructuredData::blogPost($post), \App\Support\StructuredData::breadcrumbs([['Home', route('home')], ['Travel Journal', route('blog')], [$post->title, route('blog.details', $post->slug)]])) }}
@endsection

@push('styles')
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;600;700&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
@pageStyle('pages/blog-details')
@endpush

@section('content')

<section class="post-hero" style="background-image: url('{{ $post->resolved_cover_image ?: '/assets/images/stock/photo-1476514525535-07fb3b4ae5f1-1600.webp' }}');">
  <div class="post-hero-inner">
    @if($post->category)
      <span class="post-category-tag">{{ $post->category->name }}</span>
    @endif
    <h1 class="post-title">{{ $post->title }}</h1>
    <div class="post-meta">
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
    </div>
  </div>
</section>

<div class="post-body-wrap">
  <a href="{{ route('blog') }}" class="back-to-blog">
    <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
    Back to Travel Journal
  </a>

  @if($post->excerpt)
    <p class="post-excerpt">{{ $post->excerpt }}</p>
  @endif

  {{-- Body is admin-authored rich content sanitized through HTMLPurifier — never render raw. --}}
  <div class="post-body">{!! clean($post->body, 'blog_post') !!}</div>
</div>

@if($relatedPosts->isNotEmpty())
<section class="related-strip">
  <h2>More Stories</h2>
  <div class="related-grid">
    @foreach($relatedPosts as $related)
      <a href="{{ route('blog.details', $related->slug) }}" class="related-card">
        <img src="{{ $related->resolved_cover_image ?: '/assets/images/stock/photo-1476514525535-07fb3b4ae5f1-600.webp' }}" alt="{{ $related->title }}" loading="lazy">
        <div class="related-card-body">
          <h3 class="related-card-title">{{ $related->title }}</h3>
        </div>
      </a>
    @endforeach
  </div>
</section>
@endif

@endsection
