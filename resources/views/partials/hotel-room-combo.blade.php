{{-- A "Room Combo" — one TripJack option whose rooms are different room
     types (optionType CRSM/CRCM, e.g. Deluxe Double + Deluxe Triple for 5
     guests). Shown like TripJack's portal: each room on its own line with
     its share of the price, then the combo's total and one Select Combo.
     TripJack prices the combo as a whole; each room's line is an even split,
     as on TripJack's portal. Needs: $option, $hotel, $photoList, $nights,
     $roomCount, $checkIn, $checkOut, $adults, $children. --}}
@php
  $pricing = $option['pricing'] ?? [];
  $cancellation = $option['cancellation'] ?? [];
  $compliance = $option['compliance'] ?? [];
  $isRefundable = $cancellation['isRefundable'] ?? false;
  $freeUntil = !empty($cancellation['freeCancelUntil']) ? \Illuminate\Support\Carbon::parse($cancellation['freeCancelUntil'])->setTimezone('Asia/Kolkata') : null;
  $mealBasis = $option['mealBasis'] ?? 'Room Only';
  $customerPrice = $pricing['customerPrice'] ?? 0;
  $currency = $pricing['currency'] ?? 'INR';
  $comboRooms = collect($option['roomInfo'] ?? [])->values();
  $perRoom = $customerPrice / max(1, $comboRooms->count());
  $comboGuests = $comboRooms->sum(fn ($r) => (int) ($r['adults'] ?? 0) + (int) ($r['children'] ?? 0));
  $comboName = \App\Support\RoomLabel::forOption($option, 'Room Combo');
  $hotelPhoto = '/assets/images/room-photo-unavailable.svg'; // no photo of this room
  $roomPhoto = function (array $room) use ($hotel, $hotelPhoto) {
      // Exact TripJack room id only when there is one; the name is a fallback
      // just for rooms without an id. Inactive rooms never lend a photo.
      $active = ($hotel->roomTypes ?? collect())->where('is_active', true);
      // TripJack's room id decides (as on TripJack's site); by name only when
      // there is no id, and only if exactly one room has that name.
      $plain = fn ($n) => trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower((string) $n)));
      $sameName = $active->filter(fn ($rt) => $plain($rt->name) === $plain($room['name'] ?? ''));
      $local = ! empty($room['id'])
          ? $active->first(fn ($rt) => (string) $rt->tripjack_room_code === (string) $room['id'])
          : ($sameName->count() === 1 ? $sameName->first() : null);
      $path = $local?->image_path;

      return [$local, $path ? (Str::startsWith($path, ['http://', 'https://']) ? $path : Storage::disk('public')->url($path)) : $hotelPhoto];
  };
  $policyAttrs = fn (bool $refundable) => 'data-cancellation=\''.e(json_encode($cancellation)).'\' data-refundable="'.($refundable ? 'true' : 'false').'" data-room-name="'.e($comboName).'" data-hotel-title="'.e($hotel->title).'" data-checkin="'.e($checkIn ?? '').'" data-checkout="'.e($checkOut ?? '').'" data-price="'.e($customerPrice).'"';
@endphp
<div class="hd-room-group-card hd-combo-card" style="background: var(--dark-2); border: 1px solid rgba(201,168,76,0.25); border-radius: 16px; overflow: hidden; margin-bottom: 24px;">
  <div class="hd-rate-row hd-combo-row"
       data-refundable="{{ $isRefundable ? '1' : '0' }}"
       data-breakfast="{{ preg_match('/breakfast|half board|full board|all inclusive/i', $mealBasis) ? '1' : '0' }}"
       data-pan-required="{{ ($compliance['panRequired'] ?? false) ? '1' : '0' }}"
       data-meal="{{ Str::slug($mealBasis) }}"
       data-search="{{ Str::lower($comboRooms->pluck('name')->implode(' ').' '.$mealBasis.' combo') }}">

    <div class="hd-combo-rooms">
      @foreach($comboRooms as $i => $room)
        @php [$local, $photo] = $roomPhoto($room); @endphp
        @if($i > 0)
          <div class="hd-combo-divider"><span class="hd-combo-badge">Room Combo <em>for {{ $comboGuests }} guests</em></span></div>
        @endif
        <div class="hd-combo-room">
          <img src="{{ $photo }}" alt="{{ $room['name'] ?? 'Room' }}" class="hd-combo-img" loading="lazy">
          <div class="hd-combo-info">
            <h3 class="hd-rate-room-name" style="margin-bottom:6px;">{{ $room['name'] ?? 'Room' }}</h3>
            <div class="hd-rate-title">
              {{ $mealBasis }}
              <span class="sep">|</span>
              <span class="{{ $isRefundable ? 'refundable' : 'non-refundable' }} htl-cancel-policy-trigger" {!! $policyAttrs($isRefundable) !!} style="cursor:pointer; text-decoration:underline; text-underline-offset:3px;" title="Click to view cancellation policy">{{ $isRefundable ? 'Refundable' : 'Non-Refundable' }}</span>
              @if($compliance['panRequired'] ?? false)<span class="sep">|</span> PAN Required @endif
            </div>
            <div class="hd-rate-cancel {{ $isRefundable ? '' : 'non-refundable' }} htl-cancel-policy-trigger" {!! $policyAttrs($isRefundable) !!} title="Click to view cancellation policy">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg>
              <span>@if(! $isRefundable) Non-Refundable @elseif($freeUntil) Free Cancellation before {{ $freeUntil->format('jS M Y, g:i A') }} IST @else Refundable (penalty applies) @endif</span>
            </div>
            <div class="hd-combo-meta">
              {{ ($room['adults'] ?? 0) }} {{ Str::plural('adult', (int) ($room['adults'] ?? 0)) }}@if(($room['children'] ?? 0) > 0), {{ $room['children'] }} {{ Str::plural('child', (int) $room['children']) }}@endif
              @if($local?->bed_type) · {{ $local->bed_type }} @endif
              @if($local?->room_size) · {{ $local->room_size }} @endif
            </div>
          </div>
          <div class="hd-combo-room-price">
            <strong>{{ $currency }} {{ number_format($perRoom) }}</strong>
            <span>Total price for 1 room</span>
          </div>
        </div>
      @endforeach

      @php $optNotes = collect((array) ($option['bookingNotes'] ?? []))->flatten()->merge($option['tariffNotes'] ?? [])->filter(fn ($n) => is_string($n) && trim($n) !== ''); @endphp
      @if($optNotes->isNotEmpty())
        <details style="font-family:'Jost',sans-serif; font-size:11.5px; color:rgba(255,255,255,0.6); margin-top:8px;">
          <summary style="cursor:pointer; color:var(--gold);">Important notes</summary>
          @foreach($optNotes as $note)<p style="margin:6px 0 0;">{!! nl2br(e(strip_tags($note))) !!}</p>@endforeach
        </details>
      @endif
      @if($compliance['passportRequired'] ?? false)
        <div style="font-family:'Jost',sans-serif; font-size:11.5px; color:var(--gold); margin-top:8px;">Passport Required</div>
      @endif
    </div>

    <div class="hd-rate-price hd-combo-total">
      @if(($pricing['customerStrikethrough'] ?? 0) > $customerPrice)
        <div style="font-family:'Jost',sans-serif; font-size:12px; color:rgba(255,255,255,0.35); text-decoration:line-through;">{{ $currency }} {{ number_format($pricing['customerStrikethrough']) }}</div>
      @endif
      <div class="hd-rate-price-per-night">{{ $currency }} {{ number_format($customerPrice / max(1, $nights)) }}/night</div>
      <div class="hd-rate-price-total">{{ $currency }} {{ number_format($customerPrice) }}</div>
      <div class="hd-rate-price-caption">Total price for combo</div>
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
              <span class="hd-room-btn-label-full">Select Combo</span>
              <span class="hd-room-btn-label-short">Book</span>
            </span>
          </button>
        </form>
      @else
        <a href="{{ route('login', ['redirect' => request()->getRequestUri()]) }}" class="hd-room-btn" style="width: 100%; border-radius: 100px; padding: 12px 16px; text-decoration: none;">
          <span class="hd-room-btn-label">Login to Book</span>
        </a>
      @endauth
    </div>
  </div>
</div>
