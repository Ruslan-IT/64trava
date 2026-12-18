<?php

namespace App\Services;

use App\Models\CryptoAddressMonitor;
use App\Models\CryptoIncomingTransaction;
use App\Models\OrderPayment;
use App\Support\CryptoAmlStatus;
use App\Support\CryptoLog;
use App\Support\OrderPaymentStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CryptoIncomingMatcherService
{
    /** Clock skew allowance between invoice creation and chain timestamp. */
    public const CREATED_SKEW_SECONDS = 120;

    public function __construct(
        private readonly CryptoAddressMonitorService $monitors,
        private readonly ManualCryptoManagerNotifyService $managerNotify,
    ) {}

    /**
     * @return array{matched: int, partial: int, over: int, late: int, ambiguous: int, skipped: int}
     */
    public function matchPending(string $asset = 'all'): array
    {
        $asset = strtolower(trim($asset));
        $stats = [
            'matched' => 0,
            'partial' => 0,
            'over' => 0,
            'late' => 0,
            'ambiguous' => 0,
            'skipped' => 0,
        ];

        $query = CryptoIncomingTransaction::query()
            ->where('match_status', CryptoIncomingTransaction::MATCH_UNMATCHED)
            ->whereNull('order_payment_id')
            ->where(function ($query) {
                $query->where('is_late', false)
                    ->orWhereNull('is_late');
            })
            ->orderBy('occurred_at')
            ->orderBy('id');

        if (in_array($asset, [CryptoIncomingTransaction::ASSET_BTC, CryptoIncomingTransaction::ASSET_USDT], true)) {
            $query->where('asset', $asset);
        }

        foreach ($query->cursor() as $tx) {
            $result = $this->matchOne($tx);
            $stats[$result] = ($stats[$result] ?? 0) + 1;
        }

        return $stats;
    }

    /**
     * @return 'matched'|'partial'|'over'|'late'|'ambiguous'|'skipped'
     */
    public function matchOne(CryptoIncomingTransaction $tx): string
    {
        if ($tx->order_payment_id !== null
            || $tx->match_status !== CryptoIncomingTransaction::MATCH_UNMATCHED
            || $tx->is_late
        ) {
            return 'skipped';
        }

        // Confirmed TX without occurred_at cannot be placed in an invoice window.
        if ($tx->occurred_at === null) {
            if ($tx->confirmed) {
                $this->holdForManualReview($tx, CryptoIncomingTransaction::HOLD_NO_TIME, false);

                return 'ambiguous';
            }

            return 'skipped';
        }

        $monitor = CryptoAddressMonitor::query()
            ->where('asset', $tx->asset)
            ->where('address', $tx->to_address)
            ->first();

        if ($monitor === null) {
            $monitor = $this->monitors->ensure($tx->asset, $tx->to_address);
        }

        if ($this->monitors->isBeforeMonitor($tx->occurred_at, $monitor)) {
            $tx->forceFill([
                'match_status' => CryptoIncomingTransaction::MATCH_IGNORED_OLD,
                'match_note' => 'before monitored_from_at',
            ])->save();

            return 'skipped';
        }

        $decimals = $tx->asset === CryptoIncomingTransaction::ASSET_BTC ? 8 : 6;
        $txMinor = $this->toMinor($tx->amount, $decimals);

        if ($txMinor === null || $this->compareMinor($txMinor, '0') <= 0) {
            return 'skipped';
        }

        $lateExact = $this->exactLatePayments($tx);
        $candidates = $this->candidatePayments($tx);
        $exact = [];
        $open = [];

        foreach ($candidates as $payment) {
            $remaining = $this->remainingAmountMinor($payment, $decimals);
            if ($remaining === null || $this->compareMinor($remaining, '0') <= 0) {
                continue;
            }

            $open[] = ['payment' => $payment, 'remaining' => $remaining];

            if ($this->compareMinor($txMinor, $remaining) === 0) {
                $exact[] = $payment;
            }
        }

        $lateOpen = $this->latePaymentsWithRemaining($tx);

        // Any unpaid invoice that already expired before this TX makes the destination unsafe to guess.
        // Exact reuse, late partial and late overpay are all held for the manager.
        if ($lateOpen->isNotEmpty()) {
            $reason = ($lateExact->isNotEmpty() && $exact !== [])
                ? CryptoIncomingTransaction::HOLD_REUSED
                : CryptoIncomingTransaction::HOLD_LATE;
            $this->holdForManualReview($tx, $reason, true);

            return 'ambiguous';
        }

        if (count($exact) > 1) {
            $this->holdForManualReview($tx, CryptoIncomingTransaction::HOLD_MULTIPLE, false);

            return 'ambiguous';
        }

        // Unique open amounts may coexist; auto-match only the single exact in-window candidate.
        if (count($exact) === 1) {
            return $this->assignAndNotify($tx, $exact[0]);
        }

        if ($open === []) {
            CryptoLog::warning('crypto.match.no_payment', [
                'stage' => 'match',
                'asset' => $tx->asset,
                'network' => $tx->network,
                'txid' => $tx->txid,
                'message' => 'no open invoice candidates for incoming tx',
            ]);

            return 'skipped';
        }

        // Partial and over amounts are never auto-assigned.
        if (count($open) > 1) {
            $this->holdForManualReview($tx, CryptoIncomingTransaction::HOLD_MULTIPLE, false);

            return 'ambiguous';
        }

        $cmp = $this->compareMinor($txMinor, $open[0]['remaining']);
        $this->holdForManualReview(
            $tx,
            $cmp < 0 ? CryptoIncomingTransaction::HOLD_PARTIAL : CryptoIncomingTransaction::HOLD_OVER,
            false,
        );

        return 'ambiguous';
    }

    /**
     * @return 'matched'|'partial'|'over'|'late'|'skipped'
     */
    private function assignAndNotify(CryptoIncomingTransaction $tx, OrderPayment $payment): string
    {
        $result = $this->assign($tx, $payment);

        if (in_array($result, ['matched', 'partial', 'over', 'late'], true)) {
            CryptoLog::info('crypto.match.assigned', [
                'stage' => 'match',
                'asset' => $tx->asset,
                'network' => $tx->network,
                'txid' => $tx->txid,
                'payment_id' => $payment->id,
                'order_number' => $payment->order_number,
                'match_result' => $result,
            ]);

            try {
                $freshTx = $tx->fresh(['latestAmlCheck']);
                $freshPayment = $payment->fresh();
                if ($freshTx && $freshPayment) {
                    $this->managerNotify->notifyMatchedOnce($freshPayment, $freshTx);
                }
            } catch (\Throwable $exception) {
                Log::channel('telegram')->error('notifyMatchedOnce failed after crypto match', [
                    'txid' => $tx->txid,
                    'payment_id' => $payment->id,
                    'order_number' => $payment->order_number,
                    'exception' => $exception->getMessage(),
                ]);
            }
        }

        return $result;
    }

    /**
     * @return \Illuminate\Support\Collection<int, OrderPayment>
     */
    private function candidatePayments(CryptoIncomingTransaction $tx)
    {
        $currency = $tx->asset === CryptoIncomingTransaction::ASSET_BTC ? 'BTC' : 'USDT';
        $occurredAt = $tx->occurred_at ?? $tx->detected_at ?? now();

        return OrderPayment::query()
            ->where('provider', OrderPayment::PROVIDER_MANUAL_CRYPTO)
            ->whereIn('status', [
                OrderPaymentStatus::PENDING,
                OrderPaymentStatus::UNDERPAID,
            ])
            ->where('pay_currency', $currency)
            ->where('payment_details->wallet_address', $tx->to_address)
            ->where('created_at', '<=', $occurredAt->copy()->addSeconds(self::CREATED_SKEW_SECONDS))
            ->where(function ($query) use ($occurredAt) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>=', $occurredAt);
            })
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Invoices whose expires_at is before the TX. These are never auto-assigned.
     *
     * @return \Illuminate\Support\Collection<int, OrderPayment>
     */
    public function lateCandidatePayments(CryptoIncomingTransaction $tx)
    {
        $currency = $tx->asset === CryptoIncomingTransaction::ASSET_BTC ? 'BTC' : 'USDT';
        $occurredAt = $tx->occurred_at;

        if ($occurredAt === null) {
            return OrderPayment::query()->whereRaw('1 = 0')->get();
        }

        return OrderPayment::query()
            ->where('provider', OrderPayment::PROVIDER_MANUAL_CRYPTO)
            ->whereIn('status', [
                OrderPaymentStatus::PENDING,
                OrderPaymentStatus::UNDERPAID,
                OrderPaymentStatus::EXPIRED,
            ])
            ->where('pay_currency', $currency)
            ->where('payment_details->wallet_address', $tx->to_address)
            ->where('created_at', '<=', $occurredAt->copy()->addSeconds(self::CREATED_SKEW_SECONDS))
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', $occurredAt)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    public function remainingAmountMinor(OrderPayment $payment, int $decimals): ?string
    {
        $expected = $this->toMinor((string) $payment->pay_amount, $decimals);
        if ($expected === null) {
            return null;
        }

        $allocated = $this->allocatedMinor($payment, $decimals);

        return $this->subMinor($expected, $allocated);
    }

    public function amountToMinor(string $amount, int $decimals): ?string
    {
        return $this->toMinor($amount, $decimals);
    }

    public function compareAmountMinor(string $left, string $right): int
    {
        return $this->compareMinor($left, $right);
    }

    private function holdForManualReview(CryptoIncomingTransaction $tx, string $reason, bool $late): void
    {
        $tx->forceFill([
            'match_status' => CryptoIncomingTransaction::MATCH_AMBIGUOUS,
            'match_note' => $reason,
            'is_late' => $late,
            'order_payment_id' => null,
        ])->save();

        CryptoLog::warning('crypto.match.ambiguous', [
            'stage' => 'match',
            'asset' => $tx->asset,
            'network' => $tx->network,
            'txid' => $tx->txid,
            'message' => $reason,
            'is_late' => $late,
        ]);
    }

    /**
     * @return \Illuminate\Support\Collection<int, OrderPayment>
     */
    private function latePaymentsWithRemaining(CryptoIncomingTransaction $tx)
    {
        $decimals = $tx->asset === CryptoIncomingTransaction::ASSET_BTC ? 8 : 6;

        return $this->lateCandidatePayments($tx)
            ->filter(function (OrderPayment $payment) use ($decimals) {
                $remaining = $this->remainingAmountMinor($payment, $decimals);

                return $remaining !== null && $this->compareMinor($remaining, '0') > 0;
            })
            ->values();
    }

    /**
     * @return \Illuminate\Support\Collection<int, OrderPayment>
     */
    private function exactLatePayments(CryptoIncomingTransaction $tx)
    {
        $decimals = $tx->asset === CryptoIncomingTransaction::ASSET_BTC ? 8 : 6;
        $txMinor = $this->toMinor((string) $tx->amount, $decimals);
        if ($txMinor === null || $this->compareMinor($txMinor, '0') <= 0) {
            return collect();
        }

        return $this->lateCandidatePayments($tx)
            ->filter(function (OrderPayment $payment) use ($txMinor, $decimals) {
                $remaining = $this->remainingAmountMinor($payment, $decimals);

                return $remaining !== null
                    && $this->compareMinor($remaining, '0') > 0
                    && $this->compareMinor($txMinor, $remaining) === 0;
            })
            ->values();
    }

    private function allocatedMinor(OrderPayment $payment, int $decimals): string
    {
        $rows = CryptoIncomingTransaction::query()
            ->where('order_payment_id', $payment->id)
            ->whereIn('match_status', [
                CryptoIncomingTransaction::MATCH_MATCHED,
                CryptoIncomingTransaction::MATCH_PARTIAL,
                CryptoIncomingTransaction::MATCH_OVER,
                CryptoIncomingTransaction::MATCH_LATE,
            ])
            ->pluck('amount');

        $sum = '0';
        foreach ($rows as $amount) {
            $minor = $this->toMinor((string) $amount, $decimals);
            if ($minor === null) {
                continue;
            }
            $sum = $this->addMinor($sum, $minor);
        }

        return $sum;
    }

    /**
     * Lock payment + tx, recompute remaining, then assign.
     * OrderPayment status is never changed here.
     *
     * @return 'matched'|'partial'|'over'|'late'|'skipped'
     */
    private function assign(CryptoIncomingTransaction $tx, OrderPayment $payment): string
    {
        return DB::transaction(function () use ($tx, $payment) {
            $lockedTx = CryptoIncomingTransaction::query()
                ->whereKey($tx->id)
                ->lockForUpdate()
                ->first();

            if ($lockedTx === null
                || $lockedTx->order_payment_id !== null
                || $lockedTx->match_status !== CryptoIncomingTransaction::MATCH_UNMATCHED
                || $lockedTx->is_late
                || $lockedTx->occurred_at === null
            ) {
                return 'skipped';
            }

            $lockedPayment = OrderPayment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->first();

            if ($lockedPayment === null
                || ! in_array($lockedPayment->status, [
                    OrderPaymentStatus::PENDING,
                    OrderPaymentStatus::UNDERPAID,
                ], true)
            ) {
                return 'skipped';
            }

            if ($lockedPayment->expires_at !== null
                && $lockedTx->occurred_at !== null
                && $lockedTx->occurred_at->gt($lockedPayment->expires_at)
            ) {
                return 'skipped';
            }

            // One TXID must never be linked to two invoices.
            $already = CryptoIncomingTransaction::query()
                ->where('asset', $lockedTx->asset)
                ->where('txid', $lockedTx->txid)
                ->whereNotNull('order_payment_id')
                ->where('id', '!=', $lockedTx->id)
                ->exists();

            if ($already) {
                Log::warning('crypto.match.txid_already_assigned', [
                    'txid' => $lockedTx->txid,
                    'asset' => $lockedTx->asset,
                ]);

                return 'skipped';
            }

            $decimals = $lockedTx->asset === CryptoIncomingTransaction::ASSET_BTC ? 8 : 6;
            $txMinor = $this->toMinor($lockedTx->amount, $decimals);
            $expected = $this->toMinor((string) $lockedPayment->pay_amount, $decimals);

            if ($txMinor === null || $expected === null || $this->compareMinor($txMinor, '0') <= 0) {
                return 'skipped';
            }

            // Re-read allocations only after both locks are held.
            $allocated = $this->allocatedMinor($lockedPayment, $decimals);
            $remaining = $this->subMinor($expected, $allocated);

            if ($this->compareMinor($remaining, '0') <= 0) {
                return 'skipped';
            }

            // Automatic assignment is exact-only. Partial and over amounts stay on manual review.
            if ($this->compareMinor($txMinor, $remaining) !== 0) {
                return 'skipped';
            }

            if ($this->latePaymentsWithRemaining($lockedTx)->isNotEmpty()) {
                return 'skipped';
            }

            $finalStatus = CryptoIncomingTransaction::MATCH_MATCHED;
            $finalNote = 'exact remaining';

            $lockedTx->forceFill([
                'match_status' => $finalStatus,
                'order_payment_id' => $lockedPayment->id,
                'matched_at' => now(),
                'match_note' => $finalNote,
                'match_source' => CryptoIncomingTransaction::MATCH_SOURCE_AUTO,
                'is_late' => false,
            ])->save();

            // Eligible for explicit AML later — does not call GetBlock.
            if (in_array($lockedTx->aml_status, [CryptoAmlStatus::NONE, null, ''], true)) {
                $lockedTx->forceFill([
                    'aml_status' => CryptoAmlStatus::PENDING,
                ])->save();
            }

            return match ($finalStatus) {
                CryptoIncomingTransaction::MATCH_PARTIAL => 'partial',
                CryptoIncomingTransaction::MATCH_OVER => 'over',
                CryptoIncomingTransaction::MATCH_LATE => 'late',
                default => 'matched',
            };
        });
    }

    private function toMinor(string $amount, int $decimals): ?string
    {
        $amount = trim($amount);
        if ($amount === '' || ! preg_match('/^(?:0|[1-9]\d*)(?:\.\d+)?$/', $amount)) {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        $fraction = substr(str_pad($fraction, $decimals, '0', STR_PAD_RIGHT), 0, $decimals);

        $minor = ltrim($whole.$fraction, '0');

        return $minor === '' ? '0' : $minor;
    }

    private function compareMinor(string $a, string $b): int
    {
        $a = ltrim($a, '0');
        $b = ltrim($b, '0');
        $a = $a === '' ? '0' : $a;
        $b = $b === '' ? '0' : $b;

        if (strlen($a) !== strlen($b)) {
            return strlen($a) <=> strlen($b);
        }

        return strcmp($a, $b);
    }

    private function addMinor(string $a, string $b): string
    {
        $a = strrev($a);
        $b = strrev($b);
        $max = max(strlen($a), strlen($b));
        $carry = 0;
        $out = '';

        for ($i = 0; $i < $max; $i++) {
            $sum = $carry + (int) ($a[$i] ?? '0') + (int) ($b[$i] ?? '0');
            $out .= (string) ($sum % 10);
            $carry = intdiv($sum, 10);
        }

        if ($carry > 0) {
            $out .= (string) $carry;
        }

        $result = ltrim(strrev($out), '0');

        return $result === '' ? '0' : $result;
    }

    private function subMinor(string $a, string $b): string
    {
        if ($this->compareMinor($a, $b) < 0) {
            return '0';
        }

        $a = strrev($a);
        $b = strrev($b);
        $max = strlen($a);
        $borrow = 0;
        $out = '';

        for ($i = 0; $i < $max; $i++) {
            $digit = (int) $a[$i] - (int) ($b[$i] ?? '0') - $borrow;
            if ($digit < 0) {
                $digit += 10;
                $borrow = 1;
            } else {
                $borrow = 0;
            }
            $out .= (string) $digit;
        }

        $result = ltrim(strrev($out), '0');

        return $result === '' ? '0' : $result;
    }
}
