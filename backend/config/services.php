<?php

// ============================================================
// File   : backend/config/services.php
// Peran  : Konfigurasi kredensial layanan eksternal: LLM dan Midtrans.
// Alur   : Sistematis pembayaran Midtrans (server/client key, harga, durasi) dan AI (endpoint LLM).
// ============================================================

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

    // penjawab AI (endpoint kompatibel OpenAI); konteks diambil dari tabel regulation_chunks //
    'llm' => [
        'base_url' => env('LLM_BASE_URL', ''),
        'api_key' => env('LLM_API_KEY', ''),
        'model' => env('LLM_MODEL', ''),
        'fallback_base_url' => env('LLM_FALLBACK_BASE_URL', ''),
        'fallback_api_key' => env('LLM_FALLBACK_API_KEY', ''),
        'fallback_model' => env('LLM_FALLBACK_MODEL', ''),
        'slow_ms' => (int) env('LLM_SLOW_MS', 10000),
    ],

    // pengaturan pembayaran Midtrans; otomatis jalan di mode Sandbox selama MIDTRANS_IS_PRODUCTION bernilai false //
    'midtrans' => [
        'server_key' => env('MIDTRANS_SERVER_KEY', ''),
        'client_key' => env('MIDTRANS_CLIENT_KEY', ''),
        'production' => (bool) env('MIDTRANS_IS_PRODUCTION', false),
        'premium_price' => (int) env('MIDTRANS_PREMIUM_PRICE', 49000),
        'premium_days' => (int) env('MIDTRANS_PREMIUM_DAYS', 30),
    ],

];
