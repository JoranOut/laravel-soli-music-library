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

    'soli_admin' => [
        'client_id' => env('SOLI_ADMIN_CLIENT_ID'),
        'client_secret' => env('SOLI_ADMIN_CLIENT_SECRET'),
        'redirect' => env('SOLI_ADMIN_REDIRECT_URI'),
        'base_url' => env('SOLI_ADMIN_URL', 'http://localhost:8000'),
        'server_url' => env('SOLI_ADMIN_SERVER_URL'),
    ],

    'soli_admin_api' => [
        'base_url' => env('SOLI_ADMIN_API_URL', 'http://localhost:8000'),
        'api_key' => env('SOLI_ADMIN_API_KEY'),
    ],

    'soli_admin_webhook' => [
        'secret' => env('SOLI_ADMIN_WEBHOOK_SECRET'),
        'tolerance' => (int) env('SOLI_ADMIN_WEBHOOK_TOLERANCE', 300),
        'allow_legacy_signature' => (bool) env('SOLI_ADMIN_WEBHOOK_ALLOW_LEGACY_SIGNATURE', true),
    ],

    'soli_instruments_api' => [
        'api_key' => env('SOLI_INSTRUMENTS_API_KEY'),
    ],

];
