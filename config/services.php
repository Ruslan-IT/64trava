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
    | GetBlock.net AML JSON-RPC (paid checkup.checktx). Not used for chain monitoring.
    | Endpoint: https://api.getblock.net/rpc/v1/request
    | @see https://getblock.net/api/documentation
    */
    'getblock_net_aml' => [
        'url' => env('GETBLOCK_NET_AML_URL', 'https://api.getblock.net/rpc/v1/request'),
        'api_token' => env('GETBLOCK_NET_AML_API_TOKEN'),
        'timeout' => (int) env('GETBLOCK_NET_AML_TIMEOUT', 30),
        'poll_interval_ms' => (int) env('GETBLOCK_NET_AML_POLL_INTERVAL_MS', 1500),
        'poll_max_attempts' => (int) env('GETBLOCK_NET_AML_POLL_MAX_ATTEMPTS', 20),
        'checking_stale_seconds' => (int) env('GETBLOCK_NET_AML_CHECKING_STALE_SECONDS', 120),
        // riskscore scale on getblock.net is ambiguous until confirmed against a real report.
        'score_scale_confirmed' => (bool) env('GETBLOCK_NET_AML_SCORE_SCALE_CONFIRMED', false),
        'clean_max_score' => (int) env('GETBLOCK_NET_AML_CLEAN_MAX_SCORE', 24),
        'suspicious_min_score' => (int) env('GETBLOCK_NET_AML_SUSPICIOUS_MIN_SCORE', 50),
    ],


];


