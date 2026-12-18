<?php

namespace App\Filament\Resources\CryptoIncomingTransactions;

use App\Filament\Resources\CryptoIncomingTransactions\Pages\ListCryptoIncomingTransactions;
use App\Filament\Resources\CryptoIncomingTransactions\Pages\ViewCryptoIncomingTransaction;
use App\Filament\Resources\CryptoIncomingTransactions\Schemas\CryptoIncomingTransactionInfolist;
use App\Filament\Resources\CryptoIncomingTransactions\Tables\CryptoIncomingTransactionsTable;
use App\Models\CryptoIncomingTransaction;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class CryptoIncomingTransactionResource extends Resource
{
    protected static ?string $model = CryptoIncomingTransaction::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $navigationLabel = 'Входящие TX';

    protected static ?string $modelLabel = 'входящая транзакция';

    protected static ?string $pluralModelLabel = 'Входящие TX';

    protected static ?string $slug = 'crypto-incoming-transactions';

    protected static ?int $navigationSort = 36;

    public static function table(Table $table): Table
    {
        return CryptoIncomingTransactionsTable::configure($table);
    }

    public static function infolist(Schema $schema): Schema
    {
        return CryptoIncomingTransactionInfolist::configure($schema);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCryptoIncomingTransactions::route('/'),
            'view' => ViewCryptoIncomingTransaction::route('/{record}'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
