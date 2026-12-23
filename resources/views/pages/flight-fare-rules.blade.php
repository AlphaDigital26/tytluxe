@extends('layouts.frontend')

@section('meta_title', 'Fare Rules — ' . $booking->flight_route . ' | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com" />
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
@pageStyle('pages/flight-fare-rules')
@endpush

@php
  // Plain-language headings for TripJack's policy types, in the order a
  // guest cares about them. Unknown types still show, after these.
  $policyMeta = [
      'CANCELLATION' => ['If you cancel', 'Cancellation fee', '✕'],
      'DATECHANGE' => ['If you change the date', 'Date change fee', '⇄'],
      'NO_SHOW' => ['If you miss the flight', 'No show (after departure)', '⏱'],
      'SEAT_CHARGEABLE' => ['Seat selection', 'Seat charges', '💺'],
  ];
  // Hours from TripJack ("4", "8760") the way TripJack's portal shows them.
  $fmtHours = function ($h) {
      $h = (int) $h;
      return $h >= 720 ? round($h / 24).' days' : $h.' hrs';
  };
  // TripJack's text: "__nls__" is a line break; a trailing "Please Note: …"
  // is a generic disclaimer, shown as a quieter line of its own.
  $cleanText = fn ($t) => trim(preg_replace('/\s+/', ' ', str_replace('__nls__', ' ', (string) $t)));
  $money = fn ($v) => '₹'.\App\Support\FlightMoney::format((float) $v);
@endphp

@section('content')
<div class="fr2-wrap">
  <p class="fr2-eyebrow">Cancellation &amp; Change Policy</p>
  <h1 class="fr2-title">Fare Rules</h1>
  <p class="fr2-sub">{{ $booking->flight_route }} &middot; Booking {{ $booking->reference }}</p>

  @if($fareRuleError)
    <div class="fr2-error">⚠️ {{ $fareRuleError }}</div>
  @elseif($fareRules)
    <div class="fr2-howto">
      <span class="fr2-howto-ic" aria-hidden="true">ⓘ</span>
      <span>Each box shows <b>when</b> the rule applies (time before the flight's departure) and <b>what it costs</b>. Fees are <b>per passenger, per flight</b>.</span>
    </div>

    @foreach($fareRules as $segmentKey => $rule)
      @php
        $tfr = is_array($rule['tfr'] ?? null) ? $rule['tfr'] : [];
        $ordered = collect($policyMeta)->keys()->filter(fn ($k) => ! empty($tfr[$k]))
            ->merge(collect($tfr)->keys()->reject(fn ($k) => isset($policyMeta[$k]) || empty($tfr[$k])))->values();
        $miscLines = collect(is_array($rule['miscInfo'] ?? null) ? $rule['miscInfo'] : [$rule['miscInfo'] ?? null])
            ->filter(fn ($l) => is_string($l) && trim($l) !== '')->map($cleanText);
        [$segFrom, $segTo] = array_pad(explode('-', (string) $segmentKey, 2), 2, '');
      @endphp
      <section class="fr2-section">
        <div class="fr2-seg-head">
          <span class="fr2-seg-route">{{ $segFrom }}@if($segTo) <span class="fr2-seg-arrow">→</span> {{ $segTo }}@endif</span>
          @if(count($fareRules) > 1)<span class="fr2-seg-count">Flight {{ $loop->iteration }} of {{ count($fareRules) }}</span>@endif
        </div>

        @foreach($ordered as $policyType)
          @php [$heading, $sub, $icon] = $policyMeta[$policyType] ?? [ucwords(strtolower(str_replace('_', ' ', $policyType))), null, '•']; @endphp
          <div class="fr2-policy">
            <div class="fr2-policy-head">
              <span class="fr2-policy-ic" aria-hidden="true">{{ $icon }}</span>
              <div>
                <div class="fr2-policy-title">{{ $heading }}</div>
                @if($sub)<div class="fr2-policy-sub">{{ $sub }}</div>@endif
              </div>
            </div>

            @foreach($tfr[$policyType] as $band)
              @php
                $info = $cleanText($band['policyInfo'] ?? '');
                $note = null;
                if (preg_match('/^(.*?)\s*(Please Note:.*)$/i', $info, $m)) { $info = trim($m[1]); $note = trim($m[2]); }
                $hasAmount = isset($band['amount']);
                $airlineFee = (float) ($band['amount'] ?? 0);
                $extraFee = (float) ($band['additionalFee'] ?? 0);
                // Cancellation fees shown ₹100 higher, same as the review page (founder, 2026-12-15); free stays free.
                $ourFee = ($policyType === 'CANCELLATION' && ($airlineFee + $extraFee) > 0) ? 100.0 : 0.0;
                $total = $airlineFee + $extraFee + $ourFee;
                if (isset($band['st'], $band['et'])) {
                    $when = $fmtHours($band['st']).' to '.$fmtHours($band['et']);
                    $whenSub = $policyType === 'NO_SHOW' ? 'from departure' : 'before departure';
                } else {
                    $when = ['BEFORE_DEPARTURE' => 'Before departure', 'AFTER_DEPARTURE' => 'After departure', 'DEFAULT' => 'Any time'][$band['pp'] ?? ''] ?? 'Any time';
                    $whenSub = null;
                }
              @endphp
              <div class="fr2-band">
                <div class="fr2-when">
                  <span class="fr2-when-main">{{ $when }}</span>
                  @if($whenSub)<span class="fr2-when-sub">{{ $whenSub }}</span>@endif
                </div>
                <div class="fr2-what">
                  @if($hasAmount)
                    <span class="fr2-fee {{ $total == 0 ? 'free' : '' }}">{{ $total == 0 ? 'No fee' : $money($total) }}</span>
                    @if($total > 0 && ($extraFee > 0 || $ourFee > 0))
                      <span class="fr2-fee-split">Airline {{ $money($airlineFee) }}@if($extraFee > 0) + additional {{ $money($extraFee) }}@endif @if($ourFee > 0) + service {{ $money($ourFee) }}@endif</span>
                    @endif
                  @else
                    <span class="fr2-fee muted">As per airline</span>
                  @endif
                  @if($info)<p class="fr2-info">{{ $info }}</p>@endif
                  @if($note)<p class="fr2-note">{{ $note }}</p>@endif
                </div>
              </div>
            @endforeach
          </div>
        @endforeach

        @if($ordered->isEmpty() && $miscLines->isEmpty())
          <p class="fr2-empty">The airline hasn't shared a time-based policy for this flight. Contact us before cancelling or changing and we'll check the exact charges for you.</p>
        @endif

        {{-- Doc: with no mini-rule, the airline's plain-text rule comes back under miscInfo; shown whenever present. --}}
        @if($miscLines->isNotEmpty())
          <details class="fr2-misc" @if($ordered->isEmpty()) open @endif>
            <summary>Airline's detailed rules</summary>
            @foreach($miscLines as $line)<p>{{ $line }}</p>@endforeach
          </details>
        @endif
      </section>
    @endforeach

    <div class="fr2-notes">
      <p class="fr2-notes-title">Good to know</p>
      <ul>
        <li>The airline fee is indicative. It depends on when you cancel or change, as per the airline's fare rules.</li>
        <li>Fees shown are per passenger, per flight (sector).</li>
        <li>On a date change you also pay any difference in fare and taxes.</li>
        <li>Apart from airline charges, GST and other applicable charges may be added.</li>
        <li>Fare rules are set by the airline and can change without notice. The exact amount is confirmed when you actually cancel or change.</li>
      </ul>
    </div>
  @else
    <p class="fr2-sub">No fare rules available for this booking.</p>
  @endif

  <a href="{{ route('hotel.booking.confirmation', $booking->reference) }}" class="fr2-back">&larr; Back to Booking</a>
</div>
@endsection
