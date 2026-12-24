<div class="catalog-layout ">
    <aside class="catalog-filter ">

       {{-- <button type="button" class="catalog-filter-close">
            ×
        </button>

        <div class="filter-group filter-group-light">
            <input
                type="search"
                class="filter-search-input"
                placeholder="Поиск по названию"
                wire:model.live.debounce.400ms="search"
            >
        </div>--}}


    <div class="filter-group filter-group-flowering">

        <button type="button" class="filter-group-header">
            <span>Содержание ТГК </span>

            <span class="filter-arrow" aria-hidden="true"></span>
        </button>

        <div class="filter-percent-values">

            <div class="filter-percent-value">
                {{ $thcMin ?? 1 }}%
            </div>

            <div class="filter-percent-value">
                {{ $thcMax ?? 60 }}%
            </div>

        </div>

        <div class="filter-range filter-thc-range">

            <div class="filter-thc-track"></div>

            <div
                class="filter-thc-range-fill"
                style="
            left: {{ (($thcMin ?? 1) - 1) / 59 * 100 }}%;
            right: {{ 100 - (($thcMax ?? 60) - 1) / 59 * 100 }}%;
        "
            ></div>

            <input
                type="range"
                min="1"
                max="60"
                value="{{ $thcMin ?? 1 }}"
                wire:model.live.change="thcMin"
                class="filter-thc-input filter-thc-min"
            >

            <input
                type="range"
                min="1"
                max="60"
                value="{{ $thcMax ?? 60 }}"
                wire:model.live.change="thcMax"
                class="filter-thc-input filter-thc-max"
            >

        </div>
    </div>




        <div class="filter-divider"></div>




        <div class="filter-group filter-group-light">

            <button type="button" class="filter-group-header">
                <span>Сведение</span>

                <span class="filter-arrow" aria-hidden="true"></span>
            </button>

            <div class="filter-options">

                <label class="filter-option">

                    <input
                        type="checkbox"
                        wire:model.live="seedTypes"
                        value="F"
                    >

                    <span class="filter-radio"></span>

                    <span class="filter-option-name">
                Феминизированный
            </span>

                    <span class="filter-option-count">
                {{ $seedTypeCounts['F'] ?? 0 }}
            </span>

                </label>

                <label class="filter-option">

                    <input
                        type="checkbox"
                        wire:model.live="seedTypes"
                        value="A"
                    >

                    <span class="filter-radio"></span>

                    <span class="filter-option-name">
                Автоцветущий
            </span>

                    <span class="filter-option-count">
                {{ $seedTypeCounts['A'] ?? 0 }}
            </span>

                </label>

                <label class="filter-option">

                    <input
                        type="checkbox"
                        wire:model.live="seedTypes"
                        value="R"
                    >

                    <span class="filter-radio"></span>

                    <span class="filter-option-name">
                Регулярный
            </span>

                    <span class="filter-option-count">
                {{ $seedTypeCounts['R'] ?? 0 }}
            </span>

                </label>

                <label class="filter-option">

                    <input
                        type="checkbox"
                        wire:model.live="seedTypes"
                        value="AR"
                    >

                    <span class="filter-radio"></span>

                    <span class="filter-option-name">
                Авторегулярный
            </span>

                    <span class="filter-option-count">
                {{ $seedTypeCounts['AR'] ?? 0 }}
            </span>

                </label>

            </div>

        </div>

        <div class="filter-divider"></div>

        <div class="filter-group filter-group-flowering">

            <button type="button" class="filter-group-header">
                <span>Период цветения</span>

                <span class="filter-arrow" aria-hidden="true"></span>
            </button>

            <div class="filter-subtitle">
                Время от посадки до урожая
            </div>

            <div class="filter-week-values">

                <div class="filter-week-value">
                    {{ $floweringMin }} дней
                </div>

                <div class="filter-week-value">
                    {{ $floweringMax }} дней
                </div>

            </div>

            <div class="filter-range filter-flowering-range">

                <div class="filter-flowering-track"></div>

                <div
                    class="filter-flowering-range-fill"
                    style="
                left: {{ (($floweringMin - 50) / 40) * 100 }}%;
                right: {{ 100 - (($floweringMax - 50) / 40) * 100 }}%;
            "
                ></div>

                <input
                    type="range"
                    min="50"
                    max="90"
                    value="{{ $floweringMin }}"
                    wire:model.live="floweringMin"
                    class="filter-flowering-input filter-flowering-min"
                >

                <input
                    type="range"
                    min="50"
                    max="90"
                    value="{{ $floweringMax }}"
                    wire:model.live="floweringMax"
                    class="filter-flowering-input filter-flowering-max"
                >

            </div>

        </div>


        <div class="filter-divider"></div>


        <div class="filter-group filter-group-genotype">

            <button type="button" class="filter-group-header">
                <span>Генотип</span>

                <span class="filter-arrow" aria-hidden="true"></span>
            </button>

            <div class="filter-genotype-list">

                <label class="filter-option">

                    <input
                        type="radio"
                        name="genotype"
                        value="sativa"
                        wire:model.live="genotype"
                    >

                    <span class="filter-radio"></span>

                    <span class="filter-option-name">
                Сатива
            </span>

                    <span class="filter-option-count">
                {{ $genotypeCounts['sativa'] ?? 0 }}
            </span>

                </label>


                <label class="filter-option">

                    <input
                        type="radio"
                        name="genotype"
                        value="balance"
                        wire:model.live="genotype"
                    >

                    <span class="filter-radio"></span>

                    <span class="filter-option-name">
                Баланс
            </span>

                    <span class="filter-option-count">
                {{ $genotypeCounts['balance'] ?? 0 }}
            </span>

                </label>


                <label class="filter-option">

                    <input
                        type="radio"
                        name="genotype"
                        value="indica"
                        wire:model.live="genotype"
                    >

                    <span class="filter-radio"></span>

                    <span class="filter-option-name">
                Индика
            </span>

                    <span class="filter-option-count">
                {{ $genotypeCounts['indica'] ?? 0 }}
            </span>

                </label>

            </div>

        </div>

        <div class="filter-divider"></div>

        <div class="filter-group filter-group-genotype">

            <button type="button" class="filter-group-header">
                <span>Вкус</span>

                <span class="filter-arrow" aria-hidden="true"></span>
            </button>

            <div class="filter-genotype-list">

                @forelse ($tasteOptions as $option => $count)
                    <label class="filter-option">
                        <input type="checkbox" wire:model.live="tastes" value="{{ $option }}">
                        <span class="filter-radio"></span>
                        <span class="filter-option-name">{{ $option }}</span>
                        <span class="filter-option-count">{{ $count }}</span>
                    </label>
                @empty
                    <span class="filter-option-name">Нет значений</span>
                @endforelse

            </div>

        </div>

        <div class="filter-divider"></div>

        <div class="filter-group filter-group-genotype">

            <button type="button" class="filter-group-header">
                <span>Эффект</span>

                <span class="filter-arrow" aria-hidden="true"></span>
            </button>

            <div class="filter-genotype-list">

                @forelse ($effectOptions as $option => $count)
                    <label class="filter-option">
                        <input type="checkbox" wire:model.live="effects" value="{{ $option }}">
                        <span class="filter-radio"></span>
                        <span class="filter-option-name">{{ $option }}</span>
                        <span class="filter-option-count">{{ $count }}</span>
                    </label>
                @empty
                    <span class="filter-option-name">Нет значений</span>
                @endforelse

            </div>

        </div>

        <div class="filter-divider"></div>

        <div class="filter-group filter-group-genotype">

            <button type="button" class="filter-group-header">
                <span>Аромат</span>

                <span class="filter-arrow" aria-hidden="true"></span>
            </button>

            <div class="filter-genotype-list">

                @forelse ($aromaOptions as $option => $count)
                    <label class="filter-option">
                        <input type="checkbox" wire:model.live="aromas" value="{{ $option }}">
                        <span class="filter-radio"></span>
                        <span class="filter-option-name">{{ $option }}</span>
                        <span class="filter-option-count">{{ $count }}</span>
                    </label>
                @empty
                    <span class="filter-option-name">Нет значений</span>
                @endforelse

            </div>

        </div>

        <div class="filter-divider"></div>


        {{--<div class="filter-group filter-group-genotype">

            <button type="button" class="filter-group-header">
                <span>Генотип</span>

                <span class="filter-arrow" aria-hidden="true"></span>
            </button>

            <div class="filter-genotype-list bot">

                <label class="filter-option">
                    <input type="radio" name="genotype" value="sativa">

                    <span class="filter-radio"></span>

                    <span class="filter-option-name">Haze</span>

                    <span class="filter-option-count">30</span>
                </label>

                <label class="filter-option">
                    <input type="radio" name="genotype" value="mostly-sativa">

                    <span class="filter-radio"></span>

                    <span class="filter-option-name">Haze</span>

                    <span class="filter-option-count">43</span>
                </label>

                <label class="filter-option">
                    <input type="radio" name="genotype" value="indica">

                    <span class="filter-radio"></span>

                    <span class="filter-option-name">Haze</span>

                    <span class="filter-option-count">40</span>
                </label>

                <label class="filter-option">
                    <input type="radio" name="genotype" value="mostly-indica">

                    <span class="filter-radio"></span>

                    <span class="filter-option-name">Haze</span>

                    <span class="filter-option-count">20</span>
                </label>

                <label class="filter-option">
                    <input type="radio" name="genotype" value="hybrid">

                    <span class="filter-radio"></span>

                    <span class="filter-option-name">Haze</span>

                    <span class="filter-option-count">15</span>
                </label>

                <label class="filter-option">
                    <input type="radio" name="genotype" value="hybrid">

                    <span class="filter-radio"></span>

                    <span class="filter-option-name">Fast version</span>

                    <span class="filter-option-count">15</span>
                </label>

                <label class="filter-option">
                    <input type="radio" name="genotype" value="hybrid">

                    <span class="filter-radio"></span>

                    <span class="filter-option-name">Big devil</span>

                    <span class="filter-option-count">15</span>
                </label>

                <label class="filter-option">
                    <input type="radio" name="genotype" value="hybrid">

                    <span class="filter-radio"></span>

                    <span class="filter-option-name">Indica</span>

                    <span class="filter-option-count">15</span>
                </label>

                <label class="filter-option">
                    <input type="radio" name="genotype" value="hybrid">

                    <span class="filter-radio"></span>

                    <span class="filter-option-name">Sativa</span>

                    <span class="filter-option-count">15</span>
                </label>

                <label class="filter-option">
                    <input type="radio" name="genotype" value="hybrid">

                    <span class="filter-radio"></span>

                    <span class="filter-option-name">Regular</span>

                    <span class="filter-option-count">15</span>
                </label>

                <label class="filter-option">
                    <input type="radio" name="genotype" value="hybrid">

                    <span class="filter-radio"></span>

                    <span class="filter-option-name">Haze</span>

                    <span class="filter-option-count">15</span>
                </label>

            </div>

        </div>--}}

        <div class="filter-divider"></div>


        <div class="filter-group filter-group-height">

            <button type="button" class="filter-group-header">

                <span>Высота Outdoor</span>

                <span class="filter-arrow" aria-hidden="true"></span>

            </button>


            <div class="filter-height-values">

                <div class="filter-height-value">
                    {{ $heightMin ?? 70 }} см
                </div>

                <div class="filter-height-value">
                    {{ $heightMax ?? 200 }} см
                </div>

            </div>


            <div class="filter-range filter-height-range">

                <div class="filter-height-track"></div>

                <div
                    class="filter-height-range-fill"
                    style="
                left: {{ (($heightMin ?? 70) - 70) / 130 * 100 }}%;
                right: {{ 100 - (($heightMax ?? 200) - 70) / 130 * 100 }}%;
            "
                ></div>


                <input
                    type="range"
                    min="70"
                    max="200"
                    value="{{ $heightMin ?? 70 }}"
                    wire:model.live="heightMin"
                    class="filter-height-input filter-height-min"
                >


                <input
                    type="range"
                    min="70"
                    max="200"
                    value="{{ $heightMax ?? 200 }}"
                    wire:model.live="heightMax"
                    class="filter-height-input filter-height-max"
                >

            </div>

        </div>

        <div class="filter-divider"></div>

        <div class="filter-group filter-group-height">

            <button type="button" class="filter-group-header">
                <span>Высота Indoor</span>

                <span class="filter-arrow" aria-hidden="true"></span>
            </button>

            <div class="filter-height-values">
                <div class="filter-height-value">{{ $indoorHeightMin ?? 50 }} см</div>
                <div class="filter-height-value">{{ $indoorHeightMax ?? 250 }} см</div>
            </div>

            <div class="filter-range filter-height-range">
                <div class="filter-height-track"></div>
                <div
                    class="filter-height-range-fill"
                    style="
                left: {{ (($indoorHeightMin ?? 50) - 50) / 200 * 100 }}%;
                right: {{ 100 - (($indoorHeightMax ?? 250) - 50) / 200 * 100 }}%;
            "
                ></div>
                <input type="range" min="50" max="250" value="{{ $indoorHeightMin ?? 50 }}" wire:model.live="indoorHeightMin" class="filter-height-input filter-height-min">
                <input type="range" min="50" max="250" value="{{ $indoorHeightMax ?? 250 }}" wire:model.live="indoorHeightMax" class="filter-height-input filter-height-max">
            </div>

        </div>

        <div class="filter-divider"></div>

        <div class="filter-group filter-group-height">

            <button type="button" class="filter-group-header">
                <span>Урожайность Indoor</span>

                <span class="filter-arrow" aria-hidden="true"></span>
            </button>

            <div class="filter-height-values">
                <div class="filter-height-value">{{ $indoorYieldMin ?? 100 }} г</div>
                <div class="filter-height-value">{{ $indoorYieldMax ?? 1500 }} г</div>
            </div>

            <div class="filter-range filter-height-range">
                <div class="filter-height-track"></div>
                <div
                    class="filter-height-range-fill"
                    style="
                left: {{ (($indoorYieldMin ?? 100) - 100) / 1400 * 100 }}%;
                right: {{ 100 - (($indoorYieldMax ?? 1500) - 100) / 1400 * 100 }}%;
            "
                ></div>
                <input type="range" min="100" max="1500" step="10" value="{{ $indoorYieldMin ?? 100 }}" wire:model.live="indoorYieldMin" class="filter-height-input filter-height-min">
                <input type="range" min="100" max="1500" step="10" value="{{ $indoorYieldMax ?? 1500 }}" wire:model.live="indoorYieldMax" class="filter-height-input filter-height-max">
            </div>

        </div>

        <div class="filter-divider"></div>

        <div class="filter-group filter-group-height">

            <button type="button" class="filter-group-header">
                <span>Урожайность Outdoor</span>

                <span class="filter-arrow" aria-hidden="true"></span>
            </button>

            <div class="filter-height-values">
                <div class="filter-height-value">{{ $outdoorYieldMin ?? 100 }} г</div>
                <div class="filter-height-value">{{ $outdoorYieldMax ?? 2500 }} г</div>
            </div>

            <div class="filter-range filter-height-range">
                <div class="filter-height-track"></div>
                <div
                    class="filter-height-range-fill"
                    style="
                left: {{ (($outdoorYieldMin ?? 100) - 100) / 2400 * 100 }}%;
                right: {{ 100 - (($outdoorYieldMax ?? 2500) - 100) / 2400 * 100 }}%;
            "
                ></div>
                <input type="range" min="100" max="2500" step="10" value="{{ $outdoorYieldMin ?? 100 }}" wire:model.live="outdoorYieldMin" class="filter-height-input filter-height-min">
                <input type="range" min="100" max="2500" step="10" value="{{ $outdoorYieldMax ?? 2500 }}" wire:model.live="outdoorYieldMax" class="filter-height-input filter-height-max">
            </div>

        </div>

        <div class="filter-divider"></div>

        <div class="filter-group filter-group-genotype">

            <button type="button" class="filter-group-header">
                <span>Сбор урожая</span>

                <span class="filter-arrow" aria-hidden="true"></span>
            </button>

            <div class="filter-genotype-list">

                @forelse ($harvestOptions as $option => $count)
                    <label class="filter-option">

                        <input
                            type="checkbox"
                            wire:model.live="harvests"
                            value="{{ $option }}"
                        >

                        <span class="filter-radio"></span>

                        <span class="filter-option-name">{{ $option }}</span>

                        <span class="filter-option-count">{{ $count }}</span>

                    </label>
                @empty
                    <span class="filter-option-name">Нет значений</span>
                @endforelse

            </div>

        </div>

        <div class="filter-divider"></div>


        <div class="filter-group filter-group-light">

            <button type="button" class="filter-group-header">
                <span>CBD</span>

                <span class="filter-arrow" aria-hidden="true"></span>
            </button>

            <div class="filter-options">

                <label class="filter-option">

                    <input
                        type="checkbox"
                        wire:model.live="hasCbd"
                    >

                    <span class="filter-radio"></span>

                    <span class="filter-option-name">
                Есть CBD
            </span>

                    <span class="filter-option-count">
                {{ $cbdCount ?? 0 }}
            </span>

                </label>

            </div>

        </div>

        <div class="filter-divider"></div>


        <div class="filter-buttons">

            <button type="button" class="filter-apply">
                Применить
            </button>

            <button type="button" class="filter-reset" wire:click="resetFilters">
                Сбросить фильтры
            </button>

        </div>

    </aside>
    <div class="catalog-content">
        <div class="catalog-products">

            @php
                if ($currentCategory || $brand || $tag) {
                    $welcomeHeading = $brandSubcategory
                        ? $brandSubcategory->heading()
                        : $catalogInfo->name;
                    $welcomeHtml = $brandSubcategory
                        ? (string) ($brandSubcategory->seo_text ?? '')
                        : (string) ($catalogInfo->description ?? '');
                } else {
                    $welcomeHeading = 'Все семена';
                    $welcomeHtml = '';
                }

                $hasWelcomeText = trim(
                    html_entity_decode(
                        strip_tags($welcomeHtml),
                        ENT_QUOTES | ENT_HTML5,
                        'UTF-8'
                    )
                ) !== '';
            @endphp

                <div class="catalog-welcome">

                    @if($brand && $brand->logo)

                    <div class="catalog-welcome-image">

                            <img
                                src="{{ asset('storage/' . $brand->logo) }}"
                                alt="{{ $brand->name }}"
                            >

                       {{-- @else
5
                            <img
                                src="{{ asset('images/no-img2.png') }}"
                                alt="Изображение отсутствует"
                            >--}}



                        {{--@elseif($currentCategory && $currentCategory->image)

                            <img
                                src="{{ asset('storage/' . $currentCategory->image) }}"
                                alt="{{ $currentCategory->name }}"
                            >

                        @elseif($tag && $tag->image)

                            <img
                                src="{{ asset('storage/' . $tag->image) }}"
                                alt="{{ $tag->name }}"
                            >
--}}


                    </div>

                    @endif

                    <div class="catalog-welcome-content">

                        <div class="catalog-welcome-title">
                            <h1 style="margin:0;padding:0;font:inherit;line-height:inherit;">{{ $welcomeHeading }}</h1>
                            <span class="catalog-welcome-slash"></span>
                            <span class="catalog-welcome-country"></span>
                        </div>

                    </div>

                </div>

            @if(! $brand || $brandSubcategories->isNotEmpty())
            <div class="catalog-category-buttons">

                @if($brand)
                    <div class="catalog-category-buttons-row">
                        <a href="{{ route('catalog.brand', $brand) }}"
                           class="category-button{{ $brandSubcategory ? '' : ' active' }}">
                            Все товары
                        </a>

                        @foreach($brandSubcategories as $subcategory)
                            <a href="{{ route('catalog.brand.subcategory', ['brand' => $brand, 'subcategory' => $subcategory->slug]) }}"
                               class="category-button{{ $brandSubcategory && $brandSubcategory->id === $subcategory->id ? ' active' : '' }}">
                                {{ $subcategory->name }}
                            </a>
                        @endforeach
                    </div>
                @else
                    <div class="catalog-category-buttons-row" wire:loading.class="is-switching" wire:target="selectCategory">
                        <a href="{{ route('catalog.index') }}"
                           wire:click.prevent="selectCategory(null)"
                           wire:loading.attr="aria-disabled"
                           wire:target="selectCategory"
                           class="category-button{{ ! $currentCategory && ! $brand && ! $tag ? ' active' : '' }}">
                            Все семена
                        </a>
                        <a href="{{ route('catalog.category', 'autoflower') }}"
                           wire:click.prevent="selectCategory('autoflower')"
                           wire:loading.attr="aria-disabled"
                           wire:target="selectCategory"
                           class="category-button{{ $currentCategory && $currentCategory->slug === 'autoflower' ? ' active' : '' }}">
                            Автоцветущие
                        </a>
                        <a href="{{ route('catalog.category', 'feminised') }}"
                           wire:click.prevent="selectCategory('feminised')"
                           wire:loading.attr="aria-disabled"
                           wire:target="selectCategory"
                           class="category-button{{ $currentCategory && $currentCategory->slug === 'feminised' ? ' active' : '' }}">
                            Феминизированные
                        </a>
                        <a href="{{ route('catalog.category', 'regular') }}"
                           wire:click.prevent="selectCategory('regular')"
                           wire:loading.attr="aria-disabled"
                           wire:target="selectCategory"
                           class="category-button{{ $currentCategory && $currentCategory->slug === 'regular' ? ' active' : '' }}">
                            Регулярные
                        </a>
                        <a href="{{ route('catalog.category', 'miksy-semian') }}"
                           wire:click.prevent="selectCategory('miksy-semian')"
                           wire:loading.attr="aria-disabled"
                           wire:target="selectCategory"
                           class="category-button{{ $currentCategory && $currentCategory->slug === 'miksy-semian' ? ' active' : '' }}">
                            Миксы семян
                        </a>
                    </div>

                    <div class="catalog-category-buttons-row" wire:loading.class="is-switching" wire:target="selectCategory">
                        <a href="{{ route('catalog.category', 'akcii') }}"
                           wire:click.prevent="selectCategory('akcii')"
                           wire:loading.attr="aria-disabled"
                           wire:target="selectCategory"
                           class="category-button{{ $currentCategory && $currentCategory->slug === 'akcii' ? ' active' : '' }}">
                            Семена по акции
                        </a>
                        <a href="{{ route('catalog.category', 'krupnye-packi') }}"
                           wire:click.prevent="selectCategory('krupnye-packi')"
                           wire:loading.attr="aria-disabled"
                           wire:target="selectCategory"
                           class="category-button{{ $currentCategory && $currentCategory->slug === 'krupnye-packi' ? ' active' : '' }}">
                            Крупные пачки
                        </a>
                        <a href="{{ route('catalog.category', 'naibolee-populiarnye') }}"
                           wire:click.prevent="selectCategory('naibolee-populiarnye')"
                           wire:loading.attr="aria-disabled"
                           wire:target="selectCategory"
                           class="category-button{{ $currentCategory && $currentCategory->slug === 'naibolee-populiarnye' ? ' active' : '' }}">
                            Наиболее популярные
                        </a>
                        <a href="{{ route('catalog.category', 'novinki') }}"
                           wire:click.prevent="selectCategory('novinki')"
                           wire:loading.attr="aria-disabled"
                           wire:target="selectCategory"
                           class="category-button{{ $currentCategory && $currentCategory->slug === 'novinki' ? ' active' : '' }}">
                            Новинки
                        </a>
                    </div>
                @endif

            </div>
            @endif

                <div
                    class="catalog-welcome catalog-welcome-body"
                    wire:key="catalog-welcome-{{ $brand?->getKey() ?? 'b' }}-{{ $currentCategory?->getKey() ?? 'c' }}-{{ $tag?->getKey() ?? 't' }}-{{ $brandSubcategory?->getKey() ?? 's' }}"
                    x-data="catalogWelcomeText()"
                >
                    <div class="catalog-welcome-content">

                        <div
                            class="catalog-welcome-text"
                            x-ref="text"
                            :class="{ 'is-expanded': expanded }"
                            @unless($hasWelcomeText) data-empty="1" @endunless
                        >
                            @if($hasWelcomeText)
                                {!! $welcomeHtml !!}
                            @endif
                        </div>

                        <div class="catalog-welcome-more-wrap">
                            @if($currentCategory || $brand || $tag)
                                <button
                                    type="button"
                                    class="catalog-welcome-more"
                                    x-cloak
                                    x-show="showMore"
                                    x-on:click="toggle()"
                                    :aria-expanded="expanded ? 'true' : 'false'"
                                >
                                    <span x-text="expanded ? 'Свернуть' : 'Читать далее'"></span>
                                </button>
                            @endif
                        </div>

                    </div>
                </div>


            <div class="catalog-controls">

                <div class="catalog-controls-left">

                    <div class="catalog-sort">
                        <span class="catalog-controls-title">Сортировка</span>

                        <select class="catalog-select" wire:model.live="sort">
                            @foreach ($sortOptions as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="catalog-grouping">
                        <span>Группировка:</span>

                        <button type="button" class="catalog-select">
                            <span>Отсутствует</span>

                            <svg width="12" height="7" viewBox="0 0 12 7" fill="none">
                                <path d="M1 1L6 6L11 1" stroke="currentColor" stroke-width="1.5"/>
                            </svg>
                        </button>
                    </div>

                </div>

                <div class="catalog-view-buttons">

                    <button type="button" class="catalog-category-button mb catalog-filter-open">
                        Фильтр
                    </button>

                    {{--<div class="catalog-view-buttons-2">
                        <button type="button" class="catalog-view-button" data-catalog-view="2" aria-label="Два товара в строке">
                            <svg width="36" height="36" viewBox="0 0 36 36" fill="none"
                                 xmlns="http://www.w3.org/2000/svg">
                                <path
                                    d="M15 3C15.8284 3 16.5 3.67157 16.5 4.5V15C16.5 15.8284 15.8284 16.5 15 16.5H4.5C3.67157 16.5 3 15.8284 3 15V4.5C3 3.67157 3.67157 3 4.5 3H15ZM6 13.5H13.5V6H6V13.5Z"
                                    fill="#585858"/>
                                <path
                                    d="M31.5 3C32.3284 3 33 3.67157 33 4.5V15C33 15.8284 32.3284 16.5 31.5 16.5H21C20.1716 16.5 19.5 15.8284 19.5 15V4.5C19.5 3.67157 20.1716 3 21 3H31.5ZM22.5 13.5H30V6H22.5V13.5Z"
                                    fill="#585858"/>
                                <path
                                    d="M31.5 19.5C32.3284 19.5 33 20.1716 33 21V31.5C33 32.3284 32.3284 33 31.5 33H21C20.1716 33 19.5 32.3284 19.5 31.5V21C19.5 20.1716 20.1716 19.5 21 19.5H31.5ZM22.5 30H30V22.5H22.5V30Z"
                                    fill="#585858"/>
                                <path
                                    d="M15 19.5C15.8284 19.5 16.5 20.1716 16.5 21V31.5C16.5 32.3284 15.8284 33 15 33H4.5C3.67157 33 3 32.3284 3 31.5V21C3 20.1716 3.67157 19.5 4.5 19.5H15ZM6 30H13.5V22.5H6V30Z"
                                    fill="#585858"/>
                            </svg>
                        </button>

                        <button type="button" class="catalog-view-button" data-catalog-view="1" aria-label="Один товар в строке">
                            <svg width="36" height="36" viewBox="0 0 36 36" fill="none"
                                 xmlns="http://www.w3.org/2000/svg">
                                <path
                                    d="M31.5 6C31.5 5.17157 30.8284 4.5 30 4.5H6C5.17157 4.5 4.5 5.17157 4.5 6V12C4.5 12.8284 5.17157 13.5 6 13.5H30C30.8284 13.5 31.5 12.8284 31.5 12V6ZM34.5 12C34.5 14.4853 32.4853 16.5 30 16.5H6C3.51472 16.5 1.5 14.4853 1.5 12V6C1.5 3.51472 3.51472 1.5 6 1.5H30C32.4853 1.5 34.5 3.51472 34.5 6V12Z"
                                    fill="#585858"/>
                                <path
                                    d="M31.5 24C31.5 23.1716 30.8284 22.5 30 22.5H6C5.17157 22.5 4.5 23.1716 4.5 24V30C4.5 30.8284 5.17157 31.5 6 31.5H30C30.8284 31.5 31.5 30.8284 31.5 30V24ZM34.5 30C34.5 32.4853 32.4853 34.5 30 34.5H6C3.51472 34.5 1.5 32.4853 1.5 30V24C1.5 21.5147 3.51472 19.5 6 19.5H30C32.4853 19.5 34.5 21.5147 34.5 24V30Z"
                                    fill="#585858"/>
                            </svg>
                        </button>
                    </div>--}}


                </div>

            </div>

            <div class="catalog-products-list">
                <!-- товары -->
            </div>

            <div class="products-grid-catalog">

                  @forelse($products as $product)
                      @include('components.product-card', ['product' => $product, 'catalogWireKey' => true])
                  @empty
                      <p class="catalog-empty" wire:key="catalog-empty">Товары не найдены</p>
                  @endforelse

            </div>

            @if ($products->lastPage() > 1)
                @php
                    $currentPage = $products->currentPage();
                    $lastPage = $products->lastPage();
                @endphp

                <nav class="products-pagination" aria-label="Пагинация каталога">
                    <button
                        type="button"
                        class="pagination-button pagination-button--nav {{ $currentPage <= 1 ? 'disabled' : '' }}"
                        wire:click="previousPage"
                        @disabled($currentPage <= 1)
                        aria-label="Предыдущая страница"
                    >
                        Назад
                    </button>

                    <div class="products-pagination__pages" aria-hidden="false">
                        @foreach ($paginationElements as $element)
                            @if ($element === null)
                                <span class="pagination-ellipsis" aria-hidden="true">…</span>
                            @else
                                <button
                                    type="button"
                                    wire:click="gotoPage({{ $element }})"
                                    class="pagination-button pagination-button--page {{ $currentPage === $element ? 'active' : '' }}"
                                    @if ($currentPage === $element) aria-current="page" @endif
                                    aria-label="Страница {{ $element }}"
                                >
                                    {{ $element }}
                                </button>
                            @endif
                        @endforeach
                    </div>

                    <span class="products-pagination__status" aria-live="polite">
                        {{ $currentPage }} / {{ $lastPage }}
                    </span>

                    <button
                        type="button"
                        class="pagination-button pagination-button--nav {{ $currentPage >= $lastPage ? 'disabled' : '' }}"
                        wire:click="nextPage"
                        @disabled($currentPage >= $lastPage)
                        aria-label="Следующая страница"
                    >
                        Вперёд
                    </button>
                </nav>
            @endif


        </div>

    </div>

</div>

@script
<script>
    window.__catalogCategoryWire = $wire;

    window.__catalogApplyCategory = function (payload, pushStateOverride) {
        if (!payload || typeof payload !== 'object') {
            return;
        }

        const pushState = typeof pushStateOverride === 'boolean'
            ? pushStateOverride
            : payload.pushState !== false;

        if (payload.title) {
            document.title = payload.title;
        }

        const description = document.querySelector('meta[name="description"]');
        if (description) {
            if (payload.description) {
                description.setAttribute('content', payload.description);
            } else {
                description.remove();
            }
        } else if (payload.description) {
            const meta = document.createElement('meta');
            meta.setAttribute('name', 'description');
            meta.setAttribute('content', payload.description);
            document.head.appendChild(meta);
        }

        const keywords = document.querySelector('meta[name="keywords"]');
        if (keywords) {
            if (payload.keywords) {
                keywords.setAttribute('content', payload.keywords);
            } else {
                keywords.remove();
            }
        } else if (payload.keywords) {
            const meta = document.createElement('meta');
            meta.setAttribute('name', 'keywords');
            meta.setAttribute('content', payload.keywords);
            document.head.appendChild(meta);
        }

        const canonical = document.querySelector('link[rel="canonical"]');
        if (canonical && payload.canonical) {
            canonical.setAttribute('href', payload.canonical);
        }

        const syncMeta = (selector, value) => {
            const element = document.querySelector(selector);
            if (element && value) {
                element.setAttribute('content', value);
            }
        };

        syncMeta('meta[property="og:title"]', payload.title);
        syncMeta('meta[property="og:description"]', payload.description);
        syncMeta('meta[property="og:url"]', payload.canonical);
        syncMeta('meta[name="twitter:title"]', payload.title);
        syncMeta('meta[name="twitter:description"]', payload.description);

        if (payload.url) {
            const state = {
                catalogAjax: true,
                slug: payload.slug ?? null,
            };

            if (pushState) {
                history.pushState(state, '', payload.url);
            } else {
                history.replaceState(state, '', payload.url);
            }
        }
    };

    if (!window.__catalogCategoryPopstate) {
        window.__catalogCategoryPopstate = true;

        const initialSlug = @json(optional($currentCategory)->slug);
        history.replaceState({ catalogAjax: true, slug: initialSlug }, '', window.location.href);

        window.addEventListener('popstate', (event) => {
            if (!window.__catalogCategoryWire) {
                return;
            }

            if (window.__catalogCategorySwitching) {
                return;
            }

            const path = window.location.pathname.replace(/\/+$/, '') || '/';
            let slug = null;

            if (path === '/vsesemena') {
                slug = null;
            } else {
                const match = path.match(/^\/catalog\/([^/]+)$/);

                if (!match || match[1] === 'tag') {
                    return;
                }

                slug = match[1];
            }

            window.__catalogCategorySwitching = true;
            Promise.resolve(window.__catalogCategoryWire.selectCategory(slug, false))
                .finally(() => {
                    window.__catalogCategorySwitching = false;
                });
        });
    }

    if (!window.__catalogFilterAccordion) {
        window.__catalogFilterAccordion = true;

        const openFilters = new Set();

        const headers = () => document.querySelectorAll('.catalog-filter .filter-group-header');

        const applyOpenFilters = () => {
            headers().forEach((header, index) => {
                const group = header.closest('.filter-group');

                if (!group) {
                    return;
                }

                const open = openFilters.has(index);
                group.classList.toggle('is-open', open);
                header.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
        };

        const markThcHandle = (input) => {
            const values = input.closest('.filter-group')?.querySelectorAll('.filter-percent-value');

            if (!values || values.length < 2) {
                return;
            }

            const index = input.classList.contains('filter-thc-max') ? 1 : 0;

            values.forEach((value, valueIndex) => {
                value.classList.toggle('active', valueIndex === index);
            });
        };

        document.addEventListener('pointerdown', (event) => {
            const input = event.target.closest?.('.filter-thc-input');

            if (!input || !input.closest('.catalog-filter')) {
                return;
            }

            markThcHandle(input);
        });

        document.addEventListener('click', (event) => {
            if (!event.target.closest('.catalog-filter .filter-reset')) {
                return;
            }

            document.querySelectorAll('.filter-group-flowering .filter-percent-value.active')
                .forEach((value) => value.classList.remove('active'));
        });

        const CATALOG_VIEW_KEY = 'catalog-product-view';

        const applyCatalogProductView = (mode) => {
            const grid = document.querySelector('.products-grid-catalog');
            const buttons = document.querySelectorAll('.catalog-view-buttons-2 .catalog-view-button');

            if (!grid || buttons.length < 2) {
                return;
            }

            grid.classList.remove('catalog-view-2', 'catalog-view-1');
            buttons.forEach((button) => button.classList.remove('active'));

            if (mode === '2') {
                grid.classList.add('catalog-view-2');
                buttons[0].classList.add('active');
            } else if (mode === '1') {
                grid.classList.add('catalog-view-1');
                buttons[1].classList.add('active');
            }
        };

        const restoreCatalogProductView = () => {
            const saved = localStorage.getItem(CATALOG_VIEW_KEY);
            applyCatalogProductView(saved === '1' || saved === '2' ? saved : '3');
        };

        const preserveFilterDom = () => {
            const hook = () => {
                Livewire.hook('morph.updating', ({ el, toEl, component }) => {
                    if (!component || component.name !== 'catalog-filter' || !el.classList || !toEl.classList) {
                        return;
                    }

                    if (el.classList.contains('filter-group') && el.classList.contains('is-open')) {
                        toEl.classList.add('is-open');
                    }

                    if (el.classList.contains('filter-percent-value') && el.classList.contains('active')) {
                        toEl.classList.add('active');
                    }

                    if (el.classList.contains('products-grid-catalog')) {
                        ['catalog-view-2', 'catalog-view-1'].forEach((className) => {
                            if (el.classList.contains(className)) {
                                toEl.classList.add(className);
                            }
                        });
                    }

                    if (el.classList.contains('catalog-view-button') && el.classList.contains('active')) {
                        toEl.classList.add('active');
                    }
                });
            };

            if (window.Livewire) {
                hook();
            } else {
                document.addEventListener('livewire:init', hook, { once: true });
            }
        };

        preserveFilterDom();

        document.addEventListener('click', (event) => {
            const header = event.target.closest('.filter-group-header');

            if (!header || !header.closest('.catalog-filter')) {
                return;
            }

            const group = header.closest('.filter-group');

            if (!group) {
                return;
            }

            const index = Array.from(headers()).indexOf(header);

            if (index < 0) {
                return;
            }

            const open = !group.classList.contains('is-open');
            group.classList.toggle('is-open', open);
            header.setAttribute('aria-expanded', open ? 'true' : 'false');

            if (open) {
                openFilters.add(index);
            } else {
                openFilters.delete(index);
            }
        });

        document.addEventListener('click', (event) => {
            const button = event.target.closest('.catalog-view-buttons-2 .catalog-view-button');

            if (!button) {
                return;
            }

            const mode = button.dataset.catalogView === '1' || button.dataset.catalogView === '2'
                ? button.dataset.catalogView
                : '3';
            const nextMode = button.classList.contains('active') ? '3' : mode;

            localStorage.setItem(CATALOG_VIEW_KEY, nextMode);
            applyCatalogProductView(nextMode);
        });

        const restoreAfterLivewire = () => {
            Livewire.hook('commit', ({ succeed }) => {
                succeed(() => {
                    setTimeout(() => {
                        applyOpenFilters();
                        restoreCatalogProductView();
                    });
                });
            });
        };

        if (window.Livewire) {
            restoreAfterLivewire();
        } else {
            document.addEventListener('livewire:init', restoreAfterLivewire, { once: true });
        }

        applyOpenFilters();
        restoreCatalogProductView();
    }

    if (!window.__catalogPaginationScroll) {
        window.__catalogPaginationScroll = true;

        const paginationMethods = new Set(['previousPage', 'nextPage', 'gotoPage']);

        const currentCatalogPage = () => {
            const active = document.querySelector('nav.products-pagination .pagination-button--page.active');

            if (active) {
                const page = Number.parseInt(active.textContent, 10);

                if (Number.isFinite(page)) {
                    return page;
                }
            }

            const status = document.querySelector('nav.products-pagination .products-pagination__status');

            if (!status) {
                return null;
            }

            const page = Number.parseInt(status.textContent, 10);

            return Number.isFinite(page) ? page : null;
        };

        const scrollCatalogToStart = () => {
            const target = document.querySelector('.catalog-controls')
                || document.querySelector('.products-grid-catalog')
                || document.querySelector('.catalog-layout');

            if (!target) {
                return;
            }

            const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            target.scrollIntoView({
                behavior: reduceMotion ? 'auto' : 'smooth',
                block: 'start',
            });
        };

        const bindCatalogPaginationScroll = () => {
            Livewire.hook('commit', ({ component, commit, succeed }) => {
                if (!component || component.name !== 'catalog-filter') {
                    return;
                }

                const calls = Array.isArray(commit?.calls) ? commit.calls : [];

                if (!calls.some((call) => paginationMethods.has(call.method))) {
                    return;
                }

                const pageBefore = currentCatalogPage();

                succeed(() => {
                    const pageAfter = currentCatalogPage();

                    if (pageBefore === null || pageAfter === null || pageBefore === pageAfter) {
                        return;
                    }

                    scrollCatalogToStart();
                });
            });
        };

        if (window.Livewire) {
            bindCatalogPaginationScroll();
        } else {
            document.addEventListener('livewire:init', bindCatalogPaginationScroll, { once: true });
        }
    }
</script>
@endscript

