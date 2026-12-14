<?php

namespace App\Filament\Resources\HotelRegions;

use App\Filament\Resources\HotelRegions\Pages\CreateHotelRegion;
use App\Filament\Resources\HotelRegions\Pages\ListHotelRegions;
use App\Models\HotelRegion;
use App\Models\TripjackCity;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Indian states and countries whose TripJack hotels come onto the website
 * by themselves, cities included. Switching one off hides all of it.
 */
class HotelRegionResource extends Resource
{
    protected static ?string $model = HotelRegion::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Hotels';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'Hotel Regions';

    protected static ?string $modelLabel = 'hotel region';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-globe-asia-australia';

    /** @return array<string, string> Indian states as TripJack spells them */
    public static function stateOptions(): array
    {
        return self::cachedOptions('hotel_region_state_options', fn () => TripjackCity::where('region_type', 'PROVINCE_STATE')
            ->where('country_name', 'INDIA')
            ->orderBy('city_name')->get(['city_name', 'full_region_name'])
            // A whole state is listed as just "KERALA, INDIA" (districts have more parts).
            ->filter(fn ($r) => $r->full_region_name === $r->city_name.', INDIA')
            ->pluck('city_name')->unique()
            ->mapWithKeys(fn ($n) => [$n => Str::title(strtolower($n))])->all());
    }

    /** @return array<string, string> countries outside India */
    public static function countryOptions(): array
    {
        return self::cachedOptions('hotel_region_country_options', fn () => TripjackCity::where('country_name', '!=', 'INDIA')
            ->distinct()->orderBy('country_name')->pluck('country_name')
            ->mapWithKeys(fn ($n) => [$n => Str::title(strtolower($n))])->all());
    }

    /**
     * Kept for a day, but an empty list is never stored: before the TripJack
     * city list has been fetched (app:cache-tripjack-cities) the dropdown
     * would otherwise stay empty for a whole day after it is fetched.
     */
    private static function cachedOptions(string $key, \Closure $load): array
    {
        if (is_array($cached = Cache::get($key)) && $cached !== []) {
            return $cached;
        }
        $options = $load();
        if ($options !== []) {
            Cache::put($key, $options, now()->addDay());
        }

        return $options;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Radio::make('type')
                ->label('What do you want to add?')
                ->options(['state' => 'A state in India', 'country' => 'A country outside India'])
                ->default('state')
                ->required()
                ->live()
                ->afterStateUpdated(fn ($set) => $set('name', null)),
            Select::make('name')
                ->label(fn (Get $get) => $get('type') === 'country' ? 'Country' : 'State')
                ->options(fn (Get $get) => $get('type') === 'country' ? self::countryOptions() : self::stateOptions())
                ->searchable()
                ->required()
                ->rules([fn (Get $get) => function (string $attribute, $value, \Closure $fail) use ($get) {
                    $country = $get('type') === 'country' ? $value : 'INDIA';
                    if (HotelRegion::where('type', $get('type'))->where('name', $value)->where('country_name', $country)->exists()) {
                        $fail('This is already added. Use "Sync again" on it instead.');
                    }
                }])
                ->helperText('Every TripJack hotel here is pulled in, and each city becomes a destination. Hotels show on the website straight away; switch off any you don\'t want.'),
            Placeholder::make('time')
                ->label('')
                ->content('The first sync runs in the background. A big state or country can take a few hours. You can leave this page.'),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('destinations'))
            ->defaultSort('created_at', 'desc')
            ->poll('15s')
            ->columns([
                TextColumn::make('name')->label('Region')->formatStateUsing(fn ($state, HotelRegion $record) => $record->label())->searchable(),
                TextColumn::make('type')->label('Type')->badge()->formatStateUsing(fn ($state) => $state === 'state' ? 'Indian state' : 'Country'),
                ToggleColumn::make('is_active')->label('On website')
                    ->tooltip('Off hides every destination and hotel of this region from the website')
                    ->disabled(fn ($record) => ! auth('admin')->user()?->can('update', $record)),
                TextColumn::make('sync_status')->label('Sync')->badge()
                    ->formatStateUsing(fn ($state, HotelRegion $record) => match ($state) {
                        'pending' => 'Queued',
                        'syncing' => 'Syncing'.(isset($record->progress['cities']) ? ' · city '.min($record->progress['city_index'] ?? 0, $record->progress['cities']).' of '.$record->progress['cities'] : (isset($record->progress['pages']) ? ' · part '.($record->progress['page'] ?? 0).' of '.$record->progress['pages'] : '')),
                        'done' => 'Done',
                        'failed' => 'Stopped, will retry',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) { 'done' => 'success', 'failed' => 'danger', 'syncing' => 'warning', default => 'gray' })
                    // Plain words only: anything else (an older, technical message) reads as the standard one.
                    ->tooltip(fn (HotelRegion $record) => match (true) {
                        blank($record->last_error) => null,
                        in_array($record->last_error, [\App\Services\TripJack\HotelRegionSync::SKIPPED_BATCH_MESSAGE, \App\Services\TripJack\HotelRegionSync::STOPPED_MESSAGE], true) => $record->last_error,
                        default => \App\Services\TripJack\HotelRegionSync::STOPPED_MESSAGE,
                    }),
                TextColumn::make('destinations_count')->label('Cities'),
                TextColumn::make('hotels_synced')->label('Hotels pulled in')->formatStateUsing(fn ($state, HotelRegion $record) => number_format($state).' of '.number_format($record->hotels_found)),
                TextColumn::make('last_synced_at')->label('Last full sync')->since()->placeholder('Not yet'),
            ])
            ->recordActions([
                Action::make('syncAgain')
                    ->label(fn (HotelRegion $record) => $record->sync_status === 'failed' ? 'Carry on' : 'Sync again')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->visible(fn (HotelRegion $record) => in_array($record->sync_status, ['done', 'failed'], true) && auth('admin')->user()?->can('update', $record))
                    ->requiresConfirmation()
                    ->modalDescription('Pulls in this region\'s hotels again in the background: new hotels are added, existing ones refreshed. Hotels you switched off stay off.')
                    ->action(function (HotelRegion $record) {
                        $record->sync_status === 'failed' ? $record->resumeSync() : $record->startSync();
                        Notification::make()->title('Sync started for '.$record->label())->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListHotelRegions::route('/'),
            'create' => CreateHotelRegion::route('/create'),
        ];
    }
}
