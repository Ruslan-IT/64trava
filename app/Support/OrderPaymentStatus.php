<?php

namespace App\Support;

class OrderPaymentStatus
{
    public const PENDING = 'pending';

    public const REVIEW = 'review';

    public const PAID = 'paid';

    public const REJECTED = 'rejected';

    public const UNDERPAID = 'underpaid';

    public const EXPIRED = 'expired';

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::PENDING => 'Ожидает оплаты',
            self::REVIEW => 'Ожидает проверки',
            self::PAID => 'Оплачен',
            self::REJECTED => 'Оплата отклонена',
            self::UNDERPAID => 'Недоплата',
            self::EXPIRED => 'Истёк',
        ];
    }

    public static function label(string $status): string
    {
        return self::labels()[$status] ?? $status;
    }
}
