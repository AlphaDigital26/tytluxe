<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Package checkout, booking and balance payment only exist while online
 * package booking is switched on (PACKAGE_ONLINE_BOOKING). Packages are
 * booked offline from enquiries, so these routes are closed outright
 * instead of relying on each page's own check.
 */
class EnsurePackageOnlineBookingEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('company.package_online_booking')) {
            $message = 'Packages are booked through our travel experts. Please send an enquiry and we will contact you.';
            if ($reference = $request->route('reference')) {
                return redirect()->route('hotel.booking.confirmation', $reference)
                    ->with('booking_error', 'Online payment for packages is closed. Please contact our team to pay the balance.');
            }
            $slug = $request->route('slug');

            return $slug
                ? redirect()->route('package.details', $slug)->with('error', $message)
                : redirect()->route('packages')->with('error', $message);
        }

        return $next($request);
    }
}
