@extends('layouts.frontend')

@section('meta_title', 'Confirm & Book — ' . $hotel->title . ' | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com" />
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
@pageStyle('pages/hotel-review')
@endpush

@php
  $pricing = $option['pricing'] ?? [];
  // Set by HotelSearchContext::withCustomerPricing() — feeds the
  // management fee lines in the summary.
  $breakdown = $pricing['pricingBreakdown'] ?? [];
  $roomNames = \App\Support\RoomLabel::forOption($option);
  $cancellation = $option['cancellation'] ?? [];
  $isRefundable = $cancellation['isRefundable'] ?? false;

  $checkInDate = \Illuminate\Support\Carbon::parse($draft['check_in'] ?? null);
  $checkOutDate = \Illuminate\Support\Carbon::parse($draft['check_out'] ?? null);
  $nights = max(1, $checkInDate->diffInDays($checkOutDate));
  $totalRooms = count($roomSlots);
  $totalAdults = collect($roomSlots)->sum('adults');
  $totalChildren = collect($roomSlots)->sum('children');

  // Guest sees only the final all-inclusive price — no base/tax
  // breakdown line items on this page.
  $customerPrice = $pricing['customerPrice'] ?? ($pricing['totalPrice'] ?? 0);
@endphp

@php
  // Same guests as the search (child ages + nationality included), so going
  // back re-prices exactly what the guest searched for.
  $backUrl = route('hotel.details', array_filter([
    'slug'        => $hotel->slug,
    'check_in'    => $draft['check_in'] ?? null,
    'check_out'   => $draft['check_out'] ?? null,
    'adults'      => $draft['adults'] ?? null,
    'children'    => $draft['children'] ?? null,
    'rooms'       => $draft['rooms'] ?? null,
    'child_ages'  => ! empty($draft['child_ages']) ? implode(',', $draft['child_ages']) : null,
    'nationality' => $draft['nationality'] ?? null,
    'residence'   => $draft['residence'] ?? null,
    'room_config' => $draft['room_config'] ?? null,
  ]));

  // Per-slot room names (TripJack best practice for CROSS options:
  // "Room 1: Deluxe | Room 2: Standard"), and the hotel's booking notes,
  // which TripJack says must be shown before booking.
  $roomLines = collect($option['roomInfo'] ?? [])->values()->map(fn ($r, $i) => 'Room '.($i + 1).': '.($r['name'] ?? 'Room'))->all();
  $showRoomLines = count($roomLines) > 1;
  // Rules already in "Important Information" below aren't listed twice.
  $noteSections = \App\Support\TripJackNotes::without(
    \App\Support\TripJackNotes::sections($option['bookingNotes'] ?? null, (array) ($option['tariffNotes'] ?? [])),
    $hotel->know_before_you_go, $hotel->special_instructions, $hotel->mandatory_fees
  );

  // A price that moved (when the room was picked, or re-checked before
  // payment) is shown once, as the "Price updated" popup.
  $priceChange = session('hotel_price_changed');
@endphp

@section('content')
<div class="br-hero">
  <a href="{{ $backUrl }}" class="br-back">&larr; Back to hotel</a>

  {{-- Step progress bar -- replaces the orphaned "Step 2 of 3" text --}}
  <div class="tyt-stepper" style="display:flex; align-items:center; gap:0; margin-bottom:28px; font-family:'Jost',sans-serif; font-size:11px; font-weight:600; letter-spacing:0.08em; text-transform:uppercase;">
    <div style="display:flex; align-items:center; gap:8px; color:rgba(255,255,255,0.35);">
      <span style="width:22px; height:22px; border-radius:50%; background:rgba(255,255,255,0.1); border:1px solid rgba(255,255,255,0.2); display:flex; align-items:center; justify-content:center; font-size:10px; flex-shrink:0;">✓</span>
      <span class="tyt-stepper-label">Choose Room</span>
    </div>
    <div class="tyt-stepper-connector" style="flex:1; height:1px; background:rgba(201,168,76,0.3); margin:0 12px; min-width:20px;"></div>
    <div style="display:flex; align-items:center; gap:8px; color:#c9a84c;">
      <span style="width:22px; height:22px; border-radius:50%; background:rgba(201,168,76,0.15); border:1px solid #c9a84c; display:flex; align-items:center; justify-content:center; font-size:10px; font-weight:800; flex-shrink:0;">2</span>
      <span class="tyt-stepper-label">Guest Details</span>
    </div>
    <div class="tyt-stepper-connector" style="flex:1; height:1px; background:rgba(255,255,255,0.1); margin:0 12px; min-width:20px;"></div>
    <div style="display:flex; align-items:center; gap:8px; color:rgba(255,255,255,0.25);">
      <span style="width:22px; height:22px; border-radius:50%; background:rgba(255,255,255,0.04); border:1px solid rgba(255,255,255,0.12); display:flex; align-items:center; justify-content:center; font-size:10px; flex-shrink:0;">3</span>
      <span class="tyt-stepper-label">Payment</span>
    </div>
  </div>

  <h1 class="br-title">Confirm &amp; Book</h1>
  <p class="br-sub">{{ $hotel->title }} — price re-confirmed just now. Enter your details to proceed to payment.</p>
</div>

<div class="br-wrap">
  <div>
    @if(session('booking_error'))
    <div class="br-error">⚠️ {{ session('booking_error') }}</div>
    @endif
    @include('partials.flight-price-changed', ['priceChange' => $priceChange, 'resultsUrl' => $backUrl, 'backLabel' => 'See other rooms', 'changeTitle' => 'The hotel just updated its rate', 'changeNote' => 'Hotel rates change live with availability. We checked again so you pay the exact current price for this same room.', 'continueLabel' => is_array($priceChange) && isset($priceChange['new']) ? 'Continue at ₹'.number_format((float) $priceChange['new'], 2) : null])
    @if($errors->any())
    <div class="br-error" style="flex-direction:column; align-items:flex-start; gap:6px;">
      @foreach($errors->all() as $error)
        <div style="display:flex; gap:8px;"><span>⚠️</span><span>{{ $error }}</span></div>
      @endforeach
    </div>
    @endif

    <form method="POST" action="{{ route('hotel.book', $hotel->slug) }}" id="brBookForm">
      @csrf
      <input type="hidden" name="review_token" value="{{ session('tripjack_booking_draft.review_token') }}">

      @php
        // Prefill from the logged-in guest's own profile so returning
        // guests don't retype everything — old() (a resubmission after a
        // validation error) always wins over the profile default.
        $profilePan = collect(auth()->user()->govt_ids ?? [])->firstWhere('type', 'PAN Card')['number'] ?? null;
        $profilePanName = collect(auth()->user()->govt_ids ?? [])->firstWhere('type', 'PAN Card')['name'] ?? null;
      @endphp

      @php
        // One card per room, as on TripJack's review page: the room's own
        // type (they can differ in a combo) and its guests.
        $roomCards = collect($roomSlots)->values()->map(fn ($slot, $i) => [
            'name' => $option['roomInfo'][$i]['name'] ?? ($option['roomInfo'][0]['name'] ?? ($roomNames ?: 'Room')),
            'adults' => (int) ($slot['adults'] ?? 0),
            'children' => (int) ($slot['children'] ?? 0),
        ]);
        $freeUntil = ! empty($cancellation['freeCancelUntil']) ? \Illuminate\Support\Carbon::parse($cancellation['freeCancelUntil'])->setTimezone('Asia/Kolkata') : null;
        $guestText = fn ($a, $c) => $a.' '.Str::plural('Adult', $a).($c ? ', '.$c.' '.Str::plural('Child', $c) : '');
      @endphp

      <div class="br-section">
        <h2>Review Your Booking</h2>

        <div class="br-trip-strip">
          <div class="br-trip-cell">
            <span class="br-stay-label">Check In</span>
            <span class="br-trip-value">{{ $checkInDate->format('D') }} <b>{{ $checkInDate->format('j M') }}</b> {{ $checkInDate->format('Y') }}</span>
          </div>
          <div class="br-trip-nights"><span>{{ $nights }} {{ Str::plural('Night', $nights) }}</span></div>
          <div class="br-trip-cell">
            <span class="br-stay-label">Check Out</span>
            <span class="br-trip-value">{{ $checkOutDate->format('D') }} <b>{{ $checkOutDate->format('j M') }}</b> {{ $checkOutDate->format('Y') }}</span>
          </div>
          <div class="br-trip-cell br-trip-divided">
            <span class="br-stay-label">Total Rooms</span>
            <span class="br-trip-value"><b>{{ $totalRooms }}</b> {{ Str::plural('Room', $totalRooms) }}</span>
          </div>
          <div class="br-trip-cell br-trip-divided">
            <span class="br-stay-label">Total Guests</span>
            <span class="br-trip-value"><b>{{ $totalAdults + $totalChildren }}</b> {{ Str::plural('Guest', $totalAdults + $totalChildren) }}</span>
          </div>
        </div>

        @if($hotel->check_in_time || $hotel->check_out_time)
        <div class="br-time-strip">
          @if($hotel->check_in_time)<div>Check In <span class="br-time-pill">{{ $hotel->check_in_time }}</span></div>@endif
          @if($hotel->check_out_time)<div>Check Out <span class="br-time-pill">{{ $hotel->check_out_time }}</span></div>@endif
        </div>
        @endif

        @foreach($roomCards as $i => $room)
        <div class="br-room-card br-room-row">
          <div class="br-room-row-name">
            <p class="br-room-name">@if($roomCards->count() > 1)<span class="br-room-no">Room {{ $i + 1 }}</span>@endif{{ $room['name'] }}</p>
            <span class="br-room-guests">({{ $guestText($room['adults'], $room['children']) }})</span>
          </div>
          <div class="br-room-row-plan">
            <p class="br-room-plan">
              <span class="{{ $isRefundable ? 'br-ok' : 'br-no' }}">{{ $isRefundable ? 'Refundable' : 'Non-Refundable' }}</span>
              <span class="sep">|</span> {{ $option['mealBasis'] ?? 'Room Only' }}
            </p>
            @if($isRefundable && $freeUntil)
              <p class="br-room-free">&bull; Free Cancellation Till <b>{{ $freeUntil->format('j M, g:i A') }}</b> IST</p>
            @elseif($isRefundable)
              <p class="br-room-free">&bull; Refundable (cancellation charges apply)</p>
            @else
              <p class="br-room-free no">&bull; No refund on cancellation</p>
            @endif
          </div>
        </div>
        @endforeach
      </div>

      <div class="br-section">
        <div class="br-cancel-toggle" id="brCancelToggle">
          <h2 style="margin-bottom:0;">Cancellation Policy</h2>
          <svg class="chev" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>
        </div>
        <div class="br-cancel-body" id="brCancelBody" style="margin-top:22px;">
          <div id="brCancelBullets" style="display:flex; flex-direction:column; gap:8px; margin-bottom:20px;"></div>
          <div style="margin-bottom:20px;">
            <div id="brCancelBar" style="display:flex; height:36px; border-radius:10px; overflow:hidden;"></div>
            <div id="brCancelTicks" style="display:flex; justify-content:space-between; margin-top:8px; font-family:'Jost',sans-serif; font-size:11px; color:var(--white-60); gap:8px;"></div>
          </div>
          <p id="brCancelExpl" style="font-family:'Jost',sans-serif; font-size:12.5px; color:var(--white-60); margin-bottom:18px; line-height:1.5;"></p>
          <div class="br-cancel-table-wrap">
            <table style="width:100%; border-collapse:collapse; font-family:'Jost',sans-serif; font-size:12.5px; min-width:420px;">
              <thead>
                <tr>
                  <th style="text-align:left; padding:10px 12px; color:var(--gold-light); border-bottom:1px solid rgba(255,255,255,0.1);">Cancellation on or After</th>
                  <th style="text-align:left; padding:10px 12px; color:var(--gold-light); border-bottom:1px solid rgba(255,255,255,0.1);">Cancellation on or Before</th>
                  <th style="text-align:right; padding:10px 12px; color:var(--gold-light); border-bottom:1px solid rgba(255,255,255,0.1);">Cancellation Charges</th>
                </tr>
              </thead>
              <tbody id="brCancelTableBody"></tbody>
            </table>
          </div>
          <p style="font-family:'Jost',sans-serif; font-size:11px; color:var(--white-30); margin-top:14px; line-height:1.6;">
            • No-shows and early check-outs attract the full cancellation charge unless otherwise specified above.
          </p>
        </div>
      </div>

      <div class="br-section">
        <h2>Guest Details</h2>
        @foreach($roomSlots as $ri => $slot)
          @php $count = $slot['adults'] + ($slot['children'] ?? 0); $roomCard = $roomCards[$ri] ?? ['name' => $roomNames ?: 'Room']; @endphp
          <div class="br-guest-room-head">
            <span><b>Room {{ $ri + 1 }} :</b> {{ $roomCard['name'] }}</span>
            <span class="br-guest-room-meal">{{ $option['mealBasis'] ?? 'Room Only' }}</span>
          </div>
          <div class="br-guest-room-pax"><span><b>{{ $slot['adults'] }}</b> {{ Str::plural('Adult', $slot['adults']) }}</span><span class="sep">|</span><span><b>{{ $slot['children'] ?? 0 }}</b> {{ ($slot['children'] ?? 0) == 1 ? 'Child' : 'Children' }}</span></div>
          @for($ti = 0; $ti < $count; $ti++)
            @php $isChild = $ti >= $slot['adults']; @endphp
            <div class="br-traveler">
              <p class="br-traveler-label">Room {{ $ri + 1 }} · {{ $isChild ? 'Child '.($ti - $slot['adults'] + 1) : 'Guest '.($ti + 1) }}@if($ti === 0) <span style="color:var(--gold); font-weight:600;">(Lead Guest)</span>@endif</p>
              @php
                $titleField = "rooms.{$ri}.travelers.{$ti}.title";
                $firstNameField = "rooms.{$ri}.travelers.{$ti}.first_name";
                $lastNameField = "rooms.{$ri}.travelers.{$ti}.last_name";
                $passportField = "rooms.{$ri}.travelers.{$ti}.passport_number";
                $oldTitle = old($titleField);
              @endphp
              @if($savedTravellers->isNotEmpty())
              <div class="br-field" style="margin-bottom:14px;">
                <label>Fill From Saved Traveller</label>
                <select class="br-saved-picker" data-is-child="{{ $isChild ? '1' : '0' }}">
                  <option value="">— Select a saved co-traveller —</option>
                  @foreach($savedTravellers as $saved)
                  <option
                    value="{{ $saved->id }}"
                    data-first-name="{{ $saved->first_name }}"
                    data-last-name="{{ $saved->last_name }}"
                    data-title="{{ $saved->title }}"
                    data-gender="{{ $saved->gender }}"
                    data-passport="{{ $saved->passport_number }}"
                  >{{ $saved->first_name }} {{ $saved->last_name }}@if($saved->relationship) ({{ $saved->relationship }}) @endif</option>
                  @endforeach
                </select>
              </div>
              @endif
              <div class="br-row-3">
                <div class="br-field {{ $errors->has($titleField) ? 'error' : '' }}">
                  <label>Title</label>
                  <select name="rooms[{{ $ri }}][travelers][{{ $ti }}][title]" data-field="title" required>
                    @if($isChild)
                      <option value="Master" {{ $oldTitle === 'Master' ? 'selected' : '' }}>Master</option>
                      <option value="Miss" {{ $oldTitle === 'Miss' ? 'selected' : '' }}>Miss</option>
                    @else
                      <option value="Mr" {{ $oldTitle === 'Mr' ? 'selected' : '' }}>Mr</option>
                      <option value="Mrs" {{ $oldTitle === 'Mrs' ? 'selected' : '' }}>Mrs</option>
                      <option value="Ms" {{ $oldTitle === 'Ms' ? 'selected' : '' }}>Ms</option>
                    @endif
                  </select>
                </div>
                <div class="br-field {{ $errors->has($firstNameField) ? 'error' : '' }}">
                  <label>{{ $ti === 0 ? 'Lead Guest First Name' : 'First Name' }}</label>
                  <input type="text" name="rooms[{{ $ri }}][travelers][{{ $ti }}][first_name]" value="{{ old($firstNameField) }}" data-field="first_name" required>
                </div>
                <div class="br-field {{ $errors->has($lastNameField) ? 'error' : '' }}">
                  <label>Last Name</label>
                  <input type="text" name="rooms[{{ $ri }}][travelers][{{ $ti }}][last_name]" value="{{ old($lastNameField) }}" data-field="last_name" required>
                </div>
              </div>
              @if($passportRequired)
              <div class="br-field {{ $errors->has($passportField) ? 'error' : '' }}">
                <label>Passport Number</label>
                <input type="text" name="rooms[{{ $ri }}][travelers][{{ $ti }}][passport_number]" value="{{ old($passportField) }}" data-field="passport_number" required>
              </div>
              @endif
              <label class="br-save-guest-check">
                <input type="checkbox" name="rooms[{{ $ri }}][travelers][{{ $ti }}][save_to_list]" value="1" {{ old("rooms.{$ri}.travelers.{$ti}.save_to_list") ? 'checked' : '' }}>
                <span>Add this guest to my guest list, for faster booking next time</span>
              </label>
            </div>
          @endfor
        @endforeach
      </div>

      <div class="br-section">
        <h2>Contact Details</h2>
        <p style="font-family:'Jost',sans-serif; font-size:12px; color:var(--white-60); margin:-14px 0 22px;">Where we'll send your booking confirmation and any updates.</p>
        <div class="br-row">
          <div class="br-field {{ $errors->has('contact_email') ? 'error' : '' }}">
            <label>Email</label>
            <input type="email" name="contact_email" value="{{ old('contact_email', auth()->user()->email) }}" placeholder="you@email.com" required>
          </div>
          <div class="br-field {{ $errors->has('contact_phone') ? 'error' : '' }}">
            <label>Phone / WhatsApp</label>
            {{-- Country code from TripJack's Nationalities list (dialCode) —
                 sent to the hotel as deliveryInfo.code; was always +91. --}}
            <div class="br-phone">
              @php $dialSel = ltrim((string) old('contact_dial_code', '91'), '+'); @endphp
              <select name="contact_dial_code" aria-label="Country code">
                @foreach($dialCodes as $code => $label)
                  <option value="{{ $code }}" @selected($dialSel === (string) $code)>{{ $label }}</option>
                @endforeach
              </select>
              <input type="tel" name="contact_phone" value="{{ old('contact_phone', auth()->user()->phone) }}" placeholder="98765 43210" required>
            </div>
          </div>
        </div>
      </div>

      {{-- PASSTHROUGH / RESELLER GST rate: TripJack requires gstInfo with
           the booking, and only the guest can supply it. Otherwise optional,
           for business travel: printed on our invoice so the company can
           claim the GST. --}}
      <details class="br-section br-gst" @if($gstRequired || old('gst_number') || $errors->has('gst_number') || $errors->has('gst_registered_name')) open @endif>
        <summary><h2>GST Details {{ $gstRequired ? '' : '(Optional)' }}</h2></summary>
        <p style="font-family:'Jost',sans-serif; font-size:12px; color:var(--white-60); margin:12px 0 22px;">
          {{ $gstRequired ? 'This rate is invoiced with GST — please enter the company\'s GST details.' : 'Booking for work? Add your company\'s GST details and we\'ll print them on your invoice so you can claim the GST.' }}
        </p>
        <div class="br-row">
          <div class="br-field {{ $errors->has('gst_number') ? 'error' : '' }}">
            <label>GSTIN</label>
            <input type="text" name="gst_number" value="{{ old('gst_number') }}" placeholder="27ABCDE1234F1Z5" maxlength="15" style="text-transform:uppercase;" @if($gstRequired) required @endif>
          </div>
          <div class="br-field {{ $errors->has('gst_registered_name') ? 'error' : '' }}">
            <label>Registered Company Name</label>
            <input type="text" name="gst_registered_name" value="{{ old('gst_registered_name') }}" maxlength="100" @if($gstRequired) required @endif>
          </div>
        </div>
      </details>

      @if($panRequired)
      @php
        // PAN cards as on TripJack's own form. It starts with ONE PAN that
        // covers every guest (one PAN for the whole booking is the common
        // case); "Add PAN" gives other guests their own, up to one PAN per
        // guest. A corporate PAN always covers everyone.
        $panGuests = [];
        foreach ($roomSlots as $ri => $slot) {
            for ($ti = 0; $ti < $slot['adults'] + ($slot['children'] ?? 0); $ti++) {
                $panGuests[$ri][] = [
                    'key' => "{$ri}-{$ti}",
                    'who' => 'Room '.($ri + 1).' · '.($ti < $slot['adults'] ? 'Adult ' : 'Child ').($ti + 1), // e.g. "Room 2 · Adult 1"
                    'lead' => $ti === 0,
                ];
            }
        }
        $panCards = old('pans');
        if (! is_array($panCards) || $panCards === []) {
            $panCards = [['name' => (string) $profilePanName, 'number' => (string) $profilePan, 'guests' => collect($panGuests)->flatten(1)->pluck('key')->all()]];
        }
        $panType = old('pan_type', 'personal');
      @endphp
      <div class="br-section" id="brPanSection" data-guests="{{ collect($panGuests)->flatten(1)->count() }}">
        <h2>PAN Information</h2>
        <p class="br-pan-intro">This rate needs a PAN. One PAN can cover every guest; use "Add PAN" only if some guests have their own. Each room's lead guest must be on a PAN.</p>
        @php $hotelCountry = trim((string) $hotel->destination?->country); @endphp
        @if($hotelCountry !== '' && strcasecmp($hotelCountry, 'India') !== 0)
        <p class="br-pan-intro" style="color:#e0d6bf;">Needed by Indian tax rules for stays abroad. It's shared only with the hotel supplier and never shown on your voucher.</p>
        @endif

        <div class="br-pan-type" role="radiogroup" aria-label="PAN type">
          <label><input type="radio" name="pan_type" value="personal" @checked($panType !== 'corporate')> Personal PAN</label>
          <label><input type="radio" name="pan_type" value="corporate" @checked($panType === 'corporate')> Corporate PAN</label>
        </div>
        <p class="br-pan-corp-note" @if($panType !== 'corporate') hidden @endif>One company PAN covers every guest on this booking.</p>

        @if($errors->has('pans') || $errors->has('pans.*'))
          <p class="br-pan-error" role="alert">{{ $errors->first('pans') ?: collect($errors->get('pans.*'))->flatten()->first() }}</p>
        @endif

        <div id="brPanList">
          @foreach(array_values($panCards) as $k => $pan)
            @include('partials.hotel-pan-card', ['k' => $k, 'pan' => $pan, 'panGuests' => $panGuests])
          @endforeach
        </div>
        <button type="button" class="br-pan-add" id="brPanAdd" @if($panType === 'corporate') hidden @endif>+ Add PAN</button>
        <template id="brPanTpl">@include('partials.hotel-pan-card', ['k' => '__K__', 'pan' => ['name' => '', 'number' => '', 'guests' => []], 'panGuests' => $panGuests])</template>
        <p class="br-pan-verify-note">Format checked automatically — this is not a government verification.</p>
      </div>
      @endif

      @if($hotel->check_in_time || $hotel->check_out_time || $hotel->know_before_you_go || $hotel->special_instructions || $hotel->mandatory_fees || !empty($hotel->house_rules) || $noteSections !== [])
      <div class="br-section">
        <h2>Important Information</h2>

        @if($hotel->check_in_time || $hotel->check_out_time)
        <div class="br-info-times">
          @if($hotel->check_in_time)
          <div class="br-info-time-item">
            <span class="br-stay-label">Check-In</span>
            <span class="br-stay-value">{{ $hotel->check_in_time }}</span>
          </div>
          @endif
          @if($hotel->check_out_time)
          <div class="br-info-time-item">
            <span class="br-stay-label">Check-Out</span>
            <span class="br-stay-value">{{ $hotel->check_out_time }}@if($hotel->checkout_till) (till {{ $hotel->checkout_till }})@endif</span>
          </div>
          @endif
          @if($hotel->checkin_min_age)
          <div class="br-info-time-item">
            <span class="br-stay-label">Min. Check-In Age</span>
            <span class="br-stay-value">{{ $hotel->checkin_min_age }} years</span>
          </div>
          @endif
        </div>
        @endif

        @if($hotel->know_before_you_go)
        <div class="br-info-block">
          <h4>Know Before You Go</h4>
          {!! $hotel->know_before_you_go !!}
        </div>
        @endif

        @if($hotel->special_instructions)
        <div class="br-info-block">
          <h4>Policies &amp; Check-In Instructions</h4>
          {!! $hotel->special_instructions !!}
        </div>
        @endif

        @if($hotel->mandatory_fees)
        <div class="br-info-block">
          <h4>Fees</h4>
          {!! $hotel->mandatory_fees !!}
        </div>
        @endif

        @if(!empty($hotel->house_rules))
        <div class="br-info-block">
          <h4>House Rules</h4>
          <ul>
            @foreach($hotel->house_rules as $rule => $value)
              <li>{{ Str::title(str_replace('_', ' ', $rule)) }}: {{ is_bool($value) ? ($value ? 'Yes' : 'No') : $value }}</li>
            @endforeach
          </ul>
        </div>
        @endif

        {{-- TripJack's notes for the chosen rate (must be shown before booking);
             anything already listed above is left out. --}}
        @foreach($noteSections as $section)
        <div class="br-info-block">
          <h4>{{ $section['label'] ?? 'More rules for this rate' }}</h4>
          <ul>
            @foreach($section['items'] as $item)<li>{{ $item }}</li>@endforeach
          </ul>
        </div>
        @endforeach
      </div>
      @endif

      <div class="br-section">
        <h2>Special Request</h2>
        <div class="br-field" style="margin-bottom:0;">
          <label>Anything the hotel should know? (Optional)</label>
          <textarea name="special_requests" rows="4" maxlength="500" placeholder="e.g. High floor, early check-in, airport transfer...">{{ old('special_requests') }}</textarea>
        </div>
      </div>

      {{-- Last, so the guest ticks it after reading the rooms, rules and instructions. --}}
      <label class="br-confirm-check br-confirm-box" style="border-top:1px solid rgba(255,255,255,0.07);">
        <input type="checkbox" required>
        <span>I confirm that I have reviewed and agree to proceed with the above selected room(s) category for booking.</span>
      </label>
    </form>
  </div>

  <div class="br-summary">
    <p class="br-summary-hotel">{{ $hotel->destination?->name }}</p>
    <h3>{{ $hotel->title }}</h3>

    @if($roomImage)
    <img src="{{ $roomImage }}" alt="{{ $roomNames ?: 'Room' }}" class="br-summary-img" loading="lazy">
    @endif

    <div class="br-line"><span>Room</span><span>{{ \App\Support\RoomLabel::titleForOption($option, $roomNames ?: 'Room') }}</span></div>
    <div class="br-line"><span>Meal Plan</span><span>{{ $option['mealBasis'] ?? 'Room Only' }}</span></div>
    @php
      $cur = ($pricing['currency'] ?? 'INR') === 'INR' ? '₹' : ($pricing['currency'] ?? 'INR').' ';
      // Client's rule: no "Management fee" line for guests. "Room charges"
      // is TripJack's total (its rate + its MF/MFT, the Gross on TripJack's
      // invoice); "Taxes & fees" is our markup, its GST and the payment
      // charge — the same split as the invoice (Booking::hotelPriceLines).
      $roomBase = (float) ($pricing['totalPrice'] ?? ($pricing['basePrice'] ?? 0));
    @endphp
    @php
      // A code also lowers the payment charge inside taxes & fees (PromoCodeService::paymentChargeSaving).
      $promoOff = (float) ($promo['applied']['discount'] ?? 0);
      $promoSaving = \App\Services\PromoCodeService::paymentChargeSaving('hotel', $promoOff);
    @endphp
    @if($roomBase > 0 && $roomBase < $customerPrice)
    <div class="br-line"><span>Room charges</span><span>{{ $cur }}{{ number_format($roomBase, 2) }}</span></div>
    <div class="br-line"><span>Taxes &amp; fees</span><span data-promo-taxes="{{ $customerPrice - $roomBase }}">{{ $cur }}{{ number_format($customerPrice - $roomBase - $promoSaving, 2) }}</span></div>
    @else
    <div class="br-line"><span>Room &amp; taxes</span><span data-promo-taxes="{{ $customerPrice }}">{{ $cur }}{{ number_format($customerPrice - $promoSaving, 2) }}</span></div>
    @endif
    <div class="br-line" data-promo-row style="color:#8fd19e;{{ $promoOff > 0 ? '' : ' display:none;' }}">
      <span>Promo code <b data-promo-code>{{ $promo['applied']['code'] ?? '' }}</b></span><span data-promo-amount>&minus; {{ $cur }}{{ number_format($promoOff, 2) }}</span>
    </div>
    <div class="br-line total"><span>Total</span><span data-promo-total>{{ $cur }}{{ number_format(\App\Services\PromoCodeService::priceAfter('hotel', $customerPrice, $promoOff), 2) }}</span></div>

    @include('partials.review-promo')

    @if($isRefundable)
    <div class="br-refund htl-cancel-policy-trigger"
         data-cancellation='@json($cancellation)'
         data-refundable="true"
         data-room-name="{{ $roomNames }}"
         data-hotel-title="{{ $hotel->title }}"
         data-checkin="{{ $draft['check_in'] ?? '' }}"
         data-checkout="{{ $draft['check_out'] ?? '' }}"
         data-price="{{ $customerPrice ?? 0 }}"
         title="Click to view Cancellation Policy">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M20 6L9 17l-5-5"/></svg>
      <span>Free cancellation available</span>
      <span style="font-size:11px; opacity:0.85; text-decoration:underline; text-underline-offset:2px;">View Policy ⓘ</span>
    </div>
    @endif

    <p class="br-note">Your booking is confirmed instantly once payment is complete.</p>

    <div class="br-submit-row">
      <button type="submit" form="brBookForm" class="br-submit" id="brSubmitBtn">
        <span class="br-spinner"></span>
        <span class="br-submit-label">Proceed to Pay</span>
      </button>
      <p class="br-submit-note">You'll be redirected to our secure payment partner to complete your booking.</p>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
  // Server values for this page's script (assets/js/pages/hotel-review.js).
  window.hotelReviewPage = {{ Js::from(['policy' => ['cancellation' => $cancellation, 'isRefundable' => $isRefundable, 'checkIn' => $draft['check_in'] ?? '', 'price' => $customerPrice ?? 0]]) }};
</script>
@pageScript('pages/hotel-review')
@endpush
