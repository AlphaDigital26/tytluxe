<?php

namespace App\Filament\Resources\DestinationRequests;

use App\Filament\Resources\DestinationRequests\Pages\ListDestinationRequests;
use App\Models\DestinationRequest;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/**
 * Places guests asked for with "Don't see your destination? Let us know"
 * in the hotel search. Most-asked first; mark one done once it's added
 * (Hotels → Hotel Regions / Destinations). Asked again → back on the list.
 */
class DestinationRequestResource extends Resource
{
    protected static ?string $model = DestinationRequest::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Hotels';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Destination Requests';

    protected static ?string $modelLabel = 'destination request';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-map-pin';

    public static function getNavigationBadge(): ?string
    {
        $open = DestinationRequest::whereNull('handled_at')->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('times_requested', 'desc')
            ->columns([
                TextColumn::make('query')->label('Place asked for')->searchable()->weight('bold'),
                TextColumn::make('times_requested')->label('Times asked')->sortable()->badge(),
                TextColumn::make('last_requested_at')->label('Last asked')->dateTime('j M Y, g:i A')->sortable(),
                TextColumn::make('lastUser.email')->label('Last asked by')->placeholder('Guest (not logged in)'),
                TextColumn::make('handled_at')->label('Status')
                    ->state(fn (DestinationRequest $r) => $r->handled_at ? 'Done' : 'To look at')
                    ->badge()->color(fn (string $state) => $state === 'Done' ? 'success' : 'warning'),
            ])
            ->filters([
                TernaryFilter::make('handled')->label('Status')
                    ->placeholder('All')->trueLabel('Done')->falseLabel('To look at')
                    ->queries(true: fn ($q) => $q->whereNotNull('handled_at'), false: fn ($q) => $q->whereNull('handled_at'))
                    ->default(false),
            ])
            ->recordActions([
                Action::make('done')->label('Mark done')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (DestinationRequest $r) => ! $r->handled_at && auth('admin')->user()?->can('update', $r))
                    ->action(fn (DestinationRequest $r) => $r->update(['handled_at' => now()])),
                Action::make('reopen')->label('Reopen')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                    ->visible(fn (DestinationRequest $r) => $r->handled_at && auth('admin')->user()?->can('update', $r))
                    ->action(fn (DestinationRequest $r) => $r->update(['handled_at' => null])),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListDestinationRequests::route('/')];
    }
}
