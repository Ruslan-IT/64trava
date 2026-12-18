<?php

namespace App\Filament\Resources\CryptoIncomingTransactions\Schemas;

use App\Models\CryptoIncomingTransaction;
use App\Services\CryptoIncomingManualMatchService;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CryptoIncomingTransactionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Транзакция')
                ->schema([
                    TextEntry::make('txid')
                        ->label('TXID')
                        ->columnSpanFull(),

                    TextEntry::make('asset')
                        ->label('Актив')
                        ->formatStateUsing(fn (CryptoIncomingTransaction $record): string => $record->assetLabel()),

                    TextEntry::make('network')
                        ->label('Сеть')
                        ->formatStateUsing(fn (CryptoIncomingTransaction $record): string => $record->networkLabel()),

                    TextEntry::make('amount')
                        ->label('Сумма')
                        ->formatStateUsing(fn (CryptoIncomingTransaction $record): string => $record->amount.' '.$record->assetLabel()),

                    TextEntry::make('to_address')
                        ->label('Адрес')
                        ->columnSpanFull(),

                    TextEntry::make('confirmations')
                        ->label('Подтверждения')
                        ->placeholder('—'),

                    TextEntry::make('occurred_at')
                        ->label('Время поступления')
                        ->dateTime('d.m.Y H:i')
                        ->placeholder('нет достоверного времени'),

                    TextEntry::make('match_status')
                        ->label('Статус сопоставления')
                        ->formatStateUsing(fn (CryptoIncomingTransaction $record): string => $record->matchStatusLabel()),

                    TextEntry::make('is_late')
                        ->label('Поздний платёж')
                        ->formatStateUsing(fn (CryptoIncomingTransaction $record): string => $record->is_late ? 'да' : 'нет'),

                    TextEntry::make('hold_reason')
                        ->label('Причина удержания')
                        ->state(fn (CryptoIncomingTransaction $record): string => $record->needsManualResolution()
                            ? $record->holdReasonLabel()
                            : '—')
                        ->columnSpanFull(),

                    TextEntry::make('match_note')
                        ->label('Примечание')
                        ->placeholder('—')
                        ->columnSpanFull(),

                    TextEntry::make('orderPayment.order_number')
                        ->label('Назначенный заказ')
                        ->placeholder('—'),

                    TextEntry::make('match_source')
                        ->label('Источник решения')
                        ->placeholder('—'),

                    TextEntry::make('matchedBy.name')
                        ->label('Сопоставил')
                        ->placeholder('—'),

                    TextEntry::make('matched_at')
                        ->label('Время сопоставления')
                        ->dateTime('d.m.Y H:i')
                        ->placeholder('—'),

                    TextEntry::make('match_comment')
                        ->label('Комментарий менеджера')
                        ->placeholder('—')
                        ->columnSpanFull(),
                ])
                ->columns(2),

            Section::make('Кандидаты для ручного сопоставления')
                ->visible(fn (CryptoIncomingTransaction $record): bool => $record->needsManualResolution())
                ->schema([
                    TextEntry::make('manual_candidates')
                        ->label('Подходящие заказы')
                        ->state(function (CryptoIncomingTransaction $record): string {
                            $candidates = app(CryptoIncomingManualMatchService::class)->candidates($record);

                            if ($candidates->isEmpty()) {
                                return 'Нет допустимых кандидатов';
                            }

                            return $candidates
                                ->map(function ($payment) {
                                    return $payment->order_number
                                        .' · '.$payment->status
                                        .' · '.$payment->pay_amount.' '.$payment->pay_currency
                                        .' · создан '.$payment->created_at?->format('d.m.Y H:i')
                                        .' · действует до '.($payment->expires_at?->format('d.m.Y H:i') ?? 'без срока');
                                })
                                ->implode("\n");
                        })
                        ->columnSpanFull(),
                ]),
        ]);
    }
}
