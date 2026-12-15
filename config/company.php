<?php

/*
 * TYT Luxe's own contact and business details: one place for every page,
 * email and PDF (shared with all views as $company — see AppServiceProvider).
 * Change a number or address here, not in the views. Each can be overridden
 * in .env, e.g. for a test server.
 */

$phone = env('COMPANY_PHONE', '9875073788'); // 10 digits, no country code

return [
    'name' => 'TYT Luxe',
    'legal_name' => env('COMPANY_LEGAL_NAME', 'TYT Luxe (Take Your Trip)'),

    // "+91 98750 73788" for display, "98750 73788" short, "+919875073788"
    // for tel: links, "919875073788" for wa.me links.
    'phone' => '+91 '.substr($phone, 0, 5).' '.substr($phone, 5),
    'phone_short' => substr($phone, 0, 5).' '.substr($phone, 5),
    'phone_tel' => '+91'.$phone,
    'whatsapp' => 'https://wa.me/91'.$phone,

    // The Contact page's own WhatsApp number (other pages still use 'whatsapp').
    'contact_whatsapp_display' => '+91 '.substr($contactWa = env('COMPANY_CONTACT_WHATSAPP', '9274889846'), 0, 5).' '.substr($contactWa, 5),
    'contact_whatsapp' => 'https://wa.me/91'.$contactWa,

    'email' => env('COMPANY_EMAIL', 'takeyourtrip7@gmail.com'),
    'gstin' => env('COMPANY_GSTIN', '24ABAFT6627K1ZZ'),

    'address_line1' => 'Surana Supremus, 4th Floor, Cabin No - 9,',
    'address_line2' => 'Near Safal Square, Vesu, Surat 394518, Gujarat',
    'address' => 'Surana Supremus, 4th Floor, Cabin No - 9, Near Safal Square, Vesu, Surat 394518',

    'hours' => 'Mon–Sat, 10AM–7PM',
];
