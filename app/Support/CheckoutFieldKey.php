<?php

namespace App\Support;

class CheckoutFieldKey
{
    public const PHONE = 'phone';

    public const TELEGRAM = 'telegram';

    public const EMAIL = 'email';

    public const CITY = 'city';

    public const METRO = 'metro';

    /**
     * Temporary kill-switch for the checkout metro section + Leaflet map.
     * Set to true to restore the UI and required validation from delivery field settings.
     */
    public const METRO_SECTION_ENABLED = false;

    public const ADDRESS = 'address';

    public const DELIVERY_DATE = 'delivery_date';

    public const COMMENT = 'comment';

    public const PICKUP_POINT = 'pickup_point';

    public const POSTAL_CODE = 'postal_code';

    public const RECIPIENT_NAME = 'recipient_name';

    public const RECIPIENT_PHONE = 'recipient_phone';

    public const CONTACT_GROUP_PRIMARY = 'primary_contact';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::PHONE => 'Телефон',
            self::TELEGRAM => 'Telegram',
            self::EMAIL => 'Email',
            self::CITY => 'Город',
            self::METRO => 'Станция метро',
            self::ADDRESS => 'Адрес',
            self::DELIVERY_DATE => 'Дата доставки',
            self::COMMENT => 'Комментарий',
            self::PICKUP_POINT => 'Пункт выдачи',
            self::POSTAL_CODE => 'Почтовый индекс',
            self::RECIPIENT_NAME => 'ФИО получателя',
            self::RECIPIENT_PHONE => 'Телефон получателя',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function contactGroupOptions(): array
    {
        return [
            self::CONTACT_GROUP_PRIMARY => 'Основной контакт (достаточно одного из группы)',
        ];
    }
}
