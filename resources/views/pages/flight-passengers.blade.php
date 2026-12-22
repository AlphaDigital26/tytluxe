@extends('layouts.frontend')

@section('meta_title', 'Passenger Details | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@push('styles')
@include('partials.flight-booking-styles')
@pageStyle('pages/flight-passengers')
@endpush

@section('content')
@php
  $fmtDuration = fn ($mins) => $mins ? intdiv((int) $mins, 60).'h '.((int) $mins % 60).'m' : '';
  $tripBadge = match ($context['tripType']) { 'return' => 'Return', 'multi' => 'Multi-City', default => 'One Way' };
  $totalPax = $context['adults'] + $context['children'] + $context['infants'];
  $firstNameMax = (int) ($conditions['anlm']['fN'] ?? 100);
  $lastNameMax = (int) ($conditions['anlm']['lN'] ?? 100);
  $passportRequired = (bool) ($conditions['pcs']['pm'] ?? $conditions['pm'] ?? false);
  $gstMandatory = (bool) ($conditions['gst']['igm'] ?? false);
  // Review conditions (confirmed live): dc.ida/idm = student / senior ID
  // applicable / mandatory (a STUDENT fare returned both true); iecr =
  // emergency contact required; ipa = PAN applicable.
  $docApplicable = (bool) ($conditions['dc']['ida'] ?? false);
  $docMandatory = (bool) ($conditions['dc']['idm'] ?? false);
  $docLabel = match ($context['fareType'] ?? 'REGULAR') {
      'STUDENT' => 'Student ID Number',
      'SENIOR_CITIZEN' => 'Senior Citizen ID Number',
      default => 'ID Document Number',
  };
  $emergencyRequired = (bool) ($conditions['iecr'] ?? false);
  $panApplicable = (bool) ($conditions['gst']['ipa'] ?? $conditions['ipa'] ?? false);
  $countries = $passportRequired ? require resource_path('data/countries.php') : [];
  $primaryAirlineCode = $tripInfos[0]['sI'][0]['fD']['aI']['code'] ?? null;
  $primaryAirlineName = $tripInfos[0]['sI'][0]['fD']['aI']['name'] ?? $primaryAirlineCode;
  $oldTravellers = old('travellers', []);

  $travelDates = \App\Support\FlightRules::travelDates($tripInfos);
  $travellers = [];
  $typeCounters = ['ADULT' => 0, 'CHILD' => 0, 'INFANT' => 0];
  for ($i = 0; $i < $totalPax; $i++) {
      $type = $i < $context['adults'] ? 'ADULT' : ($i < $context['adults'] + $context['children'] ? 'CHILD' : 'INFANT');
      $n = ++$typeCounters[$type];
      $travellers[] = [
          'idx' => $i,
          'type' => $type,
          'label' => ucfirst(strtolower($type)).' '.$n,
          'chip' => $type.'-'.$n,
          'age' => ['ADULT' => '12+ yrs', 'CHILD' => '2–12 yrs', 'INFANT' => 'Under 2 yrs'][$type],
          'eligible' => $type !== 'INFANT',
          'dobRequired' => $type === 'INFANT' || (bool) ($conditions['dob'][['ADULT' => 'adobr', 'CHILD' => 'cdobr', 'INFANT' => 'idobr'][$type]] ?? false)
              || ($type === 'ADULT' && ($context['fareType'] ?? null) === 'SENIOR_CITIZEN')
              || \App\Support\FlightRules::passportNeedsDob($conditions),
          'dobRange' => $travelDates
              ? \App\Support\FlightRules::dobRange($type, $travelDates[0], $travelDates[1], $context['fareType'] ?? null)
              : ['min' => null, 'max' => now()->subDay()->format('Y-m-d')],
      ];
  }

  // Seat maps per segment, reduced to what the picker needs.
  $seatSegments = [];
  $seatNotes = [];
  $seatMandatoryAny = false;
  foreach ($addonTrips as $trip) {
      $seatMandatoryAny = $seatMandatoryAny || $trip['seatMandatory'];
      foreach ($trip['segments'] as $seg) {
          $map = $seatMaps[$seg['id']] ?? null;
          if (! $map || empty($map['sInfo'])) {
              // Seat Map doc: `nt` explains why a leg has no seat layout.
              if ($map && ! empty($map['nt'])) {
                  $seatNotes[] = ['label' => $seg['label'], 'note' => trim(str_replace('__nls__', ' ', (string) $map['nt']))];
              }
              continue;
          }
          $seatSegments[] = [
              'id' => $seg['id'],
              'label' => $seg['label'],
              'mandatory' => $trip['seatMandatory'],
              'rows' => (int) ($map['sData']['row'] ?? 0),
              'cols' => (int) ($map['sData']['column'] ?? 0),
              'seats' => collect($map['sInfo'])->map(fn ($s) => [
                  'code' => $s['code'],
                  'no' => $s['seatNo'] ?? $s['code'],
                  'r' => (int) ($s['seatPosition']['row'] ?? 0),
                  'c' => (int) ($s['seatPosition']['column'] ?? 0),
                  'amt' => round((float) ($s['amount'] ?? 0), 2),
                  'booked' => (bool) ($s['isBooked'] ?? false),
                  'legroom' => (bool) ($s['isLegroom'] ?? false),
                  'exit' => (bool) ($s['isExitRow'] ?? false),
                  'window' => (bool) ($s['isWindow'] ?? false),
                  'aisle' => (bool) ($s['isAisle'] ?? false),
              ])->values()->all(),
          ];
      }
  }
  $seatMapMissing = $seatMandatoryAny && count($seatSegments) === 0;

  $optionGroups = function (string $type) use ($addonTrips) {
      $groups = [];
      foreach ($addonTrips as $trip) {
          foreach ($trip['segments'] as $seg) {
              if (! empty($seg['options'][$type])) {
                  $groups[] = [
                      'id' => $seg['id'],
                      'label' => $type === 'BAGGAGE' ? $trip['label'] : $seg['label'],
                      'options' => collect($seg['options'][$type])->map(fn ($o, $code) => ['code' => (string) $code] + $o)->values()->all(),
                  ];
              }
          }
      }
      return $groups;
  };
  $baggageGroups = $optionGroups('BAGGAGE');
  $mealGroups = $optionGroups('MEAL');
  $ffGroups = $optionGroups('FASTFORWARD');
  $hasAddons = $seatSegments || $baggageGroups || $mealGroups || $ffGroups || $seatMapMissing || $seatNotes;

  $savedTravellerData = $savedTravellers->map(fn ($t) => [
      'title' => $t->title,
      'first' => $t->first_name,
      'last' => $t->last_name,
      'gender' => $t->gender,
      'dob' => $t->dob?->format('Y-m-d'),
      'passport' => $t->passport_number,
      'passportExpiry' => $t->passport_expiry?->format('Y-m-d'),
      'ffAirline' => $t->frequent_flyer_airline,
      'ffNumber' => $t->frequent_flyer_number,
  ])->values();

  $contactPhone = old('contact_phone', substr(preg_replace('/\D/', '', (string) auth()->user()->phone), -10));
  $mgmtFee = (float) ($breakdown['management_fee'] ?? 0);
  $mgmtFeeGst = (float) ($breakdown['management_fee_gst'] ?? 0);
  $convenienceFee = max(0, $breakdown['customer_price'] - $breakdown['tripjack_total_price'] - $mgmtFee - $mgmtFeeGst);
  $pricingJs = ['tf' => $breakdown['tripjack_total_price'], 'taxes' => $breakdown['airline_taxes']] + \App\Services\FlightPricingService::formula((float) ($breakdown['markup'] ?? 0));
@endphp

@include('partials.flight-booking-steps', ['current' => 2, 'stepOneUrl' => route('flights.review.show')])
@include('partials.flight-price-changed', ['resultsUrl' => $resultsUrl ?? null])

<div class="flr-wrap flp-wrap">
  <div>
    <h1 class="flp-title">Passenger Details</h1>

    @if($errors->any())
    <div class="flr-error" role="alert">
      @foreach($errors->all() as $error)
        <div>⚠️ {{ $error }}</div>
      @endforeach
    </div>
    @endif

    <div class="flp-flights">
      @foreach($tripInfos as $trip)
        @php
          $segs = $trip['sI'] ?? [];
          $first = $segs[0] ?? null;
          $last = $segs ? end($segs) : null;
          $mins = collect($segs)->sum(fn ($s) => (int) ($s['duration'] ?? 0) + (int) ($s['cT'] ?? 0));
          $stopsLabel = count($segs) > 1 ? (count($segs) - 1).' stop'.(count($segs) > 2 ? 's' : '') : 'Non stop';
          $cabin = $trip['totalPriceList'][0]['fd']['ADULT']['cc'] ?? $context['cabinClass'];
        @endphp
        @if($first)
        <div class="flp-flight">
          <img src="https://images.kiwi.com/airlines/64/{{ $first['fD']['aI']['code'] ?? '' }}.png" alt="" onerror="this.style.visibility='hidden'">
          <div class="flp-flight-main">
            <div class="flp-flight-route">{{ $first['da']['code'] }}, {{ $first['da']['city'] ?? '' }} &rarr; {{ $last['aa']['code'] }}, {{ $last['aa']['city'] ?? '' }}<span>{{ ucwords(strtolower($cabin)) }}</span></div>
            <div class="flp-flight-sub">
              <span>&#9992; {{ $first['fD']['aI']['name'] ?? '' }}, {{ collect($segs)->map(fn ($s) => ($s['fD']['aI']['code'] ?? '').' - '.($s['fD']['fN'] ?? ''))->implode(', ') }}</span>
              <span>&#9719; {{ \Carbon\Carbon::parse($first['dt'])->format('g:i A') }} &rarr; {{ \Carbon\Carbon::parse($last['at'])->format('g:i A') }}</span>
              <span>{{ \Carbon\Carbon::parse($first['dt'])->format("D, j M 'y") }} | {{ $stopsLabel }} | {{ $fmtDuration($mins) }}</span>
            </div>
          </div>
          @if($loop->first)<span class="flp-trip-badge">{{ $tripBadge }}</span>@endif
        </div>
        @endif
      @endforeach
    </div>

    <form method="POST" action="{{ route('flights.book') }}" id="flrForm" novalidate>
      @csrf
      <input type="hidden" name="intent" id="flrIntent" value="review">
      <input type="hidden" name="review_booking_id" value="{{ $response['bookingId'] }}">
      <div id="flpAddonInputs"></div>

      <div class="flr-section">
        <h2>Travellers</h2>
        @foreach($travellers as $t)
          @php $i = $t['idx']; $old = $oldTravellers[$i] ?? []; @endphp
          <div class="flp-pax" data-pax="{{ $i }}" data-type="{{ $t['type'] }}">
            <button type="button" class="flp-pax-head" aria-expanded="true" aria-controls="flpPaxBody{{ $i }}">
              <span>{{ $t['label'] }}<small>({{ $t['age'] }})</small></span>
              <span class="flp-chev">&#8963;</span>
            </button>
            <div class="flp-pax-body" id="flpPaxBody{{ $i }}">
              @if($savedTravellerData->isNotEmpty())
              <div class="flr-field flp-lookup">
                <label for="flpLookup{{ $i }}">Traveller List</label>
                <span class="flp-lookup-icon">&#128101;</span>
                <input type="text" id="flpLookup{{ $i }}" class="flp-lookup-input" placeholder="Search from Travellers List" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="flpLookupList{{ $i }}">
                <div class="flp-lookup-list" id="flpLookupList{{ $i }}" role="listbox" hidden></div>
              </div>
              @endif

              <div class="flr-row">
                <div class="flr-field">
                  <label for="flpTitle{{ $i }}">Title</label>
                  <select name="travellers[{{ $i }}][title]" id="flpTitle{{ $i }}" required>
                    {{-- TripJack titles (doc): Mr/Mrs/Ms for adults, Master/Ms
                         for children and infants — "Miss" is only the label. --}}
                    @foreach($t['type'] === 'ADULT' ? ['Mr' => 'Mr', 'Mrs' => 'Mrs', 'Ms' => 'Ms'] : ['Master' => 'Master', 'Ms' => 'Miss'] as $title => $titleLabel)
                      <option value="{{ $title }}" @selected(($old['title'] ?? null) === $title || ($title === 'Ms' && ($old['title'] ?? null) === 'Miss'))>{{ $titleLabel }}</option>
                    @endforeach
                  </select>
                </div>
                <div class="flr-field">
                  <div class="flp-label-row"><label for="flpFirst{{ $i }}">First Name</label><span class="flp-count" data-count-for="flpFirst{{ $i }}">0/{{ $firstNameMax }}</span></div>
                  <input type="text" name="travellers[{{ $i }}][first_name]" id="flpFirst{{ $i }}" value="{{ $old['first_name'] ?? '' }}" maxlength="{{ $firstNameMax }}" required autocomplete="off">
                </div>
                <div class="flr-field">
                  <div class="flp-label-row"><label for="flpLast{{ $i }}">Last Name</label><span class="flp-count" data-count-for="flpLast{{ $i }}">0/{{ $lastNameMax }}</span></div>
                  <input type="text" name="travellers[{{ $i }}][last_name]" id="flpLast{{ $i }}" value="{{ $old['last_name'] ?? '' }}" maxlength="{{ $lastNameMax }}" required autocomplete="off">
                </div>
              </div>

              @if($t['dobRequired'])
              <div class="flr-field" style="max-width:260px;">
                <label for="flpDob{{ $i }}">Date of Birth</label>
                <input type="date" name="travellers[{{ $i }}][dob]" id="flpDob{{ $i }}" value="{{ $old['dob'] ?? '' }}" min="{{ $t['dobRange']['min'] }}" max="{{ $t['dobRange']['max'] }}" required>
              </div>
              @endif

              @if($passportRequired)
              <div class="flr-row flr-row-2">
                <div class="flr-field"><label for="flpPass{{ $i }}">Passport Number</label><input type="text" name="travellers[{{ $i }}][passport_number]" id="flpPass{{ $i }}" value="{{ $old['passport_number'] ?? '' }}" required></div>
                <div class="flr-field">
                  <label for="flpPassNat{{ $i }}">Nationality</label>
                  <select name="travellers[{{ $i }}][passport_nationality]" id="flpPassNat{{ $i }}" required>
                    @php $natSel = $old['passport_nationality'] ?? 'IN'; @endphp
                    <option value="IN" @selected($natSel === 'IN')>India</option>
                    @foreach($countries as $code => $name)
                      @if($code !== 'IN')<option value="{{ $code }}" @selected($natSel === $code)>{{ $name }}</option>@endif
                    @endforeach
                  </select>
                </div>
              </div>
              <div class="flr-row flr-row-2">
                <div class="flr-field"><label for="flpPassIss{{ $i }}">Passport Issue Date</label><input type="date" name="travellers[{{ $i }}][passport_issue_date]" id="flpPassIss{{ $i }}" value="{{ $old['passport_issue_date'] ?? '' }}" max="{{ now()->format('Y-m-d') }}" required></div>
                <div class="flr-field">
                  <label for="flpPassExp{{ $i }}">Passport Expiry</label>
                  {{-- Must last the whole trip (server-checked); under 6 months
                       from departure only warns — see passportValidityWarning(). --}}
                  <input type="date" name="travellers[{{ $i }}][passport_expiry]" id="flpPassExp{{ $i }}" class="flp-pass-exp" value="{{ $old['passport_expiry'] ?? '' }}"
                         min="{{ $travelDates ? $travelDates[1]->format('Y-m-d') : now()->addDay()->format('Y-m-d') }}"
                         @if($travelDates) data-warn-before="{{ $travelDates[0]->copy()->addMonths(\App\Support\FlightRules::PASSPORT_VALIDITY_MONTHS)->format('Y-m-d') }}" @endif
                         aria-describedby="flpPassExpWarn{{ $i }}" required>
                  <p class="flr-note flp-pass-warn" id="flpPassExpWarn{{ $i }}" style="color:#e0b34a; margin-top:6px;" hidden>⚠️ Less than 6 months left from your departure date. Many countries require at least 6 months of passport validity on arrival and the airline can refuse boarding — please check your destination's entry rules.</p>
                </div>
              </div>
              @endif

              @if($docApplicable && $t['type'] !== 'INFANT')
              <div class="flr-field" style="max-width:360px;">
                <label for="flpDoc{{ $i }}">{{ $docLabel }}{{ $docMandatory ? '' : ' (Optional)' }}</label>
                <input type="text" name="travellers[{{ $i }}][document_id]" id="flpDoc{{ $i }}" value="{{ $old['document_id'] ?? '' }}" maxlength="30" autocomplete="off" @if($docMandatory) required @endif>
                <small class="flp-hint">The airline may ask to see this ID at check-in.</small>
              </div>
              @endif

              @if($panApplicable && $t['type'] === 'ADULT')
              <div class="flr-field" style="max-width:260px;">
                <label for="flpPan{{ $i }}">PAN Number{{ $i === 0 ? '' : ' (Optional)' }}</label>
                <input type="text" name="travellers[{{ $i }}][pan]" id="flpPan{{ $i }}" value="{{ $old['pan'] ?? '' }}" maxlength="10" style="text-transform:uppercase;" autocomplete="off" @if($i === 0) required @endif>
              </div>
              @endif

              @if($primaryAirlineCode && $t['eligible'])
              <div class="flp-ff">
                <button type="button" class="flp-ff-toggle" aria-expanded="{{ ! empty($old['frequent_flyer']) ? 'true' : 'false' }}" aria-controls="flpFf{{ $i }}">Frequent Flyer Number (Optional)</button>
                <div class="flp-ff-grid" id="flpFf{{ $i }}" @if(empty($old['frequent_flyer'])) hidden @endif>
                  <div class="flr-field" style="margin-bottom:0;"><label>Airline</label><input type="text" value="{{ $primaryAirlineCode }}" readonly title="{{ $primaryAirlineName }}"></div>
                  <div class="flr-field" style="margin-bottom:0;"><label for="flpFfNo{{ $i }}">FF Number</label><input type="text" name="travellers[{{ $i }}][frequent_flyer]" id="flpFfNo{{ $i }}" value="{{ $old['frequent_flyer'] ?? '' }}" maxlength="20" autocomplete="off"></div>
                </div>
              </div>
              @endif

              <label class="flp-check">
                <input type="checkbox" name="travellers[{{ $i }}][save]" value="1" @checked(! $errors->any() || ! empty($old['save']))>
                Add this to My Travellers List <small>(for faster bookings next time)</small>
              </label>
            </div>
          </div>
        @endforeach
      </div>

      <div class="flr-section">
        <h2>Contact Details</h2>
        <div class="flr-row flr-row-2">
          <div class="flr-field">
            <label for="flpPhone">Mobile Number</label>
            <div class="flp-phone"><input type="text" name="contact_dial_code" class="flp-dial" value="{{ old('contact_dial_code', '+91') }}" inputmode="tel" maxlength="5" pattern="\+?[1-9][0-9]{0,3}" title="Country code, e.g. +91" aria-label="Country code" required autocomplete="tel-country-code"><input type="tel" name="contact_phone" id="flpPhone" value="{{ $contactPhone }}" inputmode="numeric" maxlength="15" required autocomplete="tel-national"></div>
          </div>
          <div class="flr-field">
            <label for="flpEmail">Email ID</label>
            <input type="email" name="contact_email" id="flpEmail" value="{{ old('contact_email', auth()->user()->email) }}" required autocomplete="email">
          </div>
        </div>
        <p class="flr-note" style="margin-top:0;">Your ticket and flight updates will be sent here.</p>
      </div>

      @if($emergencyRequired)
      {{-- The airline needs someone to contact in an emergency (Review's
           conditions.iecr) — sent as the Book request's contactInfo. --}}
      <div class="flr-section">
        <h2>Emergency Contact</h2>
        <div class="flr-row flr-row-2">
          <div class="flr-field">
            <label for="flpEcName">Contact Name</label>
            <input type="text" name="emergency_name" id="flpEcName" value="{{ old('emergency_name') }}" maxlength="60" required autocomplete="off">
          </div>
          <div class="flr-field">
            <label for="flpEcPhone">Mobile Number</label>
            <div class="flp-phone"><input type="text" name="emergency_dial_code" class="flp-dial" value="{{ old('emergency_dial_code', '+91') }}" inputmode="tel" maxlength="5" pattern="\+?[1-9][0-9]{0,3}" title="Country code, e.g. +91" aria-label="Country code" required autocomplete="off"><input type="tel" name="emergency_phone" id="flpEcPhone" value="{{ old('emergency_phone') }}" inputmode="numeric" maxlength="15" required autocomplete="off"></div>
          </div>
        </div>
        <div class="flr-field" style="max-width:420px;margin-bottom:0;">
          <label for="flpEcEmail">Email (Optional)</label>
          <input type="email" name="emergency_email" id="flpEcEmail" value="{{ old('emergency_email') }}" autocomplete="off">
        </div>
        <p class="flr-note">Someone not travelling with you, whom the airline can reach if needed.</p>
      </div>
      @endif

      <div class="flp-extras">
        <button type="button" class="flp-extra-btn" aria-expanded="{{ old('special_requests') ? 'true' : 'false' }}" aria-controls="flpNotes">+ Add Notes (Optional)</button>
        @unless($gstMandatory)
          <button type="button" class="flp-extra-btn" aria-expanded="{{ old('gst_number') ? 'true' : 'false' }}" aria-controls="flpGst">+ Add GST Details (Optional)</button>
        @endunless
      </div>

      <div class="flr-section" id="flpNotes" @unless(old('special_requests')) hidden @endunless>
        <h2>Notes</h2>
        <div class="flr-field" style="margin-bottom:0;">
          <label for="flpNotesInput">Anything we should know? (Optional)</label>
          <textarea name="special_requests" id="flpNotesInput" rows="3" maxlength="500">{{ old('special_requests') }}</textarea>
        </div>
      </div>

      <div class="flr-section" id="flpGst" @unless($gstMandatory || old('gst_number')) hidden @endunless>
        <h2>GST Details {{ $gstMandatory ? '(Required)' : '(Optional)' }}</h2>
        <p style="font-size:12px; color:rgba(255,255,255,0.6); margin:-8px 0 16px;">Booking for work? Add your company's GST details. The airline's GST invoice and ours will carry them, so you can claim the GST.</p>
        <div class="flr-row flr-row-2">
          <div class="flr-field" style="margin-bottom:0;"><label for="flpGstNo">GSTIN</label><input type="text" name="gst_number" id="flpGstNo" value="{{ old('gst_number') }}" maxlength="15" style="text-transform:uppercase;" @if($gstMandatory) required @endif></div>
          <div class="flr-field" style="margin-bottom:0;"><label for="flpGstName">Registered Company Name</label><input type="text" name="gst_registered_name" id="flpGstName" value="{{ old('gst_registered_name') }}" maxlength="35" @if($gstMandatory) required @endif></div>
        </div>
        <div class="flr-field" style="margin:16px 0 0;"><label for="flpGstAddress">Registered Company Address</label><input type="text" name="gst_address" id="flpGstAddress" value="{{ old('gst_address') }}" maxlength="70" placeholder="e.g. 3rd Floor, Surana Supremus, Vesu, Surat, Gujarat 395007" @if($gstMandatory) required @endif></div>
        <p style="font-size:12px; color:rgba(255,255,255,0.6); margin:8px 0 0;">The airline sends the GST invoice to the contact email and mobile above.</p>
      </div>

    </form>
  </div>

  <aside class="flr-summary">
    <h3>Fare Summary</h3>
    <p class="flr-sum-pax">{{ $context['adults'] }} Adult{{ $context['adults'] > 1 ? 's' : '' }}@if($context['children']), {{ $context['children'] }} Child{{ $context['children'] > 1 ? 'ren' : '' }}@endif@if($context['infants']), {{ $context['infants'] }} Infant{{ $context['infants'] > 1 ? 's' : '' }}@endif &middot; {{ ucwords(strtolower(str_replace('_', ' ', $context['cabinClass']))) }}</p>

    @php [$sumBase, $sumTaxes] = \App\Support\FlightMoney::split($breakdown['base_fare'], $breakdown['customer_price']); @endphp
    <div class="flr-sum-row"><span>Base fare</span><span>&#8377;{{ \App\Support\FlightMoney::format($sumBase) }}</span></div>
    <div class="flr-sum-row">
      <span>Taxes and fees</span>
      <span id="flpSumTaxes">&#8377;{{ \App\Support\FlightMoney::format($sumTaxes) }}</span>
    </div>
    <div class="flr-sum-row" id="flpSumAddonsRow" hidden>
      <span><button type="button" class="flr-sum-toggle" aria-expanded="false" aria-controls="flpAddonBreakdown">Add-ons</button></span>
      <span id="flpSumAddons">&#8377;0</span>
    </div>
    <div class="flr-sum-sub" id="flpAddonBreakdown" hidden></div>
    <div class="flr-line total"><span>Amount to Pay</span><span id="flpSumTotal">&#8377;{{ \App\Support\FlightMoney::format($breakdown['customer_price']) }}</span></div>

  </aside>
</div>

{{-- Full page width (not the left column) so the seat map and add-on
     cards have room. Holds no form fields of its own: picks are written as
     hidden inputs into #flpAddonInputs inside #flrForm, and the buttons
     submit that form via the `form` attribute. --}}
<div class="flp-full">
      @if($hasAddons)
      <div class="flr-section" id="flpAddons">
        <h2>Flight Add On</h2>

        @if($seatSegments || $seatMapMissing || $seatNotes)
        <div class="flp-addon" id="flpSeatBlock">
          <h3><span>&#128186;</span> Select Seat</h3>
          @foreach($seatNotes as $sn)
            {{-- A leg without a seat layout, with the airline's reason (`nt`). --}}
            <div class="flp-note-box">Seat selection isn't available for {{ $sn['label'] }}: {{ $sn['note'] }}</div>
          @endforeach
          @if($seatMapMissing)
            <div class="flp-note-box warn">The airline requires a seat for this fare, but the seat map couldn't be loaded. Please refresh this page to try again.</div>
          @elseif(! $seatSegments)
            {{-- Only notes — no leg has a seat map to pick from. --}}
          @else
            <div class="flp-tabs" id="flpSeatTabs"></div>
            <div class="flp-legend" id="flpSeatLegend"></div>
            <div class="flp-seatmap-shell" id="flpSeatShell">
              <button type="button" class="flp-seatmap-arrow prev" id="flpSeatPrev" aria-label="Scroll seats to the front" hidden>&#8249;</button>
              <div class="flp-seatmap-wrap" id="flpSeatWrap"><div class="flp-nose" aria-hidden="true"></div><div class="flp-seatgrid" id="flpSeatGrid"></div></div>
              <button type="button" class="flp-seatmap-arrow next" id="flpSeatNext" aria-label="Scroll seats to the back" hidden>&#8250;</button>
            </div>
            <p class="flp-seatmap-hint">Front of the plane on the left &middot; scroll or drag to see more rows</p>
            <div class="flp-paxchips" id="flpSeatPax"></div>
            <div class="flp-total">Total Seat Fee: <b id="flpSeatTotal">&#8377;0.00</b></div>
            @if($seatMandatoryAny)
              <div class="flp-note-box warn">The airline requires a seat for every traveller on this fare. Free seats are shown in green.</div>
            @endif
            <div class="flp-note-box">* Conditions apply. We'll do our best to honour your seat preference, but for operational reasons the airline can't guarantee it. The seat map may not exactly match the aircraft layout.</div>
          @endif
        </div>
        @endif

        @if($baggageGroups)
        <div class="flp-addon" data-addon="baggage">
          <h3><span>&#129523;</span> Select Baggage <small class="flp-h-note">Optional</small></h3>
          <div class="flp-tabs"></div>
          <div class="flp-paxchips"></div>
          <div class="flp-cards"></div>
          <div class="flp-more"></div>
          <div class="flp-total">Total Baggage Fee: <b class="flp-addon-total">&#8377;0.00</b></div>
        </div>
        @endif

        @if($mealGroups)
        <div class="flp-addon" data-addon="meals">
          <h3><span>&#127869;</span> Select Meal <small class="flp-h-note">Optional · free meals come first</small></h3>
          <div class="flp-tabs"></div>
          <div class="flp-paxchips"></div>
          <div class="flp-tools"></div>
          <div class="flp-cards"></div>
          <div class="flp-more"></div>
          <div class="flp-total">Total Meal Fee: <b class="flp-addon-total">&#8377;0.00</b></div>
        </div>
        @endif

        @if($ffGroups)
        <div class="flp-addon" data-addon="fastforward">
          <h3><span>&#10022;</span> Other Services</h3>
          <div class="flp-tabs"></div>
          <div class="flp-cards"></div>
          <div class="flp-total">Total Fee: <b class="flp-addon-total">&#8377;0.00</b></div>
        </div>
        @endif
      </div>
      @endif

      <div class="flp-actions">
        <a href="{{ route('flights.review.show') }}" class="flr-submit outline">&laquo; Back</a>
        <button type="submit" form="flrForm" class="flr-submit" data-intent="review">Continue &raquo;</button>
      </div>
</div>
@endsection

@push('scripts')
<script>
  // Server values for this page's script (assets/js/pages/flight-passengers.js).
  window.flightPassengersPage = {{ Js::from([
    'travellers' => $travellers,
    'seatSegments' => $seatSegments,
    'groups' => ['baggage' => $baggageGroups, 'meals' => $mealGroups, 'fastforward' => $ffGroups],
    'saved' => $savedTravellerData,
    'old' => $oldTravellers,
    'pricing' => $pricingJs,
  ]) }};
</script>
@pageScript('pages/flight-passengers')
@endpush
