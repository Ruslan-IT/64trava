<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderMailDispatch extends Model
{
    public const TYPE_CUSTOMER = 'customer';

    public const TYPE_MANAGER = 'manager';

    public const STATUS_PENDING = 'pending';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'order_number',
        'recipient_type',
        'recipient_email',
        'status',
        'error_message',
    ];
}
