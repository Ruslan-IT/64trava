<?php

/**
 * USD/RUB rate for FlowPay conversion (CBR primary, durable fallback).
 */
return [
    'cbr_url' => 'https://www.cbr-xml-daily.ru/daily_json.js',

    /** Seconds per HTTP attempt to CBR. */
    'timeout' => 5,

    /** Total HTTP attempts (including the first). */
    'attempts' => 2,

    /** Pause between attempts in milliseconds. */
    'retry_sleep_ms' => 250,

    /**
     * Maximum age (hours) of a previously stored successful rate
     * that may be used when CBR is temporarily unavailable.
     */
    'max_stale_hours' => (int) env('EXCHANGE_USD_MAX_STALE_HOURS', 48),

    /** Path relative to storage/app for durable last-good rate. */
    'storage_relative' => 'exchange/usd_cbr.json',
];
