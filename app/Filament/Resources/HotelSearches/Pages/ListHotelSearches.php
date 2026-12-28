<?php

namespace App\Filament\Resources\HotelSearches\Pages;

use App\Filament\Resources\HotelSearches\HotelSearchResource;
use Filament\Resources\Pages\ListRecords;

class ListHotelSearches extends ListRecords
{
    protected static string $resource = HotelSearchResource::class;

    protected ?string $subheading = 'What guests type in the hotel search box and what it opened. "Found nothing" shows places guests want that we don\'t have yet: add the city, or check its spelling. The places and hotels opened most move up in the search box. Each guest\'s same search counts once in 30 minutes.';
}
