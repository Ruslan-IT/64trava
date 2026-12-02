<?php

namespace App\Filament\Clusters\CheckoutSettings\Resources\CheckoutDeliveryMethods\Pages;

use App\Filament\Clusters\CheckoutSettings\Resources\CheckoutDeliveryMethods\CheckoutDeliveryMethodResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCheckoutDeliveryMethods extends ListRecords
{
    protected static string $resource = CheckoutDeliveryMethodResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
