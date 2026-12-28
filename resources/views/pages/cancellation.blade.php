@extends('layouts.frontend')

@section('meta_title', 'Cancellation & Refund Policy | TYT Luxe Travel')
@section('meta_description', 'TYT Luxe cancellation and refund policy for flights, hotels, cabs, travel insurance and holiday packages: what you get back, fees, and how long refunds take.')

@push('styles')
@pageStyle('pages/legal')
@endpush

@php
  $termsLink = '<a href="'.route('terms').'">Terms &amp; Conditions</a>';

  $packageTable = '<div class="legal-table-wrap"><table class="legal-table">'
    .'<thead><tr><th>Cancellation before departure</th><th>Cancellation charges</th></tr></thead><tbody>'
    .'<tr><td>More than 30 days</td><td>10% of the total booking amount or actual supplier charges, whichever is higher</td></tr>'
    .'<tr><td>21–30 days</td><td>25% of the total booking amount</td></tr>'
    .'<tr><td>15–20 days</td><td>50% of the total booking amount</td></tr>'
    .'<tr><td>8–14 days</td><td>75% of the total booking amount</td></tr>'
    .'<tr><td>0–7 days / No show</td><td>100% of the total booking amount</td></tr>'
    .'</tbody></table></div>';

  $sections = [
    ['how-to-cancel', 'How to Cancel', [
      'Flights, hotels, cabs and travel insurance can be cancelled online from <strong>My Trips</strong> in your account, wherever the "Cancel Booking" option is shown.',
      'You can also send a cancellation request by email or WhatsApp from the email address or phone number used for the booking.',
      'The cancellation date is the date we receive your written request, or the date you submit it online.',
      'For online cancellations, the refund amount is shown to you before you confirm.',
      'If you have paid but the airline, hotel or supplier cannot confirm your booking, this is not a cancellation: the full amount you paid is refunded automatically.',
    ]],
    ['flights', 'Flight Cancellation', [
      'Airline cancellation charges follow the airline\'s fare rules, shown on the booking page before you pay.',
      ['What you get back', [
        'The amount the airline refunds, plus our full service charge.',
        'Less the online payment charge, which is not refunded.',
        'Less a fee of ₹118 per passenger, infants included (₹100 + 18% GST). On a free cancellation this is shown as a "Portal fee".',
      ]],
      ['Other cases', [
        'If you cancel only some passengers or some flights, the same rule applies to that part of the booking.',
        'An infant is cancelled together with the adult travelling with them.',
        'If the airline cancels the flight, you get back everything you paid, except any non-refundable fee shown at the time of booking.',
      ]],
    ]],
    ['hotels', 'Hotel Cancellation', [
      'Each hotel has its own cancellation policy, shown on the booking page before you pay.',
      'Every hotel cancellation has a fee of ₹59 per room per night (₹50 + 18% GST), e.g. 2 rooms for 3 nights = ₹354. The online payment charge is not refunded either.',
      'Cancelled within the free-cancellation period: you get back what you paid, less the online payment charge and this fee.',
      'Cancelled after the free-cancellation period: the hotel keeps its cancellation charge and you get back what the hotel refunds, less this fee. Our service charge is not refunded.',
      'Certain promotional, festive, peak-season, early-bird and non-refundable rates cannot be cancelled or refunded.',
    ]],
    ['cabs', 'Cab Cancellation', [
      'Cabs can be cancelled online from My Trips before the pickup time.',
      'You get back the same share of what you paid (less the online payment charge) as the cab operator refunds.',
      'Once the pickup time has passed, the cab can no longer be cancelled online; any refund then depends on the cab operator.',
    ]],
    ['insurance', 'Travel Insurance Cancellation', [
      'A travel insurance policy can be cancelled online up to one day before the cover starts.',
      'You get back the same share of what you paid (less the online payment charge) as the insurer refunds.',
      'Once the cover has started, the policy cannot be cancelled or refunded.',
    ]],
    ['packages', 'Holiday Packages & Group Tours', [
      'Holiday packages are booked through our team ("Get Quote"). Cancellation charges are counted from the departure date, as below:',
      ['html' => $packageTable],
      'Airlines, hotels, cruise operators, visa authorities and other suppliers may charge more; any such charges are also payable.',
      'For fixed departures and group tours, booking deposits are generally non-refundable, name changes may not be allowed, and charges may be higher because of supplier commitments.',
      'Special event, festival and holiday departures may have separate cancellation terms, shared at the time of booking.',
    ]],
    ['online-group-packages', 'Group Packages Booked & Paid Online', [
      'Packages are currently booked through our team, not paid on the website. If online booking is offered for a package, these terms apply and are shown before payment.',
      '<strong>Infants:</strong> children up to '.\App\Services\PackageBookingService::FREE_INFANT_MAX_AGE.' years travel free with a paying adult and do not take a separate seat.',
      '<strong>Booking amount:</strong> you may reserve seats by paying the booking amount per person, or pay the full price. GST and the online payment charge are included in each payment.',
      '<strong>Balance:</strong> due '.\App\Services\PackageBookingService::BALANCE_DUE_DAYS_BEFORE.' days before departure. If it is not paid by the departure date, the booking is cancelled automatically and the booking amount is not refundable.',
      '<strong>Online cancellation:</strong> possible until '.\App\Services\PackageBookingService::CANCEL_DAYS_BEFORE.' days before departure. Your seats stay booked until TYT Luxe confirms the cancellation. Within '.\App\Services\PackageBookingService::CANCEL_DAYS_BEFORE.' days of departure, cancellations are charged 100%.',
      '<strong>Refunds:</strong> TYT Luxe confirms the refund using the charges in section 6 and any supplier charges already paid, and pays it back to your original payment method.',
      '<strong>Seat availability:</strong> seats are held for '.\App\Services\PackageBookingService::SEAT_HOLD_MINUTES.' minutes while you pay. If they are no longer available when your payment completes, the full amount is refunded automatically.',
    ]],
    ['changes', 'Date Changes & Add-ons', [
      'Changes are subject to availability and supplier approval.',
      '<strong>Flight date changes</strong> from My Trips: you pay the airline\'s change charges and any fare difference, plus our service charge of ₹100 + 18% GST and the online payment charge. If the new flight costs less, the difference is refunded.',
      '<strong>Seats, meals or extra baggage</strong> added after booking are charged at the airline\'s price plus the online payment charge. If the airline cannot confirm an add-on, its amount is refunded.',
      'Name corrections, hotel changes and itinerary changes may carry supplier charges and fare differences.',
    ]],
    ['refund-processing', 'Refund Processing', [
      'Refunds are made to the original payment method.',
      'Where the refund depends on the airline, hotel or supplier, it is processed after we receive their refund, generally within 7–15 working days.',
      'Once a refund is sent, banks usually take 5–7 working days to show it in your account.',
      'You can follow the status of your cancellation and refund in My Trips.',
    ]],
    ['non-refundable', 'Non-Refundable Charges', [
      'The online payment charge.',
      'The ₹118 per passenger flight cancellation fee.',
      'Our service charge on hotels cancelled after the free-cancellation period.',
      'The hotel cancellation fee of ₹59 per room per night (₹50 + 18% GST), and the online payment charge on hotel bookings.',
      'Travel insurance after the cover has started.',
      'Visa fees, appointment, documentation, courier and embassy charges once the application process has started, whether the visa is approved or not.',
      'Foreign exchange charges and other third-party handling fees.',
    ]],
    ['no-show', 'No Show & Unused Services', [
      'Not arriving for a booked service without cancelling in advance is treated as a "No Show", and no refund is given except what the airline or supplier returns.',
      'No refund is given for unused hotel nights, missed flights, missed sightseeing or transfers, late arrival, early departure, or any service not used after the trip has started.',
    ]],
    ['by-tyt', 'Cancellation by TYT Luxe or a Supplier', [
      'A booking may be cancelled because of natural disasters, government restrictions, political unrest, pandemics, other force majeure events, or supplier operational issues.',
      'In such cases TYT Luxe will make reasonable efforts to offer an alternative arrangement, a travel credit where applicable, or a refund of the amount recoverable from suppliers.',
      'TYT Luxe is not liable for indirect losses such as loss of salary, business or other consequential expenses.',
    ]],
  ];
@endphp

@section('content')
@include('partials.legal-page', [
  'title' => 'Cancellation & Refund Policy',
  'updated' => '18 December 2026',
  'active' => 'cancellation',
  'headline' => 'This policy explains how cancellations, changes and refunds work for every booking made with '.$company['legal_name'].'.',
  'lead' => 'It forms part of our '.$termsLink.'. Where an airline, hotel or other supplier has its own rules, they are shown to you before you pay and apply together with this policy.',
  'sections' => $sections,
  'contactIntro' => 'For cancellation requests or refund questions, please contact:',
])
@endsection
