<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class CheckoutPaymentMethod extends Model
{
    protected $fillable = [
        'slug',
        'name',
        'description',
        'warning_text',
        'details',
        'recipient_name',
        'sbp_phone',
        'card_number',
        'bank_name',
        'prepayment_threshold',
        'prepayment_warning',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'prepayment_threshold' => 'decimal:2',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function deliveryMethods(): BelongsToMany
    {
        return $this->belongsToMany(
            CheckoutDeliveryMethod::class,
            'checkout_delivery_payment',
            'checkout_payment_method_id',
            'checkout_delivery_method_id'
        )
            ->withPivot('sort_order')
            ->orderByPivot('sort_order');
    }

    /**
     * Snapshot of SBP/card requisites at order time.
     *
     * @return array<string, string>
     */
    public function requisiteSnapshot(): array
    {
        return array_filter([
            'recipient_name' => trim((string) $this->recipient_name),
            'sbp_phone' => trim((string) $this->sbp_phone),
            'card_number' => trim((string) $this->card_number),
            'bank_name' => trim((string) $this->bank_name),
            'instruction' => trim((string) $this->details),
            'method_name' => trim((string) $this->name),
        ], fn (string $value) => $value !== '');
    }
}
