@extends('layouts.frontend')

@section('meta_title', 'Flight Search Results | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@php
  $airlineNames = [
    '6E' => 'IndiGo', 'AI' => 'Air India', 'SG' => 'SpiceJet', 'UK' => 'Vistara',
    'G8' => 'Go First', 'I5' => 'AirAsia India', 'IX' => 'Air India Express',
    'QP' => 'Akasa Air', 'EK' => 'Emirates', 'QR' => 'Qatar Airways', 'LH' => 'Lufthansa', 'BA' => 'British Airways',
    'EY' => 'Etihad Airways', 'SQ' => 'Singapore Airlines', 'CX' => 'Cathay Pacific',
  ];

  // Flatten both trip groups into a simple card-shaped array — the card
  // markup below doesn't care which group an option came from, only the
  // hidden review form needs the group key back (see price_ids[...]).
  //
  // Confirmed against a live sandbox response: tripInfos.ONWARD/RETURN is a
  // plain array of itinerary objects, each with its OWN `sI` segment list
  // and its OWN `totalPriceList` of fares for that itinerary — not a single
  // object holding one shared `sI`/`totalPriceList` across every fare, as
  // earlier (unverified) code here had assumed.
  $formatTime = function ($iso) {
      if (! $iso) {
          return '';
      }
      try {
          return \Carbon\Carbon::parse($iso)->format('H:i');
      } catch (\Throwable $e) {
          return '';
      }
  };

  // Fare Type filter groups. TripJack returns ~20 raw fare names (PUBLISHED,
  // SME, NDC_Xpress Value, STRETCH, ECO FLEX… — confirmed live), so they're
  // bucketed the way TripJack's own filter presents them. STRETCH is
  // IndiGo's business-class product sold in economy searches.
  $fareGroupOf = function (string $fareId, ?string $cabin) {
      $u = strtoupper($fareId);
      if (str_starts_with($u, 'NDC')) {
          return 'NDC';
      }
      if (str_contains($u, 'SME') || str_contains($u, 'CORPORATE')) {
          return 'Corporate / SME';
      }
      if (str_starts_with($u, 'STRETCH') || in_array(strtoupper((string) $cabin), ['BUSINESS', 'FIRST'], true)) {
          return 'Business';
      }

      return 'Standard';
  };
  // "HH:MM" of a TripJack local timestamp ("2026-10-20T08:15") as minutes
  // since midnight, for the time-of-day filters.
  $minuteOfDay = fn ($iso) => $iso && strlen($iso) >= 16 ? ((int) substr($iso, 11, 2)) * 60 + (int) substr($iso, 14, 2) : null;

  // Group metadata: oneway/return use TripJack's own ONWARD/RETURN keys;
  // Multi-City's tripInfos is keyed 0..5 (confirmed live), one per leg the
  // guest entered in searchParams['legs'].
  // International Return / Multi-City come back as one "COMBO" list of
  // whole-journey fares instead (confirmed live), each itinerary holding
  // every leg; one priceId books the lot.
  $isCombo = isset($results['tripInfos']['COMBO']);
  if ($isCombo) {
      $comboLegs = $searchParams['tripType'] === 'multi'
          ? $searchParams['legs']
          : [['from' => $searchParams['from'], 'to' => $searchParams['to']], ['from' => $searchParams['to'], 'to' => $searchParams['from']]];
      $groupMeta = ['COMBO' => [
          'label' => $searchParams['tripType'] === 'multi' ? 'Multi-City Itineraries' : 'Round-Trip Flights',
          'from' => $comboLegs[0]['from'],
          'to' => $comboLegs[0]['to'],
          'date' => $searchParams['departDate'],
          'legLabels' => $searchParams['tripType'] === 'multi'
              ? array_map(fn ($i) => 'Flight '.($i + 1), array_keys($comboLegs))
              : ['Onward', 'Return'],
      ]];
  } elseif ($searchParams['tripType'] === 'multi') {
      $groupMeta = [];
      foreach ($searchParams['legs'] as $i => $leg) {
          $groupMeta[$i] = ['label' => 'Flight '.($i + 1), 'from' => $leg['from'], 'to' => $leg['to'], 'date' => $leg['date']];
      }
  } else {
      $groupMeta = [
          'ONWARD' => ['label' => 'Onward Flight', 'from' => $searchParams['from'], 'to' => $searchParams['to'], 'date' => $searchParams['departDate']],
          'RETURN' => ['label' => 'Return Flight', 'from' => $searchParams['to'], 'to' => $searchParams['from'], 'date' => $searchParams['returnDate']],
      ];
  }

  // Grouped by FLIGHT (one row per itinerary, like TripJack's own results
  // list), not by fare — each flight can have several selectable fare
  // options (Published/Lite/Flex/etc.) shown together in a compact list
  // within its row, matching the reference layout.
  // Prices are shown marked up (FlightPricingService), for all travellers, so the
  // fare a guest clicks matches the total on the review page.
  $cardGroups = [];
  if ($results) {
      foreach ($groupMeta as $key => $meta) {
          $itineraries = $results['tripInfos'][$key] ?? null;
          if (! $itineraries || ! is_array($itineraries)) {
              continue;
          }
          // One card per flight: TripJack sends some flights twice (regular
          // fares + NDC fares) — see TripJackFlightClient::mergeSameFlights().
          $itineraries = \App\Services\TripJack\TripJackFlightClient::mergeSameFlights($itineraries);

          $flights = [];
          foreach ($itineraries as $itinerary) {
              $seg = $itinerary['sI'][0] ?? null;
              if (! $seg) {
                  continue;
              }
              // A connecting itinerary is several `sI` segments (confirmed
              // live) — departure comes from the first, arrival from the
              // last, and the journey time is every flight plus every
              // layover (`cT`, in minutes, on the segment before it).
              $segments = $itinerary['sI'];
              // A COMBO itinerary holds several legs (outbound + return, or
              // each Multi-City flight); everything else is a single leg.
              // The card's headline times come from the first leg; stops,
              // duration and layovers cover the whole journey.
              $legSegs = \App\Services\TripJack\TripJackFlightClient::itineraryLegs($segments);
              $legSummaries = array_map(function ($leg) use ($formatTime) {
                  $first = $leg[0];
                  $last = end($leg);
                  return [
                      'from' => $first['da']['code'] ?? '',
                      'to' => $last['aa']['code'] ?? '',
                      'depTime' => $formatTime($first['dt'] ?? null),
                      'arrTime' => $formatTime($last['at'] ?? null),
                      'depDate' => isset($first['dt']) ? \Carbon\Carbon::parse($first['dt'])->format('D, M j') : '',
                      'nextDay' => isset($first['dt'], $last['at']) && substr($first['dt'], 0, 10) !== substr($last['at'], 0, 10),
                      'duration' => collect($leg)->sum(fn ($s) => (int) ($s['duration'] ?? 0) + (int) ($s['cT'] ?? 0)),
                      'stops' => (count($leg) - 1) + collect($leg)->sum(fn ($s) => (int) ($s['stops'] ?? 0)),
                      'via' => collect(array_slice($leg, 1))->map(fn ($s) => $s['da']['code'] ?? null)->filter()->values()->all(),
                      'airlineCode' => $first['fD']['aI']['code'] ?? '',
                      'airlineName' => $first['fD']['aI']['name'] ?? '',
                      'flightNo' => $first['fD']['fN'] ?? '',
                      // Every segment's flight number, e.g. "6E-1414, 6E-1311".
                      'flightNos' => collect($leg)->map(fn ($s) => trim(($s['fD']['aI']['code'] ?? '').'-'.($s['fD']['fN'] ?? ''), '-'))->filter()->implode(', '),
                      'arrDate' => isset($last['at']) ? \Carbon\Carbon::parse($last['at'])->format('M j') : '',
                      'fromCity' => $first['da']['city'] ?? null,
                      'toCity' => $last['aa']['city'] ?? null,
                      'fromCountry' => $first['da']['country'] ?? null,
                      'toCountry' => $last['aa']['country'] ?? null,
                      'fromAirportName' => $first['da']['name'] ?? null,
                      'toAirportName' => $last['aa']['name'] ?? null,
                      'fromTerminal' => $first['da']['terminal'] ?? null,
                      'toTerminal' => $last['aa']['terminal'] ?? null,
                      'depRaw' => $first['dt'] ?? null,
                      'arrRaw' => $last['at'] ?? null,
                      // Each flight of the leg, for the Flight Details tab
                      // (one row per flight, layovers in between, like TripJack).
                      'segs' => array_map(fn ($s) => [
                          'airlineCode' => $s['fD']['aI']['code'] ?? '',
                          'airlineName' => $s['fD']['aI']['name'] ?? '',
                          'flightNo' => $s['fD']['fN'] ?? '',
                          'aircraft' => $s['fD']['eT'] ?? null,
                          'from' => $s['da'] ?? [],
                          'to' => $s['aa'] ?? [],
                          'dep' => $s['dt'] ?? null,
                          'arr' => $s['at'] ?? null,
                          'duration' => (int) ($s['duration'] ?? 0),
                          'layover' => (int) ($s['cT'] ?? 0),
                      ], $leg),
                  ];
              }, $legSegs);
              $lastSeg = end($legSegs[0]);
              $journeyMinutes = array_sum(array_column($legSummaries, 'duration'));
              $stopCount = max(array_column($legSummaries, 'stops'));
              $viaCodes = collect($legSummaries)->flatMap(fn ($l) => $l['via'])->unique()->values()->all();

              $options = [];
              // Our ₹ markup for one adult on this itinerary's flight(s).
              $markup = \App\Services\FlightPricingService::markupPerPassenger($segments);
              foreach (($itinerary['totalPriceList'] ?? []) as $option) {
                  $fdAll = $option['fd'] ?? $option['fD'] ?? [];
                  $fd = $fdAll['ADULT'] ?? [];
                  $fc = $fd['fC'] ?? [];
                  // Total for every traveller, like TripJack's portal:
                  // each pax type's fare × its count, and the markup the
                  // way review charges it (adults + children per flight,
                  // infants their own amount per flight).
                  $paxCounts = ['ADULT' => (int) $searchParams['adults'], 'CHILD' => (int) $searchParams['children'], 'INFANT' => (int) $searchParams['infants']];
                  $bf = 0.0;
                  $tf = 0.0;
                  foreach ($paxCounts as $paxType => $paxCount) {
                      $paxFc = $fdAll[$paxType]['fC'] ?? ($paxType === 'ADULT' ? $fc : []);
                      $bf += (float) ($paxFc['BF'] ?? 0) * $paxCount;
                      $tf += (float) ($paxFc['TF'] ?? 0) * $paxCount;
                  }
                  $totalMarkup = $markup * ($paxCounts['ADULT'] + $paxCounts['CHILD'])
                      + count($legSegs) * \App\Support\FlightSettings::infantMarkup() * $paxCounts['INFANT'];
                  $price = \App\Services\FlightPricingService::price($tf, $totalMarkup, false)['customer_price'];

                  $options[] = [
                      'id' => $option['id'],
                      'price' => $price,
                      'baseFare' => $bf,
                      // Airline taxes plus our service fee — whatever isn't base fare.
                      'taxes' => max(0, $price - $bf),
                      'refundable' => ($fd['rT'] ?? 0) >= 1,
                      // Search doc: rT 0 = Non-Refundable, 1 = Refundable,
                      // 2 = Partially Refundable — kept distinct so a partial
                      // fare is never labelled (or filtered) as fully refundable.
                      'refundType' => in_array((int) ($fd['rT'] ?? 0), [0, 1, 2], true) ? (int) ($fd['rT'] ?? 0) : 0,
                      'fareIdentifier' => $option['fareIdentifier'] ?? 'PUBLISHED',
                      'fareGroup' => $fareGroupOf($option['fareIdentifier'] ?? 'PUBLISHED', $fd['cc'] ?? null),
                      // Doc: "When fareIdentifier is SPECIAL_RETURN, both legs
                      // must be SPECIAL_RETURN" — matched via sri/msri, but
                      // those fields came back null/empty even on confirmed
                      // SPECIAL_RETURN fares in live testing, so we enforce
                      // only the unambiguous half (fareIdentifier consistency
                      // across legs) client-side and leave exact pairing to
                      // TripJack's own Review revalidation.
                      'isSpecialReturn' => ($option['fareIdentifier'] ?? '') === 'SPECIAL_RETURN',
                      // Special Return pairing (confirmed live, BOM⇄DEL): Air
                      // India / H1 fares carry sri + msri, where msri lists the
                      // exact fare(s) on the other leg it pairs with (e.g. onward
                      // sri 2422AI6694 ↔ return msri ["2422AI6694"]) — any other
                      // pair is rejected at Review. IndiGo sends neither, and
                      // pairs with any same-airline Special Return fare.
                      'sri' => (string) ($option['sri'] ?? ''),
                      'msri' => array_values(array_filter((array) ($option['msri'] ?? []), 'is_string')),
                      // TJ_FLEX: zero-cancellation-fee domestic direct fare
                      // (doc) — flex charges (FTC) are themselves non-
                      // refundable, so this isn't "free cancellation", just
                      // no separate cancellation fee on top of the FTC.
                      'isFlex' => ($option['fareIdentifier'] ?? '') === 'TJ_FLEX',
                      // FTC (Flex Total Charges) per adult, when TripJack sends
                      // it — in fC or among the TAF components.
                      'flexCharge' => (float) ($fc['FTC'] ?? $fd['afC']['TAF']['FTC'] ?? 0),
                      'seatsLeft' => $fd['sR'] ?? null,
                      'baggageCheckin' => $fd['bI']['iB'] ?? null,
                      'baggageCabin' => $fd['bI']['cB'] ?? null,
                      'bookingClass' => $fd['cB'] ?? null,
                      'cabinClass' => $fd['cc'] ?? null,
                      // Per-pax-type baggage table (Adult/Child/Infant) —
                      // fdAll is keyed by pax type exactly like the top-level
                      // ADULT breakdown used above.
                      'baggageByPaxType' => collect($fdAll)->map(fn ($paxFd) => [
                          'checkin' => $paxFd['bI']['iB'] ?? null,
                          'cabin' => $paxFd['bI']['cB'] ?? null,
                      ])->all(),
                  ];
              }

              if (! $options) {
                  continue;
              }

              usort($options, fn ($a, $b) => $a['price'] <=> $b['price']);
              // Like TripJack's portal: only the cheapest fare of each type
              // (TripJack can send e.g. three "Instant Offer" fares for one
              // flight). Special Return fares are all kept: each pairs only
              // with particular fares on the other leg.
              $seenTypes = [];
              $options = array_values(array_filter($options, function ($o) use (&$seenTypes) {
                  if ($o['isSpecialReturn']) {
                      return true;
                  }
                  if (isset($seenTypes[$o['fareIdentifier']])) {
                      return false;
                  }

                  return $seenTypes[$o['fareIdentifier']] = true;
              }));
              $airlineCode = $seg['fD']['aI']['code'] ?? '';

              $flights[] = [
                  'segId' => $seg['id'] ?? null,
                  'airlineCode' => $airlineCode,
                  'airlineName' => $seg['fD']['aI']['name'] ?? ($airlineNames[$airlineCode] ?? ($airlineCode ?: 'Airline')),
                  'flightNo' => $seg['fD']['fN'] ?? '',
                  'aircraftType' => $seg['fD']['eT'] ?? null,
                  'depTime' => $formatTime($seg['dt'] ?? null),
                  'arrTime' => $formatTime($lastSeg['at'] ?? null),
                  'depDateTimeRaw' => $seg['dt'] ?? null,
                  'arrDateTimeRaw' => $lastSeg['at'] ?? null,
                  'fromTerminal' => $seg['da']['terminal'] ?? null,
                  'toTerminal' => $lastSeg['aa']['terminal'] ?? null,
                  'fromCity' => $seg['da']['city'] ?? null,
                  'toCity' => $lastSeg['aa']['city'] ?? null,
                  'fromCountry' => $seg['da']['country'] ?? null,
                  'toCountry' => $lastSeg['aa']['country'] ?? null,
                  'fromAirportName' => $seg['da']['name'] ?? null,
                  'toAirportName' => $lastSeg['aa']['name'] ?? null,
                  'duration' => $journeyMinutes ?: null,
                  'stops' => $stopCount,
                  'via' => $viaCodes,
                  // Sort keys for the Departure / Arrival sort buttons —
                  // arrival uses the full timestamp so a next-day arrival
                  // sorts after a same-day one.
                  'depSort' => $seg['dt'] ?? '',
                  'arrSort' => $lastSeg['at'] ?? '',
                  // Filter keys (see the sidebar filters below).
                  'depMinute' => $minuteOfDay($seg['dt'] ?? null),
                  'arrMinute' => $minuteOfDay($lastSeg['at'] ?? null),
                  'depAirport' => $seg['da']['code'] ?? '',
                  'arrAirport' => $lastSeg['aa']['code'] ?? '',
                  'depAirportName' => $seg['da']['name'] ?? ($seg['da']['code'] ?? ''),
                  'arrAirportName' => $lastSeg['aa']['name'] ?? ($lastSeg['aa']['code'] ?? ''),
                  'layoverMax' => (int) collect($segments)->max(fn ($s) => (int) ($s['cT'] ?? 0)),
                  'flightNos' => collect($segments)->map(fn ($s) => ($s['fD']['aI']['code'] ?? '').'-'.($s['fD']['fN'] ?? ''))->all(),
                  'legs' => $legSummaries,
                  'options' => $options,
                  'minPrice' => $options[0]['price'],
              ];
          }

          // Drop flights that start or land in another country from the one
          // searched — the sandbox once answered MAA→DMK (Bangkok) with a
          // MAA→RGN (Yangon) flight. Nearby airports in the same country
          // (NMI for a BOM search) stay, with their "Nearby Airport" tag.
          // Countries come from the site's own airport list for both sides, so
          // the names always match; an airport missing from it is let through.
          $airportCountries ??= collect(json_decode((string) @file_get_contents(public_path('data/airports.json')), true) ?: [])
              ->mapWithKeys(fn ($row) => [$row[0] => $row[3] ?? null])->all();
          $sameCountry = function (string $flightCode, ?string $searched) use ($airportCountries) {
              if ($flightCode === $searched) {
                  return true;
              }
              $a = $airportCountries[$flightCode] ?? null;
              $b = $airportCountries[$searched] ?? null;

              return ! $a || ! $b || $a === $b;
          };
          $flights = array_values(array_filter($flights, fn ($f) =>
              $sameCountry($f['depAirport'], $meta['from'] ?? null) && $sameCountry($f['arrAirport'], $meta['to'] ?? null)
          ));

          if ($flights) {
              usort($flights, fn ($a, $b) => $a['minPrice'] <=> $b['minPrice']);
              $cardGroups[$key] = ['meta' => $meta, 'flights' => $flights];
          }
      }
  }

  // Domestic round trip (separate Onward and Return lists): shown side by
  // side, with the cheapest fare of each picked up front and a bottom bar
  // holding both picks, the total and Book — like TripJack's own page.
  $splitReturn = $searchParams['tripType'] === 'return' && ! $isCombo && count($cardGroups) === 2;
  // Domestic Multi-City (one list per flight): one tab per flight, one list
  // on screen at a time, and the same bottom bar holding every pick.
  $multiTabs = $searchParams['tripType'] === 'multi' && ! $isCombo && count($cardGroups) >= 2;
  $bottomBar = $splitReturn || $multiTabs;

  $allPrices = collect($cardGroups)->flatMap(fn ($g) => collect($g['flights'])->pluck('minPrice'));
  $minPrice = $allPrices->isNotEmpty() ? (int) floor($allPrices->min()) : 0;
  $maxPrice = $allPrices->isNotEmpty() ? (int) ceil($allPrices->max()) : 0;

  $fmtDuration = fn ($m) => $m ? intdiv($m, 60).'h '.($m % 60).'m' : '—';

  // A search was actually submitted (as opposed to landing on the bare
  // results URL): drives the summary bar, even when the search failed.
  $hasSearched = $searchParams['tripType'] === 'multi'
      ? ! empty($searchParams['legs'])
      : ($searchParams['from'] !== '' && $searchParams['to'] !== '' && $searchParams['departDate'] !== '');

  // Flights shown per "page" of each list; more are revealed on scroll.
  $pageSize = 20;

  // Everything the "View Details" panel and the Compare popup need, as one
  // compact JSON block keyed by row id. The panels used to be rendered
  // server-side for every flight (~1 MB of HTML for 236 flights) even though
  // guests open only a handful — now a panel is built in the browser the
  // first time it's opened. Values are pre-formatted here so the browser
  // only has to slot them in.
  $fmtStamp = fn ($iso, $fmt) => $iso ? \Carbon\Carbon::parse($iso)->format($fmt) : '';
  $titleCase = fn ($s) => ucwords(strtolower(str_replace('_', ' ', (string) $s)));
  $flightData = [];
  foreach ($cardGroups as $key => $group) {
      foreach ($group['flights'] as $fIdx => $f) {
          $rep = $f['options'][0];
          $bags = collect($rep['baggageByPaxType'])->map(fn ($b, $pax) => [ucfirst(strtolower($pax)), $b['checkin'] ?? '—', $b['cabin'] ?? '—'])->values()->all()
              ?: [['Adult', $rep['baggageCheckin'] ?? '—', $rep['baggageCabin'] ?? '—']];
          $multiLeg = count($f['legs']) > 1;
          $flightData['frxRow_'.$key.'_'.$fIdx] = [
              // Flight Details tab, laid out like TripJack's: per leg a header
              // ("Delhi → Surat · Sunday, 20 Dec 2026" + total time), then one
              // row per flight (airline, flight no, aircraft, departure,
              // duration, arrival) with the layover between connecting flights.
              'fare' => implode(', ', array_filter([
                  $titleCase($rep['cabinClass'] ?? 'ECONOMY'),
                  ['Non-Refundable', 'Refundable', 'Partially Refundable'][$rep['refundType'] ?? 0] ?? null,
              ])),
              'cb' => $rep['bookingClass'] ? 'CB: '.$rep['bookingClass'] : null,
              'seats' => $rep['seatsLeft'] ? $rep['seatsLeft'].' seat'.($rep['seatsLeft'] > 1 ? 's' : '').' left' : null,
              'legs' => array_map(fn ($l, $lIdx) => [
                  'label' => $multiLeg ? ($group['meta']['legLabels'][$lIdx] ?? 'Flight '.($lIdx + 1)) : null,
                  'title' => ($l['fromCity'] ?: $l['from']).' → '.($l['toCity'] ?: $l['to']),
                  'date' => $fmtStamp($l['depRaw'], 'l, j M Y'),
                  'duration' => $fmtDuration($l['duration']),
                  'segs' => array_map(fn ($s) => [
                      'code' => $s['airlineCode'],
                      'airline' => $s['airlineName'] ?: ($airlineNames[$s['airlineCode']] ?? $s['airlineCode']),
                      'flightNo' => trim($s['airlineCode'].' '.$s['flightNo']),
                      'aircraft' => $s['aircraft'],
                      // [time, "DEL, Delhi", airport name, terminal]
                      'dep' => [$fmtStamp($s['dep'], 'j M, D, H:i'), trim(($s['from']['code'] ?? '').', '.($s['from']['city'] ?? ''), ', '), $s['from']['name'] ?? '', isset($s['from']['terminal']) ? 'Terminal '.preg_replace('/^terminal\s*/i', '', $s['from']['terminal']) : null],
                      'arr' => [$fmtStamp($s['arr'], 'j M, D, H:i'), trim(($s['to']['code'] ?? '').', '.($s['to']['city'] ?? ''), ', '), $s['to']['name'] ?? '', isset($s['to']['terminal']) ? 'Terminal '.preg_replace('/^terminal\s*/i', '', $s['to']['terminal']) : null],
                      'duration' => $fmtDuration($s['duration']),
                      'layover' => $s['layover'] ? 'Change of planes at '.(($s['to']['city'] ?? '') ?: ($s['to']['code'] ?? '')).' · '.$fmtDuration($s['layover']).' layover' : null,
                  ], $l['segs']),
              ], $f['legs'], array_keys($f['legs'])),
              'bags' => $bags,
              'rulesId' => $rep['id'],
              // [label, base, taxes, total, id, fareIdentifier, price, refundable, checkin, cabin, name]
              'fares' => array_map(fn ($o) => [
                  // No "(9 left)" per fare: TripJack's seat count is for the
                  // flight, so it's shown once in the Flight Details line above.
                  \App\Support\FareLabel::for($o['fareIdentifier']),
                  // Whole rupees that add up: taxes = total − rounded base.
                  ...array_map('number_format', [...\App\Support\FlightMoney::split($o['baseFare'], $o['price']), round($o['price'])]),
                  $o['id'], $o['fareIdentifier'], $o['price'], $o['refundable'], $o['baggageCheckin'], $o['baggageCabin'],
                  \App\Support\FareLabel::for($o['fareIdentifier']),
              ], $f['options']),
          ];
      }
  }

  // Sidebar filter options + counts, built from every flight on the page.
  $allFlights = collect($cardGroups)->flatMap(fn ($g) => $g['flights']);
  $allOptions = $allFlights->flatMap(fn ($f) => $f['options']);
  $airlineFacets = $allFlights->groupBy('airlineCode')->map(fn ($fs, $code) => [
      'code' => $code,
      'name' => $airlineNames[$code] ?? ($fs->first()['airlineName'] ?: $code),
      'count' => $fs->count(),
      'minPrice' => $fs->min('minPrice'),
  ])->sortBy('minPrice')->values();
  $fareGroupFacets = collect(['Standard', 'Corporate / SME', 'NDC', 'Business'])
      ->mapWithKeys(fn ($g) => [$g => $allOptions->where('fareGroup', $g)->count()])
      ->filter();
  $refundFacets = [
      '0' => $allOptions->where('refundType', 0)->count(),
      '2' => $allOptions->where('refundType', 2)->count(),
      '1' => $allOptions->where('refundType', 1)->count(),
  ];
  $terminalFacet = function ($airportKey, $terminalKey) use ($allFlights) {
      return $allFlights->filter(fn ($f) => $f[$terminalKey])
          ->groupBy(fn ($f) => $f[$airportKey].'|'.$f[$terminalKey])
          ->map(fn ($fs, $k) => ['value' => $k, 'label' => str_replace('|', ' · ', $k), 'count' => $fs->count()])
          ->sortBy('label')->values();
  };
  $depTerminalFacets = $terminalFacet('depAirport', 'fromTerminal');
  $arrTerminalFacets = $terminalFacet('arrAirport', 'toTerminal');
  $airportFacet = fn ($codeKey, $nameKey) => $allFlights->groupBy($codeKey)
      ->map(fn ($fs, $code) => ['code' => $code, 'name' => $fs->first()[$nameKey], 'count' => $fs->count()])
      ->sortByDesc('count')->values();
  $depAirportFacets = $airportFacet('depAirport', 'depAirportName');
  $arrAirportFacets = $airportFacet('arrAirport', 'arrAirportName');
  $layoverAirportFacets = $allFlights->flatMap(fn ($f) => $f['via'])->countBy()->sortDesc();
  $durations = $allFlights->pluck('duration')->filter();
  $durationMin = (int) floor(($durations->min() ?? 0) / 60) * 60;
  $durationMax = (int) ceil(($durations->max() ?? 0) / 60) * 60;
  $layoverCeil = (int) ceil(($allFlights->max('layoverMax') ?? 0) / 60) * 60;
  // Flights that don't use the searched airports (TripJack includes
  // nearby ones — e.g. NMI for a BOM search, confirmed live).
  $nearbyCount = collect($cardGroups)->sum(fn ($g) => collect($g['flights'])->filter(fn ($f) => $f['depAirport'] !== $g['meta']['from'] || $f['arrAirport'] !== $g['meta']['to'])->count());
  $popularAirlines = $airlineFacets->sortByDesc('count')->take(3)->values();
  $timeBuckets = [
      ['from' => 0, 'to' => 360, 'label' => '00-06', 'icon' => '&#9788;'],
      ['from' => 360, 'to' => 720, 'label' => '06-12', 'icon' => '&#9728;'],
      ['from' => 720, 'to' => 1080, 'label' => '12-18', 'icon' => '&#9925;'],
      ['from' => 1080, 'to' => 1440, 'label' => '18-24', 'icon' => '&#9790;'],
  ];

  // Cheapest / Fastest quick-sort cards — one line per leg, so a return
  // trip shows its onward and return picks separately instead of mixing
  // the two legs' fares together.
  $quickPicks = ['cheapest' => [], 'fastest' => []];
  foreach ($cardGroups as $key => $group) {
      $flights = collect($group['flights']);
      $cheapest = $flights->sortBy('minPrice')->first();
      $fastest = $flights->filter(fn ($f) => $f['duration'])->sortBy([['duration', 'asc'], ['minPrice', 'asc']])->first() ?? $cheapest;
      $label = count($cardGroups) > 1 ? $group['meta']['label'] : null;
      $quickPicks['cheapest'][] = ['label' => $label, 'price' => $cheapest['minPrice'], 'duration' => $cheapest['duration']];
      $quickPicks['fastest'][] = ['label' => $label, 'price' => $fastest['minPrice'], 'duration' => $fastest['duration']];
  }

  // Date strip (oneway/return only — a Multi-City search has one date per
  // leg, so there is no single date to shift). The current date's fare is
  // already known from these results; the others are fetched on demand.
  // One-way only: like TripJack, round trip and multi-city have no date strip.
  $showDateStrip = $cardGroups && $searchParams['tripType'] === 'oneway' && $searchParams['departDate'];
  $currentDayFare = $quickPicks['cheapest'] ? (int) round(collect($quickPicks['cheapest'])->sum('price')) : null;
  $stripQuery = collect(request()->query())->except(['depart_date', 'page'])->all();
@endphp

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com" />
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
@pageStyle('pages/flight-results')
@endpush

@section('content')
<div class="frx-wrap">
  {{-- Page heading for search engines and screen readers (the visible route header is below). --}}
  <h1 style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0;">Flights from {{ $searchParams['from'] ?? '' }} to {{ $searchParams['to'] ?? '' }}</h1>

  <div class="frx-sticky-sentinel" id="frxStickySentinel"></div>
  <div class="frx-sticky" id="frxSticky">
  {{-- Shown for any search that was actually run — including one that failed
       or found nothing, so the guest can still Modify Search from here. --}}
  @if($hasSearched)
    <div class="frx-topbar">
      @if($searchParams['tripType'] === 'multi')
        <div class="frx-route">
          <div>
            <div class="frx-route-city">{{ collect($searchParams['legs'])->pluck('from')->implode(' → ') }} → {{ end($searchParams['legs'])['to'] }}</div>
            <div class="frx-route-sub">Multi-City &middot; {{ count($searchParams['legs']) }} Flights</div>
          </div>
        </div>
      @else
        @php
          // "Bengaluru, India" under each code, taken from a flight that
          // actually uses the searched airport (not a nearby one).
          $onward = $cardGroups ? collect(reset($cardGroups)['flights']) : collect();
          $fromFlight = $onward->firstWhere('depAirport', $searchParams['from']) ?? $onward->first();
          $toFlight = $onward->firstWhere('arrAirport', $searchParams['to']) ?? $onward->first();
          // Without flights (a failed or empty search), fall back to the
          // airport list the search box uses (public/data/airports.json).
          $airportPlaces = null;
          $placeOf = function ($code) use (&$airportPlaces) {
              if ($airportPlaces === null) {
                  $file = public_path('data/airports.json');
                  $airportPlaces = is_file($file)
                      ? \Illuminate\Support\Facades\Cache::rememberForever('airport_places:'.filemtime($file), fn () => collect(json_decode(file_get_contents($file), true) ?: [])
                          ->mapWithKeys(fn ($a) => [$a[0] => $a[1].', '.$a[3]])->all())
                      : [];
              }

              return $airportPlaces[$code] ?? null;
          };
          $fromPlace = implode(', ', array_filter([$fromFlight['fromCity'] ?? null, $fromFlight['fromCountry'] ?? null])) ?: ($placeOf($searchParams['from']) ?? 'Origin');
          $toPlace = implode(', ', array_filter([$toFlight['toCity'] ?? null, $toFlight['toCountry'] ?? null])) ?: ($placeOf($searchParams['to']) ?? 'Destination');
        @endphp
        <div class="frx-route">
          <div>
            <div class="frx-route-city">{{ $searchParams['from'] }}</div>
            <div class="frx-route-sub" title="{{ $fromPlace }}">{{ $fromPlace }}</div>
          </div>
          <span class="frx-route-arrow">&#9992;</span>
          <div>
            <div class="frx-route-city">{{ $searchParams['to'] }}</div>
            <div class="frx-route-sub" title="{{ $toPlace }}">{{ $toPlace }}</div>
          </div>
        </div>
        <div class="frx-tb-divider"></div>
        <div>
          <div class="frx-tb-label">Departure Date</div>
          <div class="frx-tb-value">{{ \Carbon\Carbon::parse($searchParams['departDate'])->format('D, j M Y') }}</div>
        </div>
        @if($searchParams['tripType'] === 'return' && $searchParams['returnDate'])
          <div class="frx-tb-divider"></div>
          <div>
            <div class="frx-tb-label">Return Date</div>
            <div class="frx-tb-value">{{ \Carbon\Carbon::parse($searchParams['returnDate'])->format('D, j M Y') }}</div>
          </div>
        @endif
      @endif
      @php
        $paxParts = array_filter([
            $searchParams['adults'] ? $searchParams['adults'].' Adult'.($searchParams['adults'] > 1 ? 's' : '') : null,
            $searchParams['children'] ? $searchParams['children'].' Child'.($searchParams['children'] > 1 ? 'ren' : '') : null,
            $searchParams['infants'] ? $searchParams['infants'].' Infant'.($searchParams['infants'] > 1 ? 's' : '') : null,
        ]);
        $prefCode = $searchParams['preferredAirline'] ?? '';
        $prefName = $prefCode === '' ? 'None' : collect(explode(',', $prefCode))
            ->map(fn ($code) => $airlineNames[$code] ?? optional($airlineFacets->firstWhere('code', $code))['name'] ?? $code)
            ->implode(', ');
      @endphp
      <div class="frx-tb-divider"></div>
      <div>
        <div class="frx-tb-label">Passengers &amp; Class</div>
        <div class="frx-tb-value">{{ implode(', ', $paxParts) }} <span class="frx-tb-sep">|</span> {{ ucwords(strtolower(str_replace('_', ' ', $searchParams['cabinClass']))) }}</div>
      </div>
      @if($prefCode !== '')
      <div class="frx-tb-divider"></div>
      <div>
        <div class="frx-tb-label">Preferred Airline</div>
        <div class="frx-tb-value">{{ $prefName }}</div>
      </div>
      @endif
      <div class="frx-tb-spacer"></div>
      <button type="button" class="frx-modify-btn" id="frxModifyToggle" aria-expanded="{{ $cardGroups ? 'false' : 'true' }}" aria-controls="frxModifyPanel">Modify Search <span class="frx-modify-chev" aria-hidden="true">&#8964;</span></button>
    </div>
  @endif

  {{-- Starts open when a search found nothing, so the guest can adjust it
       straight away. --}}
  <div class="frx-modify-panel {{ $hasSearched && ! $cardGroups ? 'open' : '' }}" id="frxModifyPanel">
    @include('partials.flight-search-widget', [
      'action' => route('flights.search'),
      'from' => $searchParams['from'],
      'to' => $searchParams['to'],
      'departDate' => $searchParams['departDate'],
      'returnDate' => $searchParams['returnDate'],
      'adults' => $searchParams['adults'],
      'children' => $searchParams['children'],
      'infants' => $searchParams['infants'],
      'cabinClass' => $searchParams['cabinClass'],
      'tripType' => $searchParams['tripType'],
      'preferredAirline' => $searchParams['preferredAirline'] ?? '',
      'fareType' => $searchParams['fareType'] ?? 'REGULAR',
      'directFlightOnly' => $searchParams['directFlightOnly'] ?? false,
    ])
  </div>
  </div>

  @php
    // $searchError only ever carries an error from THIS request's own
    // search attempt — a redirect from review() (e.g. "session expired",
    // "select a flight for every leg", a TripJack Review failure) flashes
    // its message to session('booking_error') instead, which this page was
    // previously never reading, so those redirects landed on a bare
    // /flights/search with the error silently dropped and just the generic
    // empty-state message shown instead.
    // review() also puts a fixed ?notice= code on the URL — it survives
    // even if a background request from another tab consumed the flash.
    $noticeMessages = [
        'unavailable' => 'Sorry, that fare just sold out with the airline. Here are the latest fares — please choose another flight.',
        'review_failed' => 'We couldn’t confirm that fare with the airline. Please choose another flight.',
        'special_return' => 'Special Return fares can only be booked as a matched pair. Please pick the return fare marked “Pairs with your onward fare”, or choose regular fares on both flights.',
        'legs' => 'Please select a flight for every leg of your trip.',
        'stale' => 'You searched again in another tab, so we refreshed this list for this search. Please choose your flight again.',
        'expired' => 'Your search session has expired, so the fares were refreshed. Please choose your flight again.',
    ];
    $noticeCode = (string) request()->query('notice');
    $notice = $noticeMessages[$noticeCode] ?? null;
    // "Sold out" always uses our own wording; other codes prefer the fuller
    // flashed message when it's still there. Shown as a toast (the site's
    // global one, layouts.frontend) — the results stay the focus. Only a
    // failed search of THIS request stays inline, as it explains the empty
    // list below it.
    $toastMessage = $noticeCode === 'unavailable' ? $notice : (session('booking_error') ?: $notice);
    $displayError = $searchError;
  @endphp

  @if($displayError)
    <div class="frx-error">⚠️ {{ $displayError }}</div>
  @endif

  @if(! empty($searchParams['adjustments']))
    <div class="frx-error" role="status" style="background:#fff8e6;border-color:#f1d48a;color:#7a5a00">ℹ️ {{ implode(' ', $searchParams['adjustments']) }}</div>
  @endif

  @if($toastMessage)
    <script>
      window.addEventListener('load', function () {
        if (typeof showToast === 'function') {
          showToast(@json($noticeCode === 'unavailable' ? 'Fare sold out' : 'Please choose again'), @json($toastMessage), 'error');
        }
      });
    </script>
  @endif

  @if($results === null && ! $displayError)
    <div class="frx-empty">Enter your route and travel date above to see live fares.</div>
  @elseif(! $cardGroups && $displayError)
    {{-- The search itself failed (error shown above) — flights may well
         exist, so don't say "no flights". --}}
    <div class="frx-empty">We couldn't load flights just now. Please search again in a minute.</div>
  @elseif(! $cardGroups)
    <div class="frx-empty">No flights found for this route and date. Try adjusting your search.</div>
  @else
    <div class="frx-body" id="frxBody">
      <aside class="frx-sidebar" id="frxSidebar" aria-label="Filters">
        {{-- Phones only: the filters open as a full-screen page (like
             MakeMyTrip) with a back arrow on top and Apply at the bottom. --}}
        <div class="frx-sheet-head">
          <button type="button" class="frx-sheet-back" id="frxSheetClose" aria-label="Close filters">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg>
          </button>
          <div>
            <p class="frx-sheet-title">Filters</p>
            <p class="frx-sheet-count" id="frxSheetCount" aria-live="polite"></p>
          </div>
        </div>
        <div class="frx-side-block">
          <div class="frx-side-head">
            <p class="frx-side-title">Price</p>
            <button type="button" class="frx-block-toggle" aria-expanded="true" aria-label="Collapse price filter">&minus;</button>
          </div>
          <div class="frx-side-body">
            <div class="frx-range" id="frxPriceRange">
              <div class="frx-range-track"><div class="frx-range-fill" id="frxRangeFill"></div></div>
              <input type="range" id="frxRangeMin" min="{{ $minPrice }}" max="{{ $maxPrice }}" value="{{ $minPrice }}" step="1" aria-label="Minimum price">
              <input type="range" id="frxRangeMax" min="{{ $minPrice }}" max="{{ $maxPrice }}" value="{{ $maxPrice }}" step="1" aria-label="Maximum price">
            </div>
            <div class="frx-range-labels"><span id="frxRangeMinLabel">&#8377;{{ number_format($minPrice) }}</span><span id="frxRangeMaxLabel">&#8377;{{ number_format($maxPrice) }}</span></div>
            <div class="frx-price-row">
              <div class="fr-field"><label for="frxPriceMin">Min</label><div class="frx-price-input"><span>&#8377;</span><input type="number" id="frxPriceMin" value="{{ $minPrice }}" min="0"></div></div>
              <span class="frx-price-dash">&ndash;</span>
              <div class="fr-field"><label for="frxPriceMax">Max</label><div class="frx-price-input"><span>&#8377;</span><input type="number" id="frxPriceMax" value="{{ $maxPrice }}" min="0"></div></div>
              <button type="button" class="frx-price-apply" id="frxPriceApply">Apply</button>
            </div>
          </div>
        </div>

        @if($nearbyCount > 0)
          <div class="frx-side-block frx-side-block-tight">
            <label class="frx-check">
              <input type="checkbox" id="frxHideNearby">
              <span>Hide Nearby Airports</span>
              <span class="frx-check-count">{{ $nearbyCount }}</span>
            </label>
          </div>
        @endif

        <div class="frx-side-block">
          <div class="frx-side-head"><p class="frx-side-title">Popular Filters</p></div>
          <div class="frx-side-body">
            <div class="frx-chip-row" id="frxPopular">
              <span class="frx-chip" data-popular="stops:0">Non Stop</span>
              <span class="frx-chip" data-popular="stops:1">1 Stop</span>
              <span class="frx-chip" data-popular="dep:720">Departure: 12-18</span>
              <span class="frx-chip" data-popular="dep:1080">Departure: 18-00</span>
              @foreach($popularAirlines as $a)
                <span class="frx-chip" data-popular="airline:{{ $a['code'] }}">{{ $a['name'] }}</span>
              @endforeach
            </div>
          </div>
        </div>

        <div class="frx-side-block">
          <div class="frx-side-head">
            <p class="frx-side-title">Stops</p>
            <button type="button" class="frx-block-toggle" aria-expanded="true" aria-label="Collapse stops filter">&minus;</button>
          </div>
          <div class="frx-side-body">
            <div class="frx-seg" id="frxStopsFilter" role="group" aria-label="Stops">
              <button type="button" class="frx-seg-btn" data-stops="0">0</button>
              <button type="button" class="frx-seg-btn" data-stops="1">1</button>
              <button type="button" class="frx-seg-btn" data-stops="2">2</button>
              <button type="button" class="frx-seg-btn" data-stops="3">3+</button>
            </div>
          </div>
        </div>

        {{-- Departure / Arrival time of day, per leg (a return trip's two legs
             leave from different cities, so each gets its own buckets). --}}
        @foreach($cardGroups as $gKey => $g)
          @foreach([['dep', 'Departure From', $g['meta']['from']], ['arr', 'Arrival At', $g['meta']['to']]] as [$kind, $title, $code])
            @php $cityName = collect($g['flights'])->first()[$kind === 'dep' ? 'fromCity' : 'toCity'] ?: $code; @endphp
            <div class="frx-side-block">
              <div class="frx-side-head">
                <p class="frx-side-title">{{ $title }} {{ $cityName }}@if(count($cardGroups) > 1) <span class="frx-side-sub">({{ $g['meta']['label'] }})</span>@endif</p>
                <button type="button" class="frx-block-toggle" aria-expanded="true" aria-label="Collapse filter">&minus;</button>
              </div>
              <div class="frx-side-body">
                <div class="frx-seg frx-seg-time" role="group" aria-label="{{ $title }} {{ $cityName }}">
                  @foreach($timeBuckets as $b)
                    <button type="button" class="frx-seg-btn" data-time="{{ $kind }}" data-group="{{ $gKey }}" data-from="{{ $b['from'] }}" data-to="{{ $b['to'] }}">
                      <span class="frx-seg-icon">{!! $b['icon'] !!}</span>{{ $b['label'] }}
                    </button>
                  @endforeach
                </div>
                <button type="button" class="frx-timeframe-btn" data-timeframe-toggle>Select Specific Timeframe &#9719;</button>
                <div class="frx-timeframe" hidden data-timeframe="{{ $kind }}" data-group="{{ $gKey }}">
                  <select aria-label="From" data-tf="from">
                    @for($h = 0; $h < 24; $h++)<option value="{{ $h * 60 }}">{{ sprintf('%02d:00', $h) }}</option>@endfor
                  </select>
                  <span>to</span>
                  <select aria-label="To" data-tf="to">
                    @for($h = 1; $h <= 24; $h++)<option value="{{ $h * 60 }}" @selected($h === 24)>{{ $h === 24 ? '23:59' : sprintf('%02d:00', $h) }}</option>@endfor
                  </select>
                  <button type="button" class="frx-price-apply" data-tf-apply>Apply</button>
                  <button type="button" class="frx-link-btn" data-tf-clear>Clear</button>
                </div>
              </div>
            </div>
          @endforeach
        @endforeach

        <div class="frx-side-block">
          <div class="frx-side-head">
            <p class="frx-side-title">Baggage</p>
            <button type="button" class="frx-block-toggle" aria-expanded="true" aria-label="Collapse baggage filter">&minus;</button>
          </div>
          <div class="frx-side-body">
            <label class="frx-check"><input type="checkbox" id="frxShowCheckin"><span>Show Check-in Baggage</span></label>
          </div>
        </div>

        @if($fareGroupFacets->isNotEmpty())
          <div class="frx-side-block">
            <div class="frx-side-head">
              <p class="frx-side-title">Fare Type</p>
              <button type="button" class="frx-block-toggle" aria-expanded="true" aria-label="Collapse fare type filter">&minus;</button>
            </div>
            <div class="frx-side-body frx-check-list">
              @foreach($fareGroupFacets as $group => $count)
                <label class="frx-check"><input type="checkbox" data-filter="fareGroup" value="{{ $group }}"><span>{{ $group }}</span><span class="frx-check-count">{{ $count }}</span></label>
              @endforeach
            </div>
          </div>
        @endif

        <div class="frx-side-block">
          <div class="frx-side-head">
            <p class="frx-side-title">Flight Number <button type="button" class="frx-link-btn" id="frxFlightNoClear" hidden>Clear</button></p>
            <button type="button" class="frx-block-toggle" aria-expanded="true" aria-label="Collapse flight number filter">&minus;</button>
          </div>
          <div class="frx-side-body">
            <div class="frx-inline-add">
              <input type="text" id="frxFlightNoInput" placeholder="Eg. 123 or 6E-123" maxlength="10" autocomplete="off">
              <button type="button" id="frxFlightNoAdd" aria-label="Add flight number">+</button>
            </div>
            <div class="frx-tag-row" id="frxFlightNoTags"></div>
          </div>
        </div>

        <div class="frx-side-block">
          <div class="frx-side-head">
            <p class="frx-side-title">Airlines <button type="button" class="frx-link-btn" id="frxAirlineClear" hidden>Clear</button></p>
            <button type="button" class="frx-block-toggle" aria-expanded="true" aria-label="Collapse airlines filter">&minus;</button>
          </div>
          <div class="frx-side-body">
            <div class="frx-search-input">
              <span aria-hidden="true">&#9906;</span>
              <input type="search" id="frxAirlineSearch" placeholder="Search Airline Name" autocomplete="off">
            </div>
            <div class="frx-airline-list" id="frxAirlineFilter">
              @foreach($airlineFacets as $a)
                <label class="frx-airline-opt" data-name="{{ strtolower($a['name'].' '.$a['code']) }}">
                  <span class="frx-airline-opt-label">
                    <input type="checkbox" data-filter="airline" value="{{ $a['code'] }}">
                    {{ $a['name'] }} <span class="frx-airline-count">{{ $a['count'] }}</span>
                  </span>
                  <span class="frx-airline-price">&#8377;{{ number_format($a['minPrice']) }}</span>
                </label>
              @endforeach
            </div>
          </div>
        </div>

        <div class="frx-side-block">
          <div class="frx-side-head">
            <p class="frx-side-title">Cancellation Type</p>
            <button type="button" class="frx-block-toggle" aria-expanded="true" aria-label="Collapse cancellation filter">&minus;</button>
          </div>
          <div class="frx-side-body frx-check-list">
            <label class="frx-check"><input type="checkbox" data-filter="refundable" value="0"><span>Non Refundable</span><span class="frx-check-count">{{ $refundFacets['0'] }}</span></label>
            @if($refundFacets['2'] > 0)
              <label class="frx-check"><input type="checkbox" data-filter="refundable" value="2"><span>Partially Refundable</span><span class="frx-check-count">{{ $refundFacets['2'] }}</span></label>
            @endif
            <label class="frx-check"><input type="checkbox" data-filter="refundable" value="1"><span>Refundable</span><span class="frx-check-count">{{ $refundFacets['1'] }}</span></label>
          </div>
        </div>

        {{-- The rest start collapsed, like TripJack's "+" sections. --}}
        @if($depTerminalFacets->isNotEmpty() || $arrTerminalFacets->isNotEmpty())
          <div class="frx-side-block collapsed">
            <div class="frx-side-head">
              <p class="frx-side-title">Terminal</p>
              <button type="button" class="frx-block-toggle" aria-expanded="false" aria-label="Expand terminal filter">+</button>
            </div>
            <div class="frx-side-body frx-check-list">
              @if($depTerminalFacets->isNotEmpty())<p class="frx-check-heading">Departure</p>@endif
              @foreach($depTerminalFacets as $t)
                <label class="frx-check"><input type="checkbox" data-filter="depTerminal" value="{{ $t['value'] }}"><span>{{ $t['label'] }}</span><span class="frx-check-count">{{ $t['count'] }}</span></label>
              @endforeach
              @if($arrTerminalFacets->isNotEmpty())<p class="frx-check-heading">Arrival</p>@endif
              @foreach($arrTerminalFacets as $t)
                <label class="frx-check"><input type="checkbox" data-filter="arrTerminal" value="{{ $t['value'] }}"><span>{{ $t['label'] }}</span><span class="frx-check-count">{{ $t['count'] }}</span></label>
              @endforeach
            </div>
          </div>
        @endif

        <div class="frx-side-block collapsed">
          <div class="frx-side-head">
            <p class="frx-side-title">Airport</p>
            <button type="button" class="frx-block-toggle" aria-expanded="false" aria-label="Expand airport filter">+</button>
          </div>
          <div class="frx-side-body frx-check-list">
            <p class="frx-check-heading">Departure</p>
            @foreach($depAirportFacets as $ap)
              <label class="frx-check"><input type="checkbox" data-filter="depAirport" value="{{ $ap['code'] }}"><span>{{ $ap['code'] }} &middot; {{ $ap['name'] }}</span><span class="frx-check-count">{{ $ap['count'] }}</span></label>
            @endforeach
            <p class="frx-check-heading">Arrival</p>
            @foreach($arrAirportFacets as $ap)
              <label class="frx-check"><input type="checkbox" data-filter="arrAirport" value="{{ $ap['code'] }}"><span>{{ $ap['code'] }} &middot; {{ $ap['name'] }}</span><span class="frx-check-count">{{ $ap['count'] }}</span></label>
            @endforeach
          </div>
        </div>

        @if($layoverAirportFacets->isNotEmpty())
          <div class="frx-side-block collapsed">
            <div class="frx-side-head">
              <p class="frx-side-title">Layover Airport</p>
              <button type="button" class="frx-block-toggle" aria-expanded="false" aria-label="Expand layover airport filter">+</button>
            </div>
            <div class="frx-side-body frx-check-list">
              @foreach($layoverAirportFacets as $code => $count)
                <label class="frx-check"><input type="checkbox" data-filter="via" value="{{ $code }}"><span>{{ $code }}</span><span class="frx-check-count">{{ $count }}</span></label>
              @endforeach
            </div>
          </div>
        @endif

        @if($durationMax > $durationMin)
          <div class="frx-side-block collapsed">
            <div class="frx-side-head">
              <p class="frx-side-title">Duration</p>
              <button type="button" class="frx-block-toggle" aria-expanded="false" aria-label="Expand duration filter">+</button>
            </div>
            <div class="frx-side-body">
              <input type="range" class="frx-single-range" id="frxDurationMax" min="{{ $durationMin }}" max="{{ $durationMax }}" step="30" value="{{ $durationMax }}" aria-label="Maximum journey duration">
              <div class="frx-range-labels"><span>{{ $fmtDuration($durationMin) }}</span><span>Up to <b id="frxDurationLabel">{{ $fmtDuration($durationMax) }}</b></span></div>
            </div>
          </div>
        @endif

        @if($layoverCeil > 0)
          <div class="frx-side-block collapsed">
            <div class="frx-side-head">
              <p class="frx-side-title">Layover Duration</p>
              <button type="button" class="frx-block-toggle" aria-expanded="false" aria-label="Expand layover duration filter">+</button>
            </div>
            <div class="frx-side-body">
              <input type="range" class="frx-single-range" id="frxLayoverMax" min="0" max="{{ $layoverCeil }}" step="30" value="{{ $layoverCeil }}" aria-label="Maximum layover">
              <div class="frx-range-labels"><span>0h</span><span>Longest layover up to <b id="frxLayoverLabel">{{ $fmtDuration($layoverCeil) }}</b></span></div>
              <p class="frx-price-hint">Non-stop flights are always included.</p>
            </div>
          </div>
        @endif

        <span class="frx-reset-btn" id="frxResetFilters">Reset all filters</span>
        <div class="frx-sheet-foot">
          <button type="button" class="frx-sheet-apply" id="frxSheetApply">Apply</button>
        </div>
      </aside>

      <main class="frx-main">
        {{-- Round trip (no date strip, picks per column): Filters and Share by on one line. --}}
        <div @class(['frx-main-head', 'frx-main-head--compact' => ! $showDateStrip && $splitReturn])>
          <div class="frx-head-row">
            <button type="button" class="frx-side-toggle" id="frxSideToggle" aria-controls="frxSidebar" aria-expanded="true" title="Hide filters">&laquo; Filters</button>
            @if($showDateStrip)
              <div class="frx-dates" id="frxDates"
                data-current="{{ $searchParams['departDate'] }}"
                data-current-fare="{{ $currentDayFare }}"
                data-return="{{ $searchParams['tripType'] === 'return' ? $searchParams['returnDate'] : '' }}"
                data-today="{{ now()->toDateString() }}">
                <button type="button" class="frx-dates-nav" id="frxDatesPrev" aria-label="Earlier dates">&lsaquo;</button>
                <div class="frx-dates-track" id="frxDatesTrack"></div>
                <button type="button" class="frx-dates-nav" id="frxDatesNext" aria-label="Later dates">&rsaquo;</button>
              </div>
            @endif
          </div>

          <div class="frx-picks-row">
            {{-- Round trip: each column has its own Cheapest / Fastest instead. --}}
            @unless($splitReturn)
            <div class="frx-picks">
              <button type="button" class="frx-pick active" data-sort="price" data-dir="asc">
                <span class="frx-pick-icon">&#8377;</span>
                <span>
                  <span class="frx-pick-title">Cheapest</span>
                  {{-- One short line: per-flight figures for several legs read as clutter. --}}
                  <span class="frx-pick-line">@include('partials.flight-quick-pick-line', ['picks' => $quickPicks['cheapest'], 'kind' => 'cheapest'])</span>
                </span>
              </button>
              <button type="button" class="frx-pick" data-sort="duration" data-dir="asc">
                <span class="frx-pick-icon">&#9889;&#xFE0E;</span>
                <span>
                  <span class="frx-pick-title">Fastest</span>
                  {{-- One short line: per-flight figures for several legs read as clutter. --}}
                  <span class="frx-pick-line">@include('partials.flight-quick-pick-line', ['picks' => $quickPicks['fastest'], 'kind' => 'fastest'])</span>
                </span>
              </button>
            </div>
            @endunless
            <div class="frx-share">
              <span>Share by:</span>
              <a class="frx-share-btn" id="frxShareWa" href="#" target="_blank" rel="noopener" title="Share on WhatsApp" aria-label="Share on WhatsApp">
                <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2a8.2 8.2 0 0 1-4.2-1.1l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8s-.4-.1-.6.1-.7.8-.8 1-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.3-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.8 11.9 11.9 0 0 0 4.6 4c1.7.7 2.3.8 3.2.6a2.7 2.7 0 0 0 1.8-1.3 2.2 2.2 0 0 0 .1-1.3c0-.1-.2-.2-.4-.3z"/></svg>
              </a>
              <a class="frx-share-btn" id="frxShareMail" href="#" title="Share by email" aria-label="Share by email">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
              </a>
              <button type="button" class="frx-share-btn" id="frxShareCopy" title="Copy link" aria-label="Copy link">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M10 14a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-1 1"/><path d="M14 10a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l1-1"/></svg>
              </button>
              <span class="frx-share-copied" id="frxShareCopied" hidden>Link copied</span>
            </div>
          </div>
        </div>

        {{-- A direct child of .frx-main (not of .frx-main-head) so it can stay
             pinned for the whole length of the flight list. --}}
        @if($multiTabs)
          {{-- Multi-City: one tab per flight; the list below shows that flight only. --}}
          <div class="frx-mc-tabs" id="frxMcTabs" role="tablist" aria-label="Your flights">
            @foreach($cardGroups as $key => $group)
              @php
                $tabFirst = collect($group['flights'])->first();
                $tabFrom = $tabFirst['fromCity'] ?? '' ?: $group['meta']['from'];
                $tabTo = $tabFirst['toCity'] ?? '' ?: $group['meta']['to'];
              @endphp
              <button type="button" role="tab" class="frx-mc-tab {{ $loop->first ? 'active' : '' }}" data-leg="{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">
                <span class="frx-mc-tab-route">{{ $tabFrom }} <span aria-hidden="true">&rarr;</span> {{ $tabTo }}</span>
                <span class="frx-mc-tab-date">{{ $group['meta']['label'] }}{{ $group['meta']['date'] ? ' · '.\Carbon\Carbon::parse($group['meta']['date'])->format('D, d M Y') : '' }}</span>
              </button>
            @endforeach
          </div>
        @endif

        {{-- Round trip: each column has its own sort row instead. --}}
        @unless($splitReturn)
        <div class="frx-sortbar-sentinel" id="frxSortSentinel"></div>
        <div class="frx-sortbar" id="frxSortbar">
            <span class="frx-sortbar-label">Sort by</span>
            <div class="frx-sort-keys">
              <button type="button" class="frx-sort-btn" data-sort="departure">Departure <span class="frx-sort-arrow">&#9650;</span></button>
              <button type="button" class="frx-sort-btn" data-sort="duration">Duration <span class="frx-sort-arrow">&#9650;</span></button>
              <button type="button" class="frx-sort-btn" data-sort="arrival">Arrival <span class="frx-sort-arrow">&#9650;</span></button>
              <button type="button" class="frx-sort-btn active" data-sort="price">Price <span class="frx-sort-arrow">&#9650;</span></button>
            </div>        </div>
        @endunless

        <form method="POST" action="{{ route('flights.review') }}" id="frReviewForm" target="_blank" @class(['frx-rt' => $splitReturn, 'frx-mc' => $multiTabs]) data-fares-shown="{{ $splitReturn ? 3 : 4 }}">
          @csrf
          <input type="hidden" name="search_id" value="{{ $searchParams['searchId'] ?? '' }}">

          @if($splitReturn)
            {{-- Phones/tablets: one list at a time instead of the outbound list
                 followed by the whole return list (hidden on wider screens). --}}
            <div class="frx-rt-tabs" role="tablist" aria-label="Choose your flights">
              @foreach($cardGroups as $key => $group)
                <button type="button" role="tab" class="frx-rt-tab {{ $loop->first ? 'active' : '' }}" data-leg="{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">
                  <span class="frx-rt-tab-step">{{ $loop->first ? '1. Outbound' : '2. Return' }}</span>
                  <span class="frx-rt-tab-route">{{ $group['meta']['from'] ?? '' }} → {{ $group['meta']['to'] ?? '' }}</span>
                </button>
              @endforeach
            </div>
          @endif

          <div @class(['frx-groups', 'frx-rt-grid' => $splitReturn])>
          @foreach($cardGroups as $key => $group)
            <section class="frx-group" data-leg="{{ $key }}" @if($multiTabs && ! $loop->first) hidden @endif>
            @if($splitReturn)
              @php
                // TripJack's layout: this leg's Cheapest / Fastest, its route
                // heading, then its own sort row.
                $legIndex = array_search($key, array_keys($cardGroups), true);
                $legFirst = collect($group['flights'])->first();
                $legFromCity = $legFirst['fromCity'] ?? '' ?: $group['meta']['from'];
                $legToCity = $legFirst['toCity'] ?? '' ?: $group['meta']['to'];
              @endphp
              <div class="frx-leg-picks">
                @foreach([['cheapest', 'price', '&#8377;', 'Cheapest'], ['fastest', 'duration', '&#9889;&#xFE0E;', 'Fastest']] as [$pickKind, $pickSort, $pickIcon, $pickTitle])
                  @php $pick = $quickPicks[$pickKind][$legIndex]; @endphp
                  <button type="button" class="frx-leg-pick {{ $pickKind === 'cheapest' ? 'active' : '' }}" data-group="{{ $key }}" data-sort="{{ $pickSort }}" data-dir="asc">
                    <span class="frx-pick-icon">{!! $pickIcon !!}</span>
                    <span>
                      <span class="frx-pick-title">{{ $pickTitle }}</span>
                      <span class="frx-pick-line">@include('partials.flight-quick-pick-line', ['picks' => [$pick], 'kind' => $pickKind])</span>
                    </span>
                  </button>
                @endforeach
              </div>
              <p class="frx-group-title" id="frxGroupTitle_{{ $key }}">
                {{ $legFromCity }} &rarr; {{ $legToCity }}
                <span class="frx-group-date">{{ $group['meta']['date'] ? \Carbon\Carbon::parse($group['meta']['date'])->format('D, j M Y') : '' }}</span>
              </p>
              <div class="frx-leg-sort" role="group" aria-label="Sort {{ $group['meta']['label'] }} flights">
                <span class="frx-leg-sort-label">Sort by:</span>
                <button type="button" class="frx-leg-sort-btn" data-group="{{ $key }}" data-sort="duration">Duration <span class="frx-sort-arrow">&#9650;</span></button>
                <button type="button" class="frx-leg-sort-btn" data-group="{{ $key }}" data-sort="departure">Departure <span class="frx-sort-arrow">&#9650;</span></button>
                <button type="button" class="frx-leg-sort-btn" data-group="{{ $key }}" data-sort="arrival">Arrival <span class="frx-sort-arrow">&#9650;</span></button>
                <button type="button" class="frx-leg-sort-btn active" data-group="{{ $key }}" data-sort="price">Price <span class="frx-sort-arrow">&#9650;</span></button>
              </div>
            @else
            <p class="frx-group-title" id="frxGroupTitle_{{ $key }}">
              {{ $group['meta']['label'] }} &middot; {{ $group['meta']['from'] }} &rarr; {{ $group['meta']['to'] }}
            </p>
            @endif

            {{-- Round trip: each column scrolls on its own (see .frx-leg-scroll). --}}
            <div class="frx-leg-scroll">
            <div class="frx-group-list" data-group="{{ $key }}">
            @foreach($group['flights'] as $fIdx => $flight)
              @php $rowId = 'frxRow_'.$key.'_'.$fIdx; @endphp
              <div class="frx-flight"
                data-stops="{{ min(3, $flight['stops']) }}"
                data-group="{{ $key }}"
                data-dep-minute="{{ $flight['depMinute'] }}"
                data-arr-minute="{{ $flight['arrMinute'] }}"
                data-dep-airport="{{ $flight['depAirport'] }}"
                data-arr-airport="{{ $flight['arrAirport'] }}"
                data-dep-terminal="{{ $flight['fromTerminal'] ? $flight['depAirport'].'|'.$flight['fromTerminal'] : '' }}"
                data-arr-terminal="{{ $flight['toTerminal'] ? $flight['arrAirport'].'|'.$flight['toTerminal'] : '' }}"
                data-nearby="{{ $flight['depAirport'] !== $group['meta']['from'] || $flight['arrAirport'] !== $group['meta']['to'] ? '1' : '0' }}"
                data-via="{{ implode(',', $flight['via']) }}"
                data-layover="{{ $flight['layoverMax'] }}"
                data-flight-nos="{{ implode(',', $flight['flightNos']) }}"
                data-airline="{{ $flight['airlineCode'] }}"
                data-airline-name="{{ $flight['airlineName'] }}"
                data-flight-label="{{ implode(', ', $flight['flightNos']) ?: $flight['airlineCode'].'-'.$flight['flightNo'] }}"
                data-times="{{ $flight['depTime'] }} {{ $flight['depAirport'] }} → {{ $flight['arrTime'] }} {{ $flight['arrAirport'] }}"
                data-price="{{ (int) $flight['minPrice'] }}"
                data-duration="{{ (int) $flight['duration'] }}"
                data-departure="{{ $flight['depSort'] }}"
                data-arrival="{{ $flight['arrSort'] }}"
                data-order="{{ $fIdx }}"
                data-match="1"
                {{-- Only the first page of each list is laid out on load; the
                     rest are revealed 20 at a time as the guest scrolls. --}}
                @if($fIdx >= $pageSize) style="display:none" @endif>

                @php
                  // TripJack-style card: airline | journey | fare list | actions.
                  $cardDate = fn ($raw) => $raw ? \Carbon\Carbon::parse($raw)->format('M d') : '';
                  $seatsLeft = collect($flight['options'])->pluck('seatsLeft')->filter(fn ($s) => is_numeric($s) && (int) $s > 0)->min();
                  $isNearby = $flight['depAirport'] !== $group['meta']['from'] || $flight['arrAirport'] !== $group['meta']['to'];
                  $arrivesNextDay = count($flight['legs']) === 1 && ($flight['legs'][0]['nextDay'] ?? false);
                  // "NDC_XPRESS_PROMO" → "NDC Xpress Promo", OFFER_FARE_WITH_PNR → "Instant Offer Fare" (TripJack portal's names)
                  $fareLabel = fn ($id) => \App\Support\FareLabel::for($id);
                @endphp
                <div class="frx-flight-main{{ count($flight['legs']) > 1 ? ' frx-flight-main--legs' : '' }}">
                  <div class="frx-col-airline">
                    <div class="frx-card-airline">
                      <img src="https://images.kiwi.com/airlines/64/{{ $flight['airlineCode'] }}.png" loading="lazy" decoding="async" width="34" height="34" onerror="this.onerror=null;this.src='https://ui-avatars.com/api/?name={{ urlencode($flight['airlineName']) }}&background=1a1a1a&color=C9A84C&size=64'" alt="{{ $flight['airlineName'] }}">
                      <div>
                        <div class="frx-card-airline-name">{{ $flight['airlineName'] }}</div>
                        <div class="frx-card-flightno">{{ implode(', ', $flight['flightNos']) ?: $flight['airlineCode'].' '.$flight['flightNo'] }}</div>
                      </div>
                    </div>
                    <button type="button" class="frx-details-toggle frx-view-details" data-target="{{ $rowId }}">View Details <span class="frx-toggle-icon">+</span></button>
                    {{-- Only worth saying when seats are running out. --}}
                    @if($seatsLeft && $seatsLeft <= 5)
                      <div class="frx-seats-left">Only {{ $seatsLeft }} {{ $seatsLeft === 1 ? 'seat' : 'seats' }} left</div>
                    @endif
                  </div>

                  <div class="frx-col-journey">
                  @if(count($flight['legs']) > 1)
                    {{-- COMBO itinerary: one line per leg (Onward / Return, or each Multi-City flight). --}}
                    <div class="frx-card-legs">
                      @foreach($flight['legs'] as $lIdx => $leg)
                        {{-- One row per flight, each with its own airline (TripJack's own layout). --}}
                        <div class="frx-card-leg" aria-label="{{ $group['meta']['legLabels'][$lIdx] ?? 'Flight '.($lIdx + 1) }}">
                          <div class="frx-leg-airline">
                            <img src="https://images.kiwi.com/airlines/64/{{ $leg['airlineCode'] }}.png" loading="lazy" decoding="async" width="26" height="26" onerror="this.onerror=null;this.src='https://ui-avatars.com/api/?name={{ urlencode($leg['airlineName'] ?: $leg['airlineCode']) }}&background=1a1a1a&color=C9A84C&size=64'" alt="">
                            <div>
                              <div class="frx-leg-airline-name">{{ $leg['airlineName'] ?: $leg['airlineCode'] }}</div>
                              <div class="frx-leg-flightno">{{ $leg['flightNos'] ?: $leg['airlineCode'].'-'.$leg['flightNo'] }}</div>
                            </div>
                          </div>
                          <div class="frx-leg-time">
                            <div class="frx-card-time-sub">{{ $leg['from'] }}</div>
                            <div class="frx-card-time-val">{{ $leg['depTime'] }}</div>
                            <div class="frx-card-time-date">{{ \Illuminate\Support\Str::after($leg['depDate'], ', ') }}</div>
                          </div>
                          <div class="frx-card-path">
                            <div class="frx-card-stops" @if($leg['via']) title="via {{ implode(', ', $leg['via']) }}" @endif>{{ $leg['stops'] === 0 ? 'Non-Stop' : $leg['stops'].' Stop(s)' }}</div>
                            <div class="frx-card-path-line"></div>
                            <div class="frx-card-duration">{{ $leg['duration'] ? $fmtDuration($leg['duration']) : '' }}@if($leg['via'])<span class="frx-card-via"> &middot; via {{ implode(', ', $leg['via']) }}</span>@endif</div>
                          </div>
                          <div class="frx-leg-time frx-leg-time-end">
                            <div class="frx-card-time-sub">{{ $leg['to'] }}</div>
                            <div class="frx-card-time-val">{{ $leg['arrTime'] }}@if($leg['nextDay'])<sup class="frx-next-day">+1</sup>@endif</div>
                            <div class="frx-card-time-date">{{ $leg['arrDate'] }}</div>
                          </div>
                        </div>
                      @endforeach
                    </div>
                  @else
                    <div class="frx-card-times">
                      <div class="frx-card-time">
                        <div class="frx-card-time-sub">{{ $flight['depAirport'] ?: $group['meta']['from'] }}</div>
                        <div class="frx-card-time-val">{{ $flight['depTime'] }}</div>
                        <div class="frx-card-time-date">{{ $cardDate($flight['depDateTimeRaw']) }}</div>
                      </div>
                      <div class="frx-card-path">
                        <div class="frx-card-stops" @if($flight['via']) title="via {{ implode(', ', $flight['via']) }}" @endif>{{ $flight['stops'] === 0 ? 'Non-Stop' : $flight['stops'].' Stop(s)' }}</div>
                        <div class="frx-card-path-line"></div>
                        <div class="frx-card-duration">{{ $flight['duration'] ? $fmtDuration($flight['duration']) : '' }}@if($flight['via'])<span class="frx-card-via"> &middot; via {{ implode(', ', $flight['via']) }}</span>@endif</div>
                        @if($isNearby)<span class="frx-nearby-chip">Nearby Airport</span>@endif
                      </div>
                      <div class="frx-card-time">
                        <div class="frx-card-time-sub">{{ $flight['arrAirport'] ?: $group['meta']['to'] }}</div>
                        <div class="frx-card-time-val">{{ $flight['arrTime'] }}@if($arrivesNextDay)<sup class="frx-next-day">+1</sup>@endif</div>
                        <div class="frx-card-time-date">{{ $cardDate($flight['arrDateTimeRaw']) }}</div>
                      </div>
                    </div>
                    @if($arrivesNextDay)
                      <div class="frx-arrives-note"><span aria-hidden="true">&#9992;</span> Flight arrives after 1 day</div>
                    @endif
                  @endif
                  </div>

                  {{-- Fare list: each option on its own line (price, fare type,
                       cabin & refundability). The first 4 show; the rest sit
                       behind "+N more fares" (see frxSyncMoreFares). --}}
                  <div class="frx-col-fares frx-flight-options">
                    @foreach($flight['options'] as $oIdx => $opt)
                      @php
                        $refundLabel = ['Non-Refundable', 'Refundable', 'Partially Refundable'][$opt['refundType']];
                        $refundClass = ['non', 'ok', 'part'][$opt['refundType']];
                        $cabin = $titleCase($opt['cabinClass'] ?? $searchParams['cabinClass']);
                      @endphp
                      <label class="frx-opt-row" data-special-return="{{ $opt['isSpecialReturn'] ? '1' : '0' }}" data-fare-group="{{ $opt['fareGroup'] }}" data-refundable="{{ $opt['refundType'] }}">
                        <input type="radio" name="price_ids[{{ $key }}]" value="{{ $opt['id'] }}" required class="frx-radio" data-price="{{ (int) $opt['price'] }}" data-amount="{{ $opt['price'] }}" data-special-return="{{ $opt['isSpecialReturn'] ? '1' : '0' }}" @if($opt['isSpecialReturn']) data-sri="{{ $opt['sri'] }}" data-msri="{{ implode(',', $opt['msri']) }}" data-airline="{{ $flight['airlineCode'] }}" @endif>
                        {{-- Must stay a direct child of the label: the Special
                             Return script inserts its badge right before it. --}}
                        <span class="frx-opt-price">&#8377;{{ \App\Support\FlightMoney::format($opt['price']) }}</span>
                        <span class="frx-opt-meta">
                          <span class="frx-opt-fareid">{{ $fareLabel($opt['fareIdentifier']) }}</span>
                          <span class="frx-opt-desc">{{ $cabin }}, <span class="frx-refund-{{ $refundClass }}">{{ $refundLabel }}</span></span>
                          @if($opt['isFlex'])
                            {{-- Search doc: TJ_FLEX has no cancellation fee only if cancelled
                                 at least 24 hours before departure, and the flex charge
                                 itself is non-refundable — say so on the tag. --}}
                            <span class="frx-opt-flex" title="No airline cancellation fee if you cancel at least 24 hours before departure. The flex charge{{ $opt['flexCharge'] > 0 ? ' of ₹'.number_format($opt['flexCharge']).' per adult' : '' }} included in this fare is non-refundable.">Zero Cancellation Fee &middot; 24h+{{ $opt['flexCharge'] > 0 ? ' · ₹'.number_format($opt['flexCharge']).' flex charge non-refundable' : '' }}</span>
                          @endif
                          @if($opt['baggageCheckin'])<span class="frx-opt-bag" title="Check-in baggage">&#129523;&#xFE0E; {{ $opt['baggageCheckin'] }}</span>@endif
                        </span>
                      </label>
                    @endforeach
                    <button type="button" class="frx-more-fares" hidden></button>
                  </div>

                  <div class="frx-col-actions">
                    <button type="button" class="frx-row-continue-btn frx-book-btn" data-group="{{ $key }}">{{ $multiTabs && ! $loop->parent->last ? 'Select' : 'Book' }}</button>
                    {{-- One-way only: like TripJack, round trip and multi-city have no Compare. --}}
                    @if(count($flight['options']) > 1 && $searchParams['tripType'] === 'oneway')
                      <button type="button" class="frx-details-toggle frx-compare-btn" data-row="{{ $rowId }}" data-group="{{ $key }}">Compare <span aria-hidden="true">&#9662;</span></button>
                    @endif
                  </div>
                </div>

                {{-- Filled in by the browser on first "View Details" (see frxFlightData). --}}
                <div class="frx-flight-details" id="{{ $rowId }}"></div>
              </div>
            @endforeach
            </div>
            {{-- Scroll loader: when this comes near the viewport the next
                 page of this list is revealed. The skeleton is what shows if
                 the guest outruns it. --}}
            <div class="frx-load-more" data-group="{{ $key }}" @if(count($group['flights']) <= $pageSize) hidden @endif aria-hidden="true">
              @for($s = 0; $s < 2; $s++)
                <div class="frx-skel">
                  <div class="frx-skel-row"><span class="w-logo"></span><span class="w-time"></span><span class="w-line"></span><span class="w-time"></span><span class="w-fare"></span><span class="w-btn"></span></div>
                  <div class="frx-skel-row"><span class="w-opt"></span><span class="w-opt"></span><span class="w-opt"></span></div>
                </div>
              @endfor
            </div>
            </div>
            </section>
          @endforeach
          </div>

          @if($bottomBar)
            {{-- Every pick, the total and Book (filled in by frxRtBar). --}}
            <div class="frx-rt-bar" id="frxRtBar" style="--frx-bar-legs: {{ count($cardGroups) }};">
              @foreach($cardGroups as $key => $group)
                <button type="button" class="frx-rt-pick" data-group="price_ids[{{ $key }}]" data-title="frxGroupTitle_{{ $key }}" data-leg="{{ $key }}" aria-label="{{ $group['meta']['label'] }}: change">
                  <img alt="" width="30" height="30" hidden>
                  <span class="frx-rt-pick-body">
                    <span class="frx-rt-pick-label">{{ $group['meta']['label'] }}</span>
                    <span class="frx-rt-pick-flight">Select a flight</span>
                    <span class="frx-rt-pick-times"></span>
                  </span>
                  <span class="frx-rt-pick-price"></span>
                </button>
              @endforeach
              <div class="frx-rt-total">
                <span class="frx-rt-total-label">Total{{ ($searchParams['adults'] + $searchParams['children'] + $searchParams['infants']) > 1 ? ' for all travellers' : '' }}</span>
                <span class="frx-rt-total-val" id="frxRtTotal">—</span>
              </div>
              <button type="button" class="frx-rt-book" id="frxRtBook">Book</button>
            </div>
          @endif

          <p class="frx-no-match" id="frxNoMatch" style="display:none;">No fares match the selected filters.</p>
          <p class="frx-no-match" id="frxSpecialReturnWarning" style="display:none;color:#f3a3a3;">⚠️ Special Return fares can only be booked as a matched pair — on the other flight, pick the fare marked “Pairs with your … fare” (shown at the top of that list), or choose regular fares on both flights instead.</p>
        </form>
      </main>
    </div>

    {{-- Search doc: priceIds are valid for 15 minutes. After that, Review
         would reject them, so the guest is asked to refresh instead. --}}
    <div class="frx-stale" id="frxStale" role="alertdialog" aria-modal="true" aria-labelledby="frxStaleTitle" hidden>
      <div class="frx-stale-box">
        <div class="frx-stale-icon" aria-hidden="true">&#8635;</div>
        <h2 id="frxStaleTitle">Prices May Have Changed</h2>
        <p>These fares were fetched over 15 minutes ago, and airlines update prices and seat availability constantly. Refresh to see the latest fares before booking.</p>
        <button type="button" class="frx-stale-refresh" id="frxStaleRefresh">Refresh Results</button>
        <button type="button" class="frx-stale-dismiss" id="frxStaleDismiss">Keep browsing</button>
      </div>
    </div>

    <div class="frx-compare-overlay" id="frxCompareOverlay">
      <div class="frx-compare-modal">
        <div class="frx-compare-head">
          <div>
            <p class="frx-compare-title">Compare Fares</p>
            <p class="frx-compare-sub" id="frxCompareSub"></p>
          </div>
          <button type="button" class="frx-compare-close" id="frxCompareClose">&times;</button>
        </div>
        <div class="frx-compare-scroll">
          <p class="frx-compare-hint" id="frxCompareHint" style="display:none;">&larr; Scroll sideways to see all fare options &rarr;</p>
          <div class="frx-compare-track-wrap">
            <div class="frx-compare-scroll-track" id="frxCompareScrollTrack">
              <div class="frx-compare-grid" id="frxCompareTable"></div>
            </div>
            <div class="frx-compare-fade" id="frxCompareFade"><span class="frx-compare-fade-arrow">&rsaquo;</span></div>
          </div>
          <ul class="frx-compare-notes">
            <li>The airline fee is indicative, which will depend upon the time of cancellation / re-issue as per the airline fare rules.</li>
            <li>Mentioned fees are Per Pax Per Sector.</li>
            <li>Apart from airline charges, GST + RAF + applicable charges if any, will be charged.</li>
            <li>For more clarity, please check the Fare Rules tab under View Details.</li>
          </ul>
        </div>
      </div>
    </div>
  @endif
</div>
@endsection

@push('scripts')
{{-- JSON_HEX_TAG turns "<" into <, so no value can close this tag. --}}
<script type="application/json" id="frxFlightData">{!! json_encode($flightData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
@pageScript('pages/flight-results')
<script>
  // Server values for this page's script (assets/js/pages/flight-results-2.js).
  window.flightResultsPage = {{ Js::from([
    'pageSize' => (int) $pageSize,
    'minPrice' => $minPrice,
    'maxPrice' => $maxPrice,
    'baseQuery' => $stripQuery,
    'fareCalendarUrl' => route('flights.fare-calendar.ajax'),
    'searchUrl' => route('flights.search'),
    'fareRuleUrl' => route('flights.fare-rule.ajax'),
  ]) }};
</script>
@pageScript('pages/flight-results-2')
@endpush
