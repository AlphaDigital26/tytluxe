<?php

namespace App\Filament\Resources\HotelRegions\Pages;

use App\Filament\Resources\HotelRegions\HotelRegionResource;
use Filament\Resources\Pages\CreateRecord;

class CreateHotelRegion extends CreateRecord
{
    protected static string $resource = HotelRegionResource::class;

    protected static bool $canCreateAnother = false;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['country_name'] = $data['type'] === 'country' ? $data['name'] : 'INDIA';
        $data['tripjack_region_id'] = $data['type'] === 'state'
            ? \App\Models\TripjackCity::where('region_type', 'PROVINCE_STATE')->where('country_name', 'INDIA')
                ->where('city_name', $data['name'])->value('city_region_id')
            : null;

        return $data;
    }

    protected function afterCreate(): void
    {
        $this->record->startSync();
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
