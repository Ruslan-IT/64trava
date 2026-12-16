<?php

namespace App\Filament\Clusters\GeoDictionaries\Resources\Regions\Pages;

use App\Filament\Clusters\GeoDictionaries\Resources\Regions\RegionResource;
use Filament\Resources\Pages\CreateRecord;

class CreateRegion extends CreateRecord
{
    protected static string $resource = RegionResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['is_manual'] = true;

        return $data;
    }
}
