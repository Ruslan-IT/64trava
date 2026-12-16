<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CryptoAmlCheck extends Model
{
    public const PROVIDER_GETBLOCK = 'getblock';

    protected $fillable = [
        'crypto_incoming_transaction_id',
        'order_payment_id',
        'provider',
        'network',
        'asset',
        'txid',
        'status',
        'risk_score',
        'provider_category',
        'report_id',
        'request_context',
        'response_payload',
        'error_message',
        'checked_at',
    ];

    protected $casts = [
        'risk_score' => 'integer',
        'request_context' => 'array',
        'response_payload' => 'array',
        'checked_at' => 'datetime',
    ];


    public function incomingTransaction(): BelongsTo
    {
        return $this->belongsTo(CryptoIncomingTransaction::class, 'crypto_incoming_transaction_id');
    }

    public function orderPayment(): BelongsTo
    {
        return $this->belongsTo(OrderPayment::class);
    }

    public function rawRiskScore(): int|float|string|null
    {
        $payload = $this->response_payload;
        if (! is_array($payload)) {
            return $this->risk_score;
        }

        $raw = $payload['riskscore_raw']
            ?? data_get($payload, 'report.riskscore')
            ?? $payload['riskscore']
            ?? null;

        if ($raw === null || $raw === '') {
            return $this->risk_score;
        }

        return is_numeric($raw) ? $raw + 0 : (is_string($raw) ? $raw : $this->risk_score);
    }

    public function pdfLink(): ?string
    {
        $link = data_get($this->response_payload, 'pdfLink');

        return is_string($link) && $link !== '' ? $link : null;
    }

    public function shareLink(): ?string
    {
        $link = data_get($this->response_payload, 'shareLink');

        return is_string($link) && $link !== '' ? $link : null;
    }
}
