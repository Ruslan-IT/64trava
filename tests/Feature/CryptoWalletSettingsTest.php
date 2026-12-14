<?php

namespace Tests\Feature;

use App\Models\PaymentGatewaySetting;
use App\Services\CryptoWalletSettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class CryptoWalletSettingsTest extends TestCase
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
    }

    public function test_settings_persist_and_reload(): void
    {
        $service = app(CryptoWalletSettingsService::class);

        $service->update([
            'btc_enabled' => true,
            'usdt_enabled' => true,
            'btc_address' => 'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4',
            'usdt_address' => 'TXYZopYRdj2D9XRtbG411XZZ3kM5VkAeBf',
            'btc_usd_rate' => 97500.25,
        ]);

        $service->forgetCache();
        $loaded = $service->publicSettings();

        $this->assertTrue($loaded['btc_enabled']);
        $this->assertTrue($loaded['usdt_enabled']);
        $this->assertSame('bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4', $loaded['btc_address']);
        $this->assertSame('TXYZopYRdj2D9XRtbG411XZZ3kM5VkAeBf', $loaded['usdt_address']);
        $this->assertSame(97500.25, $loaded['btc_usd_rate']);
        $this->assertTrue($service->canAcceptBtc());
        $this->assertTrue($service->canAcceptUsdt());

        $row = PaymentGatewaySetting::query()
            ->where('gateway', PaymentGatewaySetting::GATEWAY_MANUAL_CRYPTO)
            ->first();

        $this->assertNotNull($row);
        $this->assertTrue($row->is_enabled);
        $this->assertNull($row->api_key_encrypted);
        $this->assertNull($row->webhook_secret_encrypted);
    }

    public function test_enabled_btc_requires_valid_address_and_rate(): void
    {
        $service = app(CryptoWalletSettingsService::class);

        $this->expectException(\RuntimeException::class);

        $service->update([
            'btc_enabled' => true,
            'usdt_enabled' => false,
            'btc_address' => 'not-a-btc-address',
            'usdt_address' => '',
            'btc_usd_rate' => 100000,
        ]);
    }

    public function test_invalid_tron_address_is_rejected(): void
    {
        $service = app(CryptoWalletSettingsService::class);

        $this->expectException(\RuntimeException::class);

        $service->update([
            'btc_enabled' => false,
            'usdt_enabled' => true,
            'btc_address' => '',
            'usdt_address' => '0x1234567890abcdef1234567890abcdef12345678',
            'btc_usd_rate' => null,
        ]);
    }

    public function test_disabled_assets_cannot_create_invoices(): void
    {
        $service = app(CryptoWalletSettingsService::class);

        $service->update([
            'btc_enabled' => false,
            'usdt_enabled' => false,
            'btc_address' => '1BoatSLRHtKNngkdXEeobR76b53LETtpyT',
            'usdt_address' => 'TXYZopYRdj2D9XRtbG411XZZ3kM5VkAeBf',
            'btc_usd_rate' => 90000,
        ]);

        $this->assertFalse($service->canAcceptBtc());
        $this->assertFalse($service->canAcceptUsdt());
        $this->assertSame('Приём BTC временно отключён.', $service->unavailableReason('btc'));
        $this->assertSame('Приём USDT TRC-20 временно отключён.', $service->unavailableReason('usdt'));
    }

    public function test_legacy_and_p2sh_btc_addresses_are_accepted(): void
    {
        $service = app(CryptoWalletSettingsService::class);

        $this->assertTrue($service->isValidBtcAddress('1BoatSLRHtKNngkdXEeobR76b53LETtpyT'));
        $this->assertTrue($service->isValidBtcAddress('3EktnHQD7RiAE6uzMj2ZifT9YgRrkSgzQX'));
        $this->assertTrue($service->isValidBtcAddress('bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4'));
        $this->assertFalse($service->isValidBtcAddress('3J98t1WpEZ73CNmYviecrnyiWrnqRhWNLy'));
        $this->assertFalse($service->isValidBtcAddress('bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t5'));
        $this->assertFalse($service->isValidBtcAddress(''));
        $this->assertFalse($service->isValidBtcAddress('ltc1qexample'));
        $this->assertTrue($service->isValidUsdtTrc20Address('TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t'));
        $this->assertFalse($service->isValidUsdtTrc20Address('T9yD14Nj9j7xAB4dbGeiX9h8unkKHxuWwbX'));
        $this->assertFalse($service->isValidUsdtTrc20Address('bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4'));
    }

    public function test_filled_btc_rate_must_be_positive_even_when_btc_is_disabled(): void
    {
        $service = app(CryptoWalletSettingsService::class);
        $base = [
            'btc_enabled' => false,
            'usdt_enabled' => false,
            'btc_address' => '',
            'usdt_address' => '',
        ];

        foreach (['abc', '1abc', '0', '-10', INF] as $rate) {
            try {
                $service->update($base + ['btc_usd_rate' => $rate]);
                $this->fail('Курс должен быть отклонён: '.var_export($rate, true));
            } catch (\RuntimeException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        }

        $service->update($base + ['btc_usd_rate' => '97500.25']);

        $this->assertSame(97500.25, $service->publicSettings()['btc_usd_rate']);
        $this->assertFalse($service->canAcceptBtc());
    }
}
