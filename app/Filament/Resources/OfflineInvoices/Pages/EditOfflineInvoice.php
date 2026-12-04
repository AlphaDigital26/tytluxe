<?php

namespace App\Filament\Resources\OfflineInvoices\Pages;

use App\Filament\Resources\OfflineInvoices\OfflineInvoiceActions;
use App\Filament\Resources\OfflineInvoices\OfflineInvoiceResource;
use Filament\Resources\Pages\EditRecord;

class EditOfflineInvoice extends EditRecord
{
    protected static string $resource = OfflineInvoiceResource::class;

    public function getTitle(): string
    {
        return 'Invoice '.$this->record->number;
    }

    public function getSubheading(): ?string
    {
        return $this->record->isCancelled()
            ? 'This invoice was cancelled on '.$this->record->cancelled_at->format('j M Y').' and can\'t be changed.'
            : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            OfflineInvoiceActions::download(),
            OfflineInvoiceActions::email(),
            OfflineInvoiceActions::cancel(),
        ];
    }

    /** A cancelled invoice is read-only. */
    protected function getFormActions(): array
    {
        return $this->record->isCancelled() ? [] : parent::getFormActions();
    }
}
