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
        if (filled($values['token'] ?? null)) {
            Setting::set('whatsapp.token', Crypt::encryptString(trim($values['token'])));
        }
    }
}
