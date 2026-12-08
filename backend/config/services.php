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

    'analytics' => [
        'base_url' => env('PYTHON_ANALYTICS_URL', 'http://127.0.0.1:8001'),
    ],

    'luno' => [
        'base_url' => env('LUNO_API_BASE_URL', 'https://api.luno.com'),
        'auth_enabled' => (bool) env('LUNO_AUTH_ENABLED', false),
        'api_key_id' => env('LUNO_API_KEY_ID'),
        'api_key_secret' => env('LUNO_API_KEY_SECRET'),
        'connect_timeout' => (int) env('LUNO_CONNECT_TIMEOUT', 5),
        'timeout' => (int) env('LUNO_TIMEOUT', 15),
    ],

    'moomoo' => [
        'base_url' => env('MOOMOO_API_BASE_URL', 'https://webapi.moomoo.com'),
        'authorization_url' => env(
            'MOOMOO_AUTHORIZATION_URL',
            'https://webapi.moomoo.com/oauth2/authorize/confirm'
        ),
        'token_url' => env(
            'MOOMOO_TOKEN_URL',
            'https://webapi.moomoo.com/oauth2/token'
        ),
        'client_id' => env('MOOMOO_CLIENT_ID'),
        'redirect_uri' => env('MOOMOO_REDIRECT_URI'),
        'scopes' => env('MOOMOO_SCOPES', 'quote:read'),
        'registration_url' => env(
            'MOOMOO_REGISTRATION_URL',
            'https://webapi.moomoo.com/oauth2/register'
        ),
        'connect_timeout' => (int) env('MOOMOO_CONNECT_TIMEOUT', 5),
        'timeout' => (int) env('MOOMOO_TIMEOUT', 15),
    ],

];
