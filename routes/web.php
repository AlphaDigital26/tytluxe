<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\CabController;
use App\Http\Controllers\FlightAncillaryController;
use App\Http\Controllers\FlightController;
use App\Http\Controllers\FlightReissueController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\BookingDocumentController;
use App\Http\Controllers\HotelBookingController;
use App\Http\Controllers\HotelController;
use App\Http\Controllers\InsuranceController;
use App\Http\Controllers\PackageBookingController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\PageController;

Route::get('/', [PageController::class, 'index'])->name('home');
Route::get('/sitemap.xml', [\App\Http\Controllers\SitemapController::class, 'index'])->name('sitemap');
Route::get('/llms.txt', [\App\Http\Controllers\SitemapController::class, 'llms'])->name('llms');
Route::view('/about', 'pages.about')->name('about');
Route::view('/flights', 'pages.flights')->name('flights');
// Live TripJack-powered search results — separate from the static /flights
// page above (which is an "enquire, we'll call you back" lead-capture form,
// left untouched). Public/browsable like hotel search; throttled since it
// calls TripJack's real Search API on every load.
Route::get('/flights/search', [FlightController::class, 'search'])->name('flights.search')->middleware(['flight.enabled:booking', 'throttle:30,1']);
// Lazy per-flight-row Fare Rules lookup from the results page — see
// FlightController::fareRuleAjax()'s docblock for why this isn't
// pre-fetched for every result. Throttled more tightly since it's a
// per-click AJAX call, not a page load.
Route::get('/flights/fare-rule', [FlightController::class, 'fareRuleAjax'])->name('flights.fare-rule.ajax')->middleware(['flight.enabled:booking', 'throttle:60,1']);
// Date-strip "Fetch Fare" on the results page — each call is a full TripJack
// search, so it shares the search page's tighter limit.
Route::get('/flights/fare-calendar', [FlightController::class, 'fareCalendarAjax'])->name('flights.fare-calendar.ajax')->middleware(['flight.enabled:booking', 'throttle:30,1']);
// Cabs (TripJack Cabs API): search is public like flights; booking needs an
// account. Payment, confirmation and cancellation reuse the shared
// /booking/{reference}/* routes (BookingController hands cab bookings to CabController).
Route::get('/cabs', [CabController::class, 'index'])->name('cabs');
Route::get('/cabs/places', [CabController::class, 'places'])->name('cabs.places')->middleware(['cab.enabled', 'throttle:60,1']);
Route::get('/cabs/search', [CabController::class, 'search'])->name('cabs.search')->middleware(['cab.enabled', 'throttle:20,1']);
// Travel insurance (TripJack TripSafe API): search is public; buying needs
// an account. Payment, confirmation and cancellation reuse the shared
// /booking/{reference}/* routes (BookingController hands them to InsuranceController).
Route::get('/travel-insurance', [InsuranceController::class, 'index'])->name('insurance');
Route::get('/travel-insurance/search', [InsuranceController::class, 'search'])->name('insurance.search')->middleware(['insurance.enabled', 'throttle:20,1']);
Route::get('/hotels', [HotelController::class, 'hotels'])->name('hotels');
Route::get('/hotels/search-suggestions', [HotelController::class, 'hotelSearchSuggestions'])->name('hotels.search-suggestions')->middleware('throttle:60,1');
Route::post('/hotels/destination-request', [HotelController::class, 'requestDestination'])->name('hotels.destination-request')->middleware('throttle:5,1');
Route::get('/wishlist', [HotelController::class, 'wishlist'])->name('wishlist');
Route::post('/wishlist/lookup', [HotelController::class, 'wishlistLookup'])->name('wishlist.lookup')->middleware('throttle:30,1');
Route::redirect('/hotels/wishlist', '/wishlist');
Route::get('/hotels/{slug}', [HotelController::class, 'hotelDetails'])->name('hotel.details');
// Asked by the hotel page when some rooms have no photo yet (reads TripJack at most once a day per hotel).
Route::get('/hotels/{slug}/room-photos', [HotelController::class, 'roomPhotos'])->name('hotel.room-photos')->middleware('throttle:20,1');
// The hotel page's live rooms and prices, fetched right after the page opens.
Route::get('/hotels/{slug}/rooms', [HotelController::class, 'hotelRooms'])->name('hotel.rooms')->middleware('throttle:30,1');

// Browsing (search, hotel details, live pricing) stays public — only actually
// committing to a booking requires an account, same as every mainstream OTA.
// Throttled per-user: review/book call TripJack's real (rate-limited, costly)
// APIs, so nothing should be able to hammer them just by refreshing/resubmitting.
// E-ticket link sent in the WhatsApp message (WhatsApp fetches it, no login):
// only a signed, expiring URL works — see OnbbitsWhatsApp::eTicketLink().
Route::get('/w/e-ticket/{reference}', [BookingDocumentController::class, 'whatsAppETicket'])->name('whatsapp.eticket')->middleware(['signed', 'throttle:30,1']);
Route::get('/w/invoice/{reference}', [BookingDocumentController::class, 'whatsAppInvoice'])->name('whatsapp.invoice')->middleware(['signed', 'throttle:30,1']);

Route::middleware('auth')->group(function () {
    Route::post('/hotels/{slug}/review', [HotelBookingController::class, 'reviewRoom'])->name('hotel.review')->middleware(['hotel.enabled', 'throttle:10,1']);
    Route::get('/hotels/{slug}/review', [HotelBookingController::class, 'showReview'])->name('hotel.review.show')->middleware('hotel.enabled');
    Route::post('/hotels/{slug}/book', [HotelBookingController::class, 'submitBooking'])->name('hotel.book')->middleware(['hotel.enabled', 'throttle:10,1']);
    Route::get('/booking/{reference}/pay', [BookingController::class, 'showPayment'])->name('hotel.payment.show');
    Route::post('/booking/{reference}/promo', [BookingController::class, 'applyPromo'])->name('booking.promo')->middleware('throttle:10,1');
    Route::post('/payment/razorpay/callback', [BookingController::class, 'razorpayCallback'])->name('payment.razorpay.callback')->middleware('throttle:15,1');
    Route::get('/booking/{reference}', [BookingController::class, 'bookingConfirmation'])->name('hotel.booking.confirmation');
    Route::get('/booking/{reference}/cancel', [BookingController::class, 'showCancellation'])->name('hotel.booking.cancel.show');
    Route::post('/booking/{reference}/cancel', [BookingController::class, 'submitCancellation'])->name('hotel.booking.cancel')->middleware('throttle:5,1');
    Route::get('/booking/{reference}/invoice', [BookingDocumentController::class, 'downloadInvoice'])->name('hotel.booking.invoice')->middleware('throttle:20,1');
    Route::get('/booking/{reference}/e-ticket', [BookingDocumentController::class, 'downloadETicket'])->name('flight.booking.eticket')->middleware('throttle:20,1');

    // Flights: search→review→book only — payment/confirmation/cancellation
    // reuse the /booking/{reference}/* routes above (BookingController
    // branches by $booking->vertical — see FlightBookingService).
    Route::post('/flights/review', [FlightController::class, 'review'])->name('flights.review')->middleware(['flight.enabled:booking', 'throttle:10,1']);
    Route::get('/flights/review', [FlightController::class, 'showReview'])->name('flights.review.show')->middleware('flight.enabled:booking');
    Route::get('/flights/review/passengers', [FlightController::class, 'showPassengers'])->name('flights.passengers.show')->middleware(['flight.enabled:booking', 'throttle:20,1']);
    Route::get('/flights/review/confirm', [FlightController::class, 'showConfirm'])->name('flights.confirm.show')->middleware(['flight.enabled:booking', 'throttle:20,1']);
    Route::post('/flights/review/promo', [FlightController::class, 'applyReviewPromo'])->name('flights.review.promo')->middleware(['flight.enabled:booking', 'throttle:15,1']);
    Route::post('/hotels/{slug}/review/promo', [HotelBookingController::class, 'applyReviewPromo'])->name('hotel.review.promo')->middleware(['hotel.enabled', 'throttle:15,1']);
    Route::post('/flights/book',[FlightController::class, 'submitBooking'])->name('flights.book')->middleware(['flight.enabled:booking', 'throttle:10,1']);

    // Post-booking Seat/Meal/Baggage add-ons (TripJack's Ancillaries (SSR)
    // API) — payment reuses the shared /payment/razorpay/callback route
    // above via Payment.purpose='flight_ssr'; see FlightAncillaryService.
    Route::get('/booking/{reference}/flight/extras', [FlightAncillaryController::class, 'show'])->name('flights.extras.show')->middleware(['flight.enabled:extras', 'throttle:20,1']);
    Route::post('/booking/{reference}/flight/extras', [FlightAncillaryController::class, 'submit'])->name('flights.extras.submit')->middleware(['flight.enabled:extras', 'throttle:10,1']);

    Route::get('/cabs/review', [CabController::class, 'review'])->name('cabs.review')->middleware(['cab.enabled', 'throttle:20,1']);
    Route::post('/cabs/book', [CabController::class, 'book'])->name('cabs.book')->middleware(['cab.enabled', 'throttle:10,1']);

    Route::get('/travel-insurance/review', [InsuranceController::class, 'review'])->name('insurance.review')->middleware(['insurance.enabled', 'throttle:20,1']);
    Route::post('/travel-insurance/book', [InsuranceController::class, 'book'])->name('insurance.book')->middleware(['insurance.enabled', 'throttle:10,1']);
    Route::get('/booking/{reference}/insurance/certificate/{traveller}', [InsuranceController::class, 'certificate'])->name('insurance.certificate')->whereNumber('traveller')->middleware('throttle:20,1');

    Route::post('/booking/{reference}/flight/cancel-quote', [FlightController::class, 'cancellationQuote'])->name('flights.cancel.quote')->middleware('throttle:30,1');

    // Auto Reissue (reschedule to a new date) — payment reuses the shared
    // callback via Payment.purpose='flight_reissue'; see FlightReissueService.
    Route::get('/booking/{reference}/flight/fare-rules', [FlightController::class, 'showFareRules'])->name('flights.fare-rules.show')->middleware('throttle:20,1');
    Route::get('/booking/{reference}/flight/reissue', [FlightReissueController::class, 'show'])->name('flights.reissue.show')->middleware(['flight.enabled:reschedule', 'throttle:20,1']);
    Route::post('/booking/{reference}/flight/reissue/search', [FlightReissueController::class, 'search'])->name('flights.reissue.search')->middleware(['flight.enabled:reschedule', 'throttle:10,1']);
    Route::post('/booking/{reference}/flight/reissue/review', [FlightReissueController::class, 'review'])->name('flights.reissue.review')->middleware(['flight.enabled:reschedule', 'throttle:10,1']);
});

// Razorpay's server calls this directly — no user session exists here, so it
// can't sit behind 'auth'. Protected instead by its own HMAC signature check
// (RazorpayService::verifyWebhookSignature), same security model as an API key.
// Throttled by IP as a defense-in-depth cap against a flood of forged/replayed
// webhook requests — the signature check is the real gate, this just limits noise.
Route::post('/payment/razorpay/webhook', [BookingController::class, 'razorpayWebhook'])->name('payment.razorpay.webhook')->middleware('throttle:30,1');
Route::get('/cruises', [PageController::class, 'cruises'])->name('cruises');
Route::get('/packages', [PackageController::class, 'packages'])->name('packages');
Route::get('/packages/{slug}', [PackageController::class, 'packageDetails'])->name('package.details');
Route::get('/offers', [PageController::class, 'offers'])->name('offers');
// Public contact/enquiry form — no auth required, so it's the easiest target
// in this file for a spam bot to hammer.
Route::post('/enquiries', [PageController::class, 'storeEnquiry'])->name('enquiries.store')->middleware('throttle:10,1');
Route::view('/contact', 'pages.contact')->name('contact');

Route::view('/terms-and-conditions', 'pages.terms')->name('terms');
Route::view('/privacy-policy', 'pages.privacy')->name('privacy');
Route::view('/cancellation-policy', 'pages.cancellation')->name('cancellation');
Route::get('/blog', [PageController::class, 'blog'])->name('blog');
Route::get('/blog/{slug}', [PageController::class, 'blogDetails'])->name('blog.details');
Route::view('/faqs', 'pages.faqs')->name('faqs');
Route::view('/help-center', 'pages.help')->name('help');
Route::middleware('auth')->group(function () {
    Route::get('/history', [ProfileController::class, 'history'])->name('history');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update')->middleware('throttle:10,1');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy')->middleware('throttle:5,1');
    // A new email takes effect only after the 6-digit code sent to it is entered.
    Route::get('/profile/email/verify', [ProfileController::class, 'showEmailVerify'])->name('profile.email.verify');
    Route::post('/profile/email/verify', [ProfileController::class, 'verifyEmailChange'])->name('profile.email.verify.submit')->middleware('throttle:10,1');
    Route::post('/profile/email/resend', [ProfileController::class, 'resendEmailChange'])->name('profile.email.resend')->middleware('throttle:3,1');
    Route::post('/profile/email/cancel', [ProfileController::class, 'cancelEmailChange'])->name('profile.email.cancel');
    Route::get('/profile/export-data', [ProfileController::class, 'exportData'])->name('profile.export-data')->middleware('throttle:5,1');

    Route::post('/profile/traveller', [ProfileController::class, 'storeTraveller'])->name('profile.traveller.store')->middleware('throttle:20,1');
    Route::patch('/profile/traveller/{traveller}', [ProfileController::class, 'updateTraveller'])->name('profile.traveller.update')->middleware('throttle:20,1');
    Route::delete('/profile/traveller/{traveller}', [ProfileController::class, 'deleteTraveller'])->name('profile.traveller.destroy')->middleware('throttle:20,1');
    Route::post('/profile/logout-other-devices', [ProfileController::class, 'logoutOtherDevices'])->name('profile.logout-other-devices')->middleware('throttle:5,1');

    // Real accounts can still spam reviews; keep it well below anything a
    // genuine user would ever hit.
    Route::post('/packages/{slug}/reviews', [PackageController::class, 'storeReview'])->name('package.reviews.store')->middleware('throttle:5,1');

    // Group package booking — payment, confirmation and cancellation reuse
    // the shared /booking/{reference}/* routes (see PackageBookingController).
    Route::get('/packages/{slug}/book', [PackageBookingController::class, 'checkout'])->name('package.checkout')->middleware(['package.online', 'throttle:30,1']);
    Route::post('/packages/{slug}/book', [PackageBookingController::class, 'book'])->name('package.book')->middleware(['package.online', 'throttle:10,1']);
    Route::get('/booking/{reference}/package/balance', [PackageBookingController::class, 'balance'])->name('package.balance')->middleware(['package.online', 'throttle:20,1']);

    // Authenticated users download directly — no lead capture needed
    Route::get('/packages/{slug}/download-itinerary', [PackageController::class, 'downloadItinerary'])->name('package.download')->middleware('throttle:20,1');
});

// Guest itinerary download — collects lead, then streams PDF (rate-limited to 5/min per IP)
Route::post('/packages/{slug}/download-itinerary-guest', [PackageController::class, 'guestDownloadItinerary'])
    ->name('package.download.guest')
    ->middleware('throttle:5,1');

require __DIR__.'/auth.php';
