<?php

namespace Tests\Feature;

use App\Mail\OrderCreatedCustomerMail;
use App\Mail\OrderCreatedManagerMail;
use App\Mail\OrderPaymentConfirmed;
use App\Models\Brand;
use App\Models\CheckoutPaymentMethod;
use App\Models\OrderMailDispatch;
use App\Models\OrderNotificationSetting;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\CartService;
use App\Services\OrderExcelService;
use App\Services\OrderPaymentActionService;
use App\Services\TelegramService;
use App\Support\CheckoutCityScope;
use App\Support\OrderPaymentStatus;
use Database\Seeders\CheckoutSettingsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\TestCase;

class OrderCreatedMailTest extends TestCase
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

        $this->artisan('migrate', [
            '--path' => 'database/migrations/2026_12_17_150000_create_order_notification_tables.php',
            '--force' => true,
        ]);
        $this->artisan('migrate', [
            '--path' => 'database/migrations/2026_12_17_170000_create_package_weight_settings_and_product_weight_columns.php',
            '--force' => true,
        ]);
        $this->artisan('migrate', [
            '--path' => 'database/migrations/2026_12_17_200000_add_pochta_tariff_settings.php',
            '--force' => true,
        ]);

        \App\Models\PackageWeightSetting::current()->update([
            'origin_postal_code' => '101000',
            'domestic_object_code' => '4030',
            'international_object_code' => '4031',
            'average_seed_weight_g' => '0.02',
            'postal_packaging_weight_g' => '10',
        ]);
    }

    public function test_customer_receives_order_created_mail(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();
        Mail::fake();

        $response = $this->post(route('checkout.store'), $this->cashPayload());

        $response->assertRedirect(route('order.success'));
        Mail::assertSent(OrderCreatedCustomerMail::class, function (OrderCreatedCustomerMail $mail) {
            return $mail->hasTo('ivan@example.com')
                && ($mail->payload['order_number'] ?? '') !== ''
                && str_contains((string) $mail->envelope()->subject, $mail->payload['order_number'])
                && count($mail->payload['items'] ?? []) >= 1
                && (float) ($mail->payload['total'] ?? 0) === 1500.0
                && ($mail->payload['payment']['payment_method_slug'] ?? '') === 'cash';
        });
        Mail::assertNotSent(OrderCreatedManagerMail::class);
    }

    public function test_manager_receives_mail_when_email_configured(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        OrderNotificationSetting::current()->update(['manager_email' => 'manager@example.com']);
        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();
        Mail::fake();

        $this->post(route('checkout.store'), $this->cashPayload());

        Mail::assertSent(OrderCreatedCustomerMail::class);
        Mail::assertSent(OrderCreatedManagerMail::class, function (OrderCreatedManagerMail $mail) {
            return $mail->hasTo('manager@example.com')
                && filled($mail->payload['admin_url'] ?? null);
        });
    }

    public function test_manager_mail_failure_does_not_block_customer_mail(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        OrderNotificationSetting::current()->update(['manager_email' => 'manager@example.com']);
        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();

        Mail::shouldReceive('to')
            ->once()
            ->with('ivan@example.com')
            ->andReturnSelf();
        Mail::shouldReceive('send')
            ->once()
            ->with(Mockery::type(OrderCreatedCustomerMail::class))
            ->andReturnNull();
        Mail::shouldReceive('to')
            ->once()
            ->with('manager@example.com')
            ->andReturnSelf();
        Mail::shouldReceive('send')
            ->once()
            ->with(Mockery::type(OrderCreatedManagerMail::class))
            ->andThrow(new \RuntimeException('SMTP down'));

        $response = $this->post(route('checkout.store'), $this->cashPayload());
        $response->assertRedirect(route('order.success'));
        $this->assertNotEmpty(session('order_success'));
    }

    public function test_duplicate_success_refresh_does_not_resend_mails(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        OrderNotificationSetting::current()->update(['manager_email' => 'manager@example.com']);
        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();
        Mail::fake();

        $this->post(route('checkout.store'), $this->cashPayload());
        $orderNumber = session('order_success')['number'];

        Mail::assertSent(OrderCreatedCustomerMail::class, 1);
        Mail::assertSent(OrderCreatedManagerMail::class, 1);

        app(\App\Services\OrderCreatedMailService::class)->sendForCreatedOrder(
            orderData: session('order_success'),
            payment: null,
            paymentAccessToken: null,
            flowPayHostedUrl: null,
            manualCryptoRedirect: false,
            paymentMethod: CheckoutPaymentMethod::query()->where('slug', 'cash')->first(),
        );

        Mail::assertSent(OrderCreatedCustomerMail::class, 1);
        Mail::assertSent(OrderCreatedManagerMail::class, 1);
        $this->assertSame(1, OrderMailDispatch::query()
            ->where('order_number', $orderNumber)
            ->where('recipient_type', OrderMailDispatch::TYPE_CUSTOMER)
            ->where('status', OrderMailDispatch::STATUS_SENT)
            ->count());
    }

    public function test_sbp_mail_contains_requisites_and_payment_link(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();
        Mail::fake();

        $method = CheckoutPaymentMethod::query()->where('slug', 'card-sbp')->firstOrFail();
        $method->update([
            'recipient_name' => 'Иван Иванов',
            'sbp_phone' => '+79990001122',
            'card_number' => '4111111111111111',
            'bank_name' => 'ТестБанк',
            'details' => 'Переведите точную сумму заказа.',
        ]);

        Http::fake([
            'tariff.pochta.ru/*' => Http::response(['paynds' => 39000], 200),
        ]);

        $response = $this->post(route('checkout.store'), [
            'name' => 'Иван',
            'city_scope' => CheckoutCityScope::OTHER,
            'custom_city' => 'Казань',
            'delivery' => 'russian-post',
            'payment_method' => 'card-sbp',
            'fields' => [
                'email' => 'ivan@example.com',
                'postal_code' => '420000',
                'recipient_name' => 'Иван Иванов',
                'recipient_phone' => '+79990001122',
            ],
        ]);

        $response->assertRedirect();
        Mail::assertSent(OrderCreatedCustomerMail::class, function (OrderCreatedCustomerMail $mail) {
            $payment = $mail->payload['payment'] ?? [];
            $labels = collect($payment['fields'] ?? [])->pluck('label')->all();

            return ($payment['payment_method_slug'] ?? '') === 'card-sbp'
                && in_array('Телефон СБП', $labels, true)
                && filled($payment['action_url'] ?? null)
                && str_contains((string) $payment['action_url'], '/payment')
                && (float) ($mail->payload['delivery'] ?? 0) === 390.0
                && (float) ($mail->payload['total'] ?? 0) === 1890.0;
        });
    }

    public function test_btc_mail_uses_invoice_snapshot(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        Mail::fake();

        $method = CheckoutPaymentMethod::query()->firstOrCreate(
            ['slug' => OrderPayment::METHOD_CRYPTO_BTC],
            ['name' => 'Bitcoin', 'is_active' => true, 'sort_order' => 50]
        );

        $created = OrderPayment::createManualCryptoPending(
            orderNumber: 'ORD-TEST-BTC-1',
            amountRub: 1500,
            method: $method,
            invoice: [
                'pay_currency' => 'BTC',
                'pay_amount' => '0.00123456',
                'amount_usd' => 15.0,
                'fx_rate' => 100.0,
                'fx_base_rate' => 100.0,
                'fx_markup_percent' => 0,
                'fx_source' => 'test',
                'fx_fetched_at' => now(),
                'btc_usd_rate' => 90000,
                'network' => 'bitcoin',
                'wallet_address' => 'bc1qtestaddressxxxxxxxxxxxxxxxxxxxx',
                'asset' => 'btc',
            ],
        );

        app(\App\Services\OrderCreatedMailService::class)->sendForCreatedOrder(
            orderData: [
                'number' => 'ORD-TEST-BTC-1',
                'created_at' => now()->format('d.m.Y H:i:s'),
                'name' => 'Иван',
                'email' => 'ivan@example.com',
                'phone' => '',
                'city' => 'Москва',
                'address' => '',
                'comment' => '',
                'payment_method' => 'Bitcoin',
                'payment_slug' => OrderPayment::METHOD_CRYPTO_BTC,
                'delivery_method' => 'Курьер',
                'items' => [[
                    'product_name' => 'Test',
                    'variant_name' => '5',
                    'manufacturer' => '',
                    'quantity' => 1,
                    'price' => 1500,
                    'total' => 1500,
                ]],
                'bonuses' => [],
                'subtotal' => 1500,
                'discount' => 0,
                'delivery' => 0,
                'total' => 1500,
                'promo_code' => '',
                'extra_fields' => [],
                'country' => 'Россия',
                'region' => '',
                'city_name' => 'Москва',
            ],
            payment: $created['payment'],
            paymentAccessToken: $created['token'],
            flowPayHostedUrl: null,
            manualCryptoRedirect: true,
            paymentMethod: $method,
        );

        Mail::assertSent(OrderCreatedCustomerMail::class, function (OrderCreatedCustomerMail $mail) {
            $fields = collect($mail->payload['payment']['fields'] ?? []);
            $values = $fields->pluck('value')->implode(' ');

            return str_contains($values, 'bc1qtestaddress')
                && str_contains($values, '0.00123456 BTC')
                && str_contains($values, 'Bitcoin')
                && ! str_contains($values, 'TRC-20')
                && filled($mail->payload['payment']['action_url'] ?? null);
        });
    }

    public function test_usdt_mail_mentions_trc20_network(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        Mail::fake();

        $method = CheckoutPaymentMethod::query()->firstOrCreate(
            ['slug' => OrderPayment::METHOD_CRYPTO_USDT],
            ['name' => 'USDT TRC-20', 'is_active' => true, 'sort_order' => 51]
        );

        $created = OrderPayment::createManualCryptoPending(
            orderNumber: 'ORD-TEST-USDT-1',
            amountRub: 1500,
            method: $method,
            invoice: [
                'pay_currency' => 'USDT',
                'pay_amount' => '18.500000',
                'amount_usd' => 18.5,
                'fx_rate' => 80.0,
                'fx_base_rate' => 80.0,
                'fx_markup_percent' => 0,
                'fx_source' => 'test',
                'fx_fetched_at' => now(),
                'network' => 'trc20',
                'wallet_address' => 'TTestUsdtAddressXXXXXXXXXXXXXXXXX',
                'asset' => 'usdt',
            ],
        );

        app(\App\Services\OrderCreatedMailService::class)->sendForCreatedOrder(
            orderData: [
                'number' => 'ORD-TEST-USDT-1',
                'created_at' => now()->format('d.m.Y H:i:s'),
                'name' => 'Иван',
                'email' => 'ivan@example.com',
                'phone' => '',
                'city' => 'Москва',
                'address' => '',
                'comment' => '',
                'payment_method' => 'USDT TRC-20',
                'payment_slug' => OrderPayment::METHOD_CRYPTO_USDT,
                'delivery_method' => 'Курьер',
                'items' => [[
                    'product_name' => 'Test',
                    'variant_name' => '',
                    'manufacturer' => '',
                    'quantity' => 1,
                    'price' => 1500,
                    'total' => 1500,
                ]],
                'bonuses' => [],
                'subtotal' => 1500,
                'discount' => 0,
                'delivery' => 0,
                'total' => 1500,
                'promo_code' => '',
                'extra_fields' => [],
                'country' => '',
                'region' => '',
                'city_name' => '',
            ],
            payment: $created['payment'],
            paymentAccessToken: $created['token'],
            flowPayHostedUrl: null,
            manualCryptoRedirect: true,
            paymentMethod: $method,
        );

        Mail::assertSent(OrderCreatedCustomerMail::class, function (OrderCreatedCustomerMail $mail) {
            $payment = $mail->payload['payment'] ?? [];
            $blob = json_encode($payment, JSON_UNESCAPED_UNICODE);

            return str_contains($blob, 'TRC-20')
                && str_contains($blob, 'TTestUsdtAddress')
                && str_contains($blob, '18.500000 USDT')
                && ! str_contains($blob, 'Bitcoin');
        });
    }

    public function test_payment_confirmation_mail_still_works(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        config(['app.name' => 'TestBrand']);
        Mail::fake();

        $excel = Mockery::mock(OrderExcelService::class);
        $excel->shouldReceive('find')->andReturn([
            'order_number' => 'ORD-PAY-1',
            'email' => 'buyer@example.com',
        ]);
        $this->app->instance(OrderExcelService::class, $excel);

        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('sendMessage')->andReturn(['status' => 200, 'body' => '{"ok":true}']);
        $this->app->instance(TelegramService::class, $telegram);

        $payment = OrderPayment::query()->create([
            'order_number' => 'ORD-PAY-1',
            'amount' => 1000,
            'payment_method' => 'btc',
            'provider' => OrderPayment::PROVIDER_MANUAL_CRYPTO,
            'status' => OrderPaymentStatus::PENDING,
            'access_token_hash' => hash('sha256', 'token'),
            'payment_details' => [
                'network' => 'Bitcoin',
                'address' => 'bc1qtest',
                'amount_crypto' => '0.001',
            ],
        ]);

        $admin = User::factory()->create();
        app(OrderPaymentActionService::class)->confirm($payment, $admin);

        Mail::assertSent(OrderPaymentConfirmed::class, function (OrderPaymentConfirmed $mail) {
            return str_contains((string) $mail->envelope()->subject, 'TestBrand');
        });
    }

    public function test_site_name_comes_from_app_name_config(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        OrderNotificationSetting::current()->update(['manager_email' => 'manager@example.com']);
        config([
            'app.name' => 'TestBrand',
            'mail.from.name' => 'TestBrand',
        ]);
        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();
        Mail::fake();

        $this->post(route('checkout.store'), $this->cashPayload());

        Mail::assertSent(OrderCreatedCustomerMail::class, function (OrderCreatedCustomerMail $mail) {
            $html = $mail->render();

            return str_contains((string) $mail->envelope()->subject, 'TestBrand')
                && str_contains($html, 'TestBrand')
                && ! str_contains($html, '64trava')
                && ! str_contains($html, 'Dutch Seeds');
        });

        Mail::assertSent(OrderCreatedManagerMail::class, function (OrderCreatedManagerMail $mail) {
            return str_contains((string) $mail->envelope()->subject, 'TestBrand')
                && str_contains($mail->render(), 'TestBrand');
        });

        $this->assertSame('TestBrand', config('mail.from.name'));
    }

    /**
     * @return array<string, mixed>
     */
    private function cashPayload(): array
    {
        return [
            'name' => 'Иван',
            'city_scope' => CheckoutCityScope::MOSCOW,
            'delivery' => 'moscow-courier',
            'payment_method' => 'cash',
            'fields' => [
                'email' => 'ivan@example.com',
            ],
        ];
    }

    private function putVariantInCart(): void
    {
        $brand = Brand::query()->create(['name' => 'Mail Farm '.uniqid()]);
        $product = Product::query()->create([
            'brand_id' => $brand->id,
            'name' => 'Mail Strain '.uniqid(),
            'price' => 1500,
            'seed_type' => 'F',
            'unit_packaging_weight_g' => '2',
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'MAIL-'.uniqid(),
            'package_size' => 5,
            'price' => 1500,
            'stock' => 10,
        ]);

        app(CartService::class)->add($variant, 1);
    }

    private function mockCheckoutSideEffects(): void
    {
        $excel = Mockery::mock(OrderExcelService::class);
        $excel->shouldReceive('save')->andReturn('ORD-mail.xlsx');
        $excel->shouldReceive('getFilePath')->andReturn(null);
        $this->app->instance(OrderExcelService::class, $excel);

        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('sendMessage')->andReturn(['status' => 200]);
        $telegram->shouldReceive('sendDocument')->andReturn(['status' => 200]);
        $this->app->instance(TelegramService::class, $telegram);
    }
}
