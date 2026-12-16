<?php

namespace App\Support;

use App\Models\CheckoutDeliveryField;
use App\Models\CheckoutDeliveryMethod;
use App\Models\CheckoutPaymentMethod;
use App\Models\City;
use App\Models\Country;
use App\Models\OrderPayment;
use App\Models\Region;
use App\Services\CryptoWalletSettingsService;
use App\Services\FlowPaySettingsService;
use App\Services\ManualCryptoInvoiceService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CheckoutSubmission
{
    /**
     * @return array{
     *     delivery: CheckoutDeliveryMethod,
     *     payment: CheckoutPaymentMethod,
     *     fields: array<string, string>,
     *     city: string,
     *     country: ?Country,
     *     region: ?Region,
     *     city_model: ?City,
     *     country_name: string,
     *     region_name: string,
     *     city_name: string,
     *     validated: array<string, mixed>
     * }
     */
    public static function validate(array $input): array
    {
        $hasGeo = array_key_exists('country_id', $input) && filled($input['country_id'] ?? null);

        if ($hasGeo) {
            return self::validateWithGeo($input);
        }

        return self::validateLegacyCityScope($input);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function validateWithGeo(array $input): array
    {
        $baseValidator = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'country_id' => ['required', 'integer', 'exists:countries,id'],
            'region_id' => ['nullable', 'integer', 'exists:regions,id'],
            'city_id' => ['nullable', 'integer', 'exists:cities,id'],
            'custom_city' => ['nullable', 'string', 'max:255'],
            'city_scope' => ['nullable', 'string', Rule::in(array_keys(CheckoutCityScope::options()))],
            'delivery' => ['required', 'string', 'max:100'],
            'payment_method' => ['required', 'string', 'max:100'],
            'promo_code' => ['nullable', 'string', 'max:100'],
            'fields' => ['nullable', 'array'],
        ], [
            'country_id.required' => 'Выберите страну.',
            'custom_city.required' => 'Укажите ваш город.',
            'region_id.required' => 'Выберите регион.',
        ]);

        if ($baseValidator->fails()) {
            throw new ValidationException($baseValidator);
        }

        $validated = $baseValidator->validated();

        /** @var Country|null $country */
        $country = Country::query()
            ->where('id', $validated['country_id'])
            ->where('is_active', true)
            ->first();

        if (! $country) {
            throw ValidationException::withMessages([
                'country_id' => 'Выбранная страна недоступна.',
            ]);
        }

        $region = null;
        $city = null;
        $customCity = trim((string) ($validated['custom_city'] ?? ''));

        if ($country->has_region_directory) {
            if (empty($validated['region_id'])) {
                throw ValidationException::withMessages([
                    'region_id' => 'Выберите регион.',
                ]);
            }

            $region = Region::query()
                ->where('id', $validated['region_id'])
                ->where('country_id', $country->id)
                ->where('is_active', true)
                ->first();

            if (! $region) {
                throw ValidationException::withMessages([
                    'region_id' => 'Выбранный регион недоступен для этой страны.',
                ]);
            }

            if (! empty($validated['city_id'])) {
                $city = City::query()
                    ->where('id', $validated['city_id'])
                    ->where('region_id', $region->id)
                    ->where('is_active', true)
                    ->first();

                if (! $city) {
                    throw ValidationException::withMessages([
                        'city_id' => 'Выбранный город не принадлежит выбранному региону.',
                    ]);
                }

                // Text edited after picking a directory city — keep free text, drop id binding.
                if ($customCity !== '' && ! self::cityTextMatches($city, $customCity)) {
                    $city = null;
                } elseif ($customCity === '') {
                    $customCity = $city->displayName();
                    $validated['custom_city'] = $customCity;
                }
            }

            if ($customCity === '') {
                throw ValidationException::withMessages([
                    'custom_city' => 'Укажите ваш город.',
                ]);
            }
        } else {
            if ($customCity === '') {
                throw ValidationException::withMessages([
                    'custom_city' => 'Укажите ваш город.',
                ]);
            }
        }

        $cityScope = CheckoutGeo::resolveCityScope($country, $region, $city, $customCity);
        $validated['city_scope'] = $cityScope;

        $cityName = CheckoutGeo::displayCity($country, $region, $city, $customCity, $cityScope);
        $displayCity = implode(', ', array_filter([
            $country->name,
            $region?->name,
            $cityName !== $country->name ? $cityName : null,
        ]));

        return self::finishValidation($input, $validated, $cityScope, $displayCity, [
            'country' => $country,
            'region' => $region,
            'city_model' => $city,
            'country_name' => $country->name,
            'region_name' => $region?->name ?? '',
            'city_name' => $cityName,
        ]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function validateLegacyCityScope(array $input): array
    {
        $baseValidator = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'city_scope' => ['required', 'string', Rule::in(array_keys(CheckoutCityScope::options()))],
            'custom_city' => [
                'nullable',
                'string',
                'max:255',
                Rule::requiredIf(fn () => ($input['city_scope'] ?? null) === CheckoutCityScope::OTHER),
            ],
            'delivery' => ['required', 'string', 'max:100'],
            'payment_method' => ['required', 'string', 'max:100'],
            'promo_code' => ['nullable', 'string', 'max:100'],
            'fields' => ['nullable', 'array'],
        ], [
            'custom_city.required' => 'Укажите ваш город.',
        ]);

        if ($baseValidator->fails()) {
            throw new ValidationException($baseValidator);
        }

        $validated = $baseValidator->validated();
        $cityScope = $validated['city_scope'];
        $cityLabel = self::resolveCity(
            $cityScope,
            (string) ($validated['custom_city'] ?? ''),
            self::normalizeFieldValues($input['fields'] ?? [])
        );

        return self::finishValidation($input, $validated, $cityScope, $cityLabel, [
            'country' => null,
            'region' => null,
            'city_model' => null,
            'country_name' => '',
            'region_name' => '',
            'city_name' => $cityLabel,
        ]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $validated
     * @param  array{
     *     country: ?Country,
     *     region: ?Region,
     *     city_model: ?City,
     *     country_name: string,
     *     region_name: string,
     *     city_name: string
     * }  $geo
     * @return array<string, mixed>
     */
    private static function finishValidation(
        array $input,
        array $validated,
        string $cityScope,
        string $cityLabel,
        array $geo,
    ): array
    {

        $delivery = CheckoutDeliveryMethod::query()
            ->with([
                'fields' => fn ($query) => $query
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('id'),
                'paymentMethods' => fn ($query) => $query
                    ->where('checkout_payment_methods.is_active', true),
            ])
            ->where('slug', $validated['delivery'])
            ->where('is_active', true)
            ->first();

        if (! $delivery || ! in_array($cityScope, $delivery->city_scopes ?? [], true)) {
            throw ValidationException::withMessages([
                'delivery' => 'Выбранный способ доставки недоступен для этого города.',
            ]);
        }

        $payment = $delivery->paymentMethods
            ->firstWhere('slug', $validated['payment_method']);

        if (! $payment) {
            throw ValidationException::withMessages([
                'payment_method' => 'Выбранный способ оплаты недоступен для этой доставки.',
            ]);
        }

        $flowPaySettings = app(FlowPaySettingsService::class);
        $cryptoWallets = app(CryptoWalletSettingsService::class);

        // Legacy manual crypto must not be accepted while FlowPay hosted checkout is ready.
        // Do not silently remap slug — reject so the buyer re-selects crypto-flowpay.
        if ($payment->slug === 'crypto' && $flowPaySettings->canCreatePayments()) {
            throw ValidationException::withMessages([
                'payment_method' => 'Способ оплаты «Криптовалюта» устарел. Выберите «Криптовалюта (FlowPay)».',
            ]);
        }

        if ($payment->slug === OrderPayment::METHOD_CRYPTO_FLOWPAY) {
            if (! $flowPaySettings->canCreatePayments()) {
                throw ValidationException::withMessages([
                    'payment_method' => $flowPaySettings->unavailableReason(),
                ]);
            }
        }

        $manualCryptoAsset = ManualCryptoInvoiceService::assetForPaymentMethodSlug($payment->slug);

        if ($manualCryptoAsset !== null && ! $cryptoWallets->canAccept($manualCryptoAsset)) {
            throw ValidationException::withMessages([
                'payment_method' => $cryptoWallets->unavailableReason($manualCryptoAsset),
            ]);
        }

        $fieldValues = self::normalizeFieldValues($input['fields'] ?? []);

        // Geo directory already collected the city — reuse it for legacy delivery "city" fields.
        if (
            ($fieldValues[CheckoutFieldKey::CITY] ?? '') === ''
            && ($geo['city_name'] ?? '') !== ''
        ) {
            $fieldValues[CheckoutFieldKey::CITY] = $geo['city_name'];
        }

        $checkoutFields = self::checkoutFields($delivery->fields);
        $fieldRules = self::fieldRules($checkoutFields);

        $fieldsValidator = Validator::make(
            ['fields' => $fieldValues],
            $fieldRules,
            [
                'fields.email.required' => 'Укажите email.',
                'fields.email.email' => 'Укажите корректный email.',
            ],
            self::fieldAttributeNames($checkoutFields)
        );

        // Contact groups no longer require “at least one” filled field.
        // Phone and Telegram are independent optional inputs; email is always required above.

        if ($fieldsValidator->fails()) {
            throw new ValidationException($fieldsValidator);
        }

        return [
            'delivery' => $delivery,
            'payment' => $payment,
            'fields' => $fieldValues,
            'city' => $cityLabel,
            'country' => $geo['country'],
            'region' => $geo['region'],
            'city_model' => $geo['city_model'],
            'country_name' => $geo['country_name'],
            'region_name' => $geo['region_name'],
            'city_name' => $geo['city_name'],
            'validated' => $validated,
        ];
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, string>
     */
    public static function normalizeFieldValues(array $fields): array
    {
        $normalized = [];

        foreach ($fields as $key => $value) {
            if (! is_string($key)) {
                continue;
            }

            $normalized[$key] = is_scalar($value) ? trim((string) $value) : '';
        }

        return $normalized;
    }

    /**
     * Active checkout fields with email forced in and delivery_date removed.
     *
     * @param  Collection<int, CheckoutDeliveryField>  $fields
     * @return Collection<int, CheckoutDeliveryField>
     */
    public static function checkoutFields(Collection $fields): Collection
    {
        $normalized = $fields
            ->reject(fn (CheckoutDeliveryField $field) => $field->field_key === CheckoutFieldKey::DELIVERY_DATE)
            ->values();

        if (! $normalized->contains(fn (CheckoutDeliveryField $field) => $field->field_key === CheckoutFieldKey::EMAIL)) {
            $normalized->prepend(self::emailFieldDefinition());
        }

        return $normalized
            ->sortBy(fn (CheckoutDeliveryField $field) => $field->field_key === CheckoutFieldKey::EMAIL
                ? -1
                : (int) $field->sort_order)
            ->values();
    }

    public static function emailFieldDefinition(): CheckoutDeliveryField
    {
        return new CheckoutDeliveryField([
            'field_key' => CheckoutFieldKey::EMAIL,
            'label' => 'Email',
            'placeholder' => 'email@example.com',
            'helper_text' => null,
            'is_required' => true,
            'is_active' => true,
            'sort_order' => 0,
            'contact_group' => null,
        ]);
    }

    /**
     * @param  Collection<int, CheckoutDeliveryField>  $fields
     * @return array<string, array<int, string>>
     */
    public static function fieldRules(Collection $fields): array
    {
        $rules = [];

        foreach ($fields as $field) {
            $key = 'fields.'.$field->field_key;

            // Email is always required for every order, regardless of delivery/payment.
            if ($field->field_key === CheckoutFieldKey::EMAIL) {
                $rules[$key] = ['required', 'string', 'email', 'max:500'];

                continue;
            }

            // Always optional contact / comment / address fields.
            if (in_array($field->field_key, [
                CheckoutFieldKey::PHONE,
                CheckoutFieldKey::TELEGRAM,
                CheckoutFieldKey::ADDRESS,
                CheckoutFieldKey::COMMENT,
            ], true)) {
                $rules[$key] = ['nullable', 'string', 'max:'.($field->field_key === CheckoutFieldKey::COMMENT ? 1000 : 500)];

                continue;
            }

            // Delivery date is removed from checkout — never require it.
            if ($field->field_key === CheckoutFieldKey::DELIVERY_DATE) {
                $rules[$key] = ['nullable', 'string', 'max:500'];

                continue;
            }

            // Metro UI is temporarily hidden — never require it while the section is disabled.
            if ($field->field_key === CheckoutFieldKey::METRO && ! CheckoutFieldKey::METRO_SECTION_ENABLED) {
                $rules[$key] = ['nullable', 'string', 'max:500'];

                continue;
            }

            if (filled($field->contact_group)) {
                $rules[$key] = ['nullable', 'string', 'max:500'];

                continue;
            }

            $rules[$key] = [
                $field->is_required ? 'required' : 'nullable',
                'string',
                'max:'.($field->field_key === CheckoutFieldKey::COMMENT ? 1000 : 500),
            ];
        }

        // Guarantee email rule even if the delivery method has no email field row.
        if (! array_key_exists('fields.email', $rules)) {
            $rules['fields.email'] = ['required', 'string', 'email', 'max:500'];
        }

        return $rules;
    }

    /**
     * @param  Collection<int, CheckoutDeliveryField>  $fields
     * @return array<string, string>
     */
    public static function fieldAttributeNames(Collection $fields): array
    {
        $names = [];

        foreach ($fields as $field) {
            $names['fields.'.$field->field_key] = $field->label;
        }

        return $names;
    }

    /**
     * @param  Collection<int, CheckoutDeliveryField>  $fields
     * @param  array<string, string>  $fieldValues
     */
    public static function validateContactGroups($validator, Collection $fields, array $fieldValues): void
    {
        $groups = $fields
            ->filter(fn (CheckoutDeliveryField $field) => filled($field->contact_group))
            ->groupBy('contact_group');

        foreach ($groups as $groupFields) {
            $groupRequired = $groupFields->contains(
                fn (CheckoutDeliveryField $field) => $field->is_required
            );

            if (! $groupRequired) {
                continue;
            }

            $anyFilled = $groupFields->contains(
                fn (CheckoutDeliveryField $field) => filled($fieldValues[$field->field_key] ?? null)
            );

            if ($anyFilled) {
                continue;
            }

            $message = $groupFields
                ->map(fn (CheckoutDeliveryField $field) => $field->helper_text)
                ->filter()
                ->first() ?: 'Заполните хотя бы одно из контактных полей.';

            foreach ($groupFields as $field) {
                $validator->errors()->add('fields.'.$field->field_key, $message);
            }
        }
    }

    private static function cityTextMatches(City $city, string $typed): bool
    {
        $typed = mb_strtolower(trim($typed));

        return in_array($typed, [
            mb_strtolower($city->name),
            mb_strtolower($city->displayName()),
        ], true);
    }

    /**
     * @param  array<string, string>  $fields
     */
    public static function resolveCity(string $cityScope, string $customCity, array $fields): string
    {
        if ($cityScope === CheckoutCityScope::OTHER) {
            return $customCity !== ''
                ? $customCity
                : (string) ($fields[CheckoutFieldKey::CITY] ?? '');
        }

        return CheckoutCityScope::options()[$cityScope]
            ?? (string) ($fields[CheckoutFieldKey::CITY] ?? '');
    }

    /**
     * @param  array<string, string>  $fields
     */
    public static function resolvePhone(array $fields): string
    {
        foreach ([
            CheckoutFieldKey::PHONE,
            CheckoutFieldKey::RECIPIENT_PHONE,
            CheckoutFieldKey::TELEGRAM,
        ] as $key) {
            if (filled($fields[$key] ?? null)) {
                return (string) $fields[$key];
            }
        }

        return '';
    }

    /**
     * @param  array<string, string>  $fields
     */
    public static function resolveEmail(array $fields): string
    {
        return (string) ($fields[CheckoutFieldKey::EMAIL] ?? '');
    }

    /**
     * @param  array<string, string>  $fields
     */
    public static function resolveAddress(array $fields): string
    {
        $parts = [];

        if (filled($fields[CheckoutFieldKey::METRO] ?? null)) {
            $parts[] = 'м. '.$fields[CheckoutFieldKey::METRO];
        }

        if (filled($fields[CheckoutFieldKey::ADDRESS] ?? null)) {
            $parts[] = $fields[CheckoutFieldKey::ADDRESS];
        }

        if (filled($fields[CheckoutFieldKey::PICKUP_POINT] ?? null)) {
            $parts[] = 'ПВЗ: '.$fields[CheckoutFieldKey::PICKUP_POINT];
        }

        if (filled($fields[CheckoutFieldKey::POSTAL_CODE] ?? null)) {
            $parts[] = 'индекс '.$fields[CheckoutFieldKey::POSTAL_CODE];
        }

        return implode(', ', $parts);
    }

    /**
     * @param  array<string, string>  $fields
     */
    public static function resolveComment(array $fields): string
    {
        return (string) ($fields[CheckoutFieldKey::COMMENT] ?? '');
    }

    /**
     * Extra field rows for Excel / Telegram beyond the legacy columns.
     *
     * @param  Collection<int, CheckoutDeliveryField>  $deliveryFields
     * @param  array<string, string>  $fieldValues
     * @return array<int, array{0: string, 1: string}>
     */
    public static function extraFieldRows(Collection $deliveryFields, array $fieldValues): array
    {
        $legacyKeys = [
            CheckoutFieldKey::PHONE,
            CheckoutFieldKey::EMAIL,
            CheckoutFieldKey::CITY,
            CheckoutFieldKey::ADDRESS,
            CheckoutFieldKey::COMMENT,
        ];

        $rows = [];

        foreach ($deliveryFields as $field) {
            if (in_array($field->field_key, $legacyKeys, true)) {
                continue;
            }

            $value = $fieldValues[$field->field_key] ?? '';

            if ($value === '') {
                continue;
            }

            $rows[] = [$field->label, $value];
        }

        return $rows;
    }

    public static function inputType(string $fieldKey): string
    {
        return match ($fieldKey) {
            CheckoutFieldKey::EMAIL => 'email',
            CheckoutFieldKey::PHONE, CheckoutFieldKey::RECIPIENT_PHONE => 'tel',
            CheckoutFieldKey::DELIVERY_DATE => 'date',
            CheckoutFieldKey::COMMENT => 'textarea',
            default => 'text',
        };
    }
}
