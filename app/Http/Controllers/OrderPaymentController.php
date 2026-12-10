<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\OrderPayment;
use App\Support\OrderPaymentStatus;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

use App\Services\TelegramService;
use Illuminate\Support\Facades\Log;

class OrderPaymentController extends Controller
{
    public function show(Request $request, string $orderNumber)
    {
        $payment = $this->authorizePayment($request, $orderNumber);
        $categories = Category::orderBy('name')->get();
        $token = (string) $request->query('token', '');

        return view('order.payment', compact('payment', 'categories', 'token'));
    }

    public function upload(Request $request, string $orderNumber,  TelegramService $telegramService)
    {
        $payment = $this->authorizePayment($request, $orderNumber);

        if ($payment->status === OrderPaymentStatus::PAID) {
            return redirect()
                ->route('order.payment', [
                    'orderNumber' => $payment->order_number,
                    'token' => (string) $request->input('token', $request->query('token')),
                ])
                ->with('payment_status', 'Этот заказ уже оплачен.');
        }

        if (! $payment->allowsReceiptUpload()) {
            return redirect()
                ->route('order.payment', [
                    'orderNumber' => $payment->order_number,
                    'token' => (string) $request->input('token', $request->query('token')),
                ])
                ->withErrors([
                    'receipt' => 'Сейчас нельзя загрузить чек. Дождитесь проверки администратором.',
                ]);
        }

        $validated = $request->validate([
            'token' => ['required', 'string'],
            'receipt' => [
                'required',
                'file',
                'max:5120',
                'mimetypes:image/jpeg,image/png,application/pdf',
            ],
        ], [
            'receipt.required' => 'Прикрепите файл чека.',
            'receipt.max' => 'Размер файла не должен превышать 5 МБ.',
            'receipt.mimetypes' => 'Допустимы только JPG, JPEG, PNG или PDF.',
        ]);

        if (! $payment->tokenMatches($validated['token'])) {
            throw ValidationException::withMessages([
                'token' => 'Недействительная ссылка оплаты.',
            ]);
        }

        //Сохранение чека
        $payment->storeReceipt($request->file('receipt'));

        //Формируем сообщение
        $telegramMessage = $payment->receiptUploadedTelegramMessage();

        $replyMarkup = [
            'inline_keyboard' => [

                [
                    [
                        'text' => 'Подтвердить оплату',
                        'callback_data' => 'payment:confirm:'. $payment->id,


                    ],
                ],
                [

                    [
                        'text' => 'Отклонить оплату',
                        'callback_data' => 'payment:reject:'. $payment->id,

                    ],
                ],


            ]
        ];

        $telegramService->sendMessage($telegramMessage, null, $replyMarkup);






        try {
            $telegramResult = $telegramService->sendMessage($telegramMessage);

            $telegramResponse = json_decode($telegramResult['body'], true);

            if(($telegramResponse['ok'] ?? false) !== true) {
                Log::channel('telegram')->error('Telegram не подтвердил отправку сообщения', [
                    'order_number' => $payment->order_number,
                    'message' => $telegramResponse['description'] ?? 'Неизвестная ошибка',
                ]);

            }

        }
        catch (\Throwable $exception) {
            Log::channel('telegram')->error('Не удалось отправить уведомление о загрузке чека в Telegram',[
                'order_number' => $payment->order_number,
                'exception' => $exception->getMessage(),
            ]);
        }

        $receiptPath = $payment->receiptAbsolutePath();

        if ($receiptPath !== null) {

            $messageDocument  = "Чек к заказу № * $payment->order_number";

            try {
                $telegramResultDocument = $telegramService->sendDocument($receiptPath, $messageDocument);

                $telegramResponseDocument = json_decode($telegramResultDocument['body'], true);

                if(($telegramResponseDocument['ok'] ?? false) !== true) {
                    Log::channel('telegram')->error('Telegram не подтвердил отправку чека', [
                        'order_number' => $payment->order_number,
                        'message' => $telegramResponseDocument['description'] ?? 'Неизвестная ошибка - отправки чека',
                    ]);

                }

            }
            catch (\Throwable $exception) {
                Log::channel('telegram')->error('Отправка документа не удалась', [
                    'order_number' => $payment->order_number,
                    'exception' => $exception->getMessage()]);
            }
        }










        return redirect()
            ->route('order.payment', [
                'orderNumber' => $payment->order_number,
                'token' => $validated['token'],
            ])
            ->with('payment_status', 'Чек отправлен. Ожидайте проверки оплаты администратором.');
    }

    private function authorizePayment(Request $request, string $orderNumber): OrderPayment
    {
        $token = (string) ($request->input('token') ?: $request->query('token', ''));

        abort_if($token === '', 403);

        $payment = OrderPayment::query()
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        abort_unless($payment->tokenMatches($token), 403);

        return $payment;
    }
}
