<?php

namespace App\Exceptions;

use RuntimeException;

class ExchangeRateException extends RuntimeException
{
    public const CODE_UNAVAILABLE = 1;

    public const CODE_STALE = 2;

    public const CODE_INVALID = 3;

    public static function unavailable(): self
    {
        return new self(
            'Не удалось получить курс валют. Попробуйте повторить оплату чуть позже.',
            self::CODE_UNAVAILABLE,
        );
    }

    public static function stale(): self
    {
        return new self(
            'Курс валют устарел. Повторите оплату позже, когда курс обновится.',
            self::CODE_STALE,
        );
    }

    public static function invalid(): self
    {
        return new self(
            'Получен некорректный курс валют. Попробуйте повторить оплату позже.',
            self::CODE_INVALID,
        );
    }
}
