<?php

namespace App\Filament\Resources\OfflineInvoices\Pages;

use App\Filament\Resources\OfflineInvoices\OfflineInvoiceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListOfflineInvoices extends ListRecords
{
    protected static string $resource = OfflineInvoiceResource::class;

    public function getSubheading(): ?string
    {
        return 'Invoices for hotels and flights you book for customers outside the website (by phone or WhatsApp). Fill in the details and download or email the invoice.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New offline invoice'),
        ];
    }
}
