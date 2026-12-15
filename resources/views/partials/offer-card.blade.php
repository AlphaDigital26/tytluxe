{{-- One offer card ($card from OfferHighlights). --}}
@php
  $catLabel = ['flights' => 'Flights', 'hotels' => 'Hotels', 'cruises' => 'Cruises', 'packages' => 'Holidays'][$card['category']] ?? ucfirst($card['category']);
@endphp
<article class="tyo-card">
  <div class="tyo-card-top">
    @if($card['image'])
      <div class="tyo-badge tyo-img" style="background-image:url('{{ $card['image'] }}')" role="img" aria-label="{{ $card['title'] }}"></div>
    @else
      <div class="tyo-badge">{{ $card['discount'] ?? 'DEAL' }}</div>
    @endif
    <div>
      <p class="tyo-cat">{{ $catLabel }}{{ $card['subtitle'] ? ' · '.$card['subtitle'] : '' }}</p>
      <h3 class="tyo-card-title">{{ $card['title'] }}</h3>
      @if($card['description'])<p class="tyo-card-desc">{{ $card['description'] }}</p>@endif
      @if($card['image'] && $card['discount'])<p class="tyo-cond" style="color:#e8c96b;">{{ $card['discount'] }}</p>@endif
      @if($card['conditions'])<p class="tyo-cond">{{ $card['conditions'] }}</p>@endif
    </div>
  </div>
  <div class="tyo-card-foot">
    @if($card['coming_soon'])
      <span class="tyo-code">DROPPING SOON</span>
    @elseif($card['code'])
      <span class="tyo-code">{{ $card['code'] }} <button type="button" class="tyo-copy" data-code="{{ $card['code'] }}" aria-label="Copy code {{ $card['code'] }}">COPY</button></span>
    @else
      <a class="tyo-cta" href="{{ url('/offers') }}">View offer →</a>
    @endif
    @if($card['valid_to'])<span class="tyo-valid">Valid till<br>{{ $card['valid_to'] }}</span>@endif
  </div>
</article>
