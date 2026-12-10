@extends('layouts.frontend')

@section('meta_title', 'Review Your Cab | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@php
  $price = $option['price'];
  $p = $option['policies'] ?? [];
  $pickup = \Illuminate\Support\Carbon::parse($search['pickupAt']);
  $return = $search['returnAt'] ? \Illuminate\Support\Carbon::parse($search['returnAt']) : null;
  $from = $search['origin']['displayAddress'];
  $to = $search['destination']['displayAddress'];
  $free = collect($p['cancellationPolicy'] ?? [])->where('refundPercentage', '>=', 100)->sortBy('minHours')->first();
  $freeUntil = $free ? $pickup->copy()->subHours((int) $free['minHours']) : null;
  $isAirport = $search['journeyType'] === 'airport_transfer';
  // Profiles often hold the full name in "name": don't repeat the surname.
  $lastName = trim((string) $user->last_name);
  $firstName = trim((string) $user->name);
  if ($lastName !== '' && \Illuminate\Support\Str::endsWith(mb_strtolower($firstName), ' '.mb_strtolower($lastName))) {
      $firstName = trim(mb_substr($firstName, 0, -mb_strlen($lastName)));
  }
@endphp

@push('styles')
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&family=Jost:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
@pageStyle('pages/cab-review')
@endpush

@section('content')
<div class="br-hero">
  <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('cabs') }}" class="br-back">&larr; Back to cabs</a>
  <p class="br-eyebrow">Review your cab</p>
  <h1 class="br-title">{{ $option['label'] }} · {{ \App\Services\CabBookingService::JOURNEY_TYPES[$search['journeyType']] ?? 'Cab' }}</h1>
  <p class="br-sub">{{ \App\Services\CabBookingService::shortPlace($from) }} → {{ \App\Services\CabBookingService::shortPlace($to) }} · {{ $pickup->format('D, j M, g:i A') }} · {{ $search['passengers'] }} {{ $search['passengers'] == 1 ? 'passenger' : 'passengers' }}</p>
</div>

@if(session('booking_error'))
  <div class="br-alert" role="alert">{{ session('booking_error') }}</div>
@endif
@if(! $configured)
  <div class="br-alert" role="alert">{{ \App\Support\CabSettings::disabledMessage() }}</div>
@endif

<form method="POST" action="{{ route('cabs.book') }}" class="br-wrap" id="cabBookForm" novalidate>
  @csrf
  <input type="hidden" name="search" value="{{ $searchId }}">
  <input type="hidden" name="cab" value="{{ $option['key'] }}">

  <div>
    {{-- Trip: pickup ●┄┄● drop, with the date --}}
    <section class="br-section ck-trip">
      <div class="ck-trip-head">Cab Booking <span aria-hidden="true">|</span> {{ $return ? 'Round Trip' : 'One Way' }} <span class="ck-type">{{ \App\Services\CabBookingService::JOURNEY_TYPES[$search['journeyType']] ?? 'Cab' }}</span></div>
      <div class="ck-route">
        <div class="ck-end"><div class="br-k">Pickup</div><div class="ck-place">{{ $from }}</div></div>
        <div class="ck-line" aria-hidden="true"><span></span></div>
        <div class="ck-end"><div class="br-k">Drop</div><div class="ck-place">{{ $to }}</div></div>
      </div>
      <div class="ck-dates">
        <span><i class="fa-regular fa-calendar" aria-hidden="true"></i> {{ $pickup->format('j M Y | g:i A') }}</span>
        @if($return)<span><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Return {{ $return->format('j M Y | g:i A') }}</span>@endif
        @if(!empty($search['passengers']))<span><i class="fa-solid fa-user" aria-hidden="true"></i> {{ $search['passengers'] }} {{ $search['passengers'] == 1 ? 'passenger' : 'passengers' }}</span>@endif
      </div>
    </section>

    {{-- The chosen cab --}}
    <section class="br-section ck-cab">
      <div class="ck-cab-img">
        @if($option['vehicleType'])<span class="ck-cab-type">{{ strtoupper($option['vehicleType']) }}</span>@endif
        @if($option['image'])<img src="{{ $option['image'] }}" alt="{{ $option['label'] }}" referrerpolicy="no-referrer">@endif
      </div>
      <div class="ck-cab-info">
        <h2 class="ck-cab-name">{{ $option['label'] }}</h2>
        @if($option['similar'])<div class="br-v-sub">{{ $option['similar'] }}</div>@endif
        <div class="ck-chips">
          <span><i class="fa-solid fa-user" aria-hidden="true"></i> {{ $option['seats'] }} Seats</span>
          <span><i class="fa-solid fa-suitcase-rolling" aria-hidden="true"></i> {{ $option['bags'] }} Bags</span>
          @if(!empty($p['waitingTime']))<span><i class="fa-regular fa-clock" aria-hidden="true"></i> {{ $p['waitingTime'] }}</span>@endif
        </div>
        @if($p)
          <button type="button" class="ck-policy-btn" data-open-policies aria-haspopup="dialog">View policies</button>
          <dialog class="ck-dialog" id="ckPolicies" aria-labelledby="ckPoliciesTitle">
            <div class="ck-dialog-head">
              <h2 id="ckPoliciesTitle">{{ $option['label'] }} · Policies</h2>
              <button type="button" class="ck-dialog-x" data-close-policies aria-label="Close">&times;</button>
            </div>
            @php
              $policyTabs = array_filter([
                  'cancel' => ! empty($p['cancellationPolicy']) ? ['Cancellation', 'fa-rotate-left'] : null,
                  'inc' => ! empty($p['inclusions']) ? ['Included', 'fa-circle-check'] : null,
                  'exc' => ! empty($p['exclusions']) ? ['Not included', 'fa-circle-xmark'] : null,
                  'bag' => ! empty($p['baggagePolicy']) ? ['Luggage', 'fa-suitcase-rolling'] : null,
                  'terms' => ! empty($p['termsAndPolicies']) ? ['Terms', 'fa-file-lines'] : null,
              ]);
              $firstTab = array_key_first($policyTabs);
            @endphp
            <div class="ck-dialog-body">
              <nav class="ck-tabs" role="tablist" aria-orientation="vertical" aria-label="Policy sections">
                @foreach($policyTabs as $key => [$label, $icon])
                  <button type="button" role="tab" id="ckTab-{{ $key }}" aria-controls="ckPane-{{ $key }}" aria-selected="{{ $key === $firstTab ? 'true' : 'false' }}" class="ck-tab {{ $key === $firstTab ? 'on' : '' }}" data-tab="{{ $key }}">
                    <i class="fa-solid {{ $icon }}" aria-hidden="true"></i> {{ $label }}
                  </button>
                @endforeach
              </nav>
              <div class="ck-panes">
                @if(isset($policyTabs['cancel']))
                  <div class="ck-pane" id="ckPane-cancel" role="tabpanel" aria-labelledby="ckTab-cancel" @if($firstTab !== 'cancel') hidden @endif>
                    <h3>Cancellation</h3>
                    <div class="ck-cancel-rows">
                      @foreach(collect($p['cancellationPolicy'])->sortByDesc('minHours') as $c)
                        @php $pct = (float) ($c['refundPercentage'] ?? 0); @endphp
                        <div class="ck-cancel-row"><span>{{ $c['description'] ?? '' }}</span><b class="{{ $pct >= 100 ? 'ok' : ($pct <= 0 ? 'no' : '') }}">{{ rtrim(rtrim(number_format($pct, 2), '0'), '.') }}% refund</b></div>
                      @endforeach
                    </div>
                  </div>
                @endif
                @foreach(['inc' => 'inclusions', 'exc' => 'exclusions', 'bag' => 'baggagePolicy', 'terms' => 'termsAndPolicies'] as $key => $field)
                  @if(isset($policyTabs[$key]))
                    <div class="ck-pane" id="ckPane-{{ $key }}" role="tabpanel" aria-labelledby="ckTab-{{ $key }}" @if($firstTab !== $key) hidden @endif>
                      <h3>{{ $policyTabs[$key][0] }}</h3>
                      <ul class="ck-pane-list ck-{{ $key }}">@foreach($p[$field] as $x)<li>{{ $x }}</li>@endforeach</ul>
                    </div>
                  @endif
                @endforeach
              </div>
            </div>
            <div class="ck-dialog-foot"><button type="button" class="br-submit ck-dialog-ok" data-close-policies>Got it</button></div>
          </dialog>
        @endif
      </div>
      <div class="ck-cab-price">
        <strong>&#8377;{{ number_format($price['total']) }}</strong>
        <span>All-inclusive</span>
      </div>
    </section>

    {{-- Primary traveller --}}
    <section class="br-section">
      <h2>Primary Traveller Details</h2>
      <p class="ck-info"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> We will use your email and phone number to share the cab and driver details before your trip.</p>

      @if($travellers->isNotEmpty())
        <div class="br-field ck-saved">
          <label for="cbSaved">Choose from your travellers list</label>
          <select id="cbSaved">
            <option value="">Search for travellers list…</option>
            @foreach($travellers as $t)
              <option value="{{ $t->id }}" data-first="{{ $t->first_name }}" data-last="{{ $t->last_name }}" data-email="{{ $t->email }}" data-phone="{{ $t->phone }}">{{ trim($t->first_name.' '.$t->last_name) }}</option>
            @endforeach
          </select>
        </div>
      @endif

      <div class="br-row">
        <div class="br-field">
          <label for="cbFirst">First name <span class="ck-req">*</span></label>
          <input id="cbFirst" name="first_name" value="{{ old('first_name', $firstName) }}" autocomplete="given-name" required maxlength="50">
          @error('first_name')<span class="br-field-error">{{ $message }}</span>@enderror
        </div>
        <div class="br-field">
          <label for="cbLast">Last name <span class="ck-req">*</span></label>
          <input id="cbLast" name="last_name" value="{{ old('last_name', $user->last_name) }}" autocomplete="family-name" required maxlength="50">
          @error('last_name')<span class="br-field-error">{{ $message }}</span>@enderror
        </div>
        <div class="br-field">
          <label for="cbEmail">Email address <span class="ck-req">*</span></label>
          <input id="cbEmail" type="email" name="email" value="{{ old('email', $user->email) }}" autocomplete="email" required>
          @error('email')<span class="br-field-error">{{ $message }}</span>@enderror
        </div>
        <div class="br-field">
          <label for="cbPhone">Phone number <span class="ck-req">*</span></label>
          <div class="br-phone">
            <select name="phone_code" aria-label="Country code">
              @foreach(['91' => '🇮🇳 +91', '971' => '🇦🇪 +971', '1' => '🇺🇸 +1', '44' => '🇬🇧 +44', '65' => '🇸🇬 +65', '61' => '🇦🇺 +61', '966' => '🇸🇦 +966', '974' => '🇶🇦 +974'] as $code => $label)
                <option value="{{ $code }}" @selected(old('phone_code', '91') == $code)>{{ $label }}</option>
              @endforeach
            </select>
            <input id="cbPhone" type="tel" name="phone" value="{{ old('phone', $user->phone) }}" autocomplete="tel-national" inputmode="tel" required>
          </div>
          @error('phone')<span class="br-field-error">{{ $message }}</span>@enderror
        </div>
        @if($isAirport)
          <div class="br-field">
            <label for="cbFlight">Flight number <span class="ck-req">*</span></label>
            <input id="cbFlight" name="flight_number" value="{{ old('flight_number') }}" placeholder="Enter flight number, e.g. 6E 2134" maxlength="10" required>
            @error('flight_number')<span class="br-field-error">{{ $message }}</span>@enderror
          </div>
        @endif
        <div class="br-field">
          <label for="cbRequest">Special service request <span class="ck-opt">(optional)</span></label>
          <input id="cbRequest" name="request" value="{{ old('request') }}" placeholder="Enter request, e.g. child seat" maxlength="300">
        </div>
      </div>
      <label class="br-accept ck-save">
        <input type="checkbox" name="save_traveller" value="1" @checked(old('save_traveller'))>
        <span>Add this to my travellers list <span class="ck-opt">(for faster bookings next time)</span></span>
      </label>
    </section>

    {{-- What happens next --}}
    <section class="br-section ck-steps" aria-label="What happens next">
      <ol>
        <li><span class="ck-step">Step 1</span><h3>Booking Confirmed</h3><p>You'll receive your booking confirmation right after the payment.</p></li>
        <li><span class="ck-step">Step 2</span><h3>Cab &amp; Driver Details</h3><p>We'll share your cab and driver details before your trip.</p></li>
        <li><span class="ck-step">Step 3</span><h3>On-Time Pickup</h3><p>Your cab will arrive at the pickup point at the scheduled time. Enjoy your trip!</p></li>
      </ol>
    </section>

    <label class="br-accept ck-confirm">
      <input type="checkbox" name="accept" value="1" @checked(old('accept')) required>
      <span>I confirm that the booking details are accurate, the traveller has agreed to this booking, the cab's policies above and the <a href="{{ route('terms') }}" target="_blank" style="color:var(--gold-light)">Terms &amp; Conditions</a>, and I authorise TYT Luxe to share the traveller's email and phone number with the cab operator for cab and driver details.</span>
    </label>
    @error('accept')<p class="br-field-error" style="margin:-8px 0 12px;">{{ $message }}</p>@enderror
    <div class="ck-pay-row">
      <button type="submit" class="br-submit ck-pay" @disabled(! $configured)>Pay Now &rarr;</button>
    </div>
  </div>

  <aside class="br-summary">
    <h3 class="ck-sum-title">Price Breakup</h3>
    @php
      // TripJack's layout, in whole rupees. Each group is worked out from the
      // one above it, so the lines always add up to the total; the rounding to
      // whole rupees sits inside the service fee.
      $cab = $option['fare'] ?? [];
      $total = (int) round($price['total']);
      $management = (int) round($price['markup']);
      $netFare = (int) round($price['supplier']) + $management;
      $otherFees = $total - $netFare;
      $gst = (int) round($price['gst']);
      $serviceFee = $otherFees - $gst;
      $returnLeg = $return ? (int) round((float) ($cab['backwardFare'] ?? 0) + (float) ($cab['backwardTax'] ?? 0)) : 0;
      if ($return && $returnLeg <= 0) { $returnLeg = (int) round($price['supplier'] / 2); }
      $forwardLeg = $netFare - $management - $returnLeg;
    @endphp
    <div class="br-line ck-strong"><span>Net fare</span><span>&#8377;{{ number_format($netFare) }}</span></div>
    <div class="br-line ck-sub"><span>Forward Trip</span><span>&#8377;{{ number_format($forwardLeg) }}</span></div>
    @if($return)
      <div class="br-line ck-sub"><span>Return Trip</span><span>&#8377;{{ number_format($returnLeg) }}</span></div>
    @endif
    <div class="br-line ck-sub"><span>Management Fee</span><span>&#8377;{{ number_format($management) }}</span></div>
    <div class="br-line ck-strong"><span>Other fees</span><span>&#8377;{{ number_format($otherFees) }}</span></div>
    <div class="br-line ck-sub"><span>Service Fee</span><span>&#8377;{{ number_format($serviceFee) }}</span></div>
    @if($gst > 0)
      <div class="br-line ck-sub"><span>GST</span><span>&#8377;{{ number_format($gst) }}</span></div>
    @endif
    <div class="br-line total"><span>Total amount</span><span>&#8377;{{ number_format($total) }}</span></div>
    @if($freeUntil && $freeUntil->isFuture())
      <div class="br-refund">✓ Free cancellation until {{ $freeUntil->format('D, j M, g:i A') }}</div>
    @endif
    <p class="br-note">Secure payment by Razorpay. If the cab can't be confirmed after you pay, you get a full refund automatically.</p>
  </aside>
</form>
@endsection

@push('scripts')
@pageScript('pages/cab-review')
@endpush
