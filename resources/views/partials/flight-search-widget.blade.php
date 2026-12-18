@php
  // Shared live flight search bar — used on the marketing /flights page and
  // as the "Modify Search" panel on the results page, so both stay visually
  // and functionally identical. Callers pass current values to pre-fill it.
  $action = $action ?? route('flights.search');
  $sbFrom = $from ?? '';
  $sbTo = $to ?? '';
  $sbDepartDate = $departDate ?? '';
  $sbReturnDate = $returnDate ?? '';
  $sbAdults = $adults ?? 1;
  $sbChildren = $children ?? 0;
  $sbInfants = $infants ?? 0;
  $sbCabinClass = $cabinClass ?? 'ECONOMY';
  $sbTripType = in_array($tripType ?? 'oneway', ['return', 'multi'], true) ? ($tripType ?? 'oneway') : 'oneway';
  $sbPreferredAirline = $preferredAirline ?? '';
  $sbFareType = $fareType ?? 'REGULAR';
  $sbDirectFlightOnly = $directFlightOnly ?? false;
@endphp

<div class="tyt-sb-tabs">
  <button type="button" class="tyt-sb-tab {{ $sbTripType === 'oneway' ? 'active' : '' }}" id="tytSbTabOne" onclick="tytSbSetTrip('oneway',this)">One Way</button>
  <button type="button" class="tyt-sb-tab {{ $sbTripType === 'return' ? 'active' : '' }}" id="tytSbTabRound" onclick="tytSbSetTrip('return',this)">Round Trip</button>
  <button type="button" class="tyt-sb-tab {{ $sbTripType === 'multi' ? 'active' : '' }}" id="tytSbTabMulti" onclick="tytSbSetTrip('multi',this)">Multi City</button>
</div>

<form class="tyt-searchbar {{ $sbTripType === 'multi' ? 'is-multi' : '' }}" id="tytSbForm" action="{{ $action }}" method="GET">
  <div class="tyt-sb-row">
    <div class="tyt-sb-field tyt-sb-from" style="flex:0.9">
      <label class="tyt-sb-flabel">From</label>
      <input class="tyt-sb-input" type="text" name="from" id="tytSbFrom" placeholder="Where From?" value="{{ $sbFrom }}" style="text-transform:uppercase" autocomplete="off" required>
      <div class="tyt-sb-autocomplete" id="tytSbFromAc"></div>
    </div>
    <button type="button" class="tyt-sb-swap" id="tytSbSwap" title="Swap origin & destination" aria-label="Swap origin and destination">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 7h16M4 7l4-4M4 7l4 4M20 17H4M20 17l-4-4M20 17l-4 4"/></svg>
    </button>
    <div class="tyt-sb-field tyt-sb-to" style="flex:0.9">
      <label class="tyt-sb-flabel">To</label>
      <input class="tyt-sb-input" type="text" name="to" id="tytSbTo" placeholder="Where To?" value="{{ $sbTo }}" style="text-transform:uppercase" autocomplete="off" required>
      <div class="tyt-sb-autocomplete" id="tytSbToAc"></div>
    </div>

    <div class="tyt-sb-dates">
      <div class="tyt-sb-field">
        <label class="tyt-sb-flabel">Departure</label>
        <input class="tyt-sb-input" type="text" id="tytSbDepartDisplay" placeholder="Select date" autocomplete="off" readonly>
        <input type="hidden" name="depart_date" id="tytSbDepart" value="{{ $sbDepartDate }}" required>
        <div class="tyt-sb-calendar" id="tytSbDepartCal"></div>
      </div>
      <div class="tyt-sb-field {{ $sbTripType === 'return' ? '' : 'disabled' }}" id="tytSbReturnField">
        <label class="tyt-sb-flabel">Return</label>
        <input class="tyt-sb-input" type="text" id="tytSbReturnDisplay" placeholder="{{ $sbTripType === 'return' ? 'Select date' : '+ Add return' }}" autocomplete="off" readonly {{ $sbTripType === 'return' ? '' : 'disabled' }}>
        <input type="hidden" name="return_date" id="tytSbReturn" value="{{ $sbReturnDate }}" {{ $sbTripType === 'return' ? '' : 'disabled' }}>
        <div class="tyt-sb-calendar" id="tytSbReturnCal"></div>
      </div>
    </div>

    <div class="tyt-sb-field tyt-sb-pax-wrap" id="tytSbPaxWrap">
      <label class="tyt-sb-flabel">Travellers &amp; Class</label>
      <button type="button" class="tyt-sb-pax-btn" id="tytSbPaxToggle">
        <span class="tyt-sb-pax-summary" id="tytSbPaxSummary">1 Passenger | Economy</span>
      </button>

      <div class="tyt-sb-pax-panel" id="tytSbPaxPanel">
        <div class="tyt-sb-pax-row">
          <div><div class="tyt-sb-pax-row-label">Adults</div><div class="tyt-sb-pax-row-sub">12 yrs +</div></div>
          <div class="tyt-sb-stepper">
            <button type="button" data-pax="adults" data-dir="-1">&minus;</button>
            <span id="tytSbAdultsVal">{{ $sbAdults }}</span>
            <button type="button" data-pax="adults" data-dir="1">+</button>
          </div>
        </div>
        <div class="tyt-sb-pax-row">
          <div><div class="tyt-sb-pax-row-label">Children</div><div class="tyt-sb-pax-row-sub">2–11 yrs</div></div>
          <div class="tyt-sb-stepper">
            <button type="button" data-pax="children" data-dir="-1">&minus;</button>
            <span id="tytSbChildrenVal">{{ $sbChildren }}</span>
            <button type="button" data-pax="children" data-dir="1">+</button>
          </div>
        </div>
        <div class="tyt-sb-pax-row">
          <div><div class="tyt-sb-pax-row-label">Infants</div><div class="tyt-sb-pax-row-sub">Under 2 yrs</div></div>
          <div class="tyt-sb-stepper">
            <button type="button" data-pax="infants" data-dir="-1">&minus;</button>
            <span id="tytSbInfantsVal">{{ $sbInfants }}</span>
            <button type="button" data-pax="infants" data-dir="1">+</button>
          </div>
        </div>

        <div class="tyt-sb-class-list" id="tytSbClassList">
          <div class="tyt-sb-class-opt {{ $sbCabinClass === 'ECONOMY' ? 'active' : '' }}" data-class="ECONOMY">Economy</div>
          <div class="tyt-sb-class-opt {{ $sbCabinClass === 'PREMIUM_ECONOMY' ? 'active' : '' }}" data-class="PREMIUM_ECONOMY">Premium Eco</div>
          <div class="tyt-sb-class-opt {{ $sbCabinClass === 'BUSINESS' ? 'active' : '' }}" data-class="BUSINESS">Business</div>
          {{-- "FIRST", not "FIRST_CLASS": the search only accepts ECONOMY /
               PREMIUM_ECONOMY / BUSINESS / FIRST, and anything else silently
               fell back to an Economy search. --}}
          <div class="tyt-sb-class-opt {{ $sbCabinClass === 'FIRST' ? 'active' : '' }}" data-class="FIRST">First Class</div>
        </div>

        <button type="button" class="tyt-sb-pax-done" id="tytSbPaxDone">Done</button>
      </div>

      <input type="hidden" name="adults" id="tytSbAdultsInput" value="{{ $sbAdults }}">
      <input type="hidden" name="children" id="tytSbChildrenInput" value="{{ $sbChildren }}">
      <input type="hidden" name="infants" id="tytSbInfantsInput" value="{{ $sbInfants }}">
      <input type="hidden" name="cabin_class" id="tytSbClassInput" value="{{ $sbCabinClass }}">
      <input type="hidden" name="trip_type" id="tytSbTripType" value="{{ $sbTripType }}">
    </div>

    <div class="tyt-sb-actions">
      <button type="submit" class="tyt-sb-search-btn" id="tytSbSearchBtn">Search</button>
    </div>
  </div>

  <div class="tyt-sb-multi" id="tytSbMultiWrap" style="{{ $sbTripType === 'multi' ? '' : 'display:none;' }}">
    <div class="tyt-sb-multi-legs" id="tytSbMultiLegs"></div>
    <button type="button" class="tyt-sb-multi-add" id="tytSbMultiAdd">+ Add Another Flight</button>
  </div>

  <div class="tyt-sb-row2">
    @php
      // Airlines flying today (Vistara merged into Air India, AirAsia India
      // into Air India Express; Go First is grounded).
      $sbAirlines = [
        '6E' => 'IndiGo', 'AI' => 'Air India', 'IX' => 'Air India Express', 'QP' => 'Akasa Air', 'SG' => 'SpiceJet',
        'EK' => 'Emirates', 'QR' => 'Qatar Airways', 'EY' => 'Etihad Airways', 'SQ' => 'Singapore Airlines',
        'LH' => 'Lufthansa', 'BA' => 'British Airways', 'CX' => 'Cathay Pacific',
      ];
      $sbPickedAirlines = \App\Support\FlightRules::preferredAirlines($sbPreferredAirline);
    @endphp
    {{-- Several airlines (up to \App\Support\FlightRules::MAX_PREFERRED_AIRLINES,
         TripJack's limit), sent as one comma-separated value. --}}
    <div class="tyt-sb-airlines" id="tytSbAirlines">
      <button type="button" class="tyt-sb-airline-select" id="tytSbAirlinesToggle" aria-expanded="false" aria-controls="tytSbAirlinesPanel">
        <span id="tytSbAirlinesSummary">Preferred Airlines</span> <span aria-hidden="true">&#9662;</span>
      </button>
      <div class="tyt-sb-airlines-panel" id="tytSbAirlinesPanel" data-max="{{ \App\Support\FlightRules::MAX_PREFERRED_AIRLINES }}">
        @foreach($sbAirlines as $code => $name)
          <label class="tyt-sb-check"><input type="checkbox" class="tyt-sb-airline-opt" value="{{ $code }}" data-name="{{ $name }}" {{ in_array($code, $sbPickedAirlines, true) ? 'checked' : '' }}> {{ $name }}</label>
        @endforeach
        <button type="button" class="tyt-sb-airlines-clear" id="tytSbAirlinesClear">Any airline</button>
      </div>
      <input type="hidden" name="preferred_airline" id="tytSbAirlinesInput" value="{{ implode(',', $sbPickedAirlines) }}">
    </div>

    <span class="tyt-sb-farelabel">Select Fare Type:</span>
    <div class="tyt-sb-check-group" id="tytSbFareTypeGroup">
      <label class="tyt-sb-check"><input type="radio" name="fare_type" value="REGULAR" {{ $sbFareType === 'REGULAR' ? 'checked' : '' }}> Regular</label>
      <label class="tyt-sb-check"><input type="radio" name="fare_type" value="STUDENT" {{ $sbFareType === 'STUDENT' ? 'checked' : '' }}> Student</label>
      <label class="tyt-sb-check"><input type="radio" name="fare_type" value="SENIOR_CITIZEN" {{ $sbFareType === 'SENIOR_CITIZEN' ? 'checked' : '' }}> Senior Citizen</label>
    </div>

    <div class="tyt-sb-spacer"></div>

    <div class="tyt-sb-check-group">
      <label class="tyt-sb-check"><input type="checkbox" name="direct_flight" value="1" {{ $sbDirectFlightOnly ? 'checked' : '' }}> Direct Flight</label>
    </div>
  </div>
</form>

@push('styles')
@pageStyle('partials/flight-search-widget')
@endpush

@push('scripts')
<script>
  // Server values for this widget's script (assets/js/partials/flight-search-widget.js).
  window.flightSearchWidget = {{ Js::from(['airportsUrl' => asset('data/airports.json').'?v='.(is_file(public_path('data/airports.json')) ? filemtime(public_path('data/airports.json')) : 0)]) }};
</script>
@pageScript('partials/flight-search-widget')
@endpush
