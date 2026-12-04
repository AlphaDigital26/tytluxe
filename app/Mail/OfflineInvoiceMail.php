<?php

namespace App\Mail;

use App\Models\OfflineInvoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Sends an offline (team-booked) invoice to the customer, PDF attached. */
class OfflineInvoiceMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public OfflineInvoice $invoice)
    {
    }

    public function envelope(): Envelope
    {
        $replyTo = config('services.booking_emails.reply_to');

        return new Envelope(
            subject: 'Your invoice '.$this->invoice->number.' — '.config('company.name'),
            replyTo: filled($replyTo) ? [new Address($replyTo, config('company.name'))] : [],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.offline_invoice');
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        $invoice = $this->invoice;

        return [
            Attachment::fromData(fn () => Pdf::loadView('pdf.offline-invoice', ['invoice' => $invoice, 'company' => config('company')])->setPaper('a4', 'portrait')->output(), $invoice->fileName())
                ->withMime('application/pdf'),
        ];
    }
}
