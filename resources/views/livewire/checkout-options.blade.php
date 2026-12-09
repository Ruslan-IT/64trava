<div>

    <!-- Регион доставки -->
    <section class="checkout-section">

        <h2 class="section-title">1. Регион доставки</h2>

        <div class="region-fields">

            <div class="form-field">

                <label for="city_scope">
                    Город / населённый пункт
                </label>

                <select
                    id="city_scope"
                    name="city_scope"
                    wire:model.live="selectedCityScope"
                    required
                >
                    @foreach($cityScopeOptions as $value => $label)
                        <option value="{{ $value }}">
                            {{ $label }}
                        </option>
                    @endforeach
                </select>

                @error('city_scope')
                <div class="checkout-error">
                    {{ $message }}
                </div>
                @enderror

            </div>

            @if($selectedCityScope === \App\Support\CheckoutCityScope::OTHER)
                <div class="form-field">

                    <label for="custom_city">
                        Укажите ваш город
                    </label>

                    <input
                        type="text"
                        id="custom_city"
                        name="custom_city"
                        wire:model="customCity"
                        value="{{ old('custom_city', $customCity) }}"
                        placeholder="Введите ваш город, населённый пункт"
                        required
                    >

                    @error('custom_city')
                    <div class="checkout-error">
                        {{ $message }}
                    </div>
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

                @php
                    $shownContactHelpers = [];
                @endphp

                @foreach($formFields as $field)
                    @php
                        $inputType = \App\Support\CheckoutSubmission::inputType($field->field_key);
                        $fieldName = 'fields['.$field->field_key.']';
                        $fieldId = 'fields_'.$field->field_key;
                        $isGrouped = filled($field->contact_group);
                        $htmlRequired = $field->is_required && ! $isGrouped;
                    @endphp

                    <div class="form-field">

                        <label for="{{ $fieldId }}">
                            {{ $field->label }}
                            @if($isGrouped)
                                <span class="field-optional-hint">(достаточно одного)</span>
                            @endif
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
                                wire:model="fieldValues.{{ $field->field_key }}"
                                value="{{ $fieldValues[$field->field_key] ?? '' }}"
                                placeholder="{{ $field->placeholder }}"
                                @if($htmlRequired) required @endif
                            >
                        @endif

                        @if(filled($field->helper_text))
                            @if($isGrouped)
                                @if(empty($shownContactHelpers[$field->contact_group]))
                                    @php $shownContactHelpers[$field->contact_group] = true; @endphp
                                    <p class="checkout-note">
                                        {{ $field->helper_text }}
                                    </p>
                                @endif
                            @else
                                <p class="checkout-note">
                                    {{ $field->helper_text }}
                                </p>
                            @endif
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
