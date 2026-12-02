<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CheckoutDeliveryMethod extends Model
{
    protected $fillable = [
        'slug',
        'name',
        'short_description',
        'additional_text',
        'image',
        'city_scopes',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'city_scopes' => 'array',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function fields(): HasMany
    {
        return $this->hasMany(CheckoutDeliveryField::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function paymentMethods(): BelongsToMany
    {
        return $this->belongsToMany(
            CheckoutPaymentMethod::class,
            'checkout_delivery_payment',
            'checkout_delivery_method_id',
            'checkout_payment_method_id'
        )
            ->withPivot('sort_order')
            ->orderByPivot('sort_order');
    }
}
