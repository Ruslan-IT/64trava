<?php

namespace App\Filament\Clusters\GeoDictionaries;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Support\Icons\Heroicon;

class GeoDictionariesCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static string|\UnitEnum|null $navigationGroup = 'Настройки';

    protected static ?string $navigationLabel = 'Справочники адресов';

    protected static ?string $clusterBreadcrumb = 'Справочники адресов';

    protected static ?string $slug = 'geo-dictionaries';

    protected static ?int $navigationSort = 46;
}
