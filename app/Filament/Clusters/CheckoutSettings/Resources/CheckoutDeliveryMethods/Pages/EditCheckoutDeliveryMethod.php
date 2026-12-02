<?php

namespace App\Filament\Clusters\CheckoutSettings\Resources\CheckoutDeliveryMethods\Pages;

use App\Filament\Clusters\CheckoutSettings\Resources\CheckoutDeliveryMethods\CheckoutDeliveryMethodResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCheckoutDeliveryMethod extends EditRecord
{
    protected static string $resource = CheckoutDeliveryMethodResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
