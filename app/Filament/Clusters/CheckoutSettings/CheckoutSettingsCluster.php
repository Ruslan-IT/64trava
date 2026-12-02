<?php

namespace App\Filament\Clusters\CheckoutSettings;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Support\Icons\Heroicon;

class CheckoutSettingsCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $navigationLabel = 'Настройки оформления заказа';

    protected static ?string $clusterBreadcrumb = 'Оформление заказа';

    protected static ?int $navigationSort = 40;
}
