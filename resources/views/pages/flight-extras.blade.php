@extends('layouts.frontend')

@section('meta_title', 'Add Seats, Meals & Baggage — ' . $booking->flight_route . ' | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com" />
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
@pageStyle('pages/flight-extras')
@endpush

@section('content')
<div class="fx-wrap">
  <p class="fx-eyebrow">Manage Your Flight</p>
  <h1 class="fx-title">Add Seats, Meals &amp; Baggage</h1>
  <p class="fx-sub">{{ $booking->flight_route }} &middot; Booking {{ $booking->reference }}</p>

  @if($errors->any())
    <div class="fx-error">⚠️ {{ $errors->first() }}</div>
  @endif
  @if(session('booking_error'))
    <div class="fx-error">⚠️ {{ session('booking_error') }}</div>
  @endif

  @php
    // Anything the guest can actually pick — baggage (first segment of a
    // journey), a meal not yet added, or a seat map for someone without one.
    $hasAnyOption = collect($tripGroups ?? [])->contains(fn ($g) => collect($g['segments'])->contains(fn ($s, $i) =>
        collect($s['travellers'])->contains(fn ($t) =>
            ($i === 0 && count($t['baggageOptions']))
            || (empty($t['alreadyMeal']) && count($t['mealOptions']))
            || (empty($t['alreadySeat']) && count($s['seatMap']['sInfo'] ?? []))
        )
    ));
  @endphp

  @if(! $hasAnyOption)
    <div class="fx-empty">There's nothing more to add online for this booking — the airline either doesn't offer it here or it has already been added. If you need a seat, meal or extra baggage, please contact us and we'll arrange it with the airline.</div>
  @else
    <form method="POST" action="{{ route('flights.extras.submit', $booking->reference) }}" id="fxForm">
      @csrf

      @foreach($tripGroups as $group)
        @foreach($group['segments'] as $segIdx => $segment)
          <div class="fx-segment">
            <div class="fx-seg-head">
              <div class="fx-seg-airline">
                <img src="https://images.kiwi.com/airlines/64/{{ $segment['airlineCode'] }}.png" onerror="this.onerror=null;this.src='https://ui-avatars.com/api/?name={{ urlencode($segment['airlineName'] ?: $segment['airlineCode']) }}&background=1a1a1a&color=C9A84C&size=64'" alt="">
              </div>
              <div>
                <div class="fx-seg-title">{{ $segment['airlineName'] ?: $segment['airlineCode'] }} {{ $segment['flightNo'] }}</div>
                <div class="fx-seg-sub">{{ $segment['from'] }} &rarr; {{ $segment['to'] }}</div>
              </div>
              <div class="fx-seg-route">
                {{ \Carbon\Carbon::parse($segment['depTime'])->format('D, M j · H:i') }}
              </div>
            </div>

            @foreach($segment['travellers'] as $traveller)
              <div class="fx-traveller">
                <div class="fx-traveller-name">{{ $traveller['name'] }}</div>

                <div class="fx-row">
                  @if($segIdx === 0 && count($traveller['baggageOptions']))
                    <div class="fx-field">
                      <label>Extra Baggage</label>
                      <select name="selections[{{ $segment['id'] }}][{{ $traveller['id'] }}][baggage]">
                        <option value="">No extra baggage</option>
                        @foreach($traveller['baggageOptions'] as $opt)
                          @if(isset($opt['code']))
                            <option value="{{ $opt['code'] }}">{{ $opt['desc'] ?? $opt['code'] }} — &#8377;{{ number_format($opt['amount'] ?? 0) }}</option>
                          @endif
                        @endforeach
                      </select>
                      @if(count($traveller['alreadyBaggage']))
                        <div class="fx-already">✓ Already added: {{ collect($traveller['alreadyBaggage'])->pluck('code')->implode(', ') }}</div>
                      @endif
                    </div>
                  @elseif(count($traveller['baggageOptions']))
                    <div class="fx-field">
                      <label>Extra Baggage</label>
                      <div class="fx-already" style="margin-top:0;color:var(--white-30);">Selected on the first segment applies to this connecting flight too.</div>
                    </div>
                  @endif

                  @if(! empty($traveller['alreadyMeal']))
                    {{-- Doc: a meal can only be added once per pax per segment. --}}
                    <div class="fx-field">
                      <label>Meal</label>
                      <div class="fx-already" style="margin-top:0;">✓ Already added: {{ collect($traveller['alreadyMeal'])->map(fn ($m) => $m['desc'] ?? $m['code'] ?? '')->filter()->implode(', ') ?: 'Meal' }}</div>
                    </div>
                  @elseif(count($traveller['mealOptions']))
                    <div class="fx-field">
                      <label>Meal</label>
                      <select name="selections[{{ $segment['id'] }}][{{ $traveller['id'] }}][meal]">
                        <option value="">No meal</option>
                        @foreach($traveller['mealOptions'] as $opt)
                          @if(isset($opt['code']))
                            <option value="{{ $opt['code'] }}">{{ $opt['desc'] ?? $opt['code'] }} — {{ ($opt['amount'] ?? 0) > 0 ? '₹'.number_format($opt['amount']) : 'Free' }}</option>
                          @endif
                        @endforeach
                      </select>
                    </div>
                  @endif
                </div>

                @if(! empty($traveller['alreadySeat']))
                  {{-- Doc: a seat can only be added once per pax per segment. --}}
                  <div class="fx-already">✓ Seat already booked: {{ collect($traveller['alreadySeat'])->map(fn ($s) => $s['seatNo'] ?? $s['desc'] ?? $s['code'] ?? '')->filter()->implode(', ') ?: 'Seat' }}</div>
                @elseif($segment['seatMap'] && count($segment['seatMap']['sInfo'] ?? []))
                  @php $seatMapId = 'fxSeat_'.$segment['id'].'_'.$traveller['id']; @endphp
                  <span class="fx-seatmap-toggle" data-toggle="{{ $seatMapId }}">Choose a seat &darr;</span>
                  <div class="fx-seatmap" id="{{ $seatMapId }}">
                    <div class="fx-seat-legend">
                      <span><i style="background:#0d0d0d;border:1px solid rgba(255,255,255,0.15)"></i> Available</span>
                      <span><i style="background:#2a2a2a"></i> Booked</span>
                      <span><i style="background:var(--gold)"></i> Selected</span>
                    </div>
                    <div class="fx-seatgrid" style="grid-template-columns: repeat({{ $segment['seatMap']['sData']['column'] ?? 6 }}, var(--fx-seat, 30px));">
                      @php
                        $cols = $segment['seatMap']['sData']['column'] ?? 6;
                        $byPos = [];
                        foreach ($segment['seatMap']['sInfo'] as $s) {
                            $byPos[($s['seatPosition']['row'] ?? 0).'-'.($s['seatPosition']['column'] ?? 0)] = $s;
                        }
                        $maxRow = collect($segment['seatMap']['sInfo'])->max(fn ($s) => $s['seatPosition']['row'] ?? 0);
                      @endphp
                      @for($r = 1; $r <= $maxRow; $r++)
                        @for($c = 1; $c <= $cols; $c++)
                          @php $s = $byPos[$r.'-'.$c] ?? null; @endphp
                          @if($s)
                            <div class="fx-seat {{ ($s['isBooked'] ?? false) ? 'booked' : '' }}" data-seat="{{ $s['code'] }}" data-target="selections[{{ $segment['id'] }}][{{ $traveller['id'] }}][seat]" title="{{ $s['seatNo'] }} — ₹{{ number_format($s['amount'] ?? 0) }}">{{ $s['seatNo'] }}</div>
                          @else
                            <div class="fx-seat fx-seat-empty"></div>
                          @endif
                        @endfor
                      @endfor
                    </div>
                  </div>
                  <input type="hidden" name="selections[{{ $segment['id'] }}][{{ $traveller['id'] }}][seat]" id="fxSeatInput_{{ $segment['id'] }}_{{ $traveller['id'] }}">
                @endif
              </div>
            @endforeach
          </div>
        @endforeach
      @endforeach

      <div class="fx-summary-bar">
        <div>
          <div class="fx-summary-label">Estimated Total <small style="text-transform:none; letter-spacing:0;">(incl. payment charges)</small></div>
          <div class="fx-summary-val" id="fxTotal" data-gateway-rate="{{ \App\Services\FlightPricingService::formula()['razorpayRate'] }}">&#8377;0</div>
        </div>
        <button type="submit" class="fx-pay-btn">Continue to Pay</button>
      </div>
    </form>
  @endif
</div>
@endsection

@push('scripts')
@pageScript('pages/flight-extras')
@endpush
