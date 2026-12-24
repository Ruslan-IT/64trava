@extends('layouts.app')

@section('title', $seoTitle ?? ('Все семена | '.config('app.name')))
@section('meta_description', $seoDescription ?? '')
@section('meta_keywords', $seoKeywords ?? '')
@section('canonical', $canonicalUrl ?? route('catalog.index'))
@section('og_type', 'website')
@section('og_image_alt', $seoTitle ?? ('Все семена | '.config('app.name')))

@push('schema')
    @php
        $crumbs = [
            ['name' => 'Главная', 'url' => route('home')],
        ];

        if (! empty($brandSubcategory) && ! empty($brand)) {
            $crumbs[] = ['name' => 'Все семена', 'url' => route('catalog.index')];
            $crumbs[] = ['name' => $brand->name, 'url' => route('catalog.brand', $brand)];
            $crumbs[] = ['name' => $brandSubcategory->heading(), 'url' => $canonicalUrl];
        } elseif (! empty($brand)) {
            $crumbs[] = ['name' => 'Все семена', 'url' => route('catalog.index')];
            $crumbs[] = ['name' => $brand->name, 'url' => $canonicalUrl];
        } elseif (! empty($currentCategory)) {
            $crumbs[] = ['name' => 'Все семена', 'url' => route('catalog.index')];
            $crumbs[] = ['name' => $currentCategory->name, 'url' => $canonicalUrl];
        } elseif (! empty($tag)) {
            $crumbs[] = ['name' => 'Все семена', 'url' => route('catalog.index')];
            $crumbs[] = ['name' => $tag->name, 'url' => $canonicalUrl];
        } else {
            $crumbs[] = ['name' => 'Все семена', 'url' => $canonicalUrl ?? route('catalog.index')];
        }

        $breadcrumbSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => collect($crumbs)->values()->map(function (array $crumb, int $index) {
                return [
                    '@type' => 'ListItem',
                    'position' => $index + 1,
                    'name' => $crumb['name'],
                    'item' => $crumb['url'],
                ];
            })->all(),
        ];
    @endphp
    @include('components.json-ld', ['schema' => $breadcrumbSchema])
@endpush

@section('content')

    @include('components.breadcrumbs')

    <main>


        <div class="container">



            @livewire('catalog-filter', [
                'currentCategory' => $currentCategory,
                'brand' => $brand,
                'tag' => $tag,
                'catalogInfo' => $catalogInfo,
                'brandSubcategory' => $brandSubcategory ?? null,
            ])





        </div>


    </main>

    <script>
        document.addEventListener('click', (event) => {
            const currentFilter = document.querySelector('.catalog-filter');

            if (!currentFilter) {
                return;
            }

            if (event.target.closest('.settings')) {
                currentFilter.classList.toggle('active');
            }

            if (event.target.closest('.catalog-filter-open')) {
                event.preventDefault();
                currentFilter.classList.add('active');
            }

            if (event.target.closest('.catalog-filter-close')) {
                currentFilter.classList.remove('active');
            }
        });
    </script>

    {{-- вариант фасовки --}}
    <script>
        function initCatalogProductCards() {
            document.querySelectorAll('.product-card').forEach(card => {
                if (card.dataset.variantsBound === '1') {
                    return;
                }

                card.dataset.variantsBound = '1';

                const variants = card.querySelectorAll('.pagination-button');
                const outOfStock = card.querySelector('.variant-out-of-stock');

                const price = card.querySelector('.product-current-price');
                const oldPrice = card.querySelector('.product-old-price');

                const quantityValue = card.querySelector('.quantity-value');
                const minusButton = card.querySelector('.quantity-button:first-child');
                const plusButton = card.querySelector('.quantity-button:last-child');

                let selectedVariant = null;
                let quantity = 1;

                variants.forEach(variant => {
                    variant.addEventListener('click', function (e) {
                        e.preventDefault();

                        if (this.classList.contains('disabled')) {
                            return;
                        }

                        selectedVariant = this;

                        const variantPrice = parseFloat(this.dataset.price);
                        const variantOldPrice = parseFloat(this.dataset.oldPrice);

                        if (price) {
                            price.textContent = variantPrice + ' р';
                        }

                        if (oldPrice) {
                            if (variantOldPrice && variantOldPrice > variantPrice) {
                                oldPrice.textContent = '$ ' + variantOldPrice;
                                oldPrice.style.display = '';
                            } else {
                                oldPrice.style.display = 'none';
                            }
                        }

                        variants.forEach(item => {
                            item.classList.remove('active');
                        });

                        this.classList.add('active');

                        if (outOfStock) {
                            outOfStock.style.display = 'none';
                        }
                        quantity = 1;
                        if (quantityValue) {
                            quantityValue.textContent = quantity;
                        }
                        if (minusButton) {
                            minusButton.disabled = false;
                        }
                        if (plusButton) {
                            plusButton.disabled = false;
                        }
                    });
                });

                minusButton?.addEventListener('click', function () {
                    if (!selectedVariant) {
                        return;
                    }

                    if (quantity > 1) {
                        quantity--;
                    }

                    quantityValue.textContent = quantity;
                    plusButton.disabled = false;
                });

                plusButton?.addEventListener('click', function () {
                    if (!selectedVariant) {
                        return;
                    }

                    quantity++;

                    quantityValue.textContent = quantity;
                    plusButton.disabled = false;
                });
            });
        }

        document.addEventListener('DOMContentLoaded', initCatalogProductCards);
        document.addEventListener('livewire:navigated', initCatalogProductCards);
    </script>


    <script>
        window.catalogWelcomeText = function catalogWelcomeText() {
            return {
                expanded: false,
                showMore: false,
                init() {
                    this.expanded = false;
                    this.$nextTick(() => this.measure());
                    requestAnimationFrame(() => this.measure());
                },
                measure() {
                    const el = this.$refs.text;

                    if (!el || el.dataset.empty === '1') {
                        this.showMore = false;
                        this.expanded = false;
                        return;
                    }

                    this.expanded = false;

                    this.$nextTick(() => {
                        this.showMore = el.scrollHeight > el.clientHeight + 1;
                        this.expanded = false;
                    });
                },
                toggle() {
                    this.expanded = !this.expanded;
                },
            };
        };
    </script>

@endsection
