<?php

namespace App\Filament\Resources\InsuranceBookings\Tables;

use App\Filament\Actions\RecordManualRefundAction;
use App\Filament\Resources\FlightBookings\Tables\FlightBookingsTable;
use App\Filament\Resources\InsuranceBookings\InsuranceBookingActions;
use App\Models\Booking;
use App\Support\InsuranceBookingStatus;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class InsuranceBookingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('payments'))
            ->columns([
                TextColumn::make('phone_summary')
                    ->label('Policy')
                    ->state(fn (Booking $record) => $record->lead_guest_name)
                    ->description(fn (Booking $record) => $record->reference.' · '.$record->guest_phone)
                    ->hiddenFrom('md'),
                TextColumn::make('reference')->visibleFrom('md')
                    ->label('Booking No.')
                    ->searchable()
                    ->copyable()
                    ->weight('bold'),
                TextColumn::make('lead_guest_name')->visibleFrom('md')
                    ->label('Policy holder')
                    ->description(fn (Booking $record) => $record->guest_phone)
                    ->searchable(['lead_guest_name', 'guest_email', 'guest_phone']),
                TextColumn::make('plan')->visibleFrom('md')
                    ->label('Plan')
                    ->state(fn (Booking $record) => trim(($record->insurance_details['option']['insurer'] ?? '').' · '.($record->insurance_details['option']['coverage'] ?? ''), ' ·'))
                    ->description(fn (Booking $record) => $record->insurance_details['label'] ?? ''),
                TextColumn::make('check_in')->visibleFrom('md')
                    ->label('Cover')
                    ->date('j M Y')
                    ->description(fn (Booking $record) => $record->check_out ? 'until '.\Illuminate\Support\Carbon::parse($record->check_out)->format('j M Y') : null)
                    ->sortable(),
                TextColumn::make('pax_adults')->visibleFrom('md')
                    ->label('Travellers'),
                TextColumn::make('total_amount')
                    ->label('Guest paid')
                    ->money('INR')
                    ->description(fn (Booking $record) => FlightBookingsTable::paidNote($record))
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (Booking $record) => InsuranceBookingStatus::for($record)['label'])
                    ->color(fn (Booking $record) => InsuranceBookingStatus::for($record)['color'])
                    ->tooltip(fn (Booking $record) => InsuranceBookingStatus::for($record)['help']),
                TextColumn::make('created_at')->visibleFrom('md')
                    ->label('Bought on')
                    ->dateTime('j M Y, g:i A')
                    ->sortable(),
                TextColumn::make('tripjack_booking_id')
                    ->label('TripJack ID')
                    ->searchable()
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->searchPlaceholder('Search by booking no., name, phone or email')
            ->filters([
                SelectFilter::make('status')->label('Status')->options(InsuranceBookingStatus::filterOptions()),
                Filter::make('cover')
                    ->label('Cover start')
                    ->schema([
                        DatePicker::make('from')->label('Cover starts from'),
                        DatePicker::make('until')->label('Cover starts until'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('check_in', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('check_in', '<=', $date))),
            ])
            ->recordActionsPosition(\Filament\Tables\Enums\RecordActionsPosition::BeforeColumns)
            ->recordActions([
                ViewAction::make()->label('Open')->extraAttributes(['class' => 'tyt-hide-on-phone']),
                ActionGroup::make([
                    InsuranceBookingActions::checkStatus(),
                    InsuranceBookingActions::correctTraveller(),
                    InsuranceBookingActions::downloadInvoice(),
                    InsuranceBookingActions::addNote(),
                    RecordManualRefundAction::make(),
                    InsuranceBookingActions::cancelAndRefund(),
                ])->label('More')->button()->color('gray')->extraAttributes(['class' => 'tyt-hide-on-phone']),
            ])
            ->emptyStateHeading('No insurance policies here')
            ->emptyStateDescription('Travel insurance bought by guests on the website will appear here.')
            ->emptyStateIcon('heroicon-o-shield-check');
    }
}
