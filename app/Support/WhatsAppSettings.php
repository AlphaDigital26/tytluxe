<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * WhatsApp ticket messages (sent through ONBBITS), set from the admin's
 * Settings → WhatsApp page. The API token is stored encrypted.
 */
class WhatsAppSettings
{
    public const DEFAULT_CAMPAIGN = 'Flight Ticket';

    public const DEFAULT_SENDER_NAME = 'TAKE YOUR TRIP';

    public const DEFAULT_HOTEL_INVOICE_CAMPAIGN = 'Hotel Invoice';

    public const DEFAULT_FLIGHT_INVOICE_CAMPAIGN = 'Flight Invoice';

    public static function enabled(): bool
    {
        return Setting::get('whatsapp.enabled') === '1';
    }

    public static function token(): ?string
    {
        $stored = Setting::get('whatsapp.token');
        if (blank($stored)) {
            return null;
        }

        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return null;
        }
    }

    /** ONBBITS API campaign that uses the flight_ticket template. */
    public static function ticketCampaign(): string
    {
        return (string) (Setting::get('whatsapp.ticket_campaign') ?: self::DEFAULT_CAMPAIGN);
    }

    /** "userName" in the ONBBITS request — the project name. */
    public static function senderName(): string
    {
        return (string) (Setting::get('whatsapp.sender_name') ?: self::DEFAULT_SENDER_NAME);
    }

    /** Invoices of website hotel and flight bookings go out on WhatsApp too (own switch). */
    public static function invoicesEnabled(): bool
    {
        return Setting::get('whatsapp.invoices_enabled') === '1';
    }

    /** ONBBITS API campaign that uses the hotel_invoice template. */
    public static function hotelInvoiceCampaign(): string
    {
        return (string) (Setting::get('whatsapp.hotel_invoice_campaign') ?: self::DEFAULT_HOTEL_INVOICE_CAMPAIGN);
    }

    /** ONBBITS API campaign that uses the flight_invoice template. */
    public static function flightInvoiceCampaign(): string
    {
        return (string) (Setting::get('whatsapp.flight_invoice_campaign') ?: self::DEFAULT_FLIGHT_INVOICE_CAMPAIGN);
    }

    /** Invoices switched on and a token saved (independent of the e-ticket switch). */
    public static function invoicesReady(): bool
    {
        return self::invoicesEnabled() && filled(self::token());
    }

    /** Switched on and a token saved. */
    public static function ready(): bool
    {
        return self::enabled() && filled(self::token());
    }

    /** @param  array{enabled: bool, ticket_campaign: string, sender_name: string, token?: ?string}  $values  token: null/blank keeps the saved one */
    public static function save(array $values): void
    {
        Setting::set('whatsapp.enabled', $values['enabled'] ? '1' : '0');
        Setting::set('whatsapp.ticket_campaign', trim($values['ticket_campaign']) ?: self::DEFAULT_CAMPAIGN);
        Setting::set('whatsapp.sender_name', trim($values['sender_name']) ?: self::DEFAULT_SENDER_NAME);
        if (array_key_exists('invoices_enabled', $values)) {
            Setting::set('whatsapp.invoices_enabled', $values['invoices_enabled'] ? '1' : '0');
        }
        if (array_key_exists('hotel_invoice_campaign', $values)) {
            Setting::set('whatsapp.hotel_invoice_campaign', trim((string) $values['hotel_invoice_campaign']) ?: self::DEFAULT_HOTEL_INVOICE_CAMPAIGN);
        }
        if (array_key_exists('flight_invoice_campaign', $values)) {
            Setting::set('whatsapp.flight_invoice_campaign', trim((string) $values['flight_invoice_campaign']) ?: self::DEFAULT_FLIGHT_INVOICE_CAMPAIGN);
        }
        if (filled($values['token'] ?? null)) {
            Setting::set('whatsapp.token', Crypt::encryptString(trim($values['token'])));
        }
    }
}
