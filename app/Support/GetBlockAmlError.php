<?php

namespace App\Support;

/**
 * GetBlock.net AML JSON-RPC errors and manager-facing messages.
 *
 * @see https://getblock.net/api/documentation
 */
class GetBlockAmlError
{
    public const INSUFFICIENT_BALANCE = 'insufficient_checks';

    public const INVALID_API_KEY = 'invalid_api_key';

    public const IP_NOT_ALLOWED = 'ip_not_allowed';

    public const ACCESS_DENIED = 'access_denied';

    public const NOT_FOUND = 'checking_not_found';

    public const AMBIGUOUS_FIND = 'ambiguous_findreport';

    public const UNAVAILABLE = 'unavailable';

    public const CONNECTION = 'connection_error';

    public const MISSING_TOKEN = 'missing_token';

    public const INVALID_JSON = 'invalid_json';

    public const RPC_ERROR = 'jsonrpc_error';

    public const MISSING_HASH = 'missing_check_hash';

    public const MISSING_SCORE = 'missing_riskscore';

    public const UNKNOWN_STATUS = 'unknown_provider_status';

    public const LOST_AFTER_PAID = 'lost_response_after_paid';

    public const BAD_REQUEST = 'bad_request';

    public const UNKNOWN = 'request_failed';

    public const INSUFFICIENT_BALANCE_MESSAGE = 'AML-проверка не выполнена: недостаточно проверок на балансе GetBlock.net. Пополните пакет и повторите проверку.';

    public const NEUTRAL_CONNECTION_MESSAGE = 'Не удалось проверить подключение к GetBlock.net. Проверьте настройки API и обратитесь к технической диагностике.';

    public static function classify(?int $httpStatus, ?int $rpcCode, ?string $message): string
    {
        $normalized = mb_strtolower(trim((string) $message));

        if ($rpcCode === -40006 || str_contains($normalized, 'user checking not found')) {
            return self::NOT_FOUND;
        }

        if (
            str_contains($normalized, 'insufficient')
            || str_contains($normalized, 'no checks')
            || str_contains($normalized, 'checks left')
            || str_contains($normalized, 'package')
            || str_contains($normalized, 'недостаточно')
        ) {
            return self::INSUFFICIENT_BALANCE;
        }

        if (
            $httpStatus === 401
            || str_contains($normalized, 'invalid credentials')
            || str_contains($normalized, 'invalid token')
            || str_contains($normalized, 'unauthorized')
        ) {
            return self::INVALID_API_KEY;
        }

        if (self::messageIndicatesIpRestriction($normalized)) {
            return self::IP_NOT_ALLOWED;
        }

        if ($httpStatus === 403) {
            return self::ACCESS_DENIED;
        }

        if ($httpStatus === 503 || str_contains($normalized, 'unavailable')) {
            return self::UNAVAILABLE;
        }

        if ($httpStatus === null && ($normalized === '' || str_contains($normalized, 'timeout') || str_contains($normalized, 'connection'))) {
            return self::CONNECTION;
        }

        if ($rpcCode !== null) {
            return self::RPC_ERROR;
        }

        return self::UNKNOWN;
    }

    public static function messageIndicatesIpRestriction(string $normalizedMessage): bool
    {
        if ($normalizedMessage === '') {
            return false;
        }

        $mentionsIp = str_contains($normalizedMessage, 'ip');
        $mentionsWhitelist = str_contains($normalizedMessage, 'whitelist')
            || str_contains($normalizedMessage, 'white list')
            || str_contains($normalizedMessage, 'white-list');

        if ($mentionsWhitelist && ($mentionsIp || str_contains($normalizedMessage, 'address'))) {
            return true;
        }

        return $mentionsIp && (
            str_contains($normalizedMessage, 'not allowed')
            || str_contains($normalizedMessage, 'not permitted')
            || str_contains($normalizedMessage, 'denied')
            || str_contains($normalizedMessage, 'forbidden')
            || str_contains($normalizedMessage, 'restricted')
        );
    }

    public static function managerMessage(string $code, ?string $providerError = null): string
    {
        return match ($code) {
            self::INSUFFICIENT_BALANCE => self::INSUFFICIENT_BALANCE_MESSAGE,
            self::INVALID_API_KEY => 'AML-проверка не выполнена: неверный или отсутствующий API-токен GetBlock.net.',
            self::IP_NOT_ALLOWED => 'AML-проверка не выполнена: IP сервера не добавлен в whitelist GetBlock.net (профиль → API).',
            self::ACCESS_DENIED => self::NEUTRAL_CONNECTION_MESSAGE,
            self::NOT_FOUND => 'Отчёт AML по этой транзакции на GetBlock.net не найден.',
            self::AMBIGUOUS_FIND => 'Поиск отчёта GetBlock.net вернул неоднозначный ответ. Платный запрос не отправлен.',
            self::UNAVAILABLE => 'AML-проверка не выполнена: сервис GetBlock.net временно недоступен.',
            self::CONNECTION => 'AML-проверка не выполнена: сеть или таймаут при обращении к GetBlock.net.',
            self::MISSING_TOKEN => 'AML-проверка не выполнена: GETBLOCK_NET_AML_API_TOKEN не задан.',
            self::MISSING_HASH => 'AML-проверка не выполнена: провайдер не вернул идентификатор отчёта.',
            self::MISSING_SCORE => 'Отчёт GetBlock.net получен без riskscore. Результат не считается безопасным.',
            self::UNKNOWN_STATUS => 'Отчёт GetBlock.net в неизвестном статусе. Результат не считается безопасным.',
            self::LOST_AFTER_PAID => 'Связь оборвалась после платного checkup.checktx. Повторный платный запрос не выполнялся — восстановите через поиск отчёта.',
            self::INVALID_JSON => 'AML-проверка вернула некорректный JSON от GetBlock.net.',
            self::RPC_ERROR => 'AML-проверка не выполнена (ошибка JSON-RPC GetBlock.net)'
                .($providerError ? ': '.$providerError : '.'),
            self::BAD_REQUEST => 'AML-проверка не выполнена: некорректные параметры запроса'
                .($providerError ? ': '.$providerError : '.'),
            default => self::NEUTRAL_CONNECTION_MESSAGE,
        };
    }
}
