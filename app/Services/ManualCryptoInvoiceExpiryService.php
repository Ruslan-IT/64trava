<?php

namespace App\Services;

use App\Models\CryptoIncomingTransaction;
use App\Models\OrderPayment;
use App\Support\CryptoLog;
use App\Support\OrderPaymentStatus;
use Illuminate\Support\Facades\DB;

class ManualCryptoInvoiceExpiryService
{
    /**
     * Expire only unpaid pending manual crypto invoices with a due expires_at
     * and without an assigned incoming transaction.
     *
     * Historical invoices with expires_at = null are left unchanged.
     *
     * @return array{expired: int, skipped: int}
     */
    public function expireDue(): array
    {
        $expired = 0;
        $skipped = 0;

        $ids = OrderPayment::query()
            ->where('provider', OrderPayment::PROVIDER_MANUAL_CRYPTO)
            ->where('status', OrderPaymentStatus::PENDING)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->pluck('id');

        foreach ($ids as $id) {
            $changed = DB::transaction(function () use ($id) {
                $payment = OrderPayment::query()
                    ->whereKey($id)
                    ->lockForUpdate()
                    ->first();

                if ($payment === null
                    || ! $payment->isManualCrypto()
                    || $payment->status !== OrderPaymentStatus::PENDING
                    || $payment->expires_at === null
                    || $payment->expires_at->isFuture()
                ) {
                    return false;
                }

                $assigned = CryptoIncomingTransaction::query()
                    ->where('order_payment_id', $payment->id)
                    ->whereIn('match_status', [
                        CryptoIncomingTransaction::MATCH_MATCHED,
                        CryptoIncomingTransaction::MATCH_PARTIAL,
                        CryptoIncomingTransaction::MATCH_OVER,
                        CryptoIncomingTransaction::MATCH_LATE,
                    ])
                    ->exists();

                if ($assigned) {
                    return false;
                }

                $payment->forceFill([
                    'status' => OrderPaymentStatus::EXPIRED,
                    'paid_at' => null,
                    'confirmed_by' => null,
                ])->save();

                return true;
            });

            if ($changed) {
                $expired++;
            } else {
                $skipped++;
            }
        }

        if ($expired > 0) {
            CryptoLog::info('crypto.invoice.expired', [
                'stage' => 'invoice_expiry',
                'expired' => $expired,
                'skipped' => $skipped,
            ]);
        }

        return [
            'expired' => $expired,
            'skipped' => $skipped,
        ];
    }
}
