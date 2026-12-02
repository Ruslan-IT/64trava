<?php

namespace App\Filament\Resources\OrderPayments\Tables;

use App\Support\OrderPaymentStatus;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class OrderPaymentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('order_number')
                    ->label('Номер заказа')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('provider')
                    ->label('Провайдер')
                    ->placeholder('—')
                    ->sortable(),

                TextColumn::make('amount')
                    ->label('Сумма, ₽')
                    ->money('RUB')
                    ->sortable(),

                TextColumn::make('charge_amount')
                    ->label('Сумма FlowPay')
                    ->formatStateUsing(function ($state, $record): string {
                        if ($state === null) {
                            return '—';
                        }

                        $currency = $record->charge_currency ?: '';

                        return number_format((float) $state, 2, '.', ' ').($currency !== '' ? ' '.$currency : '');
                    }),

                TextColumn::make('pay_amount')
                    ->label('Крипто')
                    ->formatStateUsing(function ($state, $record): string {
                        if (! filled($state)) {
                            return '—';
                        }

                        return trim($state.' '.($record->pay_currency ?: ''));
                    }),

                TextColumn::make('external_id')
                    ->label('External ID')
                    ->placeholder('—')
                    ->toggleable(),

                TextColumn::make('payment_method')
                    ->label('Способ')
                    ->sortable(),

                TextColumn::make('status')
                    ->label('Статус')
                    ->formatStateUsing(fn (string $state): string => OrderPaymentStatus::label($state))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        OrderPaymentStatus::PENDING => 'warning',
                        OrderPaymentStatus::REVIEW => 'info',
                        OrderPaymentStatus::PAID => 'success',
                        OrderPaymentStatus::REJECTED, OrderPaymentStatus::EXPIRED => 'danger',
                        OrderPaymentStatus::UNDERPAID => 'warning',
                        default => 'gray',
                    }),

                TextColumn::make('receipt_uploaded_at')
                    ->label('Чек загружен')
                    ->dateTime('d.m.Y H:i')
                    ->placeholder('—')
                    ->toggleable(),

                TextColumn::make('paid_at')
                    ->label('Оплачен')
                    ->dateTime('d.m.Y H:i')
                    ->placeholder('—'),

                TextColumn::make('created_at')
                    ->label('Создан')
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Статус')
                    ->options(OrderPaymentStatus::labels()),
                SelectFilter::make('provider')
                    ->label('Провайдер')
                    ->options([
                        'manual' => 'manual',
                        'flowpay' => 'flowpay',
                    ]),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
