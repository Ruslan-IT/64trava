<?php

namespace App\Filament\Clusters\PaymentGateways;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Support\Icons\Heroicon;

class PaymentGatewaysCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyDollar;

    protected static string|\UnitEnum|null $navigationGroup = 'Настройки';

    protected static ?string $navigationLabel = 'Платёжные системы';

    protected static ?string $clusterBreadcrumb = 'Платёжные системы';

    protected static ?string $slug = 'payment-gateways';

    protected static ?int $navigationSort = 45;
}
