<?php

namespace App\Models;

use App\Support\CryptoAmlStatus;
use App\Support\GetBlockRiskBand;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CryptoIncomingTransaction extends Model
{
    public const ASSET_BTC = 'btc';

    public const ASSET_USDT = 'usdt';

    public const NETWORK_BITCOIN = 'bitcoin';

    public const NETWORK_TRC20 = 'trc20';

    public const MATCH_UNMATCHED = 'unmatched';

    public const MATCH_MATCHED = 'matched';

    public const MATCH_PARTIAL = 'matched_partial';

    public const MATCH_OVER = 'matched_over';

    public const MATCH_LATE = 'matched_late';

    public const MATCH_IGNORED_OLD = 'ignored_old';

    public const MATCH_AMBIGUOUS = 'ambiguous';

    protected $fillable = [
        'asset',
        'network',
        'txid',
        'to_address',
        'amount',
        'confirmed',
        'confirmations',
        'occurred_at',
        'detected_at',
        'last_seen_at',
        'raw',
        'match_status',
        'order_payment_id',
        'matched_at',
        'match_note',
        'is_late',
        'match_source',
        'matched_by',
        'match_comment',
        'aml_status',
        'aml_risk_score',
        'aml_provider_category',
        'aml_checked_at',
    ];

    protected $casts = [
        'confirmed' => 'boolean',
        'confirmations' => 'integer',
        'occurred_at' => 'datetime',
        'detected_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'matched_at' => 'datetime',
        'is_late' => 'boolean',
        'aml_checked_at' => 'datetime',
        'aml_risk_score' => 'integer',
        'raw' => 'array',
    ];


    protected $attributes = [
        'aml_status' => CryptoAmlStatus::NONE,
    ];

    public const MATCH_SOURCE_AUTO = 'auto';

    public const MATCH_SOURCE_MANUAL = 'manual';

    public const LATE_NOTE = 'late payment after expires_at; awaiting manager';

    public const HOLD_LATE = 'late payment after expires_at; awaiting manager';

    public const HOLD_PARTIAL = 'partial amount; awaiting manager';

    public const HOLD_OVER = 'over amount; awaiting manager';

    public const HOLD_MULTIPLE = 'multiple invoices with same remaining amount';

    public const HOLD_REUSED = 'reused amount after expired invoice; awaiting manager';

    public const HOLD_NO_TIME = 'insufficient occurred_at; awaiting manager';

    public function orderPayment(): BelongsTo
    {
        return $this->belongsTo(OrderPayment::class);
    }

    public function matchedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_by');
    }

    public function needsManualResolution(): bool
    {
        return $this->order_payment_id === null
            && (
                $this->match_status === self::MATCH_AMBIGUOUS
                || ($this->match_status === self::MATCH_UNMATCHED && $this->is_late)
            );
    }

    public function holdReasonLabel(): string
    {
        return match ($this->match_note) {
            self::HOLD_LATE, self::LATE_NOTE => 'Поздняя оплата',
            self::HOLD_PARTIAL => 'Частичная сумма',
            self::HOLD_OVER => 'Избыточная сумма',
            self::HOLD_MULTIPLE, 'multiple open invoices; need exact amount' => 'Несколько кандидатов',
            self::HOLD_REUSED => 'Повторно использованная сумма',
            self::HOLD_NO_TIME => 'Недостаточно данных о времени поступления',
            default => (string) ($this->match_note ?: '—'),
        };
    }

    public function amlChecks(): HasMany
    {
        return $this->hasMany(CryptoAmlCheck::class, 'crypto_incoming_transaction_id');
    }

    public function latestAmlCheck(): HasOne
    {
        return $this->hasOne(CryptoAmlCheck::class, 'crypto_incoming_transaction_id')->latestOfMany();
    }

    public function isAssigned(): bool
    {
        return $this->order_payment_id !== null
            && in_array($this->match_status, [
                self::MATCH_MATCHED,
                self::MATCH_PARTIAL,
                self::MATCH_OVER,
                self::MATCH_LATE,
            ], true);
    }

    public function explorerUrl(): ?string
    {
        $txid = trim((string) $this->txid);
        if ($txid === '') {
            return null;
        }

        return match ($this->asset) {
            self::ASSET_BTC => 'https://mempool.space/tx/'.$txid,
            self::ASSET_USDT => 'https://tronscan.org/#/transaction/'.$txid,
            default => null,
        };
    }

    public function explorerHint(): ?string
    {
        if (! $this->explorerUrl()) {
            return null;
        }

        $asset = strtolower(trim((string) $this->asset));
        $network = strtolower(trim((string) $this->network));
        $isUsdt = $asset === self::ASSET_USDT;
        $isTrc20 = in_array($network, [self::NETWORK_TRC20, 'trc-20', 'tron'], true);
        $isBitcoin = $asset === self::ASSET_BTC
            || in_array($network, [self::NETWORK_BITCOIN, 'btc'], true);

        if ($isUsdt || ($isTrc20 && ! $isBitcoin)) {
            return 'Обозреватель блокчейна TRON — просмотр транзакции и её подтверждений.';
        }

        if ($isBitcoin) {
            return 'Обозреватель блокчейна Bitcoin — просмотр транзакции и её подтверждений.';
        }

        return null;
    }

    public function assetLabel(): string
    {
        return match ($this->asset) {
            self::ASSET_BTC => 'BTC',
            self::ASSET_USDT => 'USDT',
            default => strtoupper((string) $this->asset),
        };
    }

    public function networkLabel(): string
    {
        return match ($this->network) {
            self::NETWORK_BITCOIN, 'Bitcoin' => 'Bitcoin',
            self::NETWORK_TRC20, 'TRC-20' => 'TRON TRC-20',
            default => (string) ($this->network ?: '—'),
        };
    }

    public function matchStatusLabel(): string
    {
        return match ($this->match_status) {
            self::MATCH_MATCHED => 'matched',
            self::MATCH_PARTIAL => 'matched_partial',
            self::MATCH_OVER => 'matched_over',
            self::MATCH_LATE => 'matched_late',
            self::MATCH_UNMATCHED => 'unmatched',
            self::MATCH_IGNORED_OLD => 'ignored_old',
            self::MATCH_AMBIGUOUS => 'ручная проверка',
            default => (string) ($this->match_status ?: '—'),
        };
    }

    public function amlStatusLabel(): string
    {
        return CryptoAmlStatus::label($this->aml_status);
    }

    public function providerCategoryLabel(): string
    {
        if (! filled($this->aml_provider_category)) {
            return '—';
        }

        return GetBlockRiskBand::label((string) $this->aml_provider_category);
    }

    /**
     * Compact block for Telegram / Filament (AML ≠ OrderPayment status).
     */
    public function managerAmlBlock(): string
    {
        $lines = [
            'AML: '.CryptoAmlStatus::label($this->aml_status),
        ];

        $rawScore = $this->latestAmlCheck?->rawRiskScore();
        if ($rawScore !== null && $rawScore !== '') {
            $lines[] = 'riskScore: '.$rawScore;
        } elseif ($this->aml_risk_score !== null) {
            $lines[] = 'riskScore: '.$this->aml_risk_score;
        }

        if ($this->latestAmlCheck) {
            $lines[] = 'GetBlock: '.$this->latestAmlCheck->riskAssessmentLabel();
            $lines[] = 'API: '.$this->latestAmlCheck->apiStatusLabel();
        }

        if (filled($this->aml_provider_category)) {
            $lines[] = 'category: '.$this->aml_provider_category.' ('.$this->providerCategoryLabel().')';
        }

        $reportId = $this->latestAmlCheck?->report_id;
        if (filled($reportId)) {
            $lines[] = 'reportId: '.$reportId;
        }

        $pdf = $this->latestAmlCheck?->pdfLink();
        if ($pdf) {
            $lines[] = 'PDF: '.$pdf;
        }
        $share = $this->latestAmlCheck?->shareLink();
        if ($share) {
            $lines[] = 'Share: '.$share;
        }

        if ($this->aml_checked_at) {
            $lines[] = 'AML checked: '.$this->aml_checked_at->format('d.m.Y H:i');
        }

        $errorMessage = $this->latestAmlCheck?->error_message;
        if (filled($errorMessage)) {
            $lines[] = 'Ошибка: '.$errorMessage;
        }

        $warning = CryptoAmlStatus::managerWarning($this->aml_status);
        if ($warning) {
            $lines[] = $warning;
        }

        return implode("\n", $lines);
    }
}
