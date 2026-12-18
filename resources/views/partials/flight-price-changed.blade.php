@php
  // The fare hold runs in the background (guests never see a timer). When it
  // ran out and the same flight's latest fare came back at a different price
  // (FlightController::currentDraft, or the payment page's repriceBooking),
  // this popup shows the change. $priceChange ['old' => ₹, 'new' => ₹], else
  // the session's fare_changed. $continueLabel / $continueId: the payment
  // page opens payment from this button. Hotels pass $changeNote / $backLabel.
  $change = $priceChange ?? session('fare_changed');
  $backUrl = $resultsUrl ?? route('flights.search');
@endphp
@if(is_array($change) && isset($change['old'], $change['new']))
<div class="flt-expired" id="fltPriceChanged" role="alertdialog" aria-modal="true" aria-labelledby="fltPriceChangedTitle">
  <div class="flt-expired-box">
    <div class="flt-expired-icon" aria-hidden="true">&#8377;</div>
    <h2 id="fltPriceChangedTitle">{{ $changeTitle ?? 'Price updated' }}</h2>
    <p>{{ $changeNote ?? 'Airline fares change often, so we checked the latest price for this same flight.' }}</p>
    <div class="flt-price-change">
      <span class="flt-price-old">&#8377;{{ \App\Support\FlightMoney::format($change['old']) }}</span>
      <span class="flt-price-arrow" aria-hidden="true">&rarr;</span>
      <span class="flt-price-new">&#8377;{{ \App\Support\FlightMoney::format($change['new']) }}</span>
    </div>
    <p class="flt-price-kept">Everything you've entered is kept.</p>
    <button type="button" class="flr-submit" id="{{ $continueId ?? 'fltPriceContinue' }}" data-close-price-changed>{{ $continueLabel ?? 'Continue with new price' }}</button>
    <a href="{{ $backUrl }}" class="flt-expired-alt">{{ $backLabel ?? 'Choose another flight' }}</a>
  </div>
</div>
@pageStyle('partials/flight-price-changed')
@pageScript('partials/flight-price-changed')
@endif
