<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PromoCode;
use App\Models\User;
use App\Services\CartService;
use App\Services\FlowPaySettingsService;
use App\Services\OrderExcelService;
use App\Services\OrderPaymentActionService;
use App\Services\PromoCodeService;
use App\Services\TelegramService;
use App\Support\CheckoutCityScope;
use App\Support\OrderPaymentStatus;
use Database\Seeders\CheckoutSettingsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PromoCodeActivationTest extends TestCase
{
    use DatabaseTransactions;

    public function createApplication()
    {
        $app = parent::createApplication();

        $mysql = $app['config']->get('database.connections.mysql');
        $mysql['url'] = null;
        $mysql['host'] = 'MySQL-8.0';
        $mysql['port'] = '3306';
        $mysql['database'] = '64trava_testing';
        $mysql['username'] = 'root';
        $mysql['password'] = '';

        $app['config']->set('database.connections.mysql', $mysql);
        $app['config']->set('database.default', 'mysql');

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('sendMessage')->andReturn(['status' => 200, 'body' => '{"ok":true}']);
        $telegram->shouldReceive('sendDocument')->andReturn(['status' => 200]);
        $this->app->instance(TelegramService::class, $telegram);
    }

    public function test_inactive_promo_cannot_be_applied_by_direct_request(): void
    {
        $promo = $this->makePromo();

        $this->postJson(route('checkout.apply-promo'), [
            'promo_code' => $promo->code,
        ])->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Промокод станет доступен после подтверждения оплаты заказа.',
            ]);

        $this->assertNull($promo->fresh()->activated_at);
        $this->assertSame('active', $promo->fresh()->status);
    }

    public function test_manager_confirmation_activates_promo_once(): void
    {
        $payment = $this->makeReviewPayment('ORD-PROMO-CONFIRM');
        $promo = $this->makePromo('ORD-PROMO-CONFIRM');
        $admin = User::query()->first() ?? User::factory()->create();

        app(OrderPaymentActionService::class)->confirm($payment, $admin);

        $promo->refresh();
        $this->assertNotNull($promo->activated_at);
        $activatedAt = $promo->activated_at?->toDateTimeString();

        app(PromoCodeService::class)->activateForPaidOrder($payment->order_number);

        $this->assertSame($activatedAt, $promo->fresh()->activated_at?->toDateTimeString());
        $this->assertSame(1, PromoCode::query()->where('order_number', $payment->order_number)->count());

        $this->postJson(route('checkout.apply-promo'), [
            'promo_code' => $promo->code,
        ])->assertOk()
            ->assertJson([
                'success' => true,
                'code' => $promo->code,
            ]);
    }

    public function test_rejected_payment_does_not_activate_promo(): void
    {
        $payment = $this->makeReviewPayment('ORD-PROMO-REJECT');
        $promo = $this->makePromo('ORD-PROMO-REJECT');

        app(OrderPaymentActionService::class)->reject($payment, 'Оплата не поступила');

        $this->assertSame(OrderPaymentStatus::REJECTED, $payment->fresh()->status);
        $this->assertNull($promo->fresh()->activated_at);

        $this->postJson(route('checkout.apply-promo'), [
            'promo_code' => $promo->code,
        ])->assertStatus(422);
    }

    public function test_used_promo_stays_unavailable_after_activation(): void
    {
        $promo = $this->makePromo('ORD-PROMO-USED');
        $promo->update([
            'activated_at' => now(),
            'status' => 'used',
            'used_at' => now(),
        ]);

        $this->postJson(route('checkout.apply-promo'), [
            'promo_code' => $promo->code,
        ])->assertStatus(422)
            ->assertJson([
                'message' => 'Промокод уже использован или недействителен.',
            ]);
    }

    public function test_cart_issues_promo_without_activation(): void
    {
        $this->putPromoCart();

        $response = $this->postJson(route('cart.promo-code'));

        $response->assertOk()->assertJson(['success' => true]);

        $promo = PromoCode::query()->where('code', $response->json('code'))->first();

        $this->assertNotNull($promo);
        $this->assertNull($promo->activated_at);
        $this->assertNull($promo->order_number);
        $this->assertSame('active', $promo->status);
        $this->assertSame(60.0, (float) $promo->amount);
        $this->assertSame($promo->code, session('promo_code.code'));
    }

    public function test_checkout_attaches_issued_promo_to_its_order_without_activating_it(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->putPromoCart();

        $issued = $this->postJson(route('cart.promo-code'))->assertOk();
        $promo = PromoCode::query()->where('code', $issued->json('code'))->firstOrFail();

        $savedOrder = null;
        $this->mockCheckoutSideEffects($savedOrder);

        $this->post(route('checkout.store'), $this->cashPayload())
            ->assertRedirect(route('order.success'));

        $promo->refresh();

        $this->assertNotNull($savedOrder);
        $this->assertSame($savedOrder['number'], $promo->order_number);
        $this->assertSame($promo->code, $savedOrder['promo_code']);
        $this->assertNull($promo->activated_at);
        $this->assertSame('active', $promo->status);
        $this->assertSame(0.0, (float) $savedOrder['discount']);
    }

    public function test_repeat_confirmation_does_not_activate_promo_again(): void
    {
        $payment = $this->makeReviewPayment('ORD-PROMO-RECONFIRM');
        $promo = $this->makePromo('ORD-PROMO-RECONFIRM');
        $admin = User::query()->first() ?? User::factory()->create();
        $service = app(OrderPaymentActionService::class);

        $service->confirm($payment, $admin);

        $activatedAt = $promo->fresh()->activated_at?->toDateTimeString();
        $this->assertNotNull($activatedAt);

        try {
            $service->confirm($payment->fresh(), $admin);
            $this->fail('Повторное подтверждение должно быть отклонено текущей проверкой статуса оплаты.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $this->assertSame(OrderPaymentStatus::PAID, $payment->fresh()->status);
        $this->assertSame($activatedAt, $promo->fresh()->activated_at?->toDateTimeString());
        $this->assertSame(1, PromoCode::query()->where('order_number', $payment->order_number)->count());
    }

    public function test_confirming_another_order_does_not_activate_foreign_promo(): void
    {
        $paid = $this->makeReviewPayment('ORD-PROMO-OWN');
        $foreignPayment = $this->makeReviewPayment('ORD-PROMO-OTHER');
        $ownPromo = $this->makePromo('ORD-PROMO-OWN');
        $foreignPromo = $this->makePromo('ORD-PROMO-OTHER');
        $admin = User::query()->first() ?? User::factory()->create();

        app(OrderPaymentActionService::class)->confirm($paid, $admin);

        $this->assertNotNull($ownPromo->fresh()->activated_at);
        $this->assertNull($foreignPromo->fresh()->activated_at);
        $this->assertSame(OrderPaymentStatus::REVIEW, $foreignPayment->fresh()->status);
    }

    public function test_repeat_rejection_keeps_promo_inactive(): void
    {
        $payment = $this->makeReviewPayment('ORD-PROMO-REREJECT');
        $promo = $this->makePromo('ORD-PROMO-REREJECT');
        $service = app(OrderPaymentActionService::class);

        $service->reject($payment, 'Оплата не поступила');

        try {
            $service->reject($payment->fresh(), 'Повтор');
            $this->fail('Повторное отклонение должно быть отклонено текущей проверкой статуса оплаты.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $this->assertSame(OrderPaymentStatus::REJECTED, $payment->fresh()->status);
        $this->assertNull($promo->fresh()->activated_at);
        $this->assertSame('active', $promo->fresh()->status);
    }

    public function test_flowpay_paid_webhook_activates_linked_promo_once(): void
    {
        $this->configureFlowPay();
        $payment = $this->makeFlowPayPayment('ORD-PROMO-FLOW', 'chg_promo_paid');
        $promo = $this->makePromo($payment->order_number);

        Http::fake([
            'https://flowpay.network/v1/charges/chg_promo_paid' => Http::response([
                'id' => 'chg_promo_paid',
                'status' => 'paid',
                'pay_currency' => 'USDT_TRX',
                'pay_amount' => '16.670000',
            ], 200),
        ]);

        $this->postFlowPayWebhook($payment, 'chg_promo_paid', 'invoice.paid')->assertOk();

        $promo->refresh();
        $this->assertSame(OrderPaymentStatus::PAID, $payment->fresh()->status);
        $this->assertNotNull($promo->activated_at);
        $activatedAt = $promo->activated_at?->toDateTimeString();

        $this->postFlowPayWebhook($payment, 'chg_promo_paid', 'invoice.paid')->assertOk();

        $this->assertSame($activatedAt, $promo->fresh()->activated_at?->toDateTimeString());
        $this->assertSame(1, PromoCode::query()->where('order_number', $payment->order_number)->count());
        $this->assertSame(OrderPaymentStatus::PAID, $payment->fresh()->status);
    }

    public function test_unsuccessful_flowpay_webhook_does_not_activate_promo(): void
    {
        $this->configureFlowPay();
        $payment = $this->makeFlowPayPayment('ORD-PROMO-FLOW-WAIT', 'chg_promo_wait');
        $promo = $this->makePromo($payment->order_number);

        Http::fake([
            'https://flowpay.network/v1/charges/chg_promo_wait' => Http::response([
                'id' => 'chg_promo_wait',
                'status' => 'pending',
            ], 200),
        ]);

        $this->postFlowPayWebhook($payment, 'chg_promo_wait', 'invoice.paid')->assertOk();

        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);
        $this->assertNull($promo->fresh()->activated_at);

        $this->postFlowPayWebhook($payment, 'chg_promo_wait', 'invoice.underpaid')->assertOk();

        $this->assertSame(OrderPaymentStatus::UNDERPAID, $payment->fresh()->status);
        $this->assertNull($promo->fresh()->activated_at);

        $payload = json_encode([
            'event' => 'invoice.paid',
            'charge_id' => 'chg_promo_wait',
            'order_id' => $payment->order_number,
        ], JSON_THROW_ON_ERROR);

        $this->call(
            'POST',
            route('webhooks.flowpay'),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X-Webhook-Signature' => 'sha256=deadbeef',
            ],
            $payload
        )->assertStatus(400);

        $this->assertNull($promo->fresh()->activated_at);
    }

    public function test_inactive_promo_is_rejected_by_checkout_store(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->putPromoCart();
        $promo = $this->makePromo('ORD-PROMO-INACTIVE');
        $this->mockCheckoutSideEffects(expectSave: false);

        $this->from(route('checkout.index'))
            ->post(route('checkout.store'), $this->cashPayload([
                'promo_code' => $promo->code,
            ]))
            ->assertRedirect(route('checkout.index'))
            ->assertSessionHasErrors(['promo_code']);

        $promo->refresh();
        $this->assertSame('active', $promo->status);
        $this->assertNull($promo->used_at);
        $this->assertNull($promo->activated_at);
        $this->assertSame('ORD-PROMO-INACTIVE', $promo->order_number);
    }

    public function test_activated_promo_discounts_next_order_and_cannot_be_reused(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $promo = $this->makePromo('ORD-PROMO-NEXT');
        $promo->update(['activated_at' => now(), 'amount' => 200]);

        $this->putPromoCart();
        $savedOrder = null;
        $this->mockCheckoutSideEffects($savedOrder);

        $this->post(route('checkout.store'), $this->cashPayload([
            'promo_code' => $promo->code,
        ]))->assertRedirect(route('order.success'));

        $this->assertNotNull($savedOrder);
        $this->assertSame(1500.0, (float) $savedOrder['subtotal']);
        $this->assertSame(200.0, (float) $savedOrder['discount']);
        $this->assertSame(1300.0, (float) $savedOrder['total']);
        $this->assertSame($promo->code, $savedOrder['promo_code']);

        $promo->refresh();
        $this->assertSame('used', $promo->status);
        $this->assertNotNull($promo->used_at);

        $this->putPromoCart();
        $this->mockCheckoutSideEffects(expectSave: false);

        $this->from(route('checkout.index'))
            ->post(route('checkout.store'), $this->cashPayload([
                'promo_code' => $promo->code,
            ]))
            ->assertRedirect(route('checkout.index'))
            ->assertSessionHasErrors(['promo_code']);

        $this->assertSame('used', $promo->fresh()->status);
        $this->assertNotNull($promo->fresh()->used_at);
    }

    public function test_issued_promo_cannot_discount_the_same_order(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->putPromoCart();

        $issued = $this->postJson(route('cart.promo-code'))->assertOk();
        $promo = PromoCode::query()->where('code', $issued->json('code'))->firstOrFail();

        $this->postJson(route('checkout.apply-promo'), [
            'promo_code' => $promo->code,
        ])->assertStatus(422)
            ->assertJson([
                'message' => 'Этот промокод можно использовать только в следующем заказе.',
            ]);

        $savedOrder = null;
        $this->mockCheckoutSideEffects($savedOrder);

        $this->post(route('checkout.store'), $this->cashPayload([
            'promo_code' => $promo->code,
        ]))->assertRedirect(route('order.success'));

        $promo->refresh();
        $this->assertSame(0.0, (float) $savedOrder['discount']);
        $this->assertSame('active', $promo->status);
        $this->assertNull($promo->used_at);
        $this->assertNull($promo->activated_at);
        $this->assertSame($savedOrder['number'], $promo->order_number);
    }

    public function test_expired_activated_promo_is_not_applied(): void
    {
        $promo = $this->makePromo('ORD-PROMO-EXPIRED');
        $promo->update([
            'activated_at' => now()->subDay(),
            'expires_at' => now()->subMinute(),
        ]);

        $this->postJson(route('checkout.apply-promo'), [
            'promo_code' => $promo->code,
        ])->assertStatus(422)
            ->assertJson([
                'message' => 'Срок действия промокода истёк.',
            ]);

        $this->assertSame('expired', $promo->fresh()->status);

        $this->seed(CheckoutSettingsSeeder::class);
        $this->putPromoCart();
        $this->mockCheckoutSideEffects(expectSave: false);

        $this->from(route('checkout.index'))
            ->post(route('checkout.store'), $this->cashPayload([
                'promo_code' => $promo->code,
            ]))
            ->assertRedirect(route('checkout.index'))
            ->assertSessionHasErrors(['promo_code']);

        $this->assertSame('expired', $promo->fresh()->status);
        $this->assertNull($promo->fresh()->used_at);
    }

    public function test_rerunning_activation_migration_does_not_activate_unpaid_promo(): void
    {
        $promo = $this->makePromo('ORD-PROMO-MIGRATION');

        $migration = require database_path('migrations/2026_12_23_143000_add_activation_to_promo_codes_table.php');
        $migration->up();

        $this->assertNull($promo->fresh()->activated_at);
        $this->assertSame('ORD-PROMO-MIGRATION', $promo->fresh()->order_number);
    }

    private function makePromo(?string $orderNumber = null): PromoCode
    {
        return PromoCode::query()->create([
            'code' => 'TRAVA-'.strtoupper(substr(uniqid(), -6)),
            'amount' => 150,
            'status' => 'active',
            'order_number' => $orderNumber,
            'activated_at' => null,
        ]);
    }

    private function makeReviewPayment(string $orderNumber): OrderPayment
    {
        return OrderPayment::query()->create([
            'order_number' => $orderNumber,
            'amount' => 1000,
            'payment_method' => 'card-sbp',
            'status' => OrderPaymentStatus::REVIEW,
            'access_token_hash' => hash('sha256', 'token'),
            'receipt_path' => 'order-receipts/'.$orderNumber.'/receipt.jpg',
            'receipt_uploaded_at' => now(),
        ]);
    }

    private function makeFlowPayPayment(string $orderNumber, string $chargeId): OrderPayment
    {
        return OrderPayment::query()->create([
            'order_number' => $orderNumber,
            'amount' => 1500,
            'payment_method' => OrderPayment::METHOD_CRYPTO_FLOWPAY,
            'provider' => OrderPayment::PROVIDER_FLOWPAY,
            'external_id' => $chargeId,
            'hosted_url' => 'https://flowpay.network/pay/'.$chargeId,
            'charge_amount' => 16.67,
            'charge_currency' => 'USD',
            'status' => OrderPaymentStatus::PENDING,
            'access_token_hash' => hash('sha256', 'token'),
        ]);
    }

    private function configureFlowPay(): void
    {
        app(FlowPaySettingsService::class)->forgetCache();
        app(FlowPaySettingsService::class)->update([
            'is_enabled' => true,
            'base_url' => 'https://flowpay.network',
            'api_key' => 'sk_live_test',
            'webhook_secret' => 'test_webhook_secret',
        ]);
    }

    private function postFlowPayWebhook(OrderPayment $payment, string $chargeId, string $event)
    {
        $payload = json_encode([
            'event' => $event,
            'charge_id' => $chargeId,
            'order_id' => $payment->order_number,
            'status' => 'paid',
        ], JSON_THROW_ON_ERROR);

        return $this->call(
            'POST',
            route('webhooks.flowpay'),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X-Webhook-Signature' => 'sha256='.hash_hmac('sha256', $payload, 'test_webhook_secret'),
            ],
            $payload
        );
    }

    private function putPromoCart(): void
    {
        $brand = Brand::query()->create([
            'name' => 'Promo Farm '.uniqid(),
            'promo_percent' => 4,
        ]);
        $product = Product::query()->create([
            'brand_id' => $brand->id,
            'name' => 'Promo Strain '.uniqid(),
            'price' => 1500,
            'seed_type' => 'F',
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'PROMO-'.uniqid(),
            'package_size' => 5,
            'price' => 1500,
            'stock' => 10,
        ]);

        app(CartService::class)->add($variant, 1);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function cashPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Иван',
            'city_scope' => CheckoutCityScope::MOSCOW,
            'delivery' => 'moscow-courier',
            'payment_method' => 'cash',
            'fields' => [
                'email' => 'ivan@example.com',
                'telegram' => '@ivan',
                'comment' => 'После 18:00',
            ],
        ], $overrides);
    }

    private function mockCheckoutSideEffects(?array &$savedOrder = null, bool $expectSave = true): void
    {
        $excel = Mockery::mock(OrderExcelService::class);

        if ($expectSave) {
            $excel->shouldReceive('save')->once()->andReturnUsing(function (array $order) use (&$savedOrder) {
                $savedOrder = $order;

                return 'ORD-test.xlsx';
            });
        } else {
            $excel->shouldReceive('save')->never();
        }

        $excel->shouldReceive('find')->andReturn(null);
        $excel->shouldReceive('getFilePath')->andReturn(null);
        $this->app->instance(OrderExcelService::class, $excel);
    }
}
