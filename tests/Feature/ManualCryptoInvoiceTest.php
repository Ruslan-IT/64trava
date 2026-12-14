<?php

namespace Tests\Feature;

use App\Exceptions\ExchangeRateException;
use App\Models\CheckoutPaymentMethod;
use App\Models\OrderPayment;
use App\Services\CryptoWalletSettingsService;
use App\Services\ExchangeRateService;
use App\Services\FlowPaySettingsService;
use App\Services\ManualCryptoInvoiceService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class ManualCryptoInvoiceTest extends TestCase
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

        app(CryptoWalletSettingsService::class)->forgetCache();
        app(FlowPaySettingsService::class)->forgetCache();

        app(FlowPaySettingsService::class)->update([
            'is_enabled' => true,
            'base_url' => 'https://flowpay.network',
            'api_key' => 'test-key',
            'fx_mode' => FlowPaySettingsService::FX_MODE_MANUAL,
            'fx_manual_rate' => 100,
            'fx_markup_percent' => 0,
        ]);

        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('sendMessage')->andReturn([
            'status' => 200,
            'body' => json_encode(['ok' => true]),
        ]);
        $this->app->instance(TelegramService::class, $telegram);
    }

    public function test_usdt_amount_uses_usd_rub_rate_and_two_decimals(): void
    {
        $this->configureWallets();

        $created = app(ManualCryptoInvoiceService::class)->create(
            'ORD-CRYPTO-USDT-1',
            1500,
            'usdt',
            $this->cryptoMethod(),
        );

        $payment = $created['payment']->fresh();

        $this->assertSame(OrderPayment::PROVIDER_MANUAL_CRYPTO, $payment->provider);
        $this->assertSame('USDT', $payment->pay_currency);
        $this->assertSame('15.00', $payment->pay_amount);
        $this->assertEqualsWithDelta(100.0, (float) $payment->fx_rate, 0.000001);
        $this->assertSame('TRC-20', $payment->payment_details['network']);
        $this->assertSame('TXYZopYRdj2D9XRtbG411XZZ3kM5VkAeBf', $payment->payment_details['wallet_address']);
        $this->assertFalse($payment->isFlowPay());
        $this->assertTrue($payment->isManualCrypto());
    }

    public function test_btc_amount_uses_usd_rub_and_manual_btc_usd_with_eight_decimals(): void
    {
        $this->configureWallets(btcUsd: 50000);

        $created = app(ManualCryptoInvoiceService::class)->create(
            'ORD-CRYPTO-BTC-1',
            10000,
            'btc',
            $this->cryptoMethod(),
        );

        $payment = $created['payment']->fresh();

        // 10000 RUB / 100 USD/RUB / 50000 BTC/USD = 0.002 BTC
        $this->assertSame('BTC', $payment->pay_currency);
        $this->assertSame('0.00200000', $payment->pay_amount);
        $this->assertEqualsWithDelta(50000.0, (float) $payment->payment_details['btc_usd_rate'], 0.000001);
        $this->assertSame('Bitcoin', $payment->payment_details['network']);
        $this->assertSame('bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4', $payment->payment_details['wallet_address']);
        $this->assertEqualsWithDelta(100.0, (float) $payment->charge_amount, 0.001);
        $this->assertSame('USD', $payment->charge_currency);
    }

    public function test_btc_rounding_keeps_eight_fraction_digits(): void
    {
        $this->configureWallets(btcUsd: 97500.25);

        app(FlowPaySettingsService::class)->update([
            'is_enabled' => true,
            'base_url' => 'https://flowpay.network',
            'api_key' => 'test-key',
            'fx_mode' => FlowPaySettingsService::FX_MODE_MANUAL,
            'fx_manual_rate' => 91.2345,
            'fx_markup_percent' => 0,
        ]);
        app(FlowPaySettingsService::class)->forgetCache();

        $created = app(ManualCryptoInvoiceService::class)->create(
            'ORD-CRYPTO-BTC-ROUND',
            12345.67,
            'btc',
            $this->cryptoMethod(),
        );

        $payment = $created['payment']->fresh();
        $expected = number_format(round((12345.67 / 91.2345) / 97500.25, 8), 8, '.', '');

        $this->assertSame($expected, $payment->pay_amount);
        $this->assertMatchesRegularExpression('/^\d+\.\d{8}$/', (string) $payment->pay_amount);
        $this->assertNotSame(number_format((float) $payment->pay_amount, 2, '.', ''), $payment->pay_amount);
    }

    public function test_invoice_rejects_when_btc_is_disabled_or_rate_missing(): void
    {
        app(CryptoWalletSettingsService::class)->update([
            'btc_enabled' => false,
            'usdt_enabled' => true,
            'btc_address' => 'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4',
            'usdt_address' => 'TXYZopYRdj2D9XRtbG411XZZ3kM5VkAeBf',
            'btc_usd_rate' => null,
        ]);

        $this->expectException(RuntimeException::class);

        app(ManualCryptoInvoiceService::class)->create(
            'ORD-CRYPTO-BTC-OFF',
            5000,
            'btc',
            $this->cryptoMethod(),
        );
    }

    public function test_invoice_rejects_when_usd_rub_rate_is_unavailable(): void
    {
        $this->configureWallets();

        $exchange = Mockery::mock(ExchangeRateService::class);
        $exchange->shouldReceive('rubToUsd')
            ->once()
            ->andThrow(ExchangeRateException::unavailable());
        $this->app->instance(ExchangeRateService::class, $exchange);

        $this->expectException(ExchangeRateException::class);

        app(ManualCryptoInvoiceService::class)->create(
            'ORD-CRYPTO-FX-FAIL',
            5000,
            'usdt',
            $this->cryptoMethod(),
        );
    }

    public function test_created_invoice_keeps_frozen_amount_after_settings_change(): void
    {
        $this->configureWallets(btcUsd: 50000);

        $created = app(ManualCryptoInvoiceService::class)->create(
            'ORD-CRYPTO-FREEZE',
            10000,
            'btc',
            $this->cryptoMethod(),
        );

        $paymentId = $created['payment']->id;

        app(CryptoWalletSettingsService::class)->update([
            'btc_enabled' => true,
            'usdt_enabled' => true,
            'btc_address' => '1BoatSLRHtKNngkdXEeobR76b53LETtpyT',
            'usdt_address' => 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t',
            'btc_usd_rate' => 999999,
        ]);

        app(FlowPaySettingsService::class)->update([
            'is_enabled' => true,
            'base_url' => 'https://flowpay.network',
            'api_key' => 'test-key',
            'fx_mode' => FlowPaySettingsService::FX_MODE_MANUAL,
            'fx_manual_rate' => 200,
            'fx_markup_percent' => 0,
        ]);
        app(FlowPaySettingsService::class)->forgetCache();
        app(CryptoWalletSettingsService::class)->forgetCache();

        $payment = OrderPayment::query()->findOrFail($paymentId);

        $this->assertSame('0.00200000', $payment->pay_amount);
        $this->assertEqualsWithDelta(50000.0, (float) $payment->payment_details['btc_usd_rate'], 0.000001);
        $this->assertSame('bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4', $payment->payment_details['wallet_address']);
        $this->assertEqualsWithDelta(100.0, (float) $payment->fx_rate, 0.000001);
        $this->assertNotNull($payment->fx_fetched_at);
        $this->assertNotSame('', (string) $payment->fx_source);
    }

    public function test_wallet_address_is_copied_into_payment_details(): void
    {
        $this->configureWallets();

        $usdt = app(ManualCryptoInvoiceService::class)->create(
            'ORD-CRYPTO-ADDR-USDT',
            2000,
            'usdt',
            $this->cryptoMethod(),
        )['payment'];

        $this->assertSame('TXYZopYRdj2D9XRtbG411XZZ3kM5VkAeBf', $usdt->payment_details['wallet_address']);
        $this->assertSame('TRC-20', $usdt->payment_details['network']);
        $this->assertSame('usdt', $usdt->payment_details['asset']);
    }

    private function configureWallets(float $btcUsd = 50000): void
    {
        app(CryptoWalletSettingsService::class)->update([
            'btc_enabled' => true,
            'usdt_enabled' => true,
            'btc_address' => 'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4',
            'usdt_address' => 'TXYZopYRdj2D9XRtbG411XZZ3kM5VkAeBf',
            'btc_usd_rate' => $btcUsd,
        ]);
    }

    private function cryptoMethod(): CheckoutPaymentMethod
    {
        return CheckoutPaymentMethod::query()->updateOrCreate(
            ['slug' => OrderPayment::METHOD_CRYPTO],
            [
                'name' => 'Криптовалюта BTC / USDT TRC20',
                'description' => 'Оплата в BTC или USDT (TRC20).',
                'is_active' => true,
                'sort_order' => 3,
            ]
        );
    }
}
