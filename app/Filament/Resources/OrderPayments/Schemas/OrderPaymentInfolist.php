<?php

namespace App\Filament\Resources\OrderPayments\Schemas;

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
                        ->label('Статус')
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

            Section::make('Реквизиты на момент оформления')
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
