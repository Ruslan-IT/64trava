<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Region extends Model
{
    /**
     * FIAS/GAR REGIONCODE for federal cities (города федерального значения).
     * Kept in the dictionary; filtered out of checkout region select.
     */
    public const FEDERAL_CITY_REGION_CODES = [
        '77', // Москва
        '78', // Санкт-Петербург
        '92', // Севастополь
    ];

    protected $fillable = [
        'country_id',
        'name',
        'fias_id',
        'region_code',
        'is_active',
        'is_manual',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_manual' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function cities(): HasMany
    {
        return $this->hasMany(City::class);
    }

    public function isFederalCity(): bool
    {
        return in_array((string) $this->region_code, self::FEDERAL_CITY_REGION_CODES, true);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('name');
    }

    /**
     * Territorial subjects only (republics, krais, oblasts, AOs) — no federal cities.
     */
    public function scopeForCheckoutSelect(Builder $query): Builder
    {
        return $query->where(function (Builder $inner) {
            $inner->whereNull('region_code')
                ->orWhereNotIn('region_code', self::FEDERAL_CITY_REGION_CODES);
        });
    }
}
