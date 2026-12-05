{{--
  Travel insurance search bar — same look as the cab search bar. Used on
  /travel-insurance and as "Modify search" on the plans page. $q: the current
  search's query string, to prefill the fields.
--}}
@php
  $q = $q ?? request()->query();
  $plan = array_key_exists($q['plan'] ?? '', \App\Services\InsuranceBookingService::PLANS) ? $q['plan'] : 'single';
  $dests = array_values(array_filter((array) ($q['destinations'] ?? []), fn ($k) => \App\Support\InsuranceDestinations::isValid((string) $k)));
  $start = $q['start'] ?? now()->addDays(7)->toDateString();
  $end = $q['end'] ?? now()->addDays(13)->toDateString();
  $dobs = array_values(array_filter((array) ($q['dobs'] ?? [])));
  if (! $dobs) { $dobs = ['']; }
@endphp
<form class="ins-sb" method="GET" action="{{ route('insurance.search') }}" id="insSearchForm" novalidate>
  <div class="ins-sb-tabs" role="radiogroup" aria-label="Type of cover">
    @foreach(\App\Services\InsuranceBookingService::PLANS as $key => $label)
      <label class="ins-sb-tab">
        <input type="radio" name="plan" value="{{ $key }}" @checked($plan === $key)>
        <span>{{ $label }}</span>
      </label>
    @endforeach
  </div>

  @if(!empty($q['flight']))
    <p class="ins-sb-flight">Adding cover to your flight <strong>{{ $q['flight'] }}</strong>. Dates and travellers are filled in from the booking; change them if you need to.</p>
  @endif
  <div class="ins-sb-bar">
    <div class="ins-sb-row">
      <div class="ins-sb-field ins-sb-dest">
        <label class="ins-sb-flabel" for="insDestInput">Travelling to</label>
        <div class="ins-chips" id="insChips">
          @foreach($dests as $k)
            <span class="ins-chip" data-key="{{ $k }}">{{ \App\Support\InsuranceDestinations::name($k) }}<button type="button" aria-label="Remove {{ \App\Support\InsuranceDestinations::name($k) }}">&times;</button><input type="hidden" name="destinations[]" value="{{ $k }}"></span>
          @endforeach
          <input type="text" id="insDestInput" class="ins-sb-input" placeholder="{{ $dests ? 'Add another' : 'Country or region' }}" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="insDestList" aria-autocomplete="list">
        </div>
        <div class="ins-sb-ac" id="insDestList" role="listbox" aria-label="Destinations"></div>
      </div>
      <div class="ins-sb-field">
        <label class="ins-sb-flabel" for="insStart">Cover starts</label>
        <input type="date" id="insStart" name="start" class="ins-sb-input" value="{{ $start }}" min="{{ today()->toDateString() }}" max="{{ today()->addYear()->toDateString() }}" required>
      </div>
      <div class="ins-sb-field" data-plan-only="single">
        <label class="ins-sb-flabel" for="insEnd">Cover ends</label>
        <input type="date" id="insEnd" name="end" class="ins-sb-input" value="{{ $end }}" min="{{ today()->toDateString() }}">
      </div>
      <div class="ins-sb-field" data-plan-only="student">
        <label class="ins-sb-flabel" for="insStudentDays">Course length</label>
        <select id="insStudentDays" name="days" class="ins-sb-input">
          @foreach(\App\Services\InsuranceBookingService::STUDENT_DAYS as $d)
            <option value="{{ $d }}" @selected((int) ($q['days'] ?? 365) === $d)>{{ $d % 365 === 0 ? ($d / 365).' '.($d === 365 ? 'year' : 'years') : $d.' days' }}</option>
          @endforeach
        </select>
      </div>
      <div class="ins-sb-field" data-plan-only="annual">
        <label class="ins-sb-flabel" for="insAnnualDays">Longest trip</label>
        <select id="insAnnualDays" name="days" class="ins-sb-input">
          @foreach(\App\Services\InsuranceBookingService::ANNUAL_TRIP_DAYS as $d)
            <option value="{{ $d }}" @selected((int) ($q['days'] ?? 30) === $d)>Up to {{ $d }} days</option>
          @endforeach
          @if(\App\Services\InsuranceBookingService::uatNegativeCaseAllowed())
            @php $neg = \App\Services\InsuranceBookingService::UAT_NEGATIVE_ANNUAL_DAYS; @endphp
            <option value="{{ $neg }}" @selected((int) ($q['days'] ?? 0) === $neg)>{{ $neg }} days (UAT negative test)</option>
          @endif
        </select>
      </div>
      <div class="ins-sb-field ins-sb-pax">
        <span class="ins-sb-flabel" id="insPaxLbl">Travellers</span>
        <button type="button" class="ins-pax-btn" aria-labelledby="insPaxLbl insPaxBtnText" aria-haspopup="dialog" aria-expanded="false"><span id="insPaxBtnText"></span></button>
        <div class="ins-pax-pop" role="dialog" aria-label="Travellers' dates of birth">
          <p class="ins-pax-note">Insurers price each traveller by age, so enter everyone's date of birth.</p>
          <ol class="ins-pax-list" id="insPaxList">
            @foreach($dobs as $i => $dob)
              <li><label><span>Traveller {{ $i + 1 }}</span><input type="date" name="dobs[]" value="{{ $dob }}" max="{{ today()->subDay()->toDateString() }}" min="{{ today()->subYears(\App\Services\InsuranceBookingService::MAX_AGE + 1)->toDateString() }}" required></label><button type="button" class="ins-pax-remove" aria-label="Remove traveller {{ $i + 1 }}">&times;</button></li>
            @endforeach
          </ol>
          <div class="ins-pax-foot">
            <button type="button" class="ins-pax-add">+ Add traveller</button>
            <button type="button" class="ins-pax-done">Done</button>
          </div>
        </div>
      </div>
      <div class="ins-sb-actions">
        @if(!empty($q['flight']))<input type="hidden" name="flight" value="{{ $q['flight'] }}">@endif
        <button type="submit" class="ins-sb-search-btn">Find Plans</button>
      </div>
    </div>
    <div class="ins-sb-row2" data-plan-note="single">Up to {{ \App\Services\InsuranceBookingService::MAX_TRAVELLERS }} travellers · ages up to {{ \App\Services\InsuranceBookingService::MAX_AGE }} · trips within India up to {{ \App\Services\InsuranceBookingService::DOMESTIC_MAX_DAYS }} days</div>
    <div class="ins-sb-row2" data-plan-note="student">One country · students aged {{ \App\Services\InsuranceBookingService::STUDENT_AGES[0] }}–{{ \App\Services\InsuranceBookingService::STUDENT_AGES[1] }} · cover from 1 month to 2 years</div>
    <div class="ins-sb-row2" data-plan-note="annual">Unlimited trips for a year · choose regions · each trip covered up to the length you pick</div>
    <p class="ins-sb-error" role="alert" hidden></p>
  </div>
</form>

@once
@push('styles')
@pageStyle('partials/insurance-search-widget')
@endpush

@push('scripts')
<script>
  // Server values for this widget's script (assets/js/partials/insurance-search-widget.js).
  window.insSearchWidget = {{ Js::from([
      'regions' => \App\Http\Controllers\InsuranceController::destinationOptions()['regions'],
      'countries' => \App\Http\Controllers\InsuranceController::destinationOptions()['countries'],
      'maxTravellers' => \App\Services\InsuranceBookingService::MAX_TRAVELLERS,
      'maxDobLimits' => ['min' => today()->subYears(\App\Services\InsuranceBookingService::MAX_AGE + 1)->toDateString(), 'max' => today()->subDay()->toDateString()],
  ]) }};
</script>
@pageScript('partials/insurance-search-widget')
@endpush
@endonce
