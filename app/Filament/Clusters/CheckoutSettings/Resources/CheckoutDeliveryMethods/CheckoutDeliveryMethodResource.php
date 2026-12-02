<?php

namespace App\Filament\Clusters\CheckoutSettings\Resources\CheckoutDeliveryMethods;

use App\Filament\Clusters\CheckoutSettings\CheckoutSettingsCluster;
use App\Filament\Clusters\CheckoutSettings\Resources\CheckoutDeliveryMethods\Pages\CreateCheckoutDeliveryMethod;
use App\Filament\Clusters\CheckoutSettings\Resources\CheckoutDeliveryMethods\Pages\EditCheckoutDeliveryMethod;
use App\Filament\Clusters\CheckoutSettings\Resources\CheckoutDeliveryMethods\Pages\ListCheckoutDeliveryMethods;
use App\Filament\Clusters\CheckoutSettings\Resources\CheckoutDeliveryMethods\RelationManagers\FieldsRelationManager;
use App\Filament\Clusters\CheckoutSettings\Resources\CheckoutDeliveryMethods\Schemas\CheckoutDeliveryMethodForm;
use App\Filament\Clusters\CheckoutSettings\Resources\CheckoutDeliveryMethods\Tables\CheckoutDeliveryMethodsTable;
use App\Models\CheckoutDeliveryMethod;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class CheckoutDeliveryMethodResource extends Resource
{
    protected static ?string $model = CheckoutDeliveryMethod::class;

    protected static ?string $cluster = CheckoutSettingsCluster::class;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?string $navigationLabel = 'Варианты доставки';

    protected static ?string $modelLabel = 'вариант доставки';

    protected static ?string $pluralModelLabel = 'Варианты доставки';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return CheckoutDeliveryMethodForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CheckoutDeliveryMethodsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            FieldsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCheckoutDeliveryMethods::route('/'),
            'create' => CreateCheckoutDeliveryMethod::route('/create'),
            'edit' => EditCheckoutDeliveryMethod::route('/{record}/edit'),
        ];
    }
}
