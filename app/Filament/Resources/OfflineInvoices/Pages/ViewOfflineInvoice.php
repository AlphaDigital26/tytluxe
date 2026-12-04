<?php

namespace App\Filament\Resources\OfflineInvoices\Pages;

use App\Filament\Resources\OfflineInvoices\OfflineInvoiceActions;
use App\Filament\Resources\OfflineInvoices\OfflineInvoiceResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

/** Read-only invoice: for staff who can't edit, and for cancelled invoices. */
class ViewOfflineInvoice extends ViewRecord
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
            EditAction::make()->visible(fn () => ! $this->record->isCancelled() && OfflineInvoiceResource::canEdit($this->record)),
            OfflineInvoiceActions::cancel(),
        ];
    }
}
