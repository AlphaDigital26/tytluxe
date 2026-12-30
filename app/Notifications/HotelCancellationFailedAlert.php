<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A guest tried to cancel a hotel booking online and TripJack refused or
 * did not answer: nothing was cancelled or refunded, so staff follow it up
 * (Bookings → the booking → Cancel & Refund, or TripJack support).
 */
class HotelCancellationFailedAlert extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $bookingId,
        public string $reference,
        public string $tripjackBookingId,
        public string $hotel,
        public string $reason,
    ) {}

    public static function for(Booking $booking, string $reason): self
    {
        return new self($booking->id, (string) $booking->reference, (string) $booking->tripjack_booking_id, (string) ($booking->hotel?->title ?? 'Hotel'), $reason);
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    private function url(): string
    {
        return url('/tyt-console/bookings/'.$this->bookingId);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Hotel cancellation failed: {$this->reference}")
            ->greeting('A guest could not cancel online')
            ->line("Booking {$this->reference} ({$this->hotel}), TripJack booking {$this->tripjackBookingId}.")
            ->line("TripJack's answer: {$this->reason}")
            ->line('Nothing was cancelled or refunded. Please contact the guest, then cancel it from the admin (Cancel & Refund) or ask TripJack support.')
            ->action('Open the booking', $this->url());
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => "Hotel cancellation failed: {$this->reference}",
            'body' => "{$this->hotel} (TripJack {$this->tripjackBookingId}). TripJack: {$this->reason}. Nothing was cancelled or refunded — contact the guest.",
            'booking_id' => $this->bookingId,
            'url' => $this->url(),
        ];
    }
}
