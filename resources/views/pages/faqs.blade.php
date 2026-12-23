@extends('layouts.frontend')

@section('meta_title', 'FAQs — Frequently Asked Questions | TYT Luxe Travel')
@section('meta_description', 'Answers to common questions about Take Your Trip (TYT Luxe): bookings, cancellations, payments, veg and Jain meals, and visa help.')

@push('scripts')
<script type="application/ld+json">
{
  "@@context": "https://schema.org",
  "@@type": "FAQPage",
  "name": "TYT Luxe — Frequently Asked Questions",
  "url": "https://tytluxe.in/faqs",
  "mainEntity": [
    {
      "@@type": "Question",
      "name": "What is Take Your Trip (TYT Luxe)?",
      "acceptedAnswer": { "@@type": "Answer", "text": "Take Your Trip, also known as TYT Luxe (tytluxe.in), is a luxury travel company based in Surat, Gujarat, India, founded in 2020. You can book handpicked luxury hotels, flights, cruises and holiday packages online, or plan a personalised trip with a travel expert on WhatsApp." }
    },
    {
      "@@type": "Question",
      "name": "Are Take Your Trip and TYT Luxe the same company?",
      "acceptedAnswer": { "@@type": "Answer", "text": "Yes. Take Your Trip is our company name and TYT Luxe is our luxury travel brand. Both refer to the same company, and our official website is tytluxe.in." }
    },
    {
      "@@type": "Question",
      "name": "How can I contact Take Your Trip (TYT Luxe)?",
      "acceptedAnswer": { "@@type": "Answer", "text": "Call or WhatsApp us on {{ $company['phone'] }}, or email {{ $company['email'] }}. Our team is available Monday to Saturday, 10 AM to 7 PM, at our office in Vesu, Surat." }
    },
    {
      "@@type": "Question",
      "name": "How do I make a booking with TYT Luxe?",
      "acceptedAnswer": { "@@type": "Answer", "text": "You can make a booking by exploring our curated packages and submitting an enquiry form, or by contacting our travel experts directly via phone or WhatsApp. We typically respond within 2 hours." }
    },
    {
      "@@type": "Question",
      "name": "Do you offer customised travel itineraries?",
      "acceptedAnswer": { "@@type": "Answer", "text": "Yes, we specialise in creating bespoke travel itineraries tailored to your specific preferences, whether you are looking for a romantic honeymoon, a family vacation, or an adventure trip." }
    },
    {
      "@@type": "Question",
      "name": "Are vegetarian and Jain food options available on international trips?",
      "acceptedAnswer": { "@@type": "Answer", "text": "Absolutely. We understand the dietary needs of Indian travellers and work closely with hotels and cruise lines to ensure vegetarian and Jain meal options are available." }
    },
    {
      "@@type": "Question",
      "name": "What is your cancellation policy?",
      "acceptedAnswer": { "@@type": "Answer", "text": "Our cancellation policy varies depending on the specific booking, hotel, and airline involved. Please review our Cancellation Policy page or speak to our travel experts for detailed information." }
    },
    {
      "@@type": "Question",
      "name": "Can you assist with visa applications?",
      "acceptedAnswer": { "@@type": "Answer", "text": "Yes, we provide guidance and support for visa applications for most international destinations to ensure a smooth and hassle-free travel experience." }
    }
  ]
}
</script>
@endpush

@push('styles')
@pageStyle('pages/faqs')
@endpush

@section('content')
<div class="page-header">
  <div class="page-subtitle">Take Your Trip</div>
  <h1 class="page-title">Frequently Asked Questions</h1>
</div>

<div class="content-section">

  <div class="faq-item">
    <div class="faq-question">What is Take Your Trip (TYT Luxe)?</div>
    <div class="faq-answer">Take Your Trip, also known as TYT Luxe (tytluxe.in), is a luxury travel company based in Surat, Gujarat, India, founded in 2020. You can book handpicked luxury hotels, flights, cruises and holiday packages online, or plan a personalised trip with a travel expert on WhatsApp.</div>
  </div>

  <div class="faq-item">
    <div class="faq-question">Are Take Your Trip and TYT Luxe the same company?</div>
    <div class="faq-answer">Yes. Take Your Trip is our company name and TYT Luxe is our luxury travel brand. Both refer to the same company, and our official website is tytluxe.in.</div>
  </div>

  <div class="faq-item">
    <div class="faq-question">How can I contact Take Your Trip (TYT Luxe)?</div>
    <div class="faq-answer">Call or WhatsApp us on {{ $company['phone'] }}, or email {{ $company['email'] }}. Our team is available Monday to Saturday, 10 AM to 7 PM, at our office in Vesu, Surat.</div>
  </div>

  <div class="faq-item">
    <div class="faq-question">How do I make a booking?</div>
    <div class="faq-answer">You can easily make a booking by exploring our curated packages and submitting an enquiry form, or by contacting our travel experts directly via phone or WhatsApp. We typically respond within 2 hours.</div>
  </div>

  <div class="faq-item">
    <div class="faq-question">Do you offer customized travel itineraries?</div>
    <div class="faq-answer">Yes, we specialize in creating bespoke travel itineraries tailored to your specific preferences, whether you are looking for a romantic honeymoon, a family vacation, or an adventure trip.</div>
  </div>

  <div class="faq-item">
    <div class="faq-question">Are vegetarian and Jain food options available on international trips?</div>
    <div class="faq-answer">Absolutely. We understand the dietary needs of Indian travellers and work closely with hotels and cruise lines to ensure vegetarian and Jain meal options are available for you.</div>
  </div>

  <div class="faq-item">
    <div class="faq-question">What is your cancellation policy?</div>
    <div class="faq-answer">Our cancellation policy varies depending on the specific booking, hotel, and airline involved. Please review our Cancellation Policy page or speak to our travel experts for detailed information regarding your specific package.</div>
  </div>

  <div class="faq-item">
    <div class="faq-question">Can you assist with visa applications?</div>
    <div class="faq-answer">Yes, we provide guidance and support for visa applications for most international destinations to ensure a smooth and hassle-free travel experience.</div>
  </div>

</div>
@endsection
