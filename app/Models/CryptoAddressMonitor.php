<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CryptoAddressMonitor extends Model
{
    protected $fillable = [
        'asset',
        'address',
        'monitored_from_at',
    ];

    protected $casts = [
        'monitored_from_at' => 'datetime',
    ];
}
