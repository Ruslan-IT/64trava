<?php

namespace App\Filament\Clusters\CheckoutSettings\Resources\CheckoutPaymentMethods\Pages;

use App\Filament\Clusters\CheckoutSettings\Resources\CheckoutPaymentMethods\CheckoutPaymentMethodResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCheckoutPaymentMethod extends CreateRecord
{
    protected static string $resource = CheckoutPaymentMethodResource::class;
}
