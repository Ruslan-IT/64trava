<?php

namespace App\Services;

use App\Models\CryptoAmlCheck;
use App\Models\CryptoIncomingTransaction;
use App\Services\Crypto\GetBlockAmlClient;
use App\Support\CryptoAmlStatus;
use App\Support\CryptoLog;
use App\Support\GetBlockAmlError;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Explicit AML screening for a matched incoming deposit TX (GetBlock.net JSON-RPC).
 * Does not auto-confirm OrderPayment. Does not run on every chain poll.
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
            return $this->skipResult($incoming, 'aml_requires_matched_incoming');
        }

        $preflight = $this->preflightInsufficientBalance();
        if ($preflight !== null) {
            return $this->recordPreflightFailure($incoming, $forceRetry, $preflight);
        }

        // Resume free getresult when CHECKING already has report_id (no new paid call).
        if ($incoming->aml_status === CryptoAmlStatus::CHECKING) {
            $resume = $this->resumeCheckingIfPossible($incoming);
            if ($resume !== null) {
                return $resume;
            }
        }

        // Recover UNKNOWN via free findreport before any new paid checktx.
        if ($forceRetry && $incoming->aml_status === CryptoAmlStatus::UNKNOWN) {
            $recovered = $this->tryRecoverViaFindReport($incoming);
            if ($recovered !== null) {
                return $recovered;
            }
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
        $map = $this->mapCurrency($locked);
        $addr = (string) $locked->to_address;

        $logBase = [
            'stage' => 'aml',
            'asset' => $locked->asset,
            'network' => $map['network'],
            'txid' => $locked->txid,
            'payment_id' => $locked->order_payment_id,
            'incoming_id' => $locked->id,
            'check_id' => $check->id,
        ];

        $this->persistRequestContext($check, $map, $addr);

        try {
            $foundHash = $this->resolveExistingReportHash($locked->txid, $map['find_currency'], $logBase);

            if ($foundHash === false) {
                $code = GetBlockAmlError::AMBIGUOUS_FIND;
                $msg = GetBlockAmlError::managerMessage($code);

                return $this->finalizeAndNotify(
                    $locked->id,
                    $check->id,
                    CryptoAmlStatus::ERROR,
                    null,
                    null,
                    null,
                    null,
                    $msg,
                    billed: false,
                    errorCode: $code,
                    managerMessage: $msg,
                );
            }

            $billed = false;
            $checkHash = $foundHash;

            if ($checkHash === null) {
                $paid = $this->client->checkTx($locked->txid, $addr, $map['check_currency']);

                if ($paid['connection_lost']) {
                    $code = GetBlockAmlError::LOST_AFTER_PAID;
                    $msg = GetBlockAmlError::managerMessage($code);

                    CryptoLog::warning('crypto.aml.lost_after_paid', array_merge($logBase, [
                        'error_code' => $code,
                        'message' => $paid['error'],
                    ]));

                    return $this->finalizeAndNotify(
                        $locked->id,
                        $check->id,
                        CryptoAmlStatus::UNKNOWN,
                        null,
                        null,
                        null,
                        ['connection_lost_after_checktx' => true, 'error' => $paid['error']],
                        $msg,
                        billed: false,
                        errorCode: $code,
                        managerMessage: $msg,
                    );
                }

                if (! $paid['ok']) {
                    $code = $paid['error_code'] ?? GetBlockAmlError::UNKNOWN;
                    $msg = GetBlockAmlError::managerMessage($code, $paid['error'] ?? null);

                    CryptoLog::error('crypto.aml.checktx_failed', array_merge($logBase, [
                        'http_status' => $paid['http_status'] ?? null,
                        'error_code' => $code,
                        'message' => $paid['error'] ?? null,
                    ]));

                    return $this->finalizeAndNotify(
                        $locked->id,
                        $check->id,
                        CryptoAmlStatus::ERROR,
                        null,
                        null,
                        null,
                        $paid['raw'],
                        $msg,
                        billed: false,
                        errorCode: $code,
                        managerMessage: $msg,
                    );
                }

                $checkHash = $paid['check_hash'];
                $billed = true;
                $this->persistReportHash($check->id, $checkHash, $paid['raw']);
            } else {
                $this->persistReportHash($check->id, $checkHash, null);
            }

            return $this->pollAndFinalize(
                $locked->id,
                $check->id,
                (string) $checkHash,
                $billed,
                $logBase,
            );
        } catch (Throwable $exception) {
            $code = str_contains(mb_strtolower($exception->getMessage()), 'token is not configured')
                ? GetBlockAmlError::MISSING_TOKEN
                : GetBlockAmlError::UNKNOWN;
            $msg = GetBlockAmlError::managerMessage($code, $exception->getMessage());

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
                $msg,
                billed: false,
                errorCode: $code,
                managerMessage: $msg,
            );
        }
    }

    /**
     * Free checkup.ping for admin connectivity check.
     *
     * @return array{ok: bool, label: string, error_code: string|null}
     */
    public function pingConnection(): array
    {
        try {
            $ping = $this->client->ping();
        } catch (Throwable $exception) {
            $code = str_contains(mb_strtolower($exception->getMessage()), 'token is not configured')
                ? GetBlockAmlError::MISSING_TOKEN
                : GetBlockAmlError::UNKNOWN;

            $this->logPingResult(
                ok: false,
                requestId: null,
                httpStatus: null,
                rpcCode: null,
                error: $exception->getMessage(),
                errorCode: $code,
            );

            return [
                'ok' => false,
                'label' => GetBlockAmlError::managerMessage($code, $exception->getMessage()),
                'error_code' => $code,
            ];
        }

        if ($ping['ok']) {
            $this->logPingResult(
                ok: true,
                requestId: $ping['request_id'] ?? null,
                httpStatus: $ping['http_status'] ?? null,
                rpcCode: $ping['rpc_code'] ?? null,
                error: null,
                errorCode: null,
            );

            return [
                'ok' => true,
                'label' => 'GetBlock.net AML: соединение OK (checkup.ping).',
                'error_code' => null,
            ];
        }

        $code = $ping['error_code'] ?? GetBlockAmlError::UNKNOWN;

        $this->logPingResult(
            ok: false,
            requestId: $ping['request_id'] ?? null,
            httpStatus: $ping['http_status'] ?? null,
            rpcCode: $ping['rpc_code'] ?? null,
            error: $ping['error'] ?? null,
            errorCode: $code,
        );

        return [
            'ok' => false,
            'label' => GetBlockAmlError::managerMessage($code, $ping['error'] ?? null),
            'error_code' => $code,
        ];
    }

    private function logPingResult(
        bool $ok,
        mixed $requestId,
        mixed $httpStatus,
        mixed $rpcCode,
        mixed $error,
        ?string $errorCode,
    ): void {
        $safeError = is_string($error) ? $this->safePingErrorText($error) : null;

        $context = [
            'stage' => 'aml_ping',
            'method' => 'checkup.ping',
            'request_id' => is_string($requestId) ? $requestId : null,
            'http_status' => is_numeric($httpStatus) ? (int) $httpStatus : null,
            'rpc_code' => is_numeric($rpcCode) ? (int) $rpcCode : null,
            'error' => $safeError,
            'error_code' => $errorCode,
            'ok' => $ok,
        ];

        if ($ok) {
            CryptoLog::info('crypto.aml.ping', $context);

            return;
        }

        CryptoLog::warning('crypto.aml.ping', $context);
    }

    private function safePingErrorText(string $error): string
    {
        $redacted = preg_replace('/Bearer\s+\S+/i', 'Bearer [redacted]', $error) ?? $error;
        $redacted = preg_replace('/Authorization:\s*\S+/i', 'Authorization: [redacted]', $redacted) ?? $redacted;

        return mb_substr($redacted, 0, 300);
    }

    /**
     * Last known cheks_left from provider meta (not a dedicated usage API).
     *
     * @return array{ok: bool, cheks_left: int|null, cheks_used: int|null, fetched_at: string|null, label: string}
     */
    public function usageSnapshot(bool $forceRefresh = false): array
    {
        if ($forceRefresh) {
            // Ping does not refresh balance; only show cached meta.
            $ping = $this->pingConnection();
            $meta = $this->client->metaSnapshot();
            if (! $ping['ok']) {
                return array_merge($meta, [
                    'ok' => false,
                    'label' => $ping['label'].' '.$meta['label'],
                ]);
            }

            return $meta;
        }

        return $this->client->metaSnapshot();
    }

    /**
     * Risk score scale on getblock.net is ambiguous until confirmed in config.
     * Successful reports stay REVIEW; raw score is kept in response_payload.
     */
    public function shopDecisionFromScore(int|float $riskScore): string
    {
        if (! (bool) config('services.getblock_net_aml.score_scale_confirmed', false)) {
            return CryptoAmlStatus::REVIEW;
        }

        $cleanMax = max(0, min(100, (int) config('services.getblock_net_aml.clean_max_score', 24)));
        $suspiciousMin = max(0, min(100, (int) config('services.getblock_net_aml.suspicious_min_score', 50)));
        if ($cleanMax >= $suspiciousMin) {
            $cleanMax = 24;
            $suspiciousMin = 50;
        }

        $score = (int) round((float) $riskScore);
        if ($score <= $cleanMax) {
            return CryptoAmlStatus::CLEAN;
        }
        if ($score >= $suspiciousMin) {
            return CryptoAmlStatus::SUSPICIOUS;
        }

        return CryptoAmlStatus::REVIEW;
    }

    /**
     * @return array{status: string, risk_score: int|null, provider_category: string|null, check_id: int|null, billed: bool, skipped: bool, message: string|null, error_code?: string|null, manager_message?: string|null}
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
                    'error_code' => null,
                    'manager_message' => null,
                ];
            }

            $orphan = CryptoAmlCheck::query()
                ->where('crypto_incoming_transaction_id', $locked->id)
                ->where('status', CryptoAmlStatus::CHECKING)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            $now = now();
            $msg = GetBlockAmlError::managerMessage(GetBlockAmlError::LOST_AFTER_PAID);
            if ($orphan) {
                $orphan->forceFill([
                    'status' => CryptoAmlStatus::UNKNOWN,
                    'error_message' => mb_substr($msg, 0, 500),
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
                'error_code' => GetBlockAmlError::LOST_AFTER_PAID,
                'manager_message' => $msg,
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
     * @param  array<string, mixed>  $logBase
     * @return string|null|false null = not found (may pay); string = reuse hash; false = ambiguous
     */
    private function resolveExistingReportHash(string $txid, string $findCurrency, array $logBase): string|null|false
    {
        $found = $this->client->findReport($txid, $findCurrency);

        if ($found['ambiguous'] || (! $found['ok'] && ! $found['not_found'])) {
            CryptoLog::warning('crypto.aml.findreport_ambiguous', array_merge($logBase, [
                'error_code' => $found['error_code'] ?? null,
                'message' => $found['error'] ?? null,
            ]));

            return false;
        }

        if ($found['not_found'] || $found['checks'] === []) {
            return null;
        }

        foreach ($found['checks'] as $item) {
            $tx = (string) ($item['transaction'] ?? '');
            if ($tx !== '' && strcasecmp($tx, $txid) === 0 && is_string($item['hash'] ?? null) && $item['hash'] !== '') {
                CryptoLog::info('crypto.aml.findreport_reuse', array_merge($logBase, [
                    'report_id' => $item['hash'],
                ]));

                return (string) $item['hash'];
            }
        }

        // Checks present but none match this TXID — do not bill blindly.
        CryptoLog::warning('crypto.aml.findreport_no_txid_match', $logBase);

        return false;
    }

    /**
     * @param  array<string, mixed>  $logBase
     * @return array{status: string, risk_score: int|null, provider_category: string|null, check_id: int|null, billed: bool, skipped: bool, message: string|null, error_code: string|null, manager_message: string|null}
     */
    private function pollAndFinalize(
        int $incomingId,
        int $checkId,
        string $checkHash,
        bool $billed,
        array $logBase,
    ): array {
        $intervalMs = max(200, (int) config('services.getblock_net_aml.poll_interval_ms', 1500));
        $maxAttempts = max(1, (int) config('services.getblock_net_aml.poll_max_attempts', 20));

        $lastRaw = null;
        $lastStatus = null;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $result = $this->client->getResult($checkHash);
            $lastRaw = $result['raw'] ?? $result['check'];

            if (! $result['ok']) {
                $code = $result['error_code'] ?? GetBlockAmlError::UNKNOWN;
                $msg = GetBlockAmlError::managerMessage($code, $result['error'] ?? null);

                return $this->finalizeAndNotify(
                    $incomingId,
                    $checkId,
                    CryptoAmlStatus::ERROR,
                    null,
                    null,
                    $checkHash,
                    $lastRaw,
                    $msg,
                    billed: $billed,
                    errorCode: $code,
                    managerMessage: $msg,
                );
            }

            $lastStatus = $result['status'];

            if ($result['status'] === 'SUCCESS') {
                return $this->finalizeSuccess(
                    $incomingId,
                    $checkId,
                    $checkHash,
                    $result,
                    $billed,
                    $logBase,
                );
            }

            if (in_array($result['status'], ['FAILED', 'ERROR', 'CANCELLED'], true)) {
                $code = GetBlockAmlError::UNKNOWN_STATUS;
                $msg = GetBlockAmlError::managerMessage($code, 'status='.$result['status']);

                return $this->finalizeAndNotify(
                    $incomingId,
                    $checkId,
                    CryptoAmlStatus::ERROR,
                    null,
                    null,
                    $checkHash,
                    $lastRaw,
                    $msg,
                    billed: $billed,
                    errorCode: $code,
                    managerMessage: $msg,
                );
            }

            if ($attempt < $maxAttempts) {
                usleep($intervalMs * 1000);
            }
        }

        // Still pending after polls — keep CHECKING with saved hash for later resume.
        CryptoLog::warning('crypto.aml.getresult_still_pending', array_merge($logBase, [
            'report_id' => $checkHash,
            'provider_status' => $lastStatus,
        ]));

        $this->persistPendingPoll($checkId, $checkHash, $lastRaw, $lastStatus);

        return [
            'status' => CryptoAmlStatus::CHECKING,
            'risk_score' => null,
            'provider_category' => null,
            'check_id' => $checkId,
            'billed' => $billed,
            'skipped' => false,
            'message' => 'aml_result_pending',
            'error_code' => null,
            'manager_message' => 'AML-отчёт GetBlock.net ещё формируется. Повторите получение результата позже (без нового платного запроса).',
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $logBase
     * @return array{status: string, risk_score: int|null, provider_category: string|null, check_id: int|null, billed: bool, skipped: bool, message: string|null, error_code: string|null, manager_message: string|null}
     */
    private function finalizeSuccess(
        int $incomingId,
        int $checkId,
        string $checkHash,
        array $result,
        bool $billed,
        array $logBase,
    ): array {
        $riskRaw = $result['riskscore'];
        // Keep the original provider JSON. Display fields are read from it later.
        $payload = is_array($result['raw'] ?? null)
            ? $result['raw']
            : (is_array($result['check'] ?? null) ? $result['check'] : null);

        if ($riskRaw === null || $riskRaw === '') {
            $code = GetBlockAmlError::MISSING_SCORE;
            $msg = GetBlockAmlError::managerMessage($code);

            return $this->finalizeAndNotify(
                $incomingId,
                $checkId,
                CryptoAmlStatus::UNKNOWN,
                null,
                null,
                $checkHash,
                $payload,
                $msg,
                billed: $billed,
                errorCode: $code,
                managerMessage: $msg,
            );
        }

        // Until scale is confirmed: always REVIEW; keep original score in JSON; DB int only if whole 0–100.
        $shopStatus = $this->shopDecisionFromScore(is_numeric($riskRaw) ? $riskRaw + 0 : 0);
        $storedScore = $this->nullableStoredScore($riskRaw);

        CryptoLog::info('crypto.aml.completed', array_merge($logBase, [
            'status' => $shopStatus,
            'risk_score' => $storedScore,
            'riskscore_raw' => $riskRaw,
            'has_report_id' => true,
            'billed' => $billed,
        ]));

        return $this->finalizeAndNotify(
            $incomingId,
            $checkId,
            $shopStatus,
            $storedScore,
            null,
            $checkHash,
            is_array($payload) ? $payload : null,
            null,
            billed: $billed,
            errorCode: null,
            managerMessage: null,
        );
    }

    private function nullableStoredScore(mixed $riskRaw): ?int
    {
        if (! is_numeric($riskRaw)) {
            return null;
        }

        $float = (float) $riskRaw;
        if ($float >= 0 && $float <= 100 && abs($float - round($float)) < 0.00001) {
            return (int) round($float);
        }

        return null;
    }

    /**
     * @return array{status: string, risk_score: int|null, provider_category: string|null, check_id: int|null, billed: bool, skipped: bool, message: string|null, error_code: string|null, manager_message: string|null}|null
     */
    private function resumeCheckingIfPossible(CryptoIncomingTransaction $incoming): ?array
    {
        $check = CryptoAmlCheck::query()
            ->where('crypto_incoming_transaction_id', $incoming->id)
            ->where('status', CryptoAmlStatus::CHECKING)
            ->orderByDesc('id')
            ->first();

        if ($check === null || ! filled($check->report_id)) {
            return null;
        }

        $staleSeconds = max(30, (int) config('services.getblock_net_aml.checking_stale_seconds', 120));
        $touched = $incoming->updated_at ?? $incoming->aml_checked_at;
        $isStale = $touched === null || $touched->lt(now()->subSeconds($staleSeconds));

        if (! $isStale) {
            return [
                'skipped' => true,
                'status' => CryptoAmlStatus::CHECKING,
                'risk_score' => $incoming->aml_risk_score,
                'provider_category' => $incoming->aml_provider_category,
                'check_id' => $check->id,
                'billed' => false,
                'message' => 'aml_check_already_in_progress',
                'error_code' => null,
                'manager_message' => null,
            ];
        }

        return $this->pollAndFinalize(
            $incoming->id,
            $check->id,
            (string) $check->report_id,
            billed: false,
            logBase: [
                'stage' => 'aml',
                'asset' => $incoming->asset,
                'txid' => $incoming->txid,
                'incoming_id' => $incoming->id,
                'check_id' => $check->id,
                'resume' => true,
            ],
        );
    }

    /**
     * @return array{status: string, risk_score: int|null, provider_category: string|null, check_id: int|null, billed: bool, skipped: bool, message: string|null, error_code: string|null, manager_message: string|null}|null
     */
    private function tryRecoverViaFindReport(CryptoIncomingTransaction $incoming): ?array
    {
        $map = $this->mapCurrency($incoming);

        try {
            $hash = $this->resolveExistingReportHash($incoming->txid, $map['find_currency'], [
                'stage' => 'aml',
                'txid' => $incoming->txid,
                'incoming_id' => $incoming->id,
                'recover' => true,
            ]);
        } catch (Throwable) {
            return null;
        }

        if (! is_string($hash) || $hash === '') {
            return null;
        }

        $claim = $this->claimForCheck($incoming->id, forceRetry: true);
        if ($claim['skipped']) {
            return array_merge($claim, [
                'error_code' => null,
                'manager_message' => null,
            ]);
        }

        /** @var CryptoAmlCheck $check */
        $check = $claim['check'];
        $this->persistReportHash($check->id, $hash, null);

        return $this->pollAndFinalize(
            $incoming->id,
            $check->id,
            $hash,
            billed: false,
            logBase: [
                'stage' => 'aml',
                'txid' => $incoming->txid,
                'incoming_id' => $incoming->id,
                'check_id' => $check->id,
                'recovered' => true,
            ],
        );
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
                $orphan = CryptoAmlCheck::query()
                    ->where('crypto_incoming_transaction_id', $locked->id)
                    ->where('status', CryptoAmlStatus::CHECKING)
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->first();

                if ($orphan && filled($orphan->report_id)) {
                    return [
                        'skipped' => true,
                        'status' => CryptoAmlStatus::CHECKING,
                        'risk_score' => $locked->aml_risk_score,
                        'provider_category' => $locked->aml_provider_category,
                        'check_id' => $orphan->id,
                        'billed' => false,
                        'message' => 'aml_check_already_in_progress',
                    ];
                }

                $staleSeconds = max(30, (int) config('services.getblock_net_aml.checking_stale_seconds', 120));
                $touched = $locked->updated_at ?? $locked->aml_checked_at;
                $isStale = $touched === null || $touched->lt(now()->subSeconds($staleSeconds));

                if (! $isStale) {
                    return [
                        'skipped' => true,
                        'status' => CryptoAmlStatus::CHECKING,
                        'risk_score' => $locked->aml_risk_score,
                        'provider_category' => $locked->aml_provider_category,
                        'check_id' => $orphan?->id,
                        'billed' => false,
                        'message' => 'aml_check_already_in_progress',
                    ];
                }

                CryptoLog::warning('crypto.aml.stale_checking_resolved_unknown', [
                    'stage' => 'aml',
                    'asset' => $locked->asset,
                    'txid' => $locked->txid,
                    'incoming_id' => $locked->id,
                    'payment_id' => $locked->order_payment_id,
                    'message' => 'stale_checking_unresolved_possibly_billed',
                ]);

                $now = now();
                $msg = GetBlockAmlError::managerMessage(GetBlockAmlError::LOST_AFTER_PAID);
                if ($orphan) {
                    $orphan->forceFill([
                        'status' => CryptoAmlStatus::UNKNOWN,
                        'error_message' => mb_substr($msg, 0, 500),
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

            $map = $this->mapCurrency($locked);

            $locked->forceFill([
                'aml_status' => CryptoAmlStatus::CHECKING,
            ])->save();

            $check = CryptoAmlCheck::query()->create([
                'crypto_incoming_transaction_id' => $locked->id,
                'order_payment_id' => $locked->order_payment_id,
                'provider' => CryptoAmlCheck::PROVIDER_GETBLOCK,
                'network' => $map['network'],
                'asset' => $map['asset'],
                'txid' => $locked->txid,
                'status' => CryptoAmlStatus::CHECKING,
                'request_context' => [
                    'tx' => $locked->txid,
                    'addr' => $locked->to_address,
                    'currency' => $map['check_currency'],
                    'find_currency' => $map['find_currency'],
                    'provider' => 'getblock.net',
                ],
            ]);

            return [
                'skipped' => false,
                'incoming' => $locked,
                'check' => $check,
                'network_asset' => [$map['network'], $map['asset']],
            ];
        });
    }

    /**
     * @return array{error_code: string, manager_message: string, usage: array<string, mixed>}|null
     */
    private function preflightInsufficientBalance(): ?array
    {
        $cached = Cache::get(GetBlockAmlClient::META_CACHE_KEY);
        if (! is_array($cached) || ! array_key_exists('cheks_left', $cached)) {
            return null;
        }

        if (($cached['cheks_left'] ?? null) !== 0) {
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

        return $this->finalizeAndNotify(
            $locked->id,
            $check->id,
            CryptoAmlStatus::ERROR,
            null,
            null,
            null,
            ['preflight' => 'meta', 'meta' => $preflight['usage']],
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

        if (! ($result['skipped'] ?? false) && $status !== CryptoAmlStatus::CHECKING) {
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

            if (
                $locked->aml_status !== CryptoAmlStatus::CHECKING
                && in_array($locked->aml_status, CryptoAmlStatus::terminalBilled(), true)
                && $check->status === CryptoAmlStatus::CHECKING
                && $status !== CryptoAmlStatus::CHECKING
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
                'report_id' => $reportId ?? $check->report_id,
                'response_payload' => $payload ?? $check->response_payload,
                'error_message' => $errorMessage !== null ? mb_substr($errorMessage, 0, 500) : null,
                'checked_at' => $status === CryptoAmlStatus::CHECKING ? $check->checked_at : $now,
            ])->save();

            $locked->forceFill([
                'aml_status' => $status,
                'aml_risk_score' => $riskScore,
                'aml_provider_category' => $providerCategory,
                'aml_checked_at' => $status === CryptoAmlStatus::CHECKING ? $locked->aml_checked_at : $now,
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
     * @param  array{network: string, asset: string, check_currency: string, find_currency: string}  $map
     */
    private function persistRequestContext(CryptoAmlCheck $check, array $map, string $addr): void
    {
        $check->forceFill([
            'request_context' => array_merge((array) $check->request_context, [
                'tx' => $check->txid,
                'addr' => $addr,
                'currency' => $map['check_currency'],
                'find_currency' => $map['find_currency'],
                'provider' => 'getblock.net',
            ]),
        ])->save();
    }

    private function persistReportHash(int $checkId, string $hash, ?array $raw): void
    {
        DB::transaction(function () use ($checkId, $hash, $raw) {
            $check = CryptoAmlCheck::query()->whereKey($checkId)->lockForUpdate()->first();
            if ($check === null) {
                return;
            }

            $payload = $check->response_payload;
            if ($raw !== null) {
                $payload = $raw;
            }

            $check->forceFill([
                'report_id' => $hash,
                'response_payload' => $payload,
            ])->save();
        });
    }

    private function persistPendingPoll(int $checkId, string $hash, mixed $raw, ?string $providerStatus): void
    {
        DB::transaction(function () use ($checkId, $hash, $raw, $providerStatus) {
            $check = CryptoAmlCheck::query()->whereKey($checkId)->lockForUpdate()->first();
            if ($check === null) {
                return;
            }

            // Do not rewrite the provider JSON while the report is still pending.
            $payload = is_array($raw) ? $raw : ['provider_status' => $providerStatus];

            $check->forceFill([
                'report_id' => $hash,
                'status' => CryptoAmlStatus::CHECKING,
                'response_payload' => $payload,
            ])->save();
        });
    }

    /**
     * @return array{network: string, asset: string, check_currency: string, find_currency: string}
     */
    private function mapCurrency(CryptoIncomingTransaction $tx): array
    {
        return match ($tx->asset) {
            CryptoIncomingTransaction::ASSET_BTC => [
                'network' => 'btc',
                'asset' => 'btc',
                'check_currency' => 'BTC',
                'find_currency' => 'BTC',
            ],
            CryptoIncomingTransaction::ASSET_USDT => [
                'network' => 'trx',
                'asset' => 'usdt',
                'check_currency' => 'USDT_TRC20',
                'find_currency' => 'TRX',
            ],
            default => throw new RuntimeException('Unsupported asset for AML: '.$tx->asset),
        };
    }

    /**
     * @return array{status: string, risk_score: int|null, provider_category: string|null, check_id: int|null, billed: bool, skipped: bool, message: string|null, error_code: string|null, manager_message: string|null}
     */
    private function skipResult(CryptoIncomingTransaction $incoming, string $message): array
    {
        return [
            'status' => $incoming->aml_status ?? CryptoAmlStatus::NONE,
            'risk_score' => $incoming->aml_risk_score,
            'provider_category' => $incoming->aml_provider_category,
            'check_id' => null,
            'billed' => false,
            'skipped' => true,
            'message' => $message,
            'error_code' => null,
            'manager_message' => null,
        ];
    }
}
