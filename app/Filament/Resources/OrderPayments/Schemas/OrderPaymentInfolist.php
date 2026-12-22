<?php

namespace App\Filament\Resources\OrderPayments\Schemas;

use App\Models\OrderPayment;
use App\Services\CryptoAmlCheckService;
use App\Support\CryptoAmlStatus;
use App\Support\OrderPaymentStatus;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class OrderPaymentInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Платёж')
                ->schema([
                    TextEntry::make('order_number')
                        ->label('Номер заказа'),

                    TextEntry::make('provider')
                        ->label('Провайдер')
                        ->placeholder('—'),

                    TextEntry::make('amount')
                        ->label('Сумма, ₽')
                        ->money('RUB'),

                    TextEntry::make('charge_amount')
                        ->label('Сумма FlowPay')
                        ->placeholder('—'),

                    TextEntry::make('charge_currency')
                        ->label('Валюта FlowPay')
                        ->placeholder('—'),

                    TextEntry::make('pay_amount')
                        ->label('Сумма в крипте')
                        ->placeholder('—'),

                    TextEntry::make('pay_currency')
                        ->label('Криптовалюта')
                        ->placeholder('—'),

                    TextEntry::make('external_id')
                        ->label('External ID')
                        ->placeholder('—'),

                    TextEntry::make('hosted_url')
                        ->label('Hosted URL')
                        ->placeholder('—')
                        ->columnSpanFull(),

                    TextEntry::make('fx_rate')
                        ->label('Курс USD ЦБ')
                        ->placeholder('—'),

                    TextEntry::make('fx_source')
                        ->label('Источник курса')
                        ->placeholder('—'),

                    TextEntry::make('payment_method')
                        ->label('Способ оплаты'),

                    TextEntry::make('status')
                        ->label('Статус оплаты')
                        ->formatStateUsing(fn (string $state): string => OrderPaymentStatus::label($state)),

                    TextEntry::make('created_at')
                        ->label('Создан')
                        ->dateTime('d.m.Y H:i'),

                    TextEntry::make('expires_at')
                        ->label('Истекает')
                        ->dateTime('d.m.Y H:i')
                        ->placeholder('—'),

                    TextEntry::make('receipt_uploaded_at')
                        ->label('Чек загружен')
                        ->dateTime('d.m.Y H:i')
                        ->placeholder('—'),

                    TextEntry::make('paid_at')
                        ->label('Подтверждён')
                        ->dateTime('d.m.Y H:i')
                        ->placeholder('—'),

                    TextEntry::make('confirmedBy.name')
                        ->label('Подтвердил')
                        ->placeholder('—'),

                    TextEntry::make('rejection_reason')
                        ->label('Причина отклонения')
                        ->placeholder('—')
                        ->columnSpanFull(),
                ])
                ->columns(2),

            Section::make('Входящая криптотранзакция и AML')
                ->visible(fn (OrderPayment $record): bool => $record->isManualCrypto())
                ->schema([
                    TextEntry::make('crypto_asset')
                        ->label('Валюта')
                        ->state(fn (OrderPayment $record): string => $record->primaryCryptoIncoming()?->assetLabel() ?? '—'),

                    TextEntry::make('crypto_network')
                        ->label('Сеть')
                        ->state(fn (OrderPayment $record): string => $record->primaryCryptoIncoming()?->networkLabel()
                            ?? (string) data_get($record->payment_details, 'network', '—')),

                    TextEntry::make('crypto_amount')
                        ->label('Сумма TX')
                        ->state(function (OrderPayment $record): string {
                            $tx = $record->primaryCryptoIncoming();

                            return $tx ? ($tx->amount.' '.$tx->assetLabel()) : '—';
                        }),

                    TextEntry::make('crypto_txid')
                        ->label('TXID')
                        ->state(fn (OrderPayment $record): string => $record->primaryCryptoIncoming()?->txid ?? '—')
                        ->columnSpanFull(),

                    TextEntry::make('crypto_to_address')
                        ->label('Адрес получения')
                        ->state(fn (OrderPayment $record): string => $record->primaryCryptoIncoming()?->to_address
                            ?? (string) data_get($record->payment_details, 'wallet_address', '—'))
                        ->columnSpanFull(),

                    TextEntry::make('crypto_confirmations')
                        ->label('Подтверждения')
                        ->state(fn (OrderPayment $record): string => (string) ($record->primaryCryptoIncoming()?->confirmations ?? '—')),

                    TextEntry::make('crypto_detected_at')
                        ->label('Обнаружена')
                        ->state(fn (OrderPayment $record): string => $record->primaryCryptoIncoming()?->detected_at?->format('d.m.Y H:i') ?? '—'),

                    TextEntry::make('crypto_match_status')
                        ->label('Статус сопоставления')
                        ->state(fn (OrderPayment $record): string => $record->primaryCryptoIncoming()?->matchStatusLabel() ?? 'не сопоставлена'),

                    TextEntry::make('crypto_aml_api_status')
                        ->label('Статус API GetBlock')
                        ->state(fn (OrderPayment $record): string => $record->primaryCryptoIncoming()?->latestAmlCheck?->apiStatusLabel() ?? 'Нет данных'),

                    TextEntry::make('crypto_aml_risk_assessment')
                        ->label('Оценка риска GetBlock')
                        ->state(fn (OrderPayment $record): string => $record->primaryCryptoIncoming()?->latestAmlCheck?->riskAssessmentLabel() ?? 'Нет данных'),

                    TextEntry::make('crypto_aml_status')
                        ->label('Внутренний статус магазина')
                        ->state(fn (OrderPayment $record): string => $record->primaryCryptoIncoming()
                            ? CryptoAmlStatus::label($record->primaryCryptoIncoming()->aml_status)
                            : CryptoAmlStatus::label(CryptoAmlStatus::NONE)),

                    TextEntry::make('crypto_risk_score')
                        ->label('riskScore (исходный)')
                        ->state(function (OrderPayment $record): string {
                            $check = $record->primaryCryptoIncoming()?->latestAmlCheck;
                            $raw = $check?->rawRiskScore();

                            return $raw !== null && $raw !== '' ? (string) $raw : '—';
                        }),

                    TextEntry::make('crypto_counterparty')
                        ->label('Контрагент')
                        ->state(fn (OrderPayment $record): string => $record->primaryCryptoIncoming()?->latestAmlCheck?->counterpartyNameLabel() ?? 'Нет данных'),

                    TextEntry::make('crypto_counterparty_type')
                        ->label('Тип контрагента')
                        ->state(fn (OrderPayment $record): string => $record->primaryCryptoIncoming()?->latestAmlCheck?->counterpartyTypeLabel() ?? 'Нет данных'),

                    TextEntry::make('crypto_provider_category')
                        ->label('Risk band GetBlock')
                        ->state(function (OrderPayment $record): string {
                            $tx = $record->primaryCryptoIncoming();
                            if (! $tx || ! filled($tx->aml_provider_category)) {
                                return 'Нет данных';
                            }

                            return $tx->aml_provider_category.' ('.$tx->providerCategoryLabel().')';
                        }),

                    TextEntry::make('crypto_report_id')
                        ->label('Report ID (check.hash)')
                        ->state(fn (OrderPayment $record): string => $record->primaryCryptoIncoming()?->latestAmlCheck?->report_id ?? '—')
                        ->columnSpanFull(),

                    TextEntry::make('crypto_aml_checked_at')
                        ->label('AML проверено')
                        ->state(fn (OrderPayment $record): string => $record->primaryCryptoIncoming()?->aml_checked_at?->format('d.m.Y H:i') ?? '—'),

                    TextEntry::make('crypto_aml_pdf')
                        ->label('PDF отчёт')
                        ->state(fn (OrderPayment $record): ?string => $record->primaryCryptoIncoming()?->latestAmlCheck?->pdfLink())
                        ->url(fn (OrderPayment $record): ?string => $record->primaryCryptoIncoming()?->latestAmlCheck?->pdfLink())
                        ->openUrlInNewTab()
                        ->placeholder('—')
                        ->columnSpanFull(),

                    TextEntry::make('crypto_aml_share')
                        ->label('Share link')
                        ->state(fn (OrderPayment $record): ?string => $record->primaryCryptoIncoming()?->latestAmlCheck?->shareLink())
                        ->url(fn (OrderPayment $record): ?string => $record->primaryCryptoIncoming()?->latestAmlCheck?->shareLink())
                        ->openUrlInNewTab()
                        ->placeholder('—')
                        ->columnSpanFull(),

                    TextEntry::make('crypto_explorer')
                        ->label('Explorer')
                        ->state(fn (OrderPayment $record): ?string => $record->primaryCryptoIncoming()?->explorerUrl())
                        ->url(fn (OrderPayment $record): ?string => $record->primaryCryptoIncoming()?->explorerUrl())
                        ->openUrlInNewTab()
                        ->placeholder('—')
                        ->columnSpanFull(),

                    TextEntry::make('crypto_aml_error')
                        ->label('Ошибка AML')
                        ->state(fn (OrderPayment $record): string => $record->primaryCryptoIncoming()?->latestAmlCheck?->error_message ?? '—')
                        ->columnSpanFull()
                        ->visible(fn (OrderPayment $record): bool => filled(
                            $record->primaryCryptoIncoming()?->latestAmlCheck?->error_message
                        )),

                    TextEntry::make('crypto_aml_warning')
                        ->label('Предупреждение AML')
                        ->state(fn (OrderPayment $record): string => CryptoAmlStatus::managerWarning(
                            $record->primaryCryptoIncoming()?->aml_status
                        ) ?? '—')
                        ->columnSpanFull(),

                    TextEntry::make('crypto_aml_usage')
                        ->label('Остаток проверок GetBlock.net')
                        ->state(function (): string {
                            try {
                                return app(CryptoAmlCheckService::class)->usageSnapshot()['label'];
                            } catch (\Throwable) {
                                return 'Баланс пока неизвестен';
                            }
                        })
                        ->columnSpanFull(),
                ])
                ->columns(2),

            Section::make('Реквизиты на момент оформления')
                ->visible(fn (OrderPayment $record): bool => ! $record->isManualCrypto() && ! $record->isFlowPay())
                ->schema([
                    TextEntry::make('payment_details.recipient_name')
                        ->label('Получатель')
                        ->placeholder('—'),

                    TextEntry::make('payment_details.sbp_phone')
                        ->label('Телефон СБП')
                        ->placeholder('—'),

                    TextEntry::make('payment_details.card_number')
                        ->label('Карта')
                        ->placeholder('—'),

                    TextEntry::make('payment_details.bank_name')
                        ->label('Банк')
                        ->placeholder('—'),

                    TextEntry::make('payment_details.instruction')
                        ->label('Инструкция')
                        ->placeholder('—')
                        ->columnSpanFull(),
                ])
                ->columns(2),
        ]);
    }
}
