<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $package->title ?? 'Itinerary' }}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: Arial, Helvetica, sans-serif;
            background: #ffffff;
            color: #2d2621;
            font-size: 11px;
            line-height: 1.6;
            width: 794px;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        /* ─── Hero block: photo with topbar + gradient caption overlaid on top ─── */
        .hero {
            position: relative;
            width: 100%;
            height: 500px;
            overflow: hidden;
        }
        .cover-crop {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 500px;
            overflow: hidden;
        }
        .cover-crop img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .cover-placeholder {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 500px;
            background-color: #362a20;
        }

        .hero-gradient {
            position: absolute;
            left: 0;
            bottom: 0;
            width: 100%;
            height: 260px;
            background: linear-gradient(to top, rgba(8,6,5,0.82) 0%, rgba(8,6,5,0.45) 45%, rgba(8,6,5,0) 100%);
        }

        .hero-top-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 210px;
            background: linear-gradient(to bottom, rgba(0,0,0,0.88) 0%, rgba(0,0,0,0.75) 30%, rgba(0,0,0,0.30) 65%, rgba(0,0,0,0) 100%);
        }

        /* ─── Topbar overlaid on hero photo ─── */
        .topbar {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            padding: 10px 26px;
            background: rgba(0, 0, 0, 0.62);
        }
        .topbar-contact {
            font-size: 9.5px;
            color: #ffffff;
            text-align: right;
            line-height: 1.65;
        }

        /* ─── Caption overlaid on the faded bottom of the hero photo ─── */
        .caption-band {
            position: absolute;
            left: 0;
            bottom: 0;
            width: 100%;
            padding: 20px 26px 20px;
        }
        .region-badge {
            display: inline-block;
            border: 1px solid rgba(255,255,255,0.5);
            border-radius: 100px;
            background: rgba(0,0,0,0.35);
            padding: 3px 13px;
            font-size: 8.5px;
            font-weight: bold;
            letter-spacing: 0.18em;
            text-transform: uppercase;
            color: #ffffff;
            margin-bottom: 9px;
        }
        .caption-title {
            font-size: 28px;
            font-weight: bold;
            color: #ffffff;
            line-height: 1.18;
            margin-bottom: 4px;
        }
        .caption-nights {
            font-size: 16px;
            font-weight: bold;
            color: #ffffff;
            line-height: 1.1;
            margin-bottom: 6px;
        }
        .caption-tagline {
            font-size: 10.5px;
            color: rgba(255,255,255,0.88);
            line-height: 1.55;
            max-width: 520px;
        }

        /* ─── Meta bar ─── */
        .meta-table {
            width: 100%;
            background: #1e1a16;
            border-top: 1px solid rgba(255,255,255,0.06);
        }
        .meta-cell {
            text-align: center;
            padding: 11px 6px;
            border-right: 1px solid rgba(255,255,255,0.08);
            width: 20%;
        }
        .meta-cell:last-child { border-right: none; }
        .meta-val {
            display: block;
            font-size: 11.5px;
            font-weight: bold;
            color: #c19a6b;
            margin-bottom: 3px;
        }
        .meta-lbl {
            display: block;
            font-size: 7px;
            font-weight: bold;
            letter-spacing: 0.2em;
            text-transform: uppercase;
            color: #5a5048;
        }

        /* ─── Main white content area ─── */
        .content {
            background: #ffffff;
            padding: 22px 26px 4px;
        }

        /* ─── Eyebrow / section labels ─── */
        .eyebrow {
            font-size: 8px;
            font-weight: bold;
            letter-spacing: 0.26em;
            text-transform: uppercase;
            color: #c19a6b;
            margin-bottom: 4px;
        }
        .section-h1 {
            font-size: 18px;
            font-weight: bold;
            color: #1a1410;
            margin-bottom: 10px;
            line-height: 1.2;
        }
        .section-h2 {
            font-size: 15px;
            font-weight: bold;
            color: #1a1410;
            margin-bottom: 10px;
            line-height: 1.2;
        }

        /* ─── About text ─── */
        .about-p {
            font-size: 11px;
            color: #4a3e35;
            line-height: 1.75;
            margin-bottom: 20px;
        }

        /* ─── Brief itinerary list ─── */
        .brief-sep { border: none; border-top: 1px solid #ede9e1; margin: 0; }
        .brief-row { padding: 8px 0; }
        .day-pill {
            background: #c19a6b;
            color: #fff;
            font-size: 7.5px;
            font-weight: bold;
            letter-spacing: 0.07em;
            text-transform: uppercase;
            padding: 3px 9px;
            border-radius: 3px;
            white-space: nowrap;
        }
        .brief-text {
            font-size: 11px;
            color: #3b3028;
            padding-left: 12px;
            vertical-align: middle;
        }

        /* ─── Detailed day cards ─── */
        .day-card {
            border: 1px solid #e3ddd4;
            border-radius: 7px;
            overflow: hidden;
            margin-bottom: 14px;
            background: #ffffff;
        }
        .day-card-img-crop {
            width: 148px;
            min-width: 148px;
            height: 130px;
            overflow: hidden;
        }
        .day-card-img-crop img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .day-card-head {
            background: #f6f2eb;
            padding: 9px 14px;
            border-bottom: 1px solid #e3ddd4;
        }
        .day-card-day-lbl {
            font-size: 7.5px;
            font-weight: bold;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            color: #c19a6b;
        }
        .day-card-title {
            font-size: 13px;
            font-weight: bold;
            color: #1a1410;
            padding-left: 10px;
            vertical-align: middle;
        }
        .day-card-body {
            padding: 11px 14px;
            font-size: 10.5px;
            color: #3b3028;
            line-height: 1.72;
        }

        /* ─── Travel dates ─── */
        .dates-card {
            border: 1px solid #e3ddd4;
            border-top: 2px solid #c19a6b;
            border-radius: 0 0 6px 6px;
            background: #faf7f1;
            padding: 13px 14px 15px;
        }
        .dates-month {
            font-size: 7.5px;
            font-weight: bold;
            letter-spacing: 0.2em;
            text-transform: uppercase;
            color: #c19a6b;
            margin-bottom: 8px;
        }
        .dates-item {
            font-size: 11px;
            color: #3b3028;
            margin-bottom: 4px;
        }

        /* ─── Inclusions / Exclusions ─── */
        .io-heading {
            font-size: 11.5px;
            font-weight: bold;
            padding-bottom: 6px;
            border-bottom: 2px solid;
            margin-bottom: 10px;
        }
        .io-heading.incl { color: #2f7d4f; border-color: #2f7d4f; }
        .io-heading.excl { color: #b23b3b; border-color: #b23b3b; }
        .io-row { font-size: 10.5px; color: #3b3028; line-height: 1.6; margin-bottom: 7px; }
        .io-mark { font-weight: bold; padding-right: 6px; }
        .io-mark.incl { color: #2f7d4f; }
        .io-mark.excl { color: #b23b3b; }

        /* ─── Pricing box ─── */
        .price-box {
            background: #1e1613;
            border-radius: 8px;
            padding: 18px 22px;
            margin: 4px 0 20px;
        }
        .price-amount { font-size: 22px; font-weight: bold; color: #c19a6b; margin-bottom: 3px; }
        .price-note { font-size: 9px; color: #a89a89; }
        .price-side { font-size: 10px; color: #cfc4b7; text-align: right; line-height: 1.7; }
        .price-side strong { color: #ffffff; }

        /* ─── Booking text ─── */
        .booking-p {
            font-size: 10.5px;
            color: #3b3028;
            line-height: 1.75;
            margin: 16px 0 18px;
        }
        .pay-pill {
            display: inline-block;
            width: 31.5%;
            text-align: center;
            border: 1px solid #dedad2;
            border-radius: 6px;
            padding: 9px 6px;
            font-size: 10px;
            font-weight: bold;
            color: #3b3028;
            margin-right: 2%;
        }

        /* ─── Get In Touch card ─── */
        .contact-card {
            background: #f6f2eb;
            border-radius: 9px;
            padding: 16px 20px 12px;
            margin-bottom: 16px;
        }
        .contact-card-title {
            font-size: 15px;
            font-weight: bold;
            color: #1a1410;
            margin-bottom: 14px;
        }
        .contact-lbl {
            font-size: 7.5px;
            font-weight: bold;
            letter-spacing: 0.2em;
            text-transform: uppercase;
            color: #c19a6b;
            margin-bottom: 2px;
        }
        .contact-val {
            font-size: 11.5px;
            font-weight: bold;
            color: #1a1410;
            margin-bottom: 11px;
            line-height: 1.5;
        }
        .social-sep { border: none; border-top: 1px solid #e3ddd4; margin: 10px 0 9px; }
        .social-pill {
            display: inline-block;
            border: 1px solid #dedad2;
            border-radius: 100px;
            padding: 5px 14px;
            font-size: 10px;
            font-weight: bold;
            color: #3b3028;
            background: #ffffff;
            margin-right: 5px;
        }
        .social-dot { color: #c19a6b; font-size: 8px; margin-right: 4px; }

        /* ─── Notes ─── */
        .notes-title { font-size: 10.5px; font-weight: bold; color: #1a1410; margin-bottom: 8px; }
        .notes-list { font-size: 9.5px; color: #5c5148; line-height: 1.7; }
        .notes-list div { padding-left: 12px; position: relative; margin-bottom: 3px; }
        .notes-dot { position: absolute; left: 0; }

        /* ─── Footer ─── */
        .footer {
            background: #1e1613;
            text-align: center;
            font-size: 8.5px;
            letter-spacing: 0.06em;
            color: #8a7d6e;
            padding: 12px 20px;
        }
        .footer .brand { color: #c19a6b; font-weight: bold; letter-spacing: 0.16em; }

        /* Section spacing */
        .mt16 { margin-top: 16px; }
        .mt20 { margin-top: 20px; }
    </style>
</head>
<body>

@php
    $package->loadMissing(['stays.hotel.destination', 'itineraryDays', 'inclusions', 'exclusions', 'departures', 'images']);

    $allowedInlineTags = '<strong><b><em><i><br>';

    // Embed images as base64 data URIs with smart compression to prevent Chrome memory freeze
    $toDataUri = function (?string $path, int $maxWidth = 1000, int $quality = 78): ?string {
        if (!$path || !file_exists($path)) return null;

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        // Fast path for small images (under 120KB or SVG)
        if (filesize($path) < 120 * 1024 || $ext === 'svg') {
            $mime = match ($ext) {
                'png'  => 'image/png',
                'webp' => 'image/webp',
                'gif'  => 'image/gif',
                'svg'  => 'image/svg+xml',
                default => 'image/jpeg',
            };
            return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($path));
        }

        // Optimize large images to prevent Chrome memory bloat and 2-minute freezes
        try {
            if (class_exists(\Intervention\Image\ImageManager::class)) {
                $driver = extension_loaded('imagick') 
                    ? new \Intervention\Image\Drivers\Imagick\Driver() 
                    : new \Intervention\Image\Drivers\Gd\Driver();
                $manager = new \Intervention\Image\ImageManager($driver);
                $image = $manager->read($path);
                $image->scaleDown(width: $maxWidth);
                $encoded = $image->toJpeg(quality: $quality);
                return 'data:image/jpeg;base64,' . base64_encode((string) $encoded);
            }
        } catch (\Throwable $e) {
            // Fallback to raw file if optimization fails
        }

        $mime = match ($ext) {
            'png'  => 'image/png',
            'webp' => 'image/webp',
            'gif'  => 'image/gif',
            default => 'image/jpeg',
        };
        return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($path));
    };

    // Cover image
    $coverImg = null;
    $coverImgAbsPath = null;
    if (!empty($package->hero_bg_image) && file_exists(public_path('storage/' . $package->hero_bg_image))) {
        $coverImgAbsPath = public_path('storage/' . $package->hero_bg_image);
        $coverImg = $toDataUri($coverImgAbsPath, 1000, 78);
    } else {
        $firstImg = $package->images->sortBy('sort_order')->first();
        if ($firstImg) {
            $imgPath = $firstImg->image_path ?? $firstImg->path ?? null;
            if ($imgPath && file_exists(public_path('storage/' . $imgPath))) {
                $coverImgAbsPath = public_path('storage/' . $imgPath);
                $coverImg = $toDataUri($coverImgAbsPath, 1000, 78);
            }
        }
    }

    // Logo
    $logoPath   = $toDataUri(public_path('assets/images/tyt-logo.png'));
    $logoExists = !empty($logoPath);

    // Package meta
    $departureCity = is_array($package->departure_from)
        ? implode(', ', array_filter($package->departure_from))
        : ($package->departure_from ?? 'Delhi');

    $destination = $package->destination?->name
        ?? preg_replace('/\s*[|\/]\s*\d+\s*(Nights?|Days?).*/i', '', $package->title ?? 'Destination');

    $nights  = (int)($package->duration_nights ?? 0);
    $days    = $nights + 1;

    // Short tagline under the hero title, derived from the description
    $plainDesc = trim(strip_tags($package->description ?? ''));
    $tagline   = null;
    if ($plainDesc) {
        $tagline = mb_strlen($plainDesc) > 130 ? mb_substr($plainDesc, 0, 127) . '...' : $plainDesc;
    }

    // Group departures by month (show max 2 months + "More Dates")
    $grouped = $package->departures
        ->sortBy('start_date')
        ->groupBy(fn($d) => \Carbon\Carbon::parse($d->start_date)->format('F Y'))
        ->take(2);

    $notes = is_array($package->notes) ? array_filter($package->notes) : [];
@endphp

{{-- ══════════════════ HERO: photo + overlaid topbar + overlaid caption ══════════════════ --}}
<div class="hero">
    @if($coverImg)
        <div class="cover-crop">
            <img src="{{ $coverImg }}" alt="{{ $destination }}">
        </div>
    @else
        <div class="cover-placeholder"></div>
    @endif

    <div class="hero-gradient"></div>
    <div class="hero-top-overlay"></div>

    <table width="100%" cellpadding="0" cellspacing="0" class="topbar">
        <tr>
            <td valign="middle">
                @if($logoExists)
                    <img src="{{ $logoPath }}" alt="TYT Luxe" style="height:70px; object-fit:contain;">
                @else
                    <span style="font-size:17px; font-weight:bold; color:#ffffff; letter-spacing:0.08em;">TYT LUXE</span>
                @endif
            </td>
            <td valign="middle" class="topbar-contact">
                {{ $company['phone'] }}<br>
                {{ $company['email'] }}<br>
                www.tytluxe.in
            </td>
        </tr>
    </table>

    <div class="caption-band">
        @if(!empty($package->hero_eyebrow) || !empty($package->region_type) || $package->destination)
            <div class="region-badge">
                {{ $package->hero_eyebrow ?? strtoupper($package->destination?->name ?? $package->region_type ?? 'India') }}
            </div><br>
        @endif
        <div class="caption-title">{{ $package->title }}</div>
        <div class="caption-nights">{{ $nights }} Nights / {{ $days }} Days</div>
    </div>
</div>

{{-- ══════════════════ META BAR ══════════════════ --}}
<table class="meta-table" cellpadding="0" cellspacing="0">
    <tr>
        <td class="meta-cell">
            <span class="meta-val">{{ $nights }}N / {{ $days }}D</span>
            <span class="meta-lbl">Duration</span>
        </td>
        <td class="meta-cell">
            <span class="meta-val">{{ $departureCity }}</span>
            <span class="meta-lbl">Departure</span>
        </td>
        <td class="meta-cell">
            <span class="meta-val">{{ $package->meals_info ?? 'B & D' }}</span>
            <span class="meta-lbl">Meals</span>
        </td>
        <td class="meta-cell">
            <span class="meta-val">{{ $package->transport_info ?? 'Volvo / TT' }}</span>
            <span class="meta-lbl">Transport</span>
        </td>
        <td class="meta-cell">
            @php $group = $package->groupPrice(); @endphp
            @if(! $package->price_from && $group)
                <span class="meta-val">&#8377;{{ number_format($group['total']) }}</span>
                <span class="meta-lbl">Total ({{ $group['travellers'] }} pax)</span>
            @else
                <span class="meta-val">@if($package->price_from)&#8377;{{ number_format($package->price_from) }}@else On Request @endif</span>
                <span class="meta-lbl">Starting From</span>
            @endif
        </td>
    </tr>
</table>

{{-- ══════════════════ MAIN WHITE CONTENT ══════════════════ --}}
<div class="content">

    {{-- ABOUT --}}
    @if($package->description)
        <div class="eyebrow">Discover</div>
        <div class="section-h1">About {{ $destination }}</div>
        <p class="about-p">{{ $plainDesc }}</p>
    @endif

    {{-- HIGHLIGHTS (the cards under "About" on the website), two per row --}}
    @if($package->highlights->isNotEmpty())
        <div class="eyebrow">Don't Miss</div>
        <div class="section-h2">Highlights</div>
        <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:20px;">
            @foreach($package->highlights->chunk(2) as $row)
                <tr>
                    @foreach($row->values() as $i => $hl)
                        <td width="50%" valign="top" style="padding:0 {{ $i === 0 ? '6px' : '0' }} 10px {{ $i === 1 ? '6px' : '0' }};">
                            <div style="border:1px solid #ede9e1; border-left:3px solid #c19a6b; border-radius:6px; padding:10px 12px; background:#fdfbf7; page-break-inside:avoid;">
                                <div style="font-size:11.5px; font-weight:bold; color:#1a1410; margin-bottom:4px;"><span style="color:#c19a6b;">&#9733;</span> {{ $hl->title }}</div>
                                @if($hl->description)<div style="font-size:10px; color:#4a3e35; line-height:1.6;">{{ $hl->description }}</div>@endif
                            </div>
                        </td>
                    @endforeach
                    @if($row->count() === 1)<td width="50%"></td>@endif
                </tr>
            @endforeach
        </table>
    @endif

    {{-- BRIEF ITINERARY --}}
    @if($package->itineraryDays->count() > 0)
        <div class="eyebrow">Day By Day</div>
        <div class="section-h2">Brief Itinerary</div>
        @foreach($package->itineraryDays as $day)
            <hr class="brief-sep">
            <div class="brief-row">
                <table width="100%" cellpadding="0" cellspacing="0">
                    <tr>
                        <td width="55" valign="middle">
                            <span class="day-pill">{{ $day->day_number == 0 ? 'DEP' : 'Day ' . $day->day_number }}</span>
                        </td>
                        <td valign="middle" class="brief-text">{{ $day->title }}</td>
                    </tr>
                </table>
            </div>
        @endforeach
        <hr class="brief-sep">
    @endif

    {{-- DETAILED ITINERARY (day cards with image) --}}
    @if($package->itineraryDays->count() > 0)
        <div class="mt20">
            <div class="eyebrow">In Detail</div>
            <div class="section-h2">Your Itinerary, Day By Day</div>
            @foreach($package->itineraryDays as $day)
                @php
                    $dayImgAbsPath = ($day->image && file_exists(public_path('storage/' . $day->image)))
                                  ? public_path('storage/' . $day->image)
                                  : null;
                    $dayImgPath = $dayImgAbsPath ? $toDataUri($dayImgAbsPath, 350, 75) : null;
                @endphp
                <div class="day-card">
                    <table width="100%" cellpadding="0" cellspacing="0">
                        <tr>
                            @if($dayImgPath)
                            <td style="width:148px; padding:0; vertical-align:top;">
                                <div class="day-card-img-crop">
                                    <img src="{{ $dayImgPath }}" alt="Day {{ $day->day_number }}">
                                </div>
                            </td>
                            @endif
                            <td style="padding:0; vertical-align:top;">
                                <div class="day-card-head">
                                    <table width="100%" cellpadding="0" cellspacing="0">
                                        <tr>
                                            <td width="52" valign="middle">
                                                <span class="day-card-day-lbl">{{ $day->day_number == 0 ? 'DEP' : 'DAY ' . $day->day_number }}</span>
                                            </td>
                                            <td valign="middle" class="day-card-title">{{ $day->title }}</td>
                                        </tr>
                                    </table>
                                </div>
                                <div class="day-card-body">
                                    {!! nl2br(strip_tags($day->description ?? '', $allowedInlineTags)) !!}
                                </div>
                            </td>
                        </tr>
                    </table>
                </div>
            @endforeach
        </div>
    @endif

    {{-- HOTELS (same data as "Where You'll Stay" on the package page) --}}
    @if($package->stays->isNotEmpty())
        @php
            $stayNights = $package->stays->sum('nights');
            $stayPlaces = $package->stays->map(fn ($s) => $s->displayLocation())->filter()->unique(fn ($p) => mb_strtolower($p))->values();
            $stayDays = \App\Models\PackageStay::dayPlan($package->stays->values()->all());
        @endphp
        <div class="mt20">
            <div class="eyebrow">Your Hotels</div>
            <div class="section-h2">Where You'll Stay</div>
            <div style="font-size:11px; color:#7a6e63; margin-bottom:10px;">{{ collect([
                $package->stays->count().' '.($package->stays->count() === 1 ? 'stay' : 'stays'),
                $stayNights ? $stayNights.' '.($stayNights === 1 ? 'night' : 'nights') : null,
                $stayPlaces->implode(', ') ?: null,
            ])->filter()->implode(' · ') }}</div>
            @foreach($package->stays->values() as $i => $stay)
                @php
                    $days = $stayDays[$i] ?? null;
                    $dayLabel = $stay->stayDatesLabel($days);
                    $stars = $stay->displayStars();
                    // Local photo → embedded (like the day cards); hotel photo from TripJack → its URL.
                    $rawImg = $stay->image ?: $stay->hotel?->images?->first()?->path;
                    $stayImg = ! $rawImg ? null : (\Illuminate\Support\Str::startsWith($rawImg, ['http://', 'https://'])
                        ? $rawImg : $toDataUri(public_path('storage/' . $rawImg), 360, 75));
                @endphp
                <div style="border:1px solid #ede9e1; border-left:3px solid #c19a6b; border-radius:6px; padding:12px 14px; margin-bottom:10px; background:#fdfbf7; page-break-inside:avoid;">
                    <table width="100%" cellpadding="0" cellspacing="0">
                        <tr>
                            @if($stayImg)
                                <td valign="top" width="150" style="padding-right:14px;">
                                    <div style="width:150px; height:100px; border-radius:5px; overflow:hidden; background:#ede9e1;">
                                        <img src="{{ $stayImg }}" alt="{{ $stay->displayName() }}" style="width:150px; height:100px; object-fit:cover; display:block;">
                                    </div>
                                </td>
                            @endif
                            <td valign="top">
                                <div style="font-size:9px; font-weight:bold; letter-spacing:0.18em; text-transform:uppercase; color:#c19a6b;">
                                    {{ $stay->typeLabel() }}@if($stars) &nbsp;{{ str_repeat('★', (int) $stars) }}@endif
                                </div>
                                <div style="font-size:14px; font-weight:bold; color:#1a1410; margin:3px 0;">{{ $stay->displayName() }}</div>
                                @if($stay->or_similar)<div style="font-size:10px; font-style:italic; color:#7a6e63;">Subject to availability</div>@endif
                                @if($place = $stay->displayLocation())<div style="font-size:11px; color:#4a3e35; margin-top:3px;"><svg width="10" height="13" viewBox="0 0 24 32" style="vertical-align:-2px; margin-right:4px;"><path fill="#c19a6b" d="M12 0C5.4 0 0 5.4 0 12c0 9 12 20 12 20s12-11 12-20C24 5.4 18.6 0 12 0zm0 17a5 5 0 1 1 0-10 5 5 0 0 1 0 10z"/></svg>{{ $place }}</div>@endif
                                @if($stay->check_in_date)
                                    {{-- Dates picked: the same check-in → check-out box as the package page. --}}
                                    <table cellpadding="0" cellspacing="0" style="margin-top:6px; border:1px solid #e3dccf; border-radius:5px; background:#fff;">
                                        <tr>
                                            <td style="padding:5px 10px;">
                                                <div style="font-size:7.5px; font-weight:bold; letter-spacing:0.14em; text-transform:uppercase; color:#c19a6b;">Check-in</div>
                                                <div style="font-size:10.5px; font-weight:bold; color:#1a1410;">{{ $stay->check_in_date->format('D, j M') }}@if($stay->checkInTime())<span style="font-weight:normal; color:#7a6e63;"> · {{ $stay->checkInTime() }}</span>@endif</div>
                                            </td>
                                            @if($stay->check_out_date)
                                                <td style="padding:5px 2px; color:#c19a6b; font-size:11px;">&rarr;</td>
                                                <td style="padding:5px 10px;">
                                                    <div style="font-size:7.5px; font-weight:bold; letter-spacing:0.14em; text-transform:uppercase; color:#c19a6b;">Check-out</div>
                                                    <div style="font-size:10.5px; font-weight:bold; color:#1a1410;">{{ $stay->check_out_date->format('D, j M') }}@if($stay->checkOutTime())<span style="font-weight:normal; color:#7a6e63;"> · {{ $stay->checkOutTime() }}</span>@endif</div>
                                                </td>
                                            @endif
                                        </tr>
                                    </table>
                                    <div style="font-size:10.5px; color:#4a3e35; margin-top:5px;">{{ collect([$stay->room_type, $stay->meal_plan])->filter()->implode('  ·  ') }}</div>
                                @else
                                    <div style="font-size:10.5px; color:#4a3e35; margin-top:5px;">
                                        {{ collect([$dayLabel, $stay->room_type, $stay->meal_plan,
                                            $stay->checkInTime() ? 'Check-in '.$stay->checkInTime() : null,
                                            $stay->checkOutTime() ? 'Check-out '.$stay->checkOutTime() : null])->filter()->implode('  ·  ') }}
                                    </div>
                                @endif
                                @if($stay->note)<div style="font-size:10px; color:#7a6e63; margin-top:4px;">{{ $stay->note }}</div>@endif
                            </td>
                            @if($stay->nights)
                                <td valign="top" align="right" width="80">
                                    <span style="display:inline-block; background:#c19a6b; color:#1a1410; font-size:9px; font-weight:bold; padding:4px 9px; border-radius:10px;">{{ $stay->nights }} {{ $stay->nights === 1 ? 'NIGHT' : 'NIGHTS' }}</span>
                                </td>
                            @endif
                        </tr>
                    </table>
                </div>
            @endforeach
        </div>
    @endif

    {{-- FLIGHTS (same data as "Your Flights" on the package page):
         boarding-pass cards, one per flight; a round trip has two routes. --}}
    @if($package->flights->isNotEmpty())
        <div class="mt20">
            <div class="eyebrow">Getting There</div>
            <div class="section-h2">Your Flights</div>
            <div style="font-size:11px; color:#7a6e63; margin-bottom:12px;">{{ $package->flights->count() }} {{ $package->flights->count() === 1 ? 'flight' : 'flights' }} included in your package</div>
            @foreach($package->flights as $flight)
                @php
                    $segments = $flight->segments();
                    $round = count($segments) > 1;
                    $facts = collect([
                        $flight->cabin,
                        $flight->cabin_bag ? 'Cabin bag '.$flight->cabin_bag : null,
                        $flight->checkin_bag ? 'Check-in bag '.$flight->checkin_bag : null,
                    ])->filter();
                @endphp
                <div style="border:1px solid #e6dccb; border-radius:10px; margin-bottom:12px; background:#ffffff; overflow:hidden; page-break-inside:avoid;">
                    {{-- Header strip: type, day (one-way rows), airline + flight no. --}}
                    <table width="100%" cellpadding="0" cellspacing="0" style="background:#f6efe2; border-bottom:1px dashed #d9c9a8;">
                        <tr>
                            <td style="padding:8px 16px;">
                                <span style="display:inline-block; background:#c19a6b; color:#1a1410; font-size:8.5px; font-weight:bold; letter-spacing:0.14em; text-transform:uppercase; padding:3px 9px; border-radius:10px;">{{ $flight->legLabel() }}</span>
                                @if(! $round && filled($flight->day_number))<span style="font-size:10.5px; color:#4a3e35; margin-left:8px;">Day {{ $flight->day_number }}</span>@endif
                            </td>
                            <td align="right" style="padding:8px 16px; font-size:10.5px; color:#1a1410; font-weight:bold;">
                                {{ $flight->airline }}@if(! $round && $flight->flight_number)<span style="font-weight:normal; color:#7a6e63;">{{ $flight->airline ? '  ·  ' : '' }}{{ $flight->flight_number }}</span>@endif
                            </td>
                        </tr>
                    </table>
                    @foreach($segments as $seg)
                        <table width="100%" cellpadding="0" cellspacing="0" style="{{ $loop->first ? '' : 'border-top:1px dashed #e6dccb;' }}">
                            <tr>
                                <td valign="middle" width="34%" style="padding:12px 0 12px 16px;">
                                    <div style="font-size:22px; font-weight:bold; color:#1a1410; letter-spacing:0.02em; line-height:1;">{{ $seg['from'] }}</div>
                                    @if($seg['fromCity'])<div style="font-size:10px; color:#7a6e63; margin-top:3px;">{{ $seg['fromCity'] }}</div>@endif
                                    @if($seg['departs'])<div style="font-size:13px; font-weight:bold; color:#1a1410; margin-top:4px;">{{ $seg['departs'] }}</div>@endif
                                </td>
                                <td valign="middle" align="center" width="32%" style="padding:12px 6px; font-size:9.5px; color:#7a6e63;">
                                    @if($round && (filled($seg['day']) || $seg['number']))
                                        <div style="font-size:9.5px; font-weight:bold; color:#4a3e35; margin-bottom:3px;">{{ collect([filled($seg['day']) ? 'Day '.$seg['day'] : null, $seg['number']])->filter()->implode('  ·  ') }}</div>
                                    @endif
                                    @if($seg['duration'])<div style="margin-bottom:3px;">{{ $seg['duration'] }}</div>@endif
                                    <div style="display:flex; align-items:center; gap:5px;"><span style="flex:1; border-top:1.5px dotted #c19a6b;"></span><svg width="16" height="16" viewBox="0 0 24 24" style="display:block;"><path fill="#c19a6b" d="M21 16v-2l-8-5V3.5a1.5 1.5 0 0 0-3 0V9l-8 5v2l8-2.5V19l-2 1.5V22l3.5-1 3.5 1v-1.5L13 19v-5.5z" transform="rotate(90 12 12)"/></svg><span style="flex:1; border-top:1.5px dotted #c19a6b;"></span></div>
                                    <div style="margin-top:3px;">{{ $seg['stops'] ?: '' }}</div>
                                </td>
                                <td valign="middle" align="right" width="34%" style="padding:12px 16px 12px 0;">
                                    <div style="font-size:22px; font-weight:bold; color:#1a1410; letter-spacing:0.02em; line-height:1;">{{ $seg['to'] }}</div>
                                    @if($seg['toCity'])<div style="font-size:10px; color:#7a6e63; margin-top:3px;">{{ $seg['toCity'] }}</div>@endif
                                    @if($seg['arrives'])<div style="font-size:13px; font-weight:bold; color:#1a1410; margin-top:4px;">{{ $seg['arrives'] }}@if($seg['nextDay'])<span style="font-size:9px; color:#c19a6b; vertical-align:top; margin-left:2px;">+1</span>@endif</div>@endif
                                </td>
                            </tr>
                        </table>
                    @endforeach
                    @if($facts->isNotEmpty())
                        <div style="padding:0 16px 12px;">
                            @foreach($facts as $fact)
                                <span style="display:inline-block; font-size:9.5px; color:#4a3e35; border:1px solid #e6dccb; background:#fbf7ef; border-radius:10px; padding:3px 10px; margin-right:6px;">{{ $fact }}</span>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach
            <div style="font-size:9.5px; font-style:italic; color:#7a6e63;">Flight times are indicative and may change. Exact flights are confirmed when you book.</div>
        </div>
    @endif

    {{-- TRAVEL DATES — a weekly package's one sentence instead of the dates. --}}
    @if(filled($package->departure_note))
        <div class="eyebrow mt16">Plan Your Trip</div>
        <div class="section-h2">Travel Dates</div>
        <div class="dates-card">
            <div class="dates-item">{{ $package->departure_note }}</div>
        </div>
    @elseif($package->departures->count() > 0)
        <div class="eyebrow mt16">Plan Your Trip</div>
        <div class="section-h2">Travel Dates</div>
        <table width="100%" cellpadding="0" cellspacing="0">
            <tr>
                @foreach($grouped as $month => $deps)
                <td style="width:33%; vertical-align:top; padding-right:10px;">
                    <div class="dates-card">
                        <div class="dates-month">{{ strtoupper($month) }}</div>
                        @foreach($deps as $dep)
                            <div class="dates-item">
                                {{ \Carbon\Carbon::parse($dep->start_date)->format('d M') }}
                                &ndash;
                                {{ \Carbon\Carbon::parse($dep->end_date)->format('d M') }}
                            </div>
                        @endforeach
                    </div>
                </td>
                @endforeach
                <td style="width:33%; vertical-align:top; padding-right:0;">
                    <div class="dates-card">
                        <div class="dates-month">More Dates</div>
                        <div class="dates-item">New batches added regularly</div>
                        <div class="dates-item">Contact us to check availability</div>
                    </div>
                </td>
            </tr>
        </table>
    @endif

    {{-- INCLUSIONS/EXCLUSIONS + PRICING + BOOKING + CONTACT + NOTES --}}
    <div class="mt20">

        {{-- INCLUSIONS / EXCLUSIONS --}}
        @if($package->inclusions->count() > 0 || $package->exclusions->count() > 0)
            <div class="eyebrow">What's Covered</div>
            <div class="section-h2">Inclusions &amp; Exclusions</div>
            <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom: 18px;">
                <tr>
                    <td width="50%" valign="top" style="padding-right: 16px;">
                        <div class="io-heading incl">&#10003; What's Included</div>
                        @foreach($package->inclusions as $inc)
                            <div class="io-row"><span class="io-mark incl">&#10003;</span>{{ $inc->label }}</div>
                        @endforeach
                    </td>
                    <td width="50%" valign="top">
                        <div class="io-heading excl">&#10007; What's Excluded</div>
                        @foreach($package->exclusions as $exc)
                            <div class="io-row"><span class="io-mark excl">&#10007;</span>{{ $exc->name }}</div>
                        @endforeach
                    </td>
                </tr>
            </table>
        @endif

        {{-- PRICING --}}
        @if($package->price_from || $package->groupPrice())
            @php $group = $package->groupPrice(); @endphp
            <div class="eyebrow">Pricing</div>
            <div class="section-h2">Package Price</div>
            <div class="price-box">
                <table width="100%" cellpadding="0" cellspacing="0">
                    <tr>
                        <td valign="middle">
                            @if($package->price_from)
                                <div class="price-amount">&#8377;{{ number_format($package->price_from) }} / person</div>
                                <div class="price-note">Per person &middot; final price on enquiry &middot; ex. {{ $departureCity }}</div>
                            @endif
                            @if($group)
                                <div class="price-amount" @if($package->price_from) style="margin-top:8px;" @endif>&#8377;{{ number_format($group['total']) }} total</div>
                                <div class="price-note">For {{ $group['travellers'] }} {{ $group['travellers'] === 1 ? 'traveller' : 'travellers' }} &middot; &#8377;{{ number_format($group['perPerson']) }} per person &middot; final price on enquiry</div>
                            @endif
                        </td>
                        @if($package->booking_amount)
                            <td valign="middle" class="price-side">
                                Booking Amount: <strong>&#8377;{{ number_format($package->booking_amount) }} / person</strong><br>
                                Balance payable before departure
                            </td>
                        @endif
                    </tr>
                </table>
            </div>
        @endif

        {{-- BOOKING PROCESS --}}
        <div class="eyebrow">How To Book</div>
        <div class="section-h2">Booking Process</div>
        <p class="booking-p">
            To book this package, simply reach out to us on WhatsApp or call us directly.
            @if($package->booking_amount)
                A booking amount of <strong>&#8377;{{ number_format($package->booking_amount) }} per person</strong> is required to confirm your seat.
            @endif
            Our team will then share the full itinerary and payment details with you.
        </p>
        <div style="margin-bottom: 18px;">
            <span class="pay-pill">Bank Transfer</span><span class="pay-pill">GPay / PhonePe</span><span class="pay-pill" style="margin-right:0;">Paytm / UPI</span>
        </div>

        {{-- GET IN TOUCH CARD --}}
        <div class="contact-card">
            <div class="contact-card-title">Get In Touch</div>
            <table width="100%" cellpadding="0" cellspacing="0">
                <tr>
                    <td width="50%" valign="top" style="padding-right:18px;">
                        <div class="contact-lbl">Phone</div>
                        <div class="contact-val">{{ $company['phone'] }}</div>
                        <div class="contact-lbl">Website</div>
                        <div class="contact-val">www.tytluxe.in</div>
                    </td>
                    <td width="50%" valign="top">
                        <div class="contact-lbl">Email</div>
                        <div class="contact-val">{{ $company['email'] }}</div>
                        <div class="contact-lbl">Address</div>
                        <div class="contact-val" style="font-size:10.5px;">
                            {{ $company['address_line1'] }}<br>
                            {{ $company['address_line2'] }}
                        </div>
                    </td>
                </tr>
            </table>
            <hr class="social-sep">
            <span class="social-pill"><span class="social-dot">&#9679;</span>Instagram @tytluxe_</span>
            <span class="social-pill"><span class="social-dot">&#9679;</span>WhatsApp {{ $company['phone'] }}</span>
            <span class="social-pill"><span class="social-dot">&#9679;</span>Facebook /TYTLuxe</span>
        </div>

        {{-- NOTES --}}
        @if(count($notes) > 0)
            <div class="notes-title">Notes</div>
            <div class="notes-list">
                @foreach($notes as $note)
                    <div><span class="notes-dot">&#8226;</span>{{ $note }}</div>
                @endforeach
            </div>
        @endif

    </div>

    <div id="end-marker" style="height:1px;"></div>

</div>{{-- /content --}}

{{-- ══════════════════ DARK FOOTER ══════════════════ --}}
<div class="footer">
    <span class="brand">TYT LUXE</span>
    &nbsp;&nbsp;|&nbsp;&nbsp;
    {{ $company['address'] }}
    &nbsp;&nbsp;|&nbsp;&nbsp;
    www.tytluxe.in
</div>

</body>
</html>
