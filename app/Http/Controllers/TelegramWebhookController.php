<?php

namespace App\Http\Controllers;

use App\Jobs\ImportProductsFromExcelJob;
use App\Models\OrderPayment;
use App\Services\TelegramService;
use App\Services\OrderPaymentActionService;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TelegramWebhookController
{
    public function __invoke(Request $request, TelegramService $telegram, OrderPaymentActionService $orderPaymentActionService): Response
    {
        $secret = (string) config('services.telegram.webhook_secret');

        if ($secret !== '' && $request->header('X-Telegram-Bot-Api-Secret-Token') !== $secret) {
            abort(403);
        }

        if(is_array($request->callback_query)){
            $id = $request->callback_query['id'] ?? null;
            $data =	$request->callback_query['data'] ?? null;
            $userId = $request->callback_query['from']['id'] ?? null;
            $chatId = $request->callback_query['message']['chat']['id'] ?? null;
            $messageId = $request->callback_query['message']['message_id'] ?? null;

            Log::channel('telegram')->info('Нажатие кнопки оплаты', [
                'id' => $id,
                'data' => $data,
                'user_id' => $userId,
                'chat_id' => $chatId,
                'message_id' => $messageId

            ]);

            if (! $telegram->paymentIsAllowed((string) $userId)) {

                if ($chatId !== null) {
                    $telegram->sendMessage('Недостаточно прав для управления оплатой.', (string) $chatId);
                }

                return response('ok');
            }

            $parts = explode(':', $data);

            if (count($parts) !== 3) {
                return response('ok');
            }
            if ($parts[0] !== 'payment') {
                return response('ok');
            }
            if (!in_array($parts[1], ['confirm', 'reject'], true)) {
                return response('ok');
            }

            if (!ctype_digit($parts[2]) || (int) $parts[2] <= 0) {
                return response('ok');
            }

            $payment = OrderPayment::query()
                ->whereKey($parts[2])
                ->firstOrFail();

            if ($parts[1] === 'confirm') {

                $orderPaymentActionService->confirm($payment, null);
                //$telegram->sendMessage("Платёж подтверждён\nЗаказ: {$payment->order_number}", (string) $chatId);

                $telegram->editMessageReplyMarkup($chatId, $messageId);
            }

            elseif ($parts[1] === 'reject') {

                if($payment->canBeRejected()){

                    $data = [
                        'payment_id' => $payment->id,
                        'chat_id' => $chatId,
                        'message_id' => $messageId
                    ];

                    Cache::put("telegram:payment_reject:{$userId}", $data, now()->addMinutes(15));

                    $telegram->answerCallbackQuery($id, 'Ожидаю причину отклонения');
                    $telegram->sendMessage('Укажите причину отклонения оплаты.', (string) $chatId);

                    $telegram->editMessageReplyMarkup($chatId, $messageId);

                }
                else{
                    $telegram->answerCallbackQuery($id, 'Этот платёж уже нельзя отклонить');
                    $telegram->editMessageReplyMarkup($chatId, $messageId);
                }

            }




            return response('ok');


        }





        $message = $request->input('message');

        if (! is_array($message)) {
            return response('ok');
        }

        $chatId = (string) ($message['chat']['id'] ?? '');
        $userId = (string) ($message['from']['id'] ?? '');
        $reason = trim((string) ($message['text'] ?? ''));


        // Обработка причины отклонения оплаты
        if ($reason !== '') {

            if (! $telegram->paymentIsAllowed($userId)) {
                return response('ok');
            }

            $pending = Cache::get("telegram:payment_reject:{$userId}");

            if (! is_array($pending)) {
                return response('ok');
            }

            if ($chatId !== (string) ($pending['chat_id'] ?? '')) {
                return response('ok');
            }

            if (mb_strlen($reason) > 1000) {
                $telegram->sendMessage('Причина слишком длинная. Максимум 1000 символов.', $chatId);

                return response('ok');
            }

            $payment = OrderPayment::find($pending['payment_id'] ?? null);

            if (! $payment || ! $payment->canBeRejected()) {
                Cache::forget("telegram:payment_reject:{$userId}");
                $telegram->sendMessage('Этот платёж уже нельзя отклонить.', $chatId);

                return response('ok');
            }

            $orderPaymentActionService->reject($payment, $reason);

            Cache::forget("telegram:payment_reject:{$userId}");

            $telegram->sendMessage('Причина отклонения принята.', $chatId);

            return response('ok');
        }



        if (! $telegram->importIsAllowed($userId)) {
            if ($chatId !== '') {
                $telegram->sendMessage('Недостаточно прав для импорта товаров.', $chatId);
            }

            return response('ok');
        }


        if (! isset($message['document']) || ! is_array($message['document'])) {
            return response('ok');
        }

        $document = $message['document'];
        $originalName = (string) ($document['file_name'] ?? 'products.csv');
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (! in_array($extension, ['csv', 'xlsx'], true)) {
            $telegram->sendMessage('Нужен файл CSV или XLSX с товарами.', $chatId);

            return response('ok');
        }

        if ($this->importIsQueued()) {
            $telegram->sendMessage('Импорт уже выполняется. Новый файл можно отправить после его завершения.', $chatId);

            return response('ok');
        }

        $fileId = (string) ($document['file_id'] ?? '');
        $contents = $fileId !== '' ? $telegram->downloadFile($fileId) : null;

        if (! is_string($contents) || ! $this->acceptableSpreadsheet($contents, $extension)) {
            $telegram->sendMessage('Файл не похож на допустимый CSV или XLSX.', $chatId);

            return response('ok');
        }

        $storedPath = 'imports/'.Str::uuid()->toString().'.'.$extension;
        Storage::disk('local')->put($storedPath, $contents);
        Storage::disk('local')->put($storedPath.'.telegram.json', json_encode([
            'chat_id' => $chatId,
            'original_name' => $originalName,
        ], JSON_UNESCAPED_UNICODE));

        ImportProductsFromExcelJob::dispatch($storedPath, '');
        $telegram->sendMessage('Файл принят. Импорт поставлен в очередь.', $chatId);

        return response('ok');
    }

    private function importIsQueued(): bool
    {
        return DB::table('jobs')
            ->where('payload', 'like', '%ImportProductsFromExcelJob%')
            ->exists();
    }

    private function acceptableSpreadsheet(string $contents, string $extension): bool
    {
        if ($contents === '') {
            return false;
        }

        if ($extension === 'xlsx') {
            return str_starts_with($contents, 'PK');
        }

        if (str_contains($contents, "\0")) {
            return false;
        }

        $line = strtok($contents, "\r\n") ?: '';

        return str_contains($line, ',') || str_contains($line, ';') || str_contains($line, "\t");
    }
}
