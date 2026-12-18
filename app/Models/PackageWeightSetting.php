<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PackageWeightSetting extends Model
{
    protected $fillable = [
        'average_seed_weight_g',
        'postal_packaging_weight_g',
        'origin_postal_code',
        'domestic_object_code',
        'international_object_code',
    ];

    protected $casts = [
        'average_seed_weight_g' => 'decimal:6',
        'postal_packaging_weight_g' => 'decimal:4',
    ];

    public static function current(): self
    {
        return static::query()->firstOrCreate([], [
            'average_seed_weight_g' => '0.020000',
            'postal_packaging_weight_g' => '10.0000',
            'origin_postal_code' => null,
            'domestic_object_code' => '4030',
            'international_object_code' => '4031',
        ]);
    }

    public function averageSeedWeightGrams(): string
    {
        return $this->normalizeDecimal((string) $this->average_seed_weight_g, 6);
    }

    public function postalPackagingWeightGrams(): string
    {
        return $this->normalizeDecimal((string) $this->postal_packaging_weight_g, 4);
    }

    public function domesticObjectCode(): string
    {
        $code = trim((string) ($this->domestic_object_code ?: ''));

        return $code !== '' ? $code : '4030';
    }

    public function internationalObjectCode(): string
    {
        $code = trim((string) ($this->international_object_code ?: ''));

        return $code !== '' ? $code : '4031';
    }

    public function hasOriginPostalCode(): bool
    {
        return preg_match('/^\d{6}$/', (string) preg_replace('/\D+/', '', (string) $this->origin_postal_code)) === 1;
    }

    private function normalizeDecimal(string $value, int $scale): string
    {
        $value = trim($value);
        if ($value === '' || ! is_numeric($value)) {
            return number_format(0, $scale, '.', '');
        }

        return number_format((float) $value, $scale, '.', '');
    }
}
