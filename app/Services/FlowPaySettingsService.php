<?php

namespace App\Services;

use App\Models\PaymentGatewaySetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;
use Throwable;

class FlowPaySettingsService
{
    public const CACHE_KEY = 'payment_gateway_settings.flowpay';

    public const FX_MODE_AUTO = 'auto';

    public const FX_MODE_MANUAL = 'manual';

    /**
     * Cached public settings (no decrypted secrets).
     *
     * @return array{
     *     is_enabled: bool,
     *     base_url: string,
     *     charge_currency: string,
     *     timeout: int,
     *     has_api_key: bool,
     *     has_webhook_secret: bool,
     *     fx_mode: string,
     *     fx_manual_rate: float|null,
     *     fx_markup_percent: float,
     *     fx_max_stale_hours: int,
     *     fx_auto_rate: float|null,
     *     fx_auto_source: string|null,
     *     fx_auto_fetched_at: string|null
     * }
     */
    public function publicSettings(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addHour(), function (): array {
            $record = $this->record();
            $meta = is_array($record?->meta) ? $record->meta : [];

            $manualRate = data_get($meta, 'fx_manual_rate');
            $autoRate = data_get($meta, 'fx_auto_rate');

            return [
                'is_enabled' => (bool) ($record?->is_enabled ?? false),
                'base_url' => rtrim((string) ($record?->base_url ?: config('flowpay.default_base_url', 'https://flowpay.network')), '/'),
                'charge_currency' => strtoupper((string) data_get($meta, 'charge_currency', config('flowpay.default_charge_currency', 'USD'))),
                'timeout' => (int) data_get($meta, 'timeout', config('flowpay.default_timeout', 20)),
                'has_api_key' => filled($record?->api_key_encrypted),
                'has_webhook_secret' => filled($record?->webhook_secret_encrypted),
                'fx_mode' => $this->normalizeFxMode((string) data_get($meta, 'fx_mode', self::FX_MODE_AUTO)),
                'fx_manual_rate' => is_numeric($manualRate) ? (float) $manualRate : null,
                'fx_markup_percent' => max(0, (float) data_get($meta, 'fx_markup_percent', 0)),
                'fx_max_stale_hours' => max(1, (int) data_get($meta, 'fx_max_stale_hours', config('exchange.max_stale_hours', 48))),
                'fx_auto_rate' => is_numeric($autoRate) ? (float) $autoRate : null,
                'fx_auto_source' => filled(data_get($meta, 'fx_auto_source')) ? (string) data_get($meta, 'fx_auto_source') : null,
                'fx_auto_fetched_at' => filled(data_get($meta, 'fx_auto_fetched_at')) ? (string) data_get($meta, 'fx_auto_fetched_at') : null,
            ];
        });
    }

    public function isEnabled(): bool
    {
        return $this->publicSettings()['is_enabled'];
    }

    public function canCreatePayments(): bool
    {
        $settings = $this->publicSettings();

        return $settings['is_enabled'] && $settings['has_api_key'];
    }

    public function baseUrl(): string
    {
        return $this->publicSettings()['base_url'];
    }

    public function chargeCurrency(): string
    {
        return $this->publicSettings()['charge_currency'];
    }

    public function timeout(): int
    {
        return max(1, $this->publicSettings()['timeout']);
    }

    public function fxMode(): string
    {
        return $this->publicSettings()['fx_mode'];
    }

    public function fxMarkupPercent(): float
    {
        return $this->publicSettings()['fx_markup_percent'];
    }

    public function fxMaxStaleHours(): int
    {
        return $this->publicSettings()['fx_max_stale_hours'];
    }

    public function fxManualRate(): ?float
    {
        return $this->publicSettings()['fx_manual_rate'];
    }

    /**
     * @return array{rate: float, source: string, fetched_at: Carbon}|null
     */
    public function fxAutoRateSnapshot(): ?array
    {
        $settings = $this->publicSettings();

        if (! is_numeric($settings['fx_auto_rate']) || (float) $settings['fx_auto_rate'] <= 0) {
            return null;
        }

        if (! filled($settings['fx_auto_fetched_at'])) {
            return null;
        }

        try {
            $fetchedAt = Carbon::parse((string) $settings['fx_auto_fetched_at']);
        } catch (Throwable) {
            return null;
        }

        return [
            'rate' => (float) $settings['fx_auto_rate'],
            'source' => (string) ($settings['fx_auto_source'] ?: 'cbr-xml-daily.ru'),
            'fetched_at' => $fetchedAt,
        ];
    }

    public function apiKey(): string
    {
        $encrypted = $this->record()?->api_key_encrypted;

        if (! filled($encrypted)) {
            throw new RuntimeException('FlowPay API key is not configured.');
        }

        return $this->decryptSecret((string) $encrypted);
    }

    public function webhookSecret(): string
    {
        $encrypted = $this->record()?->webhook_secret_encrypted;

        if (! filled($encrypted)) {
            throw new RuntimeException('FlowPay webhook secret is not configured.');
        }

        return $this->decryptSecret((string) $encrypted);
    }

    public function hasWebhookSecret(): bool
    {
        return $this->publicSettings()['has_webhook_secret'];
    }

    /**
     * @param  array{
     *     is_enabled?: bool,
     *     base_url?: string|null,
     *     api_key?: string|null,
     *     webhook_secret?: string|null,
     *     charge_currency?: string|null,
     *     timeout?: int|null,
     *     fx_mode?: string|null,
     *     fx_manual_rate?: float|int|string|null,
     *     fx_markup_percent?: float|int|string|null,
     *     fx_max_stale_hours?: int|string|null
     * }  $input
     */
    public function update(array $input): PaymentGatewaySetting
    {
        $record = PaymentGatewaySetting::query()->firstOrNew([
            'gateway' => PaymentGatewaySetting::GATEWAY_FLOWPAY,
        ]);

        $record->is_enabled = (bool) ($input['is_enabled'] ?? false);
        $record->base_url = rtrim((string) ($input['base_url'] ?: 'https://flowpay.network'), '/');

        $meta = is_array($record->meta) ? $record->meta : [];
        $meta['charge_currency'] = strtoupper((string) ($input['charge_currency'] ?? $meta['charge_currency'] ?? 'USD'));
        $meta['timeout'] = (int) ($input['timeout'] ?? $meta['timeout'] ?? 20);

        if (array_key_exists('fx_mode', $input)) {
            $meta['fx_mode'] = $this->normalizeFxMode((string) ($input['fx_mode'] ?? self::FX_MODE_AUTO));
        }

        if (array_key_exists('fx_markup_percent', $input)) {
            $meta['fx_markup_percent'] = max(0, (float) $input['fx_markup_percent']);
        }

        if (array_key_exists('fx_max_stale_hours', $input)) {
            $meta['fx_max_stale_hours'] = max(1, (int) $input['fx_max_stale_hours']);
        }

        if (array_key_exists('fx_manual_rate', $input)) {
            $manual = $input['fx_manual_rate'];
            if ($manual === null || $manual === '') {
                $meta['fx_manual_rate'] = null;
            } else {
                $manualRate = (float) $manual;
                if ($manualRate <= 0) {
                    throw new RuntimeException('Ручной курс USD/RUB должен быть больше нуля.');
                }
                $meta['fx_manual_rate'] = $manualRate;
                $meta['fx_manual_updated_at'] = now()->toIso8601String();
            }
        }

        $mode = $this->normalizeFxMode((string) ($meta['fx_mode'] ?? self::FX_MODE_AUTO));
        if ($mode === self::FX_MODE_MANUAL && (! is_numeric($meta['fx_manual_rate'] ?? null) || (float) $meta['fx_manual_rate'] <= 0)) {
            throw new RuntimeException('Для ручного режима укажите положительный курс USD/RUB.');
        }

        $record->meta = $meta;

        $apiKey = trim((string) ($input['api_key'] ?? ''));
        if ($apiKey !== '') {
            $record->api_key_encrypted = Crypt::encryptString($apiKey);
        }

        $webhookSecret = trim((string) ($input['webhook_secret'] ?? ''));
        if ($webhookSecret !== '') {
            $record->webhook_secret_encrypted = Crypt::encryptString($webhookSecret);
        }

        $record->save();

        $this->forgetCache();

        return $record->fresh();
    }

    /**
     * Persist last successful CBR rate into FlowPay settings meta (does not touch secrets or manual rate).
     */
    public function storeAutoRate(float $rate, string $source, Carbon $fetchedAt): void
    {
        if ($rate <= 0) {
            return;
        }

        $record = PaymentGatewaySetting::query()->firstOrNew([
            'gateway' => PaymentGatewaySetting::GATEWAY_FLOWPAY,
        ]);

        $meta = is_array($record->meta) ? $record->meta : [];
        $meta['fx_auto_rate'] = $rate;
        $meta['fx_auto_source'] = $source;
        $meta['fx_auto_fetched_at'] = $fetchedAt->toIso8601String();
        $record->meta = $meta;

        if (! $record->exists && blank($record->base_url)) {
            $record->base_url = 'https://flowpay.network';
            $record->is_enabled = false;
        }

        $record->save();
        $this->forgetCache();
    }

    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function unavailableReason(): string
    {
        $settings = $this->publicSettings();

        if (! $settings['is_enabled']) {
            return 'Криптовалютная оплата FlowPay временно отключена.';
        }

        if (! $settings['has_api_key']) {
            return 'Криптовалютная оплата FlowPay не настроена: отсутствует API Key.';
        }

        return 'Криптовалютная оплата FlowPay недоступна.';
    }

    private function normalizeFxMode(string $mode): string
    {
        return $mode === self::FX_MODE_MANUAL ? self::FX_MODE_MANUAL : self::FX_MODE_AUTO;
    }

    private function record(): ?PaymentGatewaySetting
    {
        return PaymentGatewaySetting::query()
            ->where('gateway', PaymentGatewaySetting::GATEWAY_FLOWPAY)
            ->first();
    }

    private function decryptSecret(string $encrypted): string
    {
        try {
            return Crypt::decryptString($encrypted);
        } catch (Throwable $e) {
            throw new RuntimeException('Не удалось расшифровать секрет FlowPay.', 0, $e);
        }
    }
}
