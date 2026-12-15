<?php

namespace App\Console\Commands;

use App\Models\CryptoIncomingTransaction;
use App\Services\CryptoAmlCheckService;
use App\Support\CryptoAmlStatus;
use App\Support\GetBlockRiskBand;
use Illuminate\Console\Command;

/**
 * Explicit AML screening — never invoked by the free chain poller.
 * Real GetBlock calls are billed; use only when intentionally screening a TX.
 */
class CheckCryptoAmlCommand extends Command
{
    protected $signature = 'crypto:aml-check
                            {incoming_id : ID from crypto_incoming_transactions}
                            {--force : Re-run after a billed result (will bill again; requires confirmation)}';

    protected $description = 'Run GetBlock AML tx-check for one matched incoming crypto deposit (paid; not auto on poll)';

    public function handle(CryptoAmlCheckService $aml): int
    {
        $id = (int) $this->argument('incoming_id');
        $incoming = CryptoIncomingTransaction::query()->find($id);

        if ($incoming === null) {
            $this->error("Incoming transaction #{$id} not found.");

            return self::FAILURE;
        }

        if (! $incoming->isAssigned()) {
            $this->error('AML is allowed only for matched incoming transactions (order_payment_id set).');

            return self::FAILURE;
        }

        $force = (bool) $this->option('force');
        if ($force) {
            $this->warn('Force re-check may bill GetBlock again for this TXID.');
            if (! $this->confirm('Proceed with a paid re-check?', false)) {
                $this->info('Cancelled.');

                return self::SUCCESS;
            }
        }

        $result = $aml->checkIncoming($incoming, $force);

        $category = $result['provider_category'] ?? null;
        $categoryLabel = is_string($category) ? GetBlockRiskBand::label($category) : '—';

        $this->info(sprintf(
            'AML id=%d shop_status=%s provider_band=%s risk=%s billed=%s skipped=%s%s',
            $id,
            $result['status'],
            $categoryLabel,
            $result['risk_score'] === null ? '—' : (string) $result['risk_score'],
            $result['billed'] ? 'yes' : 'no',
            $result['skipped'] ? 'yes' : 'no',
            $result['message'] ? ' message='.$result['message'] : '',
        ));

        if ($result['status'] === CryptoAmlStatus::CLEAN) {
            $this->comment('Low band ≠ automatic safety. Manager confirmation is still required.');
        }

        $incoming->refresh();
        if ($incoming->explorerUrl()) {
            $this->line('Explorer: '.$incoming->explorerUrl());
        }

        return self::SUCCESS;
    }
}
