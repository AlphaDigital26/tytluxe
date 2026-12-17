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

    // Where package enquiries are sent on WhatsApp (packages are booked offline).
    'package_enquiry_whatsapp' => 'https://wa.me/91'.env('PACKAGE_ENQUIRY_WHATSAPP', '9875073788'),

    // The Contact page's own WhatsApp number (other pages still use 'whatsapp').
    'contact_whatsapp_display' => '+91 '.substr($contactWa = env('COMPANY_CONTACT_WHATSAPP', '9274889846'), 0, 5).' '.substr($contactWa, 5),
    'contact_whatsapp' => 'https://wa.me/91'.$contactWa,

    'email' => env('COMPANY_EMAIL', 'takeyourtrip7@gmail.com'),
    'gstin' => env('COMPANY_GSTIN', '24ABAFT6627K1ZZ'),

    'address_line1' => 'Cabin No - 9, 4th Floor, Surana Supremus,',
    'address_line2' => 'Near Safal Square, Vesu, Surat 395007',
    'address' => 'Cabin No - 9, 4th Floor, Surana Supremus, Near Safal Square, Vesu, Surat 395007',

    'hours' => 'Mon–Sat, 10AM–7PM',

    // Packages are not paid for on the website (founder, 2026-12-16):
    // every package shows "Get Quote" (WhatsApp) and the checkout is closed,
    // whatever a package's own "book online" switch says.
    'package_online_booking' => (bool) env('PACKAGE_ONLINE_BOOKING', false),
];
