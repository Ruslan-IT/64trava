<?php

namespace Tests\Feature;

use App\Filament\Pages\OrderDetails;
use App\Models\CheckoutPaymentMethod;
use App\Models\CryptoAmlCheck;
use App\Models\CryptoIncomingTransaction;
use App\Models\OrderPayment;
use App\Models\User;
use App\Services\CryptoAmlCheckService;
use App\Services\CryptoWalletSettingsService;
use App\Services\ManualCryptoManagerNotifyService;
use App\Services\OrderExcelService;
use App\Support\CryptoAmlStatus;
use App\Support\GetBlockAmlReport;
use App\Support\OrderPaymentStatus;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class CryptoAmlReportUiTest extends TestCase
{
    use DatabaseTransactions;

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
        Cache::forget(\App\Services\Crypto\GetBlockAmlClient::META_CACHE_KEY);

        config([
            'services.getblock_net_aml.api_token' => 'test-net-token',
            'services.getblock_net_aml.url' => 'https://api.getblock.net/rpc/v1/request',
            'services.getblock_net_aml.poll_interval_ms' => 1,
            'services.getblock_net_aml.poll_max_attempts' => 3,
            'services.getblock_net_aml.score_scale_confirmed' => false,
        ]);

        $this->app->instance(
            ManualCryptoManagerNotifyService::class,
            Mockery::mock(ManualCryptoManagerNotifyService::class)->shouldIgnoreMissing()
        );

        app(CryptoWalletSettingsService::class)->forgetCache();
    }

    public function test_successful_check_stores_full_provider_json_and_report_hash(): void
    {
        $fixture = $this->providerResponse('full-hash-1', [
            'signals' => [
                'sanctions' => 0,
                'mixer' => 0,
                'exchange_licensed' => 1,
                'custom_signal' => 0.25,
            ],
            'extra_provider_field' => 'keep-me',
        ]);

        Http::fake(function ($request) use ($fixture) {
            $method = $request['method'] ?? '';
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
                    'result' => ['check' => ['hash' => 'full-hash-1']],
                ], 200);
            }
            if ($method === 'checkup.getresult') {
                return Http::response($fixture, 200);
            }

            return Http::response(['error' => 'unexpected'], 500);
        });

        [$payment, $tx] = $this->matchedPayment('ORD-AML-JSON', 'btc_full_json');
        app(CryptoAmlCheckService::class)->checkIncoming($tx);

        $check = CryptoAmlCheck::query()->where('txid', 'btc_full_json')->firstOrFail();
        $this->assertSame('full-hash-1', $check->report_id);
        $this->assertEquals($fixture, $check->response_payload);
        $this->assertSame('keep-me', data_get($check->response_payload, 'result.check.extra_provider_field'));
        $this->assertSame(0.25, data_get($check->response_payload, 'result.check.report.signals.custom_signal'));
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);
    }

    public function test_order_page_shows_saved_report_without_calling_getblock(): void
    {
        [$payment, $tx] = $this->matchedPayment('ORD-AML-UI', 'btc_ui_report');
        $payload = $this->providerResponse('ui-hash-1', [
            'signals' => [
                'sanctions' => 0,
                'mixer' => 0,
                'scam' => 0,
                'dark_market' => 0,
                'exchange_licensed' => 1,
                'custom_signal' => null,
            ],
            'fiat' => null,
        ]);

        CryptoAmlCheck::query()->create([
            'crypto_incoming_transaction_id' => $tx->id,
            'order_payment_id' => $payment->id,
            'provider' => CryptoAmlCheck::PROVIDER_GETBLOCK,
            'network' => 'bitcoin',
            'asset' => 'btc',
            'txid' => $tx->txid,
            'status' => CryptoAmlStatus::REVIEW,
            'report_id' => 'ui-hash-1',
            'response_payload' => $payload,
            'checked_at' => now(),
        ]);

        $previous = $payload;
        data_set($previous, 'result.check.hash', 'ui-hash-old');
        data_set($previous, 'result.check.report.signals.mixer', 0);
        CryptoAmlCheck::query()->create([
            'crypto_incoming_transaction_id' => $tx->id,
            'order_payment_id' => $payment->id,
            'provider' => CryptoAmlCheck::PROVIDER_GETBLOCK,
            'network' => 'bitcoin',
            'asset' => 'btc',
            'txid' => $tx->txid,
            'status' => CryptoAmlStatus::ERROR,
            'report_id' => 'ui-hash-old',
            'response_payload' => $previous,
            'error_message' => 'previous failed poll',
            'checked_at' => now()->subMinute(),
        ]);

        $this->mockOrder('ORD-AML-UI');
        Filament::setCurrentPanel('admin');
        $this->actingAs(User::factory()->create());
        Http::fake();

        $page = Livewire::test(OrderDetails::class, ['number' => 'ORD-AML-UI'])
            ->assertSee('crypto-payment-fullwidth', false)
            ->assertSee('crypto-payment-card', false)
            ->assertSee('Оплата криптовалютой')
            ->assertSee('Проверка AML — GetBlock.net')
            ->assertSee('ui-hash-1')
            ->assertSee('ui-hash-old')
            ->assertSee('sanctions')
            ->assertSee('Санкции')
            ->assertSee('exchange_licensed')
            ->assertSee('Лицензированная биржа')
            ->assertSee('custom_signal')
            ->assertSee('Нет перевода для этого сигнала.')
            ->assertSee('Нет данных')
            ->assertSee('Открыть PDF-отчёт')
            ->assertSee('https://getblock.net/en/report-download/ui-hash-1')
            ->assertSee('Открыть отчёт GetBlock.net')
            ->assertSee('Исходный ответ API (JSON)')
            ->assertSee('keep-visible-json')
            ->assertSee('Открыть в Explorer ↗')
            ->assertSee('https://mempool.space/tx/btc_ui_report', false)
            ->assertSee('Обозреватель блокчейна Bitcoin — просмотр транзакции и её подтверждений.')
            ->assertDontSee('tronscan.org', false)
            ->assertDontSee('Обозреватель блокчейна TRON');

        $html = $page->html();
        $sidebarPos = strpos($html, 'class="order-sidebar"');
        $fullWidthPos = strpos($html, 'class="crypto-payment-fullwidth"');
        $cryptoTitlePos = strpos($html, 'Оплата криптовалютой');
        $this->assertNotFalse($sidebarPos);
        $this->assertNotFalse($fullWidthPos);
        $this->assertNotFalse($cryptoTitlePos);
        $this->assertGreaterThan($sidebarPos, $fullWidthPos);
        $this->assertGreaterThan($fullWidthPos, $cryptoTitlePos);
        $this->assertSame(1, substr_count($html, 'Оплата криптовалютой'));

        Http::fake();
        Livewire::test(OrderDetails::class, ['number' => 'ORD-AML-UI'])
            ->assertSee('Исходный ответ API (JSON)');
        Http::assertNothingSent();

        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);
        $this->assertSame(2, CryptoAmlCheck::query()->where('txid', 'btc_ui_report')->count());
        $this->assertEquals($payload, CryptoAmlCheck::query()->where('report_id', 'ui-hash-1')->first()->response_payload);
    }

    public function test_usdt_order_page_links_to_tronscan_with_russian_hint(): void
    {
        $method = CheckoutPaymentMethod::query()->firstOrCreate(
            ['slug' => OrderPayment::METHOD_CRYPTO_USDT],
            ['name' => 'USDT TRC-20', 'is_active' => true, 'sort_order' => 110],
        );

        $address = 'TXYZopYRdj2D9XRtbG411XZZ3kM5VkAeBf';
        $txid = 'usdt_ui_explorer';

        $payment = OrderPayment::query()->create([
            'order_number' => 'ORD-USDT-EXPLORER',
            'amount' => 1500,
            'payment_method' => $method->slug,
            'provider' => OrderPayment::PROVIDER_MANUAL_CRYPTO,
            'pay_currency' => 'USDT',
            'pay_amount' => '15.00',
            'status' => OrderPaymentStatus::PENDING,
            'access_token_hash' => hash('sha256', 'token-ORD-USDT-EXPLORER'),
            'payment_details' => [
                'wallet_address' => $address,
                'network' => 'TRC-20',
            ],
        ]);

        CryptoIncomingTransaction::query()->create([
            'asset' => 'usdt',
            'network' => 'trc20',
            'txid' => $txid,
            'to_address' => $address,
            'amount' => '15.00',
            'confirmed' => true,
            'confirmations' => 20,
            'occurred_at' => Carbon::parse('2026-12-18 11:05:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_MATCHED,
            'order_payment_id' => $payment->id,
            'matched_at' => now(),
            'aml_status' => CryptoAmlStatus::PENDING,
        ]);

        $this->mockOrder('ORD-USDT-EXPLORER');
        Filament::setCurrentPanel('admin');
        $this->actingAs(User::factory()->create());
        Http::fake();

        Livewire::test(OrderDetails::class, ['number' => 'ORD-USDT-EXPLORER'])
            ->assertSee('Открыть в Explorer ↗')
            ->assertSee('https://tronscan.org/#/transaction/usdt_ui_explorer', false)
            ->assertSee('Обозреватель блокчейна TRON — просмотр транзакции и её подтверждений.')
            ->assertDontSee('mempool.space/tx/', false)
            ->assertDontSee('Обозреватель блокчейна Bitcoin');

        Http::assertNothingSent();
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);
    }

    public function test_missing_signal_value_is_not_rendered_as_zero(): void
    {
        $rows = GetBlockAmlReport::signalRows([
            'report' => [
                'signals' => [
                    'mixer' => null,
                    'sanctions' => 0,
                ],
            ],
        ]);

        $this->assertSame('Нет данных', $rows[0]['display']);
        $this->assertSame('0', $rows[1]['display']);
        $this->assertSame('missing', $rows[0]['tone']);
        $this->assertSame('zero', $rows[1]['tone']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function providerResponse(string $hash, array $overrides = []): array
    {
        $signals = $overrides['signals'] ?? ['sanctions' => 0];
        unset($overrides['signals']);
        $fiat = array_key_exists('fiat', $overrides) ? $overrides['fiat'] : 2.35;
        unset($overrides['fiat']);

        return [
            'jsonrpc' => '2.0',
            'id' => 'req-1',
            'result' => [
                'check' => array_merge([
                    'hash' => $hash,
                    'currency' => 'BTC',
                    'address' => $this->btcAddress,
                    'transaction' => 'btc_ui_report',
                    'status' => 'SUCCESS',
                    'provider' => 'BitOK',
                    'initDate' => '2026-12-18T10:00:00+00:00',
                    'resultDate' => '2026-12-18T10:00:05+00:00',
                    'pdfLink' => 'https://getblock.net/en/report-download/'.$hash,
                    'shareLink' => 'https://getblock.net/en/BTC/tx/btc_ui_report?amlcheckup='.$hash,
                    'counterparty' => 'unknown',
                    'marker' => 'keep-visible-json',
                    'report' => [
                        'amount' => '0.00005243',
                        'fiat' => $fiat,
                        'fiat_code_effective' => 'usd',
                        'riskscore' => 0,
                        'signals' => $signals,
                    ],
                ], $overrides),
                'meta' => ['cheks_left' => '8', 'cheks_used' => '2'],
            ],
        ];
    }

    /**
     * @return array{0: OrderPayment, 1: CryptoIncomingTransaction}
     */
    private function matchedPayment(string $orderNumber, string $txid): array
    {
        $method = CheckoutPaymentMethod::query()->firstOrCreate(
            ['slug' => OrderPayment::METHOD_CRYPTO_BTC],
            ['name' => 'Bitcoin', 'is_active' => true, 'sort_order' => 100],
        );

        $payment = OrderPayment::query()->create([
            'order_number' => $orderNumber,
            'amount' => 1000,
            'payment_method' => $method->slug,
            'provider' => OrderPayment::PROVIDER_MANUAL_CRYPTO,
            'pay_currency' => 'BTC',
            'pay_amount' => '0.00005243',
            'status' => OrderPaymentStatus::PENDING,
            'access_token_hash' => hash('sha256', 'token-'.$orderNumber),
            'payment_details' => [
                'wallet_address' => $this->btcAddress,
                'network' => 'Bitcoin',
            ],
        ]);

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'btc',
            'network' => 'bitcoin',
            'txid' => $txid,
            'to_address' => $this->btcAddress,
            'amount' => '0.00005243',
            'confirmed' => true,
            'confirmations' => 2,
            'occurred_at' => Carbon::parse('2026-12-18 11:05:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_MATCHED,
            'order_payment_id' => $payment->id,
            'matched_at' => now(),
            'aml_status' => CryptoAmlStatus::PENDING,
        ]);

        return [$payment, $tx];
    }

    private function mockOrder(string $number): void
    {
        $excel = Mockery::mock(OrderExcelService::class);
        $excel->shouldReceive('find')->andReturn([
            'number' => $number,
            'created_at' => '18.12.2026 12:00',
            'name' => 'Buyer',
            'phone' => '',
            'email' => '',
            'city' => 'Москва',
            'address' => 'Адрес',
            'comment' => '',
            'payment_method' => 'BTC',
            'promo_code' => '',
            'subtotal' => 1000,
            'discount' => 0,
            'delivery' => 0,
            'total' => 1000,
            'items' => [],
        ]);
        $this->app->instance(OrderExcelService::class, $excel);
    }
}
