<?php

namespace App\Filament\Resources\Destinations\Tables;

use App\Models\Destination;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class DestinationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount(['hotels', 'hotelsOnWebsite']))
            ->columns([
                TextColumn::make('name')
                    ->label('Destination')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('state')
                    ->label('State')
                    ->searchable()
                    ->sortable()
                    ->placeholder('—')
                    ->toggleable(),

                TextColumn::make('country')
                    ->label('Country')
                    ->searchable()
                    ->sortable()
                    ->badge()
                    ->color('gray'),

                TextColumn::make('type')
                    ->label('Type')
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'city'   => '🏙️ City',
                        'region' => '🗺️ Region',
                        'island' => '🏝️ Island',
                        default  => '📍 Other',
                    })
                    ->badge()
                    ->color('info'),

                TextColumn::make('for')
                    ->label('Used For')
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'hotel'   => '🏨 Hotels',
                        'cruise'  => '🚢 Cruises',
                        'package' => '📦 Packages',
                        default   => ucfirst($state),
                    })
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'hotel'   => 'info',
                        'cruise'  => 'success',
                        'package' => 'warning',
                        default   => 'gray',
                    }),

                ToggleColumn::make('is_active')
                    ->label('Visible')
                    ->sortable()
                    ->tooltip('Off hides this destination and all its hotels from the website')
                    ->disabled(fn ($record) => ! auth('admin')->user()?->can('update', $record)),

                TextColumn::make('hotelRegion.name')
                    ->label('Added by')
                    ->formatStateUsing(fn ($state, Destination $record) => $record->hotelRegion?->label())
                    ->placeholder('Staff')
                    ->toggleable(),

                TextColumn::make('hotels_on_website_count')
                    ->label('Hotels on website')
                    ->formatStateUsing(fn (?int $state, ?Destination $record): string => ($state ?? 0).' of '.($record?->hotels_count ?? 0))
                    ->placeholder('—')
                    ->badge()
                    ->color(fn (?int $state, ?Destination $record): string => match (true) {
                        $state > 0 => 'success',
                        ($record?->hotels_count ?? 0) > 0 => 'warning',
                        default => 'gray',
                    })
                    ->tooltip('Hotels shown on the website, out of all hotels in this city. Hotels come in through Hotel Regions.'),

                TextColumn::make('lat')
                    ->label('Latitude')
                    ->numeric()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('lng')
                    ->label('Longitude')
                    ->numeric()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label('Added On')
                    ->date('j M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->before(function (DeleteBulkAction $action, \Illuminate\Support\Collection $records) {
                            $blocked = $records->filter(
                                fn (Destination $destination) => $destination->hotels()->exists()
                                    || $destination->cruises()->exists()
                                    || $destination->packages()->exists()
                            );

                            if ($blocked->isEmpty()) {
                                return;
                            }

                            $names = $blocked->pluck('name')->implode(', ');

                            Notification::make()
                                ->title('Cannot delete some destinations')
                                ->body("{$names} still have hotels, cruises, or packages attached. To take them off the website, switch off 'Visible' instead.")
                                ->danger()
                                ->send();

                            $action->halt();
                        }),
                ]),
            ])
            ->poll('5s')
            ->defaultSort('name', 'asc')
            ->striped()
            ->emptyStateHeading('No destinations yet')
            ->emptyStateDescription('Click "Add Destination" to add one.')
            ->emptyStateIcon('heroicon-o-map-pin');
    }
}
