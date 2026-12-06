<?php

namespace Database\Seeders;

use App\Models\CheckoutDeliveryMethod;
use App\Models\CheckoutPaymentMethod;
use App\Models\OrderPayment;
use Illuminate\Database\Seeder;

/**
 * Production-safe FlowPay checkout fix.
 *
 * - Deactivates legacy manual crypto (slug: crypto)
 * - Ensures crypto-flowpay exists and is active
 * - Attaches crypto-flowpay to deliveries that already offer crypto/card
 * - Does NOT touch SBP/card requisites or other payment method fields
 */
class EnsureFlowPayCheckoutSeeder extends Seeder
{
    public function run(): void
    {
        CheckoutPaymentMethod::query()
            ->where('slug', 'crypto')
            ->update(['is_active' => false]);

        $flowPay = CheckoutPaymentMethod::query()->firstOrCreate(
            ['slug' => OrderPayment::METHOD_CRYPTO_FLOWPAY],
            [
                'name' => 'Криптовалюта (FlowPay)',
                'description' => 'Оплата криптовалютой через FlowPay. Монету выбираете на защищённой странице оплаты.',
                'warning_text' => 'После оформления вы будете перенаправлены на страницу FlowPay для выбора монеты и оплаты.',
                'details' => "Поддерживаются BTC, USDT, USDC и другие монеты FlowPay.\nСумма заказа конвертируется в USD по курсу ЦБ РФ на момент оформления.",
                'prepayment_threshold' => null,
                'prepayment_warning' => null,
                'is_active' => true,
                'sort_order' => 4,
            ]
        );

        if (! $flowPay->is_active) {
            $flowPay->update(['is_active' => true]);
        }

        $deliveries = CheckoutDeliveryMethod::query()
            ->with('paymentMethods:id,slug')
            ->get();

        foreach ($deliveries as $delivery) {
            $slugs = $delivery->paymentMethods->pluck('slug');

            if ($slugs->contains(OrderPayment::METHOD_CRYPTO_FLOWPAY)) {
                continue;
            }

            // Attach FlowPay only where crypto or prepaid methods already exist.
            if (! $slugs->contains('crypto') && ! $slugs->contains('card-sbp')) {
                continue;
            }

            $maxSort = (int) $delivery->paymentMethods()->max('checkout_delivery_payment.sort_order');

            $delivery->paymentMethods()->syncWithoutDetaching([
                $flowPay->id => ['sort_order' => $maxSort + 1],
            ]);
        }
    }
}
