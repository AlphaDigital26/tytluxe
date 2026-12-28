<?php

namespace App\Filament\Resources\HotelSearches;

use App\Filament\Resources\HotelSearches\Pages\ListHotelSearches;
use App\Models\HotelSearch;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/**
 * What guests search in the hotel search box, and what it opened. "Found
 * nothing" rows are places guests want that the website does not have yet.
 */
class HotelSearchResource extends Resource
{
    protected static ?string $model = HotelSearch::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Hotels';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Searches';

    protected static ?string $modelLabel = 'search';

    protected static ?string $pluralModelLabel = 'searches';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-magnifying-glass';

    public static function canCreate(): bool
    {
        return false;
    }

    /** "city:12" → "City", "place:703" → "Area / landmark"… */
    public static function targetType(string $target): string
    {
        return match (strstr($target, ':', true) ?: $target) {
            '' => 'Found nothing',
            'city' => 'City',
            'state' => 'State',
            'country' => 'Country',
            'area' => 'Area',
            'place' => 'Area / landmark',
            'hotel' => 'Hotel',
            default => 'Other',
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('searches', 'desc')
            ->columns([
                TextColumn::make('term')->label('Typed')->searchable()->weight('bold')->wrap(),
                TextColumn::make('target')->label('Opened')->badge()
                    ->formatStateUsing(fn (?string $state) => self::targetType((string) $state))
                    ->color(fn (?string $state) => (string) $state === '' ? 'danger' : 'gray'),
                TextColumn::make('label')->label('Place or hotel')->wrap()->placeholder('—')->searchable(),
                TextColumn::make('searches')->label('Times')->numeric()->sortable(),
                TextColumn::make('last_searched_at')->label('Last searched')->since()->sortable()
                    ->tooltip(fn (HotelSearch $s) => $s->last_searched_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A')),
            ])
            ->filters([
                TernaryFilter::make('found')->label('Result')
                    ->placeholder('All')->trueLabel('Found something')->falseLabel('Found nothing')
                    ->queries(
                        true: fn ($query) => $query->where('target', '!=', ''),
                        false: fn ($query) => $query->where('target', ''),
                    ),
                Filter::make('recent')->label('Last 30 days')
                    ->query(fn ($query) => $query->where('last_searched_at', '>=', now()->subDays(30))),
            ])
            ->toolbarActions([
                BulkActionGroup::make([DeleteBulkAction::make()]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListHotelSearches::route('/')];
    }
}
