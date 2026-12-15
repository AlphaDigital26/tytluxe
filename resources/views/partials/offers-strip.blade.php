{{--
  Offers strip, like the "Offers" row on big travel sites.
  @include('partials.offers-strip', ['category' => 'flights', 'title' => 'Flight <em>Offers</em>'])
  Shows nothing when there are no live offers for the category.
--}}
@php
  $stripCards = \App\Support\OfferHighlights::cards($category ?? null);
  $stripId = 'tyo-'.($category ?? 'all');
@endphp
@if($stripCards)
@once
@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/components/offers-highlight.css') }}?v={{ filemtime(public_path('assets/css/components/offers-highlight.css')) }}">
@endpush
@endonce
<section class="tyo-strip" aria-labelledby="{{ $stripId }}-title">
  <div class="tyo-strip-inner">
    <div class="tyo-head">
      <div>
        <p class="tyo-eyebrow">Exclusive Deals</p>
        <h2 class="tyo-title" id="{{ $stripId }}-title">{!! $title ?? 'Offers for <em>You</em>' !!}</h2>
      </div>
      <div class="tyo-head-actions">
        @if(count($stripCards) > 1)
          <button type="button" class="tyo-arrow" data-tyo-scroll="{{ $stripId }}" data-dir="-1" aria-label="Previous offers">&#8592;</button>
          <button type="button" class="tyo-arrow" data-tyo-scroll="{{ $stripId }}" data-dir="1" aria-label="More offers">&#8594;</button>
        @endif
        <a class="tyo-viewall" href="{{ url('/offers') }}">View all →</a>
      </div>
    </div>
    <div class="tyo-track" id="{{ $stripId }}">
      @foreach($stripCards as $card)
        @include('partials.offer-card', ['card' => $card])
      @endforeach
    </div>
  </div>
</section>
@include('partials.offers-script')
@endif
