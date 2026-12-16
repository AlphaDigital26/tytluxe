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
  {{-- The site's own container, so the edges line up with every other section. --}}
  <div class="container tyo-strip-inner">
    @php
      $order = ['flights', 'hotels', 'packages', 'cruises'];
      $stripCats = collect($stripCards)->pluck('category')->unique()->sortBy(fn ($c) => array_search($c, $order))->values();
      $catNames = ['flights' => 'Flights', 'hotels' => 'Hotels', 'cruises' => 'Cruises', 'packages' => 'Holidays'];
    @endphp
    <div class="tyo-panel">
      <div class="tyo-head">
        <h2 class="tyo-title" id="{{ $stripId }}-title">{!! $title ?? 'Offers' !!}</h2>
        @if($stripCats->count() > 1)
          <div class="tyo-tabs" role="tablist" data-tyo-tabs="{{ $stripId }}">
            <button type="button" class="tyo-tab active" data-cat="all" role="tab" aria-selected="true">All Offers <small>{{ count($stripCards) }}</small></button>
            @foreach($stripCats as $c)
              <button type="button" class="tyo-tab" data-cat="{{ $c }}" role="tab" aria-selected="false">{{ $catNames[$c] ?? ucfirst($c) }} <small>{{ collect($stripCards)->where('category', $c)->count() }}</small></button>
            @endforeach
          </div>
        @endif
        <div class="tyo-head-actions">
          @if(count($stripCards) > 1)
            <button type="button" class="tyo-arrow" data-tyo-scroll="{{ $stripId }}" data-dir="-1" aria-label="Previous offers">&#8249;</button>
            <button type="button" class="tyo-arrow" data-tyo-scroll="{{ $stripId }}" data-dir="1" aria-label="More offers">&#8250;</button>
          @endif
          <a class="tyo-viewall" href="{{ url('/offers') }}">VIEW ALL <span aria-hidden="true">→</span></a>
        </div>
      </div>
      <div class="tyo-track-wrap">
      <div class="tyo-track{{ ($rows ?? 2) > 1 && count($stripCards) > 3 ? ' tyo-two-rows' : '' }}" id="{{ $stripId }}">
        @foreach($stripCards as $card)
          @include('partials.offer-card', ['card' => $card])
        @endforeach
      </div>
      </div>
    </div>
  </div>
</section>
@include('partials.offers-script')
@endif
