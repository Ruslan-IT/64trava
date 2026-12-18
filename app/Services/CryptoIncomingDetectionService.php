<?php

namespace App\Services;

use App\Models\CryptoIncomingTransaction;
use App\Services\Crypto\MempoolSpaceClient;
use App\Services\Crypto\TronGridClient;
use App\Support\CryptoLog;
use Illuminate\Support\Carbon;
use Throwable;

class CryptoIncomingDetectionService
{
    /**
     * Matches crypto_incoming_transactions.amount string(64) from the migration.
     */
    public const AMOUNT_MAX_LENGTH = 64;

    public function __construct(
        private readonly CryptoWalletSettingsService $wallets,
        private readonly MempoolSpaceClient $mempool,
        private readonly TronGridClient $tronGrid,
        private readonly CryptoAddressMonitorService $monitors,
    ) {}

    /**
     * @return array{created: int, updated: int, skipped: int, ignored_old: int}
     */
    public function detectBtc(): array
    {
        $settings = $this->wallets->publicSettings();
        $address = trim((string) ($settings['btc_address'] ?? ''));

        if ($address === '' || ! $this->wallets->isValidBtcAddress($address)) {
            CryptoLog::info('crypto.detect.btc.skipped', [
                'stage' => 'detect',
                'asset' => 'btc',
                'network' => 'bitcoin',
                'reason' => 'no_valid_btc_address',
            ]);

            return ['created' => 0, 'updated' => 0, 'skipped' => 0, 'ignored_old' => 0];
        }

        $startedAt = microtime(true);
        $monitor = $this->monitors->ensure(CryptoIncomingTransaction::ASSET_BTC, $address);

        CryptoLog::info('crypto.detect.btc.start', [
            'stage' => 'detect',
            'asset' => 'btc',
            'network' => 'bitcoin',
            'address' => $address,
            'monitored_from_at' => optional($monitor->monitored_from_at)?->toIso8601String(),
            'endpoint' => rtrim((string) config('services.mempool.base_url', 'https://mempool.space'), '/').'/api/address/{address}/txs',
        ]);

        $tipHeight = $this->mempool->tipHeight();
        $transactions = $this->mempool->addressTransactions($address);

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $ignoredOld = 0;

        foreach ($transactions as $tx) {
            if (! is_array($tx)) {
                $skipped++;
                continue;
            }

            try {
                $parsed = $this->parseBtcIncoming($tx, $address, $tipHeight);

                if ($parsed === null) {
                    $skipped++;
                    continue;
                }

                $result = $this->persistIncoming($parsed, $monitor);
                $created += $result['created'];
                $updated += $result['updated'];
                $ignoredOld += $result['ignored_old'];
            } catch (Throwable $exception) {
                $skipped++;
                CryptoLog::warning('crypto.detect.btc.row_failed', [
                    'stage' => 'detect',
                    'asset' => 'btc',
                    'network' => 'bitcoin',
                    'txid' => is_string($tx['txid'] ?? null) ? $tx['txid'] : null,
                    'exception' => $exception,
                ]);
            }
        }

        $stats = [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'ignored_old' => $ignoredOld,
        ];

        CryptoLog::info('crypto.detect.btc.done', array_merge($stats, [
            'stage' => 'detect',
            'asset' => 'btc',
            'network' => 'bitcoin',
            'address' => $address,
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            'fetched' => count($transactions),
        ]));

        return $stats;
    }

    /**
     * @return array{created: int, updated: int, skipped: int, ignored_old: int}
     */
    public function detectUsdt(): array
    {
        $settings = $this->wallets->publicSettings();
        $address = trim((string) ($settings['usdt_address'] ?? ''));

        if ($address === '' || ! $this->wallets->isValidUsdtTrc20Address($address)) {
            CryptoLog::info('crypto.detect.usdt.skipped', [
                'stage' => 'detect',
                'asset' => 'usdt',
                'network' => 'trc20',
                'reason' => 'no_valid_usdt_address',
            ]);

            return ['created' => 0, 'updated' => 0, 'skipped' => 0, 'ignored_old' => 0];
        }

        $startedAt = microtime(true);
        $monitor = $this->monitors->ensure(CryptoIncomingTransaction::ASSET_USDT, $address);

        CryptoLog::info('crypto.detect.usdt.start', [
            'stage' => 'detect',
            'asset' => 'usdt',
            'network' => 'trc20',
            'address' => $address,
            'contract' => TronGridClient::USDT_TRC20_CONTRACT,
            'monitored_from_at' => optional($monitor->monitored_from_at)?->toIso8601String(),
        ]);

        $rows = $this->tronGrid->incomingTrc20Transfers($address);

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $ignoredOld = 0;

        foreach ($rows as $row) {
            if (! is_array($row)) {
                $skipped++;
                continue;
            }

            try {
                $parsed = $this->parseUsdtIncoming($row, $address);

                if ($parsed === null) {
                    $skipped++;
                    continue;
                }

                $result = $this->persistIncoming($parsed, $monitor);
                $created += $result['created'];
                $updated += $result['updated'];
                $ignoredOld += $result['ignored_old'];
            } catch (Throwable $exception) {
                $skipped++;
                CryptoLog::warning('crypto.detect.usdt.row_failed', [
                    'stage' => 'detect',
                    'asset' => 'usdt',
                    'network' => 'trc20',
                    'txid' => is_string($row['transaction_id'] ?? null) ? $row['transaction_id'] : null,
                    'exception' => $exception,
                ]);
            }
        }

        $stats = [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'ignored_old' => $ignoredOld,
        ];

        CryptoLog::info('crypto.detect.usdt.done', array_merge($stats, [
            'stage' => 'detect',
            'asset' => 'usdt',
            'network' => 'trc20',
            'address' => $address,
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            'fetched' => count($rows),
        ]));

        return $stats;
    }

    /**
     * @param  array<string, mixed>  $tx
     * @return array{
     *     asset: string,
     *     network: string,
     *     txid: string,
     *     to_address: string,
     *     amount: string,
     *     confirmed: bool,
     *     confirmations: int,
     *     occurred_at: Carbon|null,
     *     raw: array<string, mixed>
     * }|null
     */
    private function parseBtcIncoming(array $tx, string $watchAddress, int $tipHeight): ?array
    {
        $txid = trim((string) ($tx['txid'] ?? ''));

        if ($txid === '') {
            return null;
        }

        $receivedSats = 0;
        $matchedVouts = 0;
        $vouts = $tx['vout'] ?? [];

        if (! is_array($vouts)) {
            return null;
        }

        foreach ($vouts as $vout) {
            if (! is_array($vout)) {
                continue;
            }

            $outAddress = (string) ($vout['scriptpubkey_address'] ?? '');

            if ($outAddress === '' || ! hash_equals(strtolower($watchAddress), strtolower($outAddress))) {
                continue;
            }

            $value = $vout['value'] ?? null;
            if (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
                CryptoLog::warning('crypto.detect.btc.invalid_vout_value', [
                    'txid' => $txid,
                    'value' => $value,
                ]);

                return null;
            }

            $receivedSats += (int) $value;
            $matchedVouts++;
        }

        // Only store when watch address actually appears in vout (incoming), not merely in address history.
        if ($matchedVouts === 0 || $receivedSats <= 0) {
            return null;
        }

        $amount = $this->formatBtcAmount($receivedSats);
        if (! $this->isPersistableAmount($amount)) {
            CryptoLog::warning('crypto.detect.btc.amount_rejected', [
                'txid' => $txid,
                'received_sats' => $receivedSats,
                'amount' => $amount,
                'max_length' => self::AMOUNT_MAX_LENGTH,
            ]);

            return null;
        }

        $status = is_array($tx['status'] ?? null) ? $tx['status'] : [];
        $confirmed = (bool) ($status['confirmed'] ?? false);
        $blockHeight = isset($status['block_height']) ? (int) $status['block_height'] : null;
        $confirmations = 0;

        if ($confirmed && $blockHeight !== null && $blockHeight > 0 && $tipHeight >= $blockHeight) {
            $confirmations = $tipHeight - $blockHeight + 1;
        }

        $occurredAt = null;
        if (isset($status['block_time']) && is_numeric($status['block_time'])) {
            $occurredAt = Carbon::createFromTimestamp((int) $status['block_time']);
        }

        return [
            'asset' => CryptoIncomingTransaction::ASSET_BTC,
            'network' => CryptoIncomingTransaction::NETWORK_BITCOIN,
            'txid' => $txid,
            'to_address' => $watchAddress,
            'amount' => $amount,
            'confirmed' => $confirmed,
            'confirmations' => $confirmations,
            'occurred_at' => $occurredAt,
            'raw' => [
                'txid' => $txid,
                'received_sats' => $receivedSats,
                'matched_vouts' => $matchedVouts,
                'status' => $status,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{
     *     asset: string,
     *     network: string,
     *     txid: string,
     *     to_address: string,
     *     amount: string,
     *     confirmed: bool,
     *     confirmations: int|null,
     *     occurred_at: Carbon|null,
     *     raw: array<string, mixed>
     * }|null
     */
    private function parseUsdtIncoming(array $row, string $watchAddress): ?array
    {
        $txid = trim((string) ($row['transaction_id'] ?? ''));
        $to = trim((string) ($row['to'] ?? ''));

        if ($txid === '' || $to === '' || ! hash_equals(strtolower($watchAddress), strtolower($to))) {
            return null;
        }

        $contract = trim((string) data_get($row, 'token_info.address', ''));
        if ($contract === '' || strcasecmp($contract, TronGridClient::USDT_TRC20_CONTRACT) !== 0) {
            CryptoLog::info('crypto.detect.usdt.skipped_non_usdt_contract', [
                'txid' => $txid,
                'contract' => $contract !== '' ? $contract : null,
            ]);

            return null;
        }

        $symbol = strtoupper(trim((string) data_get($row, 'token_info.symbol', '')));
        if ($symbol !== '' && $symbol !== 'USDT') {
            CryptoLog::info('crypto.detect.usdt.skipped_non_usdt_symbol', [
                'txid' => $txid,
                'symbol' => $symbol,
            ]);

            return null;
        }

        $decimalsRaw = data_get($row, 'token_info.decimals');
        if (! is_int($decimalsRaw) && ! (is_string($decimalsRaw) && ctype_digit($decimalsRaw))) {
            CryptoLog::warning('crypto.detect.usdt.invalid_decimals', [
                'txid' => $txid,
                'decimals' => $decimalsRaw,
            ]);

            return null;
        }

        $decimals = (int) $decimalsRaw;
        // Official USDT TRC-20 uses 6 decimals; reject unexpected values instead of guessing.
        if ($decimals !== 6) {
            CryptoLog::warning('crypto.detect.usdt.unexpected_decimals', [
                'txid' => $txid,
                'decimals' => $decimals,
            ]);

            return null;
        }

        $rawValue = $this->normalizeIntegerString($row['value'] ?? null);
        if ($rawValue === null || $rawValue === '0') {
            CryptoLog::warning('crypto.detect.usdt.invalid_value', [
                'txid' => $txid,
                'value' => $row['value'] ?? null,
            ]);

            return null;
        }

        $amount = $this->formatTokenAmount($rawValue, $decimals);
        if (! $this->isPersistableAmount($amount)) {
            CryptoLog::warning('crypto.detect.usdt.amount_rejected', [
                'txid' => $txid,
                'raw_value' => $rawValue,
                'decimals' => $decimals,
                'amount' => $amount,
                'amount_length' => strlen($amount),
                'max_length' => self::AMOUNT_MAX_LENGTH,
            ]);

            return null;
        }

        $occurredAt = null;
        if (isset($row['block_timestamp']) && is_numeric($row['block_timestamp'])) {
            $ms = (int) $row['block_timestamp'];
            $occurredAt = Carbon::createFromTimestamp((int) floor($ms / 1000));
        }

        $confirmed = true;

        return [
            'asset' => CryptoIncomingTransaction::ASSET_USDT,
            'network' => CryptoIncomingTransaction::NETWORK_TRC20,
            'txid' => $txid,
            'to_address' => $watchAddress,
            'amount' => $amount,
            'confirmed' => $confirmed,
            'confirmations' => $confirmed ? 1 : 0,
            'occurred_at' => $occurredAt,
            'raw' => [
                'transaction_id' => $txid,
                'from' => $row['from'] ?? null,
                'to' => $to,
                'value' => $rawValue,
                'block_timestamp' => $row['block_timestamp'] ?? null,
                'token_info' => $row['token_info'] ?? null,
            ],
        ];
    }

    /**
     * @param  array{
     *     asset: string,
     *     network: string,
     *     txid: string,
     *     to_address: string,
     *     amount: string,
     *     confirmed: bool,
     *     confirmations: int|null,
     *     occurred_at: Carbon|null,
     *     raw: array<string, mixed>
     * }  $parsed
     * @return array{created: int, updated: int, ignored_old: int}
     */
    private function persistIncoming(array $parsed, \App\Models\CryptoAddressMonitor $monitor): array
    {
        if (! $this->isPersistableAmount($parsed['amount'])) {
            throw new \RuntimeException('Amount exceeds crypto_incoming_transactions.amount limit of '.self::AMOUNT_MAX_LENGTH);
        }

        $now = now();
        $occurredAt = $parsed['occurred_at'] instanceof Carbon ? $parsed['occurred_at'] : null;
        // Confirmed TX without a chain timestamp must stay visible for manual review.
        // Unconfirmed BTC without block time stays ignored until the timestamp appears.
        $isOld = $occurredAt === null
            ? ! (bool) $parsed['confirmed']
            : $this->monitors->isBeforeMonitor($occurredAt, $monitor);

        $existing = CryptoIncomingTransaction::query()
            ->where('asset', $parsed['asset'])
            ->where('txid', $parsed['txid'])
            ->first();

        if ($existing === null) {
            CryptoIncomingTransaction::query()->create([
                'asset' => $parsed['asset'],
                'network' => $parsed['network'],
                'txid' => $parsed['txid'],
                'to_address' => $parsed['to_address'],
                'amount' => $parsed['amount'],
                'confirmed' => $parsed['confirmed'],
                'confirmations' => $parsed['confirmations'],
                'occurred_at' => $parsed['occurred_at'],
                'detected_at' => $now,
                'last_seen_at' => $now,
                'raw' => $parsed['raw'],
                'match_status' => $isOld
                    ? CryptoIncomingTransaction::MATCH_IGNORED_OLD
                    : CryptoIncomingTransaction::MATCH_UNMATCHED,
                'match_note' => $isOld ? 'before monitored_from_at' : null,
            ]);

            return [
                'created' => 1,
                'updated' => 0,
                'ignored_old' => $isOld ? 1 : 0,
            ];
        }

        // Keep history and existing match assignment; only refresh chain fields.
        // Exception: ignored_old caused solely by missing occurred_at may reopen to unmatched
        // once a valid block time >= monitored_from_at appears.
        $hadNoOccurredAt = $existing->occurred_at === null;
        $newOccurredAt = $parsed['occurred_at'] instanceof Carbon ? $parsed['occurred_at'] : null;

        // Chain refresh must not reset match assignment or the sticky late flag.
        $updates = [
            'to_address' => $parsed['to_address'],
            'amount' => $parsed['amount'],
            'confirmed' => $parsed['confirmed'],
            'confirmations' => $parsed['confirmations'],
            'occurred_at' => $newOccurredAt ?? $existing->occurred_at,
            'last_seen_at' => $now,
            'raw' => $parsed['raw'],
        ];

        if (
            $hadNoOccurredAt
            && $newOccurredAt !== null
            && $existing->order_payment_id === null
            && $existing->match_status === CryptoIncomingTransaction::MATCH_IGNORED_OLD
            && ! $this->monitors->isBeforeMonitor($newOccurredAt, $monitor)
        ) {
            $updates['match_status'] = CryptoIncomingTransaction::MATCH_UNMATCHED;
            $updates['match_note'] = null;
        }

        $existing->forceFill($updates)->save();

        return ['created' => 0, 'updated' => 1, 'ignored_old' => 0];
    }

    private function formatBtcAmount(int $sats): string
    {
        if ($sats < 0) {
            return '0';
        }

        $whole = intdiv($sats, 100_000_000);
        $fraction = str_pad((string) ($sats % 100_000_000), 8, '0', STR_PAD_LEFT);

        return $whole.'.'.$fraction;
    }

    private function formatTokenAmount(string $rawValue, int $decimals): string
    {
        $rawValue = ltrim($rawValue, '0');
        if ($rawValue === '') {
            $rawValue = '0';
        }

        if ($decimals === 0) {
            return $rawValue;
        }

        $padded = str_pad($rawValue, $decimals + 1, '0', STR_PAD_LEFT);
        $whole = substr($padded, 0, -$decimals) ?: '0';
        $fraction = substr($padded, -$decimals);
        $fraction = rtrim($fraction, '0');

        return $fraction === '' ? $whole : $whole.'.'.$fraction;
    }

    private function normalizeIntegerString(mixed $value): ?string
    {
        if (is_int($value)) {
            if ($value < 0) {
                return null;
            }

            return (string) $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);
        if ($value === '' || ! ctype_digit($value)) {
            return null;
        }

        return $value;
    }

    private function isPersistableAmount(string $amount): bool
    {
        if ($amount === '' || strlen($amount) > self::AMOUNT_MAX_LENGTH) {
            return false;
        }

        if (! preg_match('/^(?:0|[1-9]\d*)(?:\.\d+)?$/', $amount)) {
            return false;
        }

        if ($amount === '0' || str_starts_with($amount, '0.')) {
            return $amount !== '0' && ! preg_match('/^0\.0+$/', $amount);
        }

        return true;
    }

    /**
     * @return array{
     *     btc?: array{created: int, updated: int, skipped: int, ignored_old: int},
     *     usdt?: array{created: int, updated: int, skipped: int, ignored_old: int}
     * }
     */
    public function detect(string $asset = 'all'): array
    {
        $asset = strtolower(trim($asset));
        $result = [];

        try {
            if ($asset === 'all' || $asset === CryptoIncomingTransaction::ASSET_BTC) {
                $result['btc'] = $this->detectBtc();
            }
        } catch (Throwable $exception) {
            CryptoLog::error('crypto.detect.btc.failed', [
                'stage' => 'detect',
                'asset' => 'btc',
                'network' => 'bitcoin',
                'exception' => $exception,
            ]);
            throw $exception;
        }

        try {
            if ($asset === 'all' || $asset === CryptoIncomingTransaction::ASSET_USDT) {
                $result['usdt'] = $this->detectUsdt();
            }
        } catch (Throwable $exception) {
            CryptoLog::error('crypto.detect.usdt.failed', [
                'stage' => 'detect',
                'asset' => 'usdt',
                'network' => 'trc20',
                'exception' => $exception,
            ]);
            throw $exception;
        }

        if ($result === [] && ! in_array($asset, ['all', 'btc', 'usdt'], true)) {
            throw new \InvalidArgumentException('Asset must be btc, usdt, or all.');
        }

        return $result;
    }
}
