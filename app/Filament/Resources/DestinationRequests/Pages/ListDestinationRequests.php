<?php

namespace App\Filament\Resources\DestinationRequests\Pages;

use App\Filament\Resources\DestinationRequests\DestinationRequestResource;
use Filament\Resources\Pages\ListRecords;

class ListDestinationRequests extends ListRecords
{
    protected static string $resource = DestinationRequestResource::class;

    protected ?string $subheading = 'Places guests searched for but could not find ("Let us know" in the hotel search). Most-asked first. Add the place under Hotel Regions or Destinations, then mark it done.';
}
