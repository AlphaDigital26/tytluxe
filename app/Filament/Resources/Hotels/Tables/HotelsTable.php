<?php

namespace App\Filament\Resources\Hotels\Tables;

use App\Models\Hotel;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\Select;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class HotelsTable
{
    /** Home page "Find Your Perfect Stay" tiles. */
    public const COLLECTIONS = [
        'beach_resort' => '🏖️ Beach Resorts',
        'city_luxury' => '🏙️ City Luxury Hotels',
        'honeymoon' => '💑 Honeymoon Stays',
        'family_friendly' => '👨‍👩‍👧 Family Friendly',
    ];

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['destination', 'images' => Hotel::visibleImagesConstraint()]))
            ->columns([
                ImageColumn::make('thumbnail')
                    ->label('Photo')
                    ->state(function (Hotel $record): ?string {
                        $img = $record->images->first();
                        if (! $img || ! $img->path) {
                            return null;
                        }
                        if (str_starts_with($img->path, 'http')) {
                            return $img->path;
                        }

                        return asset('storage/' . $img->path);
                    })
                    // Photos come from the supplier's servers; don't hold the list up for them.
                    ->extraImgAttributes(['loading' => 'lazy'])
                    ->circular(),

                TextColumn::make('title')
                    ->label('Hotel Name')
                    ->searchable(['title', 'chain_name', 'address'])
                    ->sortable()
                    ->weight('bold')
                    ->description(fn (Hotel $record): ?string => $record->chain_name ?: ($record->address ? Str::limit($record->address, 40) : null)),

                TextColumn::make('destination.name')
                    ->label('Destination')
                    ->sortable()
                    ->searchable()
                    ->badge()
                    ->color('info'),

                // Home page collection ("Find Your Perfect Stay" tile): pick it right here in the list.
                SelectColumn::make('category')
                    ->label('Home Page Collection')
                    ->options(self::COLLECTIONS)
                    ->placeholder('— None —')
                    ->selectablePlaceholder()
                    ->sortable(),

                TextColumn::make('star_rating')
                    ->label('Rating')
                    ->formatStateUsing(fn ($state): string => $state ? str_repeat('⭐', (int) $state) : '—')
                    ->sortable(),

                TextColumn::make('source')
                    ->label('Added by')
                    ->tooltip('TripJack: brought in and kept up to date by our supplier. Manual: added by your team.')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'tripjack' => 'TripJack (supplier) 🔄',
                        'manual'   => 'Your team ✍️',
                        default    => ucfirst((string) $state),
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'tripjack' => 'info',
                        'manual'   => 'success',
                        default    => 'gray',
                    }),

                ToggleColumn::make('is_active')
                    ->label('Visible')
                    ->sortable()
                    ->tooltip('Turn on to show on website, off to hide')
                    ->disabled(fn ($record) => ! auth('admin')->user()?->can('update', $record)),

                ToggleColumn::make('is_featured')
                    ->label('TYT Select')
                    ->sortable()
                    ->tooltip('Hand-picked by TYT: listed first in searches with a gold tag')
                    ->disabled(fn ($record) => ! auth('admin')->user()?->can('update', $record)),

                TextColumn::make('created_at')
                    ->label('Added On')
                    ->date('j M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('destination_id')
                    ->label('Destination')
                    ->relationship('destination', 'name', fn ($query) => $query->whereJsonContains('for', 'hotel')->orderBy('name'))
                    ->searchable()
                    ->preload(),

                SelectFilter::make('star_rating')
                    ->label('Star Rating')
                    ->options([
                        5 => '⭐⭐⭐⭐⭐ 5 Stars',
                        4 => '⭐⭐⭐⭐ 4 Stars',
                        3 => '⭐⭐⭐ 3 Stars',
                        2 => '⭐⭐ 2 Stars',
                        1 => '⭐ 1 Star',
                    ]),

                SelectFilter::make('category')
                    ->label('Home Page Collection')
                    ->options(self::COLLECTIONS + ['none' => 'Not in any collection'])
                    ->query(fn ($query, array $data) => match ($data['value'] ?? null) {
                        null, '' => $query,
                        'none' => $query->whereNull('category'),
                        default => $query->where('category', $data['value']),
                    }),

                SelectFilter::make('source')
                    ->label('Source')
                    ->options([
                        'tripjack' => '🔄 Synced from TripJack',
                        'manual'   => '✍️ Manually Added',
                    ]),

                TernaryFilter::make('is_active')
                    ->label('Website Visibility')
                    ->placeholder('All hotels')
                    ->trueLabel('Visible on website only')
                    ->falseLabel('Hidden hotels only'),

                TernaryFilter::make('is_featured')
                    ->label('TYT Select')
                    ->placeholder('All hotels')
                    ->trueLabel('TYT Select only')
                    ->falseLabel('Not TYT Select'),
            ])
            ->filtersFormColumns(2)
            ->filtersFormWidth(Width::Large)
            ->filtersTriggerAction(
                fn ($action) => $action
                    ->button()
                    ->label('Filters')
                    ->icon('heroicon-o-funnel')
                    ->color('gray'),
            )
            // The dropdown filter panel stays open after "Apply filters" by
            // default (it's plain Alpine state, unrelated to the Livewire
            // apply request). alpineClickHandler() (not extraAttributes —
            // that gets silently clobbered by the action's own blank
            // x-on:click during attribute merging) replaces the button's
            // wire:click with an Alpine call into the same Livewire method
            // so we can await it — the panel only closes once the filtered
            // results have actually finished loading, not the instant it's
            // clicked.
            ->filtersApplyAction(
                fn ($action) => $action->alpineClickHandler('$wire.applyTableFilters().then(() => close())'),
            )
            ->recordActions([
                Action::make('view_live')
                    ->label('View Live')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->url(fn (Hotel $record) => route('hotel.details', ['slug' => $record->slug]))
                    ->openUrlInNewTab()
                    ->tooltip('Open live hotel page on website in a new tab'),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('set_collection')
                        ->label('Add to home page collection')
                        ->icon('heroicon-o-squares-plus')
                        ->color('warning')
                        ->schema([
                            Select::make('category')
                                ->label('Collection')
                                ->options(self::COLLECTIONS)
                                ->required()
                                ->native(false),
                        ])
                        ->action(function (\Illuminate\Support\Collection $records, array $data) {
                            Hotel::whereKey($records->modelKeys())->update(['category' => $data['category']]);
                            \Filament\Notifications\Notification::make()->success()
                                ->title($records->count().' '.Str::plural('hotel', $records->count()).' added to '.trim(Str::after(self::COLLECTIONS[$data['category']], ' ')))
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('clear_collection')
                        ->label('Remove from home page collection')
                        ->icon('heroicon-o-minus-circle')
                        ->color('gray')
                        ->requiresConfirmation()
                        ->action(function (\Illuminate\Support\Collection $records) {
                            Hotel::whereKey($records->modelKeys())->update(['category' => null]);
                            \Filament\Notifications\Notification::make()->success()->title('Removed from home page collections')->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make()
                        ->before(function (DeleteBulkAction $action, \Illuminate\Support\Collection $records) {
                            $booked = $records->filter(fn ($hotel) => $hotel->bookings()->exists());
                            if ($booked->isEmpty()) {
                                return;
                            }

                            \Filament\Notifications\Notification::make()
                                ->title('Some hotels can\'t be deleted')
                                ->body($booked->pluck('title')->implode(', ').' already have bookings. To take them off the website, switch off "Visible" instead.')
                                ->danger()
                                ->send();

                            $action->halt();
                        }),
                ]),
            ])
            ->defaultSort('created_at', 'desc')
            ->striped()
            ->emptyStateHeading('No hotels found')
            ->emptyStateDescription('Try clearing your filters or click "+ New Hotel" to add one.')
            ->emptyStateIcon('heroicon-o-building-office-2');
    }
}
