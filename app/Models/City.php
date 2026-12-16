<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class City extends Model
{
    protected $fillable = [
        'region_id',
        'name',
        'fias_id',
        'type_name',
        'gar_level',
        'is_active',
        'is_manual',
        'sort_order',
    ];

    protected $casts = [
        'gar_level' => 'integer',
        'is_active' => 'boolean',
        'is_manual' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('name');
    }

    public function displayName(): string
    {
        if (filled($this->type_name)) {
            return trim($this->type_name.' '.$this->name);
        }

        return $this->name;
    }
}
