<?php

namespace App\Services;

use App\Models\CryptoAddressMonitor;
use App\Models\CryptoIncomingTransaction;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;

class CryptoAddressMonitorService
{
    /**
     * Ensure a monitor row exists. First activation sets monitored_from_at = now()
     * and marks already-stored older txs as ignored_old (history kept).
     *
     * Concurrent creates for the same asset+address are safe: unique index + re-fetch.
     */
    public function ensure(string $asset, string $address, ?Carbon $from = null): CryptoAddressMonitor
    {
        $asset = strtolower(trim($asset));
        $address = trim($address);

        $existing = CryptoAddressMonitor::query()
            ->where('asset', $asset)
            ->where('address', $address)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $monitoredFrom = $from?->copy() ?? now();

        try {
            $monitor = CryptoAddressMonitor::query()->create([
                'asset' => $asset,
                'address' => $address,
                'monitored_from_at' => $monitoredFrom,
            ]);
        } catch (QueryException $exception) {
            if (! $this->isUniqueConstraintViolation($exception)) {
                throw $exception;
            }

            $monitor = CryptoAddressMonitor::query()
                ->where('asset', $asset)
                ->where('address', $address)
                ->first();

            if ($monitor === null) {
                throw $exception;
            }

            // Loser of the race: do not rewrite monitored_from_at; history already handled by winner.
            return $monitor;
        }

        $this->markExistingAsIgnoredOld($monitor);

        return $monitor;
    }

    /**
     * When the shop wallet address changes, start a fresh monitor window for the new address.
     * Old monitor rows and history are left intact.
     */
    public function syncFromWalletSettings(array $settings): void
    {
        $btc = trim((string) ($settings['btc_address'] ?? ''));
        $usdt = trim((string) ($settings['usdt_address'] ?? ''));

        if ($btc !== '') {
            $this->ensure(CryptoIncomingTransaction::ASSET_BTC, $btc);
        }

        if ($usdt !== '') {
            $this->ensure(CryptoIncomingTransaction::ASSET_USDT, $usdt);
        }
    }

    public function markExistingAsIgnoredOld(CryptoAddressMonitor $monitor): int
    {
        return CryptoIncomingTransaction::query()
            ->where('asset', $monitor->asset)
            ->where('to_address', $monitor->address)
            ->whereNull('order_payment_id')
            ->where(function ($query) use ($monitor) {
                $query->whereNull('occurred_at')
                    ->orWhere('occurred_at', '<', $monitor->monitored_from_at);
            })
            ->where('match_status', CryptoIncomingTransaction::MATCH_UNMATCHED)
            ->update([
                'match_status' => CryptoIncomingTransaction::MATCH_IGNORED_OLD,
                'match_note' => 'before monitored_from_at',
                'updated_at' => now(),
            ]);
    }

    public function isBeforeMonitor(?Carbon $occurredAt, CryptoAddressMonitor $monitor): bool
    {
        if ($occurredAt === null) {
            // Unknown time: treat as ineligible for matching until confirmed with a timestamp.
            return true;
        }

        return $occurredAt->lt($monitor->monitored_from_at);
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? '');
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        $message = strtolower($exception->getMessage());

        // MySQL duplicate key: SQLSTATE 23000, errno 1062
        if ($sqlState === '23000' || $driverCode === 1062) {
            return true;
        }

        return str_contains($message, 'unique') || str_contains($message, 'duplicate');
    }
}
