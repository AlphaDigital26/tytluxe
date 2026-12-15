@extends('layouts.frontend')

@section('meta_title', 'Contact TYT Luxe — Talk to Our Travel Experts | '.$company['phone'])
@section('meta_description', 'Get in touch with TYT Luxe travel experts for personalised hotel and cruise recommendations. Call us at '.$company['phone'].' or WhatsApp '.$company['contact_whatsapp_display'].'. Response within 2 hours, Mon–Sat 10AM–7PM.')

@push('scripts')
<script type="application/ld+json">
{
  "@@context": "https://schema.org",
  "@@type": "ContactPage",
  "name": "Contact TYT Luxe",
  "url": "https://tytluxe.in/contact",
  "description": "Contact TYT Luxe for personalised travel planning. Call {{ $company['phone_tel'] }} or WhatsApp +91{{ substr($company['contact_whatsapp'], -10) }}.",
  "mainEntity": {
    "@@type": "TravelAgency",
    "name": "TYT Luxe",
    "telephone": "{{ $company['phone_tel'] }}",
    "openingHoursSpecification": {
      "@@type": "OpeningHoursSpecification",
      "dayOfWeek": ["Monday","Tuesday","Wednesday","Thursday","Friday","Saturday"],
      "opens": "10:00",
      "closes": "19:00"
    }
  }
}
</script>
@endpush

@push('styles')
@pageStyle('pages/contact')
@endpush

@section('content')

<!-- HERO -->
<x-hero-carousel 
  :slides="[
    '/assets/images/stock/photo-1423666639041-f56000c27a9a-1600.webp',
    '/assets/images/stock/photo-1516738901171-8eb4fc13bd20-1600.webp',
    '/assets/images/stock/photo-1510414842594-a61c69b5ae57-1600.webp'
  ]"
  eyebrow="Get in Touch"
  title="We're Here to Help You <em>Travel Better</em>"
  subtitle="Reach out and our travel experts will get back to you within 2 hours"
  ctaText=""
  ctaLink=""
/>

<!-- MAIN -->
<div class="contact-main">

  <!-- LEFT -->
  <div class="info-stack">

    <div class="info-card info-card-stack">
      <div class="info-row">
      <div class="icon-circle">
        <svg viewBox="0 0 24 24"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07A19.5 19.5 0 013.07 9.8a19.79 19.79 0 01-3.07-8.68A2 2 0 012 .82h3a2 2 0 012 1.72c.127.96.361 1.903.7 2.81a2 2 0 01-.45 2.11L6.09 8.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0122 16.92z"/></svg>
      </div>
      <div>
        <div class="info-label">Call</div>
        <div class="info-value"><a href="tel:{{ $company['phone_tel'] }}">{{ $company['phone'] }}</a></div>
      </div>
      </div>

      <div class="info-row">
      <div class="icon-circle">
        <svg viewBox="0 0 24 24" style="fill:var(--gold); stroke:none;"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
      </div>
      <div>
        <div class="info-label">WhatsApp</div>
        <div class="info-value"><a href="{{ $company['contact_whatsapp'] }}" target="_blank" rel="noopener">{{ $company['contact_whatsapp_display'] }}</a></div>
      </div>
      </div>
    </div>

    <div class="info-card">
      <div class="icon-circle">
        <svg viewBox="0 0 24 24"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
      </div>
      <div>
        <div class="info-label">Email</div>
        <div class="info-value"><a href="mailto:{{ $company['email'] }}">{{ $company['email'] }}</a></div>
        <div class="info-note">Write to us for hotel, cruise and staycation enquiries</div>
      </div>
    </div>

    <div class="info-card">
      <div class="icon-circle">
        <svg viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
      </div>
      <div>
        <div class="info-label">Office Address</div>
        <div class="info-value">{{ $company['address'] }}</div>
        <div class="info-note">Visit our office for travel planning assistance</div>
      </div>
    </div>

    <div class="row-divider"><span>Quick Connect</span></div>

    <a href="{{ $company['contact_whatsapp'] }}" target="_blank" rel="noopener" class="wa-btn">
      <svg viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
      Chat with Us on WhatsApp
    </a>

    <div class="row-divider"><span>Our Location</span></div>

    <div class="map-container">
      <iframe src="https://maps.google.com/maps?q=Surana%20Supremus,%20Near%20Safal%20Square,%20Vesu,%20Surat%20395007&t=&z=15&ie=UTF8&iwloc=&output=embed" allowfullscreen="" loading="lazy"></iframe>
    </div>

  </div>

  <!-- RIGHT: FORM -->
  <div class="form-card">
    <h2 class="form-heading">Send Us a <em>Message</em></h2>
    <p class="form-sub">Fill in the details and our travel expert will WhatsApp you within 2 hours with the best options.</p>

    <form id="contactForm" onsubmit="handleSubmit(event)">
      <div class="form-grid">

        <div class="fg">
          <label for="fname">Full Name *</label>
          <input type="text" id="fname" placeholder="Your full name" required>
        </div>

        <div class="fg">
          <label for="phone">Phone / WhatsApp *</label>
          <input type="tel" id="phone" placeholder="+91 XXXXX XXXXX" required>
        </div>

        <div class="fg full">
          <label for="email">Email Address</label>
          <input type="email" id="email" placeholder="your@email.com">
        </div>

        <div class="fg full">
          <label for="interest">I'm Interested In</label>
          <select id="interest">
            <option value="">Select a service...</option>
            <option>Hotel Booking</option>
            <option>Cruise Package</option>
            <option>Flight Booking</option>
            <option>Honeymoon Package</option>
            <option>Family Holiday</option>
            <option>International Trip</option>
            <option>Custom Package</option>
            <option>Other</option>
          </select>
        </div>

        <div class="fg full">
          <label for="message">Your Message *</label>
          <textarea id="message" placeholder="Tell us about your travel plans, destination, dates, budget, or any questions..." required></textarea>
        </div>

        <div class="fg full">
          <button type="submit" class="submit-btn">Send Enquiry →</button>
        </div>

      </div>
    </form>

  </div>
</div>

@endsection

@push('scripts')
<script>
  async function handleSubmit(e) {
    e.preventDefault();
    const btn = document.querySelector('.submit-btn');
    const originalText = btn.textContent;
    btn.textContent = 'Sending...';
    btn.disabled = true;
    
    try {
        await postEnquiry("{{ route('enquiries.store') }}", {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({
                vertical: 'general',
                reference_id: 0,
                name: document.getElementById('fname').value,
                phone: document.getElementById('phone').value,
                email: document.getElementById('email').value,
                message: 'Interest: ' + document.getElementById('interest').value + '\n\n' + document.getElementById('message').value
            })
        });
        document.getElementById('contactForm').reset();
        btn.textContent = originalText;
        btn.disabled = false;
        showToast('Enquiry Sent', 'Thank you! Our travel expert will WhatsApp you shortly.');
    } catch (error) {
        console.error(error);
        btn.textContent = originalText;
        btn.disabled = false;
        showToast('Error', error.message, 'error');
    }
  }
</script>
@endpush
