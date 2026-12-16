<?php

namespace App\Filament\Clusters\GeoDictionaries\Resources\Cities\Pages;

use App\Filament\Clusters\GeoDictionaries\Resources\Cities\CityResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCity extends CreateRecord
{
    protected static string $resource = CityResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['is_manual'] = true;

        return $data;
    }
}
