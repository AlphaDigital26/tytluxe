@extends('layouts.frontend')

@section('meta_title', 'Travel Insurance Plans | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@php
  [$from, $to] = \App\Services\InsuranceBookingService::coverDates($search);
  $count = count($search['dobs']);
  $insurers = collect($options)->pluck('insurer')->filter()->unique()->values();
  $names = implode(', ', array_map(fn ($k) => \App\Support\InsuranceDestinations::name($k), $search['destinations']));
@endphp

@push('styles')
@pageStyle('pages/insurance-results')
@endpush

@section('content')
<div class="ir-page">
  <div class="ir-top">
    <div class="ir-summary">
      <div>
        <div class="ir-route">{{ $names }}</div>
        <div class="ir-meta">
          {{ \App\Services\InsuranceBookingService::PLANS[$search['plan']] }}
          · {{ $from->format('j M Y') }} – {{ $to->format('j M Y') }}
          @if($search['plan'] === 'annual') · trips up to {{ $search['days'] }} days each @endif
          · {{ $count }} {{ $count === 1 ? 'traveller' : 'travellers' }}
          @if(!empty($search['flight'])) · for flight {{ $search['flight'] }} @endif
        </div>
      </div>
      <button type="button" class="ir-modify" aria-expanded="false" aria-controls="irModify" onclick="var p=document.getElementById('irModify');p.hidden=!p.hidden;this.setAttribute('aria-expanded',String(!p.hidden));">Modify search</button>
    </div>
    <div class="ir-modify-panel" id="irModify" hidden>
      @include('partials.insurance-search-widget', ['q' => $query])
    </div>
  </div>

  <div class="ir-wrap">
    @if($error)
      <div class="ir-list"><div class="ir-error" role="alert">{{ $error }}</div></div>
    @elseif(empty($options))
      <div class="ir-list"><div class="ir-empty">No plans are available for this trip. Try different dates or destinations, or call us on {{ $company['phone'] }} and we'll help.</div></div>
    @else
      <aside class="ir-side" aria-label="Filters">
        <h2>Filters <button type="button" id="irReset">Reset</button></h2>
        @if($insurers->count() > 1)
          <div class="ir-group">
            <div class="ir-group-title">Insurer</div>
            @foreach($insurers as $ins)
              <label><input type="checkbox" class="ir-filter" value="{{ $ins }}" checked> {{ $ins }}</label>
            @endforeach
          </div>
        @endif
        <div class="ir-group">
          <div class="ir-group-title">Sort by</div>
          <label><input type="radio" name="irSort" value="price" checked> Lowest price</label>
          <label><input type="radio" name="irSort" value="cover"> Highest cover</label>
        </div>
      </aside>

      <section class="ir-list" aria-label="Insurance plans">
        <div class="ir-count" id="irCount">{{ count($options) }} {{ count($options) === 1 ? 'plan' : 'plans' }} found</div>
        @foreach($options as $i => $o)
          @php $coverValue = (float) preg_replace('/[^\d.]/', '', $o['coverage']); @endphp
          <article class="ir-card" data-insurer="{{ $o['insurer'] }}" data-price="{{ $o['price']['total'] }}" data-cover="{{ $coverValue }}">
            <div class="ir-cover">
              <span class="ir-cover-k">Cover up to</span>
              <span class="ir-cover-v">{{ $o['coverage'] ?: '—' }}</span>
            </div>
            <div class="ir-info">
              <div class="ir-name">
                <h3>{{ $o['insurer'] ?: 'Travel insurance' }}</h3>
                @if($o['region'])<span class="ir-badge">{{ ucwords(strtolower($o['region'])) }}</span>@endif
              </div>
              @if($o['highlights'])
                <ul class="ir-highlights">@foreach(array_slice($o['highlights'], 0, 3) as $h)<li>{{ $h }}</li>@endforeach</ul>
              @endif
              @if($o['assistance'])<div class="ir-assist">24/7 assistance by {{ implode(', ', $o['assistance']) }}</div>@endif
              @if($o['benefits'])<button type="button" class="ir-benefits-btn" data-dialog="irBenefits{{ $i }}" aria-haspopup="dialog">View all benefits</button>@endif
            </div>
            <div class="ir-price">
              <div>
                <div class="ir-amount">&#8377;{{ number_format($o['price']['total']) }}</div>
                <div class="ir-tax">for {{ $count === 1 ? '1 traveller' : 'all '.$count.' travellers' }}, incl. GST</div>
              </div>
              <a class="ir-book" href="{{ route('insurance.review', ['search' => $searchId, 'plan' => $o['key']]) }}">Select</a>
            </div>

            @if($o['benefits'])
              <dialog class="ir-dialog" id="irBenefits{{ $i }}" aria-labelledby="irBenefitsTitle{{ $i }}">
                <div class="ir-dialog-head">
                  <h2 id="irBenefitsTitle{{ $i }}">{{ $o['insurer'] }} · {{ $o['coverage'] }}</h2>
                  <button type="button" class="ir-dialog-x" data-close aria-label="Close">&times;</button>
                </div>
                <div class="ir-dialog-body">
                  @foreach(collect($o['benefits'])->groupBy('group') as $group => $items)
                    <h3>{{ $group }}</h3>
                    <dl class="ir-benefit-list">
                      @foreach($items as $b)
                        <div><dt>{{ $b['name'] }}@if($b['sumInsured'])<span>{{ $b['sumInsured'] }}</span>@endif</dt>@if($b['description'])<dd>{{ $b['description'] }}</dd>@endif</div>
                      @endforeach
                    </dl>
                  @endforeach
                </div>
                <div class="ir-dialog-foot"><a class="ir-book" href="{{ route('insurance.review', ['search' => $searchId, 'plan' => $o['key']]) }}">Select this plan</a></div>
              </dialog>
            @endif
          </article>
        @endforeach
      </section>
    @endif
  </div>
</div>
@endsection

@push('scripts')
@pageScript('pages/insurance-results')
@endpush
