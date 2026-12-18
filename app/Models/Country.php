<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Country extends Model
{
    public const SLUG_RUSSIA = 'russia';

    protected $fillable = [
        'name',
        'iso2',
        'pochta_country_code',
        'slug',
        'is_active',
        'has_region_directory',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'has_region_directory' => 'boolean',
        'sort_order' => 'integer',
        'pochta_country_code' => 'integer',
    ];

    public function regions(): HasMany
    {
        return $this->hasMany(Region::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('name');
    }

    public function isRussia(): bool
    {
        return $this->slug === self::SLUG_RUSSIA;
    }
}
