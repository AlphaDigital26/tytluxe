@extends('layouts.frontend')

@section('meta_title', 'Cancel Booking — ' . $booking->flight_route . ' | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@php
  $legs = $legs ?? [];
  $travellers = $travellers ?? [];
  $voidEligibility = $voidEligibility ?? null;
  // Infants can't be cancelled on their own — each goes with its adult.
  $infantPartners = app(\App\Services\FlightBookingService::class)->infantPartners($travellers);
  $selectableTravellers = collect($travellers)->reject(fn ($t) => strtoupper($t['pt'] ?? '') === 'INFANT');
@endphp

@push('styles')
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
@pageStyle('pages/flight-booking-cancel')
@endpush

@section('content')
<div class="cx-wrap">
  <p class="cx-eyebrow">Cancel Booking</p>
  <h1 class="cx-title">Are you sure?</h1>
  <p class="cx-sub">Review your booking before you confirm — this can't be undone.</p>

  @if(session('booking_error'))
  <div class="cx-error">⚠️ {{ session('booking_error') }}</div>
  @endif

  <div class="cx-card">
    <div class="cx-line"><span>Booking Reference</span><span>{{ $booking->reference }}</span></div>
    <div class="cx-line"><span>Route</span><span>{{ $booking->flight_route }}</span></div>
    <div class="cx-line"><span>Departure</span><span>{{ \Illuminate\Support\Carbon::parse($booking->flight_departure_date)->format('d M Y') }}</span></div>
    @if($booking->flight_return_date)
    <div class="cx-line"><span>Return</span><span>{{ \Illuminate\Support\Carbon::parse($booking->flight_return_date)->format('d M Y') }}</span></div>
    @endif
    <div class="cx-line"><span>Amount Paid</span><span>{{ $booking->currency }} {{ \App\Support\FlightMoney::format($booking->total_amount) }}</span></div>
  </div>

  @if($voidEligibility)
  <div class="cx-void-box">
    <div class="cx-void-title">✓ Free Same-Day Cancellation Available</div>
    <p class="cx-void-note">You're still within the airline's free same-day cancellation window — cancel now with no airline charges. You get everything back except the online payment charge and our portal fee of ₹118 per passenger (₹{{ number_format(\App\Support\RefundPolicy::flightCancellationFee(\App\Services\FlightBookingService::bookingPassengers($booking)), 0) }} for this booking).</p>
    <form method="POST" action="{{ route('hotel.booking.cancel', $booking->reference) }}">
      @csrf
      <input type="hidden" name="cancel_scope" value="void">
      <button type="submit" class="cx-void-btn">Cancel for Free (Same-Day)</button>
    </form>
  </div>
  @endif

  <form method="POST" action="{{ route('hotel.booking.cancel', $booking->reference) }}" id="cxForm">
    @csrf
    <input type="hidden" name="cancel_scope" id="cxScope" value="full">

    <div class="cx-scope-card">
      <p class="cx-scope-title">What would you like to cancel?</p>

      <label class="cx-scope-opt">
        <input type="radio" name="cx_scope_radio" value="full" checked>
        <div>
          <div class="cx-scope-opt-label">Entire booking</div>
          <div class="cx-scope-opt-sub">Cancels every traveller on every flight in this booking.</div>
        </div>
      </label>

      @if($selectableTravellers->count() > 1)
      <label class="cx-scope-opt">
        <input type="radio" name="cx_scope_radio" value="travellers">
        <div>
          <div class="cx-scope-opt-label">Specific traveller(s) only</div>
          <div class="cx-scope-opt-sub">Removes only the selected people — everyone else keeps their booking.</div>
        </div>
      </label>
      <div class="cx-sub-picker" id="cxTravellerPicker">
        @foreach($selectableTravellers as $i => $t)
        <label class="cx-check-row">
          <input type="checkbox" name="traveller_indexes[]" value="{{ $i }}">
          <span>
            {{ $t['fN'] ?? '' }} {{ $t['lN'] ?? '' }}
            @isset($infantPartners[$i])
              <span class="cx-scope-opt-sub" style="display:block;">+ infant {{ $travellers[$infantPartners[$i]]['fN'] ?? '' }} {{ $travellers[$infantPartners[$i]]['lN'] ?? '' }} (travels with this adult, so is cancelled too)</span>
            @endisset
          </span>
        </label>
        @endforeach
      </div>
      @endif

      @if(count($legs) > 1)
      <label class="cx-scope-opt">
        <input type="radio" name="cx_scope_radio" value="trip">
        <div>
          <div class="cx-scope-opt-label">Specific flight(s) only</div>
          <div class="cx-scope-opt-sub">Cancels only the selected leg(s) — the rest of your itinerary stays booked.</div>
        </div>
      </label>
      <div class="cx-sub-picker" id="cxTripPicker">
        @foreach($legs as $i => $leg)
        <label class="cx-check-row">
          <input type="checkbox" name="leg_indexes[]" value="{{ $i }}">
          {{ $leg['src'] }} → {{ $leg['dest'] }}, {{ \Illuminate\Support\Carbon::parse($leg['departureDate'])->format('d M Y') }}
        </label>
        @endforeach
      </div>
      @endif
    </div>

    <div class="cx-quote" aria-live="polite">
      <p class="cx-quote-title">Your Refund</p>
      <div id="cxQuoteBody"><p class="cx-quote-msg cx-quote-loading">Checking the airline's current cancellation charges…</p></div>
    </div>

    <p class="cx-refund-note">Once you confirm, we'll submit the request and your refund will be processed automatically to your original payment method as soon as the airline finalises it — this can take a little while.</p>

    <div class="cx-actions">
      <a href="{{ route('hotel.booking.confirmation', $booking->reference) }}" class="cx-btn cx-btn-back">Keep My Booking</a>
      <button type="submit" class="cx-btn cx-btn-confirm" id="cxConfirmBtn">Confirm Cancellation</button>
    </div>
  </form>
</div>
@endsection

@push('scripts')
<script>
  (function () {
    var travellerPicker = document.getElementById('cxTravellerPicker');
    var tripPicker = document.getElementById('cxTripPicker');
    var scopeInput = document.getElementById('cxScope');
    var form = document.getElementById('cxForm');
    var quoteBody = document.getElementById('cxQuoteBody');
    var quoteUrl = @json(route('flights.cancel.quote', $booking->reference));
    var quoteSeq = 0, quoteTimer = null;

    function money(currency, n) {
      // Like FlightMoney::format(): no ".00", but real paise (a refund) are kept.
      var v = Math.round(Number(n) * 100) / 100, digits = Number.isInteger(v) ? 0 : 2;
      return (currency === 'INR' ? '₹' : currency + ' ') + v.toLocaleString('en-IN', { minimumFractionDigits: digits, maximumFractionDigits: digits });
    }
    function showMsg(text, loading) {
      quoteBody.innerHTML = '';
      var p = document.createElement('p');
      p.className = 'cx-quote-msg' + (loading ? ' cx-quote-loading' : '');
      p.textContent = text;
      quoteBody.appendChild(p);
    }
    function row(cls, label, value) {
      return '<div class="cx-quote-row ' + cls + '"><span>' + label + '</span><span>' + value + '</span></div>';
    }

    function fetchQuote() {
      var seq = ++quoteSeq;
      var scope = scopeInput.value;
      var data = new FormData();
      data.append('_token', form.querySelector('input[name="_token"]').value);
      data.append('cancel_scope', scope);
      if (scope === 'travellers') form.querySelectorAll('input[name="traveller_indexes[]"]:checked').forEach(function (c) { data.append('traveller_indexes[]', c.value); });
      if (scope === 'trip') form.querySelectorAll('input[name="leg_indexes[]"]:checked').forEach(function (c) { data.append('leg_indexes[]', c.value); });

      showMsg('Checking the airline\'s current cancellation charges…', true);

      fetch(quoteUrl, { method: 'POST', body: data, headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : { quote: null }; })
        .then(function (res) {
          if (seq !== quoteSeq) return; // a newer selection is already loading
          if (res.empty) {
            showMsg(scope === 'travellers' ? 'Select the traveller(s) to cancel to see your refund.' : 'Select the flight(s) to cancel to see your refund.');
            return;
          }
          var q = res.quote;
          if (!q) {
            showMsg('We couldn\'t fetch the airline\'s current charges right now. Your exact refund will be confirmed once the cancellation is processed.');
            return;
          }
          quoteBody.innerHTML =
            row('charges', 'Other taxes', '− ' + money(q.currency, q.other_taxes)) +
            row('charges', q.fee_label, '− ' + money(q.currency, q.cancellation_fee)) +
            row('refund', 'Refund amount', money(q.currency, q.refund)) +
            '<p class="cx-quote-foot">Other taxes are the airline\'s cancellation charges and the online payment charge, which the payment gateway does not return. The ' + q.fee_label.toLowerCase() + ' is ₹118 per passenger (₹100 + 18% GST). Live quote from the airline as of now — charges can change closer to departure, and the final amount is confirmed when the cancellation completes.</p>';
        })
        .catch(function () {
          if (seq === quoteSeq) showMsg('We couldn\'t fetch the airline\'s current charges right now. Your exact refund will be confirmed once the cancellation is processed.');
        });
    }
    function queueQuote() {
      clearTimeout(quoteTimer);
      quoteTimer = setTimeout(fetchQuote, 350);
    }

    document.querySelectorAll('input[name="cx_scope_radio"]').forEach(function (radio) {
      radio.addEventListener('change', function () {
        scopeInput.value = radio.value;
        if (travellerPicker) travellerPicker.classList.toggle('open', radio.value === 'travellers');
        if (tripPicker) tripPicker.classList.toggle('open', radio.value === 'trip');
        queueQuote();
      });
    });
    form.querySelectorAll('input[name="traveller_indexes[]"], input[name="leg_indexes[]"]').forEach(function (c) {
      c.addEventListener('change', queueQuote);
    });
    fetchQuote();

    document.getElementById('cxForm').addEventListener('submit', function () {
      var btn = document.getElementById('cxConfirmBtn');
      btn.disabled = true;
      btn.textContent = 'Cancelling…';
    });
  })();
</script>
@endpush
