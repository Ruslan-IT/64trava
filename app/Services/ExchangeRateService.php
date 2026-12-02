<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ExchangeRateService
{
    /**
     * Official CBR USD rate via public JSON mirror of the daily bulletin.
     *
     * @return array{rate: float, source: string, fetched_at: \Illuminate\Support\Carbon}
     */
    public function usdRateFromRub(): array
    {
        $response = Http::timeout(10)
            ->acceptJson()
            ->get('https://www.cbr-xml-daily.ru/daily_json.js');

        if (! $response->successful()) {
            Log::error('CBR USD rate request failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new RuntimeException('Не удалось получить курс USD ЦБ РФ.');
        }

        $rate = (float) data_get($response->json(), 'Valute.USD.Value');

        if ($rate <= 0) {
            throw new RuntimeException('ЦБ РФ вернул некорректный курс USD.');
        }

        return [
            'rate' => $rate,
            'source' => 'cbr-xml-daily.ru',
            'fetched_at' => now(),
        ];
    }

    /**
     * Convert RUB amount to USD using live CBR rate.
     *
     * @return array{usd: float, rate: float, source: string, fetched_at: \Illuminate\Support\Carbon}
     */
    public function rubToUsd(float $amountRub): array
    {
        $fx = $this->usdRateFromRub();

        return [
            'usd' => round($amountRub / $fx['rate'], 2),
            'rate' => $fx['rate'],
            'source' => $fx['source'],
            'fetched_at' => $fx['fetched_at'],
        ];
    }
}
