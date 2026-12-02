<?php

namespace App\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class FlowPayClient
{
    public function __construct(
        private readonly FlowPaySettingsService $settings,
    ) {}

    /**
     * Create a hosted checkout charge (omit pay_currency).
     *
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    public function createHostedCharge(
        float $amount,
        string $currency,
        string $orderId,
        array $metadata = [],
    ): array {
        if (! $this->settings->canCreatePayments()) {
            throw new RuntimeException($this->settings->unavailableReason());
        }

        $payload = [
            'amount' => $amount,
            'currency' => strtoupper($currency),
            'order_id' => $orderId,
        ];

        if ($metadata !== []) {
            $payload['metadata'] = $metadata;
        }

        try {
            $response = Http::baseUrl($this->settings->baseUrl())
                ->withToken($this->settings->apiKey())
                ->acceptJson()
                ->asJson()
                ->timeout($this->settings->timeout())
                ->post('/v1/charges', $payload)
                ->throw();
        } catch (RequestException $e) {
            Log::error('FlowPay create charge failed', [
                'order_id' => $orderId,
                'status' => $e->response?->status(),
                'body' => $e->response?->body(),
            ]);

            throw new RuntimeException('FlowPay не принял создание платежа.', 0, $e);
        }

        $charge = $response->json();

        if (! is_array($charge) || blank($charge['hosted_url'] ?? null) || blank($charge['id'] ?? null)) {
            Log::error('FlowPay create charge returned invalid payload', [
                'order_id' => $orderId,
                'body' => $charge,
            ]);

            throw new RuntimeException('FlowPay вернул ответ без hosted_url.');
        }

        return $charge;
    }

    /**
     * @return array<string, mixed>
     */
    public function getCharge(string $chargeId): array
    {
        if (! $this->settings->publicSettings()['has_api_key']) {
            throw new RuntimeException($this->settings->unavailableReason());
        }

        try {
            $response = Http::baseUrl($this->settings->baseUrl())
                ->withToken($this->settings->apiKey())
                ->acceptJson()
                ->timeout($this->settings->timeout())
                ->get('/v1/charges/'.$chargeId)
                ->throw();
        } catch (RequestException $e) {
            Log::error('FlowPay get charge failed', [
                'charge_id' => $chargeId,
                'status' => $e->response?->status(),
                'body' => $e->response?->body(),
            ]);

            throw new RuntimeException('Не удалось получить статус платежа FlowPay.', 0, $e);
        }

        $charge = $response->json();

        if (! is_array($charge)) {
            throw new RuntimeException('FlowPay вернул некорректный статус платежа.');
        }

        return $charge;
    }

    public function isConfigured(): bool
    {
        return $this->settings->canCreatePayments();
    }
}
