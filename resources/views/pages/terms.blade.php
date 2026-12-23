@extends('layouts.frontend')

@section('meta_title', 'Terms & Conditions | TYT Luxe Travel')
@section('meta_description', 'Read TYT Luxe Terms and Conditions. Understand your rights and obligations when booking flights, hotels, cabs, insurance and holiday packages through our platform.')

@push('styles')
@pageStyle('pages/legal')
@endpush

@php
  $cancelLink = '<a href="'.route('cancellation').'">Cancellation &amp; Refund Policy</a>';
  $privacyLink = '<a href="'.route('privacy').'">Privacy Policy</a>';

  // Each section: [anchor, heading, bullet points]. Points may hold links (trusted, written here).
  $sections = [
    ['acceptance', 'Acceptance of Terms', [
      'These Terms &amp; Conditions apply to every booking and enquiry made on tytluxe.in, by phone, by email or on WhatsApp with '.e($company['legal_name']).', referred to as "TYT Luxe", "we" or "us".',
      'By using this website or making a booking, you confirm that you have read and agree to these terms, our '.$cancelLink.' and our '.$privacyLink.'.',
      'If you book for other travellers, you confirm that you are authorised to accept these terms on their behalf.',
      'TYT Luxe may update these terms at any time. The version published on this page on the date of your booking applies to that booking.',
    ]],
    ['booking', 'Booking Confirmation', [
      'Flights, hotels, cabs and travel insurance booked on tytluxe.in are confirmed only after your payment is successful and the airline, hotel or supplier confirms the booking.',
      'The confirmation is sent by email and is also available in My Trips in your account.',
      'Holiday packages are not paid for on the website. Use "Get Quote" to send an enquiry; our team confirms the price, dates and payment terms with you directly, and the package is booked only after that.',
      'All bookings are subject to availability of hotels, flights, transport and other services.',
      'Traveller names must be entered exactly as shown on the passport or government ID. Name corrections, where the airline or hotel allows them, may carry a charge.',
    ]],
    ['payment', 'Payment Policy', [
      'Flights, hotels, cabs and travel insurance are paid in full online at the time of booking, through our payment partner Razorpay.',
      'Paying is safe: Razorpay is an RBI-authorised payment gateway, and every payment goes over an encrypted (SSL) connection. You can pay by UPI, credit or debit card, net banking or wallet.',
      'Your card and bank details are entered on Razorpay\'s secure payment page and are never stored by TYT Luxe.',
      'The price shown at payment includes taxes, our service charges and the online payment charge. There is nothing extra to pay later for the same booking.',
      'Flight prices are shown and charged in whole rupees.',
      'If your payment goes through but the airline, hotel or supplier cannot confirm the booking, the full amount is refunded automatically.',
      'Very large amounts may be above the limit for a single online payment. In that case, please contact our team and we will arrange the booking with you.',
      'For holiday packages, the advance and balance amounts and their due dates are agreed with our team. Failure to pay on time may lead to cancellation of the package.',
    ]],
    ['pricing', 'Pricing', [
      'Prices are subject to availability and may change without prior notice until the booking is confirmed.',
      'If the airline or hotel changes the price before your booking is made, we show you the new price and you may choose whether to continue.',
      'Offer codes reduce our service charge only; they cannot reduce the airline\'s or hotel\'s own price.',
      'Government taxes, fuel surcharges, and airline or hotel price revisions may change the final cost of a holiday package.',
    ]],
    ['cancellation', 'Cancellation & Refunds', [
      'Cancellations and refunds are governed by our '.$cancelLink.'. A summary is given below.',
      ['Flights', [
        'You receive what the airline refunds plus our service charge, less the online payment charge and a fee of ₹118 per passenger (₹100 + 18% GST).',
        'If the airline cancels the flight, you receive a full refund.',
      ]],
      ['Hotels', [
        'Within the free-cancellation period you receive the full amount paid; after it, you receive what the hotel refunds.',
      ]],
      ['Cabs and travel insurance', [
        'You receive the same share of your payment that the supplier refunds, less the online payment charge.',
      ]],
      ['General', [
        'The online payment charge is not refunded on a cancellation, as the payment partner does not return it to us.',
        'Refunds are made to the original payment method. Once a refund is sent, banks usually take 5–7 working days to show it in your account.',
      ]],
    ]],
    ['changes', 'Changes & Amendments', [
      'Any change requested after the booking is confirmed is subject to availability and supplier approval.',
      '<strong>Flight date changes:</strong> you pay the airline\'s change charges and any fare difference, plus our service charge of ₹100 + 18% GST and the online payment charge. If the new flight costs less, the difference is refunded.',
      '<strong>Seats, meals or extra baggage</strong> added after booking are charged at the airline\'s price plus the online payment charge.',
      'Additional charges may apply for changes to dates, hotels or other services.',
    ]],
    ['documents', 'Travel Documents', [
      'You are responsible for holding valid passports, visas, permits, identification and any other documents required for your journey.',
      'TYT Luxe is not liable for denied boarding or denied entry caused by incomplete or invalid documents.',
    ]],
    ['responsibilities', 'Customer Responsibilities', [
      'Follow local laws and regulations at every destination.',
      'Respect the rules of hotels, airlines and transport operators.',
      'Maintain proper behaviour throughout the journey.',
      'Take care of your personal belongings and valuables.',
      'Reach the airport, hotel or pickup point on time; missed services are treated as a no-show.',
    ]],
    ['hotel-transport', 'Hotels & Transportation', [
      'Hotel check-in and check-out timings are set by the respective hotel.',
      'Vehicle type is provided as per the confirmed booking or itinerary.',
      'Sightseeing is subject to weather, road conditions and permissions from local authorities.',
    ]],
    ['insurance', 'Travel Insurance', [
      'Travel insurance is strongly recommended for every trip.',
      'Insurance policies are issued by the insurer, and claims are settled by the insurer under the policy wording.',
      'Without insurance, TYT Luxe is not responsible for losses arising from medical emergencies, accidents, baggage loss or trip interruptions.',
    ]],
    ['liability', 'Limitation of Liability', [
      'TYT Luxe acts as an intermediary between you and third-party service providers such as airlines, hotels, transport operators, cruise lines and activity providers.',
      'TYT Luxe is not liable for service deficiencies of these providers, including flight delays or cancellations, hotel overbooking, loss of baggage or missed connections.',
      'TYT Luxe is not liable for personal injury, property damage, or indirect losses such as loss of salary or business.',
      'Where TYT Luxe is found liable, its liability is limited to the amount paid to TYT Luxe for the booking concerned.',
    ]],
    ['force-majeure', 'Force Majeure', [
      'TYT Luxe is not liable for delays, cancellations or changes caused by events beyond its reasonable control.',
      'Such events include natural disasters, floods, earthquakes, political unrest, strikes, pandemics, government restrictions and airline operational issues.',
      'In such cases, refunds are limited to the amount recoverable from the suppliers concerned.',
    ]],
    ['website', 'Use of the Website', [
      'You agree not to misuse the website, attempt unauthorised access, or make false or speculative bookings.',
      'Keep your account login details safe; bookings made from your account are treated as made by you.',
      'All website content, logos, trademarks and images are the intellectual property of TYT Luxe unless stated otherwise.',
    ]],
    ['privacy', 'Privacy', [
      'Personal information collected through the website is handled in line with our '.$privacyLink.' and applicable data protection laws.',
      'Traveller details are shared with airlines, hotels and other suppliers only as needed to complete your booking.',
    ]],
    ['packages', 'Holiday Packages & Tours', [
      'Itineraries are tentative and may change for operational reasons.',
      'Tour managers and guides may change sightseeing schedules for safety or operational reasons.',
      'No refund is given for unused services after the tour has started.',
      'Please read all inclusions, exclusions and cancellation terms carefully before confirming a package.',
    ]],
    ['law', 'Governing Law & Jurisdiction', [
      'These Terms &amp; Conditions are governed by the laws of India.',
      'Any dispute is subject to the exclusive jurisdiction of the courts in Surat, Gujarat.',
    ]],
  ];
@endphp

@section('content')
@include('partials.legal-page', [
  'title' => 'Terms & Conditions',
  'updated' => '18 December 2026',
  'active' => 'terms',
  'headline' => 'These Terms & Conditions are a binding agreement between you and '.$company['legal_name'].'.',
  'lead' => 'Please read them carefully before using tytluxe.in or making a booking. By booking with us you agree to these terms, our '.$cancelLink.' and our '.$privacyLink.'.',
  'sections' => $sections,
  'contactIntro' => 'For any questions about a booking or these Terms & Conditions, please contact:',
])
@endsection