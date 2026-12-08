<?php

namespace App\Filament\Resources\Destinations\Pages;

use App\Filament\Resources\Destinations\DestinationResource;
use Filament\Resources\Pages\CreateRecord;

class CreateDestination extends CreateRecord
{
    protected static string $resource = DestinationResource::class;

    // One clear Save button — no "Create & create another".
    protected static bool $canCreateAnother = false;

    // Hotels are not pulled in here: they come in through Hotel Regions
    // (admin → Hotels → Hotel Regions), which also creates their cities.

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
