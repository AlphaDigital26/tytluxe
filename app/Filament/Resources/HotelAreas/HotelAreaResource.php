<?php

namespace App\Filament\Resources\HotelAreas;

use App\Filament\Resources\HotelAreas\Pages\ListHotelAreas;
use App\Models\HotelArea;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/**
 * Areas and landmarks from OpenStreetMap (php artisan hotels:sync-areas).
 * Staff only hide or show them; the map fetch adds and updates them.
 */
class HotelAreaResource extends Resource
{
    protected static ?string $model = HotelArea::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Hotels';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Areas & Landmarks';

    protected static ?string $modelLabel = 'area or landmark';

    protected static ?string $pluralModelLabel = 'areas & landmarks';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-flag';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('destination:id,name,state'))
            ->defaultSort('hotels_nearby', 'desc')
            ->columns([
                TextColumn::make('name')->searchable()->weight('bold')->wrap(),
                TextColumn::make('kind')->label('Type')->badge()
                    ->formatStateUsing(fn (string $state) => HotelArea::KINDS[$state] ?? $state),
                TextColumn::make('destination.name')->label('City')->searchable()
                    ->description(fn (HotelArea $a) => $a->destination?->state),
                TextColumn::make('hotels_nearby')->label('Hotels within 5 km')->sortable()
                    ->badge()->color(fn (int $state) => $state >= HotelArea::MIN_HOTELS ? 'success' : 'gray')
                    ->tooltip('Shown in the search box from '.HotelArea::MIN_HOTELS.' hotels'),
                ToggleColumn::make('is_hidden')->label('Hidden')
                    ->tooltip('Switch on to stop suggesting it in the hotel search')
                    ->disabled(fn () => ! auth('admin')->user()?->can('update', new HotelArea)),
                TextColumn::make('map')->label('Map')
                    ->state('Open')
                    ->url(fn (HotelArea $a) => 'https://www.openstreetmap.org/?mlat='.$a->lat.'&mlon='.$a->lng.'#map=15/'.$a->lat.'/'.$a->lng, shouldOpenInNewTab: true)
                    ->color('primary'),
            ])
            ->filters([
                SelectFilter::make('kind')->label('Type')->options(HotelArea::KINDS),
                TernaryFilter::make('searchable')->label('In the search box')
                    ->placeholder('All')->trueLabel('Shown')->falseLabel('Not shown')
                    ->queries(
                        true: fn ($query) => $query->where('is_hidden', false)->where('hotels_nearby', '>=', HotelArea::MIN_HOTELS),
                        false: fn ($query) => $query->where(fn ($w) => $w->where('is_hidden', true)->orWhere('hotels_nearby', '<', HotelArea::MIN_HOTELS)),
                    ),
                TernaryFilter::make('is_hidden')->label('Hidden by staff'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListHotelAreas::route('/')];
    }
}
