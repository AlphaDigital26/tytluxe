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
  $paxTypeShort = ['ADULT' => 'A', 'CHILD' => 'C', 'INFANT' => 'I'];

  // Each leg's airline, flight number and times, from the saved itinerary
  // (first flight leaving the leg's origin, last one landing at its destination).
  $segments = collect($booking->flight_itinerary['segments'] ?? []);
  $legCards = collect($legs)->map(function ($leg) use ($segments) {
      $date = substr((string) ($leg['departureDate'] ?? ''), 0, 10);
      $first = $segments->first(fn ($s) => ($s['from'] ?? '') === ($leg['src'] ?? '') && substr((string) ($s['departs'] ?? ''), 0, 10) === $date)
          ?? $segments->first(fn ($s) => ($s['from'] ?? '') === ($leg['src'] ?? ''));
      $last = $first ? $segments->filter(fn ($s) => ($s['to'] ?? '') === ($leg['dest'] ?? '') && ($s['arrives'] ?? '') >= ($first['departs'] ?? ''))->first() : null;
      $dep = $first['departs'] ?? ($leg['departureDate'] ?? null);
      $arr = $last['arrives'] ?? null;
      $minutes = ($dep && $arr) ? \Illuminate\Support\Carbon::parse($dep)->diffInMinutes(\Illuminate\Support\Carbon::parse($arr)) : null;

      return [
          'src' => $leg['src'] ?? '', 'dest' => $leg['dest'] ?? '',
          'airline' => $first['airline'] ?? '', 'airlineCode' => $first['airlineCode'] ?? '', 'flightNo' => $first['flightNo'] ?? '',
          'dep' => $dep ? \Illuminate\Support\Carbon::parse($dep) : null,
          'arr' => $arr ? \Illuminate\Support\Carbon::parse($arr) : null,
          'duration' => $minutes ? intdiv((int) $minutes, 60).' hrs '.((int) $minutes % 60).' min' : null,
      ];
  });
@endphp

@push('styles')
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
@pageStyle('pages/flight-booking-cancel')
@endpush

@section('content')
<div class="cx-wrap">
  <p class="cx-eyebrow">Cancel Booking</p>
  <h1 class="cx-title">Cancel your flight</h1>
  <p class="cx-sub">Booking {{ $booking->reference }} &middot; {{ $booking->flight_route }} &middot; Paid {{ $booking->currency }} {{ \App\Support\FlightMoney::format($booking->total_amount) }}</p>

  @if(session('booking_error'))
  <div class="cx-error">⚠️ {{ session('booking_error') }}</div>
  @endif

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
    <input type="hidden" name="cancel_scope" value="custom">

    {{-- 01: which flights and which passengers --}}
    <section class="cx-step">
      <div class="cx-step-head">
        <h2 class="cx-step-title"><span>01</span> Flight details</h2>
        <button type="button" class="cx-pill" id="cxSelectAll">Select all</button>
      </div>

      @foreach($legCards as $i => $leg)
      <label class="cx-leg">
        <input type="checkbox" class="cx-check" name="leg_indexes[]" value="{{ $i }}" checked>
        <span class="cx-leg-body">
          <span class="cx-leg-airline">
            @if($leg['airlineCode'])
              <img src="https://images.kiwi.com/airlines/64/{{ $leg['airlineCode'] }}.png" alt="" width="34" height="34" loading="lazy" onerror="this.style.visibility='hidden'">
            @endif
            <span>
              <b>{{ $leg['airline'] ?: 'Flight '.($i + 1) }}</b>
              @if($leg['flightNo'])<small>{{ $leg['airlineCode'] }}-{{ $leg['flightNo'] }}</small>@endif
            </span>
          </span>
          <span class="cx-leg-route">
            <span><b>{{ $leg['src'] }}</b>@if($leg['dep'])<small>{{ $leg['dep']->format('D d M') }}@if($leg['dep']->format('H:i') !== '00:00') · {{ $leg['dep']->format('H:i') }}@endif</small>@endif</span>
            <span class="cx-leg-plane" aria-hidden="true">✈</span>
            <span><b>{{ $leg['dest'] }}</b>@if($leg['arr'])<small>{{ $leg['arr']->format('D d M') }} · {{ $leg['arr']->format('H:i') }}</small>@endif</span>
          </span>
          @if($leg['duration'])<span class="cx-leg-time">⏱ {{ $leg['duration'] }}</span>@endif
        </span>
      </label>
      @endforeach

      @if($selectableTravellers->isNotEmpty())
      <div class="cx-pax">
        <div class="cx-pax-head">
          <span>Passenger details</span>
          @if($selectableTravellers->count() > 1)<button type="button" class="cx-pill" id="cxSelectAllPax">Select all passengers</button>@endif
        </div>
        <div class="cx-pax-grid">
          @foreach($selectableTravellers as $i => $t)
          <label class="cx-pax-item">
            <input type="checkbox" class="cx-check" name="traveller_indexes[]" value="{{ $i }}" checked>
            <span>
              {{ strtoupper(trim(($t['ti'] ?? '').' '.($t['fN'] ?? '').' '.($t['lN'] ?? ''))) }} <small>({{ $paxTypeShort[strtoupper($t['pt'] ?? 'ADULT')] ?? 'A' }})</small>
              @isset($infantPartners[$i])
                <small class="cx-pax-infant">+ infant {{ $travellers[$infantPartners[$i]]['fN'] ?? '' }} {{ $travellers[$infantPartners[$i]]['lN'] ?? '' }} is cancelled with this adult</small>
              @endisset
            </span>
          </label>
          @endforeach
        </div>
      </div>
      @endif
      <p class="cx-scope-hint" id="cxScopeHint"></p>
    </section>

    <div class="cx-quote" aria-live="polite">
      <p class="cx-quote-title">Your Refund</p>
      <div id="cxQuoteBody"><p class="cx-quote-msg cx-quote-loading">Checking the airline's current cancellation charges…</p></div>
    </div>

    <div class="cx-actions">
      <a href="{{ route('hotel.booking.confirmation', $booking->reference) }}" class="cx-btn cx-btn-back">Go Back</a>
      <button type="submit" class="cx-btn cx-btn-confirm" id="cxConfirmBtn">Proceed to Cancellation →</button>
    </div>

    <div class="cx-disclaimer">
      <p class="cx-disclaimer-title">Please note</p>
      <ul>
        <li>Airline cancellation charges apply as per the fare rules.</li>
        <li>If the airline cancelled your flight or changed its timing, contact us instead for a full refund.</li>
        <li>Your refund goes to your original payment method once the airline finalises the cancellation. This can take a little while.</li>
        <li>Refunds are subject to the airline's cancellation policy and validation.</li>
      </ul>
    </div>
  </form>
</div>
@endsection

@push('scripts')
<script>
  (function () {
    var form = document.getElementById('cxForm');
    var quoteBody = document.getElementById('cxQuoteBody');
    var hint = document.getElementById('cxScopeHint');
    var quoteUrl = @json(route('flights.cancel.quote', $booking->reference));
    var quoteSeq = 0, quoteTimer = null;
    var legBoxes = Array.prototype.slice.call(form.querySelectorAll('input[name="leg_indexes[]"]'));
    var paxBoxes = Array.prototype.slice.call(form.querySelectorAll('input[name="traveller_indexes[]"]'));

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
    function checked(list) { return list.filter(function (c) { return c.checked; }); }
    function everything() {
      return checked(legBoxes).length === legBoxes.length && checked(paxBoxes).length === paxBoxes.length;
    }
    function syncState() {
      var nothing = !checked(legBoxes).length || (paxBoxes.length && !checked(paxBoxes).length);
      var fullOnly = false;
      hint.textContent = nothing ? 'Select at least one flight and one passenger.'
        : everything() ? 'You are cancelling the entire booking.'
        : 'Only the selected flight(s) and passenger(s) will be cancelled. Everything else stays booked.';
      hint.classList.toggle('warn', nothing || fullOnly);
      document.getElementById('cxConfirmBtn').disabled = nothing || fullOnly;
      document.getElementById('cxSelectAll').textContent = everything() ? 'Unselect all' : 'Select all';
      var paxAll = document.getElementById('cxSelectAllPax');
      if (paxAll) paxAll.textContent = checked(paxBoxes).length === paxBoxes.length ? 'Unselect all passengers' : 'Select all passengers';
      form.querySelectorAll('.cx-leg, .cx-pax-item').forEach(function (l) {
        l.classList.toggle('on', !!l.querySelector('input:checked'));
      });
    }

    function fetchQuote() {
      var seq = ++quoteSeq;
      if (!checked(legBoxes).length || (paxBoxes.length && !checked(paxBoxes).length)) {
        showMsg('Select the flight(s) and passenger(s) to cancel to see your refund.');
        return;
      }
      var data = new FormData();
      data.append('_token', form.querySelector('input[name="_token"]').value);
      data.append('cancel_scope', 'custom');
      checked(legBoxes).forEach(function (c) { data.append('leg_indexes[]', c.value); });
      checked(paxBoxes).forEach(function (c) { data.append('traveller_indexes[]', c.value); });

      showMsg('Checking the airline\'s current cancellation charges…', true);

      fetch(quoteUrl, { method: 'POST', body: data, headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : { quote: null }; })
        .then(function (res) {
          if (seq !== quoteSeq) return; // a newer selection is already loading
          if (res.empty) { showMsg('Select the flight(s) and passenger(s) to cancel to see your refund.'); return; }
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
    function changed() {
      syncState();
      clearTimeout(quoteTimer);
      quoteTimer = setTimeout(fetchQuote, 350);
    }

    legBoxes.concat(paxBoxes).forEach(function (c) { c.addEventListener('change', changed); });
    document.getElementById('cxSelectAll').addEventListener('click', function () {
      var on = !everything();
      legBoxes.concat(paxBoxes).forEach(function (c) { c.checked = on; });
      changed();
    });
    var paxAllBtn = document.getElementById('cxSelectAllPax');
    if (paxAllBtn) paxAllBtn.addEventListener('click', function () {
      var on = checked(paxBoxes).length !== paxBoxes.length;
      paxBoxes.forEach(function (c) { c.checked = on; });
      changed();
    });

    syncState();
    fetchQuote();

    form.addEventListener('submit', function () {
      var btn = document.getElementById('cxConfirmBtn');
      btn.disabled = true;
      btn.textContent = 'Cancelling…';
    });
  })();
</script>
@endpush
