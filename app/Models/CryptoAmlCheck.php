<?php

namespace App\Models;

use App\Support\GetBlockAmlReport;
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
        $payload = is_array($this->response_payload) ? $this->response_payload : null;
        $raw = GetBlockAmlReport::field($payload, 'riskscore_raw');
        if ($raw === null || $raw === '') {
            $raw = data_get(GetBlockAmlReport::check($payload), 'report.riskscore');
        }
        if ($raw === null || $raw === '') {
            $raw = GetBlockAmlReport::field($payload, 'riskscore');
        }

        if ($raw === null || $raw === '') {
            return $this->risk_score;
        }

        return is_numeric($raw) ? $raw + 0 : (is_string($raw) ? $raw : $this->risk_score);
    }

    public function pdfLink(): ?string
    {
        return GetBlockAmlReport::link(is_array($this->response_payload) ? $this->response_payload : null, 'pdfLink');
    }

    public function shareLink(): ?string
    {
        return GetBlockAmlReport::link(is_array($this->response_payload) ? $this->response_payload : null, 'shareLink');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function payload(): ?array
    {
        return is_array($this->response_payload) ? $this->response_payload : null;
    }

    public function apiStatusLabel(): string
    {
        return GetBlockAmlReport::display(GetBlockAmlReport::apiStatus($this->payload()));
    }

    public function riskAssessmentLabel(): string
    {
        return GetBlockAmlReport::riskAssessmentLabel($this->rawRiskScore());
    }

    public function counterpartyNameLabel(): string
    {
        return GetBlockAmlReport::display(GetBlockAmlReport::counterpartyName($this->payload()));
    }

    public function counterpartyTypeLabel(): string
    {
        return GetBlockAmlReport::counterpartyTypeLabel($this->payload());
    }

    public function requestedAssetNetworkLabel(?CryptoIncomingTransaction $incoming = null): string
    {
        $incoming ??= $this->incomingTransaction;

        return GetBlockAmlReport::requestedAssetNetworkLabel(
            is_array($this->request_context) ? $this->request_context : null,
            $this->asset ?: $incoming?->asset,
            $this->network ?: $incoming?->network,
        );
    }

    public function providerCurrencyLabel(): string
    {
        return GetBlockAmlReport::display(GetBlockAmlReport::providerCurrency($this->payload()));
    }
}
