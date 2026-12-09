# Pricing and refunds

The amounts (markup, fees) are set by the founder and some can be changed in the
admin. The **code is the source of truth**: each class below explains its
formula at the top of the file.

## Customer price

The supplier's price (TripJack's total, which already includes the hotel's or
airline's own taxes) plus, in this order:

1. **Our markup**
   - Hotels: a percentage, set in Admin → Hotels → Hotel Settings.
   - Flights: a fixed ₹ amount per passenger per flight, domestic and
     international set separately, infants their own amount (Admin → Flights →
     Flight Settings).
2. **GST on the markup only.**
3. **Razorpay's charge**, recovered by dividing (`amount / (1 − rate)`), not
   by multiplying, so we still net the full markup after Razorpay's cut.
No separate management fee on hotels or flights (founder, 2026-12-09): the
markup covers it. Bookings made before then keep the fee they were charged.

| Product | Formula lives in |
|---|---|
| Hotels | `app/Services/HotelPricingService.php` |
| Flights | `app/Services/FlightPricingService.php` |
| Cabs | `app/Services/CabPricingService.php` |
| Packages | `app/Services/PackagePricingService.php` |

Add-ons bought after booking (seats, meals, baggage) and reschedules are charged
at TripJack's price plus Razorpay's charge (and our reschedule fee); see
`FlightPricingService::withGatewayFee()` and `reschedule()`.

## Refunds

From `app/Support/RefundPolicy.php`:

- **Cancellation with a penalty**: the guest gets exactly what TripJack refunds
  us. Our markup is not refunded.
- **Free cancellation** (TripJack refunds its whole price): everything paid,
  (older bookings: minus the management fee they were charged; its GST is
  refunded).
- **Booking failed after payment** (supplier couldn't confirm): full refund.

Refunds go back through Razorpay to the original payment method.

## Invoices

`resources/views/pdf/invoice.blade.php`. Flight invoices list each passenger with
TripJack's fare as Base Fare and our charges as Other Taxes
(`Booking::flightFareRows()`), then the net amount paid.
