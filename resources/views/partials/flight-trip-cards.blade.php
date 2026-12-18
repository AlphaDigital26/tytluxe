{{-- Flight details cards — one per itinerary in Review's tripInfos (a flat
     array: 0 = onward, 1 = return / next leg, each with its own sI segment
     list). Used by Step 1 (Flight Itinerary) and Step 3 (Review).
     Needs: $tripInfos, $context. --}}
@once
@push('styles')
@pageStyle('partials/flight-trip-cards')
@endpush
@endonce
@php
  $tripMinsFmt = fn ($mins) => $mins ? intdiv((int) $mins, 60).'h '.((int) $mins % 60).'m' : '';
  $paxLabels = ['ADULT' => 'Adult', 'CHILD' => 'Child', 'INFANT' => 'Infant'];
@endphp
@foreach($tripInfos as $tIdx => $trip)
  @php
    $segs = $trip['sI'] ?? [];
    $first = $segs[0] ?? null;
    $last = $segs ? end($segs) : null;
    $fare = $trip['totalPriceList'][0] ?? [];
    $adultFd = $fare['fd']['ADULT'] ?? [];
    $tripMins = collect($segs)->sum(fn ($s) => (int) ($s['duration'] ?? 0) + (int) ($s['cT'] ?? 0));
    $tripStops = max(0, count($segs) - 1) + collect($segs)->sum(fn ($s) => (int) ($s['stops'] ?? 0));
    $rT = (int) ($adultFd['rT'] ?? -1);
    $refundLabel = match ($rT) { 1 => 'Refundable', 2 => 'Partially Refundable', 0 => 'Non-Refundable', default => null };
    $legLabel = count($tripInfos) > 1 ? (($context['tripType'] ?? '') === 'return' ? ($tIdx === 0 ? 'Onward' : 'Return') : 'Flight '.($tIdx + 1)) : null;
  @endphp
  @if($first)
  <div class="flr-trip">
    <div class="flr-trip-head">
      <div class="flr-trip-route">
        @if($legLabel)<span class="flr-trip-leg">{{ $legLabel }}</span>@endif
        <span class="flr-trip-cities">{{ $first['da']['city'] ?? $first['da']['code'] }}<span>&rarr;</span>{{ $last['aa']['city'] ?? $last['aa']['code'] }}</span>
        <span class="flr-trip-date">{{ \Carbon\Carbon::parse($first['dt'])->format('D, M jS Y') }}</span>
      </div>
      <div class="flr-chips">
        <span class="flr-chip">&#9719; {{ $tripMinsFmt($tripMins) }}</span>
        <span class="flr-chip">{{ $tripStops === 0 ? 'Non-Stop' : $tripStops.' Stop'.($tripStops > 1 ? 's' : '') }}</span>
        <span class="flr-chip">{{ ucwords(strtolower(str_replace('_', ' ', $adultFd['cc'] ?? $context['cabinClass']))) }}</span>
        @if($refundLabel)<span class="flr-chip {{ $rT === 0 ? 'nonrefund' : 'refund' }}">{{ $refundLabel }}</span>@endif
      </div>
    </div>

    @foreach($segs as $sIdx => $seg)
      @php $code = $seg['fD']['aI']['code'] ?? ''; @endphp
      <div class="flr-seg">
        <div class="flr-seg-airline">
          <img src="https://images.kiwi.com/airlines/64/{{ $code }}.png" alt="{{ $seg['fD']['aI']['name'] ?? $code }}" onerror="this.style.visibility='hidden'">
          <div>
            <div class="flr-seg-aname">{{ $seg['fD']['aI']['name'] ?? $code }}</div>
            <div class="flr-seg-fno">{{ $code }}-{{ $seg['fD']['fN'] ?? '' }}@if(!empty($seg['fD']['eT'])) &middot; Aircraft {{ $seg['fD']['eT'] }}@endif</div>
          </div>
          @if($sIdx === 0 && !empty($fare['fareIdentifier']))
            <span class="flr-badge">{{ \App\Support\FareLabel::withFare($fare['fareIdentifier']) }}</span>
          @endif
        </div>

        <div class="flr-timeline">
          <div class="flr-point">
            <div class="flr-point-time"><b>{{ \Carbon\Carbon::parse($seg['dt'])->format('H:i') }}</b><span>{{ $seg['da']['code'] ?? '' }}</span></div>
            <div class="flr-point-date">{{ \Carbon\Carbon::parse($seg['dt'])->format('D, M j') }} &middot; {{ $seg['da']['city'] ?? '' }}</div>
            <div class="flr-point-place">{{ $seg['da']['name'] ?? $seg['da']['code'] }}{{ !empty($seg['da']['country']) ? ', '.$seg['da']['country'] : '' }}</div>
            @if(!empty($seg['da']['terminal']))<span class="flr-point-term">{{ $seg['da']['terminal'] }}</span>@endif
          </div>
          <div class="flr-mid">
            <div class="flr-mid-dur">{{ $tripMinsFmt($seg['duration'] ?? 0) }}</div>
            <div class="flr-mid-line"><span class="flr-mid-plane" aria-hidden="true"><svg viewBox="0 0 24 24" width="14" height="14" fill="currentColor"><path d="M21 16v-2l-8-5V3.5a1.5 1.5 0 0 0-3 0V9l-8 5v2l8-2.5V19l-2 1.5V22l3.5-1 3.5 1v-1.5L13 19v-5.5l8 2.5z" transform="rotate(90 12 12)"/></svg></span></div>
            <div class="flr-mid-stop">{{ ($seg['stops'] ?? 0) > 0 ? $seg['stops'].' Technical Stop(s)' : 'Non-Stop' }}</div>
          </div>
          <div class="flr-point arr">
            <div class="flr-point-time"><b>{{ \Carbon\Carbon::parse($seg['at'])->format('H:i') }}</b><span>{{ $seg['aa']['code'] ?? '' }}</span></div>
            <div class="flr-point-date">{{ \Carbon\Carbon::parse($seg['at'])->format('D, M j') }} &middot; {{ $seg['aa']['city'] ?? '' }}</div>
            <div class="flr-point-place">{{ $seg['aa']['name'] ?? $seg['aa']['code'] }}{{ !empty($seg['aa']['country']) ? ', '.$seg['aa']['country'] : '' }}</div>
            @if(!empty($seg['aa']['terminal']))<span class="flr-point-term">{{ $seg['aa']['terminal'] }}</span>@endif
          </div>
        </div>
      </div>
      @if(!empty($seg['cT']) && isset($segs[$sIdx + 1]))
        <div class="flr-layover"><span>&#8634; Change of plane at {{ $seg['aa']['city'] ?? $seg['aa']['code'] }} &middot; {{ $tripMinsFmt($seg['cT']) }} layover</span></div>
      @endif
    @endforeach

    @if(($fare['fareIdentifier'] ?? '') === 'TJ_FLEX')
      {{-- Search doc: TJ_FLEX = no cancellation fee, but only if cancelled
           at least 24 hours before departure; the flex charge (FTC) is
           itself non-refundable. --}}
      <div class="flr-flex-note">&#10003; <b>Zero cancellation fee</b> if you cancel at least 24 hours before departure. The flex charge included in this fare is non-refundable.</div>
    @endif

    @php $bagRows = collect($fare['fd'] ?? [])->filter(fn ($fd) => ! empty($fd['bI'])); @endphp
    @if($bagRows->isNotEmpty())
      <div class="flr-baggage">
        <span class="flr-baggage-label">Baggage</span>
        @foreach($bagRows as $paxType => $fd)
          <span class="flr-bag">
            <span class="flr-bag-icon">&#128188;&#xFE0E;</span>
            <span><small>{{ $paxLabels[$paxType] ?? ucfirst(strtolower($paxType)) }} &middot; Check-in</small><b>{{ $fd['bI']['iB'] ?? '—' }}</b></span>
          </span>
          <span class="flr-bag">
            <span class="flr-bag-icon">&#128092;&#xFE0E;</span>
            <span><small>{{ $paxLabels[$paxType] ?? ucfirst(strtolower($paxType)) }} &middot; Cabin</small><b>{{ $fd['bI']['cB'] ?? '—' }}</b></span>
          </span>
        @endforeach
      </div>
    @endif
  </div>
  @endif
@endforeach
