@extends('layouts.frontend')

@section('meta_title', 'About Take Your Trip (TYT Luxe) — Our Story, Team & Values')
@section('meta_description', 'Learn about TYT Luxe — founded in 2020, we handpick luxury hotels and curated cruise experiences for Indian travellers. Meet our founders Kartik Singhal, Neha Singhal and the team behind every journey.')

@push('scripts')
<script type="application/ld+json">
{
  "@@context": "https://schema.org",
  "@@type": "AboutPage",
  "name": "About TYT Luxe",
  "url": "https://tytluxe.in/about",
  "description": "TYT Luxe was founded in 2020 with a passion for curated luxury travel. We handpick hotels and cruises and serve Indian travellers with personalised itineraries.",
  "publisher": {
    "@@type": "TravelAgency",
    "name": "TYT Luxe",
    "url": "https://tytluxe.in",
    "telephone": "{{ $company['phone_tel'] }}"
  }
}
</script>
@endpush

@push('styles')
@pageStyle('pages/about')
@endpush

@section('content')

<!-- ══════════════════════════════════
     HERO
══════════════════════════════════ -->
<x-hero-carousel 
  :slides="[
    '/assets/images/stock/photo-1476514525535-07fb3b4ae5f1-1600.webp',
    '/assets/images/stock/photo-1507525428034-b723cf961d3e-1600.webp',
    '/assets/images/stock/photo-1500375592092-40eb2168fd21-1600.webp'
  ]"
  eyebrow="About Take Your Trip · Our Story"
  title="We Craft Journeys,<br>Not Just <em>Itineraries</em>"
  subtitle="Born from a passion for travel, built on trust.<br>Take Your Trip is your personal gateway to the world's finest hotels and cruises."
  ctaText="Get In Touch"
  ctaLink="{{ url('/contact') }}"
/>

<!-- ══════════════════════════════════
     STATS BAND
══════════════════════════════════ -->
<div class="ta-stats-band">
  <div class="ta-stats-inner">
    <div class="ta-stat"><span class="ta-stat-num">500+</span><span class="ta-stat-lbl">Happy Travellers</span></div>
    <div class="ta-stat"><span class="ta-stat-num">50+</span><span class="ta-stat-lbl">Destinations</span></div>
    <div class="ta-stat"><span class="ta-stat-num">100+</span><span class="ta-stat-lbl">Curated Hotels</span></div>
    <div class="ta-stat"><span class="ta-stat-num">2 hrs</span><span class="ta-stat-lbl">Response Time</span></div>
  </div>
</div>

<!-- ══════════════════════════════════
     OUR STORY
══════════════════════════════════ -->
<section class="ta-section-cream">
  <div class="ta-story-grid">
    <div class="ta-story-img">
      <img src="/assets/images/stock/photo-1522199755839-a2bacb67c546-800.webp"
           alt="Travel planner working on a laptop with maps and destinations"
           width="800" height="520"
           loading="lazy">
      <div class="ta-story-img-badge">
        <span>2020</span>
        <small>Founded With Passion</small>
      </div>
    </div>
    <div class="ta-story-text">
      <p class="ta-label">Our Story</p>
      <h2 class="ta-h2">Travel Better,<br>Travel Smarter</h2>
      <div class="ta-divider"></div>
      <p><strong>Take Your Trip</strong> was born from a simple belief — that every traveller deserves a seamless, curated experience that goes beyond just booking a room or a ticket.</p>
      <p>We handpick every hotel and cruise we recommend. From intimate boutique stays to grand luxury resorts, from scenic coastal cruises to international voyages — each option on our platform has been personally vetted for quality, comfort, and value.</p>
      <p>Based in India, we understand the Indian traveller's needs — be it pure vegetarian dining, family-friendly itineraries, or honeymoon escapes. We bring you the best of both worlds: <strong>global experiences with a personal touch.</strong></p>
      <p>Whether you call us, WhatsApp us, or fill a form — a real travel expert gets back to you within 2 hours. Always.</p>
    </div>
  </div>
</section>

<!-- ══════════════════════════════════
     TEAM
══════════════════════════════════ -->
<section class="ta-section-cream">
  <div style="max-width:1200px; margin:0 auto 36px;">
    <p class="ta-label">Our People</p>
    <h2 class="ta-h2">Founders &amp; Associates</h2>
    <div class="ta-divider"></div>
    <p style="max-width:760px;color:var(--text-muted);line-height:1.8;">Meet the leadership and partner team shaping TYT Luxe with premium service, dependable operations and thoughtful travel planning.</p>
  </div>
  @php
    // One card each: photo (or a gold initial until there is one), role,
    // name, a short summary, and the full bio for the "Read full profile"
    // popup. Bios are the full text — nothing is cut, only folded away.
    $team = [
        // 'focus': where the crop centres, when the face isn't at the usual height.
        ['name' => 'Kartik Singhal', 'role' => 'Founder', 'photo' => 'assets/images/Founder.jpeg', 'focus' => '50% 18%', 'alt' => 'Kartik Singhal — Founder, TYT Luxe', 'bio' => [
            'Kartik Singhal is the visionary founder behind TYT Luxe, a premium travel brand created with the passion to redefine luxury travel experiences. With a strong entrepreneurial mindset and deep understanding of the travel industry, he envisioned a company that delivers not just holidays, but curated journeys designed with elegance, comfort and exclusivity.',
            'Driven by attention to detail and a commitment to personalized service, Kartik focuses on handpicked luxury stays, seamless travel planning and bespoke itineraries tailored to each client\'s preferences.',
        ], 'quote' => '"Crafting Luxury Journeys. Creating Timeless Memories."'],
        ['name' => 'Neha Singhal', 'role' => 'CEO', 'photo' => 'assets/images/CEO.jpeg', 'alt' => 'Neha Singhal — CEO, TYT Luxe', 'bio' => [
            'Neha Singhal, CEO of TYT Luxe, brings a refined sense of luxury, personalization, and client-centric thinking to the brand. With a keen eye for detail and a passion for curating meaningful travel experiences, she plays a pivotal role in designing journeys that go beyond conventional itineraries and transform into lifelong memories.',
            'At TYT Luxe, Neha focuses on understanding each traveler\'s unique preferences and translating them into thoughtfully crafted, seamless experiences. From handpicked luxury stays and bespoke itineraries to exclusive on-ground arrangements, her approach blends elegance with comfort, ensuring every journey reflects sophistication and individuality.',
            'Her dedication to service excellence and commitment to building long-term client relationships has been instrumental in shaping TYT Luxe into a trusted name for premium and bespoke travel. Neha believes that true luxury lies in personalization, attention to detail, and creating experiences that feel effortless yet extraordinary.',
        ]],
        ['name' => 'Swati Lohariwala', 'role' => 'Co-Founder', 'photo' => 'assets/images/Co-founder.webp', 'alt' => 'Swati Lohariwala — Co-Founder, TYT Luxe', 'bio' => [
            'Swati Lohariwala serves as Co-Founder at TYT Luxe with a sharp focus on precision, personalization and service excellence. She helps oversee end-to-end operational management so every journey reflects the brand\'s premium standards.',
            'Swati brings a strong eye for detail, client servicing expertise and a passion for curated travel experiences. Her approach emphasizes understanding individual preferences and translating them into thoughtfully designed itineraries that deliver comfort, exclusivity and memorable moments.',
        ]],
        ['name' => 'Ashish Lohariwala', 'role' => 'Operational Head', 'photo' => 'assets/images/operational-head.webp', 'alt' => 'Ashish Lohariwala — Operational Head, TYT Luxe', 'bio' => [
            'Ashish complements operations with strategic coordination, vendor partnerships and on-ground execution. His strength lies in streamlining logistics, maintaining quality benchmarks and ensuring smooth travel experiences across destinations.',
            'His operational leadership ensures that every booking is handled with efficiency and professionalism.',
        ]],
        ['name' => 'Shailesh', 'role' => 'Financial & Compliance Partner', 'photo' => null, 'bio' => [
            'Shailesh leads the financial framework of TYT Luxe with a sharp focus on accuracy, compliance and structured growth. As Financial & Compliance Partner, he oversees budgeting, financial planning, vendor reconciliations and regulatory adherence across all operations.',
            'His meticulous approach ensures transparent accounting practices, efficient fund management and seamless financial coordination with global partners.',
        ]],
        ['name' => 'Mayur', 'role' => 'Accounts & Administration Partner', 'photo' => null, 'bio' => [
            'Mayur brings operational precision and administrative efficiency to TYT Luxe as Accounts & Administration Partner. He manages day-to-day accounting workflows, financial documentation, invoicing systems and backend administrative processes that keep the organization running smoothly.',
            'His attention to detail and structured execution ensure timely reporting, streamlined coordination and organized financial operations.',
        ]],
    ];
  @endphp
  <div class="ta-team-grid">
    @foreach($team as $person)
      <article class="ta-team-card">
        <div class="ta-team-card-photo">
          @if($person['photo'])
            <img src="{{ asset($person['photo']) }}" alt="{{ $person['alt'] }}" width="400" height="320" loading="lazy" @if(! empty($person['focus'])) style="object-position: {{ $person['focus'] }}" @endif>
          @else
            <div class="ta-team-photo-placeholder" role="img" aria-label="{{ $person['name'] }}">
              <span class="ta-team-monogram" aria-hidden="true">{{ mb_substr($person['name'], 0, 1) }}</span>
            </div>
          @endif
        </div>
        <div class="ta-team-card-body">
          <div class="ta-team-role">{{ $person['role'] }}</div>
          <h3>{{ $person['name'] }}</h3>
          <p class="ta-team-summary">{{ $person['bio'][0] }}</p>
          <button type="button" class="ta-team-more" aria-haspopup="dialog">Read full profile <span aria-hidden="true">&rarr;</span></button>
          <div class="ta-team-full">
            @foreach($person['bio'] as $paragraph)
              <p>{{ $paragraph }}</p>
            @endforeach
            @if(! empty($person['quote']))
              <p><strong>{{ $person['quote'] }}</strong></p>
            @endif
          </div>
        </div>
      </article>
    @endforeach
  </div>

  {{-- Full profile popup, filled from the card that opened it. --}}
  <dialog class="ta-profile" id="taProfile" aria-labelledby="taProfileName">
    <div class="ta-profile-inner">
      <div class="ta-profile-photo" id="taProfilePhoto"></div>
      <div class="ta-profile-body">
        <button type="button" class="ta-profile-close" id="taProfileClose" aria-label="Close profile">&times;</button>
        <div class="ta-team-role" id="taProfileRole"></div>
        <h3 id="taProfileName"></h3>
        <div class="ta-profile-rule"></div>
        <div class="ta-profile-text" id="taProfileText"></div>
      </div>
    </div>
  </dialog>
</section>

<!-- ══════════════════════════════════
     OUR VALUES
══════════════════════════════════ -->
<section class="ta-section-dark">
  <div style="max-width:1200px; margin:0 auto;">
    <p class="ta-label" style="color:var(--gold);">What We Stand For</p>
    <h2 class="ta-h2 ta-h2-light">Our Core Values</h2>
    <div class="ta-divider"></div>
  </div>
  <div class="ta-values-grid">
    <div class="ta-value-card">
      <span class="ta-value-num" aria-hidden="true">01</span>
      <span class="ta-value-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><polygon points="15.5 8.5 13.5 13.5 8.5 15.5 10.5 10.5"/></svg></span>
      <h3>Curation Over Quantity</h3>
      <p>We don't list everything. We list the best. Every hotel and cruise is handpicked, reviewed, and selected for a specific type of traveller.</p>
    </div>
    <div class="ta-value-card">
      <span class="ta-value-num" aria-hidden="true">02</span>
      <span class="ta-value-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="m11 17 2 2a1 1 0 1 0 3-3"/><path d="m14 14 2.5 2.5a1 1 0 1 0 3-3l-3.88-3.88a3 3 0 0 0-4.24 0l-.88.88a1 1 0 1 1-3-3l2.81-2.81a5.79 5.79 0 0 1 7.06-.87l.47.28a2 2 0 0 0 1.42.25L21 4"/><path d="m21 3 1 11h-2"/><path d="M3 3 2 14l6.5 6.5a1 1 0 1 0 3-3"/><path d="M3 4h8"/></svg></span>
      <h3>Personal Relationships</h3>
      <p>We're not a faceless booking engine. We're your travel partner — available on call, on WhatsApp, and always ready to go the extra mile.</p>
    </div>
    <div class="ta-value-card">
      <span class="ta-value-num" aria-hidden="true">03</span>
      <span class="ta-value-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12l4 6-10 13L2 9Z"/><path d="M11 3 8 9l4 13 4-13-3-6"/><path d="M2 9h20"/></svg></span>
      <h3>Value at Every Level</h3>
      <p>Luxury doesn't always mean expensive. We find you the best experience for your budget — whether that's ₹5,000 or ₹5,00,000 per night.</p>
    </div>
    <div class="ta-value-card">
      <span class="ta-value-num" aria-hidden="true">04</span>
      <span class="ta-value-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20"/><path d="M2 12h20"/></svg></span>
      <h3>Global Reach, Local Heart</h3>
      <p>From Goa to Greece, Maldives to Mediterranean — we cover the world but never forget the nuances of the Indian traveller.</p>
    </div>
  </div>
</section>

<!-- ══════════════════════════════════
     WHY CHOOSE US
══════════════════════════════════ -->
<section class="ta-section-cream" style="padding-left:0; padding-right:0;">
  <div style="padding: 0 60px 52px; max-width:1200px; margin:0 auto;">
    <p class="ta-label">Why Take Your Trip</p>
    <h2 class="ta-h2">6 Reasons Travellers<br>Choose Us</h2>
    <div class="ta-divider"></div>
  </div>
  <div class="ta-why-grid">
    <div class="ta-why-card">
      <span class="ta-why-num">01</span>
      <h3>Handpicked Hotels &amp; Cruises</h3>
      <p>No random listings. Every property we recommend has been carefully vetted for quality, comfort, and genuine value.</p>
    </div>
    <div class="ta-why-card">
      <span class="ta-why-num">02</span>
      <h3>Expert Travel Advice</h3>
      <p>Our team lives and breathes travel. We give you honest, experience-backed recommendations — not just what pays us the most.</p>
    </div>
    <div class="ta-why-card">
      <span class="ta-why-num">03</span>
      <h3>2-Hour Response Guarantee</h3>
      <p>Send an enquiry and our travel expert will WhatsApp you within 2 hours with personalised options. No automated bots.</p>
    </div>
    <div class="ta-why-card">
      <span class="ta-why-num">04</span>
      <h3>Best Price Promise</h3>
      <p>We work directly with properties and cruise lines to get you the best rates, with perks that you won't find on generic booking sites.</p>
    </div>
    <div class="ta-why-card">
      <span class="ta-why-num">05</span>
      <h3>Tailored to Indian Travellers</h3>
      <p>Veg &amp; Jain friendly options, family packages, honeymoon specials — we understand what Indian travellers need and deliver exactly that.</p>
    </div>
    <div class="ta-why-card">
      <span class="ta-why-num">06</span>
      <h3>End-to-End Support</h3>
      <p>From enquiry to check-out, we're with you every step. Any issue during travel? Call us and we'll sort it out immediately.</p>
    </div>
  </div>
</section>

<!-- ══════════════════════════════════
     TESTIMONIALS
══════════════════════════════════ -->
<section class="ta-section-dark">
  <div style="max-width:1200px; margin:0 auto;">
    <p class="ta-label" style="color:var(--gold);">Travellers Love Us</p>
    <h2 class="ta-h2 ta-h2-light">Trusted by Travellers</h2>
    <div class="ta-divider"></div>
  </div>
  <div class="ta-testimonials">
    <div class="ta-testi-card">
      <span class="ta-testi-quote">"</span>
      <p>Amazing stay and exceptional service. Take Your Trip made our vacation truly memorable! They recommended the perfect hotel in Maldives and it was beyond our expectations.</p>
      <div class="ta-testi-author">
        <img src="/assets/images/stock/photo-1506869640319-fe1a24fd76dc-160.webp"
             alt="Neha Malhotra from Jaipur, happy TYT Luxe traveller"
             width="44" height="44"
             loading="lazy">
        <div>
          <span class="ta-testi-name">Neha Malhotra</span>
          <span class="ta-testi-loc">Jaipur</span>
        </div>
      </div>
    </div>
    <div class="ta-testi-card">
      <span class="ta-testi-quote">"</span>
      <p>The cruise was beyond our expectations. Everything was perfect from start to finish. The team responded in under an hour and handled every single detail for our family trip.</p>
      <div class="ta-testi-author">
        <img src="/assets/images/stock/photo-1529156069898-49953e39b3ac-160.webp"
             alt="Rohan Mehta from Mumbai, TYT Luxe cruise traveller"
             width="44" height="44"
             loading="lazy">
        <div>
          <span class="ta-testi-name">Rohan Mehta</span>
          <span class="ta-testi-loc">Mumbai</span>
        </div>
      </div>
    </div>
    <div class="ta-testi-card">
      <span class="ta-testi-quote">"</span>
      <p>Best holiday ever! Great deals and fantastic support throughout our trip. Our honeymoon package was curated so thoughtfully — every detail was just perfect.</p>
      <div class="ta-testi-author">
        <img src="/assets/images/stock/photo-1521336575822-6da63fb45455-160.webp"
             alt="Priya Sharma from Bangalore, TYT Luxe honeymoon traveller"
             width="44" height="44"
             loading="lazy">
        <div>
          <span class="ta-testi-name">Priya Sharma</span>
          <span class="ta-testi-loc">Bangalore</span>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- ══════════════════════════════════
     CTA
══════════════════════════════════ -->
<section class="ta-cta">
  <h2>Ready to Plan Your Next Trip?</h2>
  <p>Talk to our travel experts today. We'll find you the perfect hotel or cruise — tailored just for you.</p>
  <div class="ta-cta-btns">
    <a href="{{ url('/contact') }}" class="ta-cta-btn ta-cta-btn-dark">Get In Touch</a>
    <a href="{{ $company['whatsapp'] }}" target="_blank" rel="noopener" class="ta-cta-btn ta-cta-btn-outline">WhatsApp Us</a>
  </div>
</section>

<!-- ══════════════════════════════════
     TRUST STRIP
══════════════════════════════════ -->
<div class="ta-trust">
  <div class="ta-trust-inner">
    <div class="ta-trust-item">
      <span class="ta-trust-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"/><path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"/><path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2"/><path d="M10 6h4"/><path d="M10 10h4"/><path d="M10 14h4"/><path d="M10 18h4"/></svg></span>
      <div class="ta-trust-title">100+ Hotels</div>
      <div class="ta-trust-desc">Handpicked across India &amp; internationally</div>
    </div>
    <div class="ta-trust-item">
      <span class="ta-trust-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 10.189V14"/><path d="M12 2v3"/><path d="M19 13V7a2 2 0 0 0-2-2H7a2 2 0 0 0-2 2v6"/><path d="M19.38 20A11.6 11.6 0 0 0 21 14l-8.188-3.639a2 2 0 0 0-1.624 0L3 14a11.6 11.6 0 0 0 2.81 7.76"/><path d="M2 21c.6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1s1.2 1 2.5 1c2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/></svg></span>
      <div class="ta-trust-title">Premium Cruises</div>
      <div class="ta-trust-desc">Cordelia &amp; international cruise lines</div>
    </div>
    <div class="ta-trust-item">
      <span class="ta-trust-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"/><path d="M7 2v20"/><path d="M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7"/></svg></span>
      <div class="ta-trust-title">Indian Friendly</div>
      <div class="ta-trust-desc">Veg, Jain &amp; family options always available</div>
    </div>
    <div class="ta-trust-item">
      <span class="ta-trust-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg></span>
      <a class="ta-trust-title" href="tel:{{ $company['phone_tel'] }}">{{ $company['phone_short'] }}</a>
      <div class="ta-trust-desc">Call or WhatsApp — Mon to Sat, 10AM–7PM</div>
    </div>
  </div>
</div>

@endsection

@push('scripts')
@pageScript('pages/about')
@endpush
