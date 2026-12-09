@extends('layouts.frontend')

@section('meta_title', 'Cabs — '.($query['from'] ?? '').' to '.($query['to'] ?? '').' | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@php
  $options = $result['options'] ?? [];
  $journey = $result['journeyInfo'] ?? [];
  $pickup = \Illuminate\Support\Carbon::parse($search['pickupAt']);
  $return = $search['returnAt'] ? \Illuminate\Support\Carbon::parse($search['returnAt']) : null;
  $categories = collect($options)->pluck('vehicleCategory')->filter()->unique()->values();
  $types = collect($options)->pluck('vehicleType')->filter()->unique()->values();
  $short = fn ($p) => \App\Services\CabBookingService::shortPlace((string) $p);
@endphp

@push('styles')
@pageStyle('pages/cab-results')
@endpush

@section('content')
<div class="cr-page">
  <div class="cr-top">
    <div class="cr-summary">
      <div>
        <div class="cr-route">{{ $short($query['from'] ?? '') }} → {{ $short($query['to'] ?? '') }}</div>
        <div class="cr-meta">
          {{ \App\Services\CabBookingService::JOURNEY_TYPES[$search['journeyType']] ?? 'Cab' }} · {{ $return ? 'Round trip' : 'One way' }}
          · {{ $pickup->format('D, j M · g:i A') }}@if($return) – {{ $return->format('D, j M · g:i A') }}@endif
          · {{ $search['passengers'] }} {{ $search['passengers'] == 1 ? 'passenger' : 'passengers' }}
          @if(!empty($journey['distance'])) · {{ $journey['distance'] }}@endif
          @if(!empty($journey['duration'])) · about {{ $journey['duration'] }} min @endif
        </div>
      </div>
      <button type="button" class="cr-modify" aria-expanded="false" aria-controls="crModify" onclick="var p=document.getElementById('crModify');p.hidden=!p.hidden;this.setAttribute('aria-expanded',String(!p.hidden));">Modify search</button>
    </div>
    <div class="cr-modify-panel" id="crModify" hidden>
      @include('partials.cab-search-widget', ['q' => $query])
    </div>
  </div>

  <div class="cr-wrap">
    @if($error)
      <div class="cr-list"><div class="cr-error" role="alert">{{ $error }}</div></div>
    @elseif(empty($options))
      <div class="cr-list"><div class="cr-empty">No cabs are available for this trip and time. Please try a different pickup time, or call us on {{ $company['phone'] }}.</div></div>
    @else
      <aside class="cr-side" aria-label="Filters">
        <h2>Filters <button type="button" id="crReset">Reset</button></h2>
        @if($types->count() > 1)
          <div class="cr-group">
            <div class="cr-group-title">Vehicle type</div>
            @foreach($types as $t)
              <label><input type="checkbox" class="cr-filter" data-key="type" value="{{ $t }}" checked> {{ $t }}</label>
            @endforeach
          </div>
        @endif
        @if($categories->count() > 1)
          <div class="cr-group">
            <div class="cr-group-title">Category</div>
            @foreach($categories as $c)
              <label><input type="checkbox" class="cr-filter" data-key="category" value="{{ $c }}" checked> {{ $c }}</label>
            @endforeach
          </div>
        @endif
        <div class="cr-group">
          <div class="cr-group-title">Sort by</div>
          <label><input type="radio" name="crSort" value="price" checked> Lowest price</label>
          <label><input type="radio" name="crSort" value="seats"> Most seats</label>
        </div>
      </aside>

      <section class="cr-list" aria-label="Available cabs">
        <div class="cr-count" id="crCount">{{ count($options) }} {{ count($options) === 1 ? 'cab' : 'cabs' }} found</div>
        @foreach($options as $o)
          @php $p = $o['policies'] ?? []; $free = collect($p['cancellationPolicy'] ?? [])->where('refundPercentage', '>=', 100)->sortBy('minHours')->first(); @endphp
          <article class="cr-card" data-type="{{ $o['vehicleType'] }}" data-category="{{ $o['vehicleCategory'] }}" data-price="{{ $o['price']['total'] }}" data-seats="{{ $o['seats'] }}">
            <div class="cr-img">
              @if($o['image'])
                <img src="{{ $o['image'] }}" alt="{{ $o['label'] }}" loading="lazy" referrerpolicy="no-referrer">
              @endif
            </div>
            <div class="cr-info">
              <div class="cr-name">
                <h3>{{ $o['label'] }}</h3>
                @if($o['vehicleCategory'])<span class="cr-badge">{{ $o['vehicleCategory'] }}</span>@endif
              </div>
              @if($o['similar'])<div class="cr-similar">{{ $o['similar'] }}</div>@endif
              <div class="cr-facts">
                <span>{{ $o['seats'] }} seats</span>
                <span>{{ $o['bags'] }} bags</span>
                @if(!empty($p['waitingTime']))<span>{{ $p['waitingTime'] }}</span>@endif
                @if(!empty($p['meetAndGreet']))<span>Meet &amp; greet</span>@endif
              </div>
              @if($free)
                <div class="cr-free">✓ Free cancellation up to {{ $free['minHours'] }} hours before pickup</div>
              @endif
            </div>
            <div class="cr-price">
              <div>
                <div class="cr-amount">&#8377;{{ number_format($o['price']['total']) }}</div>
                <div class="cr-tax">All-inclusive{{ $return ? ', both ways' : '' }}</div>
              </div>
              <a class="cr-book" href="{{ route('cabs.review', ['search' => $searchId, 'cab' => $o['key']]) }}">Book</a>
            </div>
            @if($p)
              <details class="cr-details">
                <summary>Inclusions &amp; policies</summary>
                <div class="cr-details-grid">
                  @if(!empty($p['inclusions']))<div><h4>Included</h4><ul>@foreach($p['inclusions'] as $x)<li>{{ $x }}</li>@endforeach</ul></div>@endif
                  @if(!empty($p['exclusions']))<div><h4>Not included</h4><ul>@foreach($p['exclusions'] as $x)<li>{{ $x }}</li>@endforeach</ul></div>@endif
                  @if(!empty($p['cancellationPolicy']))<div><h4>Cancellation</h4><ul>@foreach(collect($p['cancellationPolicy'])->sortByDesc('minHours') as $c)<li>{{ $c['description'] ?? '' }}: {{ (float) ($c['refundPercentage'] ?? 0) }}% refund</li>@endforeach</ul></div>@endif
                  @if(!empty($p['baggagePolicy']))<div><h4>Luggage</h4><ul>@foreach($p['baggagePolicy'] as $x)<li>{{ $x }}</li>@endforeach</ul></div>@endif
                </div>
              </details>
            @endif
          </article>
        @endforeach
      </section>
    @endif
  </div>
</div>
@endsection

@push('scripts')
@pageScript('pages/cab-results')
@endpush
