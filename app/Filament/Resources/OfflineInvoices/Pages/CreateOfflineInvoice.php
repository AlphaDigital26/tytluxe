<?php

namespace App\Filament\Resources\OfflineInvoices\Pages;

use App\Filament\Resources\OfflineInvoices\OfflineInvoiceResource;
use Filament\Resources\Pages\CreateRecord;

class CreateOfflineInvoice extends CreateRecord
{
    protected static string $resource = OfflineInvoiceResource::class;

    protected static ?string $title = 'New offline invoice';

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = auth('admin')->id();

        return $data;
    }

    /** After saving, open the invoice so it can be downloaded or emailed straight away. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Invoice '.$this->getRecord()->number.' created — download or email it from the top of the page';
    }
}
