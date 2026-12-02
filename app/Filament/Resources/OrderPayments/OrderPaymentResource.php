<?php

namespace App\Filament\Resources\OrderPayments;

use App\Filament\Resources\OrderPayments\Pages\ListOrderPayments;
use App\Filament\Resources\OrderPayments\Pages\ViewOrderPayment;
use App\Filament\Resources\OrderPayments\Schemas\OrderPaymentInfolist;
use App\Filament\Resources\OrderPayments\Tables\OrderPaymentsTable;
use App\Models\OrderPayment;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class OrderPaymentResource extends Resource
{
    protected static ?string $model = OrderPayment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static ?string $navigationLabel = 'Платежи';

    protected static ?string $modelLabel = 'платёж';

    protected static ?string $pluralModelLabel = 'Платежи';

    protected static ?string $slug = 'order-payments';

    protected static ?int $navigationSort = 35;

    protected static bool $shouldRegisterNavigation = false;

    public static function table(Table $table): Table
    {
        return OrderPaymentsTable::configure($table);
    }

    public static function infolist(Schema $schema): Schema
    {
        return OrderPaymentInfolist::configure($schema);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrderPayments::route('/'),
            'view' => ViewOrderPayment::route('/{record}'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
