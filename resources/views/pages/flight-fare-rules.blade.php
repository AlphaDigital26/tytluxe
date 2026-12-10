@extends('layouts.frontend')

@section('meta_title', 'Fare Rules — ' . $booking->flight_route . ' | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com" />
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
@pageStyle('pages/flight-fare-rules')
@endpush

@section('content')
<div class="fr2-wrap">
  <p class="fr2-eyebrow">Cancellation &amp; Change Policy</p>
  <h1 class="fr2-title">Fare Rules</h1>
  <p class="fr2-sub">{{ $booking->flight_route }} &middot; Booking {{ $booking->reference }}</p>

  @if($fareRuleError)
    <div class="fr2-error">⚠️ {{ $fareRuleError }}</div>
  @elseif($fareRules)
    @foreach($fareRules as $segmentKey => $rule)
      <div class="fr2-section">
        <p class="fr2-segment-label">{{ $segmentKey }}</p>
        @forelse(($rule['tfr'] ?? []) as $policyType => $bands)
          <div style="margin-bottom:16px;">
            <div class="fr2-policy-label">{{ ucwords(strtolower(str_replace('_',' ', $policyType))) }}</div>
            @foreach($bands as $band)
              <div class="fr2-band">
                <span>
                  @if(isset($band['st']) && isset($band['et']))
                    {{ $band['st'] }}&ndash;{{ $band['et'] }} hrs before departure
                  @else
                    {{ ['BEFORE_DEPARTURE' => 'Before departure', 'AFTER_DEPARTURE' => 'After departure', 'DEFAULT' => 'Any time'][$band['pp'] ?? ''] ?? ucfirst(strtolower(str_replace('_', ' ', $band['pp'] ?? ''))) }}
                  @endif
                  @if(!empty($band['policyInfo'])) &middot; {{ trim(preg_replace('/\s+/', ' ', str_replace('__nls__', ' ', $band['policyInfo']))) }} @endif
                </span>
                <span>
                  @if(isset($band['amount']))
                    INR {{ number_format($band['amount'] + ($band['additionalFee'] ?? 0)) }}
                  @endif
                </span>
              </div>
            @endforeach
          </div>
        @empty
          {{-- Doc: with no mini-rule from the airline, a plain-text
               ("Cat 16") rule comes back under miscInfo instead. --}}
          @php $miscLines = collect(is_array($rule['miscInfo'] ?? null) ? $rule['miscInfo'] : [$rule['miscInfo'] ?? null])->filter(fn ($l) => is_string($l) && trim($l) !== ''); @endphp
          @forelse($miscLines as $line)
            <p class="fr2-sub" style="margin:0 0 8px;">{{ trim(preg_replace('/\s+/', ' ', str_replace('__nls__', ' ', $line))) }}</p>
          @empty
            <p class="fr2-sub" style="margin:0;">No time-banded policy available for this segment.</p>
          @endforelse
        @endforelse
      </div>
    @endforeach
    <p class="fr2-sub">Charges shown are the airline/TripJack's own fee for that action — exact amounts are confirmed at the time you actually cancel/change.</p>
  @else
    <p class="fr2-sub">No fare rules available for this booking.</p>
  @endif

  <a href="{{ route('hotel.booking.confirmation', $booking->reference) }}" class="fr2-back">&larr; Back to Booking</a>
</div>
@endsection
