<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for such credentials. This file may also provide any service
    | credentials for third party integrations.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'ipfs' => [
        'host' => env('IPFS_HOST', 'localhost'),
        'port' => env('IPFS_PORT', 5001),
        'gateway' => env('IPFS_GATEWAY', 'https://daodes.space'),
    ],

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'secret_token' => env('TELEGRAM_SECRET_TOKEN'),
    ],

    'sms_ru' => [
        'api_id' => env('SMS_RU_API_ID'),
        'from' => env('SMS_RU_FROM'),
    ],

    'firebase' => [
        'project_id' => env('FIREBASE_PROJECT_ID'),
        'client_email' => env('FIREBASE_CLIENT_EMAIL'),
        'private_key' => env('FIREBASE_PRIVATE_KEY'),
        'token_uri' => env('FIREBASE_TOKEN_URI', 'https://oauth2.googleapis.com/token'),

        'web' => [
            'api_key' => env('FIREBASE_WEB_API_KEY'),
            'auth_domain' => env('FIREBASE_WEB_AUTH_DOMAIN'),
            'project_id' => env('FIREBASE_WEB_PROJECT_ID', env('FIREBASE_PROJECT_ID')),
            'storage_bucket' => env('FIREBASE_WEB_STORAGE_BUCKET'),
            'messaging_sender_id' => env('FIREBASE_WEB_MESSAGING_SENDER_ID'),
            'app_id' => env('FIREBASE_WEB_APP_ID'),
            'vapid_key' => env('FIREBASE_WEB_VAPID_KEY'),
        ],
    ],

    'posthog' => [
        'project_token' => env('POSTHOG_PROJECT_TOKEN'),
        'host' => env('POSTHOG_HOST', 'https://eu.i.posthog.com'),
        'engineering_enabled' => (bool) env('POSTHOG_ENGINEERING_ENABLED', false),
        'release' => env('APP_RELEASE', 'unknown'),
    ],

    'transcription' => [
        'url' => env('LOCAL_TRANSCRIPTION_URL', 'http://127.0.0.1:8765'),
        'token' => env('LOCAL_TRANSCRIPTION_TOKEN'),
    ],
];
