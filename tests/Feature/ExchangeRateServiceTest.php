<?php

namespace Tests\Feature;

use App\Exceptions\ExchangeRateException;
use App\Services\ExchangeRateService;
use App\Services\FlowPaySettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExchangeRateServiceTest extends TestCase
{
    use DatabaseTransactions;

    private string $storageRelative = 'exchange/testing_usd_cbr.json';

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

        config([
            'exchange.cbr_url' => 'https://www.cbr-xml-daily.ru/daily_json.js',
            'exchange.timeout' => 2,
            'exchange.attempts' => 2,
            'exchange.retry_sleep_ms' => 0,
            'exchange.max_stale_hours' => 48,
            'exchange.storage_relative' => $this->storageRelative,
        ]);

        $path = storage_path('app/'.$this->storageRelative);

        if (is_file($path)) {
            unlink($path);
        }

        app(FlowPaySettingsService::class)->forgetCache();
        app(FlowPaySettingsService::class)->update([
            'is_enabled' => true,
            'base_url' => 'https://flowpay.network',
            'api_key' => 'sk_test_fx',
            'webhook_secret' => 'whsec_test',
            'fx_mode' => FlowPaySettingsService::FX_MODE_AUTO,
            'fx_manual_rate' => null,
            'fx_markup_percent' => 0,
            'fx_max_stale_hours' => 48,
        ]);
    }

    protected function tearDown(): void
    {
        $path = storage_path('app/'.$this->storageRelative);

        if (is_file($path)) {
            unlink($path);
        }

        parent::tearDown();
    }

    public function test_live_cbr_rate_is_used_and_persisted_to_settings(): void
    {
        Http::fake([
            'https://www.cbr-xml-daily.ru/daily_json.js' => Http::response([
                'Valute' => ['USD' => ['Value' => 91.25]],
            ], 200),
        ]);

        $fx = app(ExchangeRateService::class)->rubToUsd(9125);

        $this->assertSame(100.0, $fx['usd']);
        $this->assertSame(91.25, $fx['rate']);
        $this->assertSame(91.25, $fx['base_rate']);
        $this->assertEqualsWithDelta(0.0, (float) $fx['markup_percent'], 0.0001);
        $this->assertSame('cbr-xml-daily.ru', $fx['source']);
        $this->assertSame(91.25, app(FlowPaySettingsService::class)->publicSettings()['fx_auto_rate']);
    }

    public function test_falls_back_to_stored_rate_when_cbr_unavailable(): void
    {
        app(FlowPaySettingsService::class)->storeAutoRate(
            90.0,
            'cbr-xml-daily.ru',
            now()->subHours(2),
        );

        Http::fake([
            'https://www.cbr-xml-daily.ru/daily_json.js' => Http::response('unavailable', 503),
        ]);

        $fx = app(ExchangeRateService::class)->rubToUsd(1800);

        $this->assertSame(20.0, $fx['usd']);
        $this->assertSame(90.0, $fx['rate']);
        $this->assertStringContainsString('cached', $fx['source']);
    }

    public function test_stale_stored_rate_is_rejected(): void
    {
        app(FlowPaySettingsService::class)->storeAutoRate(
            90.0,
            'cbr-xml-daily.ru',
            now()->subHours(72),
        );

        Http::fake([
            'https://www.cbr-xml-daily.ru/daily_json.js' => Http::response('unavailable', 503),
        ]);

        try {
            app(ExchangeRateService::class)->usdRateFromRub();
            $this->fail('Expected ExchangeRateException');
        } catch (ExchangeRateException $e) {
            $this->assertSame(ExchangeRateException::CODE_STALE, $e->getCode());
        }
    }

    public function test_missing_stored_rate_and_cbr_failure(): void
    {
        Http::fake([
            'https://www.cbr-xml-daily.ru/daily_json.js' => Http::response('unavailable', 503),
        ]);

        try {
            app(ExchangeRateService::class)->usdRateFromRub();
            $this->fail('Expected ExchangeRateException');
        } catch (ExchangeRateException $e) {
            $this->assertSame(ExchangeRateException::CODE_UNAVAILABLE, $e->getCode());
        }
    }

    public function test_manual_mode_uses_admin_rate_without_cbr(): void
    {
        app(FlowPaySettingsService::class)->update([
            'is_enabled' => true,
            'base_url' => 'https://flowpay.network',
            'fx_mode' => FlowPaySettingsService::FX_MODE_MANUAL,
            'fx_manual_rate' => 80.0,
            'fx_markup_percent' => 0,
        ]);

        Http::fake([
            'https://www.cbr-xml-daily.ru/daily_json.js' => Http::response('should-not-call', 503),
        ]);

        $fx = app(ExchangeRateService::class)->rubToUsd(800);

        $this->assertSame(10.0, $fx['usd']);
        $this->assertSame(80.0, $fx['rate']);
        $this->assertSame('manual', $fx['source']);
        $this->assertSame(FlowPaySettingsService::FX_MODE_MANUAL, $fx['mode']);
        Http::assertNothingSent();
    }

    public function test_markup_is_applied_in_auto_and_manual_modes(): void
    {
        Http::fake([
            'https://www.cbr-xml-daily.ru/daily_json.js' => Http::response([
                'Valute' => ['USD' => ['Value' => 100.0]],
            ], 200),
        ]);

        app(FlowPaySettingsService::class)->update([
            'is_enabled' => true,
            'base_url' => 'https://flowpay.network',
            'fx_mode' => FlowPaySettingsService::FX_MODE_AUTO,
            'fx_markup_percent' => 2,
        ]);

        $auto = app(ExchangeRateService::class)->rubToUsd(10200);
        $this->assertEqualsWithDelta(100.0, $auto['base_rate'], 0.0001);
        $this->assertEqualsWithDelta(102.0, $auto['rate'], 0.0001);
        $this->assertSame(100.0, $auto['usd']);
        $this->assertStringContainsString('+2%', $auto['source']);

        app(FlowPaySettingsService::class)->update([
            'is_enabled' => true,
            'base_url' => 'https://flowpay.network',
            'fx_mode' => FlowPaySettingsService::FX_MODE_MANUAL,
            'fx_manual_rate' => 77.5,
            'fx_markup_percent' => 2,
        ]);

        $manual = app(ExchangeRateService::class)->usdRateFromRub();
        $this->assertEqualsWithDelta(77.5, $manual['base_rate'], 0.0001);
        $this->assertEqualsWithDelta(79.05, $manual['rate'], 0.0001);
        $this->assertStringContainsString('manual', $manual['source']);
    }

    public function test_switching_back_to_auto_uses_cbr_again(): void
    {
        app(FlowPaySettingsService::class)->update([
            'is_enabled' => true,
            'base_url' => 'https://flowpay.network',
            'fx_mode' => FlowPaySettingsService::FX_MODE_MANUAL,
            'fx_manual_rate' => 50.0,
            'fx_markup_percent' => 0,
        ]);

        Http::fake([
            'https://www.cbr-xml-daily.ru/daily_json.js' => Http::response([
                'Valute' => ['USD' => ['Value' => 90.0]],
            ], 200),
        ]);

        app(FlowPaySettingsService::class)->update([
            'is_enabled' => true,
            'base_url' => 'https://flowpay.network',
            'fx_mode' => FlowPaySettingsService::FX_MODE_AUTO,
            'fx_markup_percent' => 0,
        ]);

        $fx = app(ExchangeRateService::class)->usdRateFromRub();
        $this->assertSame(90.0, $fx['rate']);
        $this->assertSame(FlowPaySettingsService::FX_MODE_AUTO, $fx['mode']);
    }

    public function test_changing_rate_after_payment_does_not_alter_saved_payment_fx(): void
    {
        Http::fake([
            'https://www.cbr-xml-daily.ru/daily_json.js' => Http::response([
                'Valute' => ['USD' => ['Value' => 90.0]],
            ], 200),
        ]);

        $fx = app(ExchangeRateService::class)->rubToUsd(1800);

        $payment = \App\Models\OrderPayment::query()->create([
            'order_number' => 'ORD-FX-SNAPSHOT-1',
            'amount' => 1800,
            'payment_method' => \App\Models\OrderPayment::METHOD_CRYPTO_FLOWPAY,
            'provider' => \App\Models\OrderPayment::PROVIDER_FLOWPAY,
            'external_id' => 'chg_fx_snap',
            'hosted_url' => 'https://flowpay.network/pay/chg_fx_snap',
            'charge_amount' => $fx['usd'],
            'charge_currency' => 'USD',
            'fx_rate' => $fx['rate'],
            'fx_source' => $fx['source'],
            'fx_fetched_at' => $fx['fetched_at'],
            'status' => \App\Support\OrderPaymentStatus::PENDING,
            'access_token_hash' => hash('sha256', 'token'),
            'payment_details' => [
                'fx_base_rate' => $fx['base_rate'],
                'fx_markup_percent' => $fx['markup_percent'],
                'fx_effective_rate' => $fx['rate'],
            ],
        ]);

        app(FlowPaySettingsService::class)->update([
            'is_enabled' => true,
            'base_url' => 'https://flowpay.network',
            'fx_mode' => FlowPaySettingsService::FX_MODE_MANUAL,
            'fx_manual_rate' => 50.0,
            'fx_markup_percent' => 10,
        ]);

        $fresh = $payment->fresh();
        $this->assertSame(90.0, (float) $fresh->fx_rate);
        $this->assertSame(20.0, (float) $fresh->charge_amount);
        $this->assertSame(90.0, (float) data_get($fresh->payment_details, 'fx_effective_rate'));
    }
}
