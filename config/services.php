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

    'paystack' => [
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
        'public_key' => env('PAYSTACK_PUBLIC_KEY'),
        // Used only when the Apps manager switches app payments to test.
        'test_secret_key' => env('PAYSTACK_TEST_SECRET_KEY'),
        'test_public_key' => env('PAYSTACK_TEST_PUBLIC_KEY'),
    ],

    // Sign in with Google / Apple: the app ids a token may be issued for.
    // Google: the OAuth client ids (iOS, Android, web), comma-separated.
    // Apple: the app bundle ids.
    'google' => [
        'client_ids' => array_filter(array_map('trim', explode(',', (string) env('GOOGLE_CLIENT_IDS', '')))),
    ],
    'apple' => [
        'client_ids' => array_filter(array_map('trim', explode(',', (string) env('APPLE_CLIENT_IDS', 'com.usecavalcare.app,com.usecavalcare.pro')))),
    ],

   'meta' => [
    'pixel_id'        => env('META_PIXEL_ID', '1051351614377871'),
    'pixel_enabled'   => (bool) env('META_PIXEL_ENABLED', true), // false on staging
    'capi_token'      => env('META_CAPI_TOKEN'),
    'test_event_code' => env('META_CAPI_TEST_EVENT_CODE'),
    ],

];
