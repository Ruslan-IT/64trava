<?php

namespace App\Filament\Resources\CryptoIncomingTransactions\Pages;

use App\Filament\Resources\CryptoIncomingTransactions\CryptoIncomingTransactionResource;
use App\Models\CryptoIncomingTransaction;
use App\Models\OrderPayment;
use App\Services\CryptoIncomingManualMatchService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use RuntimeException;

class ViewCryptoIncomingTransaction extends ViewRecord
{
    protected static string $resource = CryptoIncomingTransactionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('manualMatch')
                ->label('Сопоставить с заказом')
                ->color('warning')
                ->visible(fn (CryptoIncomingTransaction $record): bool => $record->needsManualResolution())
                ->form(function (CryptoIncomingTransaction $record): array {
                    $matcher = app(CryptoIncomingManualMatchService::class);
                    $options = $matcher
                        ->candidates($record)
                        ->mapWithKeys(fn (OrderPayment $payment): array => [
                            $payment->id => $payment->order_number
                                .' · '.$payment->pay_amount.' '.$payment->pay_currency
                                .' · '.$payment->status
                                .' · создан '.$payment->created_at?->format('d.m.Y H:i')
                                .' · до '.($payment->expires_at?->format('d.m.Y H:i') ?? 'без срока'),
                        ])
                        ->all();

                    return [
                        TextEntry::make('tx_summary')
                            ->label('Транзакция')
                            ->state(
                                'TXID: '.$record->txid
                                .' · '.$record->assetLabel().' / '.$record->networkLabel()
                                .' · '.$record->amount
                                .' · '.$record->to_address
                                .' · поступила '.($record->occurred_at?->format('d.m.Y H:i') ?? 'время неизвестно')
                                .' · подтверждений '.($record->confirmations ?? 0)
                                .' · '.$record->holdReasonLabel()
                            ),
                        Select::make('order_payment_id')
                            ->label('Заказ')
                            ->options($options)
                            ->required()
                            ->searchable()
                            ->live()
                            ->helperText('Выберите заказ вручную. Система не выбирает заказ по сумме, если назначение спорное.'),
                        TextEntry::make('time_conflict_warning')
                            ->label('Временной конфликт')
                            ->state(function (Get $get) use ($record, $matcher): string {
                                $paymentId = $get('order_payment_id');
                                if (! $paymentId) {
                                    return '';
                                }

                                $payment = OrderPayment::query()->find($paymentId);

                                return $payment
                                    ? (string) ($matcher->timeConflictMessage($record, $payment) ?? '')
                                    : '';
                            })
                            ->visible(function (Get $get) use ($record, $matcher): bool {
                                $paymentId = $get('order_payment_id');
                                if (! $paymentId) {
                                    return false;
                                }

                                $payment = OrderPayment::query()->find($paymentId);

                                return $payment !== null && $matcher->assignmentRequiresComment($record, $payment);
                            }),
                        Textarea::make('match_comment')
                            ->label('Комментарий')
                            ->rows(3)
                            ->maxLength(500)
                            ->helperText('Комментарий обязателен, если назначение нарушает временное окно счёта.'),
                    ];
                })
                ->modalHeading('Ручное сопоставление транзакции')
                ->modalDescription('Сервер повторно проверит актив, сеть, адрес, сумму, временное окно и что TX ещё не назначена. Статус оплаты не изменится.')
                ->modalSubmitActionLabel('Сопоставить')
                ->action(function (CryptoIncomingTransaction $record, array $data, CryptoIncomingManualMatchService $matcher): void {
                    $admin = auth()->user();
                    abort_unless($admin !== null, 403);

                    $payment = OrderPayment::query()->find($data['order_payment_id'] ?? null);
                    abort_unless($payment, 404);

                    try {
                        $matcher->assign(
                            $record,
                            $payment,
                            $admin,
                            isset($data['match_comment']) ? (string) $data['match_comment'] : null,
                        );
                    } catch (RuntimeException $exception) {
                        Notification::make()
                            ->danger()
                            ->title('Сопоставление отклонено')
                            ->body($exception->getMessage())
                            ->send();

                        return;
                    }

                    $record->refresh();

                    Notification::make()
                        ->success()
                        ->title('Транзакция сопоставлена')
                        ->body('Статус оплаты заказа не изменён. AML можно запустить отдельно.')
                        ->send();
                }),
        ];
    }
}
