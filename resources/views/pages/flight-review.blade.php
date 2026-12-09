@extends('layouts.frontend')

@section('meta_title', 'Flight Itinerary | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@push('styles')
@include('partials.flight-booking-styles')
@pageStyle('pages/flight-review')
@endpush

@section('content')
@php
  $fmtDuration = fn ($mins) => $mins ? intdiv((int) $mins, 60).'h '.((int) $mins % 60).'m' : '';
  // Fare-rule time bands arrive in hours ("4"–"96", "96"–"8760").
  $fmtBand = function ($h) {
      $h = (int) $h;
      return $h >= 720 ? round($h / 24).' days' : $h.' hrs';
  };
  $mgmtFee = (float) ($breakdown['management_fee'] ?? 0);
  $mgmtFeeGst = (float) ($breakdown['management_fee_gst'] ?? 0);
  $convenienceFee = max(0, $breakdown['customer_price'] - $breakdown['tripjack_total_price'] - $mgmtFee - $mgmtFeeGst);
  $policyColumns = [
      'CANCELLATION' => ['Cancellation Fee', null],
      'DATECHANGE' => ['Date Change Fee', null],
      'NO_SHOW' => ['No Show Fee', 'Post Departure'],
      'SEAT_CHARGEABLE' => ['Seat Chargeable Fee', null],
  ];
@endphp

@if(! empty($fareAlerts))
<div class="flr-alert-overlay" id="flrAlertOverlay" role="dialog" aria-modal="true" aria-labelledby="flrAlertTitle">
  <div class="flr-alert-modal">
    <h2 class="flr-alert-title" id="flrAlertTitle">Confirm to Proceed</h2>
    <p class="flr-alert-sub">{{ isset($fareAlerts['Fare']) ? 'The fare has changed' : 'Fare details have changed' }} since you searched. Please review the changes below.</p>

    @foreach($fareAlerts as $sector => $rows)
      @if($sector !== 'Fare')<span class="flr-alert-sector">{{ $sector }}</span>@endif
      <table class="flr-alert-table">
        <thead><tr><th></th><th>Old</th><th>New</th></tr></thead>
        <tbody>
          @foreach($rows as $row)
            <tr>
              <td>{{ $row['label'] }}</td>
              <td>{{ $row['old'] }}</td>
              <td class="flr-alert-new">{{ $row['new'] }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    @endforeach

    <div class="flr-alert-actions">
      <a href="{{ $resultsUrl }}" class="flr-alert-back">Back</a>
      <button type="button" class="flr-alert-continue" id="flrAlertContinue">Continue</button>
    </div>
  </div>
</div>
@endif

@include('partials.flight-booking-steps', ['current' => 1])
@include('partials.flight-price-changed', ['resultsUrl' => $resultsUrl ?? null])

<div class="flr-wrap">
  <div>
    @if($errors->any())
    <div class="flr-error">
      @foreach($errors->all() as $error)
        <div>⚠️ {{ $error }}</div>
      @endforeach
    </div>
    @endif

    <div class="flr-section">
      <div class="flr-fd-head">
        <h2>Flight Details</h2>
        <a href="{{ $resultsUrl }}" class="flr-back-link">&lsaquo; Back to Search</a>
      </div>

      @include('partials.flight-trip-cards', ['tripInfos' => $tripInfos, 'context' => $context])

      @if($fareRules)
        <button type="button" class="flr-rules-toggle" id="flrRulesToggle" aria-expanded="false" aria-controls="flrRules">
          <span><span class="flr-rules-toggle-title">Fare Rules</span><span class="flr-rules-toggle-sub">Cancellation, date change &amp; no-show charges</span></span>
          <span id="flrRulesIcon">+</span>
        </button>
        <div class="flr-rules" id="flrRules" hidden>
          @foreach($fareRules as $sector => $rule)
            @php
              $tfr = $rule['tfr'] ?? [];
              $available = array_intersect_key($policyColumns, $tfr);
              // Doc: with no mini-rule from the airline, a plain-text
              // ("Cat 16") rule comes back under miscInfo instead.
              $miscLines = collect(is_array($rule['miscInfo'] ?? null) ? $rule['miscInfo'] : [$rule['miscInfo'] ?? null])
                  ->filter(fn ($l) => is_string($l) && trim($l) !== '')
                  ->map(fn ($l) => trim(preg_replace('/\s+/', ' ', str_replace('__nls__', ' ', $l))));
            @endphp
            @if(! $available && $miscLines->isNotEmpty())
            <div class="flr-rules-block">
              <div class="flr-rules-top"><span class="flr-rules-sector">{{ str_replace('-', ' → ', $sector) }}</span></div>
              <div class="flr-rules-misc">
                @foreach($miscLines as $line)<p>{{ $line }}</p>@endforeach
              </div>
            </div>
            @endif
            @if($available)
            <div class="flr-rules-block">
              <div class="flr-rules-top">
                <span class="flr-rules-sector">{{ str_replace('-', ' → ', $sector) }}</span>
                <p class="flr-rules-hint">* To view charges, click on the fee sections below.</p>
              </div>
              <div class="flr-rules-scroll">
                <table class="flr-rules-table">
                  <thead>
                    <tr>
                      <th class="flr-rules-tf">Time Frame<small>From first scheduled flight departure</small></th>
                      @foreach($available as $key => [$label, $sub])
                        <th><button type="button" class="flr-rules-tab {{ $loop->first ? 'active' : '' }}" data-policy="{{ $key }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}@if($sub)<small>{{ $sub }}</small>@endif</button></th>
                      @endforeach
                    </tr>
                  </thead>
                  @foreach($available as $key => $meta)
                    <tbody data-policy="{{ $key }}" @unless($loop->first) hidden @endunless>
                      @foreach($tfr[$key] as $band)
                        @php
                          // TripJack's text uses "__nls__" as a line break and
                          // often ends with a generic "Please Note: …"
                          // disclaimer — shown as a quieter line of its own.
                          $info = trim(preg_replace('/\s+/', ' ', str_replace('__nls__', ' ', $band['policyInfo'] ?? '')));
                          $note = null;
                          if (preg_match('/^(.*?)\s*(Please Note:.*)$/i', $info, $m)) { $info = trim($m[1]); $note = trim($m[2]); }
                          $total = (float) ($band['amount'] ?? 0) + (float) ($band['additionalFee'] ?? 0);
                        @endphp
                        <tr>
                          @if(isset($band['st'], $band['et']))
                            <td>{{ $fmtBand($band['st']) }} to {{ $fmtBand($band['et']) }}<small>{{ $key === 'NO_SHOW' ? 'from departure' : 'before departure' }}</small></td>
                          @else
                            {{-- Doc: a band is either st/et OR a policy period (pp), never both. --}}
                            <td>{{ ['BEFORE_DEPARTURE' => 'Before departure', 'AFTER_DEPARTURE' => 'After departure', 'DEFAULT' => 'Any time'][$band['pp'] ?? ''] ?? '—' }}</td>
                          @endif
                          <td colspan="{{ count($available) }}">
                            @if(isset($band['amount']))
                              <span class="flr-rules-fee {{ $total == 0 ? 'free' : '' }}">{{ $total == 0 ? 'No fee' : '₹'.number_format($total, 2) }}</span>
                              @if(!empty($band['additionalFee']))<span class="flr-rules-info">Includes &#8377;{{ number_format($band['additionalFee'], 2) }} additional fee</span>@endif
                            @endif
                            @if($info)<span class="flr-rules-info">{{ $info }}</span>@endif
                            @if($note)<span class="flr-rules-note">{{ $note }}</span>@endif
                            @if(! isset($band['amount']) && ! $info && ! $note)&mdash;@endif
                          </td>
                        </tr>
                      @endforeach
                    </tbody>
                  @endforeach
                </table>
              </div>
            </div>
            @endif
          @endforeach
          <div class="flr-rules-notes">
            <span>&#9432;</span>
            <span>The airline fee is indicative and depends on when you cancel or change, as per the airline's fare rules. Fees shown are per passenger, per sector. GST and other applicable charges may be added.</span>
          </div>
          <div class="flr-rules-notes">
            <span>&#9432;</span>
            <span>A management fee of ₹{{ number_format(\App\Services\FlightPricingService::MANAGEMENT_FEE) }} + GST applies to each booking. The ₹{{ number_format(\App\Services\FlightPricingService::MANAGEMENT_FEE) }} management fee is non-refundable in all cases, including free cancellations and flights cancelled by the airline; its GST is refunded.</span>
          </div>
        </div>
      @endif
    </div>
  </div>

  <aside class="flr-summary">
    <h3>Fare Summary</h3>
    <p class="flr-sum-pax">{{ $context['adults'] }} Adult{{ $context['adults'] > 1 ? 's' : '' }}@if($context['children']), {{ $context['children'] }} Child{{ $context['children'] > 1 ? 'ren' : '' }}@endif@if($context['infants']), {{ $context['infants'] }} Infant{{ $context['infants'] > 1 ? 's' : '' }}@endif &middot; {{ ucwords(strtolower(str_replace('_', ' ', $context['cabinClass']))) }}</p>

    <div class="flr-sum-row"><span>Base fare</span><span>&#8377;{{ number_format($breakdown['base_fare'], 2) }}</span></div>
    <div class="flr-sum-row">
      <span><button type="button" class="flr-sum-toggle" id="flrTaxToggle" aria-expanded="false" aria-controls="flrTaxBreakdown">Taxes and fees</button></span>
      <span>&#8377;{{ number_format($breakdown['airline_taxes'] + $convenienceFee + $mgmtFee + $mgmtFeeGst, 2) }}</span>
    </div>
    <div class="flr-sum-sub" id="flrTaxBreakdown" hidden>
      <div><span>Taxes &amp; surcharges</span><span>&#8377;{{ number_format($breakdown['airline_taxes'], 2) }}</span></div>
      <div><span>Convenience fee</span><span>&#8377;{{ number_format($convenienceFee, 2) }}</span></div>
      <div><span>Management fee (non-refundable)</span><span>&#8377;{{ number_format($mgmtFee, 2) }}</span></div>
      <div><span>Management fee tax</span><span>&#8377;{{ number_format($mgmtFeeGst, 2) }}</span></div>
    </div>
    <div class="flr-line total"><span>Amount to Pay</span><span>&#8377;{{ number_format($breakdown['customer_price'], 2) }}</span></div>

    <a href="{{ route('flights.passengers.show', ['booking' => $response['bookingId']]) }}" class="flr-submit">Continue &rarr;</a>
    <p class="flr-note">Seats, extra baggage and meals can be added on the next step.</p>
  </aside>
</div>
@endsection

@push('scripts')
@pageScript('pages/flight-review')
@endpush
