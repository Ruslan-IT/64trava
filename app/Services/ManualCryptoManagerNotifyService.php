<?php

namespace App\Services;

use App\Models\CryptoIncomingTransaction;
use App\Models\OrderPayment;
use App\Support\CryptoAmlStatus;
use App\Support\OrderPaymentStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Manager Telegram updates for manual crypto: invoice → matched deposit → AML result.
 * Never bills GetBlock. Never confirms OrderPayment. Dedupes via payment_details flags.
 */
class ManualCryptoManagerNotifyService
{
    public function __construct(
        private readonly TelegramService $telegram,
    ) {}

    /**
     * Persist coordinates of the invoice-created Telegram message.
     *
     * @param  array{status: int, body: string}  $sendResult
     */
    public function rememberInvoiceMessage(OrderPayment $payment, array $sendResult): void
    {
        $body = json_decode($sendResult['body'] ?? '', true);
        if (($body['ok'] ?? false) !== true) {
            return;
        }

        $messageId = $body['result']['message_id'] ?? null;
        $chatId = $body['result']['chat']['id'] ?? null;

        if (! is_numeric($messageId) || $chatId === null || $chatId === '') {
            return;
        }

        $this->mergePaymentDetails($payment, [
            'telegram_manager_message_id' => (int) $messageId,
            'telegram_manager_chat_id' => (string) $chatId,
        ]);
    }

    /**
     * Update after a deposit is matched. Re-notifies only when a *new* incoming id is matched
     * (partial/second deposit). Same incoming id is a no-op.
     */
    public function notifyMatchedOnce(OrderPayment $payment, CryptoIncomingTransaction $incoming): void
    {
        if (! $payment->isManualCrypto() || ! $incoming->isAssigned()) {
            return;
        }

        $claimed = $this->claimNotifySlot($payment->id, [
            'kind' => 'matched',
            'incoming_id' => $incoming->id,
        ]);

        if (! $claimed) {
            return;
        }

        $payment = $payment->fresh() ?? $payment;
        $text = $this->composeManagerMessage($payment, $incoming);
        $this->pushManagerUpdate($payment, $text);
    }

    /**
     * Update after an AML run finishes (or after --force changes status/score).
     */
    public function notifyAmlResultOnce(OrderPayment $payment, CryptoIncomingTransaction $incoming): void
    {
        if (! $payment->isManualCrypto() || ! $incoming->isAssigned()) {
            return;
        }

        if (in_array($incoming->aml_status, [
            CryptoAmlStatus::NONE,
            CryptoAmlStatus::PENDING,
            CryptoAmlStatus::CHECKING,
            null,
            '',
        ], true)) {
            return;
        }

        $fingerprint = implode('|', [
            (string) $incoming->id,
            (string) $incoming->aml_status,
            (string) ($incoming->aml_risk_score ?? ''),
            (string) ($incoming->aml_provider_category ?? ''),
            (string) optional($incoming->aml_checked_at)?->timestamp,
        ]);

        $claimed = $this->claimNotifySlot($payment->id, [
            'kind' => 'aml',
            'fingerprint' => $fingerprint,
        ]);

        if (! $claimed) {
            return;
        }

        $payment = $payment->fresh() ?? $payment;
        $text = $this->composeManagerMessage($payment, $incoming);
        $this->pushManagerUpdate($payment, $text);
    }

    public function composeManagerMessage(OrderPayment $payment, ?CryptoIncomingTransaction $incoming = null): string
    {
        $incoming ??= $payment->primaryCryptoIncoming();
        $base = $payment->manualCryptoCreatedTelegramMessage();

        if ($incoming === null || ! $incoming->isAssigned()) {
            return $base."\n\nВходящая транзакция: ещё не сопоставлена.";
        }

        $explorer = $incoming->explorerUrl();
        $block = "\n\nСопоставлена входящая транзакция\n"
            ."Валюта: {$incoming->assetLabel()}\n"
            ."Сеть: {$incoming->networkLabel()}\n"
            ."Сумма: {$incoming->amount} {$incoming->assetLabel()}\n"
            ."TXID: {$incoming->txid}\n"
            ."Адрес: {$incoming->to_address}\n"
            .'Подтверждения: '.(string) ($incoming->confirmations ?? 0)."\n"
            .'Обнаружена: '.($incoming->detected_at?->format('d.m.Y H:i') ?? '—')."\n"
            ."Match: {$incoming->matchStatusLabel()}\n"
            .$incoming->managerAmlBlock();

        if ($explorer) {
            $block .= "\nExplorer: {$explorer}";
        }

        return $base.$block;
    }

    /**
     * Claim a notify slot under row lock before Telegram I/O to prevent duplicate sends.
     * On claim success the dedupe flag is already persisted (fail-closed: prefer miss over spam).
     *
     * @param  array{kind: string, incoming_id?: int, fingerprint?: string}  $slot
     */
    private function claimNotifySlot(int $paymentId, array $slot): bool
    {
        return (bool) DB::transaction(function () use ($paymentId, $slot) {
            $locked = OrderPayment::query()->whereKey($paymentId)->lockForUpdate()->first();
            if ($locked === null) {
                return false;
            }

            $details = is_array($locked->payment_details) ? $locked->payment_details : [];

            if ($slot['kind'] === 'matched') {
                $incomingId = (int) ($slot['incoming_id'] ?? 0);
                if ($incomingId <= 0) {
                    return false;
                }
                if ((int) ($details['telegram_matched_incoming_id'] ?? 0) === $incomingId) {
                    return false;
                }

                $details['telegram_matched_notified_at'] = now()->toIso8601String();
                $details['telegram_matched_incoming_id'] = $incomingId;
            } elseif ($slot['kind'] === 'aml') {
                $fingerprint = (string) ($slot['fingerprint'] ?? '');
                if ($fingerprint === '' || ($details['telegram_aml_fingerprint'] ?? null) === $fingerprint) {
                    return false;
                }

                $details['telegram_aml_notified_at'] = now()->toIso8601String();
                $details['telegram_aml_fingerprint'] = $fingerprint;
            } else {
                return false;
            }

            $locked->forceFill(['payment_details' => $details])->save();

            return true;
        });
    }

    private function pushManagerUpdate(OrderPayment $payment, string $text): bool
    {
        $chatId = (string) data_get($payment->payment_details, 'telegram_manager_chat_id', '');
        $messageId = data_get($payment->payment_details, 'telegram_manager_message_id');
        $markup = $payment->status === OrderPaymentStatus::PENDING
            ? $payment->paymentActionReplyMarkup()
            : ['inline_keyboard' => []];

        try {
            if ($chatId !== '' && is_numeric($messageId)) {
                $result = $this->telegram->editMessageText(
                    $chatId,
                    (int) $messageId,
                    $text,
                    $markup,
                );
                $body = json_decode($result['body'] ?? '', true);
                if (($body['ok'] ?? false) === true) {
                    return true;
                }

                $description = (string) ($body['description'] ?? '');
                // Identical content is still a successful update — do not spawn a second message.
                if (str_contains(mb_strtolower($description), 'message is not modified')) {
                    return true;
                }

                // Message gone / not editable → one follow-up. Other errors: log only (no spam).
                $canFollowUp = str_contains(mb_strtolower($description), 'message to edit not found')
                    || str_contains(mb_strtolower($description), "message can't be edited")
                    || str_contains(mb_strtolower($description), 'message to edit not found');

                if (! $canFollowUp) {
                    Log::channel('telegram')->warning('Telegram edit failed; follow-up suppressed', [
                        'order_number' => $payment->order_number,
                        'message' => $description !== '' ? $description : 'unknown',
                    ]);

                    return false;
                }

                Log::channel('telegram')->warning('Telegram message missing; sending follow-up', [
                    'order_number' => $payment->order_number,
                    'message' => $description,
                ]);
            }

            $result = $this->telegram->sendMessage($text, $chatId !== '' ? $chatId : null, $markup);
            $body = json_decode($result['body'] ?? '', true);
            if (($body['ok'] ?? false) !== true) {
                Log::channel('telegram')->error('Follow-up уведомление по крипте не принято Telegram', [
                    'order_number' => $payment->order_number,
                    'message' => $body['description'] ?? 'unknown',
                ]);

                return false;
            }

            $newId = $body['result']['message_id'] ?? null;
            $newChat = $body['result']['chat']['id'] ?? null;
            if (is_numeric($newId) && $newChat !== null) {
                $this->mergePaymentDetails($payment, [
                    'telegram_manager_message_id' => (int) $newId,
                    'telegram_manager_chat_id' => (string) $newChat,
                ]);
            }

            return true;
        } catch (Throwable $exception) {
            Log::channel('telegram')->error('Ошибка Telegram-уведомления по крипте', [
                'order_number' => $payment->order_number,
                'exception' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function mergePaymentDetails(OrderPayment $payment, array $extra): void
    {
        DB::transaction(function () use ($payment, $extra) {
            $locked = OrderPayment::query()->whereKey($payment->id)->lockForUpdate()->first();
            if ($locked === null) {
                return;
            }

            $details = is_array($locked->payment_details) ? $locked->payment_details : [];
            $locked->forceFill([
                'payment_details' => array_merge($details, $extra),
            ])->save();
        });
    }
}
