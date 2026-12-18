<?php

namespace App\Support;

class PackageWeightResult
{
    /**
     * @param  list<array{
     *     variant_id: int|null,
     *     product_id: int|null,
     *     quantity: int,
     *     mode: string,
     *     line_weight_mg: int|null,
     *     line_weight_g: string|null,
     *     complete: bool,
     *     reason: string|null
     * }>  $lines
     */
    public function __construct(
        public readonly int $itemsWeightMg,
        public readonly int $postalPackagingWeightMg,
        public readonly int $totalWeightMg,
        public readonly bool $isComplete,
        public readonly array $lines,
    ) {}

    public function itemsWeightGrams(): string
    {
        return self::mgToGrams($this->itemsWeightMg);
    }

    public function postalPackagingWeightGrams(): string
    {
        return self::mgToGrams($this->postalPackagingWeightMg);
    }

    public function totalWeightGrams(): string
    {
        return self::mgToGrams($this->totalWeightMg);
    }

    /**
     * Ceiling in whole grams for future postal tariff APIs.
     */
    public function totalWeightGramsCeil(): int
    {
        if ($this->totalWeightMg <= 0) {
            return 0;
        }

        return (int) ceil($this->totalWeightMg / 1000);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'items_weight_g' => $this->itemsWeightGrams(),
            'postal_packaging_weight_g' => $this->postalPackagingWeightGrams(),
            'total_weight_g' => $this->totalWeightGrams(),
            'total_weight_g_ceil' => $this->totalWeightGramsCeil(),
            'is_complete' => $this->isComplete,
            'lines' => $this->lines,
        ];
    }

    public static function mgToGrams(int $mg): string
    {
        return number_format($mg / 1000, 6, '.', '');
    }

    public static function gramsToMg(string|float|int|null $grams): int
    {
        if ($grams === null || $grams === '') {
            return 0;
        }

        if (! is_numeric($grams)) {
            return 0;
        }

        return (int) round(((float) $grams) * 1000);
    }
}
