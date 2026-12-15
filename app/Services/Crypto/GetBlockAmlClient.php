<?php

namespace App\Services\Crypto;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * GetBlock Crypto AML — documented tx screening only.
 *
 * @see https://docs.getblock.io/crypto-aml/run-check-via-api
 *
 * POST https://services.getblock.io/v1/aml/tx-check
 * Body: { "tx": "<hash>", "network": "btc"|"trx"|..., "asset": "btc"|"usdt"|... }
 * Auth: Authorization: Bearer <API key>
 */
class GetBlockAmlClient
{
    /**
     * @return array{
     *     ok: bool,
     *     http_status: int|null,
     *     risk_score: int|null,
     *     report_id: string|null,
     *     data: array<string, mixed>|null,
     *     error: string|null
     * }
     */
    public function checkTransaction(string $tx, string $network, string $asset): array
    {
        $token = trim((string) config('services.getblock_aml.api_token', ''));
        if ($token === '') {
            throw new RuntimeException('GetBlock AML API token is not configured.');
        }

        $base = rtrim((string) config('services.getblock_aml.base_url', 'https://services.getblock.io/v1/aml'), '/');
        $timeout = max(5, (int) config('services.getblock_aml.timeout', 30));

        $payload = [
            'tx' => $tx,
            'network' => strtolower($network),
            'asset' => strtolower($asset),
        ];

        try {
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->withToken($token)
                ->asJson()
                ->post($base.'/tx-check', $payload);
        } catch (ConnectionException $exception) {
            return [
                'ok' => false,
                'http_status' => null,
                'risk_score' => null,
                'report_id' => null,
                'data' => null,
                'error' => 'connection_timeout_or_network: '.$exception->getMessage(),
            ];
        }

        $status = $response->status();
        $json = $response->json();

        // Non-2xx: treat as not billed (docs: billed per successful check). Retryable.
        if (! $response->successful()) {
            $error = is_array($json) && is_string($json['error'] ?? null)
                ? (string) $json['error']
                : 'http_'.$status;

            return [
                'ok' => false,
                'http_status' => $status,
                'risk_score' => null,
                'report_id' => null,
                'data' => null,
                'error' => $error,
            ];
        }

        // HTTP 2xx: GetBlock may already have billed. Never return ok=false here —
        // missing/unusable payload becomes UNKNOWN (billed) upstream, not silent ERROR retry.
        if (! is_array($json)) {
            return [
                'ok' => true,
                'http_status' => $status,
                'risk_score' => null,
                'report_id' => null,
                'data' => null,
                'error' => 'invalid_json_body',
            ];
        }

        $data = $json['data'] ?? null;
        if (! is_array($data)) {
            return [
                'ok' => true,
                'http_status' => $status,
                'risk_score' => null,
                'report_id' => null,
                'data' => is_array($json) ? $json : null,
                'error' => 'missing_data_envelope',
            ];
        }

        // Prefer documented camelCase (schema 1.0); accept legacy snake_case.
        $risk = $data['riskScore'] ?? $data['risk_score'] ?? null;
        $riskScore = is_numeric($risk) ? (int) $risk : null;
        if ($riskScore !== null && ($riskScore < 0 || $riskScore > 100)) {
            $riskScore = null;
        }

        $reportId = null;
        foreach (['reportId', 'report_id', 'calculation_uid'] as $reportKey) {
            if (isset($data[$reportKey]) && is_string($data[$reportKey]) && $data[$reportKey] !== '') {
                $reportId = $data[$reportKey];
                break;
            }
        }

        return [
            'ok' => true,
            'http_status' => $status,
            'risk_score' => $riskScore,
            'report_id' => $reportId,
            'data' => $data,
            // Preserve parse hints when score is unusable but HTTP succeeded.
            'error' => $riskScore === null ? 'missing_or_invalid_riskScore' : null,
        ];
    }
}
