<?php

namespace App\Filament\Resources\InsuranceBookings;

use App\Filament\Resources\Concerns\SearchesBookingsGlobally;
use App\Filament\Resources\InsuranceBookings\Pages\ListInsuranceBookings;
use App\Filament\Resources\InsuranceBookings\Pages\ViewInsuranceBooking;
use App\Filament\Resources\InsuranceBookings\Tables\InsuranceBookingsTable;
use App\Models\Booking;
use App\Support\InsuranceBookingStatus;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Travel insurance policies (TripJack TripSafe), in plain words for
 * non-technical staff. Guests buy them on the website; staff act through
 * InsuranceBookingActions.
 */
class InsuranceBookingResource extends Resource
{
    use SearchesBookingsGlobally;

    protected static ?string $model = Booking::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Bookings & Leads';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Insurance Policies';

    protected static ?string $slug = 'insurance-policies';

    protected static ?string $modelLabel = 'insurance policy';

    protected static ?string $pluralModelLabel = 'insurance policies';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $recordTitleAttribute = 'reference';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('vertical', 'insurance');
    }

    protected static function globalSearchTrip(Booking $record): ?string
    {
        return $record->insurance_details['label'] ?? 'Travel insurance';
    }

    protected static function globalSearchStatus(Booking $record): string
    {
        return InsuranceBookingStatus::for($record)['label'];
    }

    public static function getNavigationBadge(): ?string
    {
        $count = InsuranceBookingStatus::applyNeedsAttention(static::getEloquentQuery())->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Policies that need your attention';
    }

    public static function table(Table $table): Table
    {
        return InsuranceBookingsTable::configure($table);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInsuranceBookings::route('/'),
            'view' => ViewInsuranceBooking::route('/{record}'),
        ];
    }
}
