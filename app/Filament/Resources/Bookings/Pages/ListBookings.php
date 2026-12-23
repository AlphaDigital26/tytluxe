<?php

namespace App\Filament\Resources\Bookings\Pages;

use App\Filament\Resources\Bookings\BookingResource;
use App\Support\HotelBookingStatus;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListBookings extends ListRecords
{
    protected static string $resource = BookingResource::class;

    public function getSubheading(): ?string
    {
        return 'Every hotel booked on your website. Open a booking to see what its status means and what to do, or use "More" for actions like cancelling or downloading the invoice.';
    }

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\Action::make('download_money')
                ->label('Download money breakup (Excel)')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->tooltip('Guest paid, hotel cost, your earning, GST and payment charges for every confirmed booking in the list below (with its filters and search). Unpaid, failed, cancelled and refunded bookings are left out.')
                ->action(fn () => \App\Filament\Resources\Bookings\HotelMoneyExport::download(
                    $this->getFilteredSortedTableQuery()
                )),
        ];
    }

    public function getTabs(): array
    {
        $base = BookingResource::getEloquentQuery();

        return [
            'all' => Tab::make('All'),
            'attention' => Tab::make('Needs your attention')
                ->icon('heroicon-m-exclamation-triangle')
                ->badge(HotelBookingStatus::applyNeedsAttention(clone $base)->count() ?: null)
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => HotelBookingStatus::applyNeedsAttention($query)),
            'upcoming' => Tab::make('Upcoming check-ins')
                ->modifyQueryUsing(fn (Builder $query) => $query
                    ->whereIn('status', ['confirmed', 'pending_confirmation'])
                    ->whereNull('cancellation_requested_at')
                    ->whereDate('check_in', '>=', today())
                    ->reorder('check_in')),
            'cancelled' => Tab::make('Cancelled & refunded')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', ['cancelled', 'refunded'])),
            'unpaid' => Tab::make('Not completed')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', ['pending_payment', 'payment_failed', 'hold_expired'])),
        ];
    }
}
