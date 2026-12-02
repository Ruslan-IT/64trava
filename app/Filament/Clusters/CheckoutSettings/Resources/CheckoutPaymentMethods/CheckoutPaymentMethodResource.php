<?php

namespace App\Filament\Clusters\CheckoutSettings\Resources\CheckoutPaymentMethods;

use App\Filament\Clusters\CheckoutSettings\CheckoutSettingsCluster;
use App\Filament\Clusters\CheckoutSettings\Resources\CheckoutPaymentMethods\Pages\CreateCheckoutPaymentMethod;
use App\Filament\Clusters\CheckoutSettings\Resources\CheckoutPaymentMethods\Pages\EditCheckoutPaymentMethod;
use App\Filament\Clusters\CheckoutSettings\Resources\CheckoutPaymentMethods\Pages\ListCheckoutPaymentMethods;
use App\Filament\Clusters\CheckoutSettings\Resources\CheckoutPaymentMethods\Schemas\CheckoutPaymentMethodForm;
use App\Filament\Clusters\CheckoutSettings\Resources\CheckoutPaymentMethods\Tables\CheckoutPaymentMethodsTable;
use App\Models\CheckoutPaymentMethod;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class CheckoutPaymentMethodResource extends Resource
{
    protected static ?string $model = CheckoutPaymentMethod::class;

    protected static ?string $cluster = CheckoutSettingsCluster::class;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $navigationLabel = 'Способы оплаты';

    protected static ?string $modelLabel = 'способ оплаты';

    protected static ?string $pluralModelLabel = 'Способы оплаты';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return CheckoutPaymentMethodForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CheckoutPaymentMethodsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCheckoutPaymentMethods::route('/'),
            'create' => CreateCheckoutPaymentMethod::route('/create'),
            'edit' => EditCheckoutPaymentMethod::route('/{record}/edit'),
        ];
    }
}
