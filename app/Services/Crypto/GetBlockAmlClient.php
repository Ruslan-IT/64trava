<?php

namespace App\Services\Crypto;

use App\Support\GetBlockAmlError;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * GetBlock.net AML — JSON-RPC 2.0 only.
 *
 * Endpoint: https://api.getblock.net/rpc/v1/request
 *
 * @see https://getblock.net/api/documentation
 */
class GetBlockAmlClient
{
    public const META_CACHE_KEY = 'getblock_net_aml_meta_snapshot';

    /**
     * @return array{ok: bool, http_status: int|null, message: string|null, error: string|null, error_code: string|null, request_id: string|null, rpc_code: int|null, raw: array<string, mixed>|null}
     */
    public function ping(): array
    {
        $response = $this->rpc('checkup.ping');

        if (! $response['ok']) {
            return [
                'ok' => false,
                'http_status' => $response['http_status'],
                'message' => null,
                'error' => $response['error'],
                'error_code' => $response['error_code'],
                'request_id' => $response['request_id'] ?? null,
                'rpc_code' => $response['rpc_code'] ?? null,
                'raw' => $response['raw'],
            ];
        }

        $message = data_get($response['result'], 'message');

        return [
            'ok' => is_string($message) && strtoupper($message) === 'OK',
            'http_status' => $response['http_status'],
            'message' => is_string($message) ? $message : null,
            'error' => is_string($message) && strtoupper($message) === 'OK' ? null : 'ping_not_ok',
            'error_code' => is_string($message) && strtoupper($message) === 'OK' ? null : GetBlockAmlError::UNKNOWN,
            'request_id' => $response['request_id'] ?? null,
            'rpc_code' => $response['rpc_code'] ?? null,
            'raw' => $response['raw'],
        ];
    }

    /**
     * Free search. currency = main chain (BTC / TRX).
     *
     * @return array{
     *     ok: bool,
     *     not_found: bool,
     *     ambiguous: bool,
     *     checks: list<array<string, mixed>>,
     *     meta: array{cheks_left: int|null, cheks_used: int|null}|null,
     *     http_status: int|null,
     *     error: string|null,
     *     error_code: string|null,
     *     raw: array<string, mixed>|null
     * }
     */
    public function findReport(string $hash, string $currency): array
    {
        $response = $this->rpc('checkup.findreport', [
            'hash' => $hash,
            'currency' => strtoupper($currency),
        ]);

        if (($response['error_code'] ?? null) === GetBlockAmlError::NOT_FOUND) {
            return [
                'ok' => true,
                'not_found' => true,
                'ambiguous' => false,
                'checks' => [],
                'meta' => null,
                'http_status' => $response['http_status'],
                'error' => $response['error'],
                'error_code' => GetBlockAmlError::NOT_FOUND,
                'raw' => $response['raw'],
            ];
        }

        if (! $response['ok']) {
            return [
                'ok' => false,
                'not_found' => false,
                'ambiguous' => true,
                'checks' => [],
                'meta' => null,
                'http_status' => $response['http_status'],
                'error' => $response['error'],
                'error_code' => $response['error_code'] ?? GetBlockAmlError::AMBIGUOUS_FIND,
                'raw' => $response['raw'],
            ];
        }

        $result = $response['result'];
        if (! is_array($result)) {
            return [
                'ok' => false,
                'not_found' => false,
                'ambiguous' => true,
                'checks' => [],
                'meta' => null,
                'http_status' => $response['http_status'],
                'error' => 'invalid_findreport_result',
                'error_code' => GetBlockAmlError::AMBIGUOUS_FIND,
                'raw' => $response['raw'],
            ];
        }

        $checks = $result['checks'] ?? null;
        if (! is_array($checks)) {
            return [
                'ok' => false,
                'not_found' => false,
                'ambiguous' => true,
                'checks' => [],
                'meta' => $this->extractMeta($result) ?? $this->extractMeta($response['raw'] ?? []),
                'http_status' => $response['http_status'],
                'error' => 'missing_checks_array',
                'error_code' => GetBlockAmlError::AMBIGUOUS_FIND,
                'raw' => $response['raw'],
            ];
        }

        $meta = $this->extractMeta($result) ?? $this->extractMeta($response['raw'] ?? []);
        $this->rememberMeta($meta);

        return [
            'ok' => true,
            'not_found' => $checks === [],
            'ambiguous' => false,
            'checks' => array_values(array_filter($checks, 'is_array')),
            'meta' => $meta,
            'http_status' => $response['http_status'],
            'error' => null,
            'error_code' => null,
            'raw' => $response['raw'],
        ];
    }

    /**
     * Paid enqueue. currency e.g. BTC / USDT_TRC20.
     *
     * @return array{
     *     ok: bool,
     *     check_hash: string|null,
     *     check: array<string, mixed>|null,
     *     meta: array{cheks_left: int|null, cheks_used: int|null}|null,
     *     http_status: int|null,
     *     error: string|null,
     *     error_code: string|null,
     *     connection_lost: bool,
     *     raw: array<string, mixed>|null
     * }
     */
    public function checkTx(string $tx, string $addr, string $currency): array
    {
        $response = $this->rpc('checkup.checktx', [
            'tx' => $tx,
            'addr' => $addr,
            'currency' => $currency,
        ]);

        if ($response['connection_lost']) {
            return [
                'ok' => false,
                'check_hash' => null,
                'check' => null,
                'meta' => null,
                'http_status' => null,
                'error' => $response['error'],
                'error_code' => GetBlockAmlError::LOST_AFTER_PAID,
                'connection_lost' => true,
                'raw' => null,
            ];
        }

        if (! $response['ok']) {
            return [
                'ok' => false,
                'check_hash' => null,
                'check' => null,
                'meta' => null,
                'http_status' => $response['http_status'],
                'error' => $response['error'],
                'error_code' => $response['error_code'],
                'connection_lost' => false,
                'raw' => $response['raw'],
            ];
        }

        $result = $response['result'];
        $check = is_array($result) ? ($result['check'] ?? null) : null;
        $checkHash = is_array($check) && is_string($check['hash'] ?? null) ? (string) $check['hash'] : null;
        $meta = is_array($result)
            ? ($this->extractMeta($result) ?? $this->extractMeta($response['raw'] ?? []))
            : null;
        $this->rememberMeta($meta);

        if ($checkHash === null || $checkHash === '') {
            return [
                'ok' => false,
                'check_hash' => null,
                'check' => is_array($check) ? $check : null,
                'meta' => $meta,
                'http_status' => $response['http_status'],
                'error' => 'missing_check_hash',
                'error_code' => GetBlockAmlError::MISSING_HASH,
                'connection_lost' => false,
                'raw' => $response['raw'],
            ];
        }

        return [
            'ok' => true,
            'check_hash' => $checkHash,
            'check' => is_array($check) ? $check : null,
            'meta' => $meta,
            'http_status' => $response['http_status'],
            'error' => null,
            'error_code' => null,
            'connection_lost' => false,
            'raw' => $response['raw'],
        ];
    }

    /**
     * Free poll for report by provider hash.
     *
     * @return array{
     *     ok: bool,
     *     pending: bool,
     *     check: array<string, mixed>|null,
     *     status: string|null,
     *     riskscore: int|float|string|null,
     *     meta: array{cheks_left: int|null, cheks_used: int|null}|null,
     *     http_status: int|null,
     *     error: string|null,
     *     error_code: string|null,
     *     raw: array<string, mixed>|null
     * }
     */
    public function getResult(string $checkHash): array
    {
        $response = $this->rpc('checkup.getresult', [
            'hash' => $checkHash,
        ]);

        if (! $response['ok']) {
            return [
                'ok' => false,
                'pending' => false,
                'check' => null,
                'status' => null,
                'riskscore' => null,
                'meta' => null,
                'http_status' => $response['http_status'],
                'error' => $response['error'],
                'error_code' => $response['error_code'],
                'raw' => $response['raw'],
            ];
        }

        $result = $response['result'];
        if (! is_array($result) || ! is_array($result['check'] ?? null)) {
            return [
                'ok' => false,
                'pending' => false,
                'check' => null,
                'status' => null,
                'riskscore' => null,
                'meta' => null,
                'http_status' => $response['http_status'],
                'error' => 'missing_check_in_getresult',
                'error_code' => GetBlockAmlError::INVALID_JSON,
                'raw' => $response['raw'],
            ];
        }

        /** @var array<string, mixed> $check */
        $check = $result['check'];
        $status = isset($check['status']) && is_string($check['status']) ? strtoupper($check['status']) : null;
        $riskscore = data_get($check, 'report.riskscore');
        $meta = $this->extractMeta($result) ?? $this->extractMeta($response['raw'] ?? []);
        $this->rememberMeta($meta);

        $pending = $status !== null && $status !== 'SUCCESS' && ! in_array($status, ['FAILED', 'ERROR', 'CANCELLED'], true);

        return [
            'ok' => true,
            'pending' => $pending && $status !== 'SUCCESS',
            'check' => $check,
            'status' => $status,
            'riskscore' => is_numeric($riskscore) ? $riskscore + 0 : (is_string($riskscore) ? $riskscore : null),
            'meta' => $meta,
            'http_status' => $response['http_status'],
            'error' => null,
            'error_code' => null,
            'raw' => $response['raw'],
        ];
    }

    /**
     * Last known cheks_left / cheks_used from provider meta responses.
     *
     * @return array{
     *     ok: bool,
     *     cheks_left: int|null,
     *     cheks_used: int|null,
     *     fetched_at: string|null,
     *     label: string
     * }
     */
    public function metaSnapshot(): array
    {
        $cached = Cache::get(self::META_CACHE_KEY);
        if (! is_array($cached)) {
            return [
                'ok' => false,
                'cheks_left' => null,
                'cheks_used' => null,
                'fetched_at' => null,
                'label' => 'Баланс пока неизвестен',
            ];
        }

        $left = $cached['cheks_left'] ?? null;
        $used = $cached['cheks_used'] ?? null;
        $at = $cached['fetched_at'] ?? null;
        $label = 'Доступно проверок GetBlock.net: '.(string) ($left ?? '—');
        if ($used !== null) {
            $label .= ', использовано: '.(string) $used;
        }
        if (is_string($at) && $at !== '') {
            $label .= ' (обновлено '.$at.')';
        }

        return [
            'ok' => $left !== null,
            'cheks_left' => is_numeric($left) ? (int) $left : null,
            'cheks_used' => is_numeric($used) ? (int) $used : null,
            'fetched_at' => is_string($at) ? $at : null,
            'label' => $label,
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{
     *     ok: bool,
     *     result: mixed,
     *     http_status: int|null,
     *     error: string|null,
     *     error_code: string|null,
     *     rpc_code: int|null,
     *     request_id: string|null,
     *     connection_lost: bool,
     *     raw: array<string, mixed>|null
     * }
     */
    private function rpc(string $method, array $params = []): array
    {
        $token = trim((string) config('services.getblock_net_aml.api_token', ''));
        if ($token === '') {
            throw new RuntimeException('GetBlock.net AML API token is not configured.');
        }

        $url = (string) config('services.getblock_net_aml.url', 'https://api.getblock.net/rpc/v1/request');
        $timeout = max(5, (int) config('services.getblock_net_aml.timeout', 30));
        $requestId = bin2hex(random_bytes(16));

        $payload = [
            'jsonrpc' => '2.0',
            'id' => $requestId,
            'method' => $method,
        ];
        if ($params !== []) {
            $payload['params'] = $params;
        }

        try {
            $response = Http::timeout($timeout)
                ->withOptions($this->ipv4HttpOptions())
                ->acceptJson()
                ->withToken($token)
                ->asJson()
                ->post($url, $payload);
        } catch (ConnectionException $exception) {
            return [
                'ok' => false,
                'result' => null,
                'http_status' => null,
                'error' => 'connection_timeout_or_network: '.$exception->getMessage(),
                'error_code' => GetBlockAmlError::CONNECTION,
                'rpc_code' => null,
                'request_id' => $requestId,
                'connection_lost' => true,
                'raw' => null,
            ];
        }

        $status = $response->status();
        $json = $response->json();

        if (! is_array($json)) {
            $body = trim((string) $response->body());
            $code = GetBlockAmlError::classify($status, null, $body !== '' ? $body : null);

            return [
                'ok' => false,
                'result' => null,
                'http_status' => $status,
                'error' => $body !== '' ? mb_substr($body, 0, 300) : 'invalid_json_body',
                'error_code' => $status >= 400 ? $code : GetBlockAmlError::INVALID_JSON,
                'rpc_code' => null,
                'request_id' => $requestId,
                'connection_lost' => false,
                'raw' => null,
            ];
        }

        // Auth-style envelope outside JSON-RPC (documented for ping).
        if (isset($json['error']) && ! isset($json['jsonrpc']) && ! isset($json['result'])) {
            $msg = is_string($json['error']) ? $json['error'] : (is_array($json['error']) ? (string) ($json['error']['message'] ?? 'auth_error') : 'auth_error');
            $authCode = is_numeric($json['code'] ?? null) ? (int) $json['code'] : $status;

            return [
                'ok' => false,
                'result' => null,
                'http_status' => $status,
                'error' => $msg,
                'error_code' => GetBlockAmlError::classify($authCode >= 100 ? $authCode : $status, null, $msg),
                'rpc_code' => null,
                'request_id' => $requestId,
                'connection_lost' => false,
                'raw' => $json,
            ];
        }

        if (isset($json['error']) && is_array($json['error'])) {
            $rpcCode = isset($json['error']['code']) && is_numeric($json['error']['code'])
                ? (int) $json['error']['code']
                : null;
            $msg = isset($json['error']['message']) && is_string($json['error']['message'])
                ? $json['error']['message']
                : 'jsonrpc_error';

            return [
                'ok' => false,
                'result' => null,
                'http_status' => $status,
                'error' => $msg,
                'error_code' => GetBlockAmlError::classify($status, $rpcCode, $msg),
                'rpc_code' => $rpcCode,
                'request_id' => $requestId,
                'connection_lost' => false,
                'raw' => $json,
            ];
        }

        if (! $response->successful()) {
            $msg = is_string($json['error'] ?? null) ? (string) $json['error'] : 'http_'.$status;

            return [
                'ok' => false,
                'result' => null,
                'http_status' => $status,
                'error' => $msg,
                'error_code' => GetBlockAmlError::classify($status, null, $msg),
                'rpc_code' => null,
                'request_id' => $requestId,
                'connection_lost' => false,
                'raw' => $json,
            ];
        }

        if (! array_key_exists('result', $json)) {
            return [
                'ok' => false,
                'result' => null,
                'http_status' => $status,
                'error' => 'missing_jsonrpc_result',
                'error_code' => GetBlockAmlError::INVALID_JSON,
                'rpc_code' => null,
                'request_id' => $requestId,
                'connection_lost' => false,
                'raw' => $json,
            ];
        }

        return [
            'ok' => true,
            'result' => $json['result'],
            'http_status' => $status,
            'error' => null,
            'error_code' => null,
            'rpc_code' => null,
            'request_id' => $requestId,
            'connection_lost' => false,
            'raw' => $json,
        ];
    }

    /**
     * Force IPv4 only for GetBlock.net AML HTTP calls.
     *
     * @return array{curl: array<int, int>}
     */
    public function ipv4HttpOptions(): array
    {
        return [
            'curl' => [
                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $source
     * @return array{cheks_left: int|null, cheks_used: int|null}|null
     */
    private function extractMeta(?array $source): ?array
    {
        if ($source === null) {
            return null;
        }

        $meta = $source['meta'] ?? null;
        if (! is_array($meta)) {
            return null;
        }

        $left = $meta['cheks_left'] ?? $meta['checks_left'] ?? null;
        $used = $meta['cheks_used'] ?? $meta['checks_used'] ?? null;

        if ($left === null && $used === null) {
            return null;
        }

        return [
            'cheks_left' => is_numeric($left) ? (int) $left : null,
            'cheks_used' => is_numeric($used) ? (int) $used : null,
        ];
    }

    /**
     * @param  array{cheks_left: int|null, cheks_used: int|null}|null  $meta
     */
    private function rememberMeta(?array $meta): void
    {
        if ($meta === null) {
            return;
        }

        Cache::put(self::META_CACHE_KEY, [
            'cheks_left' => $meta['cheks_left'],
            'cheks_used' => $meta['cheks_used'],
            'fetched_at' => now()->toIso8601String(),
        ], now()->addDay());
    }
}
