<?php

namespace App\Http\Controllers;

use App\Exceptions\ExchangeRateException;
use App\Models\Category;
use App\Models\CheckoutPaymentMethod;
use App\Models\OrderPayment;
use App\Models\ProductVariant;
use App\Models\PromoCode;
use App\Services\BonusService;
use App\Services\CartService;
use App\Services\ExchangeRateService;
use App\Services\FlowPayClient;
use App\Services\FlowPaySettingsService;
use App\Services\ManualCryptoInvoiceService;
use App\Services\OrderCreatedMailService;
use App\Services\OrderExcelService;
use App\Services\PackageWeightCalculator;
use App\Services\PochtaTariffService;
use App\Services\TelegramService;
use App\Support\CheckoutSubmission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class CheckoutController extends Controller
{
    /**
     * Страница оформления заказа.
     */
    public function index(CartService $cartService,  BonusService $bonusService)
    {
        $cart = $this->resolveCheckoutCart($cartService);

        if (empty($cart)) {
            return redirect()->route('cart.index');
        }

        $categories = Category::orderBy('name')->get();

        $variantIds = array_keys($cart);

        $variants = ProductVariant::with('product')
            ->whereIn('id', $variantIds)
            ->get()
            ->keyBy('id');

        $items = [];

        $total = 0;

        foreach ($cart as $variantId => $item) {

            $variant = $variants[$variantId] ?? null;

            if (! $variant || ! $variant->product) {
                continue;
            }

            $quantity = (int) $item['quantity'];

            $price = (float) $item['price'];

            $itemTotal = $quantity * $price;

            $total += $itemTotal;

            $items[] = [
                'product_id' => $item['product_id'],

                'variant_id' => $item['variant_id'],

                'product_name' => $variant->product->name,

                'manufacturer' => $variant->product->brand?->name ?? '',

                'variant_name' => $variant->name,

                'sku' => $item['sku'],

                'quantity' => $quantity,

                'price' => $price,

                'total' => $itemTotal,

                'image' => $variant->product->mainImagePath(),

                'brand_id' => $variant->product->brand_id,
            ];



        }

        //$bonuses = $bonusService->calculate($items, $total);

        $bonuses = $bonusService->calculate($cart);

        return view('checkout.index', compact(
            'categories',
            'items',
            'total',
            'bonuses'
        ));
    }

    public function applyPromo(Request $request)
    {
        $request->validate([
            'promo_code' => ['required', 'string', 'max:100'],
        ]);

        $code = trim($request->input('promo_code'));

        $currentPromo = session('promo_code');

        if (
            is_array($currentPromo) &&
            !empty($currentPromo['code']) &&
            strtoupper($currentPromo['code']) === strtoupper($code)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Этот промокод можно использовать только в следующем заказе.',
            ], 422);
        }

        $promoCode = PromoCode::where('code', $code)->first();

        if (!$promoCode) {
            return response()->json([
                'success' => false,
                'message' => 'Промокод не найден.',
            ], 422);
        }

        if ($promoCode->status !== 'active') {
            return response()->json([
                'success' => false,
                'message' => 'Промокод уже использован или недействителен.',
            ], 422);
        }

        if (! $promoCode->isActivated()) {
            return response()->json([
                'success' => false,
                'message' => 'Промокод станет доступен после подтверждения оплаты заказа.',
            ], 422);
        }

        if ($promoCode->expires_at && $promoCode->expires_at->isPast()) {
            $promoCode->update([
                'status' => 'expired',
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Срок действия промокода истёк.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'code' => $promoCode->code,
            'amount' => (float) $promoCode->amount,
            'message' => 'Промокод применён.',
        ]);
    }

    /**
     * Сохранение заказа.
     */
    public function store(
        Request $request,
        CartService $cartService,
        OrderExcelService $orderExcelService,
        TelegramService $telegramService,
        FlowPayClient $flowPayClient,
        FlowPaySettingsService $flowPaySettings,
        ExchangeRateService $exchangeRateService,
        ManualCryptoInvoiceService $manualCryptoInvoiceService,
        OrderCreatedMailService $orderCreatedMailService,
        PackageWeightCalculator $packageWeightCalculator,
        PochtaTariffService $pochtaTariffService,
        \App\Services\PromoCodeService $promoCodeService,
    ) {
        /*
        |--------------------------------------------------------------------------
        | Проверяем данные клиента, доставку и поля
        |--------------------------------------------------------------------------
        */

        $submission = CheckoutSubmission::validate($request->all());

        $validated = $submission['validated'];
        $deliveryMethod = $submission['delivery'];
        $paymentMethod = $submission['payment'];
        $fieldValues = $submission['fields'];
        $city = $submission['city'];

        /*
        |--------------------------------------------------------------------------
        | Получаем корзину
        |--------------------------------------------------------------------------
        */

        $cart = $this->resolveCheckoutCart($cartService);

        if (empty($cart)) {
            return redirect()->route('cart.index');
        }

        $bonuses = session('bonuses', []);

        /*
        |--------------------------------------------------------------------------
        | Получаем варианты товаров
        |--------------------------------------------------------------------------
        */

        $variantIds = array_keys($cart);

        $variants = ProductVariant::with('product')
            ->whereIn('id', $variantIds)
            ->get()
            ->keyBy('id');

        /*
        |--------------------------------------------------------------------------
        | Формируем товары заказа
        |--------------------------------------------------------------------------
        */

        $items = [];

        $subtotal = 0;

        foreach ($cart as $variantId => $item) {

            $variant = $variants[$variantId] ?? null;

            /*
            |--------------------------------------------------------------------------
            | Если товар удалён из БД
            |--------------------------------------------------------------------------
            */

            if (! $variant || ! $variant->product) {
                continue;
            }

            $quantity = (int) $item['quantity'];

            /*
            |--------------------------------------------------------------------------
            | Берём цену из корзины.
            | Именно её пользователь видел при добавлении.
            |--------------------------------------------------------------------------
            */

            $price = (float) $item['price'];

            $itemTotal = $quantity * $price;

            $subtotal += $itemTotal;

            $items[] = [
                'product_id' => $item['product_id'],

                'variant_id' => $item['variant_id'],

                'product_name' => $variant->product->name,

                'manufacturer' => $variant->product->brand?->name ?? '',

                'variant_name' => $variant->name,

                'sku' => $item['sku'],

                'quantity' => $quantity,

                'price' => $price,

                'total' => $itemTotal,

                'image' => $variant->product->mainImagePath(),

                'brand_id' => $variant->product->brand_id,
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Пока скидка и доставка = 0
        |--------------------------------------------------------------------------
        */

        $discount = 0;

        $promoCode = null;

        if (!empty($validated['promo_code'])) {

            $code = trim($validated['promo_code']);

            $currentPromo = session('promo_code');

            $isCurrentPromo = (
                is_array($currentPromo) &&
                !empty($currentPromo['code']) &&
                strtoupper($currentPromo['code']) === strtoupper($code)
            );

            if (!$isCurrentPromo) {

                $promoCode = PromoCode::where('code', $code)
                    ->where('status', 'active')
                    ->first();

                if (!$promoCode) {
                    return back()
                        ->withInput()
                        ->withErrors([
                            'promo_code' => 'Промокод недействителен или уже использован.',
                        ]);
                }

                if (! $promoCode->isActivated()) {
                    return back()
                        ->withInput()
                        ->withErrors([
                            'promo_code' => 'Промокод станет доступен после подтверждения оплаты заказа.',
                        ]);
                }

                if ($promoCode->expires_at && $promoCode->expires_at->isPast()) {

                    $promoCode->update([
                        'status' => 'expired',
                    ]);

                    return back()
                        ->withInput()
                        ->withErrors([
                            'promo_code' => 'Срок действия промокода истёк.',
                        ]);
                }

                $discount = min(
                    (float) $promoCode->amount,
                    $subtotal
                );
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Вес и стоимость доставки (Почта России — только серверный тариф)
        |--------------------------------------------------------------------------
        */

        $packageWeight = $packageWeightCalculator->calculateFromCart($cartService->get());
        $delivery = 0.0;
        $pochtaSnapshot = null;

        if ($pochtaTariffService->isRussianPost($deliveryMethod->slug)) {
            $quote = $pochtaTariffService->quote(
                weight: $packageWeight,
                country: $pochtaTariffService->resolveCountry(
                    $submission['country'] ?? null,
                    $validated['city_scope'] ?? null,
                ),
                destinationPostalCode: (string) ($fieldValues[\App\Support\CheckoutFieldKey::POSTAL_CODE] ?? ''),
            );

            if (! $quote->ok || $quote->amountRub === null) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'delivery' => $quote->message !== ''
                            ? $quote->message
                            : 'Не удалось рассчитать стоимость доставки Почтой России.',
                    ]);
            }

            $delivery = (float) $quote->amountRub;
            $pochtaSnapshot = $quote->snapshot;
        }

        $total = $subtotal - $discount + $delivery;

        /*
        |--------------------------------------------------------------------------
        | Генерируем номер заказа
        |--------------------------------------------------------------------------
        */

        $orderNumber = $this->generateUniqueOrderNumber();

        /*
        |--------------------------------------------------------------------------
        | Формируем заказ
        |--------------------------------------------------------------------------
        */

        $orderData = [

            'number' => $orderNumber,

            'created_at' => now()->format('d.m.Y H:i:s'),

            /*
            |--------------------------------------------------------------------------
            | Клиент
            |--------------------------------------------------------------------------
            */

            'name' => $validated['name'],

            'phone' => CheckoutSubmission::resolvePhone($fieldValues),

            'email' => CheckoutSubmission::resolveEmail($fieldValues),

            'city' => $city,

            'country' => $submission['country_name'] ?? '',

            'region' => $submission['region_name'] ?? '',

            'city_name' => $submission['city_name'] ?? $city,

            'country_id' => $submission['country']?->id,

            'region_id' => $submission['region']?->id,

            'city_id' => $submission['city_model']?->id,

            'address' => CheckoutSubmission::resolveAddress($fieldValues),

            'comment' => CheckoutSubmission::resolveComment($fieldValues),

            'payment_method' => $paymentMethod->name,

            'delivery_method' => $deliveryMethod->name,

            'delivery_slug' => $deliveryMethod->slug,

            'payment_slug' => $paymentMethod->slug,

            'city_scope' => $validated['city_scope'],

            'fields' => $fieldValues,

            'extra_fields' => array_values(array_filter([
                ! empty($submission['country_name']) ? ['Страна', $submission['country_name']] : null,
                ! empty($submission['region_name']) ? ['Регион', $submission['region_name']] : null,
                ...CheckoutSubmission::extraFieldRows($deliveryMethod->fields, $fieldValues),
            ])),

            'promo_code' => (
                !empty($validated['promo_code'])
                    ? $validated['promo_code']
                    : (session('promo_code')['code'] ?? '')
                ),

            /*
            |--------------------------------------------------------------------------
            | Заказ
            |--------------------------------------------------------------------------
            */

            'items' => $items,

            'subtotal' => $subtotal,

            'discount' => $discount,

            'bonuses' => $bonuses,

            'delivery' => $delivery,

            'total' => $total,

            'package_weight' => $packageWeight->toArray(),
            'package_weight_g' => $packageWeight->totalWeightGrams(),
            'package_weight_g_ceil' => $packageWeight->totalWeightGramsCeil(),
            'package_weight_complete' => $packageWeight->isComplete,
            'pochta_tariff' => $pochtaSnapshot,
        ];

        /*
        |--------------------------------------------------------------------------
        | Сохраняем заказ в Excel
        |--------------------------------------------------------------------------
        */

        $orderExcelService->save($orderData);

        $sessionPromo = session('promo_code');

        if (is_array($sessionPromo)) {
            $promoCodeService->attachToOrder($sessionPromo, $orderNumber);
        }

        $paymentAccessToken = null;
        $flowPayHostedUrl = null;
        $flowPayFailedMessage = null;
        $manualCryptoRedirect = false;

        if ($paymentMethod->slug === OrderPayment::METHOD_CARD_SBP) {
            try {
                $createdPayment = OrderPayment::createForOrder(
                    $orderNumber,
                    (float) $total,
                    $paymentMethod
                );
                $paymentAccessToken = $createdPayment['token'];
            } catch (\Throwable $e) {
                Log::error('Order payment record create failed', [
                    'order' => $orderNumber,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        $manualCryptoAsset = ManualCryptoInvoiceService::assetForPaymentMethodSlug($paymentMethod->slug);

        if ($manualCryptoAsset !== null) {
            try {
                $createdPayment = $manualCryptoInvoiceService->createOrReuse(
                    $orderNumber,
                    (float) $total,
                    $manualCryptoAsset,
                    $paymentMethod,
                );
                $paymentAccessToken = $createdPayment['token'];
                $manualCryptoRedirect = true;
            } catch (\Throwable $e) {
                Log::error('Manual crypto invoice create failed', [
                    'order' => $orderNumber,
                    'asset' => $manualCryptoAsset,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Отправляем заказ в Telegram
        |--------------------------------------------------------------------------
        */

        try {

            /*
            |--------------------------------------------------------------------------
            | Формируем сообщение
            |--------------------------------------------------------------------------
            */

            $telegramMessage = "🛒 НОВЫЙ ЗАКАЗ {$orderData['number']}\n\n";

            $telegramMessage .= "👤 Клиент:\n";
            $telegramMessage .= $orderData['name'] . "\n\n";

            $telegramMessage .= "🚚 Доставка:\n";
            $telegramMessage .= $orderData['delivery_method'] . "\n\n";

            if (!empty($orderData['phone'])) {
                $telegramMessage .= "📞 Телефон:\n";
                $telegramMessage .= $orderData['phone'] . "\n\n";
            }

            if (!empty($orderData['email'])) {
                $telegramMessage .= "📧 Email:\n";
                $telegramMessage .= $orderData['email'] . "\n\n";
            }

            $telegramMessage .= "📍 Город:\n";
            $telegramMessage .= $orderData['city'] . "\n\n";

            if (!empty($orderData['address'])) {
                $telegramMessage .= "🏠 Адрес:\n";
                $telegramMessage .= $orderData['address'] . "\n\n";
            }

            foreach ($orderData['extra_fields'] as [$label, $value]) {
                $telegramMessage .= "{$label}:\n{$value}\n\n";
            }

            if (!empty($orderData['comment'])) {
                $telegramMessage .= "💬 Комментарий:\n";
                $telegramMessage .= $orderData['comment'] . "\n\n";
            }

            $telegramMessage .= "📦 Товары:\n";

            foreach ($orderData['items'] as $item) {

                $telegramMessage .= "• {$item['product_name']}";

                if (!empty($item['manufacturer'])) {
                    $telegramMessage .= " — {$item['manufacturer']}";
                }

                if (!empty($item['variant_name'])) {
                    $telegramMessage .= " — {$item['variant_name']}";
                }

                $telegramMessage .= "\n";

                if (!empty($item['sku'])) {
                    $telegramMessage .= "  SKU: {$item['sku']}\n";
                }

                $telegramMessage .= "  {$item['quantity']} шт. × "
                    . number_format($item['price'], 0, '.', ' ')
                    . " ₽ = "
                    . number_format($item['total'], 0, '.', ' ')
                    . " ₽\n";
            }

            if (!empty($orderData['bonuses'])) {

                $telegramMessage .= "\n🎁 Бонусные семена:\n";

                foreach ($orderData['bonuses'] as $bonus) {

                    $telegramMessage .= "• {$bonus['name']}";

                    if (!empty($bonus['manufacturer'])) {
                        $telegramMessage .= " — {$bonus['manufacturer']}";
                    }

                    $telegramMessage .= " — {$bonus['quantity']} шт.\n";
                }
            }

            $telegramMessage .= "\n";

            $telegramMessage .= "💰 Сумма товаров: "
                . number_format($orderData['subtotal'], 0, '.', ' ')
                . " ₽\n";

            $telegramMessage .= "🏷 Скидка: "
                . number_format($orderData['discount'], 0, '.', ' ')
                . " ₽\n";

            $telegramMessage .= "🚚 Доставка: "
                . number_format($orderData['delivery'], 0, '.', ' ')
                . " ₽\n";

            $telegramMessage .= "💵 ИТОГО: "
                . number_format($orderData['total'], 0, '.', ' ')
                . " ₽\n\n";

            $telegramMessage .= "💳 Оплата: {$orderData['payment_method']}\n";

            if (!empty($orderData['promo_code'])) {

                if ($orderData['discount'] > 0) {

                    $telegramMessage .= "🎟 Промокод: {$orderData['promo_code']}\n";

                    $telegramMessage .= "🏷 Скидка по промокоду: "
                        . number_format($orderData['discount'], 0, '.', ' ')
                        . " ₽\n";

                } else {

                    $telegramMessage .= "🎁 Выдан промокод: {$orderData['promo_code']}\n";

                }
            }

            $telegramMessage .= "\n🕐 {$orderData['created_at']}";


            /*
            |--------------------------------------------------------------------------
            | Отправляем текст заказа
            |--------------------------------------------------------------------------
            */

            $telegramResult = $telegramService->sendMessage($telegramMessage);

            if ($telegramResult['status'] !== 200) {
            Log::error('Telegram order message failed', [
                'order' => $orderData['number'],
                'response' => $telegramResult,
            ]);
            }


            /*
            |--------------------------------------------------------------------------
            | Получаем путь к Excel-файлу
            |--------------------------------------------------------------------------
            */

            $excelPath = $orderExcelService->getFilePath(
                $orderData['number']
            );


            /*
            |--------------------------------------------------------------------------
            | Отправляем Excel
            |--------------------------------------------------------------------------
            */

            if ($excelPath) {

                $telegramFileResult = $telegramService->sendDocument(
                    $excelPath,
                    '📎 Excel заказа ' . $orderData['number']
                );

                if ($telegramFileResult['status'] !== 200) {
                    Log::error('Telegram order file failed', [
                        'order' => $orderData['number'],
                        'file' => $excelPath,
                        'response' => $telegramFileResult,
                    ]);
                }
            }

        } catch (\Throwable $e) {

            /*
            |--------------------------------------------------------------------------
            | Telegram не должен ломать оформление заказа
            |--------------------------------------------------------------------------
            */

            Log::error('Telegram order notification exception', [
                'order' => $orderData['number'],
                'message' => $e->getMessage(),
            ]);
        }

        $isFlowPayCheckout = $paymentMethod->slug === OrderPayment::METHOD_CRYPTO_FLOWPAY;

        Log::info('Checkout payment branch', [
            'order' => $orderNumber,
            'payment_slug' => $paymentMethod->slug,
            'flowpay_branch' => $isFlowPayCheckout,
            'flowpay_ready' => $flowPaySettings->canCreatePayments(),
        ]);

        if ($isFlowPayCheckout) {
            $flowPayResult = $this->createFlowPayHostedPayment(
                orderNumber: $orderNumber,
                amountRub: (float) $total,
                paymentMethod: $paymentMethod,
                flowPayClient: $flowPayClient,
                flowPaySettings: $flowPaySettings,
                exchangeRateService: $exchangeRateService,
            );

            $flowPayHostedUrl = $flowPayResult['hosted_url'];
            $flowPayFailedMessage = $flowPayResult['error'];

            if ($flowPayFailedMessage !== null) {
                session()->put('flowpay_retry', [
                    'order_number' => $orderNumber,
                    'amount_rub' => (float) $total,
                    'payment_method_id' => $paymentMethod->id,
                    'created_at' => now()->timestamp,
                ]);
            }
        }

        if ($promoCode) {
            $promoCode->update([
                'status' => 'used',
                'used_at' => now(),
            ]);


        }

        /*
        |--------------------------------------------------------------------------
        | Email-уведомления о создании заказа (покупатель + менеджер)
        |--------------------------------------------------------------------------
        */

        try {
            $orderPayment = OrderPayment::query()
                ->where('order_number', $orderNumber)
                ->first();

            $orderCreatedMailService->sendForCreatedOrder(
                orderData: $orderData,
                payment: $orderPayment,
                paymentAccessToken: is_string($paymentAccessToken) ? $paymentAccessToken : null,
                flowPayHostedUrl: is_string($flowPayHostedUrl) ? $flowPayHostedUrl : null,
                manualCryptoRedirect: $manualCryptoRedirect,
                paymentMethod: $paymentMethod,
            );
        } catch (\Throwable $e) {
            Log::error('Order created mail service exception', [
                'order' => $orderNumber,
                'message' => $e->getMessage(),
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Очищаем корзину
        |--------------------------------------------------------------------------
        */

        $cartService->clear();

        if (is_string($paymentAccessToken) && $paymentAccessToken !== '') {
            if ($manualCryptoRedirect) {
                return redirect()->route('order.crypto-payment', [
                    'orderNumber' => $orderNumber,
                    'token' => $paymentAccessToken,
                ]);
            }

            return redirect()->route('order.payment', [
                'orderNumber' => $orderNumber,
                'token' => $paymentAccessToken,
            ]);
        }

        if (is_string($flowPayHostedUrl) && $flowPayHostedUrl !== '') {
            session()->forget('flowpay_retry');

            return redirect()->away($flowPayHostedUrl);
        }

        // FlowPay checkout must never fall through to the local success page:
        // that page implies the order is finished, while crypto payment is still pending.
        if ($isFlowPayCheckout) {
            $message = (is_string($flowPayFailedMessage) && $flowPayFailedMessage !== '')
                ? $flowPayFailedMessage
                : ('Не удалось создать криптоплатёж FlowPay. Заказ сохранён под номером '.$orderNumber.'.');

            return response()->view('order.payment-unavailable', [
                'orderNumber' => $orderNumber,
                'message' => $message,
                'canRetryFlowPay' => session()->has('flowpay_retry'),
                'categories' => Category::orderBy('name')->get(),
            ], 422);
        }

        if ($manualCryptoAsset !== null && ! $manualCryptoRedirect) {
            return response()->view('order.payment-unavailable', [
                'orderNumber' => $orderNumber,
                'message' => 'Не удалось создать криптосчёт. Заказ сохранён под номером '.$orderNumber.'. Свяжитесь с менеджером.',
                'canRetryFlowPay' => false,
                'categories' => Category::orderBy('name')->get(),
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Сохраняем заказ в session,
        | чтобы показать страницу успешного заказа.
        |--------------------------------------------------------------------------
        */

        session()->put('order_success', $orderData);

        /*
        |--------------------------------------------------------------------------
        | Переходим на страницу успешного заказа
        |--------------------------------------------------------------------------
        */

        return redirect()->route('order.success');
    }

    /**
     * Safe retry of FlowPay charge creation without duplicating the Excel order.
     */
    public function retryFlowPay(
        Request $request,
        FlowPayClient $flowPayClient,
        FlowPaySettingsService $flowPaySettings,
        ExchangeRateService $exchangeRateService,
    ) {
        $retry = session('flowpay_retry');

        if (! is_array($retry)
            || blank($retry['order_number'] ?? null)
            || blank($retry['payment_method_id'] ?? null)
            || ! isset($retry['amount_rub'])
        ) {
            return redirect()->route('cart.index');
        }

        $createdAt = (int) ($retry['created_at'] ?? 0);

        if ($createdAt > 0 && (now()->timestamp - $createdAt) > 3600) {
            session()->forget('flowpay_retry');

            return response()->view('order.payment-unavailable', [
                'orderNumber' => (string) $retry['order_number'],
                'message' => 'Срок повторной попытки оплаты истёк. Свяжитесь с менеджером и сообщите номер заказа.',
                'canRetryFlowPay' => false,
                'categories' => Category::orderBy('name')->get(),
            ], 422);
        }

        $existing = OrderPayment::query()
            ->where('provider', OrderPayment::PROVIDER_FLOWPAY)
            ->where('order_number', (string) $retry['order_number'])
            ->whereNotNull('hosted_url')
            ->latest('id')
            ->first();

        if ($existing && filled($existing->hosted_url)) {
            session()->forget('flowpay_retry');

            return redirect()->away((string) $existing->hosted_url);
        }

        $paymentMethod = CheckoutPaymentMethod::query()->find($retry['payment_method_id']);

        if (! $paymentMethod || $paymentMethod->slug !== OrderPayment::METHOD_CRYPTO_FLOWPAY) {
            session()->forget('flowpay_retry');

            return redirect()->route('cart.index');
        }

        $result = $this->createFlowPayHostedPayment(
            orderNumber: (string) $retry['order_number'],
            amountRub: (float) $retry['amount_rub'],
            paymentMethod: $paymentMethod,
            flowPayClient: $flowPayClient,
            flowPaySettings: $flowPaySettings,
            exchangeRateService: $exchangeRateService,
        );

        if (is_string($result['hosted_url']) && $result['hosted_url'] !== '') {
            session()->forget('flowpay_retry');

            return redirect()->away($result['hosted_url']);
        }

        return response()->view('order.payment-unavailable', [
            'orderNumber' => (string) $retry['order_number'],
            'message' => $result['error'] ?? 'Не удалось создать криптоплатёж FlowPay.',
            'canRetryFlowPay' => true,
            'categories' => Category::orderBy('name')->get(),
        ], 422);
    }

    /**
     * @return array{hosted_url: ?string, error: ?string}
     */
    private function createFlowPayHostedPayment(
        string $orderNumber,
        float $amountRub,
        CheckoutPaymentMethod $paymentMethod,
        FlowPayClient $flowPayClient,
        FlowPaySettingsService $flowPaySettings,
        ExchangeRateService $exchangeRateService,
    ): array {
        try {
            if (! $flowPayClient->isConfigured()) {
                throw new \RuntimeException($flowPaySettings->unavailableReason());
            }

            $existing = OrderPayment::query()
                ->where('provider', OrderPayment::PROVIDER_FLOWPAY)
                ->where('order_number', $orderNumber)
                ->whereNotNull('hosted_url')
                ->latest('id')
                ->first();

            if ($existing && filled($existing->hosted_url)) {
                return [
                    'hosted_url' => (string) $existing->hosted_url,
                    'error' => null,
                ];
            }

            $fx = $exchangeRateService->rubToUsd($amountRub);

            if ($fx['usd'] <= 0) {
                throw new \RuntimeException('Converted USD amount is invalid.');
            }

                $charge = $flowPayClient->createHostedCharge(
                    amount: $fx['usd'],
                    currency: $flowPaySettings->chargeCurrency(),
                    orderId: $orderNumber,
                    metadata: [
                        'amount_rub' => $amountRub,
                        'fx_rate' => $fx['rate'],
                        'fx_base_rate' => $fx['base_rate'] ?? $fx['rate'],
                        'fx_markup_percent' => $fx['markup_percent'] ?? 0,
                        'fx_source' => $fx['source'],
                        'fx_mode' => $fx['mode'] ?? null,
                    ],
                );

            try {
                OrderPayment::createFlowPayPending(
                    orderNumber: $orderNumber,
                    amountRub: $amountRub,
                    method: $paymentMethod,
                    fx: $fx,
                    charge: $charge,
                );
            } catch (\Throwable $e) {
                Log::error('FlowPay charge created but local payment save failed', [
                    'order' => $orderNumber,
                    'charge_id' => $charge['id'] ?? null,
                    'message' => $e->getMessage(),
                ]);

                throw new \RuntimeException('Не удалось сохранить платёж FlowPay локально.', 0, $e);
            }

            $hostedUrl = trim((string) ($charge['hosted_url'] ?? ''));

            if ($hostedUrl === '') {
                Log::error('FlowPay create charge returned invalid payload', [
                    'order' => $orderNumber,
                    'charge_id' => $charge['id'] ?? null,
                ]);

                throw new \RuntimeException('FlowPay вернул некорректный ответ без страницы оплаты.');
            }

            return [
                'hosted_url' => $hostedUrl,
                'error' => null,
            ];
        } catch (ExchangeRateException $e) {
            Log::error('FlowPay checkout blocked by exchange rate', [
                'order' => $orderNumber,
                'payment_slug' => $paymentMethod->slug,
                'code' => $e->getCode(),
                'message' => $e->getMessage(),
            ]);

            return [
                'hosted_url' => null,
                'error' => $e->getMessage().' Заказ сохранён под номером '.$orderNumber.'.',
            ];
        } catch (\Throwable $e) {
            $reason = $e->getMessage();

            Log::error('FlowPay checkout payment failed', [
                'order' => $orderNumber,
                'payment_slug' => $paymentMethod->slug,
                'message' => $reason,
            ]);

            $error = (str_contains($reason, 'FlowPay')
                    ? $reason
                    : 'Не удалось создать криптоплатёж FlowPay.')
                .' Заказ сохранён под номером '.$orderNumber.'.';

            return [
                'hosted_url' => null,
                'error' => $error,
            ];
        }
    }

    private function generateUniqueOrderNumber(): string
    {
        do {
            $orderNumber = 'ORD-'.now()->format('Ymd-His').'-'.random_int(100, 999);
        } while (OrderPayment::query()->where('order_number', $orderNumber)->exists());

        return $orderNumber;
    }

    /**
     * @return array<int|string, array<string, mixed>>
     */
    private function resolveCheckoutCart(CartService $cartService): array
    {
        $cart = $cartService->get();
        $selectedIds = session('cart_selected');

        if (! is_array($selectedIds) || $selectedIds === []) {
            return $cart;
        }

        $selectedIds = array_map('intval', $selectedIds);

        $filtered = array_filter(
            $cart,
            fn ($item, $variantId) => in_array((int) $variantId, $selectedIds, true),
            ARRAY_FILTER_USE_BOTH
        );

        // Устаревший/пустой выбор не должен блокировать переход к оформлению.
        if ($filtered === [] && $cart !== []) {
            session()->put('cart_selected', array_map('intval', array_keys($cart)));

            return $cart;
        }

        return $filtered;
    }

    /**
     * Страница успешного оформления заказа.
     */
    public function success()
    {

        $categories = Category::orderBy('name')->get();


        $order = session('order_success');

        if (!$order) {
            return redirect()->route('cart.index');
        }

        /*
        |--------------------------------------------------------------------------
        | После показа удаляем заказ из session.
        | Excel при этом остаётся.
        |--------------------------------------------------------------------------
        */

        session()->forget('order_success');

        return view('order.success', compact('order', 'categories'));
    }



}
