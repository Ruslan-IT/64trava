<?php

namespace App\Http\Controllers;

use App\Jobs\ImportProductsFromExcelJob;
use App\Models\OrderPayment;
use App\Services\OrderPaymentActionService;
use App\Services\TelegramService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class TelegramWebhookController
{
    public function __invoke(Request $request, TelegramService $telegram, OrderPaymentActionService $orderPaymentActionService): Response
    {
        $secret = (string) config('services.telegram.webhook_secret');

        if ($secret !== '' && $request->header('X-Telegram-Bot-Api-Secret-Token') !== $secret) {
            abort(403);
        }

        if (is_array($request->callback_query)) {
            return $this->handlePaymentCallback(
                $request->callback_query,
                $telegram,
                $orderPaymentActionService,
            );
        }

        $message = $request->input('message');

        if (! is_array($message)) {
            return response('ok');
        }

        $chatId = (string) ($message['chat']['id'] ?? '');
        $userId = (string) ($message['from']['id'] ?? '');
        $reason = trim((string) ($message['text'] ?? ''));

        $pendingReject = Cache::get("telegram:payment_reject:{$userId}");

        // While a reject reason is expected, do not fall through to import handlers.
        if (is_array($pendingReject) && $telegram->paymentIsAllowed($userId)) {
            if ($chatId !== (string) ($pendingReject['chat_id'] ?? '')) {
                return response('ok');
            }

            if ($reason === '') {
                $telegram->sendMessage('Отправьте причину отклонения текстом.', $chatId);

                return response('ok');
            }

            return $this->handleRejectReason(
                $userId,
                $chatId,
                $reason,
                $pendingReject,
                $telegram,
                $orderPaymentActionService,
            );
        }

        if ($reason !== '') {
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

    /**
     * @param  array<string, mixed>  $callback
     */
    private function handlePaymentCallback(
        array $callback,
        TelegramService $telegram,
        OrderPaymentActionService $orderPaymentActionService,
    ): Response {
        $id = $callback['id'] ?? null;
        $data = $callback['data'] ?? null;
        $userId = $callback['from']['id'] ?? null;
        $chatId = $callback['message']['chat']['id'] ?? null;
        $messageId = $callback['message']['message_id'] ?? null;

        Log::channel('telegram')->info('Нажатие кнопки оплаты', [
            'id' => $id,
            'data' => $data,
            'user_id' => $userId,
            'chat_id' => $chatId,
            'message_id' => $messageId,
        ]);

        if (! $telegram->paymentIsAllowed((string) $userId)) {
            if ($chatId !== null) {
                $telegram->sendMessage('Недостаточно прав для управления оплатой.', (string) $chatId);
            }

            if (is_string($id) || is_numeric($id)) {
                $telegram->answerCallbackQuery((string) $id, 'Недостаточно прав');
            }

            return response('ok');
        }

        $parts = explode(':', (string) $data);

        if (count($parts) !== 3
            || $parts[0] !== 'payment'
            || ! in_array($parts[1], ['confirm', 'reject'], true)
            || ! ctype_digit($parts[2])
            || (int) $parts[2] <= 0
        ) {
            Log::channel('telegram')->warning('Неизвестный callback_data оплаты', [
                'data' => $data,
                'user_id' => $userId,
            ]);

            if (is_string($id) || is_numeric($id)) {
                $telegram->answerCallbackQuery((string) $id, 'Неизвестное действие');
            }

            return response('ok');
        }

        $payment = OrderPayment::query()->whereKey($parts[2])->first();

        if (! $payment) {
            if (is_string($id) || is_numeric($id)) {
                $telegram->answerCallbackQuery((string) $id, 'Платёж не найден');
            }

            return response('ok');
        }

        if ($parts[1] === 'confirm') {
            if (! $payment->canBeConfirmed()) {
                if (is_string($id) || is_numeric($id)) {
                    $telegram->answerCallbackQuery((string) $id, 'Этот платёж уже нельзя подтвердить');
                }
                if ($chatId !== null && $messageId !== null) {
                    $telegram->editMessageReplyMarkup((string) $chatId, (int) $messageId);
                }

                return response('ok');
            }

            try {
                $orderPaymentActionService->confirm($payment, null);
                if (is_string($id) || is_numeric($id)) {
                    $telegram->answerCallbackQuery((string) $id, 'Оплата подтверждена');
                }
            } catch (HttpException $exception) {
                if (is_string($id) || is_numeric($id)) {
                    $telegram->answerCallbackQuery((string) $id, 'Этот платёж уже нельзя подтвердить');
                }
            } catch (Throwable $exception) {
                Log::channel('telegram')->error('Ошибка подтверждения оплаты', [
                    'payment_id' => $payment->id,
                    'exception' => $exception->getMessage(),
                ]);
                if (is_string($id) || is_numeric($id)) {
                    $telegram->answerCallbackQuery((string) $id, 'Не удалось подтвердить оплату');
                }
            }

            if ($chatId !== null && $messageId !== null) {
                $telegram->editMessageReplyMarkup((string) $chatId, (int) $messageId);
            }

            return response('ok');
        }

        if ($payment->canBeRejected()) {
            Cache::put("telegram:payment_reject:{$userId}", [
                'payment_id' => $payment->id,
                'chat_id' => $chatId,
                'message_id' => $messageId,
            ], now()->addMinutes(15));

            if (is_string($id) || is_numeric($id)) {
                $telegram->answerCallbackQuery((string) $id, 'Ожидаю причину отклонения');
            }
            if ($chatId !== null) {
                $telegram->sendMessage('Укажите причину отклонения оплаты.', (string) $chatId);
            }
            if ($chatId !== null && $messageId !== null) {
                $telegram->editMessageReplyMarkup((string) $chatId, (int) $messageId);
            }
        } else {
            if (is_string($id) || is_numeric($id)) {
                $telegram->answerCallbackQuery((string) $id, 'Этот платёж уже нельзя отклонить');
            }
            if ($chatId !== null && $messageId !== null) {
                $telegram->editMessageReplyMarkup((string) $chatId, (int) $messageId);
            }
        }

        return response('ok');
    }

    /**
     * @param  array<string, mixed>  $pending
     */
    private function handleRejectReason(
        string $userId,
        string $chatId,
        string $reason,
        array $pending,
        TelegramService $telegram,
        OrderPaymentActionService $orderPaymentActionService,
    ): Response {
        if (mb_strlen($reason) > 1000) {
            $telegram->sendMessage('Причина слишком длинная. Максимум 1000 символов.', $chatId);

            return response('ok');
        }

        $payment = OrderPayment::query()->find($pending['payment_id'] ?? null);

        if (! $payment || ! $payment->canBeRejected()) {
            Cache::forget("telegram:payment_reject:{$userId}");
            $telegram->sendMessage('Этот платёж уже нельзя отклонить.', $chatId);

            return response('ok');
        }

        try {
            $orderPaymentActionService->reject($payment, $reason);
            Cache::forget("telegram:payment_reject:{$userId}");
            $telegram->sendMessage('Причина отклонения принята.', $chatId);
        } catch (HttpException) {
            Cache::forget("telegram:payment_reject:{$userId}");
            $telegram->sendMessage('Этот платёж уже нельзя отклонить.', $chatId);
        } catch (Throwable $exception) {
            Log::channel('telegram')->error('Ошибка отклонения оплаты', [
                'payment_id' => $payment->id,
                'exception' => $exception->getMessage(),
            ]);
            $telegram->sendMessage('Не удалось отклонить оплату. Попробуйте ещё раз.', $chatId);
        }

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
