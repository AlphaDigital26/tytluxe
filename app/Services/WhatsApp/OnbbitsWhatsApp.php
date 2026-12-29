<?php

namespace App\Services\WhatsApp;

use App\Models\Booking;
use App\Services\FlightBookingService;
use App\Support\WhatsAppSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use RuntimeException;

/**
 * Sends WhatsApp template messages through ONBBITS (api.onbbits.io), the
 * WhatsApp Business API provider. Each message goes through an "API
 * campaign" set up in ONBBITS, tied to an approved Meta template.
 *
 * flight_ticket template: document header (the e-ticket PDF) and body
 *   {{1}} name, {{2}} PNR, {{3}} from, {{4}} to, {{5}} date.
 * hotel_invoice template: document header (the invoice PDF) and body
 *   {{1}} name, {{2}} hotel, {{3}} booking reference, {{4}} check-in,
 *   {{5}} check-out, {{6}} amount paid (the template prints the ₹).
 * flight_invoice template: document header (the invoice PDF) and body
 *   {{1}} name, {{2}} booking reference, {{3}} from, {{4}} to, {{5}} date,
 *   {{6}} amount paid.
 */
class OnbbitsWhatsApp
{
    public const ENDPOINT = 'https://api.onbbits.io/api/campaigns/send';

    /** How long the e-ticket link in the message keeps working. */
    public const LINK_DAYS = 30;

    /**
     * Sends the e-ticket to the booking's contact number.
     *
     * @throws RuntimeException when not set up, nothing to send, or ONBBITS refuses
     */
    public function sendFlightTicket(Booking $booking, ?string $toNumber = null): void
    {
        $token = WhatsAppSettings::token();
        if (blank($token)) {
            throw new RuntimeException('WhatsApp is not set up: add the ONBBITS API token in Settings → WhatsApp.');
        }
        if (! $booking->hasETicket()) {
            throw new RuntimeException('This booking has no e-ticket yet.');
        }

        $to = $toNumber ?? $booking->guest_phone;
        if (blank($to)) {
            throw new RuntimeException('The booking has no mobile number.');
        }

        $this->send($token, [
            'campaignName' => WhatsAppSettings::ticketCampaign(),
            'destination' => FlightBookingService::e164($to),
            'userName' => WhatsAppSettings::senderName(),
            'components' => [
                ['type' => 'header', 'parameters' => [[
                    'type' => 'document',
                    'document' => [
                        'link' => self::eTicketLink($booking),
                        'filename' => "e-ticket-{$booking->reference}.pdf",
                    ],
                ]]],
                ['type' => 'body', 'parameters' => array_map(
                    fn (string $v) => ['type' => 'text', 'text' => $v],
                    self::ticketValues($booking),
                )],
            ],
        ], $booking);
    }

    /**
     * Sends a website hotel or flight booking's invoice to its contact number.
     *
     * @throws RuntimeException when not set up, nothing to send, or ONBBITS refuses
     */
    public function sendInvoice(Booking $booking, ?string $toNumber = null): void
    {
        $token = WhatsAppSettings::token();
        if (blank($token)) {
            throw new RuntimeException('WhatsApp is not set up: add the ONBBITS API token in Settings → WhatsApp.');
        }
        if (! in_array($booking->vertical, ['hotel', 'flight'], true)) {
            throw new RuntimeException('Only hotel and flight invoices are sent on WhatsApp.');
        }
        if (! $booking->hasInvoice()) {
            throw new RuntimeException('This booking has no invoice yet (nothing paid).');
        }

        $to = $toNumber ?? $booking->guest_phone;
        if (blank($to)) {
            throw new RuntimeException('The booking has no mobile number.');
        }

        $this->send($token, [
            'campaignName' => $booking->vertical === 'hotel' ? WhatsAppSettings::hotelInvoiceCampaign() : WhatsAppSettings::flightInvoiceCampaign(),
            'destination' => FlightBookingService::e164($to),
            'userName' => WhatsAppSettings::senderName(),
            'components' => [
                ['type' => 'header', 'parameters' => [[
                    'type' => 'document',
                    'document' => [
                        'link' => self::invoiceLink($booking),
                        'filename' => $booking->invoiceFileName(),
                    ],
                ]]],
                ['type' => 'body', 'parameters' => array_map(
                    fn (string $v) => ['type' => 'text', 'text' => $v],
                    self::invoiceValues($booking),
                )],
            ],
        ], $booking);
    }

    /** A signed link WhatsApp downloads the invoice PDF from: no login needed, expires. */
    public static function invoiceLink(Booking $booking): string
    {
        return URL::temporarySignedRoute('whatsapp.invoice', now()->addDays(self::LINK_DAYS), ['reference' => $booking->reference]);
    }

    /**
     * The 6 body values, in template order (see the class note). The amount
     * is the "Total Paid" printed on the invoice.
     *
     * @return array<int, string>
     */
    public static function invoiceValues(Booking $booking): array
    {
        $paid = number_format((float) ($booking->invoiceTotals()['paid'] ?? $booking->total_amount), 2);
        $day = fn ($d) => $d ? Carbon::parse($d)->format('d M Y') : '-';

        if ($booking->vertical === 'hotel') {
            return [
                self::clean($booking->lead_guest_name ?: 'Guest'),
                self::clean($booking->hotel?->title ?: 'your hotel'),
                self::clean($booking->reference),
                self::clean($day($booking->check_in)),
                self::clean($day($booking->check_out)),
                $paid,
            ];
        }

        [, , $from, $to, $date] = self::ticketValues($booking);

        return [
            self::clean($booking->lead_guest_name ?: 'Traveller'),
            self::clean($booking->reference),
            $from,
            $to,
            $date,
            $paid,
        ];
    }

    /** A signed link WhatsApp downloads the PDF from — no login needed, expires. */
    public static function eTicketLink(Booking $booking): string
    {
        return URL::temporarySignedRoute('whatsapp.eticket', now()->addDays(self::LINK_DAYS), ['reference' => $booking->reference]);
    }

    /**
     * The 5 body values, in template order. WhatsApp refuses empty
     * parameters, so each has a fallback.
     *
     * @return array{0: string, 1: string, 2: string, 3: string, 4: string}
     */
    public static function ticketValues(Booking $booking): array
    {
        $legs = $booking->flight_legs ?? [];
        $multi = $booking->flight_journey_type === 'MULTI_CITY';
        $route = explode('-', (string) $booking->flight_route);

        $from = $legs[0]['src'] ?? ($route[0] ?? '');
        $to = $multi ? (end($legs)['dest'] ?? end($route)) : ($legs[0]['dest'] ?? ($route[1] ?? ''));

        $pnr = collect($booking->tripjack_flight_pnr ?? [])->filter()->unique()->implode(', ');
        $date = $booking->flight_departure_date ? Carbon::parse($booking->flight_departure_date)->format('d M, Y - l') : '';

        return [
            self::clean($booking->lead_guest_name ?: 'Traveller'),
            self::clean($pnr ?: $booking->reference),
            self::clean($from ?: '-'),
            self::clean($to ?: '-'),
            self::clean($date ?: '-'),
        ];
    }

    /** Template parameters can't hold new lines, tabs or 4+ spaces in a row. */
    protected static function clean(string $v): string
    {
        return trim(preg_replace('/\s+/', ' ', $v));
    }

    protected function send(string $token, array $payload, Booking $booking): void
    {
        $response = Http::timeout(20)->acceptJson()
            ->post(self::ENDPOINT, ['token' => $token] + $payload);

        $context = ['booking' => $booking->reference, 'status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)];

        if ($response->failed() || $response->json('success') === false || $response->json('status') === 'error') {
            Log::warning('whatsapp_send_failed', $context);
            $message = $response->json('message') ?? $response->json('error') ?? 'HTTP '.$response->status();
            throw new RuntimeException('ONBBITS: '.(is_string($message) ? $message : json_encode($message)));
        }

        Log::info('whatsapp_sent', $context);
    }
}
