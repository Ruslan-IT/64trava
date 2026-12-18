<div>

    <!-- Регион доставки -->
    <section class="checkout-section">

        <h2 class="section-title">1. Регион доставки</h2>

        <input type="hidden" name="city_scope" value="{{ $selectedCityScope }}">
        <input type="hidden" name="city_id" value="{{ $selectedCityId ?? '' }}">

        <div class="region-fields region-fields--geo">

            <div class="form-field">
                <label for="country_id">Страна</label>
                <select
                    id="country_id"
                    name="country_id"
                    wire:model.live="selectedCountryId"
                    required
                >
                    <option value="">Выберите страну</option>
                    @foreach($countries as $country)
                        <option value="{{ $country->id }}">{{ $country->name }}</option>
                    @endforeach
                </select>
                @error('country_id')
                <div class="checkout-error">{{ $message }}</div>
                @enderror
            </div>

            @if($usesRegionDirectory)
                <div class="form-field" wire:key="region-field-{{ $selectedCountryId }}">
                    <label for="region_id">Регион / область</label>
                    <select
                        id="region_id"
                        name="region_id"
                        wire:model.live="selectedRegionId"
                        required
                    >
                        <option value="">Выберите регион</option>
                        @foreach($regions as $region)
                            <option value="{{ $region->id }}">{{ $region->name }}</option>
                        @endforeach
                    </select>
                    @error('region_id')
                    <div class="checkout-error">{{ $message }}</div>
                    @enderror
                </div>

                @if($selectedRegionId)
                    <div class="form-field form-field--span form-field--city-combobox" wire:key="city-field-{{ $selectedRegionId }}">
                        <label for="custom_city">Укажите ваш город</label>
                        <div class="city-combobox" wire:click.outside="closeCitySuggestions">
                            <input
                                type="text"
                                id="custom_city"
                                name="custom_city"
                                class="city-combobox__input"
                                wire:model.live.debounce.300ms="customCity"
                                wire:focus="openCitySuggestions"
                                wire:keydown.arrow-down.prevent="highlightNextCitySuggestion"
                                wire:keydown.arrow-up.prevent="highlightPreviousCitySuggestion"
                                wire:keydown.enter.prevent="confirmHighlightedCitySuggestion"
                                wire:keydown.escape="closeCitySuggestions"
                                role="combobox"
                                aria-autocomplete="list"
                                aria-expanded="{{ $showCitySuggestions ? 'true' : 'false' }}"
                                aria-controls="city-suggestions-list"
                                aria-activedescendant="{{ $showCitySuggestions && $citySuggestionIndex >= 0 ? 'city-option-'.$citySuggestionIndex : '' }}"
                                placeholder="Начните вводить название города"
                                autocomplete="off"
                                required
                            >

                            @if($showCitySuggestions)
                                <div
                                    id="city-suggestions-list"
                                    class="city-suggestions"
                                    role="listbox"
                                    aria-label="Найденные города"
                                >
                                    @foreach($cityOptions as $index => $cityOption)
                                        <div
                                            id="city-option-{{ $index }}"
                                            class="city-suggestions__item {{ $citySuggestionIndex === $index ? 'is-active' : '' }}"
                                            role="option"
                                            tabindex="0"
                                            aria-selected="{{ $citySuggestionIndex === $index ? 'true' : 'false' }}"
                                            wire:mousedown.prevent="selectCity({{ $cityOption->id }})"
                                            wire:keydown.enter.prevent="selectCity({{ $cityOption->id }})"
                                            wire:keydown.space.prevent="selectCity({{ $cityOption->id }})"
                                        >{{ $cityOption->name }}</div>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        @error('city_id')
                        <div class="checkout-error">{{ $message }}</div>
                        @enderror
                        @error('custom_city')
                        <div class="checkout-error">{{ $message }}</div>
                        @enderror
                    </div>
                @endif
            @else
                <div class="form-field" wire:key="foreign-city-{{ $selectedCountryId }}">
                    <label for="custom_city">Укажите ваш город</label>
                    <input
                        type="text"
                        id="custom_city"
                        name="custom_city"
                        wire:model.live="customCity"
                        placeholder="Введите название города"
                        required
                    >
                    @error('custom_city')
                    <div class="checkout-error">{{ $message }}</div>
                    @enderror
                </div>
            @endif

        </div>

    </section>


    <!-- Способ доставки -->
    <section class="checkout-section delivery-section">

        <h2 class="section-title">
            Способ доставки
        </h2>

        <input
            type="hidden"
            name="delivery"
            id="checkout-delivery-slug"
            value="{{ $selectedDeliverySlug }}"
        >

        <div class="delivery-grid">

            @forelse($availableDeliveries as $deliveryMethod)
                <label class="choice-card {{ $selectedDeliverySlug === $deliveryMethod->slug ? 'is-selected' : '' }}">

                    <input
                        wire:model.live="selectedDeliverySlug"
                        type="radio"
                        name="delivery_ui"
                        value="{{ $deliveryMethod->slug }}"
                        required
                        onclick="document.getElementById('checkout-delivery-slug').value = this.value"
                    >

                    <span class="choice-card__content">

                        <span class="choice-card__image">
                            @if($deliveryMethod->image)
                                <img
                                    src="{{ asset('storage/' . $deliveryMethod->image) }}"
                                    alt="{{ $deliveryMethod->name }}"
                                >
                            @endif
                        </span>

                        <span class="choice-card__info">

                            <span class="choice-card__title">
                                {{ $deliveryMethod->name }}
                            </span>

                           {{-- <span class="choice-card__description">
                                {{ $deliveryMethod->short_description }}
                            </span>--}}

                        </span>

                    </span>

                </label>
            @empty
                <p>Для выбранного города нет доступных способов доставки.</p>
            @endforelse

        </div>

        @if($selectedDelivery && filled($selectedDelivery->additional_text))
            <p class="checkout-note">
                {{ $selectedDelivery->additional_text }}
            </p>
        @endif

        @error('delivery')
        <div class="checkout-error">
            {{ $message }}
        </div>
        @enderror

        @if($selectedDeliverySlug === \App\Services\PochtaTariffService::DELIVERY_SLUG)
            <div class="checkout-note" style="margin-top: 14px;" wire:key="pochta-tariff-{{ $pochtaRequestId }}">
                @if($pochtaStatus === 'loading')
                    <p>Рассчитываем стоимость доставки…</p>
                @elseif($pochtaStatus === 'ready' && $pochtaAmountRub !== null)
                    <p>
                        Предварительная стоимость доставки Почтой России:
                        <strong>{{ number_format($pochtaAmountRub, 0, ',', ' ') }} ₽</strong>
                    </p>
                @elseif(filled($pochtaMessage))
                    <p class="checkout-error" style="margin: 0;">{{ $pochtaMessage }}</p>
                @endif
            </div>
        @endif

    </section>


    {{-- Metro section + Leaflet temporarily disabled via CheckoutFieldKey::METRO_SECTION_ENABLED --}}
    @if($showMetroSection && $metroField)
        <!-- Станция метро -->
        <section class="metro-section">

            <h2 class="section-title">
                2. {{ $metroField->label }}
            </h2>

            <div class="search-input">

                <span class="search-input__icon">
                    ⌕
                </span>

                <input
                    type="text"
                    id="fields_metro"
                    name="fields[metro]"
                    wire:model="fieldValues.metro"
                    placeholder="{{ $metroField->placeholder ?: 'Введите станцию метро' }}"
                    @if($metroField->is_required) required @endif
                >

            </div>

            @if(filled($metroField->helper_text))
                <p class="checkout-note">
                    {{ $metroField->helper_text }}
                </p>
            @endif

            @error('fields.metro')
            <div class="checkout-error">
                {{ $message }}
            </div>
            @enderror

            <div
                id="checkout-leaflet-map"
                class="map"
                wire:ignore
            ></div>

        </section>

        @assets
            <link
                rel="stylesheet"
                href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css"
            >
            <script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>
        @endassets

        @script
        <script>
            (() => {
                const CITY_LOCATIONS = {
                    moscow: { lat: 55.7558, lng: 37.6173, zoom: 11 },
                    'saint-petersburg': { lat: 59.9343, lng: 30.3351, zoom: 11 },
                };

                let map = null;
                let mapElement = null;

                const resolveCity = (payload) => {
                    if (typeof payload === 'string') {
                        return payload;
                    }

                    if (payload && typeof payload === 'object') {
                        if (typeof payload.city === 'string') {
                            return payload.city;
                        }

                        if (Array.isArray(payload) && payload[0] && typeof payload[0].city === 'string') {
                            return payload[0].city;
                        }
                    }

                    return $wire.selectedCityScope;
                };

                const destroyMap = () => {
                    if (! map) {
                        return;
                    }

                    map.remove();
                    map = null;
                    mapElement = null;
                };

                const ensureMap = (city) => {
                    if (! window.L) {
                        return;
                    }

                    const element = document.getElementById('checkout-leaflet-map');

                    if (! element) {
                        destroyMap();

                        return;
                    }

                    const location = CITY_LOCATIONS[city];

                    if (! location) {
                        return;
                    }

                    if (map && mapElement === element) {
                        map.setView([location.lat, location.lng], location.zoom, { animate: true });
                        map.invalidateSize();

                        return;
                    }

                    destroyMap();

                    mapElement = element;
                    map = window.L.map(element, {
                        scrollWheelZoom: false,
                    }).setView([location.lat, location.lng], location.zoom);

                    window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
                        maxZoom: 19,
                    }).addTo(map);

                    setTimeout(() => {
                        if (map) {
                            map.invalidateSize();
                        }
                    }, 50);
                };

                $wire.on('checkout-city-changed', (payload) => {
                    ensureMap(resolveCity(payload));
                });

                Livewire.hook('morph.updated', () => {
                    const element = document.getElementById('checkout-leaflet-map');

                    if (! element) {
                        destroyMap();

                        return;
                    }

                    if (map && mapElement === element) {
                        map.invalidateSize();

                        return;
                    }

                    ensureMap($wire.selectedCityScope);
                });

                queueMicrotask(() => {
                    ensureMap($wire.selectedCityScope);
                });
            })();
        </script>
        @endscript
    @endif


    <!-- Способ оплаты -->
    <section class="checkout-section payment-section">

        <h2 class="section-title">
            3. Способ оплаты
        </h2>

        <input
            type="hidden"
            name="payment_method"
            id="checkout-payment-method"
            value="{{ $selectedPaymentSlug }}"
        >

        <div class="payment-grid">

            @forelse($availablePayments as $paymentMethod)

                @php

                //dd($availablePayments)

                @endphp


                <label class="payment-card {{ $selectedPaymentSlug === $paymentMethod->slug ? 'is-selected' : '' }}">

                    <input
                        wire:model.live="selectedPaymentSlug"
                        type="radio"
                        name="payment_method_ui"
                        value="{{ $paymentMethod->slug }}"
                        required
                        onclick="document.getElementById('checkout-payment-method').value = this.value"
                    >

                    <span class="payment-card__content">

                        <span class="payment-card__title">
                            {{ $paymentMethod->name }}
                        </span>



                    </span>

                </label>
            @empty
                <p>Выберите способ доставки, чтобы увидеть доступные способы оплаты.</p>
            @endforelse

        </div>

        @php
            $selectedPayment = $availablePayments->firstWhere('slug', $selectedPaymentSlug);
        @endphp

        @if($selectedPayment)
            <div class="payment-extra">
                @if(filled($selectedPayment->description))
                    <p class="payment-extra__item">
                        {{ $selectedPayment->description }}
                    </p>
                @endif

                @if(filled($selectedPayment->warning_text))
                    <p class="payment-extra__item payment-extra__item--warning">
                        {{ $selectedPayment->warning_text }}
                    </p>
                @endif

                @if(filled($selectedPayment->details))
                    <p class="payment-extra__item payment-extra__item--details">
                        {{ $selectedPayment->details }}
                    </p>
                @endif

                @if(filled($selectedPayment->prepayment_warning))
                    <p class="payment-extra__item">
                        {{ $selectedPayment->prepayment_warning }}
                    </p>
                @endif
            </div>
        @endif

        @error('payment_method')
        <div class="checkout-error">
            {{ $message }}
        </div>
        @enderror

    </section>


    @if($formFields->isNotEmpty())
        <!-- Поля выбранной доставки -->
        <section class="checkout-section customer-section">

            <h2 class="section-title">
                Данные для доставки
            </h2>

            <div class="customer-form">

                @foreach($formFields as $field)
                    @php
                        $inputType = \App\Support\CheckoutSubmission::inputType($field->field_key);
                        $fieldName = 'fields['.$field->field_key.']';
                        $fieldId = 'fields_'.$field->field_key;
                        $htmlRequired = (bool) $field->is_required;
                    @endphp

                    <div class="form-field">

                        <label for="{{ $fieldId }}" @class(['is-required' => $htmlRequired])>
                            {{ $field->label }}
                        </label>

                        @if($inputType === 'textarea')
                            <textarea
                                id="{{ $fieldId }}"
                                name="{{ $fieldName }}"
                                wire:model="fieldValues.{{ $field->field_key }}"
                                placeholder="{{ $field->placeholder }}"
                                @if($htmlRequired) required @endif
                            >{{ $fieldValues[$field->field_key] ?? '' }}</textarea>
                        @else
                            <input
                                type="{{ $inputType }}"
                                id="{{ $fieldId }}"
                                name="{{ $fieldName }}"
                                @if($field->field_key === \App\Support\CheckoutFieldKey::POSTAL_CODE)
                                    wire:model.live.debounce.500ms="fieldValues.{{ $field->field_key }}"
                                @else
                                    wire:model="fieldValues.{{ $field->field_key }}"
                                @endif
                                value="{{ $fieldValues[$field->field_key] ?? '' }}"
                                placeholder="{{ $field->placeholder }}"
                                @if($htmlRequired) required @endif
                            >
                        @endif

                        @if(filled($field->helper_text))
                            <p class="checkout-note">
                                {{ $field->helper_text }}
                            </p>
                        @endif

                        @error('fields.'.$field->field_key)
                        <div class="checkout-error">
                            {{ $message }}
                        </div>
                        @enderror

                    </div>
                @endforeach

            </div>

        </section>
    @endif

</div>
