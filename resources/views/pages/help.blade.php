@extends('layouts.frontend')

@section('meta_title', 'Help Center — Travel Support & Assistance | TYT Luxe')
@section('meta_description', 'Visit TYT Luxe Help Center for travel support, booking assistance, and answers to your questions. Our team is available Mon–Sat 10AM–7PM via call or WhatsApp.')

@push('styles')
@pageStyle('pages/help')
@endpush

@section('content')
<div class="page-header">
  <div class="page-subtitle">Take Your Trip</div>
  <h1 class="page-title">Help Center</h1>
</div>

<div class="content-section">
  <div style="text-align: center; margin-bottom: 48px;">
    <h2 style="font-family: 'Playfair Display', serif; font-size: 2rem; color: var(--text-dark); margin-bottom: 16px;">How can we assist you today?</h2>
    <p>Whether you need help with an existing booking, want to inquire about a new package, or just have some general questions, our team is here for you.</p>
  </div>
  
  <div class="help-grid">
    <div class="help-card">
      <span class="help-icon"><i class="fa-solid fa-phone"></i></span>
      <h3>Call Us</h3>
      <p>Speak directly with our travel experts for immediate assistance.</p>
      <a href="tel:{{ $company['phone_tel'] }}" class="help-btn">Call {{ $company['phone'] }}</a>
    </div>
    <div class="help-card">
      <span class="help-icon"><i class="fa-brands fa-whatsapp"></i></span>
      <h3>WhatsApp Support</h3>
      <p>Send us a message and we'll reply within 2 hours.</p>
      <a href="{{ $company['whatsapp'] }}" target="_blank" rel="noopener" class="help-btn help-btn-outline">Message Us</a>
    </div>
    <div class="help-card">
      <span class="help-icon"><i class="fa-regular fa-envelope"></i></span>
      <h3>Email Us</h3>
      <p>Prefer writing? Drop us an email and we will get back to you shortly.</p>
      <a href="{{ url('/contact') }}" class="help-btn">Contact Form</a>
    </div>
  </div>
</div>
@endsection r
