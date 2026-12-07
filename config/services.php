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

    'jikan' => [
        'base_url' => env('JIKAN_BASE_URL', 'https://api.jikan.moe/v4'),
        'connect_timeout' => (float) env('JIKAN_CONNECT_TIMEOUT', 6),
        'timeout' => (float) env('JIKAN_TIMEOUT', 12),
        'retries' => (int) env('JIKAN_RETRIES', 3),
        'retry_delay' => (int) env('JIKAN_RETRY_DELAY', 400),
        'cache_store' => env('JIKAN_CACHE_STORE', env('ANIME_CACHE_STORE', 'file')),
        'cache_ttl' => (int) env('JIKAN_CACHE_TTL', 3600),
        'allowed_image_hosts' => [
            'cdn.myanimelist.net',
        ],
    ],

];
