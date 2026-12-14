<?php

namespace App\Filament\Pages;

use App\Services\InsuranceBookingService;
use App\Services\InsurancePricingService;
use App\Support\InsuranceSettings as Settings;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

/**
 * Everything about travel insurance the client can change without a
 * developer, in plain words. Read back by the website through
 * App\Support\InsuranceSettings.
 */
class InsuranceSettings extends Page
{
    protected static string|\UnitEnum|null $navigationGroup = 'Insurance';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Insurance Settings';

    protected string $view = 'filament.pages.insurance-settings';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?string $title = 'Travel Insurance Settings';

    public array $data = [];

    /** Prices and on/off switches affect every guest — Super Admin only. */
    public static function canAccess(): bool
    {
        return auth('admin')->user()?->role === 'Super Admin';
    }

    public function mount(): void
    {
        $this->data = [
            'page_visible' => Settings::pageVisible(),
            'booking_enabled' => Settings::bookingEnabled(),
            'disabled_message' => Settings::disabledMessage(),
            'markup' => Settings::markup(),
            'allow_guest_cancel' => Settings::allowGuestCancel(),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('🛡️ Online Travel Insurance')
                    ->description('Switch online travel insurance on or off for the whole website. Turning it off does NOT affect policies guests have already bought.')
                    ->schema([
                        Placeholder::make('setup')
                            ->label('')
                            ->content(new HtmlString('<span style="color:#9c1c1c;font-weight:600;">Travel insurance is not set up yet: your developer needs to add your TripJack user ID (TRIPJACK_INSURANCE_PAY_USER_ID, or TRIPJACK_CAB_AGENT_ID) to the website settings. Until then guests can see plans but not buy them.</span>'))
                            ->visible(fn () => ! InsuranceBookingService::configured()),
                        Toggle::make('page_visible')
                            ->label('Show the Travel Insurance page on the website')
                            ->helperText('Off: the Travel Insurance page, its menu link and the "Add Travel Insurance" button after a flight booking disappear. Use this while insurance is not ready. Policies guests already bought are not affected.')
                            ->onColor('success')
                            ->offColor('danger'),
                        Toggle::make('booking_enabled')
                            ->label('Guests can search and buy travel insurance on the website')
                            ->onColor('success')
                            ->offColor('danger')
                            ->live(),
                        Textarea::make('disabled_message')
                            ->label('Message guests see while travel insurance is switched off')
                            ->rows(2)
                            ->maxLength(300)
                            ->required()
                            ->visible(fn (Get $get) => ! $get('booking_enabled'))
                            ->helperText('Shown on the Travel Insurance page in place of the search box.'),
                    ]),

                Section::make('💰 Your Earnings on Each Policy')
                    ->description('TripJack already pays you a commission on every policy (the insurer\'s price minus what your wallet is charged). You can also add a fixed amount per traveller on top. Leave it at ₹0 to sell at the insurer\'s own price. The website adds 5% GST on any extra amount and the online payment (Razorpay) charge automatically.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('markup')
                            ->label('Extra amount per traveller')
                            ->prefix('₹')
                            ->suffix('per traveller')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(5000)
                            ->required()
                            ->live(debounce: 500),
                        Placeholder::make('example')
                            ->label('What this means for a ₹1,000 policy for 2 travellers')
                            ->content(function (Get $get) {
                                $p = InsurancePricingService::price(1000.0, round(max(0, (float) $get('markup')) * 2, 2));
                                $r = fn (float $v) => '₹'.number_format($v, round($v) == $v ? 0 : 2);

                                return new HtmlString('Guest pays <strong>'.$r($p['total']).'</strong> · insurer\'s price '.$r($p['supplier'])
                                    .' · <strong style="color:#16a34a">extra you earn '.$r($p['markup']).'</strong> (plus TripJack\'s commission) · GST on the extra '.$r($p['gst'])
                                    .' · online payment charge '.$r($p['gateway']));
                            }),
                    ]),

                Section::make('🧳 What Guests Can Do Themselves')
                    ->schema([
                        Toggle::make('allow_guest_cancel')
                            ->label('Cancel online')
                            ->helperText('Guests can cancel their own policy up to 24 hours before cover starts. The refund the insurer gives is paid back automatically.'),
                    ]),
            ]);
    }

    /** Save sits beside the page heading, where admins see it before scrolling. */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')
                ->label('Save Insurance Settings')
                ->icon('heroicon-o-check-circle')
                ->action(fn () => $this->save()),
        ];
    }

    public function save(): void
    {
        $data = $this->form->getState();

        Settings::save([
            'page_visible' => (bool) $data['page_visible'],
            'booking_enabled' => (bool) $data['booking_enabled'],
            'disabled_message' => trim((string) ($data['disabled_message'] ?? '')) ?: Settings::DEFAULT_DISABLED_MESSAGE,
            'markup' => round((float) $data['markup'], 2),
            'allow_guest_cancel' => (bool) $data['allow_guest_cancel'],
        ]);

        Notification::make()
            ->title('Insurance settings saved')
            ->body($data['booking_enabled']
                ? 'Travel insurance is ON.'.((float) $data['markup'] > 0 ? ' New searches add ₹'.number_format((float) $data['markup']).' per traveller.' : ' Plans are sold at the insurer\'s price.')
                : 'Travel insurance is now OFF on the website. Existing policies are not affected.')
            ->success()
            ->send();
    }
}
