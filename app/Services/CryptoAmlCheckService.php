<?php

namespace App\Services;

use App\Models\CryptoAmlCheck;
use App\Models\CryptoIncomingTransaction;
use App\Services\Crypto\GetBlockAmlClient;
use App\Support\CryptoAmlStatus;
use App\Support\GetBlockRiskBand;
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
     *     message: string|null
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
            ];
        }

        $claim = $this->claimForCheck($incoming->id, $forceRetry);
        if ($claim['skipped']) {
            return $claim;
        }

        /** @var CryptoIncomingTransaction $locked */
        $locked = $claim['incoming'];
        /** @var CryptoAmlCheck $check */
        $check = $claim['check'];
        [$network, $asset] = $claim['network_asset'];

        // HTTP outside the DB lock so the row is not held during network I/O.
        try {
            $result = $this->client->checkTransaction($locked->txid, $network, $asset);
        } catch (Throwable $exception) {
            Log::error('crypto.aml.request_failed', [
                'incoming_id' => $locked->id,
                'txid' => $locked->txid,
                'exception' => $exception->getMessage(),
            ]);

            return $this->finalizeAndNotify(
                $locked->id,
                $check->id,
                CryptoAmlStatus::ERROR,
                null,
                null,
                null,
                null,
                'client_exception',
                billed: false,
            );
        }

        if (! $result['ok']) {
            return $this->finalizeAndNotify(
                $locked->id,
                $check->id,
                CryptoAmlStatus::ERROR,
                null,
                null,
                null,
                null,
                $result['error'] ?? 'request_failed',
                billed: false,
            );
        }

        $risk = $result['risk_score'];
        if ($risk === null) {
            return $this->finalizeAndNotify(
                $locked->id,
                $check->id,
                CryptoAmlStatus::UNKNOWN,
                null,
                null,
                $result['report_id'],
                $result['data'],
                $result['error'] ?? 'missing_or_invalid_riskScore',
                billed: true,
            );
        }

        $providerCategory = GetBlockRiskBand::fromScore($risk);
        $shopStatus = $this->shopDecisionFromScore($risk);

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
        );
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

            Log::warning('crypto.aml.checking_abandoned_unknown', [
                'incoming_id' => $locked->id,
                'txid' => $locked->txid,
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
                Log::warning('crypto.aml.stale_checking_resolved_unknown', [
                    'incoming_id' => $locked->id,
                    'txid' => $locked->txid,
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
     * @param  array<string, mixed>|null  $payload
     * @return array{status: string, risk_score: int|null, provider_category: string|null, check_id: int|null, billed: bool, skipped: bool, message: string|null}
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
    ): array {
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
        );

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
     * @return array{status: string, risk_score: int|null, provider_category: string|null, check_id: int|null, billed: bool, skipped: bool, message: string|null}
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
