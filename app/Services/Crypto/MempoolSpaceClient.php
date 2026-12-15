<?php

namespace App\Services\Crypto;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class MempoolSpaceClient
{
    public function tipHeight(): int
    {
        $response = Http::timeout(20)
            ->acceptJson()
            ->get($this->baseUrl().'/api/blocks/tip/height');

        if (! $response->successful()) {
            throw new RuntimeException('mempool.space tip height HTTP '.$response->status());
        }

        $height = (int) $response->body();

        if ($height <= 0) {
            throw new RuntimeException('mempool.space returned an invalid tip height.');
        }

        return $height;
    }

    /**
     * Recent transactions that touch the address (mempool.space REST).
     *
     * @return list<array<string, mixed>>
     */
    public function addressTransactions(string $address): array
    {
        $address = trim($address);

        if ($address === '') {
            return [];
        }

        $response = Http::timeout(30)
            ->acceptJson()
            ->get($this->baseUrl().'/api/address/'.rawurlencode($address).'/txs');

        if (! $response->successful()) {
            throw new RuntimeException('mempool.space address txs HTTP '.$response->status());
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            throw new RuntimeException('mempool.space address txs returned invalid JSON.');
        }

        /** @var list<array<string, mixed>> $payload */
        return $payload;
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.mempool.base_url', 'https://mempool.space'), '/');
    }
}
