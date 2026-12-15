<?php

namespace App\Console\Commands;

use App\Services\CryptoIncomingDetectionService;
use App\Services\CryptoIncomingMatcherService;
use Illuminate\Console\Command;

class DetectCryptoIncomingCommand extends Command
{
    protected $signature = 'crypto:detect-incoming
                            {asset=all : btc, usdt, or all}';

    protected $description = 'Detect incoming BTC/USDT deposits on shop wallet addresses (free APIs only)';

    public function handle(
        CryptoIncomingDetectionService $detector,
        CryptoIncomingMatcherService $matcher,
    ): int {
        $asset = strtolower((string) $this->argument('asset'));

        if (! in_array($asset, ['btc', 'usdt', 'all'], true)) {
            $this->error('Asset must be btc, usdt, or all.');

            return self::FAILURE;
        }

        $results = $detector->detect($asset);

        foreach ($results as $name => $stats) {
            $this->info(sprintf(
                '%s: created=%d updated=%d skipped=%d ignored_old=%d',
                strtoupper($name),
                $stats['created'],
                $stats['updated'],
                $stats['skipped'],
                $stats['ignored_old'] ?? 0,
            ));
        }

        // Default: always attempt matching after detection (no OrderPayment status changes).
        $matchStats = $matcher->matchPending($asset);
        $this->info(sprintf(
            'MATCH: matched=%d partial=%d over=%d late=%d ambiguous=%d skipped=%d',
            $matchStats['matched'],
            $matchStats['partial'],
            $matchStats['over'],
            $matchStats['late'],
            $matchStats['ambiguous'],
            $matchStats['skipped'],
        ));

        return self::SUCCESS;
    }
}
