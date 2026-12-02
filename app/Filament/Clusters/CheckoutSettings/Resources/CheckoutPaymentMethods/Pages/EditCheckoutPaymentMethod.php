<?php

namespace App\Filament\Clusters\CheckoutSettings\Resources\CheckoutPaymentMethods\Pages;

use App\Filament\Clusters\CheckoutSettings\Resources\CheckoutPaymentMethods\CheckoutPaymentMethodResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCheckoutPaymentMethod extends EditRecord
{
    protected static string $resource = CheckoutPaymentMethodResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}