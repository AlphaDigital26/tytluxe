<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'tripjack' => [
        'api_key' => env('TRIPJACK_API_KEY'),
        // The hotel page opens without waiting for TripJack; its rooms and
        // prices are fetched right after (HotelController::hotelRooms), so a
        // slow TripJack answer never holds a PHP worker for the whole page.
        'defer_hotel_rates' => (bool) env('TRIPJACK_DEFER_HOTEL_RATES', true),
        // A hotel search not priced yet shows a "Searching" screen at once
        // while TripJack is asked, instead of a blank page (pages.hotels-searching).
        'search_screen' => (bool) env('TRIPJACK_SEARCH_SCREEN', true),
        // Must be explicitly set to "production" in .env to hit TripJack's live
        // hosts — defaults to "test" so a forgotten/unset env var can never
        // accidentally start charging against production inventory. Per-URL
        // env vars (TRIPJACK_HMS_BASE_URL etc.) still override this if set,
        // for local overrides that don't fit the test/production split.
        'env' => env('TRIPJACK_ENV', 'test'),
        'hms_base_url' => env('TRIPJACK_HMS_BASE_URL', env('TRIPJACK_ENV', 'test') === 'production'
            ? 'https://hms-search.tripjack.com/hms/v3'
            : 'https://apitest-hms.tripjack.com/hms/v3'),
        'booker_base_url' => env('TRIPJACK_BOOKER_BASE_URL', env('TRIPJACK_ENV', 'test') === 'production'
            ? 'https://hotel-booker.tripjack.com/oms/v3'
            : 'https://apitest-hotel-booker.tripjack.com/oms/v3'),
        'booker_v1_base_url' => env('TRIPJACK_BOOKER_V1_BASE_URL', env('TRIPJACK_ENV', 'test') === 'production'
            ? 'https://hotel-booker.tripjack.com/oms/v1'
            : 'https://apitest-hotel-booker.tripjack.com/oms/v1'),
        'nationality_base_url' => env('TRIPJACK_NATIONALITY_BASE_URL', env('TRIPJACK_ENV', 'test') === 'production'
            ? 'https://hms-search.tripjack.com/hms/v3'
            : 'https://apitest-hms.tripjack.com/hms/v3'),
        // 60s (not 30s) — a domestic Multi-City search (2-6 legs) can take
        // ~30s on its own against TripJack's sandbox; a shorter timeout was
        // causing spurious TripJackTimeoutExceptions on real, successful
        // searches. Shared with the hotel client too (same config key).
        'timeout' => env('TRIPJACK_TIMEOUT', 60),
        'connect_timeout' => env('TRIPJACK_CONNECT_TIMEOUT', 5),
        'retry_times' => env('TRIPJACK_RETRY_TIMES', 3),
        'retry_sleep_ms' => env('TRIPJACK_RETRY_SLEEP_MS', 200),

        // Flights API v2.0 — separate base host structure from Hotels
        // (apitest.tripjack.com / tripjack.com, no hms-/booker- prefixes),
        // same apikey header + TRIPJACK_ENV switch.
        'flight' => [
            'fms_base_url' => env('TRIPJACK_FLIGHT_FMS_BASE_URL', env('TRIPJACK_ENV', 'test') === 'production'
                ? 'https://tripjack.com/fms/v1'
                : 'https://apitest.tripjack.com/fms/v1'),
            'oms_base_url' => env('TRIPJACK_FLIGHT_OMS_BASE_URL', env('TRIPJACK_ENV', 'test') === 'production'
                ? 'https://tripjack.com/oms/v1'
                : 'https://apitest.tripjack.com/oms/v1'),
            // tripjack:health-check alerts admins when the TripJack account's
            // totalBalance (User Detail API) drops below this, in INR.
            'low_balance_alert' => (float) env('TRIPJACK_LOW_BALANCE_ALERT', 25000),
            // UAT certification (doc "Log Format Rules"): writes every flight
            // request and its raw response as separate, unmodified JSON files
            // under storage/logs/tripjack-cert/. Ignored when TRIPJACK_ENV is
            // production — those files hold full passenger data.
            'cert_logs' => (bool) env('TRIPJACK_CERT_LOGS', false),
            'cert_log_path' => env('TRIPJACK_CERT_LOG_PATH', storage_path('logs/tripjack-cert')),
        ],

        // Cabs API v2 (TripJack Cabs API documentation v2.0). Same API key and
        // TRIPJACK_ENV switch. The doc lists the live domain as tripjack.com;
        // TRIPJACK_CAB_BASE_URL overrides it once TripJack confirms the live host.
        'cab' => [
            'base_url' => env('TRIPJACK_CAB_BASE_URL', env('TRIPJACK_ENV', 'test') === 'production'
                ? 'https://tripjack.com'
                : 'https://apitest-cabs.tripjack.com'),
            // Our TripJack agent details, sent on every cab booking
            // (agentId / agentEmail / agentPhone in the Booking API) and the
            // user whose TripJack wallet pays for it (Payment API payUserId).
            'agent_id' => env('TRIPJACK_CAB_AGENT_ID'),
            'agent_email' => env('TRIPJACK_CAB_AGENT_EMAIL'),
            'agent_phone' => env('TRIPJACK_CAB_AGENT_PHONE'),
        ],

        // TripSafe travel insurance API v2.0 (base path /insurance/v2). Same
        // API key and TRIPJACK_ENV switch. The policy is paid from our TripJack
        // wallet in the booking call itself, so it needs our TripJack user ID
        // (payUserId) — the same one the cab wallet payments use, unless set.
        'insurance' => [
            'base_url' => env('TRIPJACK_INSURANCE_BASE_URL', env('TRIPJACK_ENV', 'test') === 'production'
                ? 'https://tripjack.com/insurance/v2'
                : 'https://apitest.tripjack.com/insurance/v2'),
            'pay_user_id' => env('TRIPJACK_INSURANCE_PAY_USER_ID', env('TRIPJACK_CAB_AGENT_ID')),
        ],

        // Live TripJack, used per product once the admin turns its switch on
        // (App\Support\TripJackMode, admin page "TripJack Live Switch").
        // Same paths as above, so TripJackMode::value() can pick either.
        'live' => [
            'api_key' => env('TRIPJACK_LIVE_API_KEY'),
            // Live web addresses: TripJack confirms these with the live key, so
            // each one can be set in .env without a code change.
            'hms_base_url' => env('TRIPJACK_LIVE_HMS_BASE_URL', 'https://hms-search.tripjack.com/hms/v3'),
            'booker_base_url' => env('TRIPJACK_LIVE_BOOKER_BASE_URL', 'https://hotel-booker.tripjack.com/oms/v3'),
            'booker_v1_base_url' => env('TRIPJACK_LIVE_BOOKER_V1_BASE_URL', 'https://hotel-booker.tripjack.com/oms/v1'),
            'nationality_base_url' => env('TRIPJACK_LIVE_NATIONALITY_BASE_URL', env('TRIPJACK_LIVE_HMS_BASE_URL', 'https://hms-search.tripjack.com/hms/v3')),
            'flight' => [
                'fms_base_url' => env('TRIPJACK_LIVE_FLIGHT_FMS_BASE_URL', 'https://tripjack.com/fms/v1'),
                'oms_base_url' => env('TRIPJACK_LIVE_FLIGHT_OMS_BASE_URL', 'https://tripjack.com/oms/v1'),
            ],
            'cab' => [
                'base_url' => env('TRIPJACK_LIVE_CAB_BASE_URL', 'https://tripjack.com'),
                // The live TripJack account's user ID, if it differs from the test one.
                'agent_id' => env('TRIPJACK_LIVE_CAB_AGENT_ID', env('TRIPJACK_CAB_AGENT_ID')),
                'agent_email' => env('TRIPJACK_CAB_AGENT_EMAIL'),
                'agent_phone' => env('TRIPJACK_CAB_AGENT_PHONE'),
            ],
            'insurance' => [
                'base_url' => env('TRIPJACK_LIVE_INSURANCE_BASE_URL', 'https://tripjack.com/insurance/v2'),
                'pay_user_id' => env('TRIPJACK_LIVE_INSURANCE_PAY_USER_ID', env('TRIPJACK_LIVE_CAB_AGENT_ID', env('TRIPJACK_INSURANCE_PAY_USER_ID', env('TRIPJACK_CAB_AGENT_ID')))),
            ],
        ],
    ],

    'razorpay' => [
        'key_id' => env('RAZORPAY_KEY_ID'),
        'key_secret' => env('RAZORPAY_KEY_SECRET'),
        'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
    ],

    // Every guest booking email (BookingUpdateMail) is also sent here as a
    // hidden copy, so the team sees each confirmation, cancellation and
    // refund as it happens. Empty = no copy.
    // reply_to: where a guest's "Reply" goes — the emails are sent from a
    // noreply address, so replies would otherwise be lost. Empty = none.
    'booking_emails' => [
        'team_copy' => env('BOOKING_TEAM_EMAIL', 'takeyourtrip7@gmail.com'),
        'reply_to' => env('BOOKING_REPLY_TO', 'takeyourtrip7@gmail.com'),
    ],

    // Meilisearch: the search engine behind the hotel search box (typos,
    // short words). Empty host = not used; the box then searches MySQL as
    // before. If it stops answering, the box falls back to MySQL by itself.
    'meilisearch' => [
        'host' => env('MEILISEARCH_HOST'),
        'key' => env('MEILISEARCH_KEY'),
        'prefix' => env('MEILISEARCH_PREFIX', 'tyt_'),
    ],

];
