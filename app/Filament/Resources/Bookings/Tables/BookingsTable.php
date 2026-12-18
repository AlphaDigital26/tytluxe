<?php

namespace App\Filament\Resources\Bookings\Tables;

use App\Filament\Actions\RecordManualRefundAction;
use App\Models\Booking;
use App\Services\Booking\BookingCancellationService;
use App\Services\Payment\RazorpayService;
use App\Services\TripJack\TripJackClient;
use App\Filament\Resources\Bookings\HotelBookingActions;
use App\Support\HotelBookingStatus;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class BookingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('payments'))
            ->columns([
                // Phones only: who and which booking in one column, so the
                // amount and status fit on screen (see the CSS in AdminPanelProvider).
                TextColumn::make('phone_summary')
                    ->label('Booking')
                    ->state(fn (Booking $record) => $record->lead_guest_name)
                    ->description(fn (Booking $record) => $record->reference.' · '.$record->guest_phone)
                    ->hiddenFrom('md'),
                TextColumn::make('reference')->visibleFrom('md')
                    ->label('Booking No.')
                    ->searchable()
                    ->copyable()
                    ->weight('bold'),
                TextColumn::make('lead_guest_name')->visibleFrom('md')
                    ->label('Guest')
                    ->description(fn (Booking $record) => $record->guest_phone)
                    ->searchable(['lead_guest_name', 'guest_email', 'guest_phone']),
                TextColumn::make('hotel.title')->visibleFrom('md')
                    ->label('Hotel')
                    ->description(fn (Booking $record) => $record->room_name)
                    ->placeholder('—')
                    ->wrap()
                    ->searchable(),
                TextColumn::make('check_in')->visibleFrom('md')
                    ->label('Check-in')
                    ->date('D, j M Y')
                    ->description(fn (Booking $record) => $record->check_out ? 'Check-out '.\Illuminate\Support\Carbon::parse($record->check_out)->format('j M') : null)
                    ->sortable(),
                TextColumn::make('guests')->visibleFrom('md')
                    ->label('Guests')
                    ->state(fn (Booking $record) => (int) $record->pax_adults + (int) $record->pax_children),
                TextColumn::make('total_amount')
                    ->label('Guest paid')
                    ->money('INR')
                    ->description(fn (Booking $record) => self::paidNote($record))
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (Booking $record) => HotelBookingStatus::for($record)['label'])
                    ->color(fn (Booking $record) => HotelBookingStatus::for($record)['color'])
                    ->tooltip(fn (Booking $record) => HotelBookingStatus::for($record)['help']),
                TextColumn::make('created_at')->visibleFrom('md')
                    ->label('Booked on')
                    ->dateTime('j M Y, g:i A')
                    ->sortable(),
                TextColumn::make('margin_amount')
                    ->label('Your earning')
                    // After any promo discount: the discount comes out of our markup.
                    ->formatStateUsing(fn ($state, \App\Models\Booking $record) => '₹'.number_format(max(0, (float) $state - (float) $record->discount_amount), 2))
                    ->description(fn (\App\Models\Booking $record) => (float) $record->discount_amount > 0 ? 'After ₹'.number_format((float) $record->discount_amount, 2).' promo' : null)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('tripjack_booking_id')
                    ->label('TripJack ID')
                    ->searchable()
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('hotel_confirmation_number')
                    ->label('Hotel confirmation no.')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('guest_email')
                    ->label('Email')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->searchPlaceholder('Search by booking no., guest, phone, email or hotel')
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(HotelBookingStatus::filterOptions()),
                SelectFilter::make('destination')
                    ->label('City / destination')
                    ->searchable()
                    ->options(fn () => \App\Models\Destination::whereIn('id', \App\Models\Hotel::whereIn('id', \App\Models\Booking::where('vertical', 'hotel')->select('hotel_id'))->select('destination_id'))->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (\Illuminate\Database\Eloquent\Builder $query, array $data) => filled($data['value'] ?? null)
                        ? $query->whereHas('hotel', fn ($q) => $q->where('destination_id', $data['value']))
                        : $query),
                SelectFilter::make('hotel_id')
                    ->label('Hotel')
                    ->relationship('hotel', 'title')
                    ->searchable(),
                Filter::make('check_in')
                    ->label('Check-in date')
                    ->schema([
                        DatePicker::make('from')->label('Check-in from'),
                        DatePicker::make('until')->label('Check-in until'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('check_in', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('check_in', '<=', $date))),
                Filter::make('booked_on')
                    ->label('Booked on')
                    ->schema([
                        DatePicker::make('from')->label('Booked from'),
                        DatePicker::make('until')->label('Booked until'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '<=', $date))),
            ])
            // Actions first in the row: at the end they sat past the right edge
            // of a laptop screen, so staff never saw Cancel / Refund.
            ->recordActionsPosition(\Filament\Tables\Enums\RecordActionsPosition::BeforeColumns)
            ->recordActions([
                ViewAction::make()->label('Open')->extraAttributes(['class' => 'tyt-hide-on-phone']), // a tap on the row opens it too
                ActionGroup::make([
                    HotelBookingActions::checkStatus(),
                    HotelBookingActions::downloadInvoice(),
                    HotelBookingActions::addNote(),
                    EditAction::make()->label('Edit contact details'),
                    RecordManualRefundAction::make(),
                    static::cancelAndRefundAction(),
                ])->label('More')->button()->color('gray')
                    // Phones: every button is on the booking page a tap away.
                    ->extraAttributes(['class' => 'tyt-hide-on-phone']),
            ])
            ->emptyStateHeading('No hotel bookings here')
            ->emptyStateDescription('Hotel bookings made by guests on the website will appear here.');
    }
    /**
     * Mirrors the guest-facing TripJack cancel-booking -> booking-details ->
     * Razorpay refund flow, but staff-triggered — see
     * App\Services\Booking\BookingCancellationService. Only shown for
     * confirmed bookings TripJack actually booked, and only to admins the
     * BookingPolicy allows to cancel (Super Admin, Operations).
     */
    public static function cancelAndRefundAction(): Action
    {
        return Action::make('cancelAndRefund')
            ->label(fn (Booking $record) => $record->cancellation_requested_at ? 'Finish cancellation & refund' : 'Cancel & Refund')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->visible(function (Booking $record): bool {
                // Hotel API only — flights have their own screen and actions.
                return $record->vertical !== 'flight'
                    && $record->status === 'confirmed'
                    && filled($record->tripjack_booking_id)
                    && (bool) (auth('admin')->user()?->can('cancel', $record));
            })
            ->schema(function (Booking $record) {
                $refundable = BookingCancellationService::refundableAmount($record);

                if ($record->cancellation_requested_at) {
                    $saved = $record->admin_refund_amount !== null
                        ? sprintf('%s %.2f (chosen by staff)', $record->currency, $record->admin_refund_amount)
                        : "Automatic — based on the hotel's cancellation penalty";

                    return [
                        Placeholder::make('pending')
                            ->label('Cancellation already sent to TripJack')
                            ->content('Sent on '.$record->cancellation_requested_at->format('j M Y, g:i A').'. Refund to pay when TripJack confirms: '.$saved.'.'),
                        TextInput::make('refund_amount')
                            ->label('Change the refund amount (optional)')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue($refundable)
                            ->prefix($record->currency)
                            ->helperText(sprintf('Leave empty to keep the amount above. 0 = no refund. Most you can refund: %s %.2f.', $record->currency, $refundable)),
                    ];
                }

                $preview = app(BookingCancellationService::class)->previewPenalty($record, app(TripJackClient::class));
                $penalty = $preview['penalty'];

                $penaltyText = match (true) {
                    $penalty === null => "Couldn't be determined right now — TripJack lookup failed or returned no data. Double-check manually before choosing a refund amount.",
                    $penalty['amount'] <= 0 => sprintf('%s 0.00 — currently within the free-cancellation window.', $record->currency),
                    default => sprintf('%s %.2f cancellation penalty currently applies.', $record->currency, $penalty['amount']),
                };

                return [
                    Placeholder::make('penalty_preview')
                        ->label("TripJack's current cancellation penalty")
                        ->content($penaltyText),
                    TextInput::make('refund_amount')
                        ->label('Refund amount to issue')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue($refundable)
                        ->prefix($record->currency)
                        ->default($preview['estimatedRefund'] !== null ? min($preview['estimatedRefund'], $refundable) : null)
                        ->helperText(sprintf("Pre-filled using TripJack's penalty above. Enter 0 to cancel without a refund, or leave empty to use the automatic amount once TripJack confirms. Most you can refund: %s %.2f.", $record->currency, $refundable)),
                ];
            })
            ->modalHeading(fn (Booking $record) => $record->cancellation_requested_at ? 'Finish this cancellation' : 'Cancel booking & process refund')
            ->modalDescription(fn (Booking $record) => $record->cancellation_requested_at
                ? 'Checks TripJack again. If the hotel has confirmed the cancellation, the guest is refunded now; if not, it finishes by itself once TripJack confirms.'
                : 'This calls TripJack to cancel the reservation, then refunds the guest via Razorpay for the amount entered. This cannot be undone.')
            ->modalSubmitActionLabel(fn (Booking $record) => $record->cancellation_requested_at ? 'Check & finish' : 'Confirm cancellation')
            ->modalCancelActionLabel('Go back')
            ->action(function (array $data, Booking $record): void {
                $refundAmount = ($data['refund_amount'] ?? null) !== null && $data['refund_amount'] !== ''
                    ? (float) $data['refund_amount']
                    : null;

                $result = app(BookingCancellationService::class)->cancelAndResolve(
                    $record,
                    app(TripJackClient::class),
                    app(RazorpayService::class),
                    $refundAmount,
                );

                Notification::make()
                    ->title($result['success'] ? 'Cancellation updated' : 'Cancellation failed')
                    ->body($result['message'])
                    ->color($result['success'] ? 'success' : 'danger')
                    ->send();
            });
    }

    /** Under "Guest paid": a refund or an unpaid booking, so the amount isn't read as money kept. */
    public static function paidNote(Booking $record): ?string
    {
        $paid = (float) $record->payments->whereIn('status', Booking::PAID_PAYMENT_STATUSES)->sum('amount');
        $refunded = (float) $record->payments->sum('refund_amount');

        return match (true) {
            $paid <= 0 => 'Not paid',
            $refunded >= $paid - 0.01 => 'Refunded in full',
            $refunded > 0 => 'Refunded ₹'.number_format($refunded, 2),
            default => null,
        };
    }
}
