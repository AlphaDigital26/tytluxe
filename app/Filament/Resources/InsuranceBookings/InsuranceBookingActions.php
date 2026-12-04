<?php

namespace App\Filament\Resources\InsuranceBookings;

use App\Filament\Resources\CabBookings\CabBookingActions;
use App\Models\Booking;
use App\Services\InsuranceBookingService;
use Filament\Actions\Action;
use App\Http\Controllers\InsuranceController;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Carbon;

/**
 * The buttons staff use on an insurance policy, shared by the list and the
 * policy page. They call the same InsuranceBookingService code as the guest
 * pages, so the refund rules are the same. Invoice and note buttons are the
 * cab ones (they don't depend on the booking type).
 */
class InsuranceBookingActions
{
    protected static function canManage(Booking $record, string $ability): bool
    {
        return (bool) auth('admin')->user()?->can($ability, $record);
    }

    public static function checkStatus(): Action
    {
        return Action::make('checkStatus')
            ->label('Check status with TripJack')
            ->icon('heroicon-o-arrow-path')
            ->color('gray')
            ->visible(fn (Booking $record) => filled($record->tripjack_booking_id) && static::canManage($record, 'checkStatus'))
            ->action(function (Booking $record): void {
                $detail = app(InsuranceBookingService::class)->refreshStatus($record);
                if ($detail === null) {
                    Notification::make()->title('Couldn\'t reach TripJack')->body('TripJack did not answer just now. Please try again in a few minutes.')->danger()->send();

                    return;
                }
                $policies = collect($record->fresh()->insurance_details['live']['policies'] ?? [])->pluck('policyId')->filter();

                Notification::make()
                    ->title('TripJack: '.str_replace('_', ' ', strtolower((string) ($detail['status'] ?? 'unknown'))))
                    ->body($policies->isNotEmpty() ? 'Policy numbers: '.$policies->implode(', ') : 'No policy numbers yet.')
                    ->success()->send();
            });
    }

    public static function cancelAndRefund(): Action
    {
        return Action::make('cancelPolicy')
            ->label('Cancel & refund')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->visible(fn (Booking $record) => $record->status === 'confirmed'
                && $record->cancellation_requested_at === null
                && filled($record->tripjack_booking_id)
                && InsuranceBookingService::cancelDeadline($record)?->isFuture()
                && static::canManage($record, 'cancel'))
            ->modalHeading('Cancel this policy')
            ->modalDescription('Tick the travellers whose cover should be cancelled — all of them cancels the whole policy. The guest is refunded automatically, as the insurer allows. TripJack only accepts cancellations up to 24 hours before cover starts. This cannot be undone.')
            ->modalSubmitActionLabel('Yes, cancel')
            ->modalCancelActionLabel('Go back')
            ->schema(function (Booking $record) {
                $travellers = collect(InsuranceBookingService::activeTravellers($record))
                    ->mapWithKeys(fn ($t) => [$t['id'] => trim(($t['title'] ?? '').' '.$t['firstName'].' '.$t['lastName'])]);

                return [
                    CheckboxList::make('travellers')
                        ->label('Cancel cover for')
                        ->options($travellers->all())
                        ->default($travellers->keys()->all())
                        ->required()
                        ->live()
                        ->visible($travellers->count() > 1),
                    Placeholder::make('quote')
                        ->label('Refund to the guest if cancelled now')
                        ->content(function (Get $get) use ($record, $travellers) {
                            $ids = $travellers->count() > 1 ? array_map('intval', (array) $get('travellers')) : null;
                            if ($ids === []) {
                                return 'Tick at least one traveller.';
                            }
                            $quote = app(InsuranceBookingService::class)->cancellationQuote($record, $ids);

                            return $quote
                                ? sprintf('₹%s (%s%% of the premium). The online payment charge isn\'t refunded.', number_format($quote['refund'], 2), rtrim(rtrim(number_format($quote['percent'], 2), '0'), '.'))
                                : 'TripJack didn\'t give a refund amount right now, so this can\'t be cancelled from here at the moment. Please try again shortly.';
                        }),
                ];
            })
            ->action(function (array $data, Booking $record): void {
                $ids = isset($data['travellers']) ? array_map('intval', (array) $data['travellers']) : null;
                $result = app(InsuranceBookingService::class)->cancel($record, 'by '.(auth('admin')->user()?->name ?? 'admin'), $ids);

                Notification::make()
                    ->title($result['ok'] ? 'Policy cancelled' : 'Couldn\'t cancel')
                    ->body($result['message'])
                    ->{$result['ok'] ? 'success' : 'danger'}()
                    ->send();
            });
    }

    /** Name, gender, passport or nominee fixes on an issued policy (free at TripJack). */
    public static function correctTraveller(): Action
    {
        return Action::make('correctTraveller')
            ->label('Correct traveller details')
            ->icon('heroicon-o-pencil')
            ->color('gray')
            ->visible(fn (Booking $record) => $record->status === 'confirmed'
                && $record->cancellation_requested_at === null
                && filled($record->tripjack_booking_id)
                && static::canManage($record, 'cancel'))
            ->modalHeading('Correct a traveller\'s details')
            ->modalDescription('Fill in only what needs changing; leave the rest empty. Names, gender, passport and nominee can be corrected free of charge. For a wrong date of birth or trip dates, use "Change date of birth or trip dates" — those can change the price.')
            ->modalSubmitActionLabel('Send correction to TripJack')
            ->schema(fn (Booking $record) => [
                Select::make('traveller')
                    ->label('Traveller')
                    ->options(collect($record->insurance_details['travellers'] ?? [])
                        ->mapWithKeys(fn ($t) => [$t['id'] => trim(($t['title'] ?? '').' '.$t['firstName'].' '.$t['lastName'])]))
                    ->required(),
                Select::make('title')->label('Correct title')->options(array_combine(InsuranceController::TITLES, InsuranceController::TITLES)),
                TextInput::make('firstName')->label('Correct first name')->maxLength(50)->regex('/^[\pL .\'-]+$/u'),
                TextInput::make('lastName')->label('Correct last name')->maxLength(50)->regex('/^[\pL .\'-]+$/u'),
                Select::make('gender')->label('Correct gender')->options(['Male' => 'Male', 'Female' => 'Female']),
                TextInput::make('passportNumber')->label('Correct passport number')->maxLength(20)->alphaNum(),
                TextInput::make('nomineeName')->label('Correct nominee name')->maxLength(80),
                Select::make('nomineeRelation')->label('Nominee\'s relationship')->options(InsuranceBookingService::NOMINEE_RELATIONS)->default('LEGAL_HEIR'),
            ])
            ->action(function (array $data, Booking $record): void {
                $changes = array_filter([
                    'title' => $data['title'] ?? null,
                    'firstName' => filled($data['firstName'] ?? null) ? trim($data['firstName']) : null,
                    'lastName' => filled($data['lastName'] ?? null) ? trim($data['lastName']) : null,
                    'gender' => $data['gender'] ?? null,
                    'passportNumber' => filled($data['passportNumber'] ?? null) ? strtoupper(trim($data['passportNumber'])) : null,
                    'nomineeInfo' => filled($data['nomineeName'] ?? null)
                        ? [['nomineeName' => trim($data['nomineeName']), 'nomineeRelationship' => $data['nomineeRelation'] ?? 'LEGAL_HEIR']]
                        : null,
                ]);
                if ($changes === []) {
                    Notification::make()->title('Nothing to correct')->body('Fill in at least one field to change.')->warning()->send();

                    return;
                }

                $result = app(InsuranceBookingService::class)->correctTraveller($record, (int) $data['traveller'], $changes, 'by '.(auth('admin')->user()?->name ?? 'admin'));

                Notification::make()
                    ->title($result['ok'] ? 'Corrected' : 'Couldn\'t correct')
                    ->body($result['message'])
                    ->{$result['ok'] ? 'success' : 'danger'}()
                    ->send();
            });
    }

    /** Step 1: ask TripJack what a new date of birth or new trip dates would cost. */
    public static function changeDates(): Action
    {
        return Action::make('changeDates')
            ->label('Change date of birth or trip dates')
            ->icon('heroicon-o-calendar-days')
            ->color('gray')
            ->visible(fn (Booking $record) => $record->status === 'confirmed'
                && $record->cancellation_requested_at === null
                && filled($record->tripjack_booking_id)
                && static::canManage($record, 'cancel'))
            ->modalHeading('Change date of birth or trip dates')
            ->modalDescription('These can change the price. TripJack is asked first and nothing changes yet: you\'ll see what it costs, then click "Confirm price change" to go ahead.')
            ->modalSubmitActionLabel('Ask TripJack the price')
            ->schema(fn (Booking $record) => [
                Radio::make('what')->label('What needs changing?')
                    ->options(['dob' => 'A traveller\'s date of birth', 'dates' => 'The trip dates'])
                    ->default('dob')->required()->live(),
                Select::make('traveller')->label('Traveller')
                    ->options(collect(InsuranceBookingService::activeTravellers($record))->mapWithKeys(fn ($t) => [$t['id'] => trim($t['firstName'].' '.$t['lastName']).' (born '.Carbon::parse($t['dob'])->format('j M Y').')']))
                    ->visible(fn (Get $get) => $get('what') === 'dob')->required(fn (Get $get) => $get('what') === 'dob'),
                DatePicker::make('dob')->label('Correct date of birth')->native(false)->displayFormat('j M Y')->maxDate(today())
                    ->visible(fn (Get $get) => $get('what') === 'dob')->required(fn (Get $get) => $get('what') === 'dob'),
                DatePicker::make('startDate')->label('New cover start')->native(false)->displayFormat('j M Y')->minDate(today())
                    ->default($record->check_in)->visible(fn (Get $get) => $get('what') === 'dates')->required(fn (Get $get) => $get('what') === 'dates'),
                DatePicker::make('endDate')->label('New cover end')->native(false)->displayFormat('j M Y')->afterOrEqual('startDate')
                    ->default($record->check_out)->visible(fn (Get $get) => $get('what') === 'dates')->required(fn (Get $get) => $get('what') === 'dates'),
            ])
            ->action(function (array $data, Booking $record): void {
                $change = $data['what'] === 'dob'
                    ? ['traveller' => (int) $data['traveller'], 'dob' => $data['dob']]
                    : ['startDate' => $data['startDate'], 'endDate' => $data['endDate']];
                $result = app(InsuranceBookingService::class)->quoteDateCorrection($record, $change, 'by '.(auth('admin')->user()?->name ?? 'admin'));

                Notification::make()
                    ->title($result['ok'] ? 'Price from TripJack' : 'Couldn\'t get a price')
                    ->body($result['message'])
                    ->{$result['ok'] ? 'warning' : 'danger'}()
                    ->persistent()
                    ->send();
            });
    }

    /** Step 2: carry out the quoted change (shown for 15 minutes after the quote). */
    public static function confirmDateChange(): Action
    {
        return Action::make('confirmDateChange')
            ->label('Confirm price change')
            ->icon('heroicon-o-check-circle')
            ->color('warning')
            ->visible(fn (Booking $record) => $record->status === 'confirmed'
                && InsuranceBookingService::pendingDateCorrection($record) !== null
                && static::canManage($record, 'cancel'))
            ->requiresConfirmation()
            ->modalHeading('Confirm the change with TripJack')
            ->modalDescription(function (Booking $record) {
                $p = InsuranceBookingService::pendingDateCorrection($record);

                return $p ? 'Change the '.$p['what'].'. '.($p['amount'] > 0
                    ? 'TripJack takes ₹'.number_format($p['amount'], 2).' from the wallet — collect it from the guest.'
                    : 'No extra charge.') : '';
            })
            ->modalSubmitActionLabel('Yes, make the change')
            ->action(function (Booking $record): void {
                $result = app(InsuranceBookingService::class)->confirmDateCorrection($record, 'by '.(auth('admin')->user()?->name ?? 'admin'));

                Notification::make()
                    ->title($result['ok'] ? 'Changed' : 'Couldn\'t change')
                    ->body($result['message'])
                    ->{$result['ok'] ? 'success' : 'danger'}()
                    ->send();
            });
    }

    public static function downloadInvoice(): Action
    {
        return CabBookingActions::downloadInvoice();
    }

    public static function addNote(): Action
    {
        return CabBookingActions::addNote();
    }
}
