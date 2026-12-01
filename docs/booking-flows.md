# Booking flows

Every booking is one row in `bookings`, with `vertical` saying what it is. The
reference (`TYT…`) is ours; TripJack's IDs are kept in the `tripjack_*` columns.

## Hotels (TripJack)

1. **Search**: hotels in our database for the city are priced by TripJack in
   batches of up to 100 (`TripJackListingSearch`).
2. **Hotel page**: TripJack's room options and prices. A price is held for about
   15 minutes, never shown to guests: when it has run out, picking a room, paying
   from the review page, or the payment page finds the same room (same rooms,
   meal plan, refundability) at its latest price (`HotelBookingService::findSameRate`
   / `repriceBooking`). Same price: they carry on. New price: shown before paying.
   Room gone: choose again.
3. **Review**: TripJack confirms the price and cancellation policy and returns a
   `bookingId`. The guest enters every guest's name, plus PAN where TripJack
   requires it (always for Indian guests booking abroad).
4. **Payment**: Razorpay. The booking is `pending_payment` until paid.
5. **Book**: after payment, sent to TripJack. Status is refreshed until it is
   confirmed (`tripjack:refresh-hotel-bookings`).
6. **Cancel**: from the guest's booking page. The refund follows
   [pricing-and-refunds.md](pricing-and-refunds.md).

Code: `HotelController` (search, hotel page), `HotelBookingController` (review,
book), `BookingController` (payment and cancel pages), `HotelBookingService` (PAN rules, creating the booking and its Razorpay order, booking with TripJack after payment, status refresh, finishing a cancellation), TripJack calls in `TripJackClient`,
price in `HotelPricingService`.

## Flights (TripJack)

1. **Search** → **Review** (`FlightController`): TripJack fixes the fare and
   returns a `bookingId`. Seats, meals and baggage can be picked here.
2. **Passenger details**: names, documents for international trips, optional
   company GST. The fare is re-checked with TripJack just before payment.
   TripJack holds a reviewed fare for about 15 minutes. Guests never see a
   timer: when the hold runs out, the next step (or the payment page)
   quietly gets the same flight's latest fare (`FlightBookingService::refreshFare`
   / `repriceBooking`). Same price: they carry on unnoticed. New price: a
   "Price updated" popup, with everything they typed kept. Flight gone: back
   to the results.
3. **Payment** → **Book**: after payment, TripJack is booked and polled until the
   airline issues the PNR and tickets (`PollFlightBookingStatusJob`).
4. **After booking**: add seats/meals/baggage (`FlightAncillaryService`),
   reschedule (`FlightReissueService`), cancel (amendments, polled by
   `PollFlightAmendmentJob`). Each extra charge is its own Razorpay payment.
5. **Documents**: e-ticket once ticketed; invoice with each passenger's fare.

Code: `FlightController` (pages and form checks), `FlightBookingService` (add-on pricing and traveller list, creating the booking and its Razorpay order, booking after payment, status), `FlightRules` (passenger and search rules), `TripJackFlightClient`, price in `FlightPricingService`.

## Cabs (TripJack)

Search → choose a cab → traveller details → payment → book with TripJack →
track the driver. Code: `CabController`, `CabBookingService`, `TripJackCabClient`,
price in `CabPricingService`.

## Packages and cruises (our own)

Packages are our own product, not TripJack's. The guest pays a booking amount
online; the balance is due before departure (`packages:balance-check` reminds
and cancels unpaid ones). Code: `PackageBookingController`,
`PackageBookingService`, price in `PackagePricingService`. Cruises are an
enquiry page.

## Payments (all products)

`RazorpayService` creates the order. The guest's browser returns to
`razorpayCallback`, and Razorpay also calls `razorpayWebhook` directly, so a
booking still completes if the guest closes the tab. Both check the payment
signature, then `PaymentConfirmationService` hands the payment to the
product's booking service (hotel, flight, cab, package, flight add-ons or
reschedule). Each is safe to run twice for the same payment.
