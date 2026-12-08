<?php

namespace App\Filament\Resources\HotelRegions\Pages;

use App\Filament\Resources\HotelRegions\HotelRegionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListHotelRegions extends ListRecords
{
    protected static string $resource = HotelRegionResource::class;

    protected ?string $subheading = 'Add an Indian state or a country: all its TripJack hotels and cities come onto the website by themselves and stay up to date. Switch a region, city (Destinations) or hotel off to hide it.';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Add State or Country')];
    }
}
