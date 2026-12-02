<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CheckoutDeliveryField extends Model
{
    protected $fillable = [
        'checkout_delivery_method_id',
        'field_key',
        'label',
        'placeholder',
        'helper_text',
        'is_required',
        'is_active',
        'sort_order',
        'contact_group',
    ];

    protected $casts = [
        'is_required' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function deliveryMethod(): BelongsTo
    {
        return $this->belongsTo(CheckoutDeliveryMethod::class, 'checkout_delivery_method_id');
    }
}
