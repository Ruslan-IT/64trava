<?php

namespace App\Services;

use App\Models\CryptoIncomingTransaction;
use App\Models\OrderPayment;
use App\Models\User;
use App\Support\CryptoAmlStatus;
use App\Support\CryptoLog;
use App\Support\OrderPaymentStatus;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CryptoIncomingManualMatchService
{
    public function __construct(
        private readonly CryptoIncomingMatcherService $matcher,
        private readonly ManualCryptoManagerNotifyService $managerNotify,
    ) {}

    /**
     * @return Collection<int, OrderPayment>
     */
    public function candidates(CryptoIncomingTransaction $tx): Collection
    {
        if (! $tx->needsManualResolution()) {
            return collect();
        }

        $decimals = $tx->asset === CryptoIncomingTransaction::ASSET_BTC ? 8 : 6;
        $txMinor = $this->matcher->amountToMinor((string) $tx->amount, $decimals);
        if ($txMinor === null) {
            return collect();
        }

        $pool = $this->eligiblePayments($tx);
        $exact = collect();
        $open = collect();
        $late = collect();

        foreach ($pool as $payment) {
            $remaining = $this->matcher->remainingAmountMinor($payment, $decimals);
            if ($remaining === null || $this->matcher->compareAmountMinor($remaining, '0') <= 0) {
                continue;
            }

            $open->push($payment);

            if ($this->isExpiredBeforeTx($tx, $payment)) {
                $late->push($payment);
            }

            if ($this->matcher->compareAmountMinor($txMinor, $remaining) === 0) {
                $exact->push($payment);
            }
        }

        // Late partial/over must stay assignable to the expired invoice, not only to a newer exact amount.
        if ($late->isNotEmpty()) {
            return $late->concat($exact)->unique('id')->values();
        }

        return $exact->isNotEmpty() ? $exact->values() : $open->values();
    }

    public function assignmentRequiresComment(CryptoIncomingTransaction $tx, OrderPayment $payment): bool
    {
        return $this->timeConflictMessage($tx, $payment) !== null;
    }

    public function timeConflictMessage(CryptoIncomingTransaction $tx, OrderPayment $payment): ?string
    {
        if ($tx->occurred_at === null) {
            return 'Недостаточно данных о времени поступления. Для ручного назначения нужен комментарий.';
        }

        if ($payment->expires_at !== null && $tx->occurred_at->gt($payment->expires_at)) {
            return 'Транзакция поступила после истечения выбранного счёта. Для назначения нужен комментарий.';
        }

        $lateOther = $this->matcher->lateCandidatePayments($tx)
            ->contains(fn (OrderPayment $candidate): bool => $candidate->id !== $payment->id);

        if ($lateOther && ! $this->isExpiredBeforeTx($tx, $payment)) {
            return 'Транзакция поступила после истечения другого счёта. Назначение открытому счёту требует комментария о временном конфликте.';
        }

        return null;
    }

    public function assign(
        CryptoIncomingTransaction $tx,
        OrderPayment $payment,
        User $manager,
        ?string $comment = null,
    ): CryptoIncomingTransaction {
        $comment = $comment !== null ? trim($comment) : null;
        if ($comment === '') {
            $comment = null;
        }

        $result = DB::transaction(function () use ($tx, $payment, $manager, $comment) {
            $lockedTx = CryptoIncomingTransaction::query()
                ->whereKey($tx->id)
                ->lockForUpdate()
                ->first();

            if ($lockedTx === null) {
                throw new RuntimeException('Транзакция не найдена.');
            }

            if ($lockedTx->order_payment_id !== null) {
                throw new RuntimeException('Эта транзакция уже назначена платежу.');
            }

            if (! $lockedTx->needsManualResolution()) {
                throw new RuntimeException('Эту транзакцию нельзя сопоставить вручную.');
            }

            $lockedPayment = OrderPayment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->first();

            if ($lockedPayment === null) {
                throw new RuntimeException('Платёж не найден.');
            }

            $this->assertCompatible($lockedTx, $lockedPayment);

            if ($this->assignmentRequiresComment($lockedTx, $lockedPayment) && ($comment === null || $comment === '')) {
                throw new RuntimeException('Для назначения при временном конфликте нужен комментарий менеджера.');
            }

            $allowedIds = $this->candidates($lockedTx)->pluck('id')->all();
            if (! in_array($lockedPayment->id, $allowedIds, true)) {
                throw new RuntimeException('Выбранный заказ не входит в список допустимых кандидатов.');
            }

            $already = CryptoIncomingTransaction::query()
                ->where('asset', $lockedTx->asset)
                ->where('txid', $lockedTx->txid)
                ->whereNotNull('order_payment_id')
                ->where('id', '!=', $lockedTx->id)
                ->exists();

            if ($already) {
                throw new RuntimeException('Эта транзакция уже назначена другому платежу.');
            }

            $decimals = $lockedTx->asset === CryptoIncomingTransaction::ASSET_BTC ? 8 : 6;
            $txMinor = $this->matcher->amountToMinor((string) $lockedTx->amount, $decimals);
            $remaining = $this->matcher->remainingAmountMinor($lockedPayment, $decimals);

            if ($txMinor === null || $remaining === null || $this->matcher->compareAmountMinor($remaining, '0') <= 0) {
                throw new RuntimeException('Сумма транзакции не подходит к выбранному счёту.');
            }

            $cmp = $this->matcher->compareAmountMinor($txMinor, $remaining);
            if ($cmp === 0) {
                $finalStatus = CryptoIncomingTransaction::MATCH_MATCHED;
                $finalNote = 'manual exact remaining';
            } elseif ($cmp < 0) {
                $finalStatus = CryptoIncomingTransaction::MATCH_PARTIAL;
                $finalNote = 'manual partial toward remaining';
            } else {
                $finalStatus = CryptoIncomingTransaction::MATCH_OVER;
                $finalNote = 'manual over remaining';
            }

            $isLate = $lockedPayment->expires_at !== null
                && $lockedTx->occurred_at !== null
                && $lockedTx->occurred_at->gt($lockedPayment->expires_at);

            if ($isLate) {
                $finalStatus = CryptoIncomingTransaction::MATCH_LATE;
                $finalNote .= '; after expires_at';
            }

            $lockedTx->forceFill([
                'match_status' => $finalStatus,
                'order_payment_id' => $lockedPayment->id,
                'matched_at' => now(),
                'match_note' => $finalNote,
                'match_source' => CryptoIncomingTransaction::MATCH_SOURCE_MANUAL,
                'matched_by' => $manager->id,
                'match_comment' => $comment,
                'is_late' => $isLate || (bool) $lockedTx->is_late,
            ])->save();

            if (in_array($lockedTx->aml_status, [CryptoAmlStatus::NONE, null, ''], true)) {
                $lockedTx->forceFill([
                    'aml_status' => CryptoAmlStatus::PENDING,
                ])->save();
            }

            return $lockedTx->fresh();
        });

        CryptoLog::info('crypto.match.manual_assigned', [
            'stage' => 'manual_match',
            'asset' => $result->asset,
            'network' => $result->network,
            'txid' => $result->txid,
            'payment_id' => $result->order_payment_id,
            'matched_by' => $manager->id,
            'match_status' => $result->match_status,
        ]);

        try {
            $freshPayment = $result->orderPayment;
            if ($freshPayment) {
                $this->managerNotify->notifyMatchedOnce($freshPayment, $result);
            }
        } catch (\Throwable $exception) {
            CryptoLog::error('crypto.match.manual_notify_failed', [
                'stage' => 'manual_match',
                'txid' => $result->txid,
                'exception' => $exception,
                'message' => $exception->getMessage(),
            ]);
        }

        return $result;
    }

    /**
     * @return Collection<int, OrderPayment>
     */
    private function eligiblePayments(CryptoIncomingTransaction $tx): Collection
    {
        $currency = $tx->asset === CryptoIncomingTransaction::ASSET_BTC ? 'BTC' : 'USDT';
        $occurredAt = $tx->occurred_at ?? $tx->detected_at ?? now();

        return OrderPayment::query()
            ->where('provider', OrderPayment::PROVIDER_MANUAL_CRYPTO)
            ->whereIn('status', [
                OrderPaymentStatus::PENDING,
                OrderPaymentStatus::UNDERPAID,
                OrderPaymentStatus::EXPIRED,
            ])
            ->where('pay_currency', $currency)
            ->where('payment_details->wallet_address', $tx->to_address)
            ->where('created_at', '<=', $occurredAt->copy()->addSeconds(CryptoIncomingMatcherService::CREATED_SKEW_SECONDS))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    private function assertCompatible(CryptoIncomingTransaction $tx, OrderPayment $payment): void
    {
        if (! $payment->isManualCrypto()) {
            throw new RuntimeException('Выбранный платёж не является ручным криптосчётом.');
        }

        $expectedCurrency = $tx->asset === CryptoIncomingTransaction::ASSET_BTC ? 'BTC' : 'USDT';
        if (strtoupper((string) $payment->pay_currency) !== $expectedCurrency) {
            throw new RuntimeException('Актив транзакции не совпадает с выбранным счётом.');
        }

        $wallet = trim((string) data_get($payment->payment_details, 'wallet_address', ''));
        if ($wallet === '' || $wallet !== (string) $tx->to_address) {
            throw new RuntimeException('Адрес транзакции не совпадает с выбранным счётом.');
        }

        if (! $this->networksMatch($tx, $payment)) {
            throw new RuntimeException('Сеть транзакции не совпадает с выбранным счётом.');
        }

        if (! in_array($payment->status, [
            OrderPaymentStatus::PENDING,
            OrderPaymentStatus::UNDERPAID,
            OrderPaymentStatus::EXPIRED,
        ], true)) {
            throw new RuntimeException('Выбранный платёж недоступен для ручного сопоставления.');
        }

        $occurredAt = $tx->occurred_at ?? $tx->detected_at ?? now();
        if ($payment->created_at !== null
            && $payment->created_at->gt($occurredAt->copy()->addSeconds(CryptoIncomingMatcherService::CREATED_SKEW_SECONDS))
        ) {
            throw new RuntimeException('Счёт создан позже транзакции и не может быть кандидатом.');
        }
    }

    private function isExpiredBeforeTx(CryptoIncomingTransaction $tx, OrderPayment $payment): bool
    {
        return $tx->occurred_at !== null
            && $payment->expires_at !== null
            && $payment->expires_at->lt($tx->occurred_at);
    }

    private function networksMatch(CryptoIncomingTransaction $tx, OrderPayment $payment): bool
    {
        $txNetwork = $this->normalizeNetwork((string) $tx->network, (string) $tx->asset);
        $paymentNetwork = $this->normalizeNetwork(
            (string) data_get($payment->payment_details, 'network', ''),
            $tx->asset === CryptoIncomingTransaction::ASSET_BTC ? 'btc' : 'usdt',
        );

        return $txNetwork !== '' && $txNetwork === $paymentNetwork;
    }

    private function normalizeNetwork(string $network, string $asset): string
    {
        $network = strtolower(trim($network));

        if (in_array($network, ['bitcoin', 'btc'], true) || ($network === '' && $asset === 'btc')) {
            return 'bitcoin';
        }

        if (in_array($network, ['trc20', 'trc-20', 'tron', 'tron trc-20', 'tron (trc-20)'], true)
            || ($network === '' && $asset === 'usdt')
        ) {
            return 'trc20';
        }

        return $network;
    }
}
