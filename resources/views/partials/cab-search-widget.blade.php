{{--
  Cab search bar — same look as the flight search bar (partials.flight-search-widget).
  Used on /cabs and as "Modify search" on the results page. $q: the current
  search's query string, to prefill the fields.
--}}
@php
  $q = $q ?? request()->query();
  $journey = $q['journey'] ?? 'airport_transfer';
  $trip = $q['trip'] ?? 'oneway';
  $minPickup = now()->addMinutes(\App\Services\CabBookingService::MIN_LEAD_MINUTES)->format('Y-m-d\TH:i');
  $defaultPickup = now()->addDays(2)->setTime(9, 0)->format('Y-m-d\TH:i');
@endphp
<form class="cab-sb" method="GET" action="{{ route('cabs.search') }}" id="cabSearchForm" novalidate data-suggest="{{ request()->routeIs('cabs') && request()->filled('from') && ! request()->filled('from_id') ? '1' : '0' }}">
  <div class="cab-sb-tabs" role="radiogroup" aria-label="Type of cab">
    @foreach(\App\Services\CabBookingService::JOURNEY_TYPES as $key => $label)
      <label class="cab-sb-tab">
        <input type="radio" name="journey" value="{{ $key }}" @checked($journey === $key)>
        <span>{{ $label }}</span>
      </label>
    @endforeach
  </div>

  <div class="cab-sb-bar">
    <div class="cab-sb-row">
      <div class="cab-sb-field cab-sb-place">
        <label class="cab-sb-flabel" for="cabFrom">Pickup from</label>
        <input type="text" id="cabFrom" name="from" class="cab-sb-input" value="{{ $q['from'] ?? '' }}" placeholder="Airport, hotel or area" autocomplete="off" required>
        <input type="hidden" name="from_id" value="{{ $q['from_id'] ?? '' }}">
        <div class="cab-sb-ac" role="listbox" aria-label="Pickup suggestions"></div>
      </div>
      <button type="button" class="cab-sb-swap" aria-label="Swap pickup and drop" title="Swap pickup and drop"><i class="fa-solid fa-arrow-right-arrow-left" aria-hidden="true"></i></button>
      <div class="cab-sb-field cab-sb-place">
        <label class="cab-sb-flabel" for="cabTo">Drop to</label>
        <input type="text" id="cabTo" name="to" class="cab-sb-input" value="{{ $q['to'] ?? '' }}" placeholder="Where are you going?" autocomplete="off" required>
        <input type="hidden" name="to_id" value="{{ $q['to_id'] ?? '' }}">
        <div class="cab-sb-ac" role="listbox" aria-label="Drop suggestions"></div>
      </div>
      <div class="cab-sb-field cab-dt" data-min="{{ $minPickup }}">
        <span class="cab-sb-flabel" id="cabPickupLbl">Pickup date &amp; time</span>
        <button type="button" class="cab-dt-btn" id="cabPickupBtn" aria-labelledby="cabPickupLbl cabPickupBtn" aria-haspopup="dialog"></button>
        <input type="hidden" id="cabPickup" name="pickup" value="{{ $q['pickup'] ?? $defaultPickup }}">
      </div>
      <div class="cab-sb-field cab-dt cab-sb-return {{ $trip === 'roundtrip' ? '' : 'is-off' }}" data-min="{{ $minPickup }}" data-after="cabPickup">
        <span class="cab-sb-flabel" id="cabReturnLbl">Return</span>
        <button type="button" class="cab-dt-btn" id="cabReturnBtn" aria-labelledby="cabReturnLbl cabReturnBtn" aria-haspopup="dialog"></button>
        <input type="hidden" id="cabReturn" name="return" value="{{ $q['return'] ?? '' }}" {{ $trip === 'roundtrip' ? '' : 'disabled' }}>
        <button type="button" class="cab-sb-addreturn" @if($trip === 'roundtrip') hidden @endif>+ Add return</button>
      </div>
      @php $pax = max(1, min(\App\Services\CabBookingService::MAX_PASSENGERS, (int) ($q['passengers'] ?? 2))); $bags = max(0, min(20, (int) ($q['bags'] ?? $pax))); @endphp
      <div class="cab-sb-field cab-sb-pax">
        <span class="cab-sb-flabel" id="cabPaxLbl">Passengers &amp; bags</span>
        <button type="button" class="cab-dt-btn cab-pax-btn" aria-labelledby="cabPaxLbl" aria-haspopup="dialog" aria-expanded="false"></button>
        <input type="hidden" name="passengers" value="{{ $pax }}">
        <input type="hidden" name="bags" value="{{ $bags }}">
        <div class="cab-pax-pop" role="dialog" aria-label="Passengers and bags">
          <div class="cab-pax-row" data-key="passengers" data-min="1" data-max="{{ \App\Services\CabBookingService::MAX_PASSENGERS }}">
            <div><div class="cab-pax-name">Passengers</div><div class="cab-pax-sub">Up to {{ \App\Services\CabBookingService::MAX_PASSENGERS }}</div></div>
            <div class="cab-pax-step"><button type="button" data-step="-1" aria-label="Fewer passengers">−</button><span aria-live="polite"></span><button type="button" data-step="1" aria-label="More passengers">+</button></div>
          </div>
          <div class="cab-pax-row" data-key="bags" data-min="0" data-max="20">
            <div><div class="cab-pax-name">Bags</div><div class="cab-pax-sub">Check-in size suitcases</div></div>
            <div class="cab-pax-step"><button type="button" data-step="-1" aria-label="Fewer bags">−</button><span aria-live="polite"></span><button type="button" data-step="1" aria-label="More bags">+</button></div>
          </div>
          <button type="button" class="cab-dt-done cab-pax-done">Done</button>
        </div>
      </div>
      <div class="cab-sb-actions">
        <input type="hidden" name="trip" value="{{ $trip }}">
        @if(!empty($q['flight']))<input type="hidden" name="flight" value="{{ $q['flight'] }}">@endif
        <button type="submit" class="cab-sb-search-btn">Search Cabs</button>
      </div>
    </div>
    <div class="cab-sb-row2">
      <span>Pickup at least {{ \App\Services\CabBookingService::MIN_LEAD_MINUTES / 60 }} hours from now</span><span aria-hidden="true">·</span>
      <span>Up to {{ \App\Services\CabBookingService::MAX_PASSENGERS }} passengers</span><span aria-hidden="true">·</span>
      <span>Chauffeur-driven, all-inclusive pricing</span>
    </div>
    <p class="cab-sb-error" role="alert" hidden></p>
  </div>
</form>

@once
@push('styles')
@pageStyle('partials/cab-search-widget')
@endpush

@push('scripts')
<script>
  // Server values for this widget's script (assets/js/partials/cab-search-widget.js).
  window.cabSearchWidget = {{ Js::from(['placesUrl' => route('cabs.places')]) }};
</script>
@pageScript('partials/cab-search-widget')
@endpush
@endonce
