# Architecture

A standard Laravel application: pages are rendered on the server with Blade,
the admin panel is Filament, and the suppliers (TripJack, Razorpay) are reached
only through classes in `app/Services`.

## Where things live

| Folder | What is in it |
|---|---|
| `app/Http/Controllers` | One controller per area. They read the request, call a service, return a page or redirect. `FlightController`, `CabController`, `PackageBookingController`, `FlightAncillaryController` (seats/meals/baggage after booking), `FlightReissueController` (reschedule), `ProfileController`. `FrontendController` still holds hotels, payment, cancellation, invoices and the content pages (to be split up). |
| `app/Services` | Business logic. Pricing (`HotelPricingService`, `FlightPricingService`, `CabPricingService`, `PackagePricingService`), booking (`FlightBookingService`, `CabBookingService`, `PackageBookingService`, `Booking/BookingCancellationService`, `Booking/ManualRefundService`), payments (`Payment/RazorpayService`). |
| `app/Services/TripJack` | Everything that talks to TripJack: `TripJackClient` (hotels), `TripJackFlightClient`, `TripJackCabClient`, hotel search in batches (`TripJackListingSearch`), hotel data sync, and the error catalogues that turn TripJack errors into messages for guests. |
| `app/Support` | Small shared helpers: booking status labels, admin settings readers (`FlightSettings`, `HotelSettings`, `CabSettings`), `RefundPolicy`, `UatRecorder`. |
| `app/Models` | Database tables. `Booking` holds every kind of booking (`vertical` = hotel, flight, cab or package). |
| `app/Jobs` | Background work: polling TripJack for flight ticketing, amendments and add-ons; hotel/room syncs. |
| `app/Console/Commands` + `routes/console.php` | Artisan commands and the schedule (see [operations.md](operations.md)). |
| `app/Filament` | The admin panel: one folder per resource (Bookings, FlightBookings, CabBookings, Hotels, Packages, Offers, …) and settings pages. |
| `resources/views/pages` | One Blade file per page. `partials/` holds shared pieces (header, footer, search widgets, modals); `pdf/` the invoice, e-ticket and itinerary; `emails/` the booking emails. |
| `config/company.php` | Our phone, WhatsApp, email, GSTIN and address, shared with every view as `$company`. |
| `config/services.php` | TripJack, Razorpay and email settings, read from `.env`. |
| `tests/Feature` | Tests, one file per feature. TripJack and Razorpay are faked with `Http::fake()`. |

## Rules the code follows

1. **Prices are worked out in one place per product.** Every screen that shows or
   charges a price calls the product's `*PricingService::price()`. Never
   re-calculate a price in a controller or view.
2. **Only `app/Services/TripJack` calls TripJack.** Every call is logged to the
   `tripjack` log channel and, during certification, recorded by `UatRecorder`.
3. **Money is taken before the supplier booking is made.** A booking is created
   as `pending_payment`, Razorpay is paid, then TripJack is booked. If TripJack
   fails after payment, the guest is refunded in full.
4. **Settings the team changes live in the admin** (markups, fees, hotel lists),
   read through `app/Support/*Settings.php`, not hard-coded.
5. **Secrets come from `.env` through `config/`.** Code calls `config()`, never `env()`
   (the live site caches config, and `env()` then returns null).
6. **Guests see plain messages, the log keeps the detail.** Supplier errors are
   translated by the error catalogues; the raw response goes to the log.
