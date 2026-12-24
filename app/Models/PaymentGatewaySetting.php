<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentGatewaySetting extends Model
{
    public const GATEWAY_FLOWPAY = 'flowpay';

    public const GATEWAY_MANUAL_CRYPTO = 'manual_crypto';

    public const GATEWAY_TELEGRAM = 'telegram';

    public const GATEWAY_HOME_SEO = 'home_seo';

    protected $fillable = [
        'gateway',
        'api_key_encrypted',
        'webhook_secret_encrypted',
        'base_url',
        'is_enabled',
        'meta',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
        'meta' => 'array',
    ];

    /**
     * Never expose encrypted secrets via arrays/JSON accidentally.
     *
     * @var list<string>
     */
    protected $hidden = [
        'api_key_encrypted',
        'webhook_secret_encrypted',
    ];
}
