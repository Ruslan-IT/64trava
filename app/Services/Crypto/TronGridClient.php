<?php

namespace App\Services\Crypto;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class TronGridClient
{
    public const USDT_TRC20_CONTRACT = 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t';

    /**
     * Incoming TRC-20 transfers to the address for the given contract.
     *
     * @return list<array<string, mixed>>
     */
    public function incomingTrc20Transfers(string $address, string $contractAddress = self::USDT_TRC20_CONTRACT): array
    {
        $address = trim($address);

        if ($address === '') {
            return [];
        }

        $query = [
            'only_to' => 'true',
            'only_confirmed' => 'true',
            'limit' => 50,
            'contract_address' => $contractAddress,
        ];

        $request = Http::timeout(30)->acceptJson();

        $apiKey = trim((string) config('services.trongrid.api_key', ''));
        if ($apiKey !== '') {
            $request = $request->withHeaders([
                'TRON-PRO-API-KEY' => $apiKey,
            ]);
        }

        $response = $request->get(
            $this->baseUrl().'/v1/accounts/'.rawurlencode($address).'/transactions/trc20',
            $query,
        );

        if (! $response->successful()) {
            throw new RuntimeException('TronGrid TRC-20 txs HTTP '.$response->status());
        }

        $payload = $response->json();
        $rows = is_array($payload) ? ($payload['data'] ?? null) : null;

        if (! is_array($rows)) {
            throw new RuntimeException('TronGrid TRC-20 txs returned invalid JSON.');
        }

        /** @var list<array<string, mixed>> $rows */
        return $rows;
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.trongrid.base_url', 'https://api.trongrid.io'), '/');
    }
}
