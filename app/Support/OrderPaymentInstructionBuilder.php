<?php

namespace App\Support;

use App\Models\CheckoutPaymentMethod;
use App\Models\OrderPayment;

class OrderPaymentInstructionBuilder
{
    /**
     * @return array{
     *     payment_method_name: string,
     *     payment_method_slug: string,
     *     payment_status: string,
     *     payment_status_label: string,
     *     headline: string,
     *     steps: list<string>,
     *     fields: list<array{label: string, value: string, mono?: bool}>,
     *     action_url: ?string,
     *     action_label: ?string,
     *     notes: list<string>
     * }
     */
    public static function build(
        string $paymentMethodSlug,
        string $paymentMethodName,
        ?OrderPayment $payment,
        ?string $paymentAccessToken,
        ?string $flowPayHostedUrl,
        bool $manualCryptoRedirect,
        ?CheckoutPaymentMethod $paymentMethodModel = null,
    ): array {
        $status = $payment?->status ?? OrderPaymentStatus::PENDING;
        $base = [
            'payment_method_name' => $paymentMethodName,
            'payment_method_slug' => $paymentMethodSlug,
            'payment_status' => $status,
            'payment_status_label' => OrderPaymentStatus::label($status),
            'headline' => '',
            'steps' => [],
            'fields' => [],
            'action_url' => null,
            'action_label' => null,
            'notes' => [],
        ];

        $payCurrency = strtoupper((string) ($payment?->pay_currency ?? ''));
        $isManualCrypto = $payment?->isManualCrypto() ?? false;

        if (
            $paymentMethodSlug === OrderPayment::METHOD_CRYPTO_BTC
            || ($isManualCrypto && $payCurrency === 'BTC')
        ) {
            return self::btc($base, $payment, $paymentAccessToken, $manualCryptoRedirect);
        }

        if (
            $paymentMethodSlug === OrderPayment::METHOD_CRYPTO_USDT
            || ($isManualCrypto && $payCurrency === 'USDT')
        ) {
            return self::usdt($base, $payment, $paymentAccessToken, $manualCryptoRedirect);
        }

        if ($paymentMethodSlug === OrderPayment::METHOD_CARD_SBP) {
            return self::sbp($base, $payment, $paymentAccessToken, $paymentMethodModel);
        }

        if ($paymentMethodSlug === OrderPayment::METHOD_CRYPTO_FLOWPAY) {
            return self::flowPay($base, $payment, $flowPayHostedUrl);
        }

        if ($paymentMethodSlug === 'cash') {
            return self::cash($base, $paymentMethodModel);
        }

        return self::generic($base, $payment, $paymentAccessToken, $paymentMethodModel);
    }

    /**
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private static function btc(array $base, ?OrderPayment $payment, ?string $token, bool $hasPage): array
    {
        $base['headline'] = 'Оплата Bitcoin (BTC)';

        if (! $payment || ! $payment->isManualCrypto()) {
            $base['steps'] = [
                'Заказ сохранён, но платёжные реквизиты BTC пока недоступны.',
                'Свяжитесь с менеджером или откройте страницу заказа позже.',
            ];

            return $base;
        }

        $details = $payment->payment_details ?? [];
        $address = (string) ($details['wallet_address'] ?? '');
        $amount = (string) ($payment->pay_amount ?? $details['pay_amount'] ?? '');
        $amountRub = (float) ($details['amount_rub'] ?? $payment->amount ?? 0);

        $base['fields'] = array_values(array_filter([
            ['label' => 'Сеть', 'value' => 'Bitcoin'],
            $address !== '' ? ['label' => 'Адрес получения BTC', 'value' => $address, 'mono' => true] : null,
            $amount !== '' ? ['label' => 'Сумма к оплате', 'value' => $amount.' BTC', 'mono' => true] : null,
            $amountRub > 0 ? ['label' => 'Эквивалент', 'value' => self::money($amountRub).' ₽'] : null,
        ]));

        $base['steps'] = [
            'Переведите точную сумму BTC на указанный адрес.',
            'TXID на этом этапе указывать не нужно — мы отследим поступление автоматически.',
            'После зачисления средств статус заказа обновится.',
        ];
        $base['notes'][] = 'Отправляйте BTC только в сети Bitcoin. Другие сети не поддерживаются.';

        if ($hasPage && filled($token)) {
            $base['action_url'] = route('order.crypto-payment', [
                'orderNumber' => $payment->order_number,
                'token' => $token,
            ]);
            $base['action_label'] = 'Открыть страницу оплаты BTC';
        }

        return $base;
    }

    /**
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private static function usdt(array $base, ?OrderPayment $payment, ?string $token, bool $hasPage): array
    {
        $base['headline'] = 'Оплата USDT (TRC-20)';

        if (! $payment || ! $payment->isManualCrypto()) {
            $base['steps'] = [
                'Заказ сохранён, но платёжные реквизиты USDT пока недоступны.',
                'Свяжитесь с менеджером или откройте страницу заказа позже.',
            ];

            return $base;
        }

        $details = $payment->payment_details ?? [];
        $address = (string) ($details['wallet_address'] ?? '');
        $amount = (string) ($payment->pay_amount ?? $details['pay_amount'] ?? '');
        $amountRub = (float) ($details['amount_rub'] ?? $payment->amount ?? 0);

        $base['fields'] = array_values(array_filter([
            ['label' => 'Актив', 'value' => 'USDT'],
            ['label' => 'Сеть', 'value' => 'TRON (TRC-20)'],
            $address !== '' ? ['label' => 'Адрес получения USDT', 'value' => $address, 'mono' => true] : null,
            $amount !== '' ? ['label' => 'Сумма к оплате', 'value' => $amount.' USDT', 'mono' => true] : null,
            $amountRub > 0 ? ['label' => 'Эквивалент', 'value' => self::money($amountRub).' ₽'] : null,
        ]));

        $base['steps'] = [
            'Переведите точную сумму USDT только в сети TRC-20 (TRON).',
            'Не отправляйте USDT в ERC-20, BEP-20 и других сетях — средства могут быть утеряны.',
            'После зачисления средств статус заказа обновится.',
        ];

        if ($hasPage && filled($token)) {
            $base['action_url'] = route('order.crypto-payment', [
                'orderNumber' => $payment->order_number,
                'token' => $token,
            ]);
            $base['action_label'] = 'Открыть страницу оплаты USDT';
        }

        return $base;
    }

    /**
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private static function sbp(
        array $base,
        ?OrderPayment $payment,
        ?string $token,
        ?CheckoutPaymentMethod $method,
    ): array {
        $base['headline'] = 'Оплата переводом на карту / СБП';
        $details = $payment?->payment_details
            ?? ($method ? $method->requisiteSnapshot() : []);

        foreach ([
            'recipient_name' => 'Получатель',
            'sbp_phone' => 'Телефон СБП',
            'card_number' => 'Номер карты',
            'bank_name' => 'Банк',
        ] as $key => $label) {
            $value = trim((string) ($details[$key] ?? ''));
            if ($value !== '') {
                $base['fields'][] = [
                    'label' => $label,
                    'value' => $value,
                    'mono' => in_array($key, ['card_number', 'sbp_phone'], true),
                ];
            }
        }

        $instruction = trim((string) ($details['instruction'] ?? $method?->details ?? ''));
        if ($instruction !== '') {
            $base['steps'][] = $instruction;
        } else {
            $base['steps'][] = 'Переведите точную сумму заказа по реквизитам ниже.';
        }

        $base['steps'][] = 'В комментарии к переводу укажите номер заказа.';
        $base['steps'][] = 'После перевода загрузите чек на странице оплаты заказа.';

        if ($payment && filled($token)) {
            $base['action_url'] = route('order.payment', [
                'orderNumber' => $payment->order_number,
                'token' => $token,
            ]);
            $base['action_label'] = 'Открыть страницу оплаты и загрузить чек';
        } elseif ($base['fields'] === []) {
            $base['steps'] = [
                'Заказ сохранён. Реквизиты для оплаты появятся на странице оплаты или будут сообщены менеджером.',
            ];
        }

        return $base;
    }

    /**
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private static function flowPay(array $base, ?OrderPayment $payment, ?string $hostedUrl): array
    {
        $base['headline'] = 'Оплата криптовалютой (FlowPay)';
        $url = $hostedUrl ?: ($payment?->hosted_url);

        if (filled($url)) {
            $base['steps'] = [
                'Перейдите по защищённой ссылке FlowPay и завершите оплату.',
                'После успешной оплаты статус заказа обновится автоматически.',
            ];
            $base['action_url'] = (string) $url;
            $base['action_label'] = 'Перейти к оплате FlowPay';

            if ($payment) {
                $details = $payment->payment_details ?? [];
                if (! empty($details['amount_usd'])) {
                    $base['fields'][] = [
                        'label' => 'Сумма к оплате',
                        'value' => number_format((float) $details['amount_usd'], 2, '.', ' ').' '
                            .strtoupper((string) ($payment->charge_currency ?: 'USD')),
                    ];
                }
                $base['fields'][] = [
                    'label' => 'Сумма заказа',
                    'value' => self::money((float) $payment->amount).' ₽',
                ];
            }

            return $base;
        }

        $base['steps'] = [
            'Заказ сохранён, но платёжная ссылка FlowPay сейчас недоступна.',
            'Попробуйте открыть страницу оплаты позже или свяжитесь с менеджером.',
        ];

        return $base;
    }

    /**
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private static function cash(array $base, ?CheckoutPaymentMethod $method): array
    {
        $base['headline'] = 'Оплата при получении';
        $details = trim((string) ($method?->details ?? ''));
        $base['steps'] = $details !== ''
            ? [$details]
            : ['Оплата производится при получении заказа наличными или способом, согласованным с курьером.'];

        if (filled($method?->warning_text)) {
            $base['notes'][] = trim((string) $method->warning_text);
        }

        return $base;
    }

    /**
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private static function generic(
        array $base,
        ?OrderPayment $payment,
        ?string $token,
        ?CheckoutPaymentMethod $method,
    ): array {
        $base['headline'] = 'Оплата: '.$base['payment_method_name'];
        $details = trim((string) ($method?->details ?? ''));

        if ($details !== '') {
            $base['steps'][] = $details;
        } else {
            $base['steps'][] = 'Следуйте инструкциям выбранного способа оплаты. При необходимости менеджер свяжется с вами.';
        }

        if ($payment && filled($token) && $payment->payment_method === OrderPayment::METHOD_CARD_SBP) {
            $base['action_url'] = route('order.payment', [
                'orderNumber' => $payment->order_number,
                'token' => $token,
            ]);
            $base['action_label'] = 'Открыть страницу оплаты';
        }

        return $base;
    }

    private static function money(float $amount): string
    {
        return number_format($amount, 0, '.', ' ');
    }
}
