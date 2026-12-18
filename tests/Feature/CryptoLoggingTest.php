<?php

namespace Tests\Feature;

use App\Models\CheckoutPaymentMethod;
use App\Models\CryptoAddressMonitor;
use App\Models\CryptoAmlCheck;
use App\Models\CryptoIncomingTransaction;
use App\Models\OrderPayment;
use App\Services\CryptoAmlCheckService;
use App\Services\CryptoIncomingDetectionService;
use App\Services\CryptoIncomingMatcherService;
use App\Services\CryptoWalletSettingsService;
use App\Services\ManualCryptoInvoiceService;
use App\Support\CryptoAmlStatus;
use App\Support\OrderPaymentStatus;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

class CryptoLoggingTest extends TestCase
{
    use DatabaseTransactions;

    private string $usdtAddress = 'TXYZopYRdj2D9XRtbG411XZZ3kM5VkAeBf';

    private string $btcAddress = 'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4';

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

        Http::preventStrayRequests();

        config([
            'services.getblock_net_aml.api_token' => '',
            'services.getblock_net_aml.url' => 'https://api.getblock.net/rpc/v1/request',
            'services.getblock_net_aml.poll_interval_ms' => 1,
            'services.getblock_net_aml.poll_max_attempts' => 5,
        ]);

        app(CryptoWalletSettingsService::class)->forgetCache();
        CryptoIncomingTransaction::query()->delete();
        CryptoAmlCheck::query()->delete();
        CryptoAddressMonitor::query()->delete();

        app(CryptoWalletSettingsService::class)->update([
            'btc_enabled' => true,
            'usdt_enabled' => true,
            'btc_address' => $this->btcAddress,
            'usdt_address' => $this->usdtAddress,
            'btc_usd_rate' => 100000,
        ]);

        CryptoAddressMonitor::query()->where('asset', 'usdt')->update([
            'monitored_from_at' => Carbon::parse('2026-12-14 10:00:00'),
        ]);
        CryptoAddressMonitor::query()->where('asset', 'btc')->update([
            'monitored_from_at' => Carbon::parse('2026-12-14 10:00:00'),
        ]);
    }

    public function test_btc_detect_logs_done_even_without_new_txs(): void
    {
        Log::spy();

        Http::fake([
            'mempool.space/api/blocks/tip/height' => Http::response('800010', 200),
            'mempool.space/api/address/*/txs' => Http::response([], 200),
        ]);

        app(CryptoIncomingDetectionService::class)->detectBtc();

        Log::shouldHaveReceived('info')->withArgs(fn ($message) => $message === 'crypto.detect.btc.start')->atLeast()->once();
        Log::shouldHaveReceived('info')->withArgs(function ($message, $context = []) {
            return $message === 'crypto.detect.btc.done'
                && ($context['created'] ?? null) === 0
                && array_key_exists('duration_ms', $context);
        })->once();
    }

    public function test_usdt_detect_logs_done(): void
    {
        Log::spy();

        Http::fake([
            'api.trongrid.io/*' => Http::response(['data' => []], 200),
        ]);

        app(CryptoIncomingDetectionService::class)->detectUsdt();

        Log::shouldHaveReceived('info')->withArgs(fn ($message) => $message === 'crypto.detect.usdt.done')->once();
    }

    public function test_btc_api_error_is_logged_and_rethrown(): void
    {
        Log::spy();

        Http::fake([
            'mempool.space/api/blocks/tip/height' => Http::response('rate limited', 429),
        ]);

        $this->expectException(\RuntimeException::class);

        try {
            app(CryptoIncomingDetectionService::class)->detectBtc();
        } finally {
            Log::shouldHaveReceived('error')->withArgs(fn ($message) => $message === 'crypto.detect.btc.failed')->once();
        }
    }

    public function test_ambiguous_match_is_logged(): void
    {
        Log::spy();

        $created = Carbon::parse('2026-12-14 11:00:00');
        $this->createPayment('USDT', '5.000000', $this->usdtAddress, $created, 'ORD-LOG-A1');
        $this->createPayment('USDT', '5.000000', $this->usdtAddress, $created, 'ORD-LOG-A2');

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'usdt',
            'network' => 'trc20',
            'txid' => 'usdt_log_ambiguous',
            'to_address' => $this->usdtAddress,
            'amount' => '5.000000',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => Carbon::parse('2026-12-14 11:05:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
            'aml_status' => CryptoAmlStatus::NONE,
        ]);

        $result = app(CryptoIncomingMatcherService::class)->matchOne($tx);

        $this->assertSame('ambiguous', $result);
        Log::shouldHaveReceived('warning')->withArgs(fn ($message) => $message === 'crypto.match.ambiguous')->once();
    }

    public function test_aml_without_token_logs_and_does_not_http(): void
    {
        Log::spy();
        Http::fake();

        $payment = $this->createPayment('USDT', '3', $this->usdtAddress, Carbon::parse('2026-12-14 11:00:00'), 'ORD-LOG-AML');
        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'usdt',
            'network' => 'trc20',
            'txid' => 'usdt_log_aml_notoken',
            'to_address' => $this->usdtAddress,
            'amount' => '3',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => Carbon::parse('2026-12-14 11:05:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_MATCHED,
            'order_payment_id' => $payment->id,
            'matched_at' => now(),
            'aml_status' => CryptoAmlStatus::PENDING,
        ]);

        $notify = Mockery::mock(\App\Services\ManualCryptoManagerNotifyService::class)->shouldIgnoreMissing();
        $this->app->instance(\App\Services\ManualCryptoManagerNotifyService::class, $notify);

        $result = app(CryptoAmlCheckService::class)->checkIncoming($tx);

        $this->assertSame(CryptoAmlStatus::ERROR, $result['status']);
        Http::assertNothingSent();
        Log::shouldHaveReceived('error')->withArgs(fn ($message) => $message === 'crypto.aml.request_failed')->once();
    }

    public function test_aml_http_error_is_logged_via_mock(): void
    {
        config(['services.getblock_net_aml.api_token' => 'test-token']);
        Log::spy();

        Http::fake(function (\Illuminate\Http\Client\Request $request) {
            $method = (string) ($request['method'] ?? '');
            if ($method === 'checkup.findreport') {
                return Http::response([
                    'jsonrpc' => '2.0',
                    'id' => $request['id'],
                    'error' => ['code' => -40006, 'message' => 'User checking not found'],
                ], 200);
            }
            if ($method === 'checkup.checktx') {
                return Http::response([
                    'jsonrpc' => '2.0',
                    'id' => $request['id'],
                    'error' => ['code' => -40008, 'message' => 'Service temporarily unavailable'],
                ], 200);
            }

            return Http::response(['error' => 'unexpected'], 500);
        });

        $payment = $this->createPayment('USDT', '2', $this->usdtAddress, Carbon::parse('2026-12-14 11:00:00'), 'ORD-LOG-AML2');
        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'usdt',
            'network' => 'trc20',
            'txid' => 'usdt_log_aml_http',
            'to_address' => $this->usdtAddress,
            'amount' => '2',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => Carbon::parse('2026-12-14 11:05:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_MATCHED,
            'order_payment_id' => $payment->id,
            'matched_at' => now(),
            'aml_status' => CryptoAmlStatus::PENDING,
        ]);

        $notify = Mockery::mock(\App\Services\ManualCryptoManagerNotifyService::class)->shouldIgnoreMissing();
        $this->app->instance(\App\Services\ManualCryptoManagerNotifyService::class, $notify);

        $result = app(CryptoAmlCheckService::class)->checkIncoming($tx);

        $this->assertSame(CryptoAmlStatus::ERROR, $result['status']);
        Log::shouldHaveReceived('error')->withArgs(fn ($message) => $message === 'crypto.aml.checktx_failed')->once();
    }

    public function test_invoice_failure_is_logged(): void
    {
        Log::spy();

        app(CryptoWalletSettingsService::class)->update([
            'btc_enabled' => false,
            'btc_address' => '',
        ]);

        $method = CheckoutPaymentMethod::query()->firstOrCreate(
            ['slug' => OrderPayment::METHOD_CRYPTO_BTC],
            ['name' => 'BTC', 'is_active' => true, 'sort_order' => 1],
        );

        try {
            app(ManualCryptoInvoiceService::class)->create('ORD-LOG-INV-FAIL', 1000, 'btc', $method);
            $this->fail('Expected RuntimeException');
        } catch (\RuntimeException) {
            // expected
        }

        Log::shouldHaveReceived('error')->withArgs(fn ($message) => $message === 'crypto.invoice.failed')->once();
    }

    private function createPayment(
        string $currency,
        string $payAmount,
        string $address,
        Carbon $createdAt,
        ?string $orderNumber = null,
    ): OrderPayment {
        $method = CheckoutPaymentMethod::query()->firstOrCreate(
            ['slug' => $currency === 'BTC' ? OrderPayment::METHOD_CRYPTO_BTC : OrderPayment::METHOD_CRYPTO_USDT],
            ['name' => $currency, 'is_active' => true, 'sort_order' => 100],
        );

        $payment = OrderPayment::query()->create([
            'order_number' => $orderNumber ?? ('ORD-LOG-'.uniqid()),
            'amount' => 1000,
            'payment_method' => $method->slug,
            'provider' => OrderPayment::PROVIDER_MANUAL_CRYPTO,
            'pay_currency' => $currency,
            'pay_amount' => $payAmount,
            'status' => OrderPaymentStatus::PENDING,
            'access_token_hash' => hash('sha256', 't-'.uniqid()),
            'payment_details' => [
                'wallet_address' => $address,
                'pay_amount' => $payAmount,
                'pay_currency' => $currency,
                'network' => $currency === 'BTC' ? 'Bitcoin' : 'TRC-20',
            ],
        ]);

        OrderPayment::query()->whereKey($payment->id)->update([
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        return $payment->fresh();
    }
}
