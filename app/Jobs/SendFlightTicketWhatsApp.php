<?php

namespace App\Jobs;

use App\Models\Booking;
use App\Services\WhatsApp\OnbbitsWhatsApp;
use App\Support\WhatsAppSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Sends the flight e-ticket to the passenger's WhatsApp once the airline
 * has ticketed the booking. Queued, so the guest's pages never wait on
 * ONBBITS; retried a few times if ONBBITS is down.
 */
class SendFlightTicketWhatsApp implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var int[] seconds between attempts */
    public array $backoff = [60, 300];

    public function __construct(public Booking $booking)
    {
        $this->afterCommit();
    }

    public function handle(OnbbitsWhatsApp $whatsApp): void
    {
        $booking = $this->booking->fresh();
        if (! $booking || ! WhatsAppSettings::ready() || ! $booking->hasETicket()) {
            return;
        }

        $whatsApp->sendFlightTicket($booking);

        $booking->forceFill(['whatsapp_ticket_status' => 'sent', 'whatsapp_ticket_sent_at' => now()])->saveQuietly();
    }

    public function failed(?Throwable $e): void
    {
        $this->booking->forceFill(['whatsapp_ticket_status' => 'failed: '.mb_substr((string) $e?->getMessage(), 0, 200)])->saveQuietly();
    }
}
