<?php

namespace Database\Seeders;

use App\Models\CheckoutDeliveryMethod;
use App\Models\CheckoutPaymentMethod;
use App\Support\CheckoutCityScope;
use App\Support\CheckoutFieldKey;
use Illuminate\Database\Seeder;

class CheckoutSettingsSeeder extends Seeder
{
    public function run(): void
    {
        $cash = CheckoutPaymentMethod::query()->updateOrCreate(
            ['slug' => 'cash'],
            [
                'name' => 'Наличными',
                'description' => 'Оплата наличными курьеру при получении.',
                'warning_text' => null,
                'details' => null,
                'prepayment_threshold' => 20000,
                'prepayment_warning' => 'При заказе свыше 20 000 ₽ будет запрошена предоплата.',
                'is_active' => true,
                'sort_order' => 1,
            ]
        );

        $card = CheckoutPaymentMethod::query()->updateOrCreate(
            ['slug' => 'card-sbp'],
            [
                'name' => 'Перевод на карту / СБП',
                'description' => 'Оплата по номеру карты или по СБП на номер телефона.',
                'warning_text' => null,
                'details' => "Переведите точную сумму заказа.\nВ комментарии к переводу укажите номер заказа.\nПосле перевода загрузите чек на странице оплаты.",
                'recipient_name' => null,
                'sbp_phone' => null,
                'card_number' => null,
                'bank_name' => null,
                'prepayment_threshold' => null,
                'prepayment_warning' => null,
                'is_active' => true,
                'sort_order' => 2,
            ]
        );

        $crypto = CheckoutPaymentMethod::query()->updateOrCreate(
            ['slug' => 'crypto'],
            [
                'name' => 'Криптовалюта BTC / USDT TRC20',
                'description' => 'Оплата в BTC или USDT (TRC20).',
                'warning_text' => 'Важно: средства должны быть «чистыми». Переводы могут проходить AML-проверку. При выявлении проблемных средств заказ может быть отменён.',
                'details' => "Доступные валюты:\n• BTC\n• USDT TRC20\n\nАдрес для оплаты будет предоставлен менеджером.",
                'prepayment_threshold' => null,
                'prepayment_warning' => null,
                // Manual crypto is replaced by FlowPay hosted checkout when enabled.
                'is_active' => false,
                'sort_order' => 3,
            ]
        );

        $cryptoFlowPay = CheckoutPaymentMethod::query()->updateOrCreate(
            ['slug' => 'crypto-flowpay'],
            [
                'name' => 'Криптовалюта (FlowPay)',
                'description' => 'Оплата криптовалютой через FlowPay. Монету выбираете на защищённой странице оплаты.',
                'warning_text' => 'После оформления вы будете перенаправлены на страницу FlowPay для выбора монеты и оплаты.',
                'details' => "Поддерживаются BTC, USDT, USDC и другие монеты FlowPay.\nСумма заказа конвертируется в USD по курсу ЦБ РФ на момент оформления.",
                'prepayment_threshold' => null,
                'prepayment_warning' => null,
                'is_active' => true,
                'sort_order' => 4,
            ]
        );

        $allCities = [
            CheckoutCityScope::MOSCOW,
            CheckoutCityScope::SAINT_PETERSBURG,
            CheckoutCityScope::OTHER,
        ];

        $moscow = $this->seedDelivery(
            slug: 'moscow-courier',
            name: 'Доставка курьером по Мск',
            shortDescription: 'Курьерская доставка по Москве.',
            sortOrder: 1,
            cityScopes: [CheckoutCityScope::MOSCOW],
            fields: [
                $this->field(CheckoutFieldKey::TELEGRAM, 'Telegram', true, 1, CheckoutFieldKey::CONTACT_GROUP_PRIMARY, 'Укажите Telegram или телефон'),
                $this->field(CheckoutFieldKey::PHONE, 'Телефон', true, 2, CheckoutFieldKey::CONTACT_GROUP_PRIMARY, 'Укажите Telegram или телефон'),
                $this->field(CheckoutFieldKey::METRO, 'Станция метро', true, 3),
                $this->field(CheckoutFieldKey::ADDRESS, 'Адрес', false, 4, null, 'Необязательно'),
                $this->field(CheckoutFieldKey::DELIVERY_DATE, 'Дата доставки', true, 5),
                $this->field(CheckoutFieldKey::COMMENT, 'Комментарий', true, 6, null, 'Удобное время и детали'),
            ],
            paymentIds: [$cash->id, $card->id, $crypto->id, $cryptoFlowPay->id],
        );

        $spb = $this->seedDelivery(
            slug: 'spb-courier',
            name: 'Доставка курьером по Спб',
            shortDescription: 'Курьерская доставка по Санкт-Петербургу.',
            sortOrder: 2,
            cityScopes: [CheckoutCityScope::SAINT_PETERSBURG],
            fields: [
                $this->field(CheckoutFieldKey::TELEGRAM, 'Telegram', true, 1, CheckoutFieldKey::CONTACT_GROUP_PRIMARY, 'Укажите Telegram или телефон'),
                $this->field(CheckoutFieldKey::PHONE, 'Телефон', true, 2, CheckoutFieldKey::CONTACT_GROUP_PRIMARY, 'Укажите Telegram или телефон'),
                $this->field(CheckoutFieldKey::METRO, 'Станция метро', true, 3),
                $this->field(CheckoutFieldKey::ADDRESS, 'Адрес', false, 4, null, 'Необязательно'),
                $this->field(CheckoutFieldKey::COMMENT, 'Комментарий', true, 5, null, 'Удобное время и детали'),
            ],
            paymentIds: [$cash->id, $card->id, $crypto->id, $cryptoFlowPay->id],
        );

        $tkAddress = $this->seedDelivery(
            slug: 'tk-courier-address',
            name: 'Доставка ТК курьером по адресу',
            shortDescription: 'Доставка транспортной компанией курьером до адреса.',
            sortOrder: 3,
            cityScopes: $allCities,
            fields: [
                $this->field(CheckoutFieldKey::TELEGRAM, 'Telegram', true, 1, CheckoutFieldKey::CONTACT_GROUP_PRIMARY, 'Укажите Telegram или email'),
                $this->field(CheckoutFieldKey::EMAIL, 'Email', true, 2, CheckoutFieldKey::CONTACT_GROUP_PRIMARY, 'Укажите Telegram или email'),
                $this->field(CheckoutFieldKey::CITY, 'Город', true, 3),
                $this->field(CheckoutFieldKey::ADDRESS, 'Адрес', true, 4),
                $this->field(CheckoutFieldKey::RECIPIENT_NAME, 'ФИО получателя', true, 5),
                $this->field(CheckoutFieldKey::RECIPIENT_PHONE, 'Телефон получателя', true, 6, null, 'Любой телефон для курьера'),
            ],
            paymentIds: [$card->id, $crypto->id, $cryptoFlowPay->id],
        );

        $tkPickup = $this->seedDelivery(
            slug: 'tk-pickup',
            name: 'Доставка ТК до пункта выдачи',
            shortDescription: 'Доставка транспортной компанией до пункта выдачи.',
            sortOrder: 4,
            cityScopes: $allCities,
            fields: [
                $this->field(CheckoutFieldKey::TELEGRAM, 'Telegram', true, 1, CheckoutFieldKey::CONTACT_GROUP_PRIMARY, 'Укажите Telegram или email'),
                $this->field(CheckoutFieldKey::EMAIL, 'Email', true, 2, CheckoutFieldKey::CONTACT_GROUP_PRIMARY, 'Укажите Telegram или email'),
                $this->field(CheckoutFieldKey::CITY, 'Город', true, 3),
                $this->field(CheckoutFieldKey::PICKUP_POINT, 'Пункт выдачи', true, 4),
                $this->field(CheckoutFieldKey::RECIPIENT_NAME, 'ФИО получателя', true, 5),
                $this->field(CheckoutFieldKey::RECIPIENT_PHONE, 'Телефон получателя', true, 6, null, 'Неважно какой'),
            ],
            paymentIds: [$card->id, $crypto->id, $cryptoFlowPay->id],
        );

        $post = $this->seedDelivery(
            slug: 'russian-post',
            name: 'Доставка почтой РФ',
            shortDescription: 'Доставка Почтой России.',
            sortOrder: 5,
            cityScopes: $allCities,
            fields: [
                $this->field(CheckoutFieldKey::TELEGRAM, 'Telegram', true, 1, CheckoutFieldKey::CONTACT_GROUP_PRIMARY, 'Укажите Telegram или email'),
                $this->field(CheckoutFieldKey::EMAIL, 'Email', true, 2, CheckoutFieldKey::CONTACT_GROUP_PRIMARY, 'Укажите Telegram или email'),
                $this->field(CheckoutFieldKey::CITY, 'Город', true, 3),
                $this->field(CheckoutFieldKey::POSTAL_CODE, 'Почтовый индекс', true, 4),
                $this->field(CheckoutFieldKey::RECIPIENT_NAME, 'ФИО получателя', true, 5),
                $this->field(CheckoutFieldKey::RECIPIENT_PHONE, 'Телефон получателя', true, 6, null, 'Неважно какой'),
            ],
            paymentIds: [$card->id, $crypto->id, $cryptoFlowPay->id],
        );

        // Suppress unused variable warnings in analyzers
        unset($moscow, $spb, $tkAddress, $tkPickup, $post, $cryptoFlowPay);
    }

    /**
     * @param  array<int, string>  $cityScopes
     * @param  array<int, array<string, mixed>>  $fields
     * @param  array<int, int>  $paymentIds
     */
    private function seedDelivery(
        string $slug,
        string $name,
        string $shortDescription,
        int $sortOrder,
        array $cityScopes,
        array $fields,
        array $paymentIds,
    ): CheckoutDeliveryMethod {
        $delivery = CheckoutDeliveryMethod::query()->updateOrCreate(
            ['slug' => $slug],
            [
                'name' => $name,
                'short_description' => $shortDescription,
                'additional_text' => null,
                'city_scopes' => $cityScopes,
                'is_active' => true,
                'sort_order' => $sortOrder,
            ]
        );

        foreach ($fields as $field) {
            $delivery->fields()->updateOrCreate(
                ['field_key' => $field['field_key']],
                $field
            );
        }

        $sync = [];
        foreach (array_values($paymentIds) as $index => $paymentId) {
            $sync[$paymentId] = ['sort_order' => $index + 1];
        }
        $delivery->paymentMethods()->sync($sync);

        return $delivery;
    }

    /**
     * @return array<string, mixed>
     */
    private function field(
        string $key,
        string $label,
        bool $required,
        int $sortOrder,
        ?string $contactGroup = null,
        ?string $helperText = null,
        ?string $placeholder = null,
    ): array {
        return [
            'field_key' => $key,
            'label' => $label,
            'placeholder' => $placeholder,
            'helper_text' => $helperText,
            'is_required' => $required,
            'is_active' => true,
            'sort_order' => $sortOrder,
            'contact_group' => $contactGroup,
        ];
    }
}
