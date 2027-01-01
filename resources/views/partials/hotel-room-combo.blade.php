{{-- A "Room Combo" — one TripJack option whose rooms are different room
     types (optionType CRSM/CRCM, e.g. Deluxe Double + Deluxe Triple for 5
     guests). Shown like TripJack's portal: each room on its own line with
     its share of the price, then the combo's total and one Select Combo.
     TripJack prices the combo as a whole; each room's line is an even split,
     as on TripJack's portal. The same combo from other suppliers (costlier)
     goes under "More options", as for single rooms. Needs: $option,
     $comboExtras, $comboKey, $hotel, $nights, $roomCount, $checkIn,
     $checkOut, $adults, $children. --}}
@php
  $comboExtras = $comboExtras ?? collect();
  $comboMoreId = 'hdComboMore_'.($comboKey ?? 0);
@endphp
<div class="hd-room-group-card hd-combo-card" style="background: var(--dark-2); border: 1px solid rgba(201,168,76,0.25); border-radius: 16px; overflow: hidden; margin-bottom: 24px;">
  @include('partials.hotel-combo-row', ['option' => $option, 'extra' => false, 'moreCount' => $comboExtras->count(), 'moreId' => $comboMoreId])
  @if($comboExtras->isNotEmpty())
  <div class="hd-rate-more-list hd-combo-more-list" id="{{ $comboMoreId }}" hidden>
    @foreach($comboExtras as $extraOption)
      @include('partials.hotel-combo-row', ['option' => $extraOption, 'extra' => true, 'moreCount' => 0, 'moreId' => null])
    @endforeach
  </div>
  @endif
</div>
