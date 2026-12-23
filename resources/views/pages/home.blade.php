@extends('layouts.frontend')

@section('meta_title', 'Take Your Trip (TYT Luxe) — Luxury Hotels, Flights & Holiday Packages')
@section('meta_description', 'Take Your Trip (tytluxe.in) — book handpicked luxury hotels, flights, cruises and holiday packages with TYT Luxe. Personalised itineraries for Indian travellers and a 2-hour WhatsApp response guarantee.')

@push('scripts')
{{-- WebSite tells Google the site's name for search results ("Take Your
     Trip"), and every other way people type it. Must stay on the homepage. --}}
<script type="application/ld+json">
{
  "@@context": "https://schema.org",
  "@@type": "WebSite",
  "name": "Take Your Trip",
  "alternateName": ["TYT Luxe", "tytluxe", "tytluxe.in", "Take Your Trip Luxe", "TakeYourTrip", "TYT"],
  "url": "https://tytluxe.in/"
}
</script>
<script type="application/ld+json">
{
  "@@context": "https://schema.org",
  "@@type": ["TravelAgency", "LocalBusiness"],
  "name": "Take Your Trip",
  "alternateName": ["TYT Luxe", "tytluxe", "Take Your Trip Luxe"],
  "url": "https://tytluxe.in/",
  "logo": "{{ asset('assets/images/tyt-logo.webp') }}",
  "image": "{{ asset('assets/images/og-image.jpg') }}",
  "description": "Handpicked luxury hotels and premium cruises for Indian travellers. Personalised travel planning with a 2-hour WhatsApp response guarantee.",
  "telephone": "{{ $company['phone_tel'] }}",
  "priceRange": "\u20b9\u20b9\u20b9",
  "areaServed": { "@@type": "Country", "name": "India" },
  "sameAs": ["https://www.instagram.com/tytluxe_/", "https://www.facebook.com/profile.php?id=61589456826795", "{{ $company['whatsapp'] }}"],
  "openingHoursSpecification": {
    "@@type": "OpeningHoursSpecification",
    "dayOfWeek": ["Monday","Tuesday","Wednesday","Thursday","Friday","Saturday"],
    "opens": "10:00",
    "closes": "19:00"
  }
}
</script>
@endpush

{{-- The hero photo is the page's largest paint (LCP). As a CSS background the
     browser finds it only after style.css, so it is preloaded here at high
     priority. Phones get Carousel-mobile.webp: the right-hand slice phones
     actually show (background-position: center right), about half the size. --}}
@push('styles')
<link rel="preload" as="image" href="{{ asset('assets/images/Carousel-mobile.webp') }}" media="(max-width: 768px)" fetchpriority="high">
<link rel="preload" as="image" href="{{ asset('assets/images/Carousel.webp') }}" media="(min-width: 769px)" fetchpriority="high">
<style>
  .hero-home { background-image: url('{{ asset('assets/images/Carousel.webp') }}'); }
  @media (max-width: 768px) { .hero-home { background-image: url('{{ asset('assets/images/Carousel-mobile.webp') }}'); } }
</style>
@endpush

@section('content')

<!-- ===========================
        HERO SECTION
============================ -->

<section class="hero hero-home">

    <div class="container">

        <div class="hero-content">

            <h1>

                Experience <br>

                <span class="highlight">
                    Travel
                </span>

                <br>

                the Right Way

            </h1>

            <p>

                Flights & Handpicked Hotels <br>

                Curated for Comfort, Luxury & Value

            </p>

            <div class="hero-btns">

                <a href="{{ url('/flights') }}"
                    class="btn btn-primary">

                    Explore Flights

                </a>

                <a href="{{ url('/hotels') }}"
                    class="btn btn-outline">

                    Explore Hotels

                </a>

            </div>

            {{-- "Talk to us" card: "Available now" shows during office
                 hours (Mon–Sat, 10AM–7PM India time — see the script below). --}}
            <div class="hero-contact" id="heroContact">

                <span class="hero-contact-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 14h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-7a9 9 0 0 1 18 0v7a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3"/></svg>
                    <span class="hero-contact-dot" hidden></span>
                </span>

                <span class="hero-contact-text">
                    <span class="hero-contact-title">Talk to us</span>
                    <span class="hero-contact-sub"><span class="hero-contact-status">Mon–Sat, 10AM–7PM</span><span class="hero-contact-sep"> · </span><span class="hero-contact-num">{{ $company['phone_short'] }}</span></span>
                </span>

                <a class="hero-contact-btn hero-contact-call" href="tel:{{ $company['phone_tel'] }}" aria-label="Call {{ $company['phone_short'] }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                </a>

                <a class="hero-contact-btn hero-contact-wa" href="{{ $company['whatsapp'] }}" target="_blank" rel="noopener" aria-label="Chat on WhatsApp">
                    <i class="fa-brands fa-whatsapp" aria-hidden="true"></i>
                </a>

            </div>

        </div>

    </div>

</section>

<!-- ===========================
    STAY • FLY • EXPLORE
============================ -->

<section id="hotels"
    class="section-padding">

    <div class="container">

        <div class="section-header">

            <span class="section-subtitle">

                Explore What Moves You

            </span>

            <h2 class="section-title">

                Stay. Fly. Explore.

            </h2>

        </div>

        <div class="cat-grid">

            <a href="{{ url('/hotels') }}"
                class="cat-card">

                <img src="{{ asset('assets/images/29788-15-hotel_carousel_large-700.webp') }}"
                    alt="Luxury hotel exterior with pool"
                    width="600" height="400"
                    loading="lazy">

                <div class="cat-overlay">

                    <h3>

                        <i class="fa-solid fa-hotel"></i>

                        Hotels

                    </h3>

                </div>

            </a>

            <a href="{{ url('/flights') }}"
                class="cat-card">

                <img src="{{ asset('assets/images/stock/photo-1436491865332-7a61a109cc05-1400.webp') }}"
                    alt="Aircraft wing above the clouds at sunset"
                    width="600" height="400"
                    loading="lazy">

                <div class="cat-overlay">

                    <h3>

                        <i class="fa-solid fa-plane"></i>

                        Flights

                    </h3>

                </div>

            </a>

        </div>

    </div>

</section>

<!-- ===========================
        FEATURES
============================ -->

<section class="container">

    <div class="features-grid">

        <div class="feature-item">

            <i class="fa-solid fa-tag"></i>

            <h4>

                Zero Hidden Fees

            </h4>

            <p>

                Transparent pricing,
                no surprises

            </p>

        </div>

        <div class="feature-item">

            <i class="fa-solid fa-headset"></i>

            <h4>

                24 / 7 Support

            </h4>

            <p>

                Call or WhatsApp anytime

            </p>

        </div>

        <div class="feature-item">

            <i class="fa-solid fa-medal"></i>

            <h4>

                Best Fare Guarantee

            </h4>

            <p>

                We find the best
                price for you

            </p>

        </div>

        <div class="feature-item">

            <i class="fa-solid fa-rotate"></i>

            <h4>

                Flexible Changes

            </h4>

            <p>

                Hassle-free
                rescheduling help

            </p>

        </div>

    </div>

</section>

<!-- Hotel Collections -->
<section id="hotel-collections" class="section-padding">
    <div class="container">
        <div class="section-header-split">
            <div>
                <span class="section-subtitle">Hotel Collections</span>
                <h2 class="section-title" style="margin-bottom: 0;">Find Your Perfect Stay</h2>
            </div>
            <a href="{{ url('/hotels') }}" class="btn btn-outline" style="color: var(--secondary); border-color: var(--secondary);" aria-label="View all hotels"><span class="split-btn-text">View All Hotels</span><i class="fa-solid fa-arrow-right split-btn-icon" aria-hidden="true"></i></a>
        </div>
        <div class="items-grid">
            <a href="{{ route('hotels', ['category' => 'beach_resort']) }}#htlResults" class="item-card">
                <img src="{{ asset('assets/images/Hotel Collections 1.webp') }}" alt="Beach resort with overwater villas" width="400" height="300" loading="lazy">
                <div class="item-info"><h4>Beach Resorts</h4></div>
            </a>
            <a href="{{ route('hotels', ['category' => 'city_luxury']) }}#htlResults" class="item-card">
                <img src="{{ asset('assets/images/Hotel Collections 2-500.webp') }}" alt="City luxury hotel lobby" width="400" height="300" loading="lazy">
                <div class="item-info"><h4>City Luxury Hotels</h4></div>
            </a>
            <a href="{{ route('hotels', ['category' => 'honeymoon']) }}#htlResults" class="item-card">
                <img src="{{ asset('assets/images/Hotel Collections 3-600.webp') }}" alt="Romantic honeymoon resort suite" width="400" height="300" loading="lazy">
                <div class="item-info"><h4>Honeymoon Stays</h4></div>
            </a>
            <a href="{{ route('hotels', ['category' => 'family_friendly']) }}#htlResults" class="item-card">
                <img src="{{ asset('assets/images/Hotel Collections 4-600.webp') }}" alt="Family-friendly hotel with pool area" width="400" height="300" loading="lazy">
                <div class="item-info"><h4>Family Friendly</h4></div>
            </a>
        </div>
    </div>
</section>

<!-- Flight Experiences (same card layout the cruise section used: cruise-grid / cruise-card) -->
<section id="flights" class="section-padding" style="background-color: var(--secondary); color: var(--text-light);">
    <div class="container">
        <div class="section-header-split">
            <div>
                <span class="section-subtitle">Flight Bookings</span>
                <h2 class="section-title" style="margin-bottom: 0; color: var(--text-light);">Fly Beyond Ordinary</h2>
            </div>
            <a href="{{ url('/flights') }}" class="btn btn-outline" aria-label="Search flights"><span class="split-btn-text">Search Flights</span><i class="fa-solid fa-arrow-right split-btn-icon" aria-hidden="true"></i></a>
        </div>
        <div class="items-grid cruise-grid">
            <a href="{{ url('/flights') }}" class="item-card cruise-card">
                <img src="{{ asset('assets/images/stock/photo-1464037866556-6812c9d1c72e-700.webp') }}" alt="Plane at the airport gate at sunset" width="400" height="300" loading="lazy">
                <div class="item-info"><h4>Domestic Flights</h4></div>
            </a>
            <a href="{{ url('/flights') }}" class="item-card cruise-card">
                <img src="{{ asset('assets/images/stock/photo-1569154941061-e231b4725ef1-700.webp') }}" alt="Wide-body aircraft outside an international terminal" width="400" height="300" loading="lazy">
                <div class="item-info"><h4>International Flights</h4></div>
            </a>
            <a href="{{ url('/flights') }}" class="item-card cruise-card">
                <img src="{{ asset('assets/images/stock/photo-1540339832862-474599807836-700.webp') }}" alt="Passengers seated in an aircraft cabin" width="400" height="300" loading="lazy">
                <div class="item-info"><h4>Round Trip &amp; Multi-City</h4></div>
            </a>
        </div>
    </div>
</section>

<!-- Offers: live offer cards, or the banner when none are live -->
@if(\App\Support\OfferHighlights::cards())
@include('partials.offers-strip', ['category' => null, 'title' => 'Offers', 'rows' => 1])
@elseif(\App\Support\OfferHighlights::enabled())
<section id="offers" style="background-color: #1a1a1a; padding: 40px 0;">
    <div class="container">
        <div class="cta-banner-inner" style="background-color: #2a241e; padding: 40px; border-radius: 8px;">
            <div>
                <span class="section-subtitle">Limited Time Offers</span>
                <h2 style="color: var(--text-light);">Exclusive Deals. Unforgettable Experiences.</h2>
            </div>
            <a href="{{ url('/offers') }}" class="btn btn-primary">Explore Offers</a>
        </div>
    </div>
</section>
@endif

<!-- Testimonials -->
<section class="section-padding">
    <div class="container">
        <div class="section-header">
            <span class="section-subtitle">Travelers Love Us</span>
            <h2 class="section-title">Trusted by Travelers</h2>
        </div>
        <div class="test-slider">
        <button type="button" class="test-arrow prev" aria-label="Previous reviews" hidden>&#8249;</button>
        <div class="test-grid" id="testGrid">
            <!-- Review 1 -->
            <div class="test-card">
                <div class="test-quote-container">
                    <i class="fa-solid fa-quote-left test-quote-icon"></i>
                    <p class="test-quote">"Booked my flight with TYT Luxe and honestly, it was super easy. Got my confirmation in no time, and whenever I had a any question, the team was right there to help out. Total breeze—would happily book with them again!"</p>
                </div>
                <div class="test-user">
                    <img src="{{ asset('assets/images/testimonials/arun-venkateshwar.webp') }}" alt="Arun Venkateshwar" width="48" height="48" loading="lazy" decoding="async">
                    <div class="test-user-info">
                        <h5>Arun Venkateshwar</h5>
                    </div>
                </div>
            </div>

            <!-- Review 2 -->
            <div class="test-card">
                <div class="test-quote-container">
                    <i class="fa-solid fa-quote-left test-quote-icon"></i>
                    <p class="test-quote">"I booked my international tickets through TYT Luxe and was really happy with the service. The team helped me understand the available options and made the booking process hassle-free. I would definitely book with them again."</p>
                </div>
                <div class="test-user">
                    <img src="{{ asset('assets/images/testimonials/anaya-dsouza.webp') }}" alt="Anaya D'souza" width="48" height="48" loading="lazy" decoding="async">
                    <div class="test-user-info">
                        <h5>Anaya D'souza</h5>
                    </div>
                </div>
            </div>

            <!-- Review 3 -->
            <div class="test-card">
                <div class="test-quote-container">
                    <i class="fa-solid fa-quote-left test-quote-icon"></i>
                    <p class="test-quote">"We booked our hotel through TYT Luxe, and it turned out to be a wonderful stay. The property matched our expectations, and the booking process was simple."</p>
                </div>
                <div class="test-user">
                    <img src="{{ asset('assets/images/testimonials/ritesh-sharma.webp') }}" alt="Ritesh Sharma" width="48" height="48" loading="lazy" decoding="async">
                    <div class="test-user-info">
                        <h5>Ritesh Sharma</h5>
                    </div>
                </div>
            </div>

            <!-- Review 4 -->
            <div class="test-card">
                <div class="test-quote-container">
                    <i class="fa-solid fa-quote-left test-quote-icon"></i>
                    <p class="test-quote">"Finding a comfortable hotel for the whole family can be difficult, but TYT Luxe made it easy to find good hotels at reasonable rates. The hotel options were good, the booking was hassle-free, and we had a lovely stay. Loved it overall!"</p>
                </div>
                <div class="test-user">
                    <img src="{{ asset('assets/images/testimonials/deeksha-jain.webp') }}" alt="Deeksha Jain" width="48" height="48" loading="lazy" decoding="async">
                    <div class="test-user-info">
                        <h5>Deeksha Jain</h5>
                    </div>
                </div>
            </div>

            <!-- Review 5 -->
            <div class="test-card">
                <div class="test-quote-container">
                    <i class="fa-solid fa-quote-left test-quote-icon"></i>
                    <p class="test-quote">"Booked both my flights and hotel through TYT Luxe. Having everything arranged in one place made planning so much easier. The team was responsive and helpful throughout the process. Had a wonderful experience!"</p>
                </div>
                <div class="test-user">
                    <img src="{{ asset('assets/images/testimonials/rishi-tiwari.webp') }}" alt="Rishi Tiwari" width="48" height="48" loading="lazy" decoding="async">
                    <div class="test-user-info">
                        <h5>Rishi Tiwari</h5>
                    </div>
                </div>
            </div>
        </div>
        <button type="button" class="test-arrow next" aria-label="More reviews">&#8250;</button>
        </div>
        <div class="test-dots" id="testDots" aria-hidden="true"></div>
    </div>
</section>

<!-- CTA Banner -->
<section class="cta-banner" style="background-image: linear-gradient(rgba(0,0,0,0.6), rgba(0,0,0,0.6)), url('{{ asset('assets/images/Carousel.webp') }}'); background-size: cover; background-position: center;">
    <div class="container">
        <div class="cta-banner-inner">
            <div>
                <h2 style="color: var(--text-light); font-size: 40px;">Ready to Plan Your Next Trip?</h2>
            </div>
            <a href="{{ url('/contact') }}" class="btn btn-primary" style="padding: 15px 40px;">Get In Touch</a>
        </div>
    </div>
</section>

@endsection

@push('scripts')
@pageScript('pages/home')
@endpush