<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\CheckoutDeliveryMethod;
use App\Models\CheckoutPaymentMethod;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CartService;
use App\Services\CryptoWalletSettingsService;
use App\Services\FlowPaySettingsService;
use App\Services\ManualCryptoInvoiceService;
use App\Services\OrderExcelService;
use App\Services\TelegramService;
use App\Support\CheckoutCityScope;
use App\Support\CryptoPaymentQr;
use App\Support\OrderPaymentStatus;
use Database\Seeders\CheckoutSettingsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class ManualCryptoCheckoutTest extends TestCase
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
            '--path' => 'database/migrations/2026_12_17_170000_create_package_weight_settings_and_product_weight_columns.php',
            '--force' => true,
        ]);
        $this->artisan('migrate', [
            '--path' => 'database/migrations/2026_12_17_200000_add_pochta_tariff_settings.php',
            '--force' => true,
        ]);

        app(CryptoWalletSettingsService::class)->forgetCache();
        app(FlowPaySettingsService::class)->forgetCache();

        app(FlowPaySettingsService::class)->update([
            'is_enabled' => false,
            'base_url' => 'https://flowpay.network',
            'api_key' => 'test-key',
            'fx_mode' => FlowPaySettingsService::FX_MODE_MANUAL,
            'fx_manual_rate' => 100,
            'fx_markup_percent' => 0,
        ]);
    }

    public function test_checkout_shows_btc_and_usdt_when_enabled(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->configureWallets(btc: true, usdt: true);

        Livewire::test(\App\Livewire\CheckoutOptions::class)
            ->set('selectedCityScope', CheckoutCityScope::MOSCOW)
            ->set('selectedDeliverySlug', 'moscow-courier')
            ->assertSee('Bitcoin (BTC)')
            ->assertSee('USDT TRC-20');
    }

    public function test_checkout_hides_disabled_crypto_methods(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->configureWallets(btc: false, usdt: true);

        $slugs = Livewire::test(\App\Livewire\CheckoutOptions::class)
            ->set('selectedCityScope', CheckoutCityScope::MOSCOW)
            ->set('selectedDeliverySlug', 'moscow-courier')
            ->instance()
            ->availablePayments()
            ->pluck('slug')
            ->all();

        $this->assertContains(OrderPayment::METHOD_CRYPTO_USDT, $slugs);
        $this->assertNotContains(OrderPayment::METHOD_CRYPTO_BTC, $slugs);
    }

    public function test_unconfigured_wallets_hide_btc_and_usdt_for_every_delivery(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        app(CryptoWalletSettingsService::class)->forgetCache();

        $this->assertFalse(app(CryptoWalletSettingsService::class)->canAcceptBtc());
        $this->assertFalse(app(CryptoWalletSettingsService::class)->canAcceptUsdt());

        foreach ($this->deliveryFixtures() as $fixture) {
            $slugs = Livewire::test(\App\Livewire\CheckoutOptions::class)
                ->set('selectedCityScope', $fixture['city'])
                ->set('selectedDeliverySlug', $fixture['slug'])
                ->instance()
                ->availablePayments()
                ->pluck('slug')
                ->all();

            $this->assertNotContains(OrderPayment::METHOD_CRYPTO_BTC, $slugs, $fixture['slug']);
            $this->assertNotContains(OrderPayment::METHOD_CRYPTO_USDT, $slugs, $fixture['slug']);
            $this->assertContains('card-sbp', $slugs, $fixture['slug']);
        }
    }

    public function test_configured_wallets_show_btc_and_usdt_for_every_delivery(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->configureWallets(btc: true, usdt: true);

        foreach ($this->deliveryFixtures() as $fixture) {
            $slugs = Livewire::test(\App\Livewire\CheckoutOptions::class)
                ->set('selectedCityScope', $fixture['city'])
                ->set('selectedDeliverySlug', $fixture['slug'])
                ->instance()
                ->availablePayments()
                ->pluck('slug')
                ->all();

            $this->assertContains(OrderPayment::METHOD_CRYPTO_BTC, $slugs, $fixture['slug']);
            $this->assertContains(OrderPayment::METHOD_CRYPTO_USDT, $slugs, $fixture['slug']);
            $this->assertContains('card-sbp', $slugs, $fixture['slug']);
            $this->assertNotContains('crypto', $slugs, $fixture['slug']);
        }

        $this->assertSame(
            CheckoutDeliveryMethod::query()->where('is_active', true)->count(),
            count($this->deliveryFixtures()),
        );
    }

    public function test_checkout_creates_btc_invoice_and_opens_payment_page(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->configureWallets(btc: true, usdt: true);
        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();

        $response = $this->post(route('checkout.store'), $this->validPayload([
            'payment_method' => OrderPayment::METHOD_CRYPTO_BTC,
        ]));

        $payment = OrderPayment::query()->latest('id')->first();
        $this->assertNotNull($payment);
        $this->assertSame(OrderPayment::PROVIDER_MANUAL_CRYPTO, $payment->provider);
        $this->assertSame('BTC', $payment->pay_currency);
        // 1500 RUB / 100 USD/RUB / 50000 BTC/USD
        $this->assertSame('0.00030000', $payment->pay_amount);

        $response->assertRedirect();
        $this->assertStringContainsString('/crypto-payment', (string) $response->headers->get('Location'));
        $this->assertStringContainsString('token=', (string) $response->headers->get('Location'));
    }

    public function test_checkout_creates_usdt_invoice(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->configureWallets(btc: true, usdt: true);
        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();

        $this->post(route('checkout.store'), $this->validPayload([
            'payment_method' => OrderPayment::METHOD_CRYPTO_USDT,
        ]))->assertRedirect();

        $payment = OrderPayment::query()->latest('id')->first();
        $this->assertSame('USDT', $payment->pay_currency);
        $this->assertSame('15.00', $payment->pay_amount);
        $this->assertSame('TRC-20', $payment->payment_details['network']);
    }

    public function test_create_or_reuse_does_not_recalculate_existing_invoice(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->configureWallets(btc: true, usdt: true, btcUsd: 50000);

        $method = CheckoutPaymentMethod::query()->where('slug', OrderPayment::METHOD_CRYPTO_BTC)->firstOrFail();
        $first = app(ManualCryptoInvoiceService::class)->createOrReuse(
            'ORD-20261214-010101-111',
            10000,
            'btc',
            $method,
        );

        app(CryptoWalletSettingsService::class)->update([
            'btc_enabled' => true,
            'usdt_enabled' => true,
            'btc_address' => '1BoatSLRHtKNngkdXEeobR76b53LETtpyT',
            'usdt_address' => 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t',
            'btc_usd_rate' => 999999,
        ]);

        $second = app(ManualCryptoInvoiceService::class)->createOrReuse(
            'ORD-20261214-010101-111',
            10000,
            'btc',
            $method,
        );

        $this->assertSame($first['payment']->id, $second['payment']->id);
        $this->assertSame('0.00200000', $second['payment']->fresh()->pay_amount);
        $this->assertSame(
            'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4',
            $second['payment']->fresh()->payment_details['wallet_address']
        );
        $this->assertNotSame($first['token'], $second['token']);
    }

    public function test_crypto_payment_page_requires_valid_token(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->configureWallets(btc: true, usdt: true);

        $method = CheckoutPaymentMethod::query()->where('slug', OrderPayment::METHOD_CRYPTO_USDT)->firstOrFail();
        $created = app(ManualCryptoInvoiceService::class)->create(
            'ORD-20261214-020202-222',
            2000,
            'usdt',
            $method,
        );

        $this->get(route('order.crypto-payment', [
            'orderNumber' => $created['payment']->order_number,
        ]))->assertForbidden();

        $this->get(route('order.crypto-payment', [
            'orderNumber' => $created['payment']->order_number,
            'token' => 'wrong-token',
        ]))->assertForbidden();

        $this->get(route('order.crypto-payment', [
            'orderNumber' => $created['payment']->order_number,
            'token' => $created['token'],
        ]))
            ->assertOk()
            ->assertSee($created['payment']->order_number)
            ->assertSee('20.00')
            ->assertSee('TXYZopYRdj2D9XRtbG411XZZ3kM5VkAeBf', false)
            ->assertSee('Сумма в криптовалюте рассчитана по текущему курсу на момент создания счёта.')
            ->assertSee('TRON (TRC-20)');
    }

    public function test_payment_page_keeps_frozen_address_after_settings_change(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->configureWallets(btc: true, usdt: true);

        $method = CheckoutPaymentMethod::query()->where('slug', OrderPayment::METHOD_CRYPTO_BTC)->firstOrFail();
        $created = app(ManualCryptoInvoiceService::class)->create(
            'ORD-20261214-030303-333',
            10000,
            'btc',
            $method,
        );

        app(CryptoWalletSettingsService::class)->update([
            'btc_enabled' => true,
            'usdt_enabled' => true,
            'btc_address' => '1BoatSLRHtKNngkdXEeobR76b53LETtpyT',
            'usdt_address' => 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t',
            'btc_usd_rate' => 50000,
        ]);

        $this->get(route('order.crypto-payment', [
            'orderNumber' => $created['payment']->order_number,
            'token' => $created['token'],
        ]))
            ->assertOk()
            ->assertSee('bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4', false)
            ->assertDontSee('1BoatSLRHtKNngkdXEeobR76b53LETtpyT', false)
            ->assertSee('0.00200000');
    }

    public function test_qr_payload_matches_invoice_amount_and_address(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->configureWallets(btc: true, usdt: true);

        $method = CheckoutPaymentMethod::query()->where('slug', OrderPayment::METHOD_CRYPTO_BTC)->firstOrFail();
        $created = app(ManualCryptoInvoiceService::class)->create(
            'ORD-20261214-040404-444',
            10000,
            'btc',
            $method,
        );

        $payload = CryptoPaymentQr::payload($created['payment']);
        $this->assertSame(
            'bitcoin:bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4?amount=0.00200000',
            $payload
        );
        $this->assertStringStartsWith('data:image/svg+xml;base64,', CryptoPaymentQr::dataUri($created['payment']));
    }

    public function test_status_endpoint_reflects_paid_and_rejected(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->configureWallets(btc: true, usdt: true);

        $method = CheckoutPaymentMethod::query()->where('slug', OrderPayment::METHOD_CRYPTO_USDT)->firstOrFail();
        $created = app(ManualCryptoInvoiceService::class)->create(
            'ORD-20261214-050505-555',
            1500,
            'usdt',
            $method,
        );

        $this->getJson(route('order.crypto-payment.status', [
            'orderNumber' => $created['payment']->order_number,
            'token' => $created['token'],
        ]))
            ->assertOk()
            ->assertJson([
                'status' => OrderPaymentStatus::PENDING,
                'is_paid' => false,
                'is_rejected' => false,
            ]);

        $created['payment']->markPaid();

        $this->getJson(route('order.crypto-payment.status', [
            'orderNumber' => $created['payment']->order_number,
            'token' => $created['token'],
        ]))
            ->assertOk()
            ->assertJson([
                'status' => OrderPaymentStatus::PAID,
                'is_paid' => true,
            ]);

        $created['payment']->forceFill([
            'status' => OrderPaymentStatus::PENDING,
            'paid_at' => null,
        ])->save();
        $created['payment']->markRejected('Неверная сеть');

        $this->get(route('order.crypto-payment', [
            'orderNumber' => $created['payment']->order_number,
            'token' => $created['token'],
        ]))
            ->assertOk()
            ->assertSee('Оплата отклонена')
            ->assertSee('Неверная сеть');
    }

    private function configureWallets(bool $btc = true, bool $usdt = true, float $btcUsd = 50000): void
    {
        app(CryptoWalletSettingsService::class)->update([
            'btc_enabled' => $btc,
            'usdt_enabled' => $usdt,
            'btc_address' => 'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4',
            'usdt_address' => 'TXYZopYRdj2D9XRtbG411XZZ3kM5VkAeBf',
            'btc_usd_rate' => $btcUsd,
        ]);
    }

    /**
     * @return list<array{slug: string, city: string}>
     */
    private function deliveryFixtures(): array
    {
        return [
            ['slug' => 'moscow-courier', 'city' => CheckoutCityScope::MOSCOW],
            ['slug' => 'spb-courier', 'city' => CheckoutCityScope::SAINT_PETERSBURG],
            ['slug' => 'tk-courier-address', 'city' => CheckoutCityScope::OTHER],
            ['slug' => 'tk-pickup', 'city' => CheckoutCityScope::OTHER],
            ['slug' => 'russian-post', 'city' => CheckoutCityScope::OTHER],
        ];
    }

    private function putVariantInCart(): void
    {
        $brand = Brand::query()->create(['name' => 'Crypto Farm '.uniqid()]);
        $product = Product::query()->create([
            'brand_id' => $brand->id,
            'name' => 'Crypto Strain '.uniqid(),
            'price' => 1500,
            'seed_type' => 'F',
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'CRP-'.uniqid(),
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

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Иван',
            'city_scope' => CheckoutCityScope::MOSCOW,
            'delivery' => 'moscow-courier',
            'payment_method' => OrderPayment::METHOD_CRYPTO_USDT,
            'fields' => [
                'email' => 'ivan@example.com',
                'phone' => '+79991112233',
            ],
        ], $overrides);
    }
}
