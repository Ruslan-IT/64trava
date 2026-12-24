<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title')</title>
    @include('components.seo')
    @stack('schema')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Lexend:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="{{ asset('css/style-14.css') }}?v=45">




    @livewireStyles
</head>

<body>

@include('components.header')





<main>
    @yield('content')
</main>

@include('components.footer')

<button
    type="button"
    id="floatingCartButton"
    class="floating-cart-button"
    aria-label="Корзина"
    hidden
>
    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        <path d="M6 6H21L19 14H8L6 6Z" stroke="white" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
        <path d="M6 6L5 3H2" stroke="white" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
        <path d="M9 20C9.55228 20 10 19.5523 10 19C10 18.4477 9.55228 18 9 18C8.44772 18 8 18.4477 8 19C8 19.5523 8.44772 20 9 20Z" stroke="white" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
        <path d="M18 20C18.5523 20 19 19.5523 19 19C19 18.4477 18.5523 18 18 18C17.4477 18 17 18.4477 17 19C17 19.5523 17.4477 20 18 20Z" stroke="white" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
    </svg>
    <span class="floating-cart-button__count">0</span>
</button>


<script>
    document.addEventListener('DOMContentLoaded', function () {

        /*
        |--------------------------------------------------------------------------
        | Dropdown меню
        |--------------------------------------------------------------------------
        */

        const dropdownButtons = document.querySelectorAll(
            '.menu-dropdown-button'
        );

        dropdownButtons.forEach(function (button) {

            button.addEventListener('click', function (event) {

                event.preventDefault();
                event.stopPropagation();

                const dropdown = button.closest('.menu-dropdown');

                // Закрываем остальные меню
                document.querySelectorAll('.menu-dropdown').forEach(function (item) {

                    if (item !== dropdown) {
                        item.classList.remove('active');
                    }

                });

                // Переключаем текущее
                dropdown.classList.toggle('active');

            });

        });


        /*
        |--------------------------------------------------------------------------
        | Закрытие dropdown при клике вне меню
        |--------------------------------------------------------------------------
        */

        document.addEventListener('click', function (event) {

            if (!event.target.closest('.menu-dropdown')) {

                document.querySelectorAll('.menu-dropdown').forEach(function (item) {
                    item.classList.remove('active');
                });

            }

        });


        /*
        |--------------------------------------------------------------------------
        | Мобильный поиск
        |--------------------------------------------------------------------------
        */

        const mobileSearchButton = document.querySelector(
            '.mobile-search-button'
        );

        const mobileSearch = document.querySelector(
            '.mobile-search'
        );


        if (mobileSearchButton && mobileSearch) {

            mobileSearchButton.addEventListener('click', function () {

                mobileSearch.classList.toggle('active');

                if (mobileSearch.classList.contains('active')) {

                    const input = mobileSearch.querySelector('.search-input');

                    if (input) {
                        setTimeout(function () {
                            input.focus();
                        }, 100);
                    }

                }

            });

        }


        /*
        |--------------------------------------------------------------------------
        | Мобильный бургер
        |--------------------------------------------------------------------------
        */

        const burgerButton = document.querySelector(
            '.burger-button'
        );

        const mainMenu = document.querySelector(
            '.main-menu'
        );


        if (burgerButton && mainMenu) {

            burgerButton.addEventListener('click', function () {

                mainMenu.classList.toggle('active');

                const icon = burgerButton.querySelector('i');

                if (mainMenu.classList.contains('active')) {

                    icon.classList.remove('fa-bars');
                    icon.classList.add('fa-xmark');

                } else {

                    icon.classList.remove('fa-xmark');
                    icon.classList.add('fa-bars');

                }

            });

        }


        /*
        |--------------------------------------------------------------------------
        | При переходе с мобильного на desktop
        |--------------------------------------------------------------------------
        */

        window.addEventListener('resize', function () {

            if (window.innerWidth > 768) {

                mainMenu?.classList.remove('active');
                mobileSearch?.classList.remove('active');

                document.querySelectorAll('.menu-dropdown').forEach(function (item) {
                    item.classList.remove('active');
                });

                if (burgerButton) {

                    const icon = burgerButton.querySelector('i');

                    if (icon) {
                        icon.classList.remove('fa-xmark');
                        icon.classList.add('fa-bars');
                    }

                }

            }

        });




        const cartButton = document.getElementById('cartButton');
        const cartPopup = document.getElementById('cartPopup');
        const cartPopupClose = document.getElementById('cartPopupClose');
        const cartItems = document.getElementById('cartItems');
        const cartSubtotal = document.getElementById('cartSubtotal');
        const cartDiscount = document.getElementById('cartDiscount');
        const cartDelivery = document.getElementById('cartDelivery');
        const cartTotal = document.getElementById('cartTotal');

        const discount = 200;
        const delivery = 100;

        function formatPrice(value) {
            return `${value.toLocaleString('ru-RU')} ₽`;
        }


        function openCart() {

            cartPopup.classList.add('is-open');
            document.body.style.overflow = 'hidden';
        }

        function closeCart() {
            cartPopup.classList.remove('is-open');
            document.body.style.overflow = '';
        }

        cartButton.addEventListener('click', openCart);

        cartPopupClose.addEventListener('click', closeCart);

        cartPopup.addEventListener('click', event => {
            if (event.target === cartPopup) {
                closeCart();
            }
        });





    });

    document.addEventListener('click', function (event) {
        const search = document.querySelector('.search');
        const results = document.querySelector('.search-results');

        if (!search || !results) {
            return;
        }

        if (!search.contains(event.target)) {
            results.style.display = 'none';
        }
    });



</script>








<script>
    (function () {
        if (window.__floatingCartButton) {
            return;
        }

        window.__floatingCartButton = true;

        const readCartCount = () => {
            const countNode = document.querySelector('#cartButton .cart-count');
            const count = Number.parseInt((countNode && countNode.textContent) || '0', 10);

            return Number.isFinite(count) ? count : 0;
        };

        const syncFloatingCart = () => {
            const button = document.getElementById('floatingCartButton');

            if (!button) {
                return;
            }

            const count = readCartCount();
            const badge = button.querySelector('.floating-cart-button__count');

            if (badge && badge.textContent !== String(count)) {
                badge.textContent = String(count);
            }

            const shouldHide = count < 1;

            if (button.hidden !== shouldHide) {
                button.hidden = shouldHide;
            }

            const label = count > 0 ? 'Корзина, товаров: ' + count : 'Корзина';

            if (button.getAttribute('aria-label') !== label) {
                button.setAttribute('aria-label', label);
            }
        };

        const bindFloatingCart = () => {
            const button = document.getElementById('floatingCartButton');

            if (!button || button.dataset.bound === '1') {
                syncFloatingCart();
                return;
            }

            button.dataset.bound = '1';
            button.addEventListener('click', () => {
                const cartButton = document.getElementById('cartButton');

                if (cartButton) {
                    cartButton.click();
                }
            });

            const observer = new MutationObserver(syncFloatingCart);
            observer.observe(document.body, {
                childList: true,
                subtree: true,
                characterData: true,
            });

            syncFloatingCart();
        };

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', bindFloatingCart);
        } else {
            bindFloatingCart();
        }
    })();
</script>

@livewireScripts

<script>
    window.cartUrls = {
        update: @json(route('cart.update')),
        remove: @json(url('/cart/remove')),
    };
</script>
<script>
    (function () {
        if (window.__cartFlyAnimation) {
            return;
        }

        window.__cartFlyAnimation = true;

        const pendingAdds = new Map();
        const activeFlights = new Set();

        const prefersReducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        const findProductImage = (button) => {
            const card = button.closest('.product-card');

            if (card) {
                return card.querySelector('img.product-image');
            }

            return document.querySelector('img.product-gallery-image');
        };

        const captureProductImage = (button) => {
            const image = findProductImage(button);

            if (!image) {
                return null;
            }

            const rect = image.getBoundingClientRect();
            const src = image.currentSrc || image.getAttribute('src') || '';

            if (!src || rect.width < 2 || rect.height < 2) {
                return null;
            }

            return {
                image: image,
                src: src,
                left: rect.left,
                top: rect.top,
                width: rect.width,
                height: rect.height,
            };
        };

        const addedSuccessfully = (root) => {
            if (!root) {
                return false;
            }

            if (root.querySelector('a.add-to-cart')) {
                return true;
            }

            const packButton = root.querySelector('.product-add-to-cart');

            return !!(packButton && packButton.textContent.indexOf('Добавлено') !== -1);
        };

        const readCartCount = () => {
            const countNode = document.querySelector('#cartButton .cart-count');
            const count = Number.parseInt((countNode && countNode.textContent) || '0', 10);

            return Number.isFinite(count) ? count : 0;
        };

        const isVisibleTarget = (element) => {
            if (!element || element.hidden) {
                return false;
            }

            const style = window.getComputedStyle(element);

            if (style.display === 'none' || style.visibility === 'hidden') {
                return false;
            }

            const rect = element.getBoundingClientRect();

            return rect.width >= 2 && rect.height >= 2;
        };

        const waitForFlyTarget = (targetId) => new Promise((resolve) => {
            const startedAt = performance.now();

            const tick = () => {
                const element = document.getElementById(targetId);

                if (isVisibleTarget(element)) {
                    resolve(element);
                    return;
                }

                if (performance.now() - startedAt > 2000) {
                    resolve(null);
                    return;
                }

                requestAnimationFrame(tick);
            };

            tick();
        });

        const bumpCart = (cart) => {
            if (!cart || prefersReducedMotion()) {
                return;
            }

            cart.classList.remove('is-cart-bump');
            void cart.offsetWidth;
            cart.classList.add('is-cart-bump');

            const clearBump = () => {
                cart.classList.remove('is-cart-bump');
                cart.removeEventListener('animationend', clearBump);
            };

            cart.addEventListener('animationend', clearBump);
        };

        const easeInOut = (t) => (t < 0.5 ? 2 * t * t : 1 - Math.pow(-2 * t + 2, 2) / 2);

        const flyToCart = async (shot, countBefore) => {
            if (!shot || prefersReducedMotion()) {
                return;
            }

            const targetId = countBefore > 0 ? 'floatingCartButton' : 'cartButton';
            const cart = await waitForFlyTarget(targetId);

            if (!cart) {
                return;
            }

            let startLeft = shot.left;
            let startTop = shot.top;
            let startWidth = shot.width;
            let startHeight = shot.height;

            if (shot.image && shot.image.isConnected) {
                const liveRect = shot.image.getBoundingClientRect();

                if (liveRect.width >= 2 && liveRect.height >= 2) {
                    startLeft = liveRect.left;
                    startTop = liveRect.top;
                    startWidth = liveRect.width;
                    startHeight = liveRect.height;
                }
            }

            const flyer = document.createElement('img');
            flyer.className = 'cart-fly-image';
            flyer.src = shot.src;
            flyer.alt = '';
            flyer.setAttribute('aria-hidden', 'true');
            flyer.style.width = startWidth + 'px';
            flyer.style.height = startHeight + 'px';
            document.body.appendChild(flyer);

            const startedAt = performance.now();
            const duration = 850;
            const flight = { frame: 0, flyer: flyer };
            activeFlights.add(flight);

            const cleanup = () => {
                if (flight.frame) {
                    cancelAnimationFrame(flight.frame);
                    flight.frame = 0;
                }

                if (flyer.parentNode) {
                    flyer.parentNode.removeChild(flyer);
                }

                activeFlights.delete(flight);
            };

            const step = (now) => {
                const cartNow = document.getElementById(targetId);

                if (!isVisibleTarget(cartNow)) {
                    cleanup();
                    return;
                }

                const progress = Math.min(1, (now - startedAt) / duration);
                const eased = easeInOut(progress);
                const cartRect = cartNow.getBoundingClientRect();
                const endX = cartRect.left + cartRect.width / 2;
                const endY = cartRect.top + cartRect.height / 2;
                const startX = startLeft + startWidth / 2;
                const startY = startTop + startHeight / 2;
                const controlX = (startX + endX) / 2;
                const controlY = Math.min(startY, endY) - Math.max(80, Math.abs(endX - startX) * 0.18);
                const inverse = 1 - eased;
                const x = inverse * inverse * startX + 2 * inverse * eased * controlX + eased * eased * endX;
                const y = inverse * inverse * startY + 2 * inverse * eased * controlY + eased * eased * endY;
                const scale = 1 - eased * 0.94;
                const rotate = Math.sin(eased * Math.PI) * 8;
                const opacity = progress > 0.82 ? 1 - ((progress - 0.82) / 0.18) * 0.85 : 1;

                flyer.style.opacity = String(opacity);
                flyer.style.transform = 'translate(' + (x - startWidth / 2) + 'px, ' + (y - startHeight / 2) + 'px) scale(' + scale + ') rotate(' + rotate + 'deg)';

                if (progress < 1) {
                    flight.frame = requestAnimationFrame(step);
                    return;
                }

                cleanup();
                bumpCart(cartNow);
            };

            flight.frame = requestAnimationFrame(step);
        };

        const takePending = (componentId) => {
            const queue = pendingAdds.get(componentId);

            if (!queue || !queue.length) {
                return null;
            }

            const shot = queue.shift();

            if (!queue.length) {
                pendingAdds.delete(componentId);
            }

            return shot;
        };

        document.addEventListener('click', (event) => {
            const button = event.target.closest('button.add-to-cart, button.product-add-to-cart');

            if (!button || button.getAttribute('wire:click') !== 'addToCart') {
                return;
            }

            const root = button.closest('[wire\\:id]');

            if (!root) {
                return;
            }

            const componentId = root.getAttribute('wire:id');
            const queue = pendingAdds.get(componentId) || [];
            queue.push({
                shot: captureProductImage(button),
                countBefore: readCartCount(),
            });
            pendingAdds.set(componentId, queue);
        }, true);

        const bindCartFly = () => {
            Livewire.hook('commit', ({ component, commit, succeed, fail }) => {
                if (!component || component.name !== 'add-to-cart') {
                    return;
                }

                const calls = Array.isArray(commit && commit.calls) ? commit.calls : [];

                if (!calls.some((call) => call.method === 'addToCart')) {
                    return;
                }

                succeed(() => {
                    const pending = takePending(component.id);

                    if (!pending || !pending.shot || !addedSuccessfully(component.el)) {
                        return;
                    }

                    flyToCart(pending.shot, pending.countBefore);
                });

                fail(() => {
                    takePending(component.id);
                });
            });
        };

        if (window.Livewire) {
            bindCartFly();
        } else {
            document.addEventListener('livewire:init', bindCartFly, { once: true });
        }
    })();
</script>
{{--
<script src="{{ asset('js/cart.js') }}"></script>
<script src="{{ asset('js/cart-page.js') }}"></script>--}}
</body>

</html>
