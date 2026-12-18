@extends('layouts.frontend')

@section('meta_title', 'Cancellation Policy | TYT Luxe Travel')
@section('meta_description', 'Understand TYT Luxe\'s cancellation and refund policy for hotel bookings, cruise packages and travel itineraries. Clear, transparent guidelines for Indian travellers.')

@push('styles')
@pageStyle('pages/cancellation')
@endpush

@section('content')
<div class="page-header">
  <div class="page-subtitle">TYT Luxe</div>
  <h1 class="page-title">Cancellation & Refund Policy</h1>
</div>

<div class="content-section">
  <p><strong>Effective Date:</strong> December 2026</p>
  
  <p>Welcome to TYT Luxe. We understand that travel plans may change unexpectedly. This Cancellation & Refund Policy explains the terms applicable to cancellations, amendments, and refunds for bookings made through TYTLuxe.in.</p>
  <p>By confirming a booking with TYT Luxe, you agree to the following terms.</p>

  <h2>1. Booking Confirmation</h2>
  <p>A booking is considered confirmed only after:</p>
  <ul>
    <li>Your payment is successful (flights, hotels, cabs and travel insurance are paid in full online), or, for holiday packages, the advance agreed with our team has been received.</li>
    <li>You receive a booking confirmation from TYT Luxe via email or WhatsApp.</li>
    <li>All required documents have been submitted.</li>
  </ul>
  <p>If you have paid but the airline, hotel or supplier cannot confirm your booking, it is not a cancellation: the full amount you paid is refunded automatically.</p>

  <h2>2. Cancellation by the Customer</h2>
  <p>Cancellation requests must be made in writing via email or WhatsApp from the registered contact details used during booking, or online from the booking page in your TYT Luxe account (My Trips) where the "Cancel Booking" option is shown.</p>
  <p>The cancellation date shall be considered the date on which TYT Luxe receives the written cancellation request, or the date it is submitted online.</p>
  <p>Flights, hotels, cabs and travel insurance follow sections 3 and 4 below; the refund amount is shown to you before you confirm an online cancellation.</p>
  <p>Holiday packages and tours have the following cancellation charges:</p>

  <table class="policy-table">
    <thead>
      <tr>
        <th>Cancellation Before Departure</th>
        <th>Cancellation Charges</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td>More than 30 days</td>
        <td>10% of total booking amount or actual supplier charges (whichever is higher)</td>
      </tr>
      <tr>
        <td>21–30 days</td>
        <td>25% of total booking amount</td>
      </tr>
      <tr>
        <td>15–20 days</td>
        <td>50% of total booking amount</td>
      </tr>
      <tr>
        <td>8–14 days</td>
        <td>75% of total booking amount</td>
      </tr>
      <tr>
        <td>0–7 days / No Show</td>
        <td>100% of total booking amount</td>
      </tr>
    </tbody>
  </table>
  
  <p>Please note that airlines, hotels, cruise operators, visa authorities, and other suppliers may impose additional cancellation charges, which will also be payable by the customer.</p>

  <h2>3. Flight Ticket Cancellation</h2>
  <ul>
    <li>Airline cancellation charges follow the airline's fare rules, shown on the booking page before you pay.</li>
    <li>When you cancel, you get back what the airline refunds plus our full service charge, minus:
      <ul>
        <li>the online payment charge, and</li>
        <li>a fee of ₹118 per passenger, infants included (₹100 + 18% GST). On a free cancellation this is shown as a "Portal fee".</li>
      </ul>
    </li>
    <li>If you cancel only some passengers or some flights, the same rule applies to that part of the booking.</li>
    <li>If the airline cancels the flight, you get back everything you paid except any non-refundable fee shown at the time of booking.</li>  </ul>

  <h2>4. Hotel Cancellation</h2>
  <ul>
    <li>Each hotel has its own cancellation policy, shown on the booking page before you pay.</li>
    <li>Cancelled within the free-cancellation period: you get back the full amount you paid.</li>
    <li>Cancelled after the free-cancellation period: the hotel keeps its cancellation charge and you get back what the hotel refunds; our service charge is not refunded.</li>
    <li>Certain promotional, festive, peak season, early bird, and non-refundable rates cannot be cancelled or refunded.</li>
  </ul>

  <h3>Cabs and travel insurance</h3>
  <ul>
    <li><strong>Cabs</strong> can be cancelled online from My Trips before the pickup time.</li>
    <li><strong>Travel insurance</strong> can be cancelled online up to one day before the cover starts.</li>
    <li>For both, you get back the same share of what you paid (less the online payment charge) as the supplier refunds. The refund is shown before you confirm.</li>
  </ul>

  <h2>5. Visa Charges</h2>
  <p>Visa fees, appointment charges, documentation charges, insurance charges, courier charges, and embassy fees are strictly non-refundable once the application process has started, irrespective of visa approval or rejection.</p>

  <h2>6. Cruise Bookings</h2>
  <ul>
    <li>Cruise bookings are governed by the cancellation policy of the respective cruise operator.</li>
    <li>Additional penalties may apply depending upon the sailing date and cabin category.</li>
  </ul>

  <h2>7. Group Tours</h2>
  <p>For fixed departures and group tours:</p>
  <ul>
    <li>Booking deposits are generally non-refundable.</li>
    <li>Name changes may not be permitted.</li>
    <li>Cancellation charges may be higher due to supplier commitments.</li>
  </ul>
  <p>Special event departures, festivals, and holiday packages may have separate cancellation terms communicated at the time of booking.</p>

  <h3 id="online-group-packages">Group packages booked and paid online</h3>
  <p>Packages are currently booked through our team ("Get Quote"), not paid on the website. If online booking is offered for a package, these terms apply and are shown to you before payment:</p>
  <ul>
    <li><strong>Infants:</strong> children up to {{ \App\Services\PackageBookingService::FREE_INFANT_MAX_AGE }} years travel free with a paying adult and do not take a separate seat. Travellers older than {{ \App\Services\PackageBookingService::FREE_INFANT_MAX_AGE }} pay the per-person price.</li>
    <li><strong>Booking amount:</strong> you may reserve your seats by paying the booking amount per person shown on the package page, or pay the full price at the time of booking. GST and the online payment charge are included in each payment.</li>
    <li><strong>Balance due date:</strong> the balance must be paid {{ \App\Services\PackageBookingService::BALANCE_DUE_DAYS_BEFORE }} days before the departure date. You can pay it at any time from your booking page; we also send reminder emails.</li>
    <li><strong>Unpaid balance:</strong> if the balance has not been paid by the departure date, the booking is cancelled automatically and the booking amount is not refundable.</li>
    <li><strong>Online cancellation:</strong> you can request a cancellation online until {{ \App\Services\PackageBookingService::CANCEL_DAYS_BEFORE }} days before departure. Your seats remain booked until TYT Luxe confirms the cancellation.</li>
    <li><strong>Refunds:</strong> TYT Luxe confirms the refund amount based on the cancellation charges in section 2 and any charges already paid to suppliers, and pays it back to your original payment method. Within {{ \App\Services\PackageBookingService::CANCEL_DAYS_BEFORE }} days of departure, cancellations are charged 100% and cannot be requested online.</li>
    <li><strong>Seat availability:</strong> seats are held for 30 minutes while you pay. If seats on your date are no longer available when your payment completes, the full amount is refunded automatically.</li>
  </ul>

  <h2>8. Amendment / Rescheduling</h2>
  <p>Any request for:</p>
  <ul>
    <li>Date changes</li>
    <li>Destination changes</li>
    <li>Hotel changes</li>
    <li>Passenger name corrections</li>
    <li>Itinerary modifications</li>
  </ul>
  <p>shall be subject to availability and supplier approval.</p>
  <p>Additional charges and fare differences may apply.</p>
  <p><strong>Flight date changes</strong> made from My Trips: you pay the airline's change charges and any fare difference, plus our service charge of ₹100 + 18% GST and the online payment charge. If the new flight costs less, the difference is refunded to you.</p>
  <p><strong>Seats, meals or extra baggage</strong> added after booking are charged at the airline's price plus the online payment charge. If the airline cannot confirm an add-on, its amount is refunded.</p>

  <h2>9. Refund Processing</h2>
  <p>Where a refund is applicable:</p>
  <ul>
    <li>Refunds will be processed only after TYT Luxe receives the refund from the respective supplier.</li>
    <li>Refunds are generally processed within 7–15 working days after receiving the supplier refund.</li>
    <li>Refunds will be made through the original mode of payment wherever possible.</li>
    <li>Once sent, banks usually take 5–7 working days to show the refund in your account.</li>
  </ul>
  <p>Processing time by banks or payment gateways may vary.</p>

  <h2>10. Non-Refundable Services</h2>
  <p>The following are generally non-refundable unless specifically stated otherwise:</p>
  <ul>
    <li>Visa fees</li>
    <li>Travel insurance after the cover has started</li>
    <li>The online payment charge</li>
    <li>The ₹118 per passenger flight cancellation fee</li>
    <li>Our service charge on hotels cancelled after the free-cancellation period</li>
    <li>Foreign exchange charges</li>
    <li>Any third-party handling fees</li>
  </ul>

  <h2>11. Cancellation by TYT Luxe</h2>
  <p>In rare circumstances, TYT Luxe may cancel a booking due to:</p>
  <ul>
    <li>Natural disasters</li>
    <li>Government restrictions</li>
    <li>Political unrest</li>
    <li>Pandemic-related restrictions</li>
    <li>Force majeure events</li>
    <li>Supplier operational issues</li>
  </ul>
  <p>In such cases, TYT Luxe will make reasonable efforts to offer:</p>
  <ul>
    <li>An alternative travel arrangement,</li>
    <li>A travel credit (where applicable), or</li>
    <li>A refund limited to the amount recoverable from suppliers.</li>
  </ul>
  <p>TYT Luxe shall not be liable for indirect losses such as loss of salary, business, or consequential expenses.</p>

  <h2>12. Force Majeure</h2>
  <p>TYT Luxe shall not be held responsible for cancellations, delays, losses, or additional expenses arising due to circumstances beyond its reasonable control, including but not limited to:</p>
  <ul>
    <li>Natural calamities</li>
    <li>Floods</li>
    <li>Earthquakes</li>
    <li>Landslides</li>
    <li>War</li>
    <li>Civil disturbances</li>
    <li>Government regulations</li>
    <li>Airline operational issues</li>
    <li>Epidemics or pandemics</li>
    <li>Weather conditions</li>
  </ul>

  <h2>13. No Show</h2>
  <p>Failure to arrive for any booked service without prior written cancellation shall be treated as a "No Show."</p>
  <p>No refund shall be provided in such cases.</p>

  <h2>14. Refund Exceptions</h2>
  <p>Refunds shall not be applicable for:</p>
  <ul>
    <li>Unused hotel nights</li>
    <li>Missed flights</li>
    <li>Missed sightseeing</li>
    <li>Voluntary early departure</li>
    <li>Late arrivals</li>
    <li>Unused transfers</li>
    <li>Services not utilized after commencement of the trip</li>
  </ul>

  <h2>15. Contact Us</h2>
  <p>For cancellation requests or refund-related queries, please contact:</p>
  <p>
    <strong>TYT Luxe</strong><br>
    Website: www.tytluxe.in<br>
    Email: {{ $company['email'] }}<br>
    WhatsApp/Phone: {{ $company['phone'] }}
  </p>

  <p>TYT Luxe reserves the right to amend this Cancellation & Refund Policy at any time without prior notice. The latest version published on TYTLuxe.in shall supersede all previous versions.</p>
</div>
@endsection
