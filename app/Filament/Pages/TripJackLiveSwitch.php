<?php

namespace App\Filament\Pages;

use App\Support\TripJackMode;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

/**
 * Test or live TripJack for each product, one switch each. The keys
 * themselves stay in the server's .env (see App\Support\TripJackMode).
 */
class TripJackLiveSwitch extends Page
{
    protected static string|\UnitEnum|null $navigationGroup = 'Bookings & Leads';

    protected static ?string $navigationLabel = 'TripJack Live Switch';

    protected static ?string $title = 'TripJack Live Switch';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-signal';

    protected string $view = 'filament.pages.tripjack-live-switch';

    public array $data = [];

    /** Decides whether real money is spent with TripJack — Super Admin only. */
    public static function canAccess(): bool
    {
        return auth('admin')->user()?->role === 'Super Admin';
    }

    public function mount(): void
    {
        foreach (TripJackMode::PRODUCTS as $product => $label) {
            $this->data[$product] = TripJackMode::isLive($product);
        }
    }

    public function form(Schema $schema): Schema
    {
        $locked = TripJackMode::liveByEnv() || ! TripJackMode::liveKeySet();

        $toggles = collect(TripJackMode::PRODUCTS)->map(fn (string $label, string $product) => Toggle::make($product)
            ->label($label)
            ->onColor('danger')
            ->disabled($locked)
            ->helperText(fn ($state) => $state
                ? 'LIVE: real bookings, paid from your real TripJack wallet.'
                : 'Test: TripJack\'s test system, nothing is really booked.'))->values()->all();

        return $schema
            ->statePath('data')
            ->components([
                Section::make('Test or live, for each product')
                    ->description('Turn a product ON only once TripJack has approved its test cases and given you the live key. Switching back to test is instant. Bookings already made are not changed.')
                    ->schema([
                        Placeholder::make('no_key')
                            ->label('')
                            ->content(new HtmlString('<span style="color:#9c1c1c;font-weight:600;">The live TripJack key is not on the server yet: your developer needs to add TRIPJACK_LIVE_API_KEY to the website settings (.env). Until then everything stays on test.</span>'))
                            ->visible(! TripJackMode::liveByEnv() && ! TripJackMode::liveKeySet()),
                        Placeholder::make('env_live')
                            ->label('')
                            ->content(new HtmlString('<span style="color:#9c1c1c;font-weight:600;">TRIPJACK_ENV=production is set on the server, so every product is live and these switches can\'t change it. Ask your developer to set TRIPJACK_ENV=test to use the switches.</span>'))
                            ->visible(TripJackMode::liveByEnv()),
                        ...$toggles,
                    ]),
            ]);
    }

    public function save(): void
    {
        if (TripJackMode::liveByEnv() || ! TripJackMode::liveKeySet()) {
            return;
        }

        $data = $this->form->getState();
        foreach (TripJackMode::PRODUCTS as $product => $label) {
            TripJackMode::setSwitch($product, (bool) ($data[$product] ?? false));
        }

        $live = collect(TripJackMode::PRODUCTS)->filter(fn ($label, $product) => TripJackMode::isLive($product))->values();

        Notification::make()
            ->title('TripJack switches saved')
            ->body($live->isEmpty() ? 'Everything is on test.' : 'LIVE now: '.$live->implode(', ').'. Everything else is on test.')
            ->success()
            ->send();
    }
}
