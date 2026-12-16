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

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'manager_chat_id' => env('TELEGRAM_MANAGER_CHAT_ID'),
        'import_user_ids' => env('TELEGRAM_IMPORT_USER_IDS'),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
    ],

    'mempool' => [
        'base_url' => env('MEMPOOL_BASE_URL', 'https://mempool.space'),
    ],

    'trongrid' => [
        'base_url' => env('TRONGRID_BASE_URL', 'https://api.trongrid.io'),
        'api_key' => env('TRONGRID_API_KEY'),
    ],

    /*
    | GetBlock Crypto AML REST (paid per successful tx-check). Not used for chain monitoring.
    | Base: https://services.getblock.io/v1/aml — POST /tx-check, GET /usage (free).
    | @see https://docs.getblock.dev/crypto-aml/run-check-via-api/
    */
    'getblock_aml' => [
        'base_url' => env('GETBLOCK_AML_BASE_URL', 'https://services.getblock.io/v1/aml'),
        'api_token' => env('GETBLOCK_AML_API_TOKEN'),
        'timeout' => (int) env('GETBLOCK_AML_TIMEOUT', 30),
        // Shop policy aligned with GetBlock bands by default:
        // 0–24 Low → clean; 25–49 Medium → review; 50–100 High/Very high → suspicious.
        // Low is NOT a guarantee of safety — manager still confirms payment.
        'clean_max_score' => (int) env('GETBLOCK_AML_CLEAN_MAX_SCORE', 24),
        'suspicious_min_score' => (int) env('GETBLOCK_AML_SUSPICIOUS_MIN_SCORE', 50),
        // Reclaim abandoned "checking" claims after this many seconds.
        'checking_stale_seconds' => (int) env('GETBLOCK_AML_CHECKING_STALE_SECONDS', 120),
    ],


];


