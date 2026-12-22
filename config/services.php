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

    'administrative_areas' => [
        'url' => env('ADMINISTRATIVE_AREAS_API_URL'),
        'verify' => env('ADMINISTRATIVE_AREAS_SSL_VERIFY', true),
        // Seconds. Kept short: pages wait on this call.
        'connect_timeout' => (int) (env('ADMINISTRATIVE_AREAS_CONNECT_TIMEOUT') ?: 3),
        'timeout' => (int) (env('ADMINISTRATIVE_AREAS_TIMEOUT') ?: 5),
    ],

    // The preventive maintenance system. Leave empty until it is connected.
    'pmss' => [
        'url' => env('PMSS_URL'),
        'token' => env('PMSS_TOKEN'),
        // Seconds. Kept short: the Registration Requests page waits on this call.
        'connect_timeout' => 3,
        'timeout' => 5,
    ],

];
