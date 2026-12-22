<?php

namespace App\Filament\Resources\Hotels\Pages;

use App\Filament\Resources\Hotels\HotelResource;
use Filament\Actions\CreateAction;
use App\Filament\Resources\Hotels\Tables\HotelsTable;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

class ListHotels extends ListRecords
{
    protected static string $resource = HotelResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    /**
     * One tab per home page collection ("Find Your Perfect Stay" tiles), so
     * the admin sees at a glance which hotels each tile shows.
     */
    public function getTabs(): array
    {
        $counts = \App\Models\Hotel::query()->selectRaw('category, count(*) as n')->groupBy('category')->pluck('n', 'category');
        $tabs = ['all' => Tab::make('All hotels')];
        foreach (HotelsTable::COLLECTIONS as $key => $label) {
            $tabs[$key] = Tab::make($label)
                ->badge((int) ($counts[$key] ?? 0))
                ->modifyQueryUsing(fn ($query) => $query->where('category', $key));
        }
        $tabs['none'] = Tab::make('Not in a collection')
            ->badge((int) ($counts[''] ?? 0))
            ->modifyQueryUsing(fn ($query) => $query->whereNull('category'));

        return $tabs;
    }

    protected function getFooterWidgets(): array
    {
        return [
            \App\Filament\Resources\Hotels\Widgets\DraftHotelWidget::class,
        ];
    }
}
