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
        'client_id_web' => env('GOOGLE_CLIENT_ID_WEB'),
        'client_id_android' => env('GOOGLE_CLIENT_ID_ANDROID'),
        'client_id_ios' => env('GOOGLE_CLIENT_ID_IOS'),
    ],

    'google_maps' => [
        'routes_api_key' => env('GOOGLE_MAPS_ROUTES_API_KEY'),
        'routes_url' => 'https://routes.googleapis.com/directions/v2:computeRoutes',
    ],

    'paystack' => [
        'public_key' => env('PAYSTACK_PUBLIC_KEY'),
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
        'payment_url' => env('PAYSTACK_PAYMENT_URL', 'https://api.paystack.co'),
    ],

    'firebase' => [
        'credentials' => env('FIREBASE_CREDENTIALS'),
    ],

    'webauthn' => [
        'admin_origins' => array_values(array_filter(array_map(
            'trim',
            explode(',', env('WEBAUTHN_ADMIN_ORIGINS', env('APP_URL', 'http://localhost'))),
        ))),
    ],

];
