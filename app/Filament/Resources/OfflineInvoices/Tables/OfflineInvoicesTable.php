<?php

namespace App\Filament\Resources\OfflineInvoices\Tables;

use App\Filament\Resources\OfflineInvoices\OfflineInvoiceActions;
use App\Models\OfflineInvoice;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class OfflineInvoicesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')->label('Invoice No.')->searchable()->sortable()->copyable()->weight('bold')
                    ->description(fn (OfflineInvoice $r) => $r->invoice_date->format('j M Y')),
                TextColumn::make('type')->label('For')->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'flight' ? '✈️ Flight' : '🏨 Hotel')
                    ->color(fn (string $state) => $state === 'flight' ? 'info' : 'warning'),
                TextColumn::make('customer_name')->label('Customer')->searchable(['customer_name', 'customer_phone', 'customer_email', 'company_name'])
                    ->description(fn (OfflineInvoice $r) => $r->company_name ?: $r->customer_phone),
                TextColumn::make('trip')->label('Trip')
                    ->state(fn (OfflineInvoice $r) => $r->type === 'flight'
                        ? ($r->details['from'] ?? '').' → '.($r->details['to'] ?? '')
                        : ($r->details['hotel_name'] ?? ''))
                    ->description(fn (OfflineInvoice $r) => $r->travel_date?->format('j M Y')),
                TextColumn::make('total')->label('Total')->money('INR')->sortable()
                    ->description(fn (OfflineInvoice $r) => $r->balanceDue() > 0 && ! $r->isCancelled() ? 'Due ₹'.number_format($r->balanceDue(), 2) : null),
                TextColumn::make('status')->label('Status')->badge()
                    ->state(fn (OfflineInvoice $r) => match (true) {
                        $r->isCancelled() => 'Cancelled',
                        $r->payment_status === 'paid' => 'Paid',
                        $r->payment_status === 'partly_paid' => 'Partly paid',
                        default => 'Payment due',
                    })
                    ->color(fn (string $state) => match ($state) { 'Paid' => 'success', 'Cancelled' => 'gray', default => 'warning' }),
                TextColumn::make('emailed_at')->label('Emailed')->since()->placeholder('Not yet')->toggleable(),
                TextColumn::make('createdBy.name')->label('Made by')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('id', 'desc')
            ->searchPlaceholder('Search by invoice no., customer, phone, email or company')
            ->filters([
                SelectFilter::make('type')->label('For')->options(['hotel' => 'Hotel', 'flight' => 'Flight']),
                SelectFilter::make('payment_status')->label('Payment')->options(['paid' => 'Paid', 'partly_paid' => 'Partly paid', 'unpaid' => 'Payment due']),
                Filter::make('invoice_date')->label('Invoice date')
                    ->schema([DatePicker::make('from')->label('From'), DatePicker::make('until')->label('Until')])
                    ->query(fn (Builder $q, array $data) => $q
                        ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('invoice_date', '>=', $d))
                        ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate('invoice_date', '<=', $d))),
            ])
            ->recordActions([
                OfflineInvoiceActions::download(),
                ActionGroup::make([
                    \Filament\Actions\ViewAction::make(),
                    EditAction::make(),
                    OfflineInvoiceActions::email(),
                    OfflineInvoiceActions::cancel(),
                ])->label('More')->button()->color('gray'),
            ])
            ->emptyStateHeading('No offline invoices yet')
            ->emptyStateDescription('When you book a hotel or flight for a customer outside the website, click "New offline invoice" to make their invoice.')
            ->emptyStateIcon('heroicon-o-document-text');
    }
}
