<?php

namespace App\Mail;

use App\Models\Enquiry;
use App\Models\Package;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells the team about a new package enquiry (packages are booked offline). */
class PackageEnquiryMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Enquiry $enquiry)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'New package enquiry ENQ-'.$this->enquiry->id.' — '.($this->package()?->title ?? 'Package'),
            replyTo: filled($this->enquiry->email) ? [new Address($this->enquiry->email, $this->enquiry->name)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.package_enquiry', with: [
            'enquiry' => $this->enquiry,
            'package' => $this->package(),
        ]);
    }

    protected function package(): ?Package
    {
        return Package::find($this->enquiry->reference_id);
    }
}
