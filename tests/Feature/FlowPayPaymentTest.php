<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\CheckoutPaymentMethod;
use App\Models\OrderPayment;
use App\Models\PaymentGatewaySetting;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CartService;
use App\Services\FlowPaySettingsService;
use App\Services\OrderExcelService;
use App\Services\TelegramService;
use App\Support\CheckoutCityScope;
use App\Support\OrderPaymentStatus;
use Database\Seeders\CheckoutSettingsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class FlowPayPaymentTest extends TestCase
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

        app(FlowPaySettingsService::class)->forgetCache();
        $this->configureFlowPay();
    }

    public function test_checkout_creates_flowpay_charge_and_redirects_to_hosted_url(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();

        Http::fake([
            'https://www.cbr-xml-daily.ru/daily_json.js' => Http::response([
                'Valute' => [
                    'USD' => ['Value' => 90.0],
                ],
            ], 200),
            'https://flowpay.network/v1/charges' => Http::response([
                'id' => 'chg_test_1',
                'mode' => 'hosted',
                'status' => 'pending',
                'amount' => 16.67,
                'currency' => 'USD',
                'hosted_url' => 'https://flowpay.network/pay/chg_test_1',
                'expires_at' => now()->addHour()->toIso8601String(),
            ], 200),
        ]);

        $response = $this->post(route('checkout.store'), $this->validMoscowCourierPayload([
            'payment_method' => 'crypto-flowpay',
        ]));

        $response->assertRedirect('https://flowpay.network/pay/chg_test_1');

        $payment = OrderPayment::query()->first();
        $this->assertNotNull($payment);
        $this->assertSame(OrderPayment::PROVIDER_FLOWPAY, $payment->provider);
        $this->assertSame('chg_test_1', $payment->external_id);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->status);
        $this->assertSame('USD', $payment->charge_currency);
        $this->assertNotNull($payment->fx_rate);

        Http::assertSent(function ($request) {
            if ($request->url() !== 'https://flowpay.network/v1/charges') {
                return false;
            }

            $data = $request->data();

            return ($data['currency'] ?? null) === 'USD'
                && ! array_key_exists('pay_currency', $data)
                && isset($data['order_id'], $data['amount']);
        });
    }

    public function test_flowpay_api_error_does_not_send_user_to_success_page(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();

        Http::fake([
            'https://www.cbr-xml-daily.ru/daily_json.js' => Http::response([
                'Valute' => [
                    'USD' => ['Value' => 90.0],
                ],
            ], 200),
            'https://flowpay.network/v1/charges' => Http::response([
                'error' => 'validation_error',
                'message' => 'amount must be a positive number',
            ], 400),
        ]);

        $response = $this->post(route('checkout.store'), $this->validMoscowCourierPayload([
            'payment_method' => 'crypto-flowpay',
        ]));

        $response->assertStatus(422);
        $response->assertSee('FlowPay');
        $response->assertDontSee(route('order.success', [], false));
        $this->assertFalse($response->isRedirect());
        $this->assertSame(0, OrderPayment::query()->count());
        $this->assertNotNull(session('flowpay_retry'));
    }

    public function test_exchange_rate_failure_shows_fx_error_not_generic_flowpay(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();

        config([
            'exchange.attempts' => 1,
            'exchange.retry_sleep_ms' => 0,
            'exchange.storage_relative' => 'exchange/phpunit_missing_usd.json',
        ]);

        $missing = storage_path('app/exchange/phpunit_missing_usd.json');
        if (is_file($missing)) {
            unlink($missing);
        }

        Http::fake([
            'https://www.cbr-xml-daily.ru/daily_json.js' => Http::response('down', 503),
            'https://flowpay.network/v1/charges' => Http::response(['id' => 'should-not-call'], 200),
        ]);

        $response = $this->post(route('checkout.store'), $this->validMoscowCourierPayload([
            'payment_method' => 'crypto-flowpay',
        ]));

        $response->assertStatus(422);
        $response->assertSee('курс валют');
        $response->assertDontSee(route('order.success', [], false));
        $this->assertSame(0, OrderPayment::query()->count());
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/v1/charges'));
    }

    public function test_checkout_uses_cached_rate_when_cbr_is_down(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();

        $relative = 'exchange/phpunit_cached_usd.json';
        config([
            'exchange.attempts' => 1,
            'exchange.retry_sleep_ms' => 0,
            'exchange.max_stale_hours' => 48,
            'exchange.storage_relative' => $relative,
        ]);

        $path = storage_path('app/'.$relative);
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        file_put_contents($path, json_encode([
            'rate' => 90.0,
            'source' => 'cbr-xml-daily.ru',
            'fetched_at' => now()->subHour()->toIso8601String(),
        ], JSON_THROW_ON_ERROR));

        Http::fake([
            'https://www.cbr-xml-daily.ru/daily_json.js' => Http::response('down', 503),
            'https://flowpay.network/v1/charges' => Http::response([
                'id' => 'chg_cached_fx',
                'mode' => 'hosted',
                'status' => 'pending',
                'amount' => 16.67,
                'currency' => 'USD',
                'hosted_url' => 'https://flowpay.network/pay/chg_cached_fx',
            ], 200),
        ]);

        $response = $this->post(route('checkout.store'), $this->validMoscowCourierPayload([
            'payment_method' => 'crypto-flowpay',
        ]));

        $response->assertRedirect('https://flowpay.network/pay/chg_cached_fx');
        $payment = OrderPayment::query()->first();
        $this->assertNotNull($payment);
        $this->assertSame(90.0, (float) $payment->fx_rate);
        $this->assertStringContainsString('cached', (string) $payment->fx_source);

        @unlink($path);
    }

    public function test_flowpay_retry_creates_payment_without_new_checkout(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $method = CheckoutPaymentMethod::query()->where('slug', 'crypto-flowpay')->firstOrFail();

        Http::fake([
            'https://www.cbr-xml-daily.ru/daily_json.js' => Http::response([
                'Valute' => [
                    'USD' => ['Value' => 90.0],
                ],
            ], 200),
            'https://flowpay.network/v1/charges' => Http::response([
                'id' => 'chg_retry_1',
                'mode' => 'hosted',
                'status' => 'pending',
                'amount' => 16.67,
                'currency' => 'USD',
                'hosted_url' => 'https://flowpay.network/pay/chg_retry_1',
            ], 200),
        ]);

        session()->put('flowpay_retry', [
            'order_number' => 'ORD-20261203-120000-777',
            'amount_rub' => 1500.0,
            'payment_method_id' => $method->id,
            'created_at' => now()->timestamp,
        ]);

        $response = $this->post(route('order.flowpay.retry'));

        $response->assertRedirect('https://flowpay.network/pay/chg_retry_1');
        $this->assertSame(1, OrderPayment::query()->count());
        $this->assertNull(session('flowpay_retry'));
    }

    public function test_second_checkout_after_flowpay_success_does_not_duplicate_order_payment(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();

        Http::fake([
            'https://www.cbr-xml-daily.ru/daily_json.js' => Http::response([
                'Valute' => [
                    'USD' => ['Value' => 90.0],
                ],
            ], 200),
            'https://flowpay.network/v1/charges' => Http::response([
                'id' => 'chg_once',
                'mode' => 'hosted',
                'status' => 'pending',
                'amount' => 16.67,
                'currency' => 'USD',
                'hosted_url' => 'https://flowpay.network/pay/chg_once',
            ], 200),
        ]);

        $first = $this->post(route('checkout.store'), $this->validMoscowCourierPayload([
            'payment_method' => 'crypto-flowpay',
        ]));
        $first->assertRedirect('https://flowpay.network/pay/chg_once');
        $this->assertSame(1, OrderPayment::query()->count());

        $second = $this->post(route('checkout.store'), $this->validMoscowCourierPayload([
            'payment_method' => 'crypto-flowpay',
        ]));
        $second->assertRedirect(route('cart.index'));
        $this->assertSame(1, OrderPayment::query()->count());
    }

    public function test_disabled_flowpay_rejects_checkout_payment_method(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        app(FlowPaySettingsService::class)->update([
            'is_enabled' => false,
            'base_url' => 'https://flowpay.network',
            'api_key' => 'sk_live_test',
            'webhook_secret' => 'test_webhook_secret',
        ]);
        $this->putVariantInCart();

        $response = $this->from(route('checkout.index'))->post(route('checkout.store'), $this->validMoscowCourierPayload([
            'payment_method' => 'crypto-flowpay',
        ]));

        $response->assertRedirect();
        $response->assertSessionHasErrors('payment_method');
        $this->assertSame(0, OrderPayment::query()->count());
    }

    public function test_legacy_crypto_is_rejected_when_flowpay_is_ready(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        CheckoutPaymentMethod::query()->where('slug', 'crypto')->update(['is_active' => true]);
        $this->putVariantInCart();

        $response = $this->from(route('checkout.index'))->post(route('checkout.store'), $this->validMoscowCourierPayload([
            'payment_method' => 'crypto',
        ]));

        $response->assertRedirect();
        $response->assertSessionHasErrors('payment_method');
        $this->assertSame(0, OrderPayment::query()->count());
    }

    public function test_ensure_flowpay_seeder_deactivates_crypto_without_wiping_sbp(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);

        CheckoutPaymentMethod::query()->where('slug', 'card-sbp')->update([
            'recipient_name' => 'Prod Recipient',
            'sbp_phone' => '+79991234567',
            'card_number' => '4111111111111111',
            'bank_name' => 'Test Bank',
        ]);
        CheckoutPaymentMethod::query()->where('slug', 'crypto')->update(['is_active' => true]);

        $this->seed(\Database\Seeders\EnsureFlowPayCheckoutSeeder::class);

        $crypto = CheckoutPaymentMethod::query()->where('slug', 'crypto')->firstOrFail();
        $flowPay = CheckoutPaymentMethod::query()->where('slug', 'crypto-flowpay')->firstOrFail();
        $card = CheckoutPaymentMethod::query()->where('slug', 'card-sbp')->firstOrFail();

        $this->assertFalse($crypto->is_active);
        $this->assertTrue($flowPay->is_active);
        $this->assertSame('Prod Recipient', $card->recipient_name);
        $this->assertSame('+79991234567', $card->sbp_phone);
        $this->assertSame('4111111111111111', $card->card_number);
        $this->assertSame('Test Bank', $card->bank_name);
    }

    public function test_checkout_options_hides_legacy_crypto_when_flowpay_ready(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        CheckoutPaymentMethod::query()->where('slug', 'crypto')->update(['is_active' => true]);

        $component = \Livewire\Livewire::test(\App\Livewire\CheckoutOptions::class)
            ->set('selectedCityScope', CheckoutCityScope::MOSCOW)
            ->set('selectedDeliverySlug', 'moscow-courier');

        $slugs = $component->instance()->availablePayments()->pluck('slug')->all();

        $this->assertContains('crypto-flowpay', $slugs);
        $this->assertNotContains('crypto', $slugs);
    }

    public function test_cash_still_works_when_flowpay_disabled(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        app(FlowPaySettingsService::class)->update([
            'is_enabled' => false,
            'base_url' => 'https://flowpay.network',
            'api_key' => 'sk_live_test',
            'webhook_secret' => 'test_webhook_secret',
        ]);
        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();

        $response = $this->post(route('checkout.store'), $this->validMoscowCourierPayload([
            'payment_method' => 'cash',
        ]));

        $response->assertRedirect(route('order.success'));
    }

    public function test_settings_secrets_are_encrypted_and_blank_keeps_previous(): void
    {
        $service = app(FlowPaySettingsService::class);

        $service->update([
            'is_enabled' => true,
            'base_url' => 'https://flowpay.network',
            'api_key' => 'sk_live_original',
            'webhook_secret' => 'secret_original',
        ]);

        $row = PaymentGatewaySetting::query()
            ->where('gateway', PaymentGatewaySetting::GATEWAY_FLOWPAY)
            ->first();

        $this->assertNotNull($row);
        $this->assertNotSame('sk_live_original', $row->getAttributes()['api_key_encrypted'] ?? null);
        $this->assertSame('sk_live_original', Crypt::decryptString($row->getAttributes()['api_key_encrypted']));
        $this->assertSame('secret_original', Crypt::decryptString($row->getAttributes()['webhook_secret_encrypted']));

        $service->update([
            'is_enabled' => true,
            'base_url' => 'https://flowpay.network',
            'api_key' => '',
            'webhook_secret' => '',
        ]);

        $this->assertSame('sk_live_original', $service->apiKey());
        $this->assertSame('secret_original', $service->webhookSecret());

        $service->update([
            'is_enabled' => true,
            'base_url' => 'https://flowpay.network',
            'api_key' => 'sk_live_replaced',
            'webhook_secret' => 'secret_replaced',
        ]);

        $this->assertSame('sk_live_replaced', $service->apiKey());
        $this->assertSame('secret_replaced', $service->webhookSecret());
    }

    public function test_webhook_paid_marks_payment_and_is_idempotent(): void
    {
        $payment = OrderPayment::query()->create([
            'order_number' => 'ORD-20261202-120000-111',
            'amount' => 1500,
            'payment_method' => OrderPayment::METHOD_CRYPTO_FLOWPAY,
            'provider' => OrderPayment::PROVIDER_FLOWPAY,
            'external_id' => 'chg_paid_1',
            'hosted_url' => 'https://flowpay.network/pay/chg_paid_1',
            'charge_amount' => 16.67,
            'charge_currency' => 'USD',
            'status' => OrderPaymentStatus::PENDING,
            'access_token_hash' => hash('sha256', 'token'),
        ]);

        Http::fake([
            'https://flowpay.network/v1/charges/chg_paid_1' => Http::response([
                'id' => 'chg_paid_1',
                'status' => 'paid',
                'pay_currency' => 'USDT_TRX',
                'pay_amount' => '16.670000',
            ], 200),
        ]);

        $payload = json_encode([
            'event' => 'invoice.paid',
            'charge_id' => 'chg_paid_1',
            'order_id' => $payment->order_number,
            'status' => 'paid',
            'amount' => 16.67,
            'currency' => 'USD',
            'pay_currency' => 'USDT_TRX',
            'pay_amount' => '16.670000',
        ], JSON_THROW_ON_ERROR);

        $signature = 'sha256='.hash_hmac('sha256', $payload, 'test_webhook_secret');

        $this->call(
            'POST',
            route('webhooks.flowpay'),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X-Webhook-Signature' => $signature,
            ],
            $payload
        )->assertOk();

        $this->assertSame(OrderPaymentStatus::PAID, $payment->fresh()->status);
        $this->assertNotNull($payment->fresh()->paid_at);

        $this->call(
            'POST',
            route('webhooks.flowpay'),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X-Webhook-Signature' => $signature,
            ],
            $payload
        )->assertOk();

        $this->assertSame(1, OrderPayment::query()->where('status', OrderPaymentStatus::PAID)->count());
    }

    public function test_webhook_rejects_invalid_signature(): void
    {
        $payload = json_encode([
            'event' => 'invoice.paid',
            'charge_id' => 'chg_x',
            'order_id' => 'ORD-1',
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
    }

    public function test_webhook_underpaid_and_expired(): void
    {
        $payment = OrderPayment::query()->create([
            'order_number' => 'ORD-20261202-120000-222',
            'amount' => 1500,
            'payment_method' => OrderPayment::METHOD_CRYPTO_FLOWPAY,
            'provider' => OrderPayment::PROVIDER_FLOWPAY,
            'external_id' => 'chg_under_1',
            'hosted_url' => 'https://flowpay.network/pay/chg_under_1',
            'charge_amount' => 16.67,
            'charge_currency' => 'USD',
            'status' => OrderPaymentStatus::PENDING,
            'access_token_hash' => hash('sha256', 'token'),
        ]);

        $underpaid = json_encode([
            'event' => 'invoice.underpaid',
            'charge_id' => 'chg_under_1',
            'order_id' => $payment->order_number,
            'status' => 'underpaid',
            'pay_currency' => 'USDT_TRX',
            'pay_amount' => '10.000000',
        ], JSON_THROW_ON_ERROR);

        $this->call(
            'POST',
            route('webhooks.flowpay'),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X-Webhook-Signature' => 'sha256='.hash_hmac('sha256', $underpaid, 'test_webhook_secret'),
            ],
            $underpaid
        )->assertOk();

        $this->assertSame(OrderPaymentStatus::UNDERPAID, $payment->fresh()->status);

        $expired = json_encode([
            'event' => 'invoice.expired',
            'charge_id' => 'chg_under_1',
            'order_id' => $payment->order_number,
            'status' => 'expired',
        ], JSON_THROW_ON_ERROR);

        $this->call(
            'POST',
            route('webhooks.flowpay'),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X-Webhook-Signature' => 'sha256='.hash_hmac('sha256', $expired, 'test_webhook_secret'),
            ],
            $expired
        )->assertOk();

        $this->assertSame(OrderPaymentStatus::EXPIRED, $payment->fresh()->status);
    }

    public function test_card_sbp_still_works(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        CheckoutPaymentMethod::query()->where('slug', 'card-sbp')->update([
            'recipient_name' => 'Test',
            'sbp_phone' => '+7999',
        ]);
        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();

        $response = $this->post(route('checkout.store'), $this->validMoscowCourierPayload([
            'payment_method' => 'card-sbp',
        ]));

        $payment = OrderPayment::query()->first();
        $this->assertNotNull($payment);
        $response->assertRedirect();
        $this->assertStringContainsString('/order/'.$payment->order_number.'/payment', (string) $response->headers->get('Location'));
    }

    private function configureFlowPay(): void
    {
        app(FlowPaySettingsService::class)->update([
            'is_enabled' => true,
            'base_url' => 'https://flowpay.network',
            'api_key' => 'sk_live_test',
            'webhook_secret' => 'test_webhook_secret',
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validMoscowCourierPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Иван',
            'city_scope' => CheckoutCityScope::MOSCOW,
            'delivery' => 'moscow-courier',
            'payment_method' => 'crypto-flowpay',
            'fields' => [
                'telegram' => '@ivan',
                'metro' => 'Киевская',
                'delivery_date' => '2026-12-10',
                'comment' => 'После 18:00',
            ],
        ], $overrides);
    }

    private function putVariantInCart(): void
    {
        $brand = Brand::query()->create(['name' => 'FlowPay Farm '.uniqid()]);
        $product = Product::query()->create([
            'brand_id' => $brand->id,
            'name' => 'FlowPay Strain '.uniqid(),
            'price' => 1500,
            'seed_type' => 'F',
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'FP-'.uniqid(),
            'package_size' => 5,
            'price' => 1500,
            'stock' => 10,
        ]);

        app(CartService::class)->add($variant, 1);
    }

    private function mockCheckoutSideEffects(): void
    {
        $excel = Mockery::mock(OrderExcelService::class);
        $excel->shouldReceive('save')->once()->andReturn('ORD-test.xlsx');
        $excel->shouldReceive('getFilePath')->andReturn(null);
        $this->app->instance(OrderExcelService::class, $excel);

        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('sendMessage')->andReturn(['status' => 200]);
        $telegram->shouldReceive('sendDocument')->andReturn(['status' => 200]);
        $this->app->instance(TelegramService::class, $telegram);
    }
}
