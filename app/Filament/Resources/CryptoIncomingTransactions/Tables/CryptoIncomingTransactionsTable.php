<?php

namespace App\Filament\Resources\CryptoIncomingTransactions\Tables;

use App\Models\CryptoIncomingTransaction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class CryptoIncomingTransactionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('detected_at', 'desc')
            ->columns([
                TextColumn::make('asset')
                    ->label('Актив')
                    ->formatStateUsing(fn (string $state): string => strtoupper($state))
                    ->sortable(),

                TextColumn::make('amount')
                    ->label('Сумма')
                    ->sortable(),

                TextColumn::make('txid')
                    ->label('TXID')
                    ->searchable()
                    ->limit(18)
                    ->tooltip(fn (CryptoIncomingTransaction $record): string => (string) $record->txid),

                TextColumn::make('to_address')
                    ->label('Адрес')
                    ->limit(16)
                    ->toggleable(),

                TextColumn::make('confirmations')
                    ->label('Подтв.')
                    ->placeholder('—'),

                TextColumn::make('match_status')
                    ->label('Match')
                    ->badge()
                    ->formatStateUsing(fn (CryptoIncomingTransaction $record): string => $record->matchStatusLabel())
                    ->sortable(),

                TextColumn::make('hold_reason')
                    ->label('Причина удержания')
                    ->state(fn (CryptoIncomingTransaction $record): string => $record->needsManualResolution()
                        ? $record->holdReasonLabel()
                        : '—'),

                IconColumn::make('is_late')
                    ->label('Поздняя')
                    ->boolean(),

                TextColumn::make('occurred_at')
                    ->label('Поступила')
                    ->dateTime('d.m.Y H:i')
                    ->placeholder('—')
                    ->sortable(),

                TextColumn::make('orderPayment.order_number')
                    ->label('Заказ')
                    ->placeholder('—')
                    ->searchable(),

                TextColumn::make('detected_at')
                    ->label('Обнаружена')
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('match_status')
                    ->label('Статус сопоставления')
                    ->options([
                        CryptoIncomingTransaction::MATCH_UNMATCHED => 'unmatched',
                        CryptoIncomingTransaction::MATCH_AMBIGUOUS => 'ambiguous',
                        CryptoIncomingTransaction::MATCH_MATCHED => 'matched',
                        CryptoIncomingTransaction::MATCH_PARTIAL => 'matched_partial',
                        CryptoIncomingTransaction::MATCH_OVER => 'matched_over',
                        CryptoIncomingTransaction::MATCH_LATE => 'matched_late',
                        CryptoIncomingTransaction::MATCH_IGNORED_OLD => 'ignored_old',
                    ]),
                TernaryFilter::make('is_late')
                    ->label('Поздняя'),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
