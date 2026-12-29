<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Razorpay's server-to-server webhook has no CSRF token — it's
        // authenticated instead via its own HMAC signature header,
        // verified in RazorpayService::verifyWebhookSignature().
        $middleware->validateCsrfTokens(except: [
            'payment/razorpay/webhook',
        ]);

        // Livewire's update endpoint (used by the admin panel's forms) runs
        // under the 'web' group rather than the Filament panel's own
        // middleware, so the execution-time bump has to be registered here
        // to cover admin form saves that process several uploads/repeaters
        // in one request.
        // On/off switches from the admin's Flight Settings / Hotel Settings pages.
        $middleware->alias([
            // One counter per route instead of one shared by every route.
            'throttle' => \App\Http\Middleware\ThrottlePerRoute::class,
            'flight.enabled' => \App\Http\Middleware\EnsureFlightFeatureEnabled::class,
            'hotel.enabled' => \App\Http\Middleware\EnsureHotelBookingEnabled::class,
            'cab.enabled' => \App\Http\Middleware\EnsureCabBookingEnabled::class,
            'insurance.enabled' => \App\Http\Middleware\EnsureInsuranceBookingEnabled::class,
            'package.online' => \App\Http\Middleware\EnsurePackageOnlineBookingEnabled::class,
        ]);

        // Before routing, so /index.php/... is redirected even where it would not match a route.
        $middleware->prepend(\App\Http\Middleware\RedirectToCleanPath::class);

        $middleware->web(prepend: [
            \App\Http\Middleware\RedirectWwwToMainDomain::class,
        ]);

        $middleware->web(append: [
            \App\Http\Middleware\IncreaseAdminExecutionLimits::class,
            \App\Http\Middleware\SecurityHeaders::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Razorpay refused the payment order (e.g. over its amount limit):
        // back to the previous page with the reason, not an error page.
        // Already logged as a warning by RazorpayService; not an app error.
        $exceptions->dontReport(\App\Services\Payment\PaymentOrderException::class);
        $exceptions->render(function (\App\Services\Payment\PaymentOrderException $e, \Illuminate\Http\Request $request) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $e->getMessage()], 422)
                : back()->withInput()->with('booking_error', $e->getMessage());
        });

        // "419 Page Expired": the form came from a page whose security code
        // no longer matches the visitor's session (page left open for hours,
        // or they logged in or out in another tab). Instead of the bare error
        // page, reload the page they were on (a fresh load carries a fresh
        // code) and ask them to click again. Only pages on this site, so a
        // forged Referer can't send anyone elsewhere. Admin (Livewire) and
        // JSON requests keep their own handling.
        // (Laravel turns the token error into an HTTP 419 before this runs.)
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, \Illuminate\Http\Request $request) {
            if ($e->getStatusCode() !== 419 || $request->expectsJson() || $request->hasHeader('X-Livewire')) {
                return null;
            }

            $home = url('/');
            $referer = (string) $request->headers->get('referer', '');
            $target = $referer !== '' && ($referer === $home || str_starts_with($referer, $home.'/')) ? $referer : $home;

            return redirect()->to($target)
                ->withInput($request->except(['_token', 'password', 'password_confirmation', 'current_password']))
                ->with('page_refreshed', 'This page had been open for a while, so we\'ve refreshed it for you. Please click your choice again.');
        });
    })->create();
