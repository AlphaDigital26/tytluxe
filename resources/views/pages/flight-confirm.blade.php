@extends('layouts.frontend')

@section('meta_title', 'Review Your Booking | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@push('styles')
@include('partials.flight-booking-styles')
@pageStyle('pages/flight-confirm')
@endpush

@section('content')
@php
  $paxCode = ['ADULT' => 'A', 'CHILD' => 'C', 'INFANT' => 'I'];
  $firstDeparture = $tripInfos[0]['sI'][0]['dt'] ?? null;
  $contactPhoneFull = \App\Services\FlightBookingService::phoneFromInput($input['contact_dial_code'] ?? null, (string) ($input['contact_phone'] ?? ''));
  $emergencyPhoneFull = \App\Services\FlightBookingService::phoneFromInput($input['emergency_dial_code'] ?? null, (string) ($input['emergency_phone'] ?? ''));
@endphp

@include('partials.flight-booking-steps', ['current' => 3, 'stepUrls' => [
  1 => route('flights.review.show'),
  2 => route('flights.passengers.show', ['booking' => $bookingId]),
]])
@include('partials.flight-price-changed', ['resultsUrl' => $resultsUrl ?? null])

<div class="flr-wrap">
  <div>
    <h1 class="flc-title">Review Your Booking</h1>

    @if($errors->any())
    <div class="flr-error" role="alert">
      @foreach($errors->all() as $error)
        <div>⚠️ {{ $error }}</div>
      @endforeach
    </div>
    @endif

    <div class="flr-section">
      <div class="flc-head">
        <h2>Flight Details</h2>
      </div>
      @include('partials.flight-trip-cards', ['tripInfos' => $tripInfos, 'context' => $context])
    </div>

    <div class="flr-section">
      <div class="flc-head">
        <h2>Passenger Details ({{ count($travellers) }})</h2>
        <a href="{{ route('flights.passengers.show', ['booking' => $bookingId]) }}" class="flc-edit">Edit &rsaquo;</a>
      </div>
      <table class="flc-table">
        <thead>
          <tr><th class="flc-sr">Sr.</th><th>Name, Age &amp; Passport</th><th>Seat Booking</th><th>Meal &amp; Baggage Preference</th></tr>
        </thead>
        <tbody>
          @foreach($travellers as $i => $t)
            @php
              $age = ($t['dob'] && $firstDeparture) ? \Carbon\Carbon::parse($t['dob'])->diffInYears(\Carbon\Carbon::parse($firstDeparture)) : null;
              $age = $age !== null ? (int) floor($age) : null;
            @endphp
            <tr>
              <td class="flc-sr">{{ $i + 1 }}</td>
              <td data-label="Name, Age &amp; Passport">
                <span class="flc-name">{{ strtoupper($t['name']) }}</span><span class="flc-type" title="{{ ucfirst(strtolower($t['type'])) }}">{{ $paxCode[$t['type']] ?? $t['type'] }}</span>
                @if($t['dob'])
                  <span class="flc-sub">{{ \Carbon\Carbon::parse($t['dob'])->format('d/m/Y') }}@if($age !== null) &middot; {{ $age === 0 ? 'Under 1 yr' : $age.' yrs' }}@endif</span>
                @endif
                @if($t['passport'])
                  <span class="flc-sub">Passport {{ strtoupper($t['passport']) }}@if($t['passportExpiry']) &middot; expires {{ \Carbon\Carbon::parse($t['passportExpiry'])->format('d/m/Y') }}@endif</span>
                  @if($t['passportWarning'] ?? null)
                    <span class="flc-sub" style="color:#e0b34a;" role="note">⚠️ {{ $t['passportWarning'] }}</span>
                  @endif
                @endif
                @if($t['frequentFlyer'])
                  <span class="flc-sub">Frequent flyer {{ strtoupper($t['frequentFlyer']) }}</span>
                @endif
              </td>
              <td data-label="Seat Booking">
                @if($t['seats'])
                  <ul class="flc-list">@foreach($t['seats'] as $line)<li>{{ $line }}</li>@endforeach</ul>
                @else
                  <span class="flc-na">NA</span>
                @endif
              </td>
              <td data-label="Meal &amp; Baggage Preference">
                @if($t['extras'])
                  <ul class="flc-list">@foreach($t['extras'] as $line)<li>{{ $line }}</li>@endforeach</ul>
                @else
                  <span class="flc-na">NA</span>
                @endif
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>

    <div class="flr-section">
      <div class="flc-head">
        <h2>Contact Details</h2>
        <a href="{{ route('flights.passengers.show', ['booking' => $bookingId]) }}" class="flc-edit">Edit &rsaquo;</a>
      </div>
      <div class="flc-contact">
        <div><small>Email</small><span>{{ $input['contact_email'] ?? '' }}</span></div>
        <div><small>Mobile</small><span>{{ $contactPhoneFull }}</span></div>
        @if(! empty($input['emergency_name']))
          <div><small>Emergency Contact</small><span>{{ $input['emergency_name'] }} &middot; {{ $emergencyPhoneFull }}@if(! empty($input['emergency_email'])) &middot; {{ $input['emergency_email'] }}@endif</span></div>
        @endif
        @if(! empty($input['gst_number']))
          <div><small>GST</small><span>{{ strtoupper($input['gst_number']) }} &middot; {{ $input['gst_registered_name'] ?? '' }}</span></div>
        @endif
        @if(! empty($input['special_requests']))
          <div><small>Notes</small><span>{{ $input['special_requests'] }}</span></div>
        @endif
      </div>
    </div>

    <div class="flr-section">
      <form method="POST" action="{{ route('flights.book') }}" id="flcForm">
        @csrf
        <label class="flc-agree {{ $errors->has('accept_terms') ? 'invalid' : '' }}" id="flcAgreeBox">
          <input type="checkbox" name="accept_terms" value="1" id="flcAgree" required>
          <span>I have reviewed my booking and agree to the <a href="{{ route('terms') }}" target="_blank" rel="noopener">Terms of Use</a>, <a href="{{ route('privacy') }}" target="_blank" rel="noopener">Privacy Policy</a> and the airline's fare rules.</span>
        </label>
        <p class="flc-agree-error" id="flcAgreeError" role="alert" @unless($errors->has('accept_terms')) hidden @endunless>Please tick the box above to continue.</p>

        <input type="hidden" name="review_booking_id" value="{{ $bookingId }}">
        <input type="hidden" name="from_review" value="1">
        <input type="hidden" name="intent" id="flcIntent" value="pay">

        <div class="flc-actions">
          <a href="{{ route('flights.passengers.show', ['booking' => $bookingId]) }}" class="flr-submit outline">&laquo; Back</a>
          <span class="flc-spacer"></span>
          <button type="submit" class="flr-submit" data-intent="pay">Proceed to Pay &raquo;</button>
        </div>
      </form>
    </div>
  </div>

  <aside class="flr-summary">
    <h3>Fare Summary</h3>
    <p class="flr-sum-pax">{{ $context['adults'] }} Adult{{ $context['adults'] > 1 ? 's' : '' }}@if($context['children']), {{ $context['children'] }} Child{{ $context['children'] > 1 ? 'ren' : '' }}@endif@if($context['infants']), {{ $context['infants'] }} Infant{{ $context['infants'] > 1 ? 's' : '' }}@endif &middot; {{ ucwords(strtolower(str_replace('_', ' ', $context['cabinClass']))) }}</p>

    <div class="flr-sum-row"><span>Base fare</span><span>&#8377;{{ number_format($summary['base_fare'], 2) }}</span></div>
    <div class="flr-sum-row">
      <span><button type="button" class="flr-sum-toggle" aria-expanded="false" aria-controls="flcTaxBreakdown">Taxes and fees</button></span>
      <span>&#8377;{{ number_format($summary['airline_taxes'] + $summary['convenience_fee'] + $summary['management_fee'] + $summary['management_fee_gst'], 2) }}</span>
    </div>
    <div class="flr-sum-sub" id="flcTaxBreakdown" hidden>
      <div><span>Taxes &amp; surcharges</span><span>&#8377;{{ number_format($summary['airline_taxes'], 2) }}</span></div>
      <div><span>Convenience fee</span><span>&#8377;{{ number_format($summary['convenience_fee'], 2) }}</span></div>
      @if($summary['management_fee'] > 0)
      <div><span>Management fee (non-refundable)</span><span>&#8377;{{ number_format($summary['management_fee'], 2) }}</span></div>
      <div><span>Management fee tax</span><span>&#8377;{{ number_format($summary['management_fee_gst'], 2) }}</span></div>
      @endif
    </div>
    @if($summary['addons'] > 0 || $summary['addon_rows'])
      <div class="flr-sum-row">
        <span><button type="button" class="flr-sum-toggle" aria-expanded="false" aria-controls="flcAddonBreakdown">Add-ons</button></span>
        <span>&#8377;{{ number_format($summary['addons'], 2) }}</span>
      </div>
      <div class="flr-sum-sub" id="flcAddonBreakdown" hidden>
        @foreach($summary['addon_rows'] as $row)
          <div><span>{{ $row['label'] }} &times; {{ $row['count'] }}</span><span>@if($row['amount'] > 0)&#8377;{{ number_format($row['amount'], 2) }}@else Free @endif</span></div>
        @endforeach
      </div>
    @endif
    @php $promoOff = (float) ($promo['applied']['discount'] ?? 0); @endphp
    <div class="flr-sum-row" data-promo-row style="color:#8fd19e;{{ $promoOff > 0 ? '' : ' display:none;' }}">
      <span>Promo code <b data-promo-code>{{ $promo['applied']['code'] ?? '' }}</b></span><span data-promo-amount>&minus; &#8377;{{ number_format($promoOff, 2) }}</span>
    </div>
    <div class="flr-line total"><span>Amount to Pay</span><span data-promo-total>&#8377;{{ number_format($summary['total'] - $promoOff, 2) }}</span></div>

    @include('partials.review-promo')

  </aside>
</div>
@endsection

@push('scripts')
@pageScript('pages/flight-confirm')
@endpush
