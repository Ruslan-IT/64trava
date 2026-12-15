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
}
