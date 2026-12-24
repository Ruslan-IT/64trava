<?php

namespace App\Services;

use App\Mail\OrderPaymentRejected;
use App\Models\OrderPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use App\Mail\OrderPaymentConfirmed;


class OrderPaymentActionService
{

    private  OrderExcelService  $orderService;
    private TelegramService $telegramService;
    private PromoCodeService $promoCodeService;

    public function __construct(OrderExcelService $orderService, TelegramService $telegramService, PromoCodeService $promoCodeService)
    {
        $this->orderService = $orderService;
        $this->telegramService = $telegramService;
        $this->promoCodeService = $promoCodeService;

    }

    public function confirm(OrderPayment $payment, ?User $admin = null): void
    {


        DB::transaction(function () use ($payment, $admin) {
            $payment = OrderPayment::query()
                ->whereKey($payment->id)
                ->lockForUpdate() //блокирует нужную запись платежа.
                ->firstOrFail(); //получает актуальную запись из БД.

            abort_unless($payment->canBeConfirmed(), 403); //проверяет актуальный статус.
            $payment->markPaid($admin); //изменяет статус.
            $this->promoCodeService->activateForPaidOrder($payment->order_number);

        });

        $order = $this->orderService->find($payment->order_number) ?? null;



        $message = "✅ Оплата подтверждена\nЗаказ: {$payment->order_number}";

        try {
            $response  = $this->telegramService->sendMessage($message);

            $responseData = json_decode($response['body'], true);

            if (($responseData['ok'] ?? false) !== true) {
                Log::error('Telegram не подтвердил отправку сообщения', [
                    'order_number' => $payment->order_number,
                    'response' => $response['body'],
                ]);
            }
        }
        catch (\Throwable  $exception){
            Log::error('Ошибка отправки Telegram-уведомления', [
                'order_number' => $payment->order_number,
                'exception' => $exception->getMessage(),
            ]);
        }

        if (($order !== null) && !empty($order['email'])) {

            $orderPayConfirm =  new OrderPaymentConfirmed($payment->order_number);

                try{

                    Mail::to($order['email'])->send($orderPayConfirm);

                }
                catch (\Throwable $exception){

                    Log::error('Ошибка отправки письма',
                        [
                          'order_number' => $order['order_number'],
                          'exception' => $exception->getMessage(),
                        ]

                    );

                }


        }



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



        $message = "❌ Оплата отклонена\nЗаказ: {$payment->order_number}\nПричина: {$reason}";

        try {
            $response  = $this->telegramService->sendMessage($message);

            $responseData = json_decode($response['body'], true);

            if (($responseData['ok'] ?? false) !== true) {
                Log::error('Telegram не подтвердил отправку сообщения', [
                    'order_number' => $payment->order_number,
                    'response' => $response['body'],
                ]);
            }
        }
        catch (\Throwable  $exception){
            Log::error('Ошибка отправки Telegram-уведомления', [
                'order_number' => $payment->order_number,
                'exception' => $exception->getMessage(),
            ]);
        }

        $order = $this->orderService->find($payment->order_number) ?? null;

        if (($order !== null) && !empty($order['email'])) {

            $orderPayRejected=  new OrderPaymentRejected($payment->order_number, $reason);

            try{

                Mail::to($order['email'])->send($orderPayRejected);

            }
            catch (\Throwable $exception){

                Log::error('Ошибка отправки письма',
                    [
                        'order_number' => $order['order_number'],
                        'exception' => $exception->getMessage(),
                    ]

                );

            }


        }

    }

}
