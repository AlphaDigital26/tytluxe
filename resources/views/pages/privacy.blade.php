@extends('layouts.frontend')

@section('meta_title', 'Privacy Policy | TYT Luxe')
@section('meta_description', 'How TYT Luxe collects, uses, shares and protects your personal information when you book flights, hotels, cabs, insurance and holidays on tytluxe.in.')

@push('styles')
@pageStyle('pages/legal')
@endpush

@php
  $termsLink = '<a href="'.route('terms').'">Terms &amp; Conditions</a>';

  $sections = [
    ['who-we-are', 'Who We Are', [
      'tytluxe.in is operated by '.e($company['legal_name']).', '.e($company['address']).' ("TYT Luxe", "we", "us").',
      'TYT Luxe decides how your personal information is used for the services on this website and is responsible for it.',
      'By using this website or making a booking, you agree to the practices described in this policy.',
    ]],
    ['what-we-collect', 'Information We Collect', [
      ['Your account', [
        'Name, email address, mobile number and password (stored only in scrambled, hashed form).',
        'If you sign in with Google, the name and email address Google shares with us.',
        'Details you choose to add to your profile: date of birth, gender, nationality, marital status, anniversary, address, passport details, government ID, and saved co-travellers.',
      ]],
      ['Your bookings', [
        'Traveller names, dates of birth, gender and nationality.',
        'Passport details, PAN and similar ID, where the airline, hotel or insurer requires them.',
        'GST details, if you ask for a GST invoice for a business booking.',
        'Nominee details for travel insurance, travel dates, destinations, seat, meal and baggage choices, and special requests.',
      ]],
      ['Enquiries and reviews', [
        'Your name, phone number, email and message when you send an enquiry or ask for a package quote.',
        'Reviews and ratings you post, shown on the website with your name.',
      ]],
      ['Payments', [
        'Payments are handled by our payment partner Razorpay. We receive the payment reference and status, but never see or store your card number, CVV, UPI PIN or net-banking password.',
      ]],
      ['Technical information', [
        'IP address, browser, device type and pages visited, used to keep the website secure and working.',
      ]],
    ]],
    ['how-we-use', 'How We Use Your Information', [
      'To create and manage your account and sign you in, including sending one-time login codes by email.',
      'To search, book, change and cancel flights, hotels, cabs, travel insurance and holiday packages for you.',
      'To take payments, process refunds and issue invoices and e-tickets.',
      'To send booking confirmations and updates by email and WhatsApp.',
      'To answer your enquiries and provide customer support.',
      'To prevent fraud and misuse, and to keep the website secure.',
      'To meet legal, tax and accounting obligations.',
      'To send offers and promotions, only if you have turned them on in your profile.',
    ]],
    ['sharing', 'Who We Share It With', [
      'We share only what is needed to complete your booking or run the service:',
      ['Travel suppliers', [
        'TripJack, our travel booking partner, and through it the airlines, hotels, cab operators and insurers that provide your booking.',
        'Our team\'s holiday package partners (hotels, transport and tour operators) for packages you book with us.',
      ]],
      ['Service providers', [
        'Razorpay, to take payments and make refunds.',
        'Our email and WhatsApp messaging providers, to send you booking messages and login codes.',
        'Google, if you choose to sign in with Google.',
        'Our hosting provider, which stores the website and its data.',
      ]],
      ['Authorities', [
        'Government, tax or law-enforcement authorities, when the law requires it.',
      ]],
      'We never sell your personal information.',
    ]],
    ['international', 'International Bookings', [
      'For international travel, your details are shared with airlines, hotels, insurers and other partners outside India, as needed to complete the booking.',
      'By making an international booking, you agree to this transfer.',
    ]],
    ['cookies', 'Cookies', [
      'We use essential cookies to keep you signed in and to protect forms against misuse.',
      'We do not use advertising cookies.',
      'You can block cookies in your browser settings, but signing in and booking will not work without them.',
    ]],
    ['communications', 'Messages We Send', [
      'Booking messages (confirmations, changes, cancellations and refunds) are sent by email and WhatsApp to the contact details on the booking.',
      'Promotional email, SMS and WhatsApp messages are off by default. You can turn them on or off at any time in the notification settings of your profile.',
    ]],
    ['security', 'Data Security', [
      'The website uses HTTPS encryption for all pages.',
      'Passwords are stored only in hashed form, and our booking logs hide passport, PAN and contact details.',
      'Access to booking data is limited to the TYT Luxe staff who handle your booking.',
      'No method of transmission or storage is completely secure, but we take reasonable steps to protect your information.',
    ]],
    ['retention', 'How Long We Keep It', [
      'Account and profile details are kept while your account is open.',
      'Booking, payment and invoice records are kept as long as required for tax, accounting and legal purposes, even after an account is deleted.',
      'Enquiries are kept as long as needed to respond to you and follow up on your request.',
    ]],
    ['your-rights', 'Your Rights & Choices', [
      '<strong>See and correct:</strong> view and update your details at any time in your profile.',
      '<strong>Download:</strong> download a copy of your profile, saved travellers and bookings from your profile ("Download My Data").',
      '<strong>Delete:</strong> delete your account from your profile. This removes your profile and saved travellers; it cannot be done while a booking is still active.',
      '<strong>Sign out everywhere:</strong> log out of all other devices from your profile.',
      '<strong>Withdraw consent:</strong> turn off promotional messages, or contact us for any other request about your data.',
    ]],
    ['children', 'Children', [
      'Accounts are meant for adults. Details of children and infants are collected only from the adult making the booking, to complete that booking.',
    ]],
    ['third-party', 'Links to Other Websites', [
      'The website may link to airline, hotel, payment or other third-party websites. Their own privacy policies apply, and we are not responsible for them.',
    ]],
    ['changes', 'Changes to This Policy', [
      'We may update this policy from time to time. The latest version is always on this page, with its "Last updated" date.',
    ]],
    ['law', 'Applicable Law', [
      'TYT Luxe handles personal information in line with Indian law, including the Digital Personal Data Protection Act, 2023, and the Information Technology Act, 2000.',
      'Any dispute is subject to the jurisdiction of the courts in Surat, Gujarat, as set out in our '.$termsLink.'.',
    ]],
  ];
@endphp

@section('content')
@include('partials.legal-page', [
  'title' => 'Privacy Policy',
  'updated' => '18 December 2026',
  'active' => 'privacy',
  'headline' => 'Your privacy matters to us. This policy explains what we collect, why, who we share it with, and the choices you have.',
  'lead' => 'It applies to tytluxe.in and to bookings made with our team by phone, email or WhatsApp, and forms part of our '.$termsLink.'.',
  'sections' => $sections,
  'contactIntro' => 'For any question or request about your personal information, please contact:',
])
@endsection
