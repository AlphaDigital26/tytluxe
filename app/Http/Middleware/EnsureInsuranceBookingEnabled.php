<?php

namespace App\Http\Middleware;

use App\Support\InsuranceSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Honours "Guests can buy travel insurance online" on the admin's Insurance
 * Settings page. Guards searching and starting a new booking; existing
 * bookings (payment page, confirmation, cancellation) keep working.
 */
class EnsureInsuranceBookingEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(InsuranceSettings::pageVisible(), 404);

        if (InsuranceSettings::bookingEnabled()) {
            return $next($request);
        }

        return redirect()->route('insurance')->with('booking_error', InsuranceSettings::disabledMessage());
    }
}
