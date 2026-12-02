<?php

namespace App\Filament\Clusters\CheckoutSettings\Resources\CheckoutDeliveryMethods\Pages;

use App\Filament\Clusters\CheckoutSettings\Resources\CheckoutDeliveryMethods\CheckoutDeliveryMethodResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCheckoutDeliveryMethod extends CreateRecord
{
    protected static string $resource = CheckoutDeliveryMethodResource::class;
}
