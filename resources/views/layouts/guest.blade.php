<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ isset($title) ? $title.' | TYT Luxe' : 'TYT Luxe' }}</title>
        <meta name="description" content="{{ $description ?? 'Your TYT Luxe account — luxury hotels, flights and curated holiday packages.' }}">
        <link rel="icon" type="image/png" href="{{ asset('assets/images/favicon.png') }}">

        <link rel="stylesheet" href="{{ asset('assets/css/admin.css') }}?v={{ @filemtime(public_path('assets/css/admin.css')) }}">
        
        <!-- FontAwesome -->
        <link rel="stylesheet" href="{{ asset('assets/vendor/fontawesome/css/all.min.css') }}?v=6.6.0">

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        <div class="auth-wrapper">
            <div class="auth-logo">
                <a href="/">
                    <img src="{{ asset('assets/images/tyt-logo.webp') }}" alt="TYT Luxe" style="max-width: 150px;">
                </a>
            </div>

            <div class="auth-card">
                @if(session('page_refreshed'))
                    <p role="status" style="margin:0 0 16px;padding:10px 14px;border-left:3px solid #c9a84c;background:rgba(201,168,76,0.08);font-size:14px;">{{ session('page_refreshed') }}</p>
                @endif
                {{ $slot }}
            </div>
        </div>
    </body>
</html>
