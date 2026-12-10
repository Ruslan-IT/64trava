<?php

namespace App\Services;

use App\Models\OrderPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class OrderPaymentActionService
{

    public function confirm(OrderPayment $payment, ?User $admin = null): void
    {


        DB::transaction(function () use ($payment, $admin) {
            $payment = OrderPayment::query()
                ->whereKey($payment->id)
                ->lockForUpdate() //блокирует нужную запись платежа.
                ->firstOrFail(); //получает актуальную запись из БД.

            abort_unless($payment->canBeConfirmed(), 403); //проверяет актуальный статус.
            $payment->markPaid($admin); //изменяет статус.

        });

    }

    //Метод отклонения оплаты
    public function reject(OrderPayment $payment, string $reason): void
    {

        DB::transaction(function () use ($payment, $reason) {
            $payment = OrderPayment::query()
                ->whereKey($payment->id)
                ->lockForUpdate() //блокирует нужную запись платежа.
                ->firstOrFail(); //получает актуальную запись из БД.

            abort_unless($payment->canBeRejected(), 403);
            $payment->markRejected($reason);

        });


    }

}
