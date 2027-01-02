@extends('layouts.frontend')

{{-- Shown at once for a hotel search not priced yet (HotelController::hotels):
     it asks for the results straight away and stays on screen until they
     arrive, instead of the guest staring at a blank page while TripJack
     prices the city. --}}
@section('meta_title', 'Searching hotels | TYT Luxe')
@section('meta_robots', 'noindex, nofollow')

@push('styles')
<style>
  .hs-wrap { min-height: 70vh; display: flex; align-items: center; justify-content: center; padding: 140px 20px 80px; text-align: center; }
  .hs-box { max-width: 520px; }
  .hs-spinner { width: 46px; height: 46px; margin: 0 auto 26px; border: 3px solid rgba(201,168,76,0.22); border-top-color: var(--gold, #c9a84c); border-radius: 50%; animation: hsSpin 0.9s linear infinite; }
  @keyframes hsSpin { to { transform: rotate(360deg); } }
  .hs-title { font-family: 'Playfair Display', serif; font-size: 28px; color: #fff; margin: 0 0 12px; line-height: 1.3; }
  .hs-sub { font-family: 'Outfit', 'Jost', sans-serif; font-size: 15px; color: rgba(255,255,255,0.7); margin: 0 0 6px; }
  .hs-note { font-family: 'Outfit', 'Jost', sans-serif; font-size: 13px; color: rgba(255,255,255,0.5); margin: 18px 0 0; }
  .hs-note a { color: var(--gold, #c9a84c); }
  @media (prefers-reduced-motion: reduce) { .hs-spinner { animation: none; } }
</style>
@endpush

@section('content')
<div class="hs-wrap">
  <div class="hs-box" role="status" aria-live="polite">
    <div class="hs-spinner" aria-hidden="true"></div>
    <h1 class="hs-title">Finding the best hotels in {{ $place }}</h1>
    <p class="hs-sub">
      {{ \Illuminate\Support\Carbon::parse($checkIn)->format('d M') }} – {{ \Illuminate\Support\Carbon::parse($checkOut)->format('d M Y') }}
      · {{ $roomCount }} {{ Str::plural('room', $roomCount) }}, {{ $adults }} {{ Str::plural('adult', $adults) }}@if($children > 0), {{ $children }} {{ Str::plural('child', $children) }}@endif
    </p>
    <p class="hs-sub">Checking live prices and availability…</p>
    <p class="hs-note">This usually takes a few seconds.</p>
    <noscript><p class="hs-note"><a href="{{ $resultsUrl }}">Show the results</a></p></noscript>
  </div>
</div>
<script>
  // The browser keeps this screen up until the results page arrives; replace
  // so Back skips this screen.
  window.location.replace(@json($resultsUrl));
</script>
@endsection
