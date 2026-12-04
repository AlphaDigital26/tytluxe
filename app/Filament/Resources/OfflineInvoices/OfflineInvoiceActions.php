<?php

namespace App\Filament\Resources\OfflineInvoices;

use App\Mail\OfflineInvoiceMail;
use App\Models\OfflineInvoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Mail;

/** Buttons on an offline invoice: download, email to the customer, cancel. */
class OfflineInvoiceActions
{
    public static function pdf(OfflineInvoice $invoice): string
    {
        return Pdf::loadView('pdf.offline-invoice', ['invoice' => $invoice, 'company' => config('company')])->setPaper('a4', 'portrait')->output();
    }

    public static function download(): Action
    {
        return Action::make('downloadPdf')
            ->label('Download PDF')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->action(fn (OfflineInvoice $record) => response()->streamDownload(fn () => print(self::pdf($record)), $record->fileName()));
    }

    public static function email(): Action
    {
        return Action::make('emailInvoice')
            ->label('Email to customer')
            ->icon('heroicon-o-envelope')
            ->color('primary')
            ->visible(fn (OfflineInvoice $record) => ! $record->isCancelled() && in_array(auth('admin')->user()?->role, \App\Policies\OfflineInvoicePolicy::EDIT_ROLES, true))
            ->modalHeading('Email this invoice')
            ->modalSubmitActionLabel('Send email')
            ->fillForm(fn (OfflineInvoice $record) => ['to' => $record->customer_email])
            ->schema([
                TextInput::make('to')->label('Send to')->email()->required(),
            ])
            ->action(function (array $data, OfflineInvoice $record): void {
                $mail = Mail::to($data['to']);
                $team = config('services.booking_emails.team_copy');
                if (filled($team) && strcasecmp($team, $data['to']) !== 0) {
                    $mail->bcc($team);
                }
                $mail->send(new OfflineInvoiceMail($record));
                $record->update(['emailed_at' => now(), 'customer_email' => $record->customer_email ?: $data['to']]);

                Notification::make()->title('Invoice emailed to '.$data['to'])->success()->send();
            });
    }

    public static function cancel(): Action
    {
        return Action::make('cancelInvoice')
            ->label('Cancel invoice')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->visible(fn (OfflineInvoice $record) => ! $record->isCancelled() && in_array(auth('admin')->user()?->role, \App\Policies\OfflineInvoicePolicy::EDIT_ROLES, true))
            ->modalHeading('Cancel this invoice?')
            ->modalDescription('The invoice keeps its number (so the numbering has no gaps) and its PDF is marked CANCELLED. It can\'t be edited afterwards. Make a new invoice if something needs correcting.')
            ->modalSubmitActionLabel('Yes, cancel invoice')
            ->schema([
                TextInput::make('reason')->label('Reason (printed on the invoice)')->maxLength(200)->placeholder('e.g. Customer cancelled the trip'),
            ])
            ->action(function (array $data, OfflineInvoice $record, $livewire) {
                $record->update(['cancelled_at' => now(), 'cancel_reason' => $data['reason'] ?? null]);
                Notification::make()->title('Invoice '.$record->number.' cancelled')->success()->send();

                // Leave the edit page: a cancelled invoice is read-only.
                if ($livewire instanceof \Filament\Resources\Pages\EditRecord) {
                    return redirect(OfflineInvoiceResource::getUrl('view', ['record' => $record]));
                }
            });
    }
}
