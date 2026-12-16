<?php

namespace App\Support;

/**
 * GetBlock Crypto AML REST error codes and manager-facing messages.
 *
 * @see https://docs.getblock.dev/crypto-aml/run-check-via-api/
 */
class GetBlockAmlError
{
    public const INSUFFICIENT_BALANCE = 'insufficient_balance';

    public const INVALID_API_KEY = 'invalid_api_key';

    public const REVOKED_API_KEY = 'revoked_api_key';

    public const RATE_LIMITED = 'rate_limited';

    public const UNAVAILABLE = 'unavailable';

    public const BAD_REQUEST = 'bad_request';

    public const CONNECTION = 'connection_error';

    public const MISSING_TOKEN = 'missing_token';

    public const INVALID_JSON = 'invalid_json_body';

    public const MISSING_DATA = 'missing_data_envelope';

    public const MISSING_SCORE = 'missing_or_invalid_riskScore';

    public const UNKNOWN = 'request_failed';

    public const INSUFFICIENT_BALANCE_MESSAGE = 'AML-проверка не выполнена: недостаточно средств на балансе GetBlock. Пополните баланс и повторите проверку';

    public static function classify(?int $httpStatus, ?string $providerError): string
    {
        $normalized = mb_strtolower(trim((string) $providerError));

        if (
            $httpStatus === 402
            || str_contains($normalized, 'insufficient_balance')
            || str_contains($normalized, 'insufficient balance')
            || str_contains($normalized, 'insufficient funds')
            || str_contains($normalized, 'not enough credit')
            || str_contains($normalized, 'no credits')
            || str_contains($normalized, 'no remaining')
        ) {
            return self::INSUFFICIENT_BALANCE;
        }

        if ($httpStatus === 401 || str_contains($normalized, 'invalid api key') || str_contains($normalized, 'authorization')) {
            return self::INVALID_API_KEY;
        }

        if ($httpStatus === 403 || str_contains($normalized, 'revoked')) {
            return self::REVOKED_API_KEY;
        }

        if ($httpStatus === 429 || str_contains($normalized, 'rate limit')) {
            return self::RATE_LIMITED;
        }

        if ($httpStatus === 503 || str_contains($normalized, 'temporarily unavailable')) {
            return self::UNAVAILABLE;
        }

        if ($httpStatus === 400) {
            return self::BAD_REQUEST;
        }

        if ($httpStatus === null && ($normalized === '' || str_contains($normalized, 'connection') || str_contains($normalized, 'timeout'))) {
            return self::CONNECTION;
        }

        return self::UNKNOWN;
    }

    public static function managerMessage(string $code, ?string $providerError = null): string
    {
        return match ($code) {
            self::INSUFFICIENT_BALANCE => self::INSUFFICIENT_BALANCE_MESSAGE,
            self::INVALID_API_KEY => 'AML-проверка не выполнена: отсутствует или неверный API-ключ GetBlock.',
            self::REVOKED_API_KEY => 'AML-проверка не выполнена: API-ключ GetBlock отозван.',
            self::RATE_LIMITED => 'AML-проверка не выполнена: превышен лимит запросов GetBlock (HTTP 429). Повторите позже.',
            self::UNAVAILABLE => 'AML-проверка не выполнена: сервис GetBlock временно недоступен (HTTP 503).',
            self::BAD_REQUEST => 'AML-проверка не выполнена: некорректный запрос к GetBlock (HTTP 400)'
                .($providerError ? ': '.$providerError : '.'),
            self::CONNECTION => 'AML-проверка не выполнена: сеть или таймаут при обращении к GetBlock.',
            self::MISSING_TOKEN => 'AML-проверка не выполнена: GETBLOCK_AML_API_TOKEN не задан.',
            self::MISSING_SCORE => 'AML-проверка вернула ответ без usable riskScore. Результат не считается безопасным.',
            self::INVALID_JSON, self::MISSING_DATA => 'AML-проверка вернула некорректный ответ GetBlock. Результат не считается безопасным.',
            default => $providerError
                ? 'AML-проверка не выполнена: '.$providerError
                : 'AML-проверка не выполнена из-за ошибки GetBlock.',
        };
    }

}
