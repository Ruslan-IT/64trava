<?php

namespace App\Filament\Clusters\GeoDictionaries\Resources\Countries\Pages;

use App\Filament\Clusters\GeoDictionaries\Resources\Countries\CountryResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCountry extends CreateRecord
{
    protected static string $resource = CountryResource::class;
}
