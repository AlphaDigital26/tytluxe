@extends('layouts.frontend')

{{-- Shown at once for a hotel search not priced yet (HotelController::hotels):
     it asks for the results straight away and stays on screen until they
     arrive, instead of the guest staring at a blank page while TripJack
     prices the city. The look (skeleton of the results with a small card)
     is shared with the overlay hotels.js shows the moment Search is clicked,
     so the guest sees one screen from click to results. --}}
@section('meta_title', 'Searching hotels | TYT Luxe')
@section('meta_robots', 'noindex, nofollow')

@section('content')
@php
  $summary = \Illuminate\Support\Carbon::parse($checkIn)->format('d M').' – '.\Illuminate\Support\Carbon::parse($checkOut)->format('d M Y')
    .' · '.$roomCount.' '.Str::plural('room', $roomCount).', '.$adults.' '.Str::plural('adult', $adults)
    .($children > 0 ? ', '.$children.' '.Str::plural('child', $children) : '');
@endphp
@include('partials.hotel-search-skeleton', ['place' => $place, 'summary' => $summary])
<noscript><p style="position:fixed;left:0;right:0;bottom:40px;z-index:100001;text-align:center;font-family:sans-serif"><a href="{{ $resultsUrl }}" style="color:#C9A84C">Show the results</a></p></noscript>
<script>
  // The browser keeps this screen up until the results page arrives; replace
  // so Back skips this screen. Started only once the screen has been drawn
  // (its styles are inline, so it needs nothing else): going at once cut off
  // its styles and fonts half-loaded (grey page, invisible text, icons as boxes).
  // Keeps the #part (e.g. #htlResults from the home page's collections): the
  // server never sees it, so without this the results opened at the top of
  // the page on a first visit and only scrolled to the results the second time.
  (function () {
    var url = @json($resultsUrl) + (window.location.hash || '');
    var go = function () { requestAnimationFrame(function () { setTimeout(function () { window.location.replace(url); }, 60); }); };
    if (document.readyState !== 'loading') go(); else document.addEventListener('DOMContentLoaded', go, { once: true });
  })();
</script>
@endsection
