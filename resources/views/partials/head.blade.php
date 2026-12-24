<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

{{-- Inlined so the skip-link is off-screen from the very first paint —
     it must not depend on style.css (loaded further down) finishing first,
     or it flashes visible/unstyled over the header for a moment on every
     load (worse on this dev server, which serves one request at a time). --}}
<style>.skip-link{position:absolute;top:-1000px;left:8px;z-index:9999;}</style>

{{-- ══════════════════════════════════════════
     PER-PAGE SEO META (overrideable per page)
══════════════════════════════════════════ --}}
{{-- Long dashes become plain hyphens in titles and descriptions: some crawlers
     (Bing's inspector) misread them as "â&#128;&#148;". --}}
@php($plainDash = fn ($text) => str_replace(['—', '–'], '-', $text))
@php($fitTitle = function ($t) { $t = trim(html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8')); if (mb_strlen($t) > 70) { $cut = mb_strrpos($t, ' | '); $brand = $cut !== false ? mb_substr($t, $cut) : ''; $main = $cut !== false ? mb_substr($t, 0, $cut) : $t; $room = 70 - mb_strlen($brand); if (mb_strlen($main) > $room) { $main = mb_substr($main, 0, $room); $main = rtrim(preg_replace('/\s+\S*$/u', '', $main), ' -,&|'); } $t = $main.$brand; } return e($t); })
<title>{!! $fitTitle($plainDash($__env->yieldContent('meta_title', 'Take Your Trip (TYT Luxe) - Luxury Hotels, Flights & Packages'))) !!}</title>
{{-- Search suggestions kept in the browser are dropped when this changes (Hotel::visibilityVersion()). --}}
<meta name="tyt-hotel-v" content="{{ \App\Models\Hotel::visibilityVersion() }}">
<meta name="description" content="{!! $plainDash($__env->yieldContent('meta_description', 'Take Your Trip (TYT Luxe) — book handpicked luxury hotels, flights, cruises and holiday packages online, with a 2-hour WhatsApp reply.')) !!}">
<meta name="robots" content="@yield('meta_robots', 'index, follow')">
<meta name="author" content="Take Your Trip (TYT Luxe)">
<meta name="referrer" content="no-referrer-when-downgrade">

{{-- ══════════════════════════════════════════
     CANONICAL URL
══════════════════════════════════════════ --}}
<link rel="canonical" href="@yield('canonical', url()->current())">

{{-- ══════════════════════════════════════════
     OPEN GRAPH (Facebook, WhatsApp, LinkedIn)
══════════════════════════════════════════ --}}
<meta property="og:type"        content="@yield('og_type', 'website')">
<meta property="og:site_name"   content="Take Your Trip | TYT Luxe">
<meta property="og:locale"      content="en_IN">
<meta property="og:url"         content="@yield('canonical', url()->current())">
<meta property="og:title"       content="{!! $plainDash($__env->yieldContent('meta_title', 'Take Your Trip (TYT Luxe) - Luxury Hotels, Flights & Packages')) !!}">
<meta property="og:description" content="{!! $plainDash($__env->yieldContent('meta_description', 'Take Your Trip (TYT Luxe) — handpicked luxury hotels, flights, cruises and holiday packages for Indian travellers.')) !!}">
<meta property="og:image"       content="@yield('og_image', asset('assets/images/og-image.jpg'))">
<meta property="og:image:width"  content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt"   content="Take Your Trip (TYT Luxe) - Luxury Travel">

{{-- ══════════════════════════════════════════
     TWITTER CARD
══════════════════════════════════════════ --}}
<meta name="twitter:card"        content="summary_large_image">
<meta name="twitter:site"        content="@tytluxe">
<meta name="twitter:title"       content="{!! $plainDash($__env->yieldContent('meta_title', 'Take Your Trip (TYT Luxe) - Luxury Hotels, Flights & Packages')) !!}">
<meta name="twitter:description" content="{!! $plainDash($__env->yieldContent('meta_description', 'Take Your Trip (TYT Luxe) — handpicked luxury hotels, flights, cruises and holiday packages for Indian travellers.')) !!}">
<meta name="twitter:image"       content="@yield('og_image', asset('assets/images/og-image.jpg'))">
<meta name="twitter:image:alt"   content="Take Your Trip (TYT Luxe) - Luxury Travel">

{{-- ══════════════════════════════════════════
     THEME & PWA
══════════════════════════════════════════ --}}
<meta name="theme-color" content="#C9A84C">
<meta name="application-name" content="Take Your Trip">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="TYT Luxe">

{{-- ══════════════════════════════════════════
     FAVICON & ICONS
══════════════════════════════════════════ --}}
<link rel="icon" type="image/png" sizes="32x32" href="{{ asset('assets/images/favicon.png') }}">
<link rel="icon" type="image/png" sizes="16x16" href="{{ asset('assets/images/favicon.png') }}">
<link rel="apple-touch-icon" href="{{ asset('assets/images/favicon.png') }}">
<link rel="manifest" href="{{ asset('manifest.json') }}">

{{-- ══════════════════════════════════════════
     PERFORMANCE: PRECONNECT & DNS-PREFETCH
══════════════════════════════════════════ --}}
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

{{-- Google Fonts: Outfit (body) + Playfair Display (headings) with display=swap — non-blocking --}}
<link rel="stylesheet"
    href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;600;700&family=Playfair+Display:ital,wght@0,700;0,900;1,700&display=swap"
    media="print" onload="this.media='all'">
<noscript>
<link rel="stylesheet"
    href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;600;700&family=Playfair+Display:ital,wght@0,700;0,900;1,700&display=swap">
</noscript>

{{-- Font Awesome — loaded non-blocking --}}
<link rel="stylesheet"
    href="{{ asset('assets/vendor/fontawesome/css/all.min.css') }}?v=6.6.0"
    media="print" onload="this.media='all'">
<noscript>
<link rel="stylesheet"
    href="{{ asset('assets/vendor/fontawesome/css/all.min.css') }}?v=6.6.0">
</noscript>

{{-- ══════════════════════════════════════════
     THEME STYLESHEETS
══════════════════════════════════════════ --}}
{{-- ?v= changes whenever the file does, so browsers fetch the new CSS after a deploy instead of a cached old copy. --}}
<link rel="stylesheet" href="{{ asset('assets/css/style.css') }}?v={{ @filemtime(public_path('assets/css/style.css')) }}">
{{-- Inlined (under 2 KB): one less render-blocking request on every page. --}}
<style>{!! @file_get_contents(public_path('assets/css/responsive.css')) !!}</style>

@vite(['resources/js/app.js'])

@stack('styles')

@include('partials.mobile-readability')

{{-- ══════════════════════════════════════════
     STRUCTURED DATA (JSON-LD) — yielded per page
══════════════════════════════════════════ --}}
@include('partials.organization-schema')
@yield('schema')

</head>