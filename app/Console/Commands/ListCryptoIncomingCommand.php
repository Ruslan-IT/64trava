<?php

namespace App\Console\Commands;

use App\Models\CryptoIncomingTransaction;
use Illuminate\Console\Command;

class ListCryptoIncomingCommand extends Command
{
    protected $signature = 'crypto:incoming-list
                            {--asset= : Filter by asset (btc|usdt)}
                            {--limit=50 : Max rows}';

    protected $description = 'List detected incoming crypto transactions';

    public function handle(): int
    {
        $query = CryptoIncomingTransaction::query()
            ->orderByDesc('detected_at')
            ->orderByDesc('id');

        $asset = strtolower(trim((string) $this->option('asset')));
        if (in_array($asset, ['btc', 'usdt'], true)) {
            $query->where('asset', $asset);
        }

        $limit = max(1, min(500, (int) $this->option('limit')));
        $rows = $query->limit($limit)->get();

        if ($rows->isEmpty()) {
            $this->warn('No incoming transactions stored yet.');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Asset', 'TXID', 'Amount', 'Match', 'AML', 'Band', 'Risk', 'Payment'],
            $rows->map(fn (CryptoIncomingTransaction $row) => [
                $row->id,
                strtoupper($row->asset),
                $row->txid,
                $row->amount,
                $row->match_status,
                $row->aml_status ?? 'none',
                $row->aml_provider_category ?? '—',
                $row->aml_risk_score ?? '—',
                $row->order_payment_id ?? '—',
            ])->all(),
        );

        return self::SUCCESS;
    }
}
