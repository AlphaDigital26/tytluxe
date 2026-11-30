@php
  // $expiresAt: unix timestamp when the reviewed fare's TripJack session
  // (Review conditions.st) ends. $resultsUrl: where "Search again" goes.
  $timerUrl = $resultsUrl ?? route('flights.search');
@endphp
@if(! empty($expiresAt))
<div class="flt-timer" id="flrSessionTimer" data-expires="{{ (int) $expiresAt }}" data-now="{{ now()->timestamp }}" role="status" aria-live="off">
  <span class="flt-timer-icon" aria-hidden="true">&#9719;</span>
  <span>Fare held for <b id="flrSessionLeft">--:--</b> &middot; complete your booking before it runs out</span>
</div>

<div class="flt-expired" id="flrSessionExpired" role="alertdialog" aria-modal="true" aria-labelledby="flrSessionExpiredTitle" hidden>
  <div class="flt-expired-box">
    <div class="flt-expired-icon" aria-hidden="true">&#9719;</div>
    <h2 id="flrSessionExpiredTitle">Session Expired</h2>
    <p>The airline only holds a reviewed fare for a limited time, and this one has run out. Prices and seats may have changed — please pick your flight again to see the latest fares.</p>
    <a href="{{ $timerUrl }}" class="flr-submit">Search Again</a>
  </div>
</div>

@pageStyle('partials/flight-session-timer')

@pageScript('partials/flight-session-timer')
@endif
