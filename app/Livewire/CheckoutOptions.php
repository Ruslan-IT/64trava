<?php

namespace App\Livewire;

use App\Models\CheckoutDeliveryField;
use App\Models\CheckoutDeliveryMethod;
use App\Models\CheckoutPaymentMethod;
use App\Models\OrderPayment;
use App\Services\CryptoWalletSettingsService;
use App\Services\FlowPaySettingsService;
use App\Services\ManualCryptoInvoiceService;
use App\Support\CheckoutCityScope;
use App\Support\CheckoutFieldKey;
use App\Support\CheckoutSubmission;
use Illuminate\Support\Collection;
use Livewire\Component;

class CheckoutOptions extends Component
{
    public string $selectedCityScope = CheckoutCityScope::MOSCOW;

    public string $customCity = '';

    public ?string $selectedDeliverySlug = null;

    public ?string $selectedPaymentSlug = null;

    /** @var array<string, mixed> */
    public array $fieldValues = [];

    public function mount(): void
    {
        $this->selectedCityScope = (string) old('city_scope', CheckoutCityScope::MOSCOW);
        $this->customCity = (string) old('custom_city', '');
        $this->selectedDeliverySlug = old('delivery');
        $this->selectedPaymentSlug = old('payment_method');
        $this->fieldValues = CheckoutSubmission::normalizeFieldValues(
            is_array(old('fields')) ? old('fields') : []
        );

        if (! in_array($this->selectedCityScope, array_keys(CheckoutCityScope::options()), true)) {
            $this->selectedCityScope = CheckoutCityScope::MOSCOW;
        }

        $this->syncDeliverySelection();
        $this->syncPaymentSelection();
        $this->pruneFieldValues();
    }

    public function updatedSelectedCityScope(): void
    {
        if ($this->selectedCityScope !== CheckoutCityScope::OTHER) {
            $this->customCity = '';
        }

        $this->syncDeliverySelection();
        $this->syncPaymentSelection();
        $this->pruneFieldValues();

        $this->dispatch('checkout-city-changed', city: $this->selectedCityScope);
    }

    public function updatedSelectedDeliverySlug(): void
    {
        $this->syncPaymentSelection();
        $this->pruneFieldValues();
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
     * Active delivery fields for the selected method.
     *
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
     * Fields rendered in the general form block (metro has its own section).
     *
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
            ->map(function (CheckoutDeliveryField $field) {
                // Phone / Telegram are independent optional fields in UI.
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
            'cityScopeOptions' => CheckoutCityScope::options(),
            'availableDeliveries' => $this->availableDeliveries(),
            'selectedDelivery' => $this->selectedDelivery(),
            'availablePayments' => $this->availablePayments(),
            'showMetroSection' => $this->showMetroSection(),
            'metroField' => $this->metroField(),
            'formFields' => $this->formFields(),
        ]);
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
