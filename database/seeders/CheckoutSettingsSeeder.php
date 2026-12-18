<?php

namespace Database\Seeders;

use App\Models\CheckoutDeliveryMethod;
use App\Models\CheckoutPaymentMethod;
use App\Models\OrderPayment;
use App\Models\PackageWeightSetting;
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

        // Never null-out SBP/card requisites on re-seed — preserve production values.
        $card = CheckoutPaymentMethod::query()->firstOrNew(['slug' => 'card-sbp']);
        $card->fill([
            'name' => 'Перевод на карту / СБП',
            'description' => 'Оплата по номеру карты или по СБП на номер телефона.',
            'warning_text' => null,
            'details' => $card->exists && filled($card->details)
                ? $card->details
                : "Переведите точную сумму заказа.\nВ комментарии к переводу укажите номер заказа.\nПосле перевода загрузите чек на странице оплаты.",
            'prepayment_threshold' => null,
            'prepayment_warning' => null,
            'is_active' => true,
            'sort_order' => 2,
        ]);
        $card->save();

        $crypto = CheckoutPaymentMethod::query()->updateOrCreate(
            ['slug' => 'crypto'],
            [
                'name' => 'Криптовалюта BTC / USDT TRC20',
                'description' => 'Оплата в BTC или USDT (TRC20).',
                'warning_text' => 'Важно: средства должны быть «чистыми». Переводы могут проходить AML-проверку. При выявлении проблемных средств заказ может быть отменён.',
                'details' => "Доступные валюты:\n• BTC\n• USDT TRC20\n\nАдрес для оплаты будет предоставлен менеджером.",
                'prepayment_threshold' => null,
                'prepayment_warning' => null,
                // Legacy combined method — replaced by crypto-btc / crypto-usdt.
                'is_active' => false,
                'sort_order' => 3,
            ]
        );

        $cryptoBtc = CheckoutPaymentMethod::query()->updateOrCreate(
            ['slug' => OrderPayment::METHOD_CRYPTO_BTC],
            [
                'name' => 'Bitcoin (BTC)',
                'description' => 'Оплата в сети Bitcoin. Сумма фиксируется по курсу на момент создания счёта.',
                'warning_text' => 'Переводите точную сумму в сети Bitcoin на адрес со страницы оплаты.',
                'details' => "Сеть: Bitcoin\nПосле оформления заказа откроется страница с адресом, QR-кодом и суммой в BTC.",
                'prepayment_threshold' => null,
                'prepayment_warning' => null,
                'is_active' => true,
                'sort_order' => 3,
            ]
        );

        $cryptoUsdt = CheckoutPaymentMethod::query()->updateOrCreate(
            ['slug' => OrderPayment::METHOD_CRYPTO_USDT],
            [
                'name' => 'USDT TRC-20',
                'description' => 'Оплата USDT только в сети TRON (TRC-20). Сумма фиксируется по курсу на момент создания счёта.',
                'warning_text' => 'Отправляйте USDT только в сети TRC-20. Перевод в другой сети может привести к потере средств.',
                'details' => "Сеть: TRON (TRC-20)\nПосле оформления заказа откроется страница с адресом, QR-кодом и суммой в USDT.",
                'prepayment_threshold' => null,
                'prepayment_warning' => null,
                'is_active' => true,
                'sort_order' => 4,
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
                'sort_order' => 5,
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
                $this->field(CheckoutFieldKey::EMAIL, 'Email', true, 0, null, null, 'email@example.com'),
                $this->field(CheckoutFieldKey::TELEGRAM, 'Telegram', false, 1),
                $this->field(CheckoutFieldKey::PHONE, 'Телефон', false, 2),
                $this->field(CheckoutFieldKey::METRO, 'Станция метро', false, 3),
                $this->field(CheckoutFieldKey::ADDRESS, 'Адрес', false, 4),
                $this->field(CheckoutFieldKey::COMMENT, 'Комментарий', false, 5, null, 'Удобное время и детали'),
            ],
            paymentIds: [$cash->id, $card->id, $cryptoBtc->id, $cryptoUsdt->id, $crypto->id, $cryptoFlowPay->id],
        );

        $spb = $this->seedDelivery(
            slug: 'spb-courier',
            name: 'Доставка курьером по Спб',
            shortDescription: 'Курьерская доставка по Санкт-Петербургу.',
            sortOrder: 2,
            cityScopes: [CheckoutCityScope::SAINT_PETERSBURG],
            fields: [
                $this->field(CheckoutFieldKey::EMAIL, 'Email', true, 0, null, null, 'email@example.com'),
                $this->field(CheckoutFieldKey::TELEGRAM, 'Telegram', false, 1),
                $this->field(CheckoutFieldKey::PHONE, 'Телефон', false, 2),
                $this->field(CheckoutFieldKey::METRO, 'Станция метро', false, 3),
                $this->field(CheckoutFieldKey::ADDRESS, 'Адрес', false, 4),
                $this->field(CheckoutFieldKey::COMMENT, 'Комментарий', false, 5, null, 'Удобное время и детали'),
            ],
            paymentIds: [$cash->id, $card->id, $cryptoBtc->id, $cryptoUsdt->id, $crypto->id, $cryptoFlowPay->id],
        );

        $tkAddress = $this->seedDelivery(
            slug: 'tk-courier-address',
            name: 'Доставка ТК курьером по адресу',
            shortDescription: 'Доставка транспортной компанией курьером до адреса.',
            sortOrder: 3,
            cityScopes: $allCities,
            fields: [
                $this->field(CheckoutFieldKey::EMAIL, 'Email', true, 0, null, null, 'email@example.com'),
                $this->field(CheckoutFieldKey::TELEGRAM, 'Telegram', false, 1),
                $this->field(CheckoutFieldKey::PHONE, 'Телефон', false, 2),
                $this->field(CheckoutFieldKey::CITY, 'Город', true, 3),
                $this->field(CheckoutFieldKey::ADDRESS, 'Адрес', false, 4),
                $this->field(CheckoutFieldKey::RECIPIENT_NAME, 'ФИО получателя', true, 5),
                $this->field(CheckoutFieldKey::RECIPIENT_PHONE, 'Телефон получателя', true, 6, null, 'Любой телефон для курьера'),
            ],
            paymentIds: [$card->id, $cryptoBtc->id, $cryptoUsdt->id, $crypto->id, $cryptoFlowPay->id],
        );

        $tkPickup = $this->seedDelivery(
            slug: 'tk-pickup',
            name: 'Доставка ТК до пункта выдачи',
            shortDescription: 'Доставка транспортной компанией до пункта выдачи.',
            sortOrder: 4,
            cityScopes: $allCities,
            fields: [
                $this->field(CheckoutFieldKey::EMAIL, 'Email', true, 0, null, null, 'email@example.com'),
                $this->field(CheckoutFieldKey::TELEGRAM, 'Telegram', false, 1),
                $this->field(CheckoutFieldKey::PHONE, 'Телефон', false, 2),
                $this->field(CheckoutFieldKey::CITY, 'Город', true, 3),
                $this->field(CheckoutFieldKey::PICKUP_POINT, 'Пункт выдачи', true, 4),
                $this->field(CheckoutFieldKey::RECIPIENT_NAME, 'ФИО получателя', true, 5),
                $this->field(CheckoutFieldKey::RECIPIENT_PHONE, 'Телефон получателя', true, 6, null, 'Неважно какой'),
            ],
            paymentIds: [$card->id, $cryptoBtc->id, $cryptoUsdt->id, $crypto->id, $cryptoFlowPay->id],
        );

        $post = $this->seedDelivery(
            slug: 'russian-post',
            name: 'Доставка почтой РФ',
            shortDescription: 'Доставка Почтой России.',
            sortOrder: 5,
            cityScopes: $allCities,
            fields: [
                $this->field(CheckoutFieldKey::EMAIL, 'Email', true, 0, null, null, 'email@example.com'),
                $this->field(CheckoutFieldKey::TELEGRAM, 'Telegram', false, 1),
                $this->field(CheckoutFieldKey::PHONE, 'Телефон', false, 2),
                $this->field(CheckoutFieldKey::CITY, 'Город', true, 3),
                $this->field(CheckoutFieldKey::POSTAL_CODE, 'Почтовый индекс', true, 4),
                $this->field(CheckoutFieldKey::RECIPIENT_NAME, 'ФИО получателя', true, 5),
                $this->field(CheckoutFieldKey::RECIPIENT_PHONE, 'Телефон получателя', true, 6, null, 'Неважно какой'),
            ],
            paymentIds: [$card->id, $cryptoBtc->id, $cryptoUsdt->id, $crypto->id, $cryptoFlowPay->id],
        );

        // Defaults only on first create — never overwrite admin-edited values.
        if (\Illuminate\Support\Facades\Schema::hasTable('package_weight_settings')) {
            PackageWeightSetting::current();
        }

        // Suppress unused variable warnings in analyzers
        unset($moscow, $spb, $tkAddress, $tkPickup, $post, $cryptoFlowPay, $cryptoBtc, $cryptoUsdt);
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

        // Hide delivery date from checkout without deleting historical field rows.
        $delivery->fields()
            ->where('field_key', CheckoutFieldKey::DELIVERY_DATE)
            ->update([
                'is_active' => false,
                'is_required' => false,
                'contact_group' => null,
            ]);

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
