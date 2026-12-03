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

    // IA — Gemini (opcional). Cada instalación usa su propia llave, solo en su `.env`.
    // Llamada directa a la API de Gemini; el modelo por defecto por feature lo decide AiFeature.
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 120),
    ],

    // Stripe — recarga de créditos de IA. Inerte si los secretos están vacíos (recarga manual sigue OK).
    'stripe' => [
        'key' => env('STRIPE_KEY'),                       // publishable (frontend)
        'secret' => env('STRIPE_SECRET'),                 // secret (backend)
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'), // firma del webhook
    ],

];
