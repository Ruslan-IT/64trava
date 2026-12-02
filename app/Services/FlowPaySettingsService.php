<?php

namespace App\Services;

use App\Models\PaymentGatewaySetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;
use Throwable;

class FlowPaySettingsService
{
    public const CACHE_KEY = 'payment_gateway_settings.flowpay';

    /**
     * Cached public settings (no decrypted secrets).
     *
     * @return array{
     *     is_enabled: bool,
     *     base_url: string,
     *     charge_currency: string,
     *     timeout: int,
     *     has_api_key: bool,
     *     has_webhook_secret: bool
     * }
     */
    public function publicSettings(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addHour(), function (): array {
            $record = $this->record();

            return [
                'is_enabled' => (bool) ($record?->is_enabled ?? false),
                'base_url' => rtrim((string) ($record?->base_url ?: config('flowpay.default_base_url', 'https://flowpay.network')), '/'),
                'charge_currency' => strtoupper((string) data_get($record?->meta, 'charge_currency', config('flowpay.default_charge_currency', 'USD'))),
                'timeout' => (int) data_get($record?->meta, 'timeout', config('flowpay.default_timeout', 20)),
                'has_api_key' => filled($record?->api_key_encrypted),
                'has_webhook_secret' => filled($record?->webhook_secret_encrypted),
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
     *     timeout?: int|null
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
