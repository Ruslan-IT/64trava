<?php

namespace App\Services;

use App\Models\Country;
use App\Models\PackageWeightSetting;
use App\Support\CheckoutCityScope;
use App\Support\PackageWeightResult;
use App\Support\PochtaTariffQuote;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class PochtaTariffService
{
    public const DELIVERY_SLUG = 'russian-post';

    public const DEFAULT_DOMESTIC_OBJECT = '4030';

    public const DEFAULT_INTERNATIONAL_OBJECT = '4031';

    private const ENDPOINT = 'https://tariff.pochta.ru/v2/calculate/tariff';

    private const CACHE_TTL_SECONDS = 600;

    public function __construct(
        private readonly PackageWeightCalculator $packageWeightCalculator,
    ) {}

    public function isRussianPost(?string $deliverySlug): bool
    {
        return $deliverySlug === self::DELIVERY_SLUG;
    }

    public function resolveCountry(?Country $country, ?string $cityScope = null): ?Country
    {
        if ($country) {
            return $country;
        }

        // Legacy checkout payloads may only send city_scope (Moscow/SPb/other).
        if ($cityScope !== null && array_key_exists($cityScope, CheckoutCityScope::options())) {
            return Country::query()->where('slug', Country::SLUG_RUSSIA)->first();
        }

        return null;
    }

    /**
     * @param  array<int|string, array{variant_id?: int, quantity?: int|float|string}>  $cart
     */
    public function quoteFromCart(
        array $cart,
        ?Country $country,
        ?string $destinationPostalCode,
        ?PackageWeightSetting $settings = null,
        ?PackageWeightResult $weight = null,
        ?string $cityScope = null,
    ): PochtaTariffQuote {
        $settings ??= PackageWeightSetting::current();
        $weight ??= $this->packageWeightCalculator->calculateFromCart($cart);

        return $this->quote(
            $weight,
            $this->resolveCountry($country, $cityScope),
            $destinationPostalCode,
            $settings,
        );
    }

    public function quote(
        PackageWeightResult $weight,
        ?Country $country,
        ?string $destinationPostalCode,
        ?PackageWeightSetting $settings = null,
    ): PochtaTariffQuote {
        $settings ??= PackageWeightSetting::current();

        $from = preg_replace('/\D+/', '', (string) $settings->origin_postal_code) ?: '';
        if ($from === '') {
            return PochtaTariffQuote::fail(
                'Не задан почтовый индекс отправления. Укажите его в настройках веса посылки.',
                'config'
            );
        }

        if (! $weight->isComplete) {
            return PochtaTariffQuote::fail(
                'Не удалось рассчитать вес: у части товаров не заданы данные для веса. Обратитесь к менеджеру или выберите другой способ доставки.',
                'weight'
            );
        }

        $weightGrams = $weight->totalWeightGramsCeil();
        if ($weightGrams <= 0) {
            return PochtaTariffQuote::fail(
                'Вес отправления некорректен для расчёта тарифа.',
                'weight'
            );
        }

        if (! $country) {
            return PochtaTariffQuote::fail('Выберите страну доставки.', 'geo');
        }

        if ($country->isRussia()) {
            $to = preg_replace('/\D+/', '', (string) $destinationPostalCode) ?: '';
            if (strlen($to) !== 6) {
                return PochtaTariffQuote::fail(
                    'Укажите корректный 6-значный почтовый индекс получателя.',
                    'geo'
                );
            }

            $object = $settings->domesticObjectCode();

            return $this->requestTariff(
                query: [
                    'object' => $object,
                    'from' => $from,
                    'to' => $to,
                    'weight' => $weightGrams,
                ],
                meta: [
                    'direction' => 'domestic',
                    'from' => $from,
                    'to' => $to,
                    'country_to' => null,
                    'weight' => $weightGrams,
                    'object' => $object,
                    'weight_snapshot' => $weight->toArray(),
                ],
            );
        }

        $countryTo = $country->pochta_country_code;
        if (! $countryTo) {
            return PochtaTariffQuote::fail(
                'Автоматический расчёт доставки в выбранную страну пока недоступен.',
                'geo'
            );
        }

        $object = $settings->internationalObjectCode();

        return $this->requestTariff(
            query: [
                'object' => $object,
                'from' => $from,
                'country-to' => (int) $countryTo,
                'weight' => $weightGrams,
            ],
            meta: [
                'direction' => 'international',
                'from' => $from,
                'to' => null,
                'country_to' => (int) $countryTo,
                'weight' => $weightGrams,
                'object' => $object,
                'weight_snapshot' => $weight->toArray(),
            ],
        );
    }

    /**
     * @param  array<string, scalar>  $query
     * @param  array<string, mixed>  $meta
     */
    private function requestTariff(array $query, array $meta): PochtaTariffQuote
    {
        $cacheKey = 'pochta.tariff.'.sha1(json_encode($query, JSON_UNESCAPED_UNICODE));

        try {
            $payload = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($query) {
                $response = Http::timeout(15)
                    ->acceptJson()
                    ->get(self::ENDPOINT, array_merge($query, ['json' => true]));

                if (! $response->successful()) {
                    return [
                        '_http_error' => true,
                        'status' => $response->status(),
                        'body' => mb_substr($response->body(), 0, 2000),
                    ];
                }

                $json = $response->json();
                if (! is_array($json)) {
                    return ['_parse_error' => true, 'body' => mb_substr($response->body(), 0, 2000)];
                }

                return $json;
            });
        } catch (Throwable $exception) {
            Log::error('Pochta tariff request failed', [
                'message' => $exception->getMessage(),
                'query' => $query,
            ]);

            return PochtaTariffQuote::fail(
                'Сервис Почты России временно недоступен. Попробуйте позже или выберите другой способ доставки.'
            );
        }

        if (! is_array($payload)) {
            return PochtaTariffQuote::fail('Некорректный ответ тарифа Почты России.');
        }

        if (! empty($payload['_http_error']) || ! empty($payload['_parse_error'])) {
            Cache::forget($cacheKey);
            Log::warning('Pochta tariff bad response', [
                'query' => $query,
                'payload' => $payload,
            ]);

            return PochtaTariffQuote::fail(
                'Не удалось получить тариф Почты России. Попробуйте позже или выберите другой способ доставки.'
            );
        }

        if (! empty($payload['errors'])) {
            Cache::forget($cacheKey);
            $message = $this->formatApiErrors($payload['errors']);

            Log::info('Pochta tariff returned errors', [
                'query' => $query,
                'errors' => $payload['errors'],
            ]);

            return PochtaTariffQuote::fail(
                $message !== ''
                    ? $message
                    : 'Направление недоступно для автоматического расчёта тарифа.'
            );
        }

        if (! array_key_exists('paynds', $payload) || ! is_numeric($payload['paynds'])) {
            Cache::forget($cacheKey);

            return PochtaTariffQuote::fail('В ответе Почты России нет итоговой стоимости.');
        }

        $currency = $payload['currency'] ?? null;
        if ($currency !== null && $currency !== '' && strtoupper((string) $currency) !== 'RUB') {
            return PochtaTariffQuote::fail(
                'Автоматический расчёт для этой валюты тарифа пока недоступен.'
            );
        }

        $amountRub = ((float) $payload['paynds']) / 100;
        if ($amountRub <= 0) {
            return PochtaTariffQuote::fail('Получена некорректная стоимость доставки.');
        }

        $snapshot = [
            'provider' => 'pochta',
            'calculated_at' => now()->toIso8601String(),
            'from' => $meta['from'],
            'to' => $meta['to'],
            'country_to' => $meta['country_to'],
            'weight' => $meta['weight'],
            'object' => $meta['object'],
            'direction' => $meta['direction'],
            'paynds' => (int) $payload['paynds'],
            'pay' => isset($payload['pay']) && is_numeric($payload['pay']) ? (int) $payload['pay'] : null,
            'nds' => isset($payload['nds']) && is_numeric($payload['nds']) ? (int) $payload['nds'] : null,
            'currency' => 'RUB',
            'amount_rub' => round($amountRub, 2),
            'caption' => $payload['name'] ?? ($payload['caption'] ?? null),
            'weight_complete' => (bool) ($meta['weight_snapshot']['is_complete'] ?? false),
        ];

        return PochtaTariffQuote::success(
            amountRub: round($amountRub, 2),
            snapshot: $snapshot,
            message: 'Предварительная стоимость доставки Почтой России: '
                .number_format($amountRub, 0, ',', ' ').' ₽',
        );
    }

    private function formatApiErrors(mixed $errors): string
    {
        if (! is_array($errors)) {
            return '';
        }

        $parts = [];
        foreach ($errors as $error) {
            if (is_string($error) && trim($error) !== '') {
                $parts[] = trim($error);
                continue;
            }
            if (is_array($error)) {
                $msg = $error['msg'] ?? $error['message'] ?? $error['text'] ?? null;
                if (is_string($msg) && trim($msg) !== '') {
                    $parts[] = trim($msg);
                }
            }
        }

        return implode(' ', $parts);
    }
}
