<div>
    <main>
        <section class="cart-steps">
            <div class="cart-steps-inner">

                <div class="cart-step cart-step--active">
                    <div class="cart-step-icon">
                        <svg width="" height="" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <rect width="32" height="32" rx="16" fill="#277423"/>
                            <path d="M13 13.1133V12.4667C13 10.9667 14.2067 9.49334 15.7067 9.35334C17.4933 9.18001 19 10.5867 19 12.34V13.26" stroke="white" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M13.9999 22.6668H17.9999C20.6799 22.6668 21.1599 21.5935 21.2999 20.2868L21.7999 16.2868C21.9799 14.6602 21.5132 13.3335 18.6666 13.3335H13.3332C10.4866 13.3335 10.0199 14.6602 10.1999 16.2868L10.6999 20.2868C10.8399 21.5935 11.3199 22.6668 13.9999 22.6668Z" stroke="white" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M18.3302 15.9998H18.3361" stroke="white" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M13.6632 15.9998H13.6692" stroke="white" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>

                    </div>

                    <span>Корзина</span>
                </div>

                <div class="cart-step-line"></div>

                <div class="cart-step">
                    <div class="cart-step-icon">
                        <svg width="" height="" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <rect x="0.5" y="0.5" width="31" height="31" rx="15.5" fill="white"/>
                            <rect x="0.5" y="0.5" width="31" height="31" rx="15.5" stroke="#D8D8D8"/>
                            <path d="M22.6668 15.9998V19.3332C22.6668 21.3332 21.3335 22.6665 19.3335 22.6665H12.6668C10.6668 22.6665 9.3335 21.3332 9.3335 19.3332V15.9998C9.3335 14.1865 10.4268 12.9198 12.1268 12.7065C12.3002 12.6798 12.4802 12.6665 12.6668 12.6665H19.3335C19.5068 12.6665 19.6735 12.6732 19.8335 12.6998C21.5535 12.8998 22.6668 14.1732 22.6668 15.9998Z" stroke="#585858" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M19.8341 12.7002C19.6741 12.6735 19.5074 12.6668 19.3341 12.6668H12.6674C12.4808 12.6668 12.3008 12.6802 12.1274 12.7068C12.2208 12.5202 12.3541 12.3468 12.5141 12.1868L14.6808 10.0135C15.5941 9.10683 17.0741 9.10683 17.9874 10.0135L19.1541 11.1935C19.5808 11.6135 19.8074 12.1468 19.8341 12.7002Z" stroke="#585858" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M22.6668 16.3335H20.6668C19.9335 16.3335 19.3335 16.9335 19.3335 17.6668C19.3335 18.4002 19.9335 19.0002 20.6668 19.0002H22.6668" stroke="#585858" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>

                    </div>

                    <span>Оформление заказа</span>
                </div>

                <div class="cart-step-line"></div>

                <div class="cart-step">
                    <div class="cart-step-icon">
                        <svg width="" height="" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <rect x="0.5" y="0.5" width="31" height="31" rx="15.5" fill="white"/>
                            <rect x="0.5" y="0.5" width="31" height="31" rx="15.5" stroke="#D8D8D8"/>
                            <path d="M20.6065 17.7948C20.6065 18.6548 21.3132 19.3548 22.1732 19.3548C22.1732 21.8548 21.5465 22.4814 19.0465 22.4814H12.7932C10.2932 22.4814 9.6665 21.8548 9.6665 19.3548V19.0481C10.5265 19.0481 11.2332 18.3414 11.2332 17.4814C11.2332 16.6214 10.5265 15.9148 9.6665 15.9148V15.6081C9.67317 13.1081 10.2932 12.4814 12.7932 12.4814H19.0398C21.5398 12.4814 22.1665 13.1081 22.1665 15.6081V16.2348C21.3065 16.2348 20.6065 16.9281 20.6065 17.7948Z" stroke="#585858" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M18.8076 12.4818H12.7476L14.7009 10.5285C16.2942 8.93516 17.0942 8.93516 18.6876 10.5285L19.0876 10.9285C18.6676 11.3485 18.5676 11.9685 18.8076 12.4818Z" stroke="#585858" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M14.5859 12.4819L14.5859 22.4819" stroke="#585858" stroke-linecap="round" stroke-linejoin="round" stroke-dasharray="5 5"/>
                        </svg>
                    </div>

                    <span>Заказ завершён</span>
                </div>

            </div>
        </section>



        <section class="cart-page">
            <div class="container">

                <div class="cart-page-heading">
                    <h1>Ваша корзина,</h1>

                    <span>
                        <strong id="cartProductsCount">
                            {{ $cartCount }}
                        </strong>

                        {{ trans_choice('товар|товара|товаров', $cartCount) }}
                    </span>
                </div>

                <div class="cart-page-layout">

                    <!-- Левая часть -->
                    <div class="cart-products">

                        <label class="cart-select-all">
                            <input type="checkbox" id="cartSelectAll">
                            <span>Выбрать всё</span>
                        </label>

                        <div class="cart-products-list">

                            @forelse($cart as $variantId => $item)

                                @php
                                    $variant = $variants[$variantId] ?? null;
                                @endphp

                                @if($variant)
                                    @php
                                        $product = $variant->product;
                                        $productImage = $product?->mainImagePath();
                                    @endphp

                                    <article
                                        class="cart-product-item"
                                        data-variant-id="{{ $variant->id }}"
                                        data-sku="{{ $variant->sku }}"
                                        data-price="{{ $variant->price }}"
                                        data-stock="{{ $variant->stock }}"
                                    >

                                        <div class="cart-product">
                                            <label class="cart-product-checkbox">
                                                <input
                                                    type="checkbox"
                                                    class="cart-product-check"
                                                    value="{{ $variant->id }}"
                                                    wire:model.live="selectedItems"
                                                    wire:change="selectionChanged"
                                                >
                                            </label>
                                            <img
                                                src="{{ $productImage
                                                    ? asset('storage/'.$productImage)
                                                    : asset('images/no-img2.png') }}"
                                                alt="{{ $product?->name }}"
                                                class="cart-product-image"
                                            >


                                            <div class="cart-product-info">

                                                <div class="cart-product-title-row">
                                                    <div>
                                                        <h2>
                                                            <a href="{{ route('product.show', $product->slug) }}">
                                                                {{ $product->name }}
                                                            </a>
                                                        </h2>

                                                        <p class="cart-product-subtitle">
                                                            {{ $variant->name }}
                                                        </p>

                                                        @if(\App\Models\Product::hasPublicValue($product->brand?->name))
                                                            <p class="cart-product-description">
                                                                {{ $product->brand->name }}
                                                            </p>
                                                        @endif

                                                        @if($variant->sku)
                                                            <p class="cart-product-description">
                                                                Артикул: {{ $variant->sku }}
                                                            </p>
                                                        @endif
                                                    </div>

                                                    <button class="cart-product-remove"  wire:click="remove({{ $variant->id }})" type="button">
                                                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                            <g clip-path="url(#clip0_16732_4534)">
                                                                <path d="M15.3106 8.69531C15.0001 8.69531 14.7485 8.94692 14.7485 9.25737V19.8803C14.7485 20.1905 15.0001 20.4423 15.3106 20.4423C15.621 20.4423 15.8727 20.1905 15.8727 19.8803V9.25737C15.8727 8.94692 15.621 8.69531 15.3106 8.69531Z" fill="white"/>
                                                                <path d="M8.67827 8.69531C8.36782 8.69531 8.11621 8.94692 8.11621 9.25737V19.8803C8.11621 20.1905 8.36782 20.4423 8.67827 20.4423C8.98872 20.4423 9.24033 20.1905 9.24033 19.8803V9.25737C9.24033 8.94692 8.98872 8.69531 8.67827 8.69531Z" fill="white"/>
                                                                <path d="M4.10952 6.97784V21.3033C4.10952 22.15 4.41535 22.9452 4.94959 23.5157C5.48136 24.0879 6.22143 24.4127 6.99594 24.414H17.832C18.6067 24.4127 19.3468 24.0879 19.8783 23.5157C20.4125 22.9452 20.7184 22.15 20.7184 21.3033V6.97784C21.7804 6.69166 22.4685 5.65006 22.3265 4.54374C22.1842 3.43764 21.256 2.61022 20.1571 2.60999H17.2248V1.88319C17.2281 1.272 16.9901 0.685107 16.5639 0.253342C16.1377 -0.178196 15.5588 -0.418495 14.9567 -0.413498H9.87116C9.26914 -0.418495 8.69016 -0.178196 8.26397 0.253342C7.83779 0.685107 7.59975 1.272 7.60311 1.88319V2.60999H4.67083C3.57193 2.61022 2.64372 3.43764 2.50144 4.54374C2.35938 5.65006 3.04753 6.69166 4.10952 6.97784ZM17.832 23.2511H6.99594C6.01672 23.2511 5.25496 22.3971 5.25496 21.3033V7.02894H19.5729V21.3033C19.5729 22.3971 18.8112 23.2511 17.832 23.2511ZM8.74855 1.88319C8.74474 1.58043 8.86197 1.28903 9.07361 1.07531C9.28502 0.861583 9.57272 0.744159 9.87116 0.749383H14.9567C15.2552 0.744159 15.5429 0.861583 15.7543 1.07531C15.9659 1.28881 16.0831 1.58043 16.0793 1.88319V2.60999H8.74855V1.88319ZM4.67083 3.77287H20.1571C20.7264 3.77287 21.188 4.24143 21.188 4.81947C21.188 5.3975 20.7264 5.86606 20.1571 5.86606H4.67083C4.10147 5.86606 3.63994 5.3975 3.63994 4.81947C3.63994 4.24143 4.10147 3.77287 4.67083 3.77287Z" fill="white"/>
                                                                <path d="M11.9942 8.69531C11.6837 8.69531 11.4321 8.94692 11.4321 9.25737V19.8803C11.4321 20.1905 11.6837 20.4423 11.9942 20.4423C12.3046 20.4423 12.5563 20.1905 12.5563 19.8803V9.25737C12.5563 8.94692 12.3046 8.69531 11.9942 8.69531Z" fill="white"/>
                                                            </g>
                                                            <defs>
                                                                <clipPath id="clip0_16732_4534">
                                                                    <rect width="24" height="24" fill="white"/>
                                                                </clipPath>
                                                            </defs>
                                                        </svg>
                                                        <span>Удалить</span>
                                                    </button>
                                                </div>

                                                <div class="cart-product-properties">

                                                    <div class="cart-product-block desktop">
                                                        @if(\App\Models\Product::hasPublicValue($product->thc))
                                                            <div class="cart-product-property">
                                                                <svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                                    <g clip-path="url(#clip0_16497_8194)">
                                                                        <path d="M10.2716 2.14064L13.9786 4.00207L17.6855 5.8635L17.9619 6.00414V6.28542V7.18718C17.7808 7.07963 17.5807 6.98862 17.3615 6.91417C17.2376 6.86453 17.1042 6.83144 16.9708 6.79007C16.9327 6.7818 16.8851 6.76525 16.8469 6.75698V6.5667L13.4163 4.84592L9.98571 3.12513L6.55509 4.84592L3.12448 6.5667V6.69907H2.14294H2.05718H2V6.28542V6.00414L2.27635 5.8635L5.98332 4.00207L9.69029 2.14064L9.96665 2L10.243 2.14064H10.2716ZM17.9714 12.8128V13.7146V13.9959L17.6951 14.1365L13.9881 15.9979L10.2811 17.8594L10.0048 18L9.72841 17.8594L6.02144 15.9979L2.31447 14.1365L2.03812 13.9959V13.7146V13.3009H2.69565H3.15307V13.4333L6.58368 15.1541L10.0143 16.8749L13.4449 15.1541L16.8755 13.4333V13.243C16.9136 13.2347 16.9613 13.2265 16.9994 13.2099C17.0566 13.1934 17.1042 13.1768 17.1614 13.1603H17.19L17.3996 13.0858C17.514 13.0445 17.6379 12.9948 17.7713 12.9286C17.8475 12.8873 17.9238 12.8459 18 12.8046L17.9714 12.8128Z" fill="#585858"></path>
                                                                        <path d="M3.79124 8.51935H2.15217H2.06641V8.44489V7.73341V7.65896H2.15217H6.56432H6.65009V7.73341V8.44489V8.51935H6.56432H4.92525V12.2505V12.3249H4.83949H3.87701H3.79124V12.2505V8.51935ZM12.0057 7.73341V12.2505V12.3249H11.9199H10.9574H10.8716V12.2505V10.3891H8.34634V12.2505V12.3249H8.26057H7.29809H7.21233V12.2505V7.73341V7.65896H7.29809H8.26057H8.34634V7.73341V9.52866H10.8716V7.73341V7.65896H10.9574H11.9199H12.0057V7.73341ZM15.7317 12.3911C15.4649 12.3911 15.2076 12.3663 14.9598 12.3167C14.712 12.267 14.4833 12.1843 14.2641 12.085C14.045 11.9857 13.8544 11.8616 13.6828 11.7127C13.5113 11.5721 13.3588 11.4066 13.235 11.2246C13.1111 11.0426 13.0158 10.8441 12.9586 10.6455C12.9014 10.4387 12.8633 10.2236 12.8633 9.99195C12.8633 9.7603 12.8919 9.5452 12.9586 9.33838C13.0253 9.13155 13.1111 8.94127 13.2445 8.75927C13.3684 8.57726 13.5208 8.4118 13.6924 8.27116C13.8639 8.13052 14.064 8.00642 14.2737 7.89887C14.4929 7.7996 14.7216 7.71687 14.9693 7.66723C15.2171 7.61759 15.4744 7.59277 15.7412 7.59277C15.9604 7.59277 16.17 7.60932 16.3702 7.64241C16.5703 7.6755 16.7609 7.72514 16.9419 7.79133C17.304 7.92369 17.6185 8.12225 17.8663 8.37044L17.9235 8.42007L17.8663 8.46971L17.2373 8.98264L17.1706 9.03228L17.1135 8.97437C16.9324 8.80891 16.7323 8.67654 16.5131 8.59381C16.2939 8.51108 16.0462 8.46971 15.7889 8.46971C15.4458 8.46971 15.1409 8.5359 14.874 8.65999C14.7406 8.72618 14.6167 8.80063 14.5119 8.89164C14.4071 8.98264 14.3213 9.08192 14.2451 9.19774C14.1688 9.31356 14.1117 9.43765 14.0736 9.56175C14.0354 9.69412 14.0164 9.83476 14.0164 9.9754C14.0164 10.1243 14.0354 10.265 14.0736 10.3891C14.1117 10.5214 14.1688 10.6372 14.2451 10.7531C14.3213 10.8689 14.4071 10.9682 14.5119 11.0592C14.6167 11.1502 14.7406 11.2246 14.874 11.2908C15.0074 11.357 15.1504 11.4066 15.3029 11.4397C15.4553 11.4728 15.6173 11.4894 15.7889 11.4894C16.313 11.4894 16.7609 11.3156 17.1135 10.9764L17.1706 10.9185L17.2373 10.9682L17.8663 11.4811L17.9235 11.5307L17.8663 11.5804C17.7424 11.7045 17.5995 11.8203 17.447 11.9196C17.2945 12.0188 17.123 12.1016 16.9419 12.1677C16.7609 12.2339 16.5703 12.2836 16.3702 12.3167C16.17 12.3498 15.9604 12.3663 15.7412 12.3663L15.7317 12.3911Z" fill="#585858"></path>
                                                                    </g>
                                                                    <defs>
                                                                        <clipPath id="clip0_16497_8194">
                                                                            <rect width="16" height="16" fill="white" transform="translate(2 2)"></rect>
                                                                        </clipPath>
                                                                    </defs>
                                                                </svg>
                                                                <span>{{ $product->thc }}%</span>
                                                            </div>
                                                        @endif

                                                        @if(\App\Models\Product::hasPublicValue($product->seed_type))
                                                            <div class="cart-product-property">
                                                                <span>Тип семян: <strong>{{ $product->seed_type }}</strong></span>
                                                            </div>
                                                        @endif

                                                        @if(\App\Models\Product::hasPublicValue($product->height))
                                                            <div class="cart-product-property">
                                                                <svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                                    <g clip-path="url(#clip0_16497_8207)">
                                                                        <path d="M15.521 1.44336V18.9577H14.1006V1.44336H15.521Z" fill="#585858"></path>
                                                                        <path d="M10.8701 3.95189L14.318 0.504009L14.8106 0L15.3146 0.504009L18.7624 3.95189L17.7544 4.94845L14.8106 2.00458L11.8667 4.94845L10.8701 3.95189Z" fill="#585858"></path>
                                                                        <path d="M9.9541 8.8087L14.3184 4.44444L14.8109 3.94043L15.3149 4.44444L19.6792 8.8087L18.6712 9.80526L14.8109 5.94501L10.9507 9.80526L9.9541 8.8087Z" fill="#585858"></path>
                                                                        <path d="M9.3584 13.3446L14.3183 8.3961L14.8109 7.89209L15.3149 8.3961L20.2748 13.3446L19.2668 14.3526L14.8109 9.89667L10.355 14.3526L9.3584 13.3446Z" fill="#585858"></path>
                                                                        <path d="M19.6905 19.9999H14.8108H14.1006V19.3011V14.4214H15.521V18.5909H19.6905V19.9999Z" fill="#585858"></path>
                                                                        <path d="M-0.275391 0.297852H6.90674V1.70679H-0.275391V0.297852Z" fill="#585858"></path>
                                                                        <path d="M-0.275391 9.43848H6.90674V10.8589H-0.275391V9.43848Z" fill="#585858"></path>
                                                                        <path d="M-0.275391 18.5908H6.90674V19.9998H-0.275391V18.5908Z" fill="#585858"></path>
                                                                        <path d="M-0.275391 15.5439H3.34431V16.9529H-0.275391V15.5439Z" fill="#585858"></path>
                                                                        <path d="M-0.275391 12.4858H3.34431V13.9062H-0.275391V12.4858Z" fill="#585858"></path>
                                                                        <path d="M-0.275391 6.3916H3.34431V7.81199H-0.275391V6.3916Z" fill="#585858"></path>
                                                                        <path d="M-0.275391 3.34473H3.34431V4.75366H-0.275391V3.34473Z" fill="#585858"></path>
                                                                    </g>
                                                                    <defs>
                                                                        <clipPath id="clip0_16497_8207">
                                                                            <rect width="20" height="20" fill="white"></rect>
                                                                        </clipPath>
                                                                    </defs>
                                                                </svg>
                                                                <span>{{ $product->height }} см</span>
                                                            </div>
                                                        @endif

                                                      {{--  @if(\App\Models\Product::hasPublicValue($product->harvest))
                                                            <div class="cart-product-property">
                                                                <span>Урожай: <strong>{{ $product->harvest }}</strong></span>
                                                            </div>
                                                        @endif--}}

                                                      {{--  @if(\App\Models\Product::hasPublicValue($product->genetics))
                                                            <div class="cart-product-property">
                                                                <span>Генетика: <strong>{{ $product->genetics }}</strong></span>
                                                            </div>
                                                        @endif--}}

                                                       {{-- @if(\App\Models\Product::hasPublicValue($product->advantages))
                                                            <div class="cart-product-property cart-product-property--wide">
                                                                <span>Преимущества: {{ $product->advantages }}</span>
                                                            </div>
                                                        @endif--}}

                                                        <div class="cart-product-quantity">

                                                            <button
                                                                type="button"
                                                                class="quantity-minus"
                                                                wire:click="decrement({{ $variant->id }})"
                                                            >
                                                                −
                                                            </button>

                                                            <input
                                                                type="text"
                                                                value="{{ $item['quantity'] }}"
                                                                class="quantity-value"
                                                                readonly
                                                            >

                                                            <button
                                                                type="button"
                                                                class="quantity-plus"
                                                                wire:click="increment({{ $variant->id }})"
                                                            >
                                                                +
                                                            </button>

                                                        </div>

                                                    </div>

                                                    <div class="cart-product-price desktop">

                                                        @if($variant->old_price > $variant->price)
                                                            <del>
                                                                {{ number_format($variant->old_price, 0, ',', ' ') }} ₽
                                                            </del>
                                                        @endif

                                                        <strong>
                                                            {{ number_format($variant->price * $item['quantity'], 0, ',', ' ') }} ₽
                                                        </strong>

                                                    </div>

                                                </div>



                                            </div>
                                        </div>



                                        <div class="cart-product-bottom">

                                            <div class="cart-product-block-top">
                                                @if(\App\Models\Product::hasPublicValue($product->thc))
                                                    <div class="cart-product-property">
                                                        <img class="cart-product-property-icon" src="/images/icon-percent.svg" alt="">
                                                        <span>{{ $product->thc }}%</span>
                                                    </div>
                                                @endif

                                                @if(\App\Models\Product::hasPublicValue($product->seed_type))
                                                    <div class="cart-product-property">
                                                        <span>Тип семян: <strong>{{ $product->seed_type }}</strong></span>
                                                    </div>
                                                @endif

                                                @if(\App\Models\Product::hasPublicValue($product->height))
                                                    <div class="cart-product-property">
                                                        <img class="cart-product-property-icon" src="/images/icon-size.svg" alt="">
                                                        <span>{{ $product->height }} см</span>
                                                    </div>
                                                @endif

                                                @if(\App\Models\Product::hasPublicValue($product->harvest))
                                                    <div class="cart-product-property">
                                                        <span>Урожай: <strong>{{ $product->harvest }}</strong></span>
                                                    </div>
                                                @endif

                                                @if(\App\Models\Product::hasPublicValue($product->genetics))
                                                    <div class="cart-product-property">
                                                        <span>Генетика: <strong>{{ $product->genetics }}</strong></span>
                                                    </div>
                                                @endif

                                                @if(\App\Models\Product::hasPublicValue($product->advantages))
                                                    <div class="cart-product-property cart-product-property--wide">
                                                        <span>Преимущества: {{ $product->advantages }}</span>
                                                    </div>
                                                @endif
                                            </div>

                                            <div class="cart-product-block-bottom">
                                                <div class="cart-product-quantity">
                                                    <button
                                                        type="button"
                                                        class="quantity-minus"
                                                        wire:click="decrement({{ $variant->id }})"
                                                    >−</button>
                                                    <input
                                                        type="text"
                                                        value="{{ $item['quantity'] }}"
                                                        class="quantity-value"
                                                        readonly
                                                    >
                                                    <button
                                                        type="button"
                                                        class="quantity-plus"
                                                        wire:click="increment({{ $variant->id }})"
                                                    >+</button>
                                                </div>

                                                <div class="cart-product-price">
                                                    @if($variant->old_price > $variant->price)
                                                        <del>
                                                            {{ number_format($variant->old_price, 0, ',', ' ') }} ₽
                                                        </del>
                                                    @endif
                                                    <strong>
                                                        {{ number_format($variant->price * $item['quantity'], 0, ',', ' ') }} ₽
                                                    </strong>
                                                </div>
                                            </div>

                                        </div>


                                    </article>

                                @endif

                            @empty

                                <p class="cart-empty">
                                    Ваша корзина пуста
                                </p>

                            @endforelse






                        </div>


                        <div class="cart-bottom-info">
                            <p>За каждые 1 500 руб вы можете выбрать 1 семку в подарок либо получить промокод 4% <br>
                                на будущие покупки </p>


                            <div class="cart-bottom-info-block">
                                <a href="#" class="cart-action-button cart-action-button--image" id="test">

                                    <span>Выбрать семку</span>
                                </a>

                                @php
                                    $selectedBonuses = session('bonuses', []);
                                    $hasSelectedBonuses = is_array($selectedBonuses) && count($selectedBonuses) > 0;
                                @endphp

                                @if ($hasSelectedBonuses)
                                    <div class="cart-action-button cart-action-button--promo is-disabled">
                                        <span>Получить промокод</span>
                                    </div>
                                @else
                                    <a href="#" class="cart-action-button cart-action-button--promo">
                                        <span>Получить промокод</span>
                                    </a>
                                @endif
                            </div>


                            <div class="promo-popup" id="promoPopup">
                                <div class="promo-popup__overlay"></div>

                                <div class="promo-popup__content">
                                    <button
                                        type="button"
                                        class="promo-popup__close"
                                        aria-label="Закрыть"
                                    >
                                        &times;
                                    </button>

                                    <div class="promo-popup__title">
                                        Промокод на будущие покупки
                                    </div>

                                    <div class="promo-popup__amount-label">
                                        Сумма по промокоду
                                    </div>

                                    <div class="promo-popup__amount" id="promoAmount">0 ₽</div>

                                    <div class="promo-popup__conditions">
                                        <div class="promo-popup__conditions-title">
                                            Условия использования:
                                        </div>

                                        <ul>
                                            <li>Промокод действует на будущие покупки.</li>
                                            <li>Промокод можно использовать однократно.</li>
                                            <li>Срок действия — до 31.12.2026.</li>
                                        </ul>
                                    </div>

                                    <div class="promo-popup__actions">
                                        <button
                                            type="button"
                                            class="promo-popup__get"
                                        >
                                            Получить промокод
                                        </button>

                                        <button
                                            type="button"
                                            class="promo-popup__back"
                                        >
                                            Вернуться к бонусам
                                        </button>
                                    </div>
                                </div>
                            </div>

                        </div>

                    </div>


                    <!-- Правая часть -->
                    <aside class="cart-order">

                        <h2>Ваш заказ</h2>

                        <div class="cart-order-products">

                            <div class="cart-order-row">
                                <span>Товары ( {{ $cartCount }})</span>
                                <strong id="cartOrderSubtotal">
                                    {{ number_format($cartTotal, 0, ',', ' ') }} ₽
                                </strong>
                            </div>

                        </div>

                        <div class="cart-order-line"></div>

                        <p class="cart-order-delivery">
                            Бесплатная доставка при заказе от 6000 рублей
                        </p>

                        <a href="#" class="cart-continue">
                            Продолжить покупки
                        </a>




                        <div class="cart-order-total">
                            <strong>Итого</strong>
                            <strong id="cartOrderTotal">
                                {{ number_format($cartTotal, 0, ',', ' ') }} ₽
                            </strong>
                        </div>


                        <a
                            href="{{ route('checkout.index') }}"
                            class="cart-checkout-button"
                        >
                            Перейти к оформлению
                        </a>

                        <div class="cart-payment">
                            <span>Способ оплаты</span>

                            <div class="cart-payment-icons">


                                <svg width="56" height="32" viewBox="0 0 56 32" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <rect x="0.5" y="0.5" width="55" height="31" rx="5.5" fill="white"/>
                                    <rect x="0.5" y="0.5" width="55" height="31" rx="5.5" stroke="#EDEDED"/>
                                    <circle cx="22" cy="16" r="9" fill="#E80B26"/>
                                    <circle cx="34" cy="16" r="9" fill="#F59D31"/>
                                    <path d="M28 22.7085C29.8413 21.0605 31 18.6658 31 16.0002C31 13.3347 29.8413 10.9399 28 9.29199C26.1587 10.9399 25 13.3347 25 16.0002C25 18.6658 26.1587 21.0605 28 22.7085Z" fill="#FC6020"/>
                                </svg>


                                <svg width="56" height="32" viewBox="0 0 56 32" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <rect x="0.5" y="0.5" width="55" height="31" rx="5.5" fill="white"/>
                                    <rect x="0.5" y="0.5" width="55" height="31" rx="5.5" stroke="#EDEDED"/>
                                    <path d="M28.6035 14.0641C28.5835 15.5597 30.0126 16.3944 31.0892 16.8907C32.1954 17.3999 32.5669 17.7263 32.5627 18.1816C32.5543 18.8785 31.6803 19.1861 30.8623 19.198C29.4353 19.219 28.6057 18.8336 27.946 18.5421L27.432 20.8175C28.0937 21.1061 29.3192 21.3577 30.59 21.3687C33.5728 21.3687 35.5244 19.9758 35.535 17.8162C35.5466 15.0755 31.5273 14.9237 31.5547 13.6986C31.5642 13.3272 31.9389 12.9308 32.7601 12.83C33.1664 12.7791 34.2884 12.7401 35.5603 13.2943L36.0595 11.0927C35.3756 10.8571 34.4964 10.6314 33.4018 10.6314C30.5942 10.6314 28.6194 12.0432 28.6035 14.0641ZM40.8568 10.8211C40.3121 10.8211 39.853 11.1217 39.6482 11.583L35.3872 21.2069H38.3679L38.9611 19.6563H42.6036L42.9477 21.2069H45.5748L43.2823 10.8211H40.8568ZM41.2737 13.6268L42.1339 17.5267H39.778L41.2737 13.6268ZM24.9895 10.8211L22.64 21.2069H25.4803L27.8288 10.8211H24.9895ZM20.7876 10.8211L17.8312 17.8901L16.6353 11.8795C16.4949 11.2085 15.9408 10.8211 15.3255 10.8211H10.4924L10.4248 11.1227C11.417 11.3264 12.5442 11.6548 13.2271 12.0063C13.6451 12.221 13.7644 12.4087 13.9016 12.9189L16.1667 21.2069H19.1685L23.7704 10.8211H20.7876Z" fill="url(#paint0_linear_14297_8662)"/>
                                    <defs>
                                        <linearGradient id="paint0_linear_14297_8662" x1="26.5847" y1="21.5841" x2="26.8787" y2="10.5559" gradientUnits="userSpaceOnUse">
                                            <stop stop-color="#222357"/>
                                            <stop offset="1" stop-color="#254AA5"/>
                                        </linearGradient>
                                    </defs>
                                </svg>



                                <svg width="56" height="32" viewBox="0 0 56 32" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <rect x="0.5" y="0.5" width="55" height="31" rx="5.5" fill="white"/>
                                    <rect x="0.5" y="0.5" width="55" height="31" rx="5.5" stroke="#EDEDED"/>
                                    <path d="M37.7009 18.4183C36.3647 23.7783 30.9343 27.0365 25.5819 25.7004C20.2217 24.3643 16.9634 18.934 18.2996 13.5817C19.6357 8.22169 25.0584 4.96347 30.4186 6.29958C35.7709 7.62787 39.037 13.0582 37.7009 18.4183Z" fill="url(#paint0_linear_14297_8664)"/>
                                    <path d="M32.7612 14.7539C32.9565 13.4258 31.9487 12.707 30.5581 12.2305L31.0112 10.4258L29.9175 10.1523L29.48 11.9102C29.1909 11.8398 28.894 11.7695 28.5972 11.707L29.0347 9.94141L27.9409 9.66797L27.4956 11.4648C27.2534 11.4102 27.019 11.3555 26.7925 11.3008V11.293L25.2769 10.918L24.9878 12.0898C24.9878 12.0898 25.8003 12.2773 25.7847 12.2852C26.23 12.3945 26.3081 12.6914 26.2925 12.9258L25.7769 14.9805C25.8081 14.9883 25.8472 14.9961 25.894 15.0195C25.855 15.0117 25.8159 15.0039 25.7769 14.9883L25.0581 17.8633C25.0034 17.9961 24.8628 18.1992 24.5581 18.1211C24.5659 18.1367 23.7612 17.9258 23.7612 17.9258L23.2144 19.1836L24.644 19.543C24.9097 19.6133 25.1675 19.6758 25.4253 19.7461L24.9722 21.5664L26.0659 21.8398L26.519 20.0352C26.8159 20.1133 27.1128 20.1914 27.394 20.2617L26.9487 22.0586L28.0425 22.332L28.4956 20.5117C30.3706 20.8633 31.7769 20.7227 32.3628 19.0273C32.8394 17.668 32.3394 16.8789 31.355 16.3633C32.0815 16.1992 32.6206 15.7227 32.7612 14.7539ZM30.2534 18.2695C29.9175 19.6289 27.6206 18.8945 26.8784 18.707L27.48 16.293C28.2222 16.4805 30.6128 16.8477 30.2534 18.2695ZM30.5972 14.7305C30.2847 15.9727 28.3784 15.3398 27.7612 15.1836L28.3081 12.9961C28.9253 13.1523 30.9175 13.4414 30.5972 14.7305Z" fill="white"/>
                                    <defs>
                                        <linearGradient id="paint0_linear_14297_8664" x1="27.9947" y1="5.99529" x2="27.9947" y2="25.998" gradientUnits="userSpaceOnUse">
                                            <stop stop-color="#F9AA4B"/>
                                            <stop offset="1" stop-color="#F7931A"/>
                                        </linearGradient>
                                    </defs>
                                </svg>



                                <svg width="56" height="32" viewBox="0 0 56 32" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <rect x="0.5" y="0.5" width="55" height="31" rx="5.5" fill="white"/>
                                    <rect x="0.5" y="0.5" width="55" height="31" rx="5.5" stroke="#EDEDED"/>
                                    <mask id="mask0_14297_8668" style="mask-type:luminance" maskUnits="userSpaceOnUse" x="18" y="6" width="20" height="20">
                                        <path d="M18 6H37.9997V26H18V6Z" fill="white"/>
                                    </mask>
                                    <g mask="url(#mask0_14297_8668)">
                                        <path d="M19.9507 6.34082H36.0491C36.2606 6.34081 36.4699 6.38243 36.6653 6.46333C36.8606 6.54423 37.0381 6.6628 37.1876 6.8123C37.3371 6.96179 37.4557 7.13926 37.5367 7.33459C37.6176 7.52992 37.6592 7.73927 37.6592 7.9507V24.0495C37.6592 24.2609 37.6176 24.4702 37.5367 24.6656C37.4557 24.8609 37.3371 25.0383 37.1876 25.1878C37.0381 25.3373 36.8607 25.4559 36.6653 25.5367C36.47 25.6176 36.2607 25.6593 36.0493 25.6592H19.9505C19.5236 25.6592 19.1142 25.4897 18.8123 25.1878C18.5105 24.886 18.3409 24.4766 18.3408 24.0497V7.95058C18.3409 7.52364 18.5105 7.11419 18.8124 6.8123C19.1143 6.51042 19.5238 6.34082 19.9507 6.34082Z" fill="#FDB913"/>
                                        <path d="M36.0493 6.34073C36.4762 6.34085 36.8856 6.51052 37.1875 6.81244C37.4893 7.11436 37.6589 7.52379 37.6589 7.95072V24.0494C37.6589 24.4763 37.4893 24.8857 37.1875 25.1876C36.8856 25.4895 36.4762 25.6592 36.0493 25.6593H19.9506C19.7392 25.6593 19.5298 25.6177 19.3345 25.5368C19.1391 25.4559 18.9616 25.3373 18.8121 25.1878C18.6626 25.0383 18.5441 24.8609 18.4632 24.6655C18.3823 24.4702 18.3407 24.2608 18.3407 24.0494V7.95072C18.3407 7.73929 18.3823 7.52992 18.4632 7.33458C18.5441 7.13923 18.6626 6.96173 18.8121 6.81222C18.9616 6.66271 19.1391 6.54412 19.3345 6.46322C19.5298 6.38232 19.7392 6.3407 19.9506 6.34073H36.0493ZM36.0493 6H19.9506C19.4334 6.00055 18.9376 6.20625 18.5719 6.57196C18.2062 6.93768 18.0005 7.43354 18 7.95072V24.0494C18.0006 24.5665 18.2063 25.0624 18.572 25.428C18.9376 25.7937 19.4335 25.9994 19.9506 26H36.0493C36.5664 25.9994 37.0622 25.7937 37.4278 25.428C37.7935 25.0623 37.9991 24.5665 37.9997 24.0494V7.95072C37.9992 7.43357 37.7935 6.93773 37.4279 6.57201C37.0622 6.2063 36.5664 6.00058 36.0493 6Z" fill="white"/>
                                        <path d="M29.1271 16.2084L29.1255 12.7496L30.0283 12.5354V12.9889C30.0283 12.9889 30.2622 12.3926 30.8049 12.2542C30.886 12.2281 30.9722 12.2223 31.056 12.2373V13.1198C30.8935 13.122 30.7329 13.1554 30.583 13.2183C30.2494 13.35 30.0815 13.6375 30.0815 14.0764L30.082 15.9862L29.1271 16.2084ZM24.3678 17.3332C24.3678 17.3332 24.2209 17.1131 24.2209 16.3348V14.6128L23.7565 14.7233V14.0137L24.2221 13.9038V13.1303L25.1821 12.9036V13.677L25.8603 13.5159V14.2245L25.1821 14.3855C25.1821 14.3855 25.1809 15.7965 25.1821 16.1391C25.1821 16.9366 25.3937 17.0897 25.3937 17.0897L24.3678 17.3332ZM25.9607 15.2755C25.9607 14.6606 26.0483 14.212 26.2363 13.8677C26.46 13.4592 26.8267 13.1929 27.361 13.0713C28.4142 12.8318 28.7944 13.4552 28.7796 14.2911C28.774 14.59 28.7754 14.7357 28.7754 14.7357L26.9199 15.1718V15.2016C26.9199 15.7858 27.0424 16.0629 27.4125 15.9843C27.7322 15.9169 27.8211 15.7167 27.8464 15.469C27.8505 15.4291 27.8525 15.3275 27.8525 15.3275L28.7217 15.1192C28.7217 15.1192 28.7237 15.1904 28.7225 15.2702C28.7149 15.6021 28.6184 16.4254 27.4103 16.7111C26.2659 16.9827 25.9608 16.2838 25.9608 15.2754M27.3996 13.7156C27.0922 13.7853 26.9309 14.0869 26.9239 14.5866L27.8573 14.3643C27.8589 14.3417 27.8591 14.2919 27.8589 14.2139C27.8573 13.8366 27.7407 13.6375 27.3996 13.7156ZM34.3054 13.2528C34.2694 12.1994 34.5426 11.3634 35.7179 11.0972C36.4669 10.927 36.7514 11.1218 36.8955 11.3102C37.034 11.4899 37.0875 11.7322 37.0875 12.0717L37.0883 12.134L36.1688 12.3525L36.1681 12.2246C36.1688 11.822 36.0569 11.6689 35.7645 11.7421C35.4167 11.8295 35.2763 12.1595 35.2763 12.8157C35.2763 13.0487 35.2774 13.0905 35.2774 13.1219C35.2774 13.7888 35.3684 14.094 35.7692 14.0102C36.1169 13.9383 36.1644 13.633 36.17 13.3654C36.1707 13.3234 36.1725 13.1889 36.1725 13.1889L37.0906 12.972C37.0906 12.972 37.0915 13.0398 37.0915 13.1152C37.0892 13.9897 36.6283 14.5408 35.7648 14.7418C34.5752 15.0206 34.3422 14.3332 34.3053 13.2528M31.1268 14.7276C31.1268 13.9264 31.5962 13.673 32.3027 13.3807C32.938 13.1179 32.9518 12.9874 32.9544 12.759C32.9579 12.5668 32.8688 12.4023 32.5525 12.483C32.4471 12.5043 32.3519 12.5605 32.2824 12.6427C32.2129 12.7248 32.1732 12.828 32.1697 12.9355C32.1645 12.9946 32.1625 13.0538 32.1637 13.1131L31.2729 13.3234C31.2669 13.1459 31.2877 12.9685 31.3344 12.7971C31.4767 12.318 31.8994 11.9956 32.6288 11.8268C33.5765 11.6084 33.8924 12.0243 33.8935 12.6712V14.2032C33.8935 14.9441 34.0311 15.0527 34.0311 15.0527L33.1566 15.2596C33.1084 15.1585 33.0692 15.0534 33.0395 14.9455C33.0395 14.9455 32.8478 15.4279 32.1876 15.5831C31.4941 15.7466 31.1268 15.3168 31.1268 14.7276ZM32.9483 13.6335C32.8009 13.7369 32.6453 13.828 32.4831 13.906C32.1916 14.0484 32.0599 14.2241 32.0599 14.4947C32.0599 14.729 32.205 14.8829 32.4689 14.8177C32.7519 14.7464 32.9483 14.4823 32.9483 14.1154V13.6335ZM19.3484 19.7578C19.2486 19.7577 19.1506 19.7306 19.0649 19.6795C18.9792 19.6284 18.9088 19.5552 18.8612 19.4675C18.8136 19.3797 18.7905 19.2808 18.7944 19.1811C18.7983 19.0813 18.829 18.9845 18.8832 18.9007L18.8894 18.8927L18.8998 18.8899L20.2056 18.5817V19.5734L20.1853 19.5781C19.9448 19.636 19.7037 19.692 19.4622 19.746C19.4248 19.7539 19.3866 19.7578 19.3484 19.7578ZM19.3484 21.0264C19.2014 21.0264 19.0605 20.9681 18.9566 20.8642C18.8526 20.7604 18.7941 20.6196 18.794 20.4726C18.7937 20.3656 18.8247 20.2608 18.8832 20.1711L18.8894 20.162L18.8998 20.1592L20.2056 19.8511V20.8427L20.1853 20.848C19.8891 20.9192 19.5351 21.0011 19.4622 21.0157C19.4247 21.0229 19.3866 21.0265 19.3484 21.0264ZM19.3484 22.2975C19.2014 22.2974 19.0604 22.2389 18.9565 22.135C18.8525 22.0311 18.7941 21.8901 18.794 21.7432C18.7936 21.6361 18.8246 21.5313 18.8832 21.4418L18.8894 21.4318L20.2056 21.1216V22.1131L20.1853 22.1185C19.8725 22.1938 19.5251 22.2723 19.4622 22.2861C19.4247 22.2936 19.3866 22.2974 19.3484 22.2975ZM20.2055 12.755V18.3035L19.1943 18.5427L19.1939 12.9941L20.2055 12.755ZM21.714 18.0705C21.7151 17.9879 21.6998 17.9058 21.6689 17.8291C21.638 17.7524 21.5922 17.6826 21.5342 17.6237C21.4761 17.5649 21.4069 17.5181 21.3306 17.4862C21.2544 17.4543 21.1725 17.4379 21.0898 17.4379C21.0071 17.4379 20.9253 17.4543 20.849 17.4862C20.7727 17.5181 20.7035 17.5649 20.6455 17.6237C20.5874 17.6826 20.5416 17.7524 20.5108 17.8291C20.4799 17.9058 20.4646 17.9879 20.4657 18.0705L20.4668 23.2566C20.4674 23.7045 20.6454 24.1338 20.962 24.4506C21.2785 24.7674 21.7077 24.9457 22.1556 24.9466C22.628 24.9466 23.9223 24.9443 23.9223 24.9443L23.9229 22.7808L23.9235 20.3682C23.9236 20.2337 23.8906 20.1012 23.8272 19.9826C23.7639 19.8639 23.6723 19.7627 23.5605 19.688L21.9859 18.6184L21.9855 21.0471C21.9855 21.0648 21.982 21.0822 21.9753 21.0985C21.9685 21.1148 21.9586 21.1296 21.9462 21.1421C21.9337 21.1545 21.9189 21.1644 21.9026 21.1712C21.8863 21.1779 21.8688 21.1814 21.8512 21.1814C21.8336 21.1814 21.8161 21.1779 21.7998 21.1712C21.7835 21.1644 21.7687 21.1545 21.7563 21.1421C21.7438 21.1296 21.7339 21.1148 21.7272 21.0985C21.7204 21.0822 21.7169 21.0648 21.7169 21.0471C21.7169 21.0211 21.714 18.3913 21.714 18.0705ZM22.5569 14.2013C22.3655 14.2458 22.186 14.3309 22.0306 14.4511C21.8752 14.5712 21.7476 14.7235 21.6565 14.8975V14.5075L20.7456 14.7231L20.7467 17.2134C20.9065 17.1502 21.0806 17.1325 21.2499 17.162C21.4191 17.1916 21.5768 17.2674 21.7057 17.3811V15.7732C21.7057 15.388 21.8973 15.0803 22.1712 15.0199C22.3772 14.9747 22.5492 15.0484 22.5492 15.4153L22.5499 17.7613L23.5093 17.5363V15.0546C23.5093 14.4529 23.2776 14.0323 22.5569 14.2013ZM36.4965 10.65C36.3792 10.6502 36.2645 10.6155 36.1668 10.5503C36.0692 10.4852 35.9931 10.3926 35.9481 10.2842C35.9032 10.1758 35.8914 10.0565 35.9142 9.94143C35.9371 9.82634 35.9936 9.7206 36.0766 9.63762C36.1595 9.55464 36.2652 9.49813 36.3803 9.47525C36.4954 9.45237 36.6147 9.46415 36.7231 9.50909C36.8315 9.55403 36.9241 9.63012 36.9893 9.72773C37.0544 9.82533 37.0891 9.94007 37.0891 10.0574C37.0889 10.2145 37.0264 10.3652 36.9154 10.4763C36.8043 10.5874 36.6537 10.6498 36.4965 10.65ZM36.4965 9.53869C36.394 9.53867 36.2937 9.56906 36.2084 9.62603C36.1231 9.683 36.0566 9.76398 36.0173 9.85873C35.9781 9.95349 35.9678 10.0578 35.9878 10.1584C36.0078 10.259 36.0571 10.3514 36.1296 10.4239C36.2021 10.4965 36.2945 10.5459 36.3951 10.5659C36.4957 10.586 36.6 10.5757 36.6948 10.5365C36.7896 10.4972 36.8706 10.4308 36.9276 10.3455C36.9846 10.2602 37.015 10.16 37.015 10.0574C37.0149 9.91992 36.9603 9.78808 36.8631 9.69084C36.7659 9.59359 36.634 9.53887 36.4965 9.53869Z" fill="#231F20"/>
                                        <path d="M36.2803 9.70408H36.5358C36.5608 9.7014 36.5861 9.70439 36.6097 9.71282C36.6334 9.72124 36.6549 9.7349 36.6725 9.75276C36.6902 9.77063 36.7036 9.79224 36.7117 9.816C36.7199 9.83976 36.7226 9.86505 36.7196 9.88999C36.7196 9.98398 36.6779 10.0562 36.5991 10.0684V10.0698C36.6708 10.0772 36.7086 10.1168 36.7122 10.2186C36.7136 10.2645 36.7143 10.3214 36.7165 10.3657C36.7165 10.3782 36.7197 10.3904 36.7257 10.4013C36.7317 10.4123 36.7404 10.4215 36.7509 10.4282H36.6202C36.6077 10.4091 36.601 10.3868 36.6007 10.364C36.5967 10.3207 36.5977 10.2798 36.5958 10.2273C36.5938 10.1483 36.5696 10.1137 36.4903 10.1137H36.3957V10.4281H36.2803V9.70408ZM36.4882 10.0266C36.5039 10.028 36.5197 10.0259 36.5345 10.0205C36.5493 10.0151 36.5627 10.0064 36.5738 9.99521C36.5848 9.98398 36.5933 9.97043 36.5985 9.95555C36.6036 9.94067 36.6055 9.92483 36.6038 9.90916C36.6038 9.83192 36.5705 9.7913 36.4943 9.7913H36.3957V10.0266H36.4882Z" fill="#231F20"/>
                                    </g>
                                </svg>


                            </div>
                        </div>

                    </aside>

                </div>

            </div>
        </section>
    </main>



    {{-- POPUP БОНУСОВ --}}
    <div class="gift-popup-overlay">

        <div class="gift-popup">

            <div class="gift-popup__content">

                <!-- HEADER -->

                <div class="gift-popup__header">

                    <h2 class="gift-popup__title">
                        Ваш заказ на сумму
                        {{ number_format($cartTotal, 0, ',', ' ') }} ₽
                    </h2>
                    <button
                        type="button"
                        class="gift-popup__close"
                        aria-label="Закрыть"
                    ></button>

                </div>


                <!-- DESCRIPTION -->

                <p class="gift-popup__subtitle">
                    Выбирая подарки, вам доступно на выбор
                </p>

                <p class="gift-popup__info">
                    Узнать подробности можно
                    <a href="#">на странице акции</a>
                </p>


                <!-- CATEGORIES -->

                <div class="gift-popup__categories">

                    @foreach($bonuses['groups'] ?? [] as $index => $group)

                        <button
                            type="button"
                            class="gift-popup__category {{ $index === 0 ? 'gift-popup__category--active' : '' }}"
                            data-brand-id="{{ $group['brand_id'] }}"
                        >
                            <span>{{ $group['brand_name'] }}</span>

                            <span class="gift-popup__category-count">
                                {{ $group['quantity'] }} шт.
                            </span>
                        </button>

                    @endforeach

                </div>


                <!-- PRODUCTS -->

                <div class="gift-popup__products">

                    @foreach($bonuses['groups']?? [] as $groupIndex => $group)

                        <div
                            class="gift-popup__product-group"
                            data-brand-id="{{ $group['brand_id'] }}"
                            data-quantity="{{ $group['quantity'] }}"
                            @if($groupIndex !== 0) style="display: none;" @endif
                        >

                            @foreach($group['products'] as $bonusProduct)

                                @php
                                    $product = \App\Models\Product::with('brand')
                                        ->find($bonusProduct['product_id']);
                                @endphp

                                @if($product)

                                    <article
                                        class="gift-product"
                                        data-bonus-product-id="{{ $bonusProduct['bonus_product_id'] }}"
                                        data-product-id="{{ $bonusProduct['product_id'] }}"
                                        data-stock="{{ $bonusProduct['stock'] }}"
                                    >

                                        <div class="gift-product__image">
                                            <img
                                                src="{{ $product->image
                                    ? asset('storage/' . $product->image)
                                    : asset('images/product-placeholder.jpg') }}"
                                                alt="{{ $product->name }}"
                                            >
                                        </div>

                                        <div class="gift-product__body">

                                            <h3 class="gift-product__title">
                                                {{ $product->name }}
                                            </h3>

                                            @if(\App\Models\Product::hasPublicValue($product->brand?->name))
                                            <div class="gift-product__name">
                                                {{ $product->brand->name }}
                                            </div>
                                            @endif

                                            @if(\App\Models\Product::hasPublicValue($product->thc) || \App\Models\Product::hasPublicValue($product->height) || \App\Models\Product::hasPublicValue($product->seed_type))
                                            <div class="gift-product__attributes">

                                                @if(\App\Models\Product::hasPublicValue($product->thc))
                                                    <div class="gift-product__attribute">

                                                        <img
                                                            class="gift-product__attribute-icon"
                                                            src="/images/icon-percent.svg"
                                                            alt=""
                                                        >

                                                        <span>
                                            {{ $product->thc }}
                                        </span>

                                                    </div>
                                                @endif

                                                @if(\App\Models\Product::hasPublicValue($product->height))
                                                    <div class="gift-product__attribute gift-product__attribute--wide">

                                                        <img
                                                            class="gift-product__attribute-icon"
                                                            src="/images/icon-size.svg"
                                                            alt=""
                                                        >

                                                        <span>
                                            {{ $product->height }}
                                        </span>

                                                    </div>
                                                @endif

                                                @if(\App\Models\Product::hasPublicValue($product->seed_type))
                                                    <div class="gift-product__attribute">
                                                        Тип семян: {{ $product->seed_type }}
                                                    </div>
                                                @endif

                                            </div>
                                            @endif

                                            <div class="gift-product__quantity">

                                                <button
                                                    type="button"
                                                    class="gift-product__quantity-minus"
                                                >
                                                    −
                                                </button>

                                                <input
                                                    type="number"
                                                    class="gift-product__quantity-input"
                                                    value="0"
                                                    min="0"
                                                    max="{{ min($bonusProduct['stock'], $group['quantity']) }}"
                                                    readonly
                                                >

                                                <button
                                                    type="button"
                                                    class="gift-product__quantity-plus"
                                                >
                                                    +
                                                </button>

                                            </div>

                                        </div>

                                    </article>

                                @endif

                            @endforeach

                        </div>

                    @endforeach

                </div>


                <!-- MORE -->

                <a href="#" class="gift-popup__more">
                    Посмотреть еще
                </a>


                <!-- SORTING -->

                <div class="gift-popup__sorting">

                    <button class="gift-popup__sort gift-popup__sort--active">
                        Собери рандомно
                    </button>

                    <button class="gift-popup__sort">
                        Собери по росту
                    </button>

                    <button class="gift-popup__sort">
                        Собери по ТГК
                    </button>

                    <button class="gift-popup__sort">
                        Собери по сроку
                    </button>

                    <button class="gift-popup__sort">
                        Покрученые бонусы
                    </button>

                    <button class="gift-popup__sort">
                        Побольше бонусов
                    </button>

                </div>


                <!-- YOU SELECTED -->

                <h3 class="gift-popup__selected-title">
                    Вы выбрали:
                </h3>

                <div class="gift-popup__selection-box">

                    <div
                        class="gift-popup__selection-items"
                        id="giftSelectedItems"
                    >
                    </div>

                </div>


                <!-- LEFT TO SELECT -->

                <h3 class="gift-popup__selected-title">
                    Вам осталось выбрать:
                </h3>

                <div class="gift-popup__selection-box">

                    <div
                        class="gift-popup__selection-items"
                        id="giftRemainingItems"
                    >
                    </div>

                </div>


                <!-- CHOSEN SEEDS -->

                <h3 class="gift-popup__seeds-title">
                    Выбранные семена
                </h3>

                <div
                    class="gift-popup__seeds"
                    id="giftSelectedSeeds"
                >
                </div>


                <!-- ACTIONS -->

                <div class="gift-popup__actions">

                    <button class="gift-popup__action gift-popup__action--active" id="giftReset">
                        Сбросить активные
                    </button>

                    <button class="gift-popup__action"  id="giftReturn">
                        Вернуть в корзину
                    </button>

                    <button class="gift-popup__action" id="giftConfirm">
                        Подтвердить
                    </button>

                </div>

            </div>

        </div>

    </div>



</div>

@script
<script>
    const initGiftPopup = () => {

        const openButton = document.getElementById('test');
        const popupOverlay = document.querySelector('.gift-popup-overlay');
        const popup = document.querySelector('.gift-popup');
        const closeButton = document.querySelector('.gift-popup__close');

        if (!openButton || !popupOverlay || !popup || !closeButton) {
            return;
        }


        /*
        |--------------------------------------------------------------------------
        | Контейнеры
        |--------------------------------------------------------------------------
        */

        const selectedItemsContainer = popupOverlay.querySelector(
            '#giftSelectedItems'
        );

        const remainingItemsContainer = popupOverlay.querySelector(
            '#giftRemainingItems'
        );

        const selectedSeedsContainer = popupOverlay.querySelector(
            '#giftSelectedSeeds'
        );

        const resetButton = popupOverlay.querySelector('#giftReset');
        const returnButton = popupOverlay.querySelector('#giftReturn');
        const confirmButton = popupOverlay.querySelector('#giftConfirm');




        /*
        |--------------------------------------------------------------------------
        | Открытие popup
        |--------------------------------------------------------------------------
        */

        openButton.onclick = function (event) {

            event.preventDefault();

            popupOverlay.classList.add('is-open');

            document.body.style.overflow = 'hidden';

            updateSelectionInfo();
        };


        /*
        |--------------------------------------------------------------------------
        | Закрытие popup
        |--------------------------------------------------------------------------
        */

        closeButton.onclick = function () {
            closePopup();
        };


        popupOverlay.onclick = function (event) {

            if (event.target === popupOverlay) {
                closePopup();
            }

        };


        function closePopup() {

            popupOverlay.classList.remove('is-open');

            document.body.style.overflow = '';

        }


        /*
        |--------------------------------------------------------------------------
        | Категории
        |--------------------------------------------------------------------------
        */

        const categoryButtons = popupOverlay.querySelectorAll(
            '.gift-popup__category'
        );

        const productGroups = popupOverlay.querySelectorAll(
            '.gift-popup__product-group'
        );


        categoryButtons.forEach(button => {

            button.onclick = function () {

                const brandId = this.dataset.brandId;


                // Активная категория

                categoryButtons.forEach(item => {

                    item.classList.remove(
                        'gift-popup__category--active'
                    );

                });

                this.classList.add(
                    'gift-popup__category--active'
                );


                // Показываем товары выбранной категории

                productGroups.forEach(group => {

                    if (group.dataset.brandId === brandId) {

                        group.style.display = '';

                    } else {

                        group.style.display = 'none';

                    }

                });


                updateSelectionInfo();

            };

        });


        /*
        |--------------------------------------------------------------------------
        | Получить выбранные товары
        |--------------------------------------------------------------------------
        */

        const getCurrentSelection = () => {

            const selection = [];


            productGroups.forEach(group => {

                const brandId = group.dataset.brandId;

                const categoryButton = popupOverlay.querySelector(
                    `.gift-popup__category[data-brand-id="${brandId}"]`
                );

                const brandName =
                    categoryButton
                        ?.querySelector('span')
                        ?.textContent
                        .trim() || '';


                const products = group.querySelectorAll(
                    '.gift-product'
                );


                products.forEach(product => {

                    const input = product.querySelector(
                        '.gift-product__quantity-input'
                    );

                    if (!input) {
                        return;
                    }


                    const quantity = parseInt(
                        input.value || 0,
                        10
                    );


                    if (quantity <= 0) {
                        return;
                    }


                    selection.push({

                        brandId: brandId,

                        brandName: brandName,

                        bonusProductId:
                        product.dataset.bonusProductId,

                        productId:
                        product.dataset.productId,

                        name:
                            product.querySelector(
                                '.gift-product__title'
                            )?.textContent
                                .trim() || '',

                        manufacturer:
                            product.querySelector(
                                '.gift-product__name'
                            )?.textContent
                                .trim() || '',

                        quantity: quantity

                    });

                });

            });


            return selection;

        };






        confirmButton?.addEventListener('click', async function () {

            const selection = getCurrentSelection();

            console.log('BONUSES:', selection);

            try {

                const response = await fetch('{{ route('cart.bonuses') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        bonuses: selection
                    })
                });

                const result = await response.json();

                console.log('BONUSES SAVED:', result);

                if (!response.ok || !result.success) {
                    console.error('Ошибка сохранения бонусов');
                    return;
                }

                // Сразу блокируем кнопку промокода
                const promoButton = document.querySelector('.cart-action-button--promo');

                if (promoButton) {
                    promoButton.classList.add('is-disabled');
                    promoButton.setAttribute('aria-disabled', 'true');
                    promoButton.removeAttribute('href');
                }

                closePopup();

            } catch (error) {

                console.error('Ошибка запроса бонусов:', error);

            }

        });

        /*
        |--------------------------------------------------------------------------
        | Получить выбранное количество в категории
        |--------------------------------------------------------------------------
        */

        const getGroupSelectedQuantity = (group) => {

            let total = 0;


            group.querySelectorAll(
                '.gift-product__quantity-input'
            ).forEach(input => {

                total += parseInt(
                    input.value || 0,
                    10
                );

            });


            return total;

        };


        /*
        |--------------------------------------------------------------------------
        | Обновление кнопок + / -
        |--------------------------------------------------------------------------
        */

        const updateGroupButtons = (group) => {

            const maxQuantity = parseInt(
                group.dataset.quantity || 0,
                10
            );

            const selectedQuantity =
                getGroupSelectedQuantity(group);


            const products = group.querySelectorAll(
                '.gift-product'
            );


            products.forEach(product => {

                const minusButton =
                    product.querySelector(
                        '.gift-product__quantity-minus'
                    );

                const plusButton =
                    product.querySelector(
                        '.gift-product__quantity-plus'
                    );

                const input =
                    product.querySelector(
                        '.gift-product__quantity-input'
                    );


                if (!minusButton || !plusButton || !input) {
                    return;
                }


                const currentQuantity = parseInt(
                    input.value || 0,
                    10
                );


                const stock = parseInt(
                    product.dataset.stock || 0,
                    10
                );


                /*
                |--------------------------------------------------------------------------
                | Минус
                |--------------------------------------------------------------------------
                */

                minusButton.disabled =
                    currentQuantity <= 0;


                /*
                |--------------------------------------------------------------------------
                | Плюс
                |--------------------------------------------------------------------------
                */

                plusButton.disabled =
                    currentQuantity >= stock ||
                    selectedQuantity >= maxQuantity;

            });

        };


        /*
        |--------------------------------------------------------------------------
        | Обновление всех кнопок
        |--------------------------------------------------------------------------
        */

        const updateAllButtons = () => {

            productGroups.forEach(group => {

                updateGroupButtons(group);

            });

        };


        /*
        |--------------------------------------------------------------------------
        | Обновление нижних блоков
        |--------------------------------------------------------------------------
        */

        function updateSelectionInfo() {

            if (
                !selectedItemsContainer ||
                !remainingItemsContainer ||
                !selectedSeedsContainer
            ) {
                return;
            }


            const selection =
                getCurrentSelection();


            /*
            |--------------------------------------------------------------------------
            | ВЫ ВЫБРАЛИ
            |--------------------------------------------------------------------------
            */

            selectedItemsContainer.innerHTML = '';


            const selectedByBrand = {};


            selection.forEach(item => {

                if (!selectedByBrand[item.brandId]) {

                    selectedByBrand[item.brandId] = {

                        brandName: item.brandName,

                        quantity: 0

                    };

                }


                selectedByBrand[item.brandId].quantity +=
                    item.quantity;

            });


            Object.values(selectedByBrand).forEach(item => {

                const element =
                    document.createElement('div');

                element.className =
                    'gift-popup__selection-item';

                element.innerHTML = `

                    <span class="gift-popup__selection-item-name">
                        ${item.brandName}
                    </span>

                    <span class="gift-popup__selection-item-count">
                        ${item.quantity} шт.
                    </span>

                `;

                selectedItemsContainer.appendChild(
                    element
                );

            });


            if (selection.length === 0) {

                selectedItemsContainer.innerHTML = `

                    <div class="gift-popup__selection-item">

                        <span class="gift-popup__selection-item-name">
                            Пока ничего не выбрано
                        </span>

                        <span class="gift-popup__selection-item-count">
                            0 шт.
                        </span>

                    </div>

                `;

            }


            /*
            |--------------------------------------------------------------------------
            | ВАМ ОСТАЛОСЬ ВЫБРАТЬ
            |--------------------------------------------------------------------------
            */

            remainingItemsContainer.innerHTML = '';


            productGroups.forEach(group => {

                const maxQuantity = parseInt(
                    group.dataset.quantity || 0,
                    10
                );


                const selectedQuantity =
                    getGroupSelectedQuantity(group);


                const remaining =
                    Math.max(
                        maxQuantity - selectedQuantity,
                        0
                    );


                if (remaining <= 0) {
                    return;
                }


                const categoryButton =
                    popupOverlay.querySelector(
                        `.gift-popup__category[data-brand-id="${group.dataset.brandId}"]`
                    );


                const brandName =
                    categoryButton
                        ?.querySelector('span')
                        ?.textContent
                        .trim() || 'Категория';


                const element =
                    document.createElement('div');


                element.className =
                    'gift-popup__selection-item';


                element.innerHTML = `

                    <span class="gift-popup__selection-item-name">
                        ${brandName}
                    </span>

                    <span class="gift-popup__selection-item-count">
                        ${remaining} шт.
                    </span>

                `;


                remainingItemsContainer.appendChild(
                    element
                );

            });


            if (!remainingItemsContainer.children.length) {

                remainingItemsContainer.innerHTML = `

                    <div class="gift-popup__selection-item">

                        <span class="gift-popup__selection-item-name">
                            Всё выбрано
                        </span>

                        <span class="gift-popup__selection-item-count">
                            0 шт.
                        </span>

                    </div>

                `;

            }


            /*
            |--------------------------------------------------------------------------
            | ВЫБРАННЫЕ СЕМЕНА
            |--------------------------------------------------------------------------
            */

            selectedSeedsContainer.innerHTML = '';


            selection.forEach(item => {

                const element =
                    document.createElement('div');


                element.className =
                    'gift-popup__seed';


                element.innerHTML = `

                    <div class="gift-popup__seed-title">
                        ${item.name}  ${item.manufacturer}
                    </div>

                    <!--<div class="gift-popup__seed-name">

                    </div>-->

                    <div class="gift-popup__seed-count">
                        ${item.quantity} шт.
                    </div>

                `;


                selectedSeedsContainer.appendChild(
                    element
                );

            });


            if (selection.length === 0) {

                selectedSeedsContainer.innerHTML = `

                    <div class="gift-popup__seed">

                        <div class="gift-popup__seed-title">
                            Выберите бонусные семена
                        </div>

                        <div class="gift-popup__seed-name">
                            Пока ничего не выбрано
                        </div>

                        <div class="gift-popup__seed-count">
                            0 шт.
                        </div>

                    </div>

                `;

            }

        }


        resetButton?.addEventListener('click', function () {

            productGroups.forEach(group => {

                group.querySelectorAll(
                    '.gift-product__quantity-input'
                ).forEach(input => {
                    input.value = 0;
                });

            });

            updateAllButtons();
            updateSelectionInfo();

        });


        /*
        |--------------------------------------------------------------------------
        | + / -
        |--------------------------------------------------------------------------
        */

        productGroups.forEach(group => {

            const products =
                group.querySelectorAll('.gift-product');


            products.forEach(product => {

                const minusButton =
                    product.querySelector(
                        '.gift-product__quantity-minus'
                    );

                const plusButton =
                    product.querySelector(
                        '.gift-product__quantity-plus'
                    );

                const input =
                    product.querySelector(
                        '.gift-product__quantity-input'
                    );


                if (
                    !minusButton ||
                    !plusButton ||
                    !input
                ) {
                    return;
                }


                /*
                |--------------------------------------------------------------------------
                | +
                |--------------------------------------------------------------------------
                */

                plusButton.onclick = function () {

                    const currentQuantity =
                        parseInt(
                            input.value || 0,
                            10
                        );


                    const selectedQuantity =
                        getGroupSelectedQuantity(group);


                    const maxQuantity =
                        parseInt(
                            group.dataset.quantity || 0,
                            10
                        );


                    const stock =
                        parseInt(
                            product.dataset.stock || 0,
                            10
                        );


                    if (
                        selectedQuantity >=
                        maxQuantity
                    ) {
                        return;
                    }


                    if (
                        currentQuantity >=
                        stock
                    ) {
                        return;
                    }


                    input.value =
                        currentQuantity + 1;


                    updateAllButtons();

                    updateSelectionInfo();

                };


                /*
                |--------------------------------------------------------------------------
                | -
                |--------------------------------------------------------------------------
                */

                minusButton.onclick = function () {

                    const currentQuantity =
                        parseInt(
                            input.value || 0,
                            10
                        );


                    if (currentQuantity <= 0) {
                        return;
                    }


                    input.value =
                        currentQuantity - 1;


                    updateAllButtons();

                    updateSelectionInfo();

                };

            });

        });


        /*
        |--------------------------------------------------------------------------
        | Первоначальное состояние
        |--------------------------------------------------------------------------
        */

        updateAllButtons();

        updateSelectionInfo();

    };


    /*
    |--------------------------------------------------------------------------
    | Первый запуск
    |--------------------------------------------------------------------------
    */

    initGiftPopup();


    /*
    |--------------------------------------------------------------------------
    | Повторная инициализация после Livewire
    |--------------------------------------------------------------------------
    */

    Livewire.hook('morph.updated', () => {

        initGiftPopup();

    });


    const promoButton = document.querySelector('.cart-action-button--promo');
    const promoPopup = document.getElementById('promoPopup');

    if (promoButton && promoPopup) {
        const promoClose = promoPopup.querySelector('.promo-popup__close');
        const promoOverlay = promoPopup.querySelector('.promo-popup__overlay');
        const promoBack = promoPopup.querySelector('.promo-popup__back');
        const promoAmount = promoPopup.querySelector('#promoAmount');
        const promoGet = promoPopup.querySelector('.promo-popup__get');

        const openPromoPopup = async (event) => {
            event.preventDefault();

            promoPopup.classList.add('is-open');
            document.body.classList.add('popup-open');

            promoAmount.textContent = 'Расчёт...';

            try {
                const response = await fetch('{{ route('cart.promo-amount') }}', {
                    headers: {
                        'Accept': 'application/json',
                    }
                });

                const result = await response.json();

                if (!response.ok || !result.success) {
                    throw new Error('Ошибка расчёта промокода');
                }

                promoAmount.textContent =
                    Number(result.amount).toLocaleString('ru-RU') + ' ₽';

            } catch (error) {
                console.error('Ошибка расчёта промокода:', error);
                promoAmount.textContent = 'Не удалось рассчитать';
            }
        };

        const closePromoPopup = () => {
            promoPopup.classList.remove('is-open');
            document.body.classList.remove('popup-open');
        };

        promoButton.addEventListener('click', openPromoPopup);
        promoClose?.addEventListener('click', closePromoPopup);
        promoOverlay?.addEventListener('click', closePromoPopup);
        promoBack?.addEventListener('click', closePromoPopup);

        promoGet?.addEventListener('click', async function () {

            // Если промокод уже получен — копируем его
            if (promoGet.dataset.code) {

                const code = promoGet.dataset.code;

                const textarea = document.createElement('textarea');

                textarea.value = code;
                textarea.style.position = 'fixed';
                textarea.style.left = '-9999px';
                textarea.style.top = '0';

                document.body.appendChild(textarea);

                textarea.focus();
                textarea.select();
                textarea.setSelectionRange(0, textarea.value.length);

                try {
                    document.execCommand('copy');

                    promoGet.textContent = 'Скопировано!';

                    setTimeout(() => {
                        promoGet.textContent = code;
                    }, 1500);

                } catch (error) {

                    console.error('Ошибка копирования:', error);

                }

                document.body.removeChild(textarea);

                return;
            }


            // Получаем промокод
            promoGet.disabled = true;
            promoGet.textContent = 'Создание промокода...';

            try {

                const response = await fetch('{{ route('cart.promo-code') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                    }
                });

                const result = await response.json();

                console.log('PROMO RESPONSE:', response.status, result);

                if (!response.ok || !result.success) {
                    throw new Error(
                        result.message || 'Ошибка создания промокода'
                    );
                }


                promoAmount.textContent =
                    Number(result.amount).toLocaleString('ru-RU') + ' ₽';


                // Запоминаем промокод
                promoGet.dataset.code = result.code;


                // Показываем промокод
                promoGet.textContent = result.code;


                // Кнопку оставляем активной,
                // чтобы по ней можно было кликнуть и скопировать
                promoGet.disabled = false;


                console.log('PROMO CODE:', result);

            } catch (error) {

                console.error('Ошибка создания промокода:', error);

                promoGet.disabled = false;

                promoGet.textContent = 'Получить промокод';

                alert(
                    error.message ||
                    'Не удалось получить промокод. Попробуйте ещё раз.'
                );
            }
        });
    }


    // ===============================
    // Выбор товаров в корзине
    // ===============================

    const cartSelectAll = document.getElementById('cartSelectAll');

    function getCartProducts() {
        return document.querySelectorAll('.cart-product-item');
    }

    function getCartChecks() {
        return document.querySelectorAll('.cart-product-check');
    }

    function updateCartTotals() {
        let total = 0;
        let count = 0;

        getCartProducts().forEach(product => {
            const checkbox = product.querySelector('.cart-product-check');

            if (!checkbox || !checkbox.checked) {
                return;
            }

            const price = Number(product.dataset.price) || 0;

            const quantityInput = product.querySelector(
                '.cart-product-quantity input'
            );

            const quantity = quantityInput
                ? Number(quantityInput.value) || 0
                : 0;

            total += price * quantity;
            count += quantity;
        });

        const subtotal = document.getElementById('cartOrderSubtotal');
        const orderTotal = document.getElementById('cartOrderTotal');

        if (subtotal) {
            subtotal.textContent =
                total.toLocaleString('ru-RU') + ' ₽';
        }

        if (orderTotal) {
            orderTotal.textContent =
                total.toLocaleString('ru-RU') + ' ₽';
        }

        // Обновляем количество товаров
        const orderRows = document.querySelectorAll('.cart-order-row span');

        orderRows.forEach(span => {
            if (span.textContent.includes('Товары')) {
                span.textContent = `Товары ( ${count})`;
            }
        });

        updateSelectAllState();
    }

    function updateSelectAllState() {
        if (!cartSelectAll) {
            return;
        }

        const checks = [...getCartChecks()];

        if (!checks.length) {
            cartSelectAll.checked = false;
            cartSelectAll.indeterminate = false;
            return;
        }

        const checkedCount = checks.filter(
            checkbox => checkbox.checked
        ).length;

        cartSelectAll.checked = checkedCount === checks.length;

        cartSelectAll.indeterminate =
            checkedCount > 0 &&
            checkedCount < checks.length;
    }


    // Выбрать всё
    cartSelectAll?.addEventListener('change', function () {
        getCartChecks().forEach(checkbox => {
            checkbox.checked = this.checked;
        });

       /* updateCartTotals();*/
        saveSelectedItems();
    });


    // Отдельный товар
    document.addEventListener('change', function (event) {
        if (!event.target.classList.contains('cart-product-check')) {
            return;
        }

       /* updateCartTotals();*/
        saveSelectedItems();
    });


    // Первый расчёт при загрузке
    /*updateCartTotals();*/


    function saveSelectedItems() {
        const selected = [];

        getCartProducts().forEach(product => {
            const checkbox = product.querySelector('.cart-product-check');

            if (checkbox?.checked) {
                selected.push(product.dataset.variantId);
            }
        });

        Livewire.dispatch('setSelectedItems', {
            variantIds: selected
        });
    }

</script>



@endscript
