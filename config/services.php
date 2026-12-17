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

    'sso' => [
        'enabled' => (bool) env('SSO_ENABLED', true),
        'base_url' => rtrim((string) env('SSO_BASE_URL', 'https://sso.putraharapan.my.id'), '/'),
        'internal_url' => env('SSO_INTERNAL_URL') ? rtrim((string) env('SSO_INTERNAL_URL'), '/') : null,
        'client_id' => env('SSO_CLIENT_ID'),
        'client_secret' => env('SSO_CLIENT_SECRET'),
        'redirect' => env('SSO_REDIRECT_URI') ?: (rtrim((string) env('APP_URL', 'http://localhost'), '/') . '/auth/callback'),
        'scope' => env('SSO_SCOPE', 'openid profile email mdm'),
        'rp_logout' => (bool) env('SSO_RP_LOGOUT', true),
        'timeout' => (int) env('SSO_TIMEOUT', 15),
    ],

    'sia_attendance' => [
        'enabled' => (bool) env('SIA_ATTENDANCE_ENABLED', false),
        'base_url' => env('SIA_ATTENDANCE_API_BASE_URL') ? rtrim((string) env('SIA_ATTENDANCE_API_BASE_URL'), '/') : null,
        'api_key' => env('SIA_ATTENDANCE_API_KEY'),
        'timeout' => (int) env('SIA_ATTENDANCE_TIMEOUT', 15),
    ],

];
