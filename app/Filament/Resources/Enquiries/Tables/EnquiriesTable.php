<?php

namespace App\Filament\Resources\Enquiries\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Filters\SelectFilter;

class EnquiriesTable
{
    public const STATUSES = [
        'new' => 'New — not contacted yet',
        'contacted' => 'Contacted',
        'quoted' => 'Quote sent',
        'converted' => 'Booked',
        'closed' => 'Closed',
    ];

    public const CATEGORIES = [
        'hotel' => 'Hotel',
        'flight' => 'Flight',
        'package' => 'Holiday package',
        'cruise' => 'Cruise',
        'staycation' => 'Staycation',
        'general' => 'General',
    ];

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['package', 'hotel']))
            ->columns([
                TextColumn::make('created_at')
                    ->label('Received On')
                    ->dateTime('j M Y, g:i A')
                    ->sortable()
                    ->toggleable(),
                    
                TextColumn::make('name')
                    ->label('Guest Details')
                    ->searchable()
                    ->sortable()
                    ->description(fn ($record) => trim("{$record->phone} " . ($record->email ? "| {$record->email}" : "")))
                    ->weight('semibold'),
                    
                TextColumn::make('vertical')
                    ->label('Category')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'hotel' => 'primary',
                        'flight' => 'info',
                        'package' => 'success',
                        'cruise' => 'warning',
                        'general' => 'gray',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => self::CATEGORIES[$state] ?? ucfirst($state))
                    ->sortable(),

                TextColumn::make('package_title')
                    ->label('Package')
                    ->getStateUsing(fn ($record) => $record->packageOrNull()?->title)
                    ->placeholder('—')
                    ->wrap()
                    ->icon(fn ($record) => $record->packageOrNull() ? 'heroicon-m-arrow-top-right-on-square' : null)
                    ->iconPosition('after')
                    ->url(fn ($record) => $record->packageOrNull()
                        ? \App\Filament\Resources\Packages\PackageResource::getUrl('edit', ['record' => $record->packageOrNull()])
                        : null, shouldOpenInNewTab: true)
                    ->description(fn ($record) => ($p = $record->packageOrNull()) && ! $p->is_active ? 'Switched off on website' : null),

                TextColumn::make('hotel_title')
                    ->label('Hotel')
                    ->getStateUsing(fn ($record) => $record->hotelOrNull()?->title)
                    ->placeholder('—')
                    ->wrap()
                    ->toggleable()
                    ->icon(fn ($record) => $record->hotelOrNull() ? 'heroicon-m-arrow-top-right-on-square' : null)
                    ->iconPosition('after')
                    ->url(fn ($record) => $record->hotelOrNull()
                        ? \App\Filament\Resources\Hotels\HotelResource::getUrl('edit', ['record' => $record->hotelOrNull()])
                        : null, shouldOpenInNewTab: true)
                    ->description(fn ($record) => ($h = $record->hotelOrNull()) && ! $h->is_active ? 'Switched off on website' : null),

                TextColumn::make('status')
                    ->label('Stage')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'new' => 'danger',
                        'contacted', 'quoted' => 'warning',
                        'converted' => 'success',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => self::STATUSES[$state] ?? ucfirst($state))
                    ->sortable(),
                    
                // --- More detail (switch on from the columns menu) ---

                TextColumn::make('phone')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('email')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('travel_date_from')
                    ->label('Travel from')
                    ->date()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('travel_date_to')
                    ->label('Travel until')
                    ->date()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('pax_adults')
                    ->label('Adults')
                    ->numeric()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('pax_children')
                    ->label('Children')
                    ->numeric()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('notes')
                    ->label('Guest request')
                    ->wrap()
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('assignedAgent.name')
                    ->label('Resolved By')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('source')
                    ->label('Came in via')
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label('Last updated')
                    ->dateTime('j M Y, g:i A')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('admin_notes')
                    ->label('Resolution Notes')
                    ->wrap()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('resolved_at')
                    ->label('Resolved on')
                    ->dateTime('j M Y, g:i A')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->label('Stage')->options(self::STATUSES),
                SelectFilter::make('vertical')->label('Looking for')->options(self::CATEGORIES),
                SelectFilter::make('package')
                    ->label('Package')
                    ->searchable()
                    ->options(fn () => \App\Models\Package::orderBy('title')->pluck('title', 'id')->all())
                    ->query(fn ($query, array $data) => filled($data['value'] ?? null)
                        ? $query->where('vertical', 'package')->where('reference_id', $data['value'])
                        : $query),
                SelectFilter::make('hotel')
                    ->label('Hotel')
                    ->searchable()
                    ->options(fn () => \App\Models\Hotel::whereIn('id', \App\Models\Enquiry::where('vertical', 'hotel')->select('reference_id'))->orderBy('title')->pluck('title', 'id')->all())
                    ->query(fn ($query, array $data) => filled($data['value'] ?? null)
                        ? $query->where('vertical', 'hotel')->where('reference_id', $data['value'])
                        : $query),
                SelectFilter::make('source')->label('Came in via')->options(['web' => 'Website', 'whatsapp' => 'WhatsApp', 'phone' => 'Phone call']),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('updateStage')
                    ->label('Update stage')
                    ->icon('heroicon-o-arrow-right-circle')
                    ->color('gray')
                    ->hidden(fn ($record) => $record->status === 'closed')
                    ->schema([
                        Select::make('status')
                            ->label('Stage')
                            ->options(array_diff_key(self::STATUSES, ['closed' => true]))
                            ->default(fn ($record) => $record->status)
                            ->required(),
                    ])
                    ->action(function (array $data, $record): void {
                        $record->update([
                            'status' => $data['status'],
                            'assigned_agent_id' => $record->assigned_agent_id ?? auth('admin')->id(),
                        ]);
                    })
                    ->successNotificationTitle('Stage updated'),
                Action::make('resolve')
                    ->label('Close')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->hidden(fn ($record) => $record->status === 'closed')
                    ->form([
                        Textarea::make('admin_notes')
                            ->label('How was it handled?')
                            ->required()
                            ->maxLength(1000)
                            ->helperText('e.g. "Booked 3 nights at Taj, paid" or "Guest not interested". Added below any earlier notes.'),
                    ])
                    ->action(function (array $data, $record): void {
                        // Keep the follow-up notes already written; add the outcome below them.
                        $closing = now()->format('j M Y, g:i A').' — Closed by '.(auth('admin')->user()?->name ?? 'staff').': '.trim($data['admin_notes']);
                        $record->update([
                            'status' => 'closed',
                            'admin_notes' => trim(($record->admin_notes ? $record->admin_notes."\n" : '').$closing),
                            'resolved_at' => now(),
                            'assigned_agent_id' => auth('admin')->id(),
                        ]);
                    })
                    ->successNotificationTitle('Enquiry closed'),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    \pxlrbt\FilamentExcel\Actions\ExportBulkAction::make()
                        ->exports([
                            \pxlrbt\FilamentExcel\Exports\ExcelExport::make()->fromModel(),
                        ]),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
