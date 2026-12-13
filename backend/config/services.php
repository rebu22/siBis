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

    // pengaturan layanan AI pencari dokumen kebijakan; wajib di jaringan lokal & bawa token rahasia (FastAPI RAG microservice) //
    'rag' => [
        'url' => env('RAG_URL', 'http://127.0.0.1:8001'),
        'token' => env('RAG_TOKEN'),
        'timeout' => env('RAG_TIMEOUT', 30),
        'slow_ms' => (int) env('RAG_SLOW_MS', 10000),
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
