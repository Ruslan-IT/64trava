<?php

namespace App\Filament\Resources\OrderPayments\Pages;

use App\Filament\Resources\OrderPayments\OrderPaymentResource;
use App\Models\OrderPayment;
use App\Services\CryptoAmlCheckService;
use App\Services\OrderPaymentActionService;
use App\Support\CryptoAmlStatus;
use App\Support\GetBlockAmlError;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ViewOrderPayment extends ViewRecord
{
    protected static string $resource = OrderPaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadReceipt')
                ->label('Скачать чек')
                ->visible(fn (OrderPayment $record): bool => filled($record->receipt_path))
                ->action(function (OrderPayment $record): StreamedResponse {
                    abort_unless(
                        filled($record->receipt_path) && Storage::disk('local')->exists($record->receipt_path),
                        404
                    );

                    return Storage::disk('local')->download($record->receipt_path);
                }),

            Action::make('refreshAmlUsage')
                ->label('Проверить GetBlock.net (ping)')
                ->color('gray')
                ->visible(fn (OrderPayment $record): bool => $record->isManualCrypto())
                ->action(function (CryptoAmlCheckService $aml): void {
                    $ping = $aml->pingConnection();
                    $meta = $aml->usageSnapshot(forceRefresh: false);
                    $notification = Notification::make()
                        ->title($ping['ok'] ? 'GetBlock.net AML: OK' : 'GetBlock.net AML: ошибка')
                        ->body($ping['label']."\n".$meta['label']);
                    if ($ping['ok']) {
                        $notification->success();
                    } else {
                        $notification->warning();
                    }
                    $notification->send();
                }),

            Action::make('runAmlCheck')
                ->label('Запустить AML (платно)')
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading('Платный AML-запрос GetBlock')
                ->modalDescription('Будет выполнен платный tx-check. Запрос только для сопоставленной транзакции. Оплата заказа автоматически не подтверждается.')
                ->modalSubmitActionLabel('Запустить платно')
                ->visible(function (OrderPayment $record): bool {
                    if (! $record->isManualCrypto()) {
                        return false;
                    }

                    $incoming = $record->primaryCryptoIncoming();

                    return $incoming
                        && $incoming->isAssigned()
                        && ! in_array($incoming->aml_status, CryptoAmlStatus::terminalBilled(), true)
                        && $incoming->aml_status !== CryptoAmlStatus::CHECKING;
                })
                ->action(function (OrderPayment $record, CryptoAmlCheckService $aml): void {
                    $this->executeAml($record, $aml, force: false);
                }),

            Action::make('resolveStaleAml')
                ->label('Снять зависание AML')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Снять зависание CHECKING')
                ->modalDescription('Если проверка зависла после возможного списания GetBlock, статус станет UNKNOWN без нового HTTP-запроса. Повторный платный запрос — отдельным действием.')
                ->modalSubmitActionLabel('Снять зависание')
                ->visible(function (OrderPayment $record): bool {
                    if (! $record->isManualCrypto()) {
                        return false;
                    }

                    $incoming = $record->primaryCryptoIncoming();

                    return $incoming
                        && $incoming->isAssigned()
                        && $incoming->aml_status === CryptoAmlStatus::CHECKING;
                })
                ->action(function (OrderPayment $record, CryptoAmlCheckService $aml): void {
                    $incoming = $record->primaryCryptoIncoming();
                    abort_unless($incoming, 404);
                    $result = $aml->abandonUnresolvedChecking($incoming);
                    $record->refresh();
                    Notification::make()
                        ->title('AML: '.CryptoAmlStatus::label($result['status']))
                        ->body($result['message'] ?? '')
                        ->warning()
                        ->send();
                }),

            Action::make('rerunAmlCheck')
                ->label('Повторная AML (платно)')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('Повторная платная AML-проверка')
                ->modalDescription('GetBlock AML не документирует Idempotency-Key: повторный запрос может списать баланс снова. Продолжайте только осознанно.')
                ->modalSubmitActionLabel('Повторить платно')
                ->visible(function (OrderPayment $record): bool {
                    if (! $record->isManualCrypto()) {
                        return false;
                    }

                    $incoming = $record->primaryCryptoIncoming();

                    return $incoming
                        && $incoming->isAssigned()
                        && in_array($incoming->aml_status, CryptoAmlStatus::terminalBilled(), true);
                })
                ->action(function (OrderPayment $record, CryptoAmlCheckService $aml): void {
                    $this->executeAml($record, $aml, force: true);
                }),

            Action::make('confirmPayment')
                ->label('Подтвердить оплату')
                ->color('success')
                ->requiresConfirmation()
                ->modalDescription(fn (OrderPayment $record): string => $record->cryptoConfirmWarning()
                    ?? 'Подтвердить поступление оплаты?')
                ->visible(fn (OrderPayment $record): bool => $record->canBeConfirmed())
                ->action(function (OrderPayment $record, OrderPaymentActionService $service): void {
                    $admin = auth()->user();

                    abort_unless($admin !== null, 403);

                    $service->confirm($record, $admin);
                    $record->refresh();

                    Notification::make()
                        ->success()
                        ->title('Оплата подтверждена')
                        ->send();
                }),

            Action::make('rejectPayment')
                ->label('Отклонить оплату')
                ->color('danger')
                ->visible(fn (OrderPayment $record): bool => $record->canBeRejected())
                ->form([
                    Textarea::make('rejection_reason')
                        ->label('Причина отклонения')
                        ->required()
                        ->rows(3),
                ])
                ->action(function (OrderPayment $record, array $data, OrderPaymentActionService $service): void {
                    $service->reject($record, (string) $data['rejection_reason']);
                    $record->refresh();

                    Notification::make()
                        ->success()
                        ->title('Оплата отклонена')
                        ->send();
                }),
        ];
    }

    private function executeAml(OrderPayment $record, CryptoAmlCheckService $aml, bool $force): void
    {
        $incoming = $record->primaryCryptoIncoming();
        abort_unless($incoming && $incoming->isAssigned(), 404);

        $result = $aml->checkIncoming($incoming, $force);
        $record->refresh();
        $this->refreshFormData([
            'status',
            'payment_details',
            'paid_at',
        ]);

        if ($result['skipped']) {
            Notification::make()
                ->warning()
                ->title('AML не запущена')
                ->body($result['message'] ?? 'Проверка пропущена.')
                ->send();

            return;
        }

        $body = CryptoAmlStatus::label($result['status']);
        if (! empty($result['manager_message'])) {
            $body .= "\n".$result['manager_message'];
        } elseif (! empty($result['message']) && $result['status'] === CryptoAmlStatus::ERROR) {
            $body .= "\n".$result['message'];
        }

        $notification = Notification::make()
            ->title($result['billed'] ? 'AML выполнена (платный запрос)' : 'AML завершена без списания')
            ->body($body);

        if ($result['status'] === CryptoAmlStatus::CLEAN) {
            $notification->success();
        } elseif (($result['error_code'] ?? null) === GetBlockAmlError::INSUFFICIENT_BALANCE) {
            $notification->danger();
        } else {
            $notification->warning();
        }

        $notification->send();
    }
}
