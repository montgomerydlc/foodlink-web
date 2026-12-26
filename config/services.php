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
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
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

    'midtrans' => [
        'merchant_id' => env('MIDTRANS_MERCHANT_ID'),
        'client_key' => env('MIDTRANS_CLIENT_KEY'),
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'is_production' => filter_var(env('MIDTRANS_IS_PRODUCTION', true), FILTER_VALIDATE_BOOL),
    ],

    // Notifikasi yang langsung muncul di ponsel. Isinya berkas JSON "service account" dari
    // Firebase, boleh apa adanya atau dalam base64. Kosong berarti ponsel memeriksa sendiri berkala.
    'firebase' => [
        'credentials' => env('FIREBASE_CREDENTIALS'),
    ],

    'cosmosin' => [
        'api_key' => env('COSMOS_API_KEY', env('COSMOSHUB_API_KEY')),
        'base_url' => env('COSMOS_BASE_URL', env('COSMOSHUB_BASE_URL', 'https://api.cosmosin.io/v1')),
        'model' => env('COSMOS_DEFAULT_MODEL', 'deepseek-v4-flash'),
    ],

];
