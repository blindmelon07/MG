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

    'anthropic' => [
        'enabled' => env('CHATBOT_USE_CLAUDE', false),
        'api_key' => env('ANTHROPIC_API_KEY'),
        // Haiku: fast and the cheapest per question, enough for a school FAQ kiosk.
        'model' => env('ANTHROPIC_MODEL', 'claude-haiku-5-5'),
        // low | medium | high. Lower means less thinking, so fewer billed tokens.
        'effort' => env('ANTHROPIC_EFFORT', 'low'),
        // Seconds. Past these the chatbot gives up on Claude and answers from
        // the kiosk's own FAQs, manual and announcements instead.
        'connect_timeout' => env('ANTHROPIC_CONNECT_TIMEOUT', 3),
        'timeout' => env('ANTHROPIC_TIMEOUT', 15),
    ],

    'unisms' => [
        'key' => env('UNISMS_SECRET_KEY'),
        'sender_id' => env('UNISMS_SENDER_ID'),
        'url' => env('UNISMS_URL', 'https://unismsapi.com/api/sms'),
    ],

];
