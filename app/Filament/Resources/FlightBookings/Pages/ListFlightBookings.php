<?php

namespace App\Filament\Resources\FlightBookings\Pages;

use App\Filament\Resources\FlightBookings\FlightBookingResource;
use App\Support\FlightBookingStatus;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListFlightBookings extends ListRecords
{
    protected static string $resource = FlightBookingResource::class;

    public function getSubheading(): ?string
    {
        return 'Every flight booked on your website. Open a booking to see what its status means and what to do, or use "More" for actions like cancelling or downloading the invoice.';
    }

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\Action::make('download_money')
                ->label('Download money breakup (Excel)')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->tooltip('Guest paid, airline ticket cost, your earning, GST and payment charges for every confirmed booking in the list below (with its filters and search). Unpaid, failed, cancelled and refunded bookings are left out.')
                ->action(fn () => \App\Filament\Resources\Bookings\HotelMoneyExport::download(
                    $this->getFilteredSortedTableQuery(), 'flight'
                )),
        ];
    }

    public function getTabs(): array
    {
        $base = FlightBookingResource::getEloquentQuery();

        return [
            'all' => Tab::make('All'),
            'attention' => Tab::make('Needs your attention')
                ->icon('heroicon-m-exclamation-triangle')
                ->badge(FlightBookingStatus::applyNeedsAttention(clone $base)->count() ?: null)
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => FlightBookingStatus::applyNeedsAttention($query)),
            'upcoming' => Tab::make('Upcoming trips')
                ->modifyQueryUsing(fn (Builder $query) => $query
                    ->where('status', 'confirmed')
                    ->whereDate('flight_departure_date', '>=', today())
                    ->reorder('flight_departure_date')),
            'cancelled' => Tab::make('Cancelled & refunded')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', ['cancelled', 'refunded'])),
            'unpaid' => Tab::make('Not completed')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', ['pending_payment', 'payment_failed'])),
        ];
    }
}
