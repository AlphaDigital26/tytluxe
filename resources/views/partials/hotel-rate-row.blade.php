{{-- One rate under a room card. Given: $option, $rowKey (unique on the page),
     $extra (a "More options" rate), $moreCount / $moreId (its hidden extras). --}}
@php
  $extra = $extra ?? false;
  $moreCount = $moreCount ?? 0;
  $pricing = $option['pricing'] ?? [];
  $cancellation = $option['cancellation'] ?? [];
  $compliance = $option['compliance'] ?? [];
  $isRefundable = $cancellation['isRefundable'] ?? false;
  // Zero-penalty slab still open now, parsed as IST by the controller.
  $freeUntil = !empty($cancellation['freeCancelUntil']) ? \Illuminate\Support\Carbon::parse($cancellation['freeCancelUntil'])->setTimezone('Asia/Kolkata') : null;
  $mealBasis = $option['mealBasis'] ?? 'Room Only';
  // Customer-facing price (TripJack's raw price + TYTLUXE markup) — never
  // display pricing['totalPrice'] directly, that's TripJack's raw cost.
  $customerPrice = $pricing['customerPrice'] ?? 0;
  $perNight = $customerPrice / $nights / max(1, $roomCount);
  $rateId = 'hdRate_'.$rowKey;
  $rateTitle = \App\Support\RoomLabel::titleForOption($option, $roomName);
  // TripJack's optionType tells us whether a multi-room
  // booking has the same room+meal across every room (SRSM)
  // or some combination differs (SRCM/CRSM/CRCM) — surfaced
  // as a small badge so guests aren't confused when their
  // rooms/meals don't match each other line-by-line.
  $mixedLabel = match ($option['optionType'] ?? 'SRSM') {
      'SRCM' => 'Mixed Meal Plans',
      'CRSM' => 'Mixed Room Types',
      'CRCM' => 'Mixed Rooms & Meals',
      default => null,
  };
@endphp

<div class="hd-rate-row{{ $extra ? ' hd-rate-extra' : '' }}"
     data-refundable="{{ $isRefundable ? '1' : '0' }}"
     data-breakfast="{{ preg_match('/breakfast|half board|full board|all inclusive/i', $mealBasis) ? '1' : '0' }}"
     data-pan-required="{{ ($compliance['panRequired'] ?? false) ? '1' : '0' }}"
     data-meal="{{ Str::slug($mealBasis) }}"
     data-search="{{ Str::lower($rateTitle.' '.$roomName.' '.$mealBasis) }}">

  <!-- Option Details (Middle Column) -->
  <div style="flex: 1; min-width: 220px; padding-right: 20px;">
    <h3 class="hd-rate-room-name">
      {{ $rateTitle }}
      @if($mixedLabel)
        <span style="display:inline-block; margin-left:8px; vertical-align:middle; font-family:'Jost',sans-serif; font-size:10px; font-weight:700; letter-spacing:0.04em; text-transform:uppercase; color:var(--gold); border:1px solid rgba(201,168,76,0.4); background:rgba(201,168,76,0.08); border-radius:100px; padding:3px 9px;">{{ $mixedLabel }}</span>
      @endif
    </h3>
    @php
      // As on TripJack's site: a short row (meal | refund, one refund line,
      // "View more"); inclusions, notes and the room text sit under View more.
      $policyAttrs = 'data-cancellation=\''.e(json_encode($cancellation)).'\' data-refundable="'.($isRefundable ? 'true' : 'false').'" data-room-name="'.e($roomName).'" data-hotel-title="'.e($hotel->title).'" data-checkin="'.e($checkIn ?? '').'" data-checkout="'.e($checkOut ?? '').'" data-price="'.e($customerPrice ?? 0).'"';
      $optNotes = \App\Support\TripJackNotes::sections($option['bookingNotes'] ?? null, (array) ($option['tariffNotes'] ?? []));
      $rateInclusions = (array) ($option['inclusions'] ?? []);
      $roomText = $localRoom?->description ? trim(strip_tags($localRoom->description)) : '';
      $hasMore = $rateInclusions !== [] || $optNotes !== [] || $roomText !== '';
    @endphp
    <div class="hd-rate-title">
      {{ $mealBasis }}
      <span class="sep">|</span>
      <span class="{{ $isRefundable ? 'refundable' : 'non-refundable' }} htl-cancel-policy-trigger" {!! $policyAttrs !!}
            style="cursor: pointer; text-decoration: underline; text-underline-offset: 3px;"
            title="Click to view cancellation policy">{{ $isRefundable ? 'Refundable' : 'Non-refundable' }}</span>
      @if($compliance['panRequired'] ?? false)
        <span class="sep">|</span> PAN Required
      @endif
    </div>

    <div class="hd-rate-cancel {{ $isRefundable ? '' : 'non-refundable' }} htl-cancel-policy-trigger" {!! $policyAttrs !!} title="Click to view cancellation policy">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg>
      <span>@if(! $isRefundable) Non-refundable @elseif($freeUntil) Free Cancellation Till {{ $freeUntil->format('d M, h:i A') }} @else Refundable (cancellation charges apply) @endif</span>
    </div>

    @if($compliance['passportRequired'] ?? false)
    <div style="font-family: 'Jost', sans-serif; font-size: 11.5px; color: var(--gold); margin-top: 8px;">
      <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right:4px; vertical-align:middle;"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
      Passport Required
    </div>
    @endif

    @if($hasMore)
    <a class="hd-rate-more" data-toggle="{{ $rateId }}">View more</a>
    <div id="{{ $rateId }}" class="hd-rate-details" style="display:none;">
      @if($rateInclusions !== [])
        <h4 class="hd-rate-details-head">Inclusions</h4>
        <ul class="hd-rate-details-list">
          @foreach($rateInclusions as $inc)
            <li>{{ $inc }}</li>
          @endforeach
        </ul>
      @endif
      @if($optNotes !== [])
        {{-- TripJack: booking notes must be shown before booking (also on the review page). --}}
        <h4 class="hd-rate-details-head">Important notes</h4>
        @include('partials.hotel-notes', ['sections' => $optNotes])
      @endif
      @if($roomText !== '')
        <h4 class="hd-rate-details-head">About the room</h4>
        <p class="hd-desc" style="font-size:13px; margin:0;">{{ $roomText }}</p>
      @endif
    </div>
    @endif
  </div>

  <!-- Pricing & Select (Right Column) -->
  <div class="hd-rate-price">
    @if(($pricing['customerStrikethrough'] ?? 0) > $customerPrice)
    <div style="font-family:'Jost',sans-serif; font-size:12px; color:rgba(255,255,255,0.35); text-decoration:line-through;">{{ $pricing['currency'] ?? 'INR' }} {{ number_format($pricing['customerStrikethrough']) }}</div>
    @endif
    <div class="hd-rate-price-per-night">{{ $pricing['currency'] ?? 'INR' }} {{ number_format($perNight) }}{{ $roomCount > 1 ? '/room/night' : '/night' }}</div>
    <div class="hd-rate-price-total">{{ $pricing['currency'] ?? 'INR' }} {{ number_format($customerPrice) }}</div>
    <div class="hd-rate-price-caption">Total price for {{ $roomCount }} room{{ $roomCount > 1 ? 's' : '' }}</div>
    @auth
    <form method="POST" action="{{ route('hotel.review', $hotel->slug) }}" class="hd-select-room-form">
      @csrf
      <input type="hidden" name="option_id" value="{{ $option['optionId'] ?? '' }}">
      <input type="hidden" name="search_token" value="{{ session('tripjack_pricing.'.$hotel->tripjack_hotel_id.'.search_token') }}">
      <input type="hidden" name="check_in" value="{{ $checkIn }}">
      <input type="hidden" name="check_out" value="{{ $checkOut }}">
      <input type="hidden" name="adults" value="{{ $adults }}">
      <input type="hidden" name="children" value="{{ $children }}">
      <input type="hidden" name="rooms" value="{{ $roomCount }}">
      <button type="submit" class="hd-room-btn" style="width: 100%; border-radius: 100px; padding: 12px 16px;">
        <span class="hd-room-btn-spinner"></span>
        <span class="hd-room-btn-label">
          <span class="hd-room-btn-label-full">Select Room</span>
          <span class="hd-room-btn-label-short">Book</span>
        </span>
      </button>
    </form>
    @else
    {{-- Booking requires an account, but browsing/pricing doesn't.
         Linking straight to /login (rather than POSTing to an
         auth-gated route) means the post-login redirect lands
         back on this GET page, not a POST-only URL it can't
         re-submit to. The redirect param sends the guest right
         back to this same hotel + search (dates/guests) after
         logging in, instead of dropping them on the home page. --}}
    <a href="{{ route('login', ['redirect' => $pageUri ?? request()->getRequestUri()]) }}" class="hd-room-btn" style="width: 100%; border-radius: 100px; padding: 12px 16px; text-decoration: none;">
      <span class="hd-room-btn-label">Login to Book</span>
    </a>
    @endauth
    @if($moreCount > 0)
    {{-- As on TripJack: the same offer from other suppliers, costlier. --}}
    <button type="button" class="hd-rate-more-options" data-more="{{ $moreId }}" aria-expanded="false" aria-controls="{{ $moreId }}">
      More options ({{ $moreCount }})
      <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
    </button>
    @endif
  </div>

</div>
