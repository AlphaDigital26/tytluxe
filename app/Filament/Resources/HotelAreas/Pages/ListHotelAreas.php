<?php

namespace App\Filament\Resources\HotelAreas\Pages;

use App\Filament\Resources\HotelAreas\HotelAreaResource;
use Filament\Resources\Pages\ListRecords;

class ListHotelAreas extends ListRecords
{
    protected static string $resource = HotelAreaResource::class;

    protected ?string $subheading = 'Areas and landmarks guests can search hotels near (e.g. "Delhi Aerocity", "Baga Beach"). Found automatically from OpenStreetMap around each city\'s hotels, refreshed monthly. Shown in the search box when at least 5 hotels are within 5 km. Hide any that are wrong.';
}
