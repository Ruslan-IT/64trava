<?php

namespace App\Services\Crypto;

use App\Support\GetBlockAmlError;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * GetBlock Crypto AML — REST screening API only.
 *
 * Base: https://services.getblock.io/v1/aml
 * Auth: Authorization: Bearer <API key>
 *
 * @see https://docs.getblock.dev/crypto-aml/run-check-via-api/
 * @see https://docs.getblock.dev/crypto-aml/overview/
 */
class GetBlockAmlClient
{
    public const USAGE_CACHE_KEY = 'getblock_aml_usage_snapshot';

    /**
     * POST /tx-check — billed per successful response.
     *
     * @return array{
     *     ok: bool,
     *     http_status: int|null,
     *     risk_score: int|null,
     *     report_id: string|null,
     *     data: array<string, mixed>|null,
     *     error: string|null,
     *     error_code: string|null
     * }
     */
    public function checkTransaction(string $tx, string $network, string $asset): array
    {
        $token = $this->requireToken();
        $base = $this->baseUrl();
        $timeout = $this->timeout();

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
                'error_code' => GetBlockAmlError::CONNECTION,
            ];
        }

        return $this->parseTxCheckResponse($response->status(), $response->successful(), $response->json());
    }

    /**
     * GET /usage — free, does not consume checks.
     *
     * @return array{
     *     ok: bool,
     *     http_status: int|null,
     *     granted_units: int|null,
     *     remaining_units: int|null,
     *     reserved_units: int|null,
     *     meter: string|null,
     *     data: array<string, mixed>|null,
     *     error: string|null,
     *     error_code: string|null,
     *     fetched_at: string|null
     * }
     */
    public function usage(): array
    {
        $token = trim((string) config('services.getblock_aml.api_token', ''));
        if ($token === '') {
            return [
                'ok' => false,
                'http_status' => null,
                'granted_units' => null,
                'remaining_units' => null,
                'reserved_units' => null,
                'meter' => null,
                'data' => null,
                'error' => 'GETBLOCK_AML_API_TOKEN is not configured',
                'error_code' => GetBlockAmlError::MISSING_TOKEN,
                'fetched_at' => null,
            ];
        }

        $base = $this->baseUrl();
        $timeout = $this->timeout();

        try {
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->withToken($token)
                ->get($base.'/usage');
        } catch (ConnectionException $exception) {
            return [
                'ok' => false,
                'http_status' => null,
                'granted_units' => null,
                'remaining_units' => null,
                'reserved_units' => null,
                'meter' => null,
                'data' => null,
                'error' => 'connection_timeout_or_network: '.$exception->getMessage(),
                'error_code' => GetBlockAmlError::CONNECTION,
                'fetched_at' => null,
            ];
        }

        $status = $response->status();
        $json = $response->json();
        $providerError = is_array($json) && is_string($json['error'] ?? null)
            ? (string) $json['error']
            : null;

        if (! $response->successful()) {
            return [
                'ok' => false,
                'http_status' => $status,
                'granted_units' => null,
                'remaining_units' => null,
                'reserved_units' => null,
                'meter' => null,
                'data' => is_array($json) ? $json : null,
                'error' => $providerError ?? ('http_'.$status),
                'error_code' => GetBlockAmlError::classify($status, $providerError),
                'fetched_at' => null,
            ];
        }

        if (! is_array($json) || ! is_array($json['data'] ?? null)) {
            return [
                'ok' => false,
                'http_status' => $status,
                'granted_units' => null,
                'remaining_units' => null,
                'reserved_units' => null,
                'meter' => null,
                'data' => is_array($json) ? $json : null,
                'error' => 'missing_data_envelope',
                'error_code' => GetBlockAmlError::MISSING_DATA,
                'fetched_at' => null,
            ];
        }

        /** @var array<string, mixed> $data */
        $data = $json['data'];
        $fetchedAt = now()->toIso8601String();

        $snapshot = [
            'ok' => true,
            'http_status' => $status,
            'granted_units' => $this->nullableInt($data['granted_units'] ?? null),
            'remaining_units' => $this->nullableInt($data['remaining_units'] ?? null),
            'reserved_units' => $this->nullableInt($data['reserved_units'] ?? null),
            'meter' => is_string($data['meter'] ?? null) ? (string) $data['meter'] : null,
            'data' => $data,
            'error' => null,
            'error_code' => null,
            'fetched_at' => $fetchedAt,
        ];

        Cache::put(self::USAGE_CACHE_KEY, $snapshot, now()->addMinutes(5));

        return $snapshot;
    }

    /**
     * Usage snapshot for admin UI (cache-aware; no invented balance on failure).
     *
     * @return array{
     *     ok: bool,
     *     remaining_units: int|null,
     *     granted_units: int|null,
     *     reserved_units: int|null,
     *     fetched_at: string|null,
     *     error: string|null,
     *     error_code: string|null,
     *     stale: bool
     * }
     */
    public function usageForDisplay(bool $forceRefresh = false): array
    {
        if (! $forceRefresh) {
            $cached = Cache::get(self::USAGE_CACHE_KEY);
            if (is_array($cached) && ($cached['ok'] ?? false) === true) {
                return [
                    'ok' => true,
                    'remaining_units' => $cached['remaining_units'] ?? null,
                    'granted_units' => $cached['granted_units'] ?? null,
                    'reserved_units' => $cached['reserved_units'] ?? null,
                    'fetched_at' => $cached['fetched_at'] ?? null,
                    'error' => null,
                    'error_code' => null,
                    'stale' => false,
                ];
            }
        }

        $fresh = $this->usage();
        if ($fresh['ok']) {
            return [
                'ok' => true,
                'remaining_units' => $fresh['remaining_units'],
                'granted_units' => $fresh['granted_units'],
                'reserved_units' => $fresh['reserved_units'],
                'fetched_at' => $fresh['fetched_at'],
                'error' => null,
                'error_code' => null,
                'stale' => false,
            ];
        }

        $cached = Cache::get(self::USAGE_CACHE_KEY);
        if (is_array($cached) && ($cached['ok'] ?? false) === true) {
            return [
                'ok' => false,
                'remaining_units' => null,
                'granted_units' => null,
                'reserved_units' => null,
                'fetched_at' => $cached['fetched_at'] ?? null,
                'error' => $fresh['error'] ?? 'usage_unavailable',
                'error_code' => $fresh['error_code'] ?? GetBlockAmlError::UNKNOWN,
                'stale' => true,
            ];
        }

        return [
            'ok' => false,
            'remaining_units' => null,
            'granted_units' => null,
            'reserved_units' => null,
            'fetched_at' => null,
            'error' => $fresh['error'] ?? 'usage_unavailable',
            'error_code' => $fresh['error_code'] ?? GetBlockAmlError::UNKNOWN,
            'stale' => false,
        ];
    }

    /**
     * @param  mixed  $json
     * @return array{
     *     ok: bool,
     *     http_status: int|null,
     *     risk_score: int|null,
     *     report_id: string|null,
     *     data: array<string, mixed>|null,
     *     error: string|null,
     *     error_code: string|null
     * }
     */
    private function parseTxCheckResponse(int $status, bool $successful, mixed $json): array
    {
        $providerError = is_array($json) && is_string($json['error'] ?? null)
            ? (string) $json['error']
            : null;

        // Non-2xx: treat as not billed (docs: billed per successful check).
        if (! $successful) {
            $code = GetBlockAmlError::classify($status, $providerError);

            return [
                'ok' => false,
                'http_status' => $status,
                'risk_score' => null,
                'report_id' => null,
                'data' => is_array($json) ? $json : null,
                'error' => $providerError ?? ('http_'.$status),
                'error_code' => $code,
            ];
        }

        // HTTP 2xx may already be billed. Missing payload → UNKNOWN upstream, not silent ERROR retry.
        if (! is_array($json)) {
            return [
                'ok' => true,
                'http_status' => $status,
                'risk_score' => null,
                'report_id' => null,
                'data' => null,
                'error' => 'invalid_json_body',
                'error_code' => GetBlockAmlError::INVALID_JSON,
            ];
        }

        $data = $json['data'] ?? null;
        if (! is_array($data)) {
            return [
                'ok' => true,
                'http_status' => $status,
                'risk_score' => null,
                'report_id' => null,
                'data' => $json,
                'error' => 'missing_data_envelope',
                'error_code' => GetBlockAmlError::MISSING_DATA,
            ];
        }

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
            'error' => $riskScore === null ? 'missing_or_invalid_riskScore' : null,
            'error_code' => $riskScore === null ? GetBlockAmlError::MISSING_SCORE : null,
        ];
    }

    private function requireToken(): string
    {
        $token = trim((string) config('services.getblock_aml.api_token', ''));
        if ($token === '') {
            throw new RuntimeException('GetBlock AML API token is not configured.');
        }

        return $token;
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.getblock_aml.base_url', 'https://services.getblock.io/v1/aml'), '/');
    }

    private function timeout(): int
    {
        return max(5, (int) config('services.getblock_aml.timeout', 30));
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (int) $value : null;
    }
}
