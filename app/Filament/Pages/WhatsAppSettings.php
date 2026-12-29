<?php

namespace App\Filament\Pages;

use App\Models\Booking;
use App\Services\WhatsApp\OnbbitsWhatsApp;
use App\Support\WhatsAppSettings as Settings;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Throwable;

/**
 * WhatsApp e-tickets through ONBBITS: on/off, the API token and the
 * campaign name. Read back through App\Support\WhatsAppSettings.
 */
class WhatsAppSettings extends Page
{
    protected static string|\UnitEnum|null $navigationGroup = 'Flights';

    protected static ?string $navigationLabel = 'WhatsApp Tickets';

    protected string $view = 'filament.pages.whatsapp-settings';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $title = 'WhatsApp Tickets';

    public array $data = [];

    public static function canAccess(): bool
    {
        return auth('admin')->user()?->role === 'Super Admin';
    }

    public function mount(): void
    {
        $this->data = [
            'enabled' => Settings::enabled(),
            'token' => null,
            'ticket_campaign' => Settings::ticketCampaign(),
            'sender_name' => Settings::senderName(),
            'invoices_enabled' => Settings::invoicesEnabled(),
            'hotel_invoice_campaign' => Settings::hotelInvoiceCampaign(),
            'flight_invoice_campaign' => Settings::flightInvoiceCampaign(),
        ];
    }

    public function form(Schema $schema): Schema
    {
        $hasToken = filled(Settings::token());

        return $schema
            ->statePath('data')
            ->components([
                Section::make('💬 Send e-tickets on WhatsApp')
                    ->description('When the airline confirms a flight (PNR received), the passenger gets the e-ticket PDF on WhatsApp at the mobile number they gave while booking. Sent through ONBBITS.')
                    ->schema([
                        Toggle::make('enabled')
                            ->label('Send e-tickets on WhatsApp')
                            ->onColor('success')
                            ->offColor('danger'),
                        TextInput::make('token')
                            ->label('ONBBITS API token')
                            ->password()
                            ->revealable()
                            ->placeholder($hasToken ? '•••••••• saved — leave empty to keep it' : 'Paste the token from ONBBITS → Settings → API Key')
                            ->required(! $hasToken)
                            ->helperText('Stored encrypted. If you click "Regenerate Token" in ONBBITS, paste the new one here.'),
                        TextInput::make('ticket_campaign')
                            ->label('ONBBITS API campaign name')
                            ->required()
                            ->maxLength(100)
                            ->helperText('Exactly as in ONBBITS → Campaigns → API (uses the flight_ticket template).'),
                        TextInput::make('sender_name')
                            ->label('ONBBITS project name')
                            ->required()
                            ->maxLength(100),
                    ]),
                Section::make('🧾 Send invoices on WhatsApp')
                    ->description('Website bookings only: a hotel booking gets its invoice PDF once confirmed, a flight once the airline has ticketed it. Uses the token and project name above.')
                    ->schema([
                        Toggle::make('invoices_enabled')
                            ->label('Send invoices on WhatsApp')
                            ->onColor('success')
                            ->offColor('danger'),
                        TextInput::make('hotel_invoice_campaign')
                            ->label('Hotel invoice campaign name')
                            ->required()
                            ->maxLength(100)
                            ->helperText('Exactly as in ONBBITS → Campaigns → API (uses the hotel_invoice template).'),
                        TextInput::make('flight_invoice_campaign')
                            ->label('Flight invoice campaign name')
                            ->required()
                            ->maxLength(100)
                            ->helperText('Exactly as in ONBBITS → Campaigns → API (uses the flight_invoice template).'),
                    ]),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('test')
                ->label('Send test message')
                ->icon('heroicon-o-paper-airplane')
                ->color('gray')
                ->schema([
                    TextInput::make('mobile')->label('Send to mobile number')->tel()->required()->placeholder('+91 98765 43210'),
                ])
                ->modalDescription('Sends the e-ticket of the latest ticketed flight booking to this number, so you can see the real message. Save your settings first.')
                ->action(function (array $data) {
                    $booking = Booking::where('vertical', 'flight')->where('status', 'confirmed')
                        ->whereNotNull('tripjack_flight_pnr')->whereNull('cancellation_requested_at')->latest()->first();
                    if (! $booking) {
                        Notification::make()->title('No ticketed flight booking to use for the test yet')->warning()->send();

                        return;
                    }
                    try {
                        app(OnbbitsWhatsApp::class)->sendFlightTicket($booking, $data['mobile']);
                        Notification::make()->title('Test sent')->body("E-ticket of {$booking->reference} sent to {$data['mobile']}.")->success()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title('Test failed')->body($e->getMessage())->danger()->persistent()->send();
                    }
                }),
            Action::make('testInvoice')
                ->label('Send test invoice')
                ->icon('heroicon-o-document-text')
                ->color('gray')
                ->schema([
                    \Filament\Forms\Components\Select::make('kind')->label('Invoice')->options(['hotel' => 'Hotel invoice', 'flight' => 'Flight invoice'])->default('hotel')->required(),
                    TextInput::make('mobile')->label('Send to mobile number')->tel()->required()->placeholder('+91 98765 43210'),
                ])
                ->modalDescription('Sends the invoice of the latest paid website booking of that kind to this number, so you can see the real message. Save your settings first.')
                ->action(function (array $data) {
                    $booking = Booking::where('vertical', $data['kind'])->whereIn('status', ['confirmed', 'cancelled'])
                        ->whereHas('payments', fn ($p) => $p->whereIn('status', Booking::PAID_PAYMENT_STATUSES))->latest()->first();
                    if (! $booking) {
                        Notification::make()->title('No paid '.$data['kind'].' booking to use for the test yet')->warning()->send();

                        return;
                    }
                    try {
                        app(OnbbitsWhatsApp::class)->sendInvoice($booking, $data['mobile']);
                        Notification::make()->title('Test sent')->body("Invoice of {$booking->reference} sent to {$data['mobile']}.")->success()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title('Test failed')->body($e->getMessage())->danger()->persistent()->send();
                    }
                }),
            Action::make('save')
                ->label('Save')
                ->icon('heroicon-o-check-circle')
                ->action(fn () => $this->save()),
        ];
    }

    public function save(): void
    {
        $data = $this->form->getState();

        Settings::save([
            'enabled' => (bool) $data['enabled'],
            'token' => $data['token'] ?? null,
            'ticket_campaign' => (string) $data['ticket_campaign'],
            'sender_name' => (string) $data['sender_name'],
            'invoices_enabled' => (bool) ($data['invoices_enabled'] ?? false),
            'hotel_invoice_campaign' => (string) ($data['hotel_invoice_campaign'] ?? ''),
            'flight_invoice_campaign' => (string) ($data['flight_invoice_campaign'] ?? ''),
        ]);
        $this->data['token'] = null;

        Notification::make()
            ->title('WhatsApp settings saved')
            ->body(($data['enabled'] ? 'E-tickets are sent on WhatsApp.' : 'WhatsApp e-tickets are OFF.').' '.(($data['invoices_enabled'] ?? false) ? 'Invoices are sent on WhatsApp.' : 'WhatsApp invoices are OFF.'))
            ->success()
            ->send();
    }
}
