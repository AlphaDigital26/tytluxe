<?php

namespace App\Http\Controllers;

use App\Models\Booking;

class BookingDocumentController extends Controller
{
    /**
     * Streams a PDF invoice for a booking. Gated to bookings that actually
     * had a payment captured at some point (pending_payment/payment_failed
     * never did) — an invoice for money that was never taken doesn't mean
     * anything.
     */
    public function downloadInvoice($reference)
    {
        $booking = Booking::with(['hotel.destination', 'roomType', 'travelers'])->where('reference', $reference)->firstOrFail();

        if ($booking->user_id !== auth()->id()) {
            abort(403);
        }

        if (! $booking->hasInvoice()) {
            abort(404);
        }

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.invoice', compact('booking'))
            ->setPaper('a4', 'portrait');

        return $pdf->download($booking->invoiceFileName());
    }

    /**
     * The invoice for the WhatsApp message (hotel_invoice / flight_invoice):
     * WhatsApp downloads it from this link, so it has no login; the route's
     * signature and expiry protect it.
     */
    public function whatsAppInvoice($reference)
    {
        $booking = Booking::with(['hotel.destination', 'roomType', 'travelers'])->where('reference', $reference)->firstOrFail();
        abort_unless($booking->hasInvoice(), 404);

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.invoice', compact('booking'))
            ->setPaper('a4', 'portrait')
            ->stream($booking->invoiceFileName());
    }

    /**
     * The e-ticket for the WhatsApp message: WhatsApp downloads it from this
     * link, so it has no login — the route's signature and expiry protect it.
     */
    public function whatsAppETicket($reference)
    {
        $booking = Booking::where('reference', $reference)->firstOrFail();
        abort_unless($booking->hasETicket(), 404);

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.e-ticket', compact('booking'))
            ->setPaper('a4', 'portrait')
            ->stream("e-ticket-{$booking->reference}.pdf");
    }

    /**
     * Streams the flight e-ticket (PNR, flights, terminals, baggage and each
     * passenger's ticket number) once the airline has ticketed the booking.
     */
    public function downloadETicket($reference)
    {
        $booking = Booking::where('reference', $reference)->firstOrFail();

        if ($booking->user_id !== auth()->id()) {
            abort(403);
        }

        if (! $booking->hasETicket()) {
            // Usually the airline's PNR hasn't arrived yet (it follows a
            // minute or so after payment): say so rather than "not found".
            abort_unless($booking->vertical === 'flight', 404);

            return redirect()->route('hotel.booking.confirmation', $booking->reference)->with('booking_error', match (true) {
                $booking->cancellation_requested_at !== null || $booking->status === 'cancelled' => 'This booking has been cancelled, so there is no e-ticket for it.',
                $booking->status === 'confirmed' => 'Your e-ticket will be ready in a few minutes, as soon as the airline confirms the PNR. Please refresh this page shortly.',
                default => 'The e-ticket is available once the booking is confirmed.',
            });
        }

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.e-ticket', compact('booking'))
            ->setPaper('a4', 'portrait')
            ->download("e-ticket-{$booking->reference}.pdf");
    }
}
