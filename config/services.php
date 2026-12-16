<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    'payments' => [
        'driver' => env('PAYMENT_GATEWAY', 'fake'),
        'allow_simulator' => (bool) env('PAYMENT_ALLOW_SIMULATOR', false),
        'expiry_seconds' => (int) env('QRIS_EXPIRY_SECONDS', 900),
        'merchant_nmid' => (string) env('QRIS_MERCHANT_NMID', 'ID1020008821'),
        'fake_unavailable' => (bool) env('QRIS_FAKE_UNAVAILABLE', false),
        'webhook_secret' => (string) env('QRIS_WEBHOOK_SECRET', ''),
    ],

    'midtrans' => [
        'server_key' => (string) env('MIDTRANS_SERVER_KEY', ''),
        'signature_secret_key' => (string) env('MIDTRANS_SIGNATURE_SECRET_KEY', ''),
        'is_production' => (bool) env('MIDTRANS_IS_PRODUCTION', false),
        'base_url' => (string) env(
            'MIDTRANS_BASE_URL',
            filter_var(env('MIDTRANS_IS_PRODUCTION', false), FILTER_VALIDATE_BOOL)
                ? 'https://api.midtrans.com'
                : 'https://api.sandbox.midtrans.com',
        ),
        'timeout_seconds' => (int) env('MIDTRANS_TIMEOUT_SECONDS', 5),
        'connect_timeout_seconds' => (int) env('MIDTRANS_CONNECT_TIMEOUT_SECONDS', 2),
    ],

];
