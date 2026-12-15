<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(\App\Support\FlightSettings::class);
        $this->app->scoped(\App\Support\HotelSettings::class);
        $this->app->scoped(\App\Support\CabSettings::class);
        $this->app->scoped(\App\Support\InsuranceSettings::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Guest signed in or registered (not admins): show the offers pop-up
        // on the next page they see (partials/offers-popup).
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, function ($event) {
            if ($event->guard === 'web') {
                session()->put('offers_popup_pending', true);
            }
        });

        // Our phone, email, GSTIN and address for every page, email and PDF.
        \Illuminate\Support\Facades\View::share('company', config('company'));

        // A page's own CSS/JS file in public/assets/{css,js}, with the file's
        // modified time as ?v= so browsers fetch it again after a change:
        //   @pageStyle('pages/hotel-details')  → assets/css/pages/hotel-details.css
        //   @pageScript('pages/hotel-details') → assets/js/pages/hotel-details.js
        \Illuminate\Support\Facades\Blade::directive('pageStyle', fn (string $path) => "<?php echo '<link rel=\"stylesheet\" href=\"'.asset('assets/css/'.{$path}.'.css').'?v='.@filemtime(public_path('assets/css/'.{$path}.'.css')).'\">'; ?>");
        \Illuminate\Support\Facades\Blade::directive('pageScript', fn (string $path) => "<?php echo '<script src=\"'.asset('assets/js/'.{$path}.'.js').'?v='.@filemtime(public_path('assets/js/'.{$path}.'.js')).'\"></script>'; ?>");

        // The live site never shows debug error pages (they reveal code and
        // settings), even if APP_DEBUG=true is left in its .env by mistake.
        if ($this->app->isProduction() && config('app.debug')) {
            config(['app.debug' => false]);
        }

        // One password rule for sign-up, reset and change-password.
        \Illuminate\Validation\Rules\Password::defaults(fn () => \Illuminate\Validation\Rules\Password::min(8)
            ->letters()->mixedCase()->numbers()->symbols());

        \Illuminate\Support\Facades\Gate::policy(
            \Filament\Actions\Exports\Models\Export::class,
            \App\Policies\ExportPolicy::class
        );
    }
}
