<?php

namespace App\Filament\Clusters\CheckoutSettings\Resources\CheckoutPaymentMethods\Pages;

use App\Filament\Clusters\CheckoutSettings\Resources\CheckoutPaymentMethods\CheckoutPaymentMethodResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCheckoutPaymentMethods extends ListRecords
{
    protected static string $resource = CheckoutPaymentMethodResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
