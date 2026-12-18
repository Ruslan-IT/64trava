<?php

namespace App\Console\Commands;

use App\Services\ManualCryptoInvoiceExpiryService;
use Illuminate\Console\Command;

class ExpireManualCryptoInvoicesCommand extends Command
{
    protected $signature = 'crypto:expire-invoices';

    protected $description = 'Expire unpaid pending manual BTC/USDT invoices after expires_at';

    public function handle(ManualCryptoInvoiceExpiryService $expiry): int
    {
        $stats = $expiry->expireDue();

        $this->info(sprintf(
            'expired=%d skipped=%d',
            $stats['expired'],
            $stats['skipped'],
        ));

        return self::SUCCESS;
    }
}
