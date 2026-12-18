<?php

namespace App\Filament\Resources\CryptoIncomingTransactions\Pages;

use App\Filament\Resources\CryptoIncomingTransactions\CryptoIncomingTransactionResource;
use Filament\Resources\Pages\ListRecords;

class ListCryptoIncomingTransactions extends ListRecords
{
    protected static string $resource = CryptoIncomingTransactionResource::class;
}
