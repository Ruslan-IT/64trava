<?php

namespace App\Support;

class CheckoutCityScope
{
    public const MOSCOW = 'moscow';

    public const SAINT_PETERSBURG = 'saint-petersburg';

    public const OTHER = 'other';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::MOSCOW => 'Москва',
            self::SAINT_PETERSBURG => 'Санкт-Петербург',
            self::OTHER => 'Другие города',
        ];
    }
}
