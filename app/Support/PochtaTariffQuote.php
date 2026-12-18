<?php

namespace App\Support;

class PochtaTariffQuote
{
    /**
     * @param  array<string, mixed>|null  $snapshot
     */
    public function __construct(
        public readonly bool $ok,
        public readonly ?float $amountRub,
        public readonly string $message,
        public readonly ?array $snapshot = null,
        public readonly string $status = 'error',
    ) {}

    public static function loading(): self
    {
        return new self(false, null, 'Рассчитываем стоимость доставки…', null, 'loading');
    }

    public static function idle(): self
    {
        return new self(false, null, '', null, 'idle');
    }

    public static function fail(string $message, string $status = 'error'): self
    {
        return new self(false, null, $message, null, $status);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    public static function success(float $amountRub, array $snapshot, string $message = ''): self
    {
        return new self(true, $amountRub, $message, $snapshot, 'ready');
    }
}
