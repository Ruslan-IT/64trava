<?php

namespace App\Livewire;

use App\Models\CheckoutDeliveryField;
use App\Models\CheckoutDeliveryMethod;
use App\Models\CheckoutPaymentMethod;
use App\Models\City;
use App\Models\Country;
use App\Models\OrderPayment;
use App\Models\Region;
use App\Services\CartService;
use App\Services\CryptoWalletSettingsService;
use App\Services\FlowPaySettingsService;
use App\Services\ManualCryptoInvoiceService;
use App\Services\PackageWeightCalculator;
use App\Services\PochtaTariffService;
use App\Support\CheckoutCityScope;
use App\Support\CheckoutFieldKey;
use App\Support\CheckoutGeo;
use App\Support\CheckoutSubmission;
use Illuminate\Support\Collection;
use Livewire\Component;

class CheckoutOptions extends Component
{
    public ?int $selectedCountryId = null;

    public ?int $selectedRegionId = null;

    public ?int $selectedCityId = null;

    public string $customCity = '';

    public bool $citySuggestionsOpen = false;

    public int $citySuggestionIndex = -1;

    public string $selectedCityScope = CheckoutCityScope::MOSCOW;

    public ?string $selectedDeliverySlug = null;

    public ?string $selectedPaymentSlug = null;

    /** @var array<string, mixed> */
    public array $fieldValues = [];

    public string $pochtaStatus = 'idle';

    public string $pochtaMessage = '';

    public ?float $pochtaAmountRub = null;

    public int $pochtaRequestId = 0;

    public function mount(): void
    {
        $russiaId = Country::query()
            ->where('slug', Country::SLUG_RUSSIA)
            ->where('is_active', true)
            ->value('id');

        $this->selectedCountryId = old('country_id') !== null
            ? (int) old('country_id')
            : ($russiaId ? (int) $russiaId : null);

        $this->selectedRegionId = old('region_id') !== null && old('region_id') !== ''
            ? (int) old('region_id')
            : null;

        $this->selectedCityId = old('city_id') !== null && old('city_id') !== ''
            ? (int) old('city_id')
            : null;

        $this->customCity = (string) old('custom_city', '');

        $legacyScope = (string) old('city_scope', '');
        if ($legacyScope !== '' && in_array($legacyScope, array_keys(CheckoutCityScope::options()), true)
            && old('country_id') === null
        ) {
            $this->selectedCityScope = $legacyScope;
            $this->applyLegacyCityScopeDefaults($legacyScope);
        }

        // Default country is Russia; region stays empty until the buyer picks a territorial subject.

        if ($this->selectedCityId && $this->customCity === '') {
            $selected = City::query()->find($this->selectedCityId);
            if ($selected) {
                $this->customCity = $selected->name;
            }
        }

        // Federal cities are not offered as regions in checkout.
        if ($this->selectedRegionId) {
            $selectedRegion = Region::query()->find($this->selectedRegionId);
            if ($selectedRegion && $selectedRegion->isFederalCity()) {
                if ($this->customCity === '') {
                    $this->customCity = $selectedRegion->name;
                }
                $this->selectedRegionId = null;
                $this->selectedCityId = null;
            }
        }

        $this->selectedDeliverySlug = old('delivery');
        $this->selectedPaymentSlug = old('payment_method');
        $this->fieldValues = CheckoutSubmission::normalizeFieldValues(
            is_array(old('fields')) ? old('fields') : []
        );

        $this->refreshCityScope();
        $this->syncDeliverySelection();
        $this->syncPaymentSelection();
        $this->pruneFieldValues();
        $this->refreshPochtaTariff();
    }

    public function updatedSelectedCountryId(): void
    {
        $this->selectedRegionId = null;
        $this->clearCitySelection();

        $this->afterGeoChange();
    }

    public function updatedSelectedRegionId(): void
    {
        if ($this->selectedRegionId) {
            $region = Region::query()->find($this->selectedRegionId);
            if ($region && $region->isFederalCity()) {
                $this->selectedRegionId = null;
            }
        }

        $this->clearCitySelection();

        $this->afterGeoChange();
    }

    public function updatedCustomCity(): void
    {
        $this->syncSelectedCityWithTypedText();
        $this->citySuggestionsOpen = mb_strlen(trim($this->customCity)) >= 2;
        $this->citySuggestionIndex = $this->citySuggestionsOpen ? 0 : -1;
        $this->afterGeoChange();
    }

    public function selectCity(int $cityId): void
    {
        if (! $this->selectedRegionId) {
            return;
        }

        $city = City::query()
            ->where('id', $cityId)
            ->where('region_id', $this->selectedRegionId)
            ->active()
            ->first();

        if (! $city) {
            return;
        }

        $this->selectedCityId = $city->id;
        $this->customCity = $city->name;
        $this->citySuggestionsOpen = false;
        $this->citySuggestionIndex = -1;
        $this->afterGeoChange();
    }

    public function openCitySuggestions(): void
    {
        $this->citySuggestionsOpen = mb_strlen(trim($this->customCity)) >= 2;
        if ($this->citySuggestionsOpen && $this->citySuggestionIndex < 0) {
            $this->citySuggestionIndex = 0;
        }
    }

    public function closeCitySuggestions(): void
    {
        $this->citySuggestionsOpen = false;
        $this->citySuggestionIndex = -1;
    }

    public function highlightNextCitySuggestion(): void
    {
        if (! $this->showCitySuggestions()) {
            $this->openCitySuggestions();

            return;
        }

        $count = $this->cityOptions()->count();
        if ($count === 0) {
            return;
        }

        $this->citySuggestionIndex = ($this->citySuggestionIndex + 1) % $count;
    }

    public function highlightPreviousCitySuggestion(): void
    {
        if (! $this->showCitySuggestions()) {
            return;
        }

        $count = $this->cityOptions()->count();
        if ($count === 0) {
            return;
        }

        $this->citySuggestionIndex = $this->citySuggestionIndex <= 0
            ? $count - 1
            : $this->citySuggestionIndex - 1;
    }

    public function confirmHighlightedCitySuggestion(): void
    {
        if (! $this->showCitySuggestions()) {
            return;
        }

        $city = $this->cityOptions()->values()->get($this->citySuggestionIndex);
        if ($city) {
            $this->selectCity((int) $city->id);
        }
    }

    public function updatedSelectedDeliverySlug(): void
    {
        $this->syncPaymentSelection();
        $this->pruneFieldValues();
        $this->refreshPochtaTariff();
    }

    public function updatedFieldValues($value, ?string $key = null): void
    {
        if ($key === CheckoutFieldKey::POSTAL_CODE || $key === null) {
            $this->refreshPochtaTariff();
        }
    }

    public function usesRegionDirectory(): bool
    {
        $country = $this->selectedCountry();

        return $country !== null && $country->has_region_directory;
    }

    public function selectedCountry(): ?Country
    {
        if (! $this->selectedCountryId) {
            return null;
        }

        return Country::query()->find($this->selectedCountryId);
    }

    public function selectedRegion(): ?Region
    {
        if (! $this->selectedRegionId) {
            return null;
        }

        return Region::query()->find($this->selectedRegionId);
    }

    public function selectedCity(): ?City
    {
        if (! $this->selectedCityId) {
            return null;
        }

        return City::query()->find($this->selectedCityId);
    }

    /**
     * @return Collection<int, Country>
     */
    public function countries(): Collection
    {
        return Country::query()->active()->get();
    }

    /**
     * @return Collection<int, Region>
     */
    public function regions(): Collection
    {
        if (! $this->usesRegionDirectory() || ! $this->selectedCountryId) {
            return collect();
        }

        return Region::query()
            ->where('country_id', $this->selectedCountryId)
            ->active()
            ->forCheckoutSelect()
            ->get();
    }

    /**
     * @return Collection<int, City>
     */
    public function cityOptions(): Collection
    {
        if (! $this->usesRegionDirectory() || ! $this->selectedRegionId) {
            return collect();
        }

        $search = trim($this->customCity);
        if (mb_strlen($search) < 2) {
            return collect();
        }

        return City::query()
            ->where('region_id', $this->selectedRegionId)
            ->active()
            ->where('name', 'like', '%'.$search.'%')
            ->orderBy('name')
            ->limit(12)
            ->get();
    }

    public function showCitySuggestions(): bool
    {
        return $this->citySuggestionsOpen
            && $this->usesRegionDirectory()
            && filled($this->selectedRegionId)
            && $this->cityOptions()->isNotEmpty();
    }

    /**
     * @return Collection<int, CheckoutDeliveryMethod>
     */
    public function availableDeliveries(): Collection
    {
        return CheckoutDeliveryMethod::query()
            ->with([
                'fields' => fn ($query) => $query
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('id'),
                'paymentMethods' => fn ($query) => $query
                    ->where('checkout_payment_methods.is_active', true)
                    ->orderByPivot('sort_order'),
            ])
            ->where('is_active', true)
            ->whereJsonContains('city_scopes', $this->selectedCityScope)
            ->orderBy('sort_order')
            ->get();
    }

    public function selectedDelivery(): ?CheckoutDeliveryMethod
    {
        if (! filled($this->selectedDeliverySlug)) {
            return null;
        }

        return $this->availableDeliveries()
            ->firstWhere('slug', $this->selectedDeliverySlug);
    }

    /**
     * @return Collection<int, CheckoutPaymentMethod>
     */
    public function availablePayments(): Collection
    {
        $delivery = $this->selectedDelivery();

        if (! $delivery) {
            return collect();
        }

        $methods = $delivery->paymentMethods;
        $flowPayReady = app(FlowPaySettingsService::class)->canCreatePayments();
        $cryptoWallets = app(CryptoWalletSettingsService::class);

        $methods = $methods
            ->reject(function (CheckoutPaymentMethod $method) use ($flowPayReady, $cryptoWallets) {
                if ($method->slug === OrderPayment::METHOD_CRYPTO_FLOWPAY) {
                    return ! $flowPayReady;
                }

                if ($method->slug === 'crypto' && $flowPayReady) {
                    return true;
                }

                $manualAsset = ManualCryptoInvoiceService::assetForPaymentMethodSlug($method->slug);

                if ($manualAsset !== null) {
                    return ! $cryptoWallets->canAccept($manualAsset);
                }

                return false;
            })
            ->values();

        return $methods;
    }

    /**
     * @return Collection<int, CheckoutDeliveryField>
     */
    public function activeFields(): Collection
    {
        $delivery = $this->selectedDelivery();

        if (! $delivery) {
            return collect();
        }

        return $delivery->fields;
    }

    /**
     * @return Collection<int, CheckoutDeliveryField>
     */
    public function formFields(): Collection
    {
        $fields = $this->activeFields()
            ->reject(fn (CheckoutDeliveryField $field) => in_array($field->field_key, [
                CheckoutFieldKey::METRO,
                CheckoutFieldKey::DELIVERY_DATE,
            ], true))
            ->values();

        return CheckoutSubmission::checkoutFields($fields)
            ->reject(function (CheckoutDeliveryField $field) {
                // City is collected in the geo block above — hide duplicate delivery field.
                return $field->field_key === CheckoutFieldKey::CITY;
            })
            ->map(function (CheckoutDeliveryField $field) {
                if (in_array($field->field_key, [
                    CheckoutFieldKey::PHONE,
                    CheckoutFieldKey::TELEGRAM,
                    CheckoutFieldKey::ADDRESS,
                    CheckoutFieldKey::COMMENT,
                ], true)) {
                    $field->is_required = false;
                    $field->contact_group = null;
                    if (in_array($field->field_key, [CheckoutFieldKey::PHONE, CheckoutFieldKey::TELEGRAM], true)
                        && filled($field->helper_text)
                        && str_contains(mb_strtolower((string) $field->helper_text), 'или')
                    ) {
                        $field->helper_text = null;
                    }
                }

                if ($field->field_key === CheckoutFieldKey::EMAIL) {
                    $field->is_required = true;
                    $field->contact_group = null;
                    $field->sort_order = 0;
                }

                return $field;
            })
            ->values();
    }

    public function showMetroSection(): bool
    {
        if (! CheckoutFieldKey::METRO_SECTION_ENABLED) {
            return false;
        }

        return $this->activeFields()
            ->contains(fn (CheckoutDeliveryField $field) => $field->field_key === CheckoutFieldKey::METRO);
    }

    public function metroField(): ?CheckoutDeliveryField
    {
        return $this->activeFields()
            ->firstWhere('field_key', CheckoutFieldKey::METRO);
    }

    public function render()
    {
        return view('livewire.checkout-options', [
            'countries' => $this->countries(),
            'regions' => $this->regions(),
            'cityOptions' => $this->cityOptions(),
            'showCitySuggestions' => $this->showCitySuggestions(),
            'usesRegionDirectory' => $this->usesRegionDirectory(),
            'availableDeliveries' => $this->availableDeliveries(),
            'selectedDelivery' => $this->selectedDelivery(),
            'availablePayments' => $this->availablePayments(),
            'showMetroSection' => $this->showMetroSection(),
            'metroField' => $this->metroField(),
            'formFields' => $this->formFields(),
        ]);
    }

    private function clearCitySelection(): void
    {
        $this->selectedCityId = null;
        $this->customCity = '';
        $this->citySuggestionsOpen = false;
        $this->citySuggestionIndex = -1;
    }

    private function syncSelectedCityWithTypedText(): void
    {
        if (! $this->selectedCityId) {
            return;
        }

        $city = City::query()->find($this->selectedCityId);
        if (! $city) {
            $this->selectedCityId = null;

            return;
        }

        $typed = trim($this->customCity);
        $labels = [
            mb_strtolower($city->name),
            mb_strtolower($city->displayName()),
        ];

        if (! in_array(mb_strtolower($typed), $labels, true)) {
            $this->selectedCityId = null;
        }
    }

    private function afterGeoChange(): void
    {
        $this->refreshCityScope();
        $this->syncDeliverySelection();
        $this->syncPaymentSelection();
        $this->pruneFieldValues();
        $this->dispatch('checkout-city-changed', city: $this->selectedCityScope);
        $this->refreshPochtaTariff();
    }

    public function refreshPochtaTariff(): void
    {
        $requestId = ++$this->pochtaRequestId;

        if ($this->selectedDeliverySlug !== PochtaTariffService::DELIVERY_SLUG) {
            $this->clearPochtaTariff();

            return;
        }

        $this->pochtaStatus = 'loading';
        $this->pochtaMessage = 'Рассчитываем стоимость доставки…';
        $this->pochtaAmountRub = null;
        $this->dispatchPochtaTotals(0);

        try {
            $tariff = app(PochtaTariffService::class);
            $weight = app(PackageWeightCalculator::class)->calculateFromCart(app(CartService::class)->get());

            $quote = $tariff->quote(
                weight: $weight,
                country: $this->selectedCountry(),
                destinationPostalCode: (string) ($this->fieldValues[CheckoutFieldKey::POSTAL_CODE] ?? ''),
            );
        } catch (\Throwable $exception) {
            if ($requestId !== $this->pochtaRequestId) {
                return;
            }

            $this->pochtaStatus = 'error';
            $this->pochtaMessage = 'Не удалось рассчитать стоимость доставки. Попробуйте позже.';
            $this->pochtaAmountRub = null;
            $this->dispatchPochtaTotals(0);

            return;
        }

        if ($requestId !== $this->pochtaRequestId) {
            return;
        }

        $this->pochtaStatus = $quote->status;
        $this->pochtaMessage = $quote->message;
        $this->pochtaAmountRub = $quote->ok ? $quote->amountRub : null;
        $this->dispatchPochtaTotals($quote->ok ? (float) $quote->amountRub : 0);
    }

    private function clearPochtaTariff(): void
    {
        $this->pochtaStatus = 'idle';
        $this->pochtaMessage = '';
        $this->pochtaAmountRub = null;
        $this->dispatchPochtaTotals(0);
    }

    private function dispatchPochtaTotals(float $deliveryRub): void
    {
        $this->dispatch('pochta-delivery-updated', delivery: $deliveryRub);
    }

    private function refreshCityScope(): void
    {
        $country = $this->selectedCountry();
        $region = $this->selectedRegion();
        $city = $this->selectedCity();

        if ($region && $country && (int) $region->country_id !== (int) $country->id) {
            $this->selectedRegionId = null;
            $region = null;
        }

        if ($city && $region && (int) $city->region_id !== (int) $region->id) {
            $this->selectedCityId = null;
            $city = null;
        }

        $this->selectedCityScope = CheckoutGeo::resolveCityScope(
            $country,
            $region,
            $city,
            $this->customCity
        );
    }

    private function applyLegacyCityScopeDefaults(string $scope): void
    {
        $russia = Country::query()->where('slug', Country::SLUG_RUSSIA)->first();
        if (! $russia) {
            return;
        }

        $this->selectedCountryId = $russia->id;

        // Federal-city subjects are hidden from the region select; keep city text only.
        if ($scope === CheckoutCityScope::MOSCOW) {
            $this->selectedRegionId = null;
            $this->selectedCityId = null;
            $this->customCity = 'Москва';
        } elseif ($scope === CheckoutCityScope::SAINT_PETERSBURG) {
            $this->selectedRegionId = null;
            $this->selectedCityId = null;
            $this->customCity = 'Санкт-Петербург';
        }
    }

    private function syncDeliverySelection(): void
    {
        $available = $this->availableDeliveries();

        if ($available->isEmpty()) {
            $this->selectedDeliverySlug = null;

            return;
        }

        if (! $available->contains(fn (CheckoutDeliveryMethod $method) => $method->slug === $this->selectedDeliverySlug)) {
            $this->selectedDeliverySlug = $available->first()->slug;
        }
    }

    private function syncPaymentSelection(): void
    {
        $payments = $this->availablePayments();

        if ($payments->isEmpty()) {
            $this->selectedPaymentSlug = null;

            return;
        }

        if (! $payments->contains(fn (CheckoutPaymentMethod $method) => $method->slug === $this->selectedPaymentSlug)) {
            $this->selectedPaymentSlug = $payments->first()->slug;
        }
    }

    private function pruneFieldValues(): void
    {
        $keys = $this->formFields()->pluck('field_key')->all();

        if (! in_array(CheckoutFieldKey::EMAIL, $keys, true)) {
            array_unshift($keys, CheckoutFieldKey::EMAIL);
        }

        $kept = [];

        foreach ($keys as $key) {
            $kept[$key] = isset($this->fieldValues[$key])
                ? (is_scalar($this->fieldValues[$key]) ? (string) $this->fieldValues[$key] : '')
                : '';
        }

        $this->fieldValues = $kept;
    }
}
