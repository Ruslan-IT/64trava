<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PromoCode extends Model
{
    protected $fillable = [
        'code',
        'amount',
        'status',
        'expires_at',
        'used_at',
        'order_number',
        'activated_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
        'activated_at' => 'datetime',
    ];

    public function isActivated(): bool
    {
        return $this->activated_at !== null;
    }
}
