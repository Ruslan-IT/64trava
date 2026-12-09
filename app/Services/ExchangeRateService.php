<?php

namespace App\Services;

use App\Exceptions\ExchangeRateException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class ExchangeRateService
{
    public function __construct(
        private readonly FlowPaySettingsService $flowPaySettings,
    ) {}

    /**
     * Resolve USD/RUB rate for FlowPay conversion (manual or auto+CBR with markup).
     *
     * @return array{
     *     rate: float,
     *     base_rate: float,
     *     markup_percent: float,
     *     source: string,
     *     fetched_at: Carbon,
     *     mode: string
     * }
     */
    public function usdRateFromRub(): array
    {
        $settings = $this->flowPaySettings->publicSettings();
        $markup = max(0, (float) $settings['fx_markup_percent']);

        if ($settings['fx_mode'] === FlowPaySettingsService::FX_MODE_MANUAL) {
            $manual = $settings['fx_manual_rate'];

            if (! is_numeric($manual) || (float) $manual <= 0) {
                throw ExchangeRateException::unavailable();
            }

            $base = (float) $manual;
            $effective = $this->applyMarkup($base, $markup);

            return [
                'rate' => $effective,
                'base_rate' => $base,
                'markup_percent' => $markup,
                'source' => $markup > 0
                    ? 'manual +'.$this->formatMarkup($markup).'%'
                    : 'manual',
                'fetched_at' => now(),
                'mode' => FlowPaySettingsService::FX_MODE_MANUAL,
            ];
        }

        $baseSnapshot = $this->resolveAutoBaseRate();
        $effective = $this->applyMarkup($baseSnapshot['rate'], $markup);
        $source = $baseSnapshot['source'];

        if ($markup > 0) {
            $source .= ' +'.$this->formatMarkup($markup).'%';
        }

        return [
            'rate' => $effective,
            'base_rate' => $baseSnapshot['rate'],
            'markup_percent' => $markup,
            'source' => $source,
            'fetched_at' => $baseSnapshot['fetched_at'],
            'mode' => FlowPaySettingsService::FX_MODE_AUTO,
        ];
    }

    /**
     * Convert RUB amount to USD using configured rate policy.
     *
     * @return array{
     *     usd: float,
     *     rate: float,
     *     base_rate: float,
     *     markup_percent: float,
     *     source: string,
     *     fetched_at: Carbon,
     *     mode: string
     * }
     */
    public function rubToUsd(float $amountRub): array
    {
        $fx = $this->usdRateFromRub();

        return [
            'usd' => round($amountRub / $fx['rate'], 2),
            'rate' => $fx['rate'],
            'base_rate' => $fx['base_rate'],
            'markup_percent' => $fx['markup_percent'],
            'source' => $fx['source'],
            'fetched_at' => $fx['fetched_at'],
            'mode' => $fx['mode'],
        ];
    }

    /**
     * Force-refresh CBR rate into FlowPay settings (admin action). Ignores manual mode.
     *
     * @return array{rate: float, source: string, fetched_at: Carbon}
     */
    public function refreshAutoRateFromCbr(): array
    {
        $live = $this->fetchLiveCbrRate();

        if ($live === null) {
            throw ExchangeRateException::unavailable();
        }

        $this->persistAutoRate($live);

        return $live;
    }

    /**
     * @return array{rate: float, source: string, fetched_at: Carbon}
     */
    private function resolveAutoBaseRate(): array
    {
        $live = $this->fetchLiveCbrRate();

        if ($live !== null) {
            $this->persistAutoRate($live);

            return $live;
        }

        $stored = $this->flowPaySettings->fxAutoRateSnapshot() ?? $this->readLegacyFileRate();

        if ($stored === null) {
            Log::error('Exchange rate unavailable: CBR failed and no stored rate');

            throw ExchangeRateException::unavailable();
        }

        $maxAgeHours = $this->flowPaySettings->fxMaxStaleHours();
        $ageHours = $stored['fetched_at']->diffInHours(now(), absolute: true);

        if ($ageHours > $maxAgeHours) {
            Log::error('Exchange rate stale: CBR failed and stored rate is too old', [
                'fetched_at' => $stored['fetched_at']->toIso8601String(),
                'age_hours' => $ageHours,
                'max_stale_hours' => $maxAgeHours,
            ]);

            throw ExchangeRateException::stale();
        }

        Log::warning('Exchange rate fallback: using stored USD/RUB rate after CBR failure', [
            'rate' => $stored['rate'],
            'fetched_at' => $stored['fetched_at']->toIso8601String(),
            'age_hours' => $ageHours,
            'source' => $stored['source'],
        ]);

        return [
            'rate' => $stored['rate'],
            'source' => str_contains($stored['source'], '(cached)')
                ? $stored['source']
                : $stored['source'].' (cached)',
            'fetched_at' => $stored['fetched_at'],
        ];
    }

    /**
     * @return array{rate: float, source: string, fetched_at: Carbon}|null
     */
    private function fetchLiveCbrRate(): ?array
    {
        $url = (string) config('exchange.cbr_url', 'https://www.cbr-xml-daily.ru/daily_json.js');
        $timeout = max(1, (int) config('exchange.timeout', 5));
        $attempts = max(1, (int) config('exchange.attempts', 2));
        $sleepMs = max(0, (int) config('exchange.retry_sleep_ms', 250));

        $lastError = null;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                $response = Http::timeout($timeout)
                    ->acceptJson()
                    ->get($url);

                if (! $response->successful()) {
                    $lastError = 'HTTP '.$response->status();
                    Log::warning('CBR USD rate request failed', [
                        'attempt' => $attempt,
                        'status' => $response->status(),
                        'body' => mb_substr((string) $response->body(), 0, 500),
                    ]);
                } else {
                    $rate = (float) data_get($response->json(), 'Valute.USD.Value');

                    if ($rate <= 0) {
                        Log::error('CBR USD rate invalid payload', [
                            'attempt' => $attempt,
                            'rate' => $rate,
                        ]);

                        throw ExchangeRateException::invalid();
                    }

                    return [
                        'rate' => $rate,
                        'source' => 'cbr-xml-daily.ru',
                        'fetched_at' => now(),
                    ];
                }
            } catch (ExchangeRateException $e) {
                throw $e;
            } catch (ConnectionException $e) {
                $lastError = $e->getMessage();
                Log::warning('CBR USD rate connection error', [
                    'attempt' => $attempt,
                    'message' => $e->getMessage(),
                ]);
            } catch (Throwable $e) {
                $lastError = $e->getMessage();
                Log::warning('CBR USD rate unexpected error', [
                    'attempt' => $attempt,
                    'message' => $e->getMessage(),
                ]);
            }

            if ($attempt < $attempts && $sleepMs > 0) {
                usleep($sleepMs * 1000);
            }
        }

        Log::error('CBR USD rate exhausted attempts', [
            'attempts' => $attempts,
            'last_error' => $lastError,
        ]);

        return null;
    }

    /**
     * @param  array{rate: float, source: string, fetched_at: Carbon}  $rate
     */
    private function persistAutoRate(array $rate): void
    {
        $this->flowPaySettings->storeAutoRate(
            $rate['rate'],
            $rate['source'],
            $rate['fetched_at'],
        );

        // Keep legacy file mirror for backward compatibility / ops.
        $this->persistLegacyFileRate($rate);
    }

    /**
     * @param  array{rate: float, source: string, fetched_at: Carbon}  $rate
     */
    private function persistLegacyFileRate(array $rate): void
    {
        $path = $this->legacyStoragePath();
        $dir = dirname($path);

        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        try {
            file_put_contents(
                $path,
                json_encode([
                    'rate' => $rate['rate'],
                    'source' => $rate['source'],
                    'fetched_at' => $rate['fetched_at']->toIso8601String(),
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                LOCK_EX
            );
        } catch (Throwable $e) {
            Log::warning('Failed to persist legacy USD/RUB exchange rate file', [
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return array{rate: float, source: string, fetched_at: Carbon}|null
     */
    private function readLegacyFileRate(): ?array
    {
        $path = $this->legacyStoragePath();

        if (! is_file($path)) {
            return null;
        }

        try {
            $raw = file_get_contents($path);

            if ($raw === false || $raw === '') {
                return null;
            }

            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            $rate = (float) ($data['rate'] ?? 0);
            $fetchedRaw = (string) ($data['fetched_at'] ?? '');

            if ($rate <= 0 || $fetchedRaw === '') {
                return null;
            }

            return [
                'rate' => $rate,
                'source' => (string) ($data['source'] ?? 'cbr-xml-daily.ru'),
                'fetched_at' => Carbon::parse($fetchedRaw),
            ];
        } catch (Throwable) {
            return null;
        }
    }

    private function applyMarkup(float $baseRate, float $markupPercent): float
    {
        if ($markupPercent <= 0) {
            return round($baseRate, 6);
        }

        return round($baseRate * (1 + ($markupPercent / 100)), 6);
    }

    private function formatMarkup(float $markupPercent): string
    {
        $formatted = rtrim(rtrim(number_format($markupPercent, 2, '.', ''), '0'), '.');

        return $formatted === '' ? '0' : $formatted;
    }

    private function legacyStoragePath(): string
    {
        $relative = (string) config('exchange.storage_relative', 'exchange/usd_cbr.json');

        return storage_path('app/'.ltrim($relative, '/\\'));
    }
}
