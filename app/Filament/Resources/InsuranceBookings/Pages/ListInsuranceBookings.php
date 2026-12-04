<?php

namespace App\Filament\Resources\InsuranceBookings\Pages;

use App\Filament\Resources\InsuranceBookings\InsuranceBookingResource;
use App\Support\InsuranceBookingStatus;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListInsuranceBookings extends ListRecords
{
    protected static string $resource = InsuranceBookingResource::class;

    public function getSubheading(): ?string
    {
        return 'Every travel insurance policy bought on your website. Open one to see what its status means and what to do.';
    }

    public function getTabs(): array
    {
        $base = InsuranceBookingResource::getEloquentQuery();

        return [
            'all' => Tab::make('All'),
            'attention' => Tab::make('Needs your attention')
                ->icon('heroicon-m-exclamation-triangle')
                ->badge(InsuranceBookingStatus::applyNeedsAttention(clone $base)->count() ?: null)
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => InsuranceBookingStatus::applyNeedsAttention($query)),
            'active' => Tab::make('Active cover')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'confirmed')
                    ->whereDate('check_out', '>=', today())->reorder('check_in')),
            'cancelled' => Tab::make('Cancelled & refunded')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', ['cancelled', 'refunded'])),
            'unpaid' => Tab::make('Not completed')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', ['pending_payment', 'payment_failed'])),
        ];
    }
}
