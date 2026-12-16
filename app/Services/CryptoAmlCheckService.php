<?php

namespace App\Services;

use App\Models\CryptoAmlCheck;
use App\Models\CryptoIncomingTransaction;
use App\Services\Crypto\GetBlockAmlClient;
use App\Support\CryptoAmlStatus;
use App\Support\CryptoLog;
use App\Support\GetBlockAmlError;
use App\Support\GetBlockRiskBand;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Explicit AML screening for a matched incoming deposit TX.
 * Does not auto-confirm OrderPayment. Does not run on every chain poll.
 *
 * Separates:
 * - GetBlock riskScore + riskBand (provider)
 * - Shop decision status (clean / review / suspicious / …)
 */
class CryptoAmlCheckService
{
    public function __construct(
        private readonly GetBlockAmlClient $client,
        private readonly ManualCryptoManagerNotifyService $managerNotify,
    ) {}

    /**
     * @return array{
     *     status: string,
     *     risk_score: int|null,
     *     provider_category: string|null,
     *     check_id: int|null,
     *     billed: bool,
     *     skipped: bool,
     *     message: string|null,
     *     error_code: string|null,
     *     manager_message: string|null
     * }
     */
    public function checkIncoming(CryptoIncomingTransaction $incoming, bool $forceRetry = false): array
    {
        if (! $incoming->isAssigned()) {
            return [
                'status' => $incoming->aml_status ?? CryptoAmlStatus::NONE,
                'risk_score' => $incoming->aml_risk_score,
                'provider_category' => $incoming->aml_provider_category,
                'check_id' => null,
                'billed' => false,
                'skipped' => true,
                'message' => 'aml_requires_matched_incoming',
                'error_code' => null,
                'manager_message' => null,
            ];
        }

        $preflight = $this->preflightInsufficientBalance();
        if ($preflight !== null) {
            return $this->recordPreflightFailure($incoming, $forceRetry, $preflight);
        }

        $claim = $this->claimForCheck($incoming->id, $forceRetry);
        if ($claim['skipped']) {
            return array_merge($claim, [
                'error_code' => null,
                'manager_message' => null,
            ]);
        }

        /** @var CryptoIncomingTransaction $locked */
        $locked = $claim['incoming'];
        /** @var CryptoAmlCheck $check */
        $check = $claim['check'];
        [$network, $asset] = $claim['network_asset'];

        $logBase = [
            'stage' => 'aml',
            'asset' => $locked->asset,
            'network' => $network,
            'txid' => $locked->txid,
            'payment_id' => $locked->order_payment_id,
            'incoming_id' => $locked->id,
            'check_id' => $check->id,
        ];

        // HTTP outside the DB lock so the row is not held during network I/O.
        try {
            $result = $this->client->checkTransaction($locked->txid, $network, $asset);
        } catch (Throwable $exception) {
            $code = str_contains(mb_strtolower($exception->getMessage()), 'token is not configured')
                ? GetBlockAmlError::MISSING_TOKEN
                : GetBlockAmlError::UNKNOWN;
            $managerMessage = GetBlockAmlError::managerMessage($code, $exception->getMessage());

            CryptoLog::error('crypto.aml.request_failed', array_merge($logBase, [
                'exception' => $exception,
                'message' => $exception->getMessage(),
                'error_code' => $code,
            ]));

            return $this->finalizeAndNotify(
                $locked->id,
                $check->id,
                CryptoAmlStatus::ERROR,
                null,
                null,
                null,
                null,
                $managerMessage,
                billed: false,
                errorCode: $code,
                managerMessage: $managerMessage,
            );
        }

        if (! $result['ok']) {
            $code = $result['error_code'] ?? GetBlockAmlError::classify(
                $result['http_status'] ?? null,
                $result['error'] ?? null,
            );
            $managerMessage = GetBlockAmlError::managerMessage($code, $result['error'] ?? null);

            CryptoLog::error('crypto.aml.http_failed', array_merge($logBase, [
                'http_status' => $result['http_status'] ?? null,
                'message' => $result['error'] ?? 'request_failed',
                'error_code' => $code,
            ]));

            return $this->finalizeAndNotify(
                $locked->id,
                $check->id,
                CryptoAmlStatus::ERROR,
                null,
                null,
                null,
                is_array($result['data'] ?? null) ? $result['data'] : null,
                $managerMessage,
                billed: false,
                errorCode: $code,
                managerMessage: $managerMessage,
            );
        }

        $risk = $result['risk_score'];
        if ($risk === null) {
            $code = $result['error_code'] ?? GetBlockAmlError::MISSING_SCORE;
            $managerMessage = GetBlockAmlError::managerMessage($code, $result['error'] ?? null);

            CryptoLog::warning('crypto.aml.unknown_score', array_merge($logBase, [
                'http_status' => $result['http_status'] ?? null,
                'message' => $result['error'] ?? 'missing_or_invalid_riskScore',
                'has_report_id' => filled($result['report_id'] ?? null),
                'error_code' => $code,
            ]));

            return $this->finalizeAndNotify(
                $locked->id,
                $check->id,
                CryptoAmlStatus::UNKNOWN,
                null,
                null,
                $result['report_id'],
                $result['data'],
                $managerMessage,
                billed: true,
                errorCode: $code,
                managerMessage: $managerMessage,
            );
        }

        $providerCategory = GetBlockRiskBand::fromScore($risk);
        $shopStatus = $this->shopDecisionFromScore($risk);

        CryptoLog::info('crypto.aml.completed', array_merge($logBase, [
            'status' => $shopStatus,
            'risk_score' => $risk,
            'provider_category' => $providerCategory,
            'has_report_id' => filled($result['report_id']),
            'billed' => true,
        ]));

        return $this->finalizeAndNotify(
            $locked->id,
            $check->id,
            $shopStatus,
            $risk,
            $providerCategory,
            $result['report_id'],
            $result['data'],
            null,
            billed: true,
            errorCode: null,
            managerMessage: null,
        );
    }

    /**
     * @return array{
     *     ok: bool,
     *     remaining_units: int|null,
     *     granted_units: int|null,
     *     reserved_units: int|null,
     *     fetched_at: string|null,
     *     error: string|null,
     *     error_code: string|null,
     *     stale: bool,
     *     label: string
     * }
     */
    public function usageSnapshot(bool $forceRefresh = false): array
    {
        $usage = $this->client->usageForDisplay($forceRefresh);

        if ($usage['ok'] && $usage['remaining_units'] !== null) {
            $label = 'Доступно проверок GetBlock: '.(string) $usage['remaining_units'];
            if ($usage['granted_units'] !== null) {
                $label .= ' из '.(string) $usage['granted_units'];
            }
            if ($usage['fetched_at']) {
                $label .= ' (обновлено '.$usage['fetched_at'].')';
            }
        } elseif ($usage['stale']) {
            $label = 'Остаток AML временно недоступен. Последнее успешное обновление: '
                .($usage['fetched_at'] ?? '—');
        } elseif (($usage['error_code'] ?? null) === GetBlockAmlError::MISSING_TOKEN) {
            $label = 'Остаток AML недоступен: не задан GETBLOCK_AML_API_TOKEN.';
        } else {
            $label = 'Остаток AML недоступен: '.($usage['error'] ?? 'сервис не ответил');
        }

        return array_merge($usage, ['label' => $label]);
    }

    /**
     * Map raw GetBlock score → shop decision without treating Medium as "safe".
     *
     * Defaults align with GetBlock bands:
     * - 0–24 Low → clean (still not auto-paid)
     * - 25–49 Medium → review
     * - 50–100 High/Very high → suspicious
     */
    public function shopDecisionFromScore(int $riskScore): string
    {
        $cleanMax = max(0, min(100, (int) config('services.getblock_aml.clean_max_score', 24)));
        $suspiciousMin = max(0, min(100, (int) config('services.getblock_aml.suspicious_min_score', 50)));

        if ($cleanMax >= $suspiciousMin) {
            // Misconfiguration: fall back to documented GetBlock bands.
            $cleanMax = 24;
            $suspiciousMin = 50;
        }

        if ($riskScore <= $cleanMax) {
            return CryptoAmlStatus::CLEAN;
        }

        if ($riskScore >= $suspiciousMin) {
            return CryptoAmlStatus::SUSPICIOUS;
        }

        return CryptoAmlStatus::REVIEW;
    }

    /**
     * Resolve stuck CHECKING without calling GetBlock.
     * Use after a crash where the provider may already have billed (no AML Idempotency-Key).
     *
     * @return array{status: string, risk_score: int|null, provider_category: string|null, check_id: int|null, billed: bool, skipped: bool, message: string|null}
     */
    public function abandonUnresolvedChecking(CryptoIncomingTransaction $incoming): array
    {
        return DB::transaction(function () use ($incoming) {
            $locked = CryptoIncomingTransaction::query()
                ->whereKey($incoming->id)
                ->lockForUpdate()
                ->first();

            if ($locked === null || $locked->aml_status !== CryptoAmlStatus::CHECKING) {
                return [
                    'skipped' => true,
                    'status' => $incoming->aml_status ?? CryptoAmlStatus::NONE,
                    'risk_score' => $incoming->aml_risk_score,
                    'provider_category' => $incoming->aml_provider_category,
                    'check_id' => null,
                    'billed' => false,
                    'message' => 'aml_not_in_checking',
                ];
            }

            $orphan = CryptoAmlCheck::query()
                ->where('crypto_incoming_transaction_id', $locked->id)
                ->where('status', CryptoAmlStatus::CHECKING)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            $now = now();
            if ($orphan) {
                $orphan->forceFill([
                    'status' => CryptoAmlStatus::UNKNOWN,
                    'error_message' => 'abandoned_checking_possibly_billed',
                    'checked_at' => $now,
                ])->save();
            }

            $locked->forceFill([
                'aml_status' => CryptoAmlStatus::UNKNOWN,
                'aml_checked_at' => $now,
            ])->save();

            CryptoLog::warning('crypto.aml.checking_abandoned_unknown', [
                'stage' => 'aml',
                'asset' => $locked->asset,
                'txid' => $locked->txid,
                'incoming_id' => $locked->id,
                'payment_id' => $locked->order_payment_id,
                'message' => 'abandoned_checking_possibly_billed',
            ]);

            $result = [
                'skipped' => false,
                'status' => CryptoAmlStatus::UNKNOWN,
                'risk_score' => $locked->aml_risk_score,
                'provider_category' => $locked->aml_provider_category,
                'check_id' => $orphan?->id,
                'billed' => false,
                'message' => 'abandoned_checking_possibly_billed',
            ];

            try {
                $fresh = $locked->fresh(['orderPayment', 'latestAmlCheck']);
                if ($fresh?->orderPayment) {
                    $this->managerNotify->notifyAmlResultOnce($fresh->orderPayment, $fresh);
                }
            } catch (Throwable $exception) {
                Log::channel('telegram')->error('notifyAmlResultOnce failed after abandon checking', [
                    'incoming_id' => $locked->id,
                    'exception' => $exception->getMessage(),
                ]);
            }

            return $result;
        });
    }

    /**
     * Mark matched incoming deposits as pending AML without calling GetBlock.
     */
    public function markPendingIfEligible(CryptoIncomingTransaction $incoming): void
    {
        if (! $incoming->isAssigned()) {
            return;
        }

        if (! in_array($incoming->aml_status, [CryptoAmlStatus::NONE, ''], true)
            && $incoming->aml_status !== null
        ) {
            return;
        }

        $incoming->forceFill([
            'aml_status' => CryptoAmlStatus::PENDING,
        ])->save();
    }

    /**
     * @return array{
     *     skipped: bool,
     *     status?: string,
     *     risk_score?: int|null,
     *     provider_category?: string|null,
     *     check_id?: int|null,
     *     billed?: bool,
     *     message?: string|null,
     *     incoming?: CryptoIncomingTransaction,
     *     check?: CryptoAmlCheck,
     *     network_asset?: array{0: string, 1: string}
     * }
     */
    private function claimForCheck(int $incomingId, bool $forceRetry): array
    {
        return DB::transaction(function () use ($incomingId, $forceRetry) {
            $locked = CryptoIncomingTransaction::query()
                ->whereKey($incomingId)
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                throw new RuntimeException('Incoming transaction not found.');
            }

            if (! $locked->isAssigned()) {
                return [
                    'skipped' => true,
                    'status' => $locked->aml_status,
                    'risk_score' => $locked->aml_risk_score,
                    'provider_category' => $locked->aml_provider_category,
                    'check_id' => null,
                    'billed' => false,
                    'message' => 'aml_requires_matched_incoming',
                ];
            }

            if ($locked->aml_status === CryptoAmlStatus::CHECKING) {
                $staleSeconds = max(30, (int) config('services.getblock_aml.checking_stale_seconds', 120));
                $touched = $locked->updated_at ?? $locked->aml_checked_at;
                $isStale = $touched === null || $touched->lt(now()->subSeconds($staleSeconds));

                if (! $isStale) {
                    return [
                        'skipped' => true,
                        'status' => CryptoAmlStatus::CHECKING,
                        'risk_score' => $locked->aml_risk_score,
                        'provider_category' => $locked->aml_provider_category,
                        'check_id' => null,
                        'billed' => false,
                        'message' => 'aml_check_already_in_progress',
                    ];
                }

                // Crash after possible GetBlock bill: AML API has NO Idempotency-Key.
                // Never auto-retry HTTP. Mark UNKNOWN (terminal billed) so next paid
                // attempt requires explicit --force / Filament «Повторная AML».
                CryptoLog::warning('crypto.aml.stale_checking_resolved_unknown', [
                    'stage' => 'aml',
                    'asset' => $locked->asset,
                    'txid' => $locked->txid,
                    'incoming_id' => $locked->id,
                    'payment_id' => $locked->order_payment_id,
                    'message' => 'stale_checking_unresolved_possibly_billed',
                ]);

                $orphan = CryptoAmlCheck::query()
                    ->where('crypto_incoming_transaction_id', $locked->id)
                    ->where('status', CryptoAmlStatus::CHECKING)
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->first();

                $now = now();
                if ($orphan) {
                    $orphan->forceFill([
                        'status' => CryptoAmlStatus::UNKNOWN,
                        'error_message' => 'stale_checking_unresolved_possibly_billed',
                        'checked_at' => $now,
                    ])->save();
                }

                $locked->forceFill([
                    'aml_status' => CryptoAmlStatus::UNKNOWN,
                    'aml_checked_at' => $now,
                ])->save();

                return [
                    'skipped' => true,
                    'status' => CryptoAmlStatus::UNKNOWN,
                    'risk_score' => $locked->aml_risk_score,
                    'provider_category' => $locked->aml_provider_category,
                    'check_id' => $orphan?->id,
                    'billed' => false,
                    'message' => 'stale_checking_unresolved_possibly_billed',
                ];
            }

            if (
                ! $forceRetry
                && in_array($locked->aml_status, CryptoAmlStatus::terminalBilled(), true)
            ) {
                return [
                    'skipped' => true,
                    'status' => $locked->aml_status,
                    'risk_score' => $locked->aml_risk_score,
                    'provider_category' => $locked->aml_provider_category,
                    'check_id' => null,
                    'billed' => false,
                    'message' => 'aml_already_billed_for_txid',
                ];
            }

            [$network, $asset] = $this->mapNetworkAndAsset($locked);

            $locked->forceFill([
                'aml_status' => CryptoAmlStatus::CHECKING,
            ])->save();

            $check = CryptoAmlCheck::query()->create([
                'crypto_incoming_transaction_id' => $locked->id,
                'order_payment_id' => $locked->order_payment_id,
                'provider' => CryptoAmlCheck::PROVIDER_GETBLOCK,
                'network' => $network,
                'asset' => $asset,
                'txid' => $locked->txid,
                'status' => CryptoAmlStatus::CHECKING,
                'request_context' => [
                    'tx' => $locked->txid,
                    'network' => $network,
                    'asset' => $asset,
                ],
            ]);

            return [
                'skipped' => false,
                'incoming' => $locked,
                'check' => $check,
                'network_asset' => [$network, $asset],
            ];
        });
    }

    /**
     * Skip paid tx-check when cached GET /usage already reports remaining_units = 0.
     *
     * @return array{error_code: string, manager_message: string, usage: array<string, mixed>}|null
     */
    private function preflightInsufficientBalance(): ?array
    {
        $cached = Cache::get(GetBlockAmlClient::USAGE_CACHE_KEY);
        if (! is_array($cached) || ($cached['ok'] ?? false) !== true) {
            return null;
        }

        if (($cached['remaining_units'] ?? null) !== 0) {
            return null;
        }

        return [
            'error_code' => GetBlockAmlError::INSUFFICIENT_BALANCE,
            'manager_message' => GetBlockAmlError::INSUFFICIENT_BALANCE_MESSAGE,
            'usage' => $cached,
        ];
    }

    /**
     * @param  array{error_code: string, manager_message: string, usage: array<string, mixed>}  $preflight
     * @return array{status: string, risk_score: int|null, provider_category: string|null, check_id: int|null, billed: bool, skipped: bool, message: string|null, error_code: string|null, manager_message: string|null}
     */
    private function recordPreflightFailure(
        CryptoIncomingTransaction $incoming,
        bool $forceRetry,
        array $preflight,
    ): array {
        $claim = $this->claimForCheck($incoming->id, $forceRetry);
        if ($claim['skipped']) {
            return array_merge($claim, [
                'error_code' => null,
                'manager_message' => null,
            ]);
        }

        /** @var CryptoIncomingTransaction $locked */
        $locked = $claim['incoming'];
        /** @var CryptoAmlCheck $check */
        $check = $claim['check'];

        CryptoLog::warning('crypto.aml.preflight_blocked', [
            'stage' => 'aml',
            'asset' => $locked->asset,
            'txid' => $locked->txid,
            'incoming_id' => $locked->id,
            'payment_id' => $locked->order_payment_id,
            'check_id' => $check->id,
            'error_code' => $preflight['error_code'],
            'remaining_units' => $preflight['usage']['remaining_units'] ?? null,
        ]);

        return $this->finalizeAndNotify(
            $locked->id,
            $check->id,
            CryptoAmlStatus::ERROR,
            null,
            null,
            null,
            [
                'preflight' => 'usage',
                'usage' => $preflight['usage']['data'] ?? $preflight['usage'],
            ],
            $preflight['manager_message'],
            billed: false,
            errorCode: $preflight['error_code'],
            managerMessage: $preflight['manager_message'],
        );
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array{status: string, risk_score: int|null, provider_category: string|null, check_id: int|null, billed: bool, skipped: bool, message: string|null, error_code: string|null, manager_message: string|null}
     */
    private function finalizeAndNotify(
        int $incomingId,
        int $checkId,
        string $status,
        ?int $riskScore,
        ?string $providerCategory,
        ?string $reportId,
        ?array $payload,
        ?string $errorMessage,
        bool $billed,
        ?string $errorCode = null,
        ?string $managerMessage = null,
    ): array {
        try {
            $result = $this->finalize(
                $incomingId,
                $checkId,
                $status,
                $riskScore,
                $providerCategory,
                $reportId,
                $payload,
                $errorMessage,
                $billed,
                $errorCode,
                $managerMessage,
            );
        } catch (Throwable $exception) {
            CryptoLog::error('crypto.aml.persist_failed', [
                'stage' => 'aml',
                'incoming_id' => $incomingId,
                'check_id' => $checkId,
                'status' => $status,
                'exception' => $exception,
            ]);
            throw $exception;
        }

        if (! ($result['skipped'] ?? false)) {
            try {
                $incoming = CryptoIncomingTransaction::query()
                    ->with(['orderPayment', 'latestAmlCheck'])
                    ->find($incomingId);
                if ($incoming?->orderPayment) {
                    $this->managerNotify->notifyAmlResultOnce($incoming->orderPayment, $incoming);
                }
            } catch (Throwable $exception) {
                Log::channel('telegram')->error('notifyAmlResultOnce failed after AML', [
                    'incoming_id' => $incomingId,
                    'exception' => $exception->getMessage(),
                ]);
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array{status: string, risk_score: int|null, provider_category: string|null, check_id: int|null, billed: bool, skipped: bool, message: string|null, error_code: string|null, manager_message: string|null}
     */
    private function finalize(
        int $incomingId,
        int $checkId,
        string $status,
        ?int $riskScore,
        ?string $providerCategory,
        ?string $reportId,
        ?array $payload,
        ?string $errorMessage,
        bool $billed,
        ?string $errorCode = null,
        ?string $managerMessage = null,
    ): array {
        return DB::transaction(function () use (
            $incomingId,
            $checkId,
            $status,
            $riskScore,
            $providerCategory,
            $reportId,
            $payload,
            $errorMessage,
            $billed,
            $errorCode,
            $managerMessage,
        ) {
            $locked = CryptoIncomingTransaction::query()
                ->whereKey($incomingId)
                ->lockForUpdate()
                ->first();

            $check = CryptoAmlCheck::query()
                ->whereKey($checkId)
                ->lockForUpdate()
                ->first();

            if ($locked === null || $check === null) {
                throw new RuntimeException('AML finalize target missing.');
            }

            // Another worker finished a newer claim — do not overwrite terminal billed result.
            if (
                $locked->aml_status !== CryptoAmlStatus::CHECKING
                && in_array($locked->aml_status, CryptoAmlStatus::terminalBilled(), true)
                && $check->status === CryptoAmlStatus::CHECKING
            ) {
                $check->forceFill([
                    'status' => CryptoAmlStatus::ERROR,
                    'error_message' => 'superseded_by_newer_terminal_result',
                    'checked_at' => now(),
                ])->save();

                return [
                    'status' => $locked->aml_status,
                    'risk_score' => $locked->aml_risk_score,
                    'provider_category' => $locked->aml_provider_category,
                    'check_id' => $check->id,
                    'billed' => false,
                    'skipped' => true,
                    'message' => 'superseded_by_newer_terminal_result',
                    'error_code' => null,
                    'manager_message' => null,
                ];
            }

            $now = now();

            $check->forceFill([
                'status' => $status,
                'risk_score' => $riskScore,
                'provider_category' => $providerCategory,
                'report_id' => $reportId,
                'response_payload' => $payload,
                'error_message' => $errorMessage !== null ? mb_substr($errorMessage, 0, 500) : null,
                'checked_at' => $now,
            ])->save();

            $locked->forceFill([
                'aml_status' => $status,
                'aml_risk_score' => $riskScore,
                'aml_provider_category' => $providerCategory,
                'aml_checked_at' => $now,
            ])->save();

            return [
                'status' => $status,
                'risk_score' => $riskScore,
                'provider_category' => $providerCategory,
                'check_id' => $check->id,
                'billed' => $billed,
                'skipped' => false,
                'message' => $errorMessage,
                'error_code' => $errorCode,
                'manager_message' => $managerMessage,
            ];
        });
    }

    /**
     * @return array{0: string, 1: string} [network, asset] for GetBlock tx-check
     */
    private function mapNetworkAndAsset(CryptoIncomingTransaction $tx): array
    {
        return match ($tx->asset) {
            CryptoIncomingTransaction::ASSET_BTC => ['btc', 'btc'],
            CryptoIncomingTransaction::ASSET_USDT => ['trx', 'usdt'],
            default => throw new RuntimeException('Unsupported asset for AML: '.$tx->asset),
        };
    }
}
