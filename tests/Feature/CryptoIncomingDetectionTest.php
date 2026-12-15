<?php

namespace Tests\Feature;

use App\Models\CryptoIncomingTransaction;
use App\Services\CryptoIncomingDetectionService;
use App\Services\CryptoWalletSettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CryptoIncomingDetectionTest extends TestCase
{
    use DatabaseTransactions;

    private string $btcAddress = 'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4';

    private string $usdtAddress = 'TXYZopYRdj2D9XRtbG411XZZ3kM5VkAeBf';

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
        app(CryptoWalletSettingsService::class)->update([
            'btc_enabled' => true,
            'usdt_enabled' => true,
            'btc_address' => $this->btcAddress,
            'usdt_address' => $this->usdtAddress,
            'btc_usd_rate' => 100000,
        ]);

        CryptoIncomingTransaction::query()->delete();
    }

    public function test_btc_detection_stores_incoming_txid_from_mempool_mock(): void
    {
        Http::fake([
            'mempool.space/api/blocks/tip/height' => Http::response('800010', 200),
            'mempool.space/api/address/*/txs' => Http::response([
                [
                    'txid' => 'btc_txid_incoming_1',
                    'vout' => [
                        [
                            'scriptpubkey_address' => $this->btcAddress,
                            'value' => 15_000_000,
                        ],
                    ],
                    'status' => [
                        'confirmed' => true,
                        'block_height' => 800000,
                        'block_time' => 1_700_000_000,
                    ],
                ],
                [
                    'txid' => 'btc_txid_outgoing_only',
                    'vout' => [
                        [
                            'scriptpubkey_address' => 'bc1qotheraddressxxxxxxxxxxxxxxxxxxxxx',
                            'value' => 1000,
                        ],
                    ],
                    'status' => [
                        'confirmed' => true,
                        'block_height' => 800001,
                        'block_time' => 1_700_000_100,
                    ],
                ],
            ], 200),
        ]);

        $stats = app(CryptoIncomingDetectionService::class)->detectBtc();

        $this->assertSame(1, $stats['created']);
        $this->assertSame(0, $stats['updated']);

        $row = CryptoIncomingTransaction::query()->where('txid', 'btc_txid_incoming_1')->first();
        $this->assertNotNull($row);
        $this->assertSame('btc', $row->asset);
        $this->assertSame('bitcoin', $row->network);
        $this->assertSame($this->btcAddress, $row->to_address);
        $this->assertSame('0.15000000', $row->amount);
        $this->assertTrue($row->confirmed);
        $this->assertSame(11, $row->confirmations);
        $this->assertNull(
            CryptoIncomingTransaction::query()->where('txid', 'btc_txid_outgoing_only')->first()
        );
    }

    public function test_btc_duplicate_txid_updates_confirmations_without_second_row(): void
    {
        Http::fake([
            'mempool.space/api/blocks/tip/height' => Http::sequence()
                ->push('800010', 200)
                ->push('800015', 200),
            'mempool.space/api/address/*/txs' => Http::response([
                [
                    'txid' => 'btc_txid_dup',
                    'vout' => [
                        [
                            'scriptpubkey_address' => $this->btcAddress,
                            'value' => 100_000,
                        ],
                    ],
                    'status' => [
                        'confirmed' => true,
                        'block_height' => 800000,
                        'block_time' => 1_700_000_000,
                    ],
                ],
            ], 200),
        ]);

        $detector = app(CryptoIncomingDetectionService::class);

        $first = $detector->detectBtc();
        $second = $detector->detectBtc();

        $this->assertSame(1, $first['created']);
        $this->assertSame(0, $first['updated']);
        $this->assertSame(0, $second['created']);
        $this->assertSame(1, $second['updated']);

        $this->assertSame(1, CryptoIncomingTransaction::query()->where('txid', 'btc_txid_dup')->count());
        $row = CryptoIncomingTransaction::query()->where('txid', 'btc_txid_dup')->first();
        $this->assertSame(16, $row->confirmations);
        $this->assertNotNull($row->detected_at);
        $this->assertTrue($row->last_seen_at->greaterThanOrEqualTo($row->detected_at));
    }

    public function test_usdt_detection_stores_incoming_txid_from_trongrid_mock(): void
    {
        Http::fake([
            'api.trongrid.io/v1/accounts/*/transactions/trc20*' => Http::response([
                'success' => true,
                'data' => [
                    [
                        'transaction_id' => 'usdt_txid_1',
                        'token_info' => [
                            'symbol' => 'USDT',
                            'address' => 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t',
                            'decimals' => 6,
                            'name' => 'Tether USD',
                        ],
                        'block_timestamp' => 1_700_000_000_000,
                        'from' => 'TFromAddressXXXXXXXXXXXXXXXXXXXXXXX',
                        'to' => $this->usdtAddress,
                        'type' => 'Transfer',
                        'value' => '15000000',
                    ],
                ],
            ], 200),
        ]);

        $stats = app(CryptoIncomingDetectionService::class)->detectUsdt();

        $this->assertSame(1, $stats['created']);

        $row = CryptoIncomingTransaction::query()->where('txid', 'usdt_txid_1')->first();
        $this->assertNotNull($row);
        $this->assertSame('usdt', $row->asset);
        $this->assertSame('trc20', $row->network);
        $this->assertSame($this->usdtAddress, $row->to_address);
        $this->assertSame('15', $row->amount);
        $this->assertTrue($row->confirmed);
        $this->assertSame(1, $row->confirmations);
    }

    public function test_usdt_duplicate_txid_is_not_inserted_twice(): void
    {
        Http::fake([
            'api.trongrid.io/v1/accounts/*/transactions/trc20*' => Http::response([
                'success' => true,
                'data' => [
                    [
                        'transaction_id' => 'usdt_txid_dup',
                        'token_info' => [
                            'symbol' => 'USDT',
                            'address' => 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t',
                            'decimals' => 6,
                        ],
                        'block_timestamp' => 1_700_000_000_000,
                        'from' => 'TFromAddressXXXXXXXXXXXXXXXXXXXXXXX',
                        'to' => $this->usdtAddress,
                        'type' => 'Transfer',
                        'value' => '2500000',
                    ],
                ],
            ], 200),
        ]);

        $detector = app(CryptoIncomingDetectionService::class);
        $this->assertSame(1, $detector->detectUsdt()['created']);
        $this->assertSame(0, $detector->detectUsdt()['created']);
        $this->assertSame(1, $detector->detectUsdt()['updated']);

        $this->assertSame(1, CryptoIncomingTransaction::query()->where('txid', 'usdt_txid_dup')->count());
        $this->assertSame('2.5', CryptoIncomingTransaction::query()->where('txid', 'usdt_txid_dup')->value('amount'));
    }

    public function test_artisan_detect_command_uses_mocked_apis(): void
    {
        Http::fake([
            'mempool.space/api/blocks/tip/height' => Http::response('100', 200),
            'mempool.space/api/address/*/txs' => Http::response([], 200),
            'api.trongrid.io/v1/accounts/*/transactions/trc20*' => Http::response([
                'success' => true,
                'data' => [],
            ], 200),
        ]);

        $this->artisan('crypto:detect-incoming', ['asset' => 'all'])
            ->expectsOutputToContain('BTC:')
            ->expectsOutputToContain('USDT:')
            ->assertSuccessful();
    }

    public function test_scheduler_registers_crypto_detection_commands(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('crypto:detect-incoming btc')
            ->expectsOutputToContain('crypto:detect-incoming usdt')
            ->assertSuccessful();
    }

    public function test_usdt_formats_amount_from_minimal_units_without_float(): void
    {
        Http::fake([
            'api.trongrid.io/v1/accounts/*/transactions/trc20*' => Http::response([
                'success' => true,
                'data' => [
                    [
                        'transaction_id' => 'usdt_txid_precise',
                        'token_info' => [
                            'symbol' => 'USDT',
                            'address' => 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t',
                            'decimals' => 6,
                        ],
                        'block_timestamp' => 1_700_000_000_000,
                        'from' => 'TFromAddressXXXXXXXXXXXXXXXXXXXXXXX',
                        'to' => $this->usdtAddress,
                        'type' => 'Transfer',
                        'value' => '1234567',
                    ],
                ],
            ], 200),
        ]);

        app(CryptoIncomingDetectionService::class)->detectUsdt();

        $this->assertSame(
            '1.234567',
            CryptoIncomingTransaction::query()->where('txid', 'usdt_txid_precise')->value('amount')
        );
    }

    public function test_usdt_skips_anomalous_amount_that_exceeds_column_limit_and_continues(): void
    {
        $tooLongRaw = str_repeat('9', 80);

        Http::fake([
            'api.trongrid.io/v1/accounts/*/transactions/trc20*' => Http::response([
                'success' => true,
                'data' => [
                    [
                        'transaction_id' => 'usdt_txid_anomaly',
                        'token_info' => [
                            'symbol' => 'USDT',
                            'address' => 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t',
                            'decimals' => 6,
                        ],
                        'block_timestamp' => 1_700_000_000_000,
                        'from' => 'TFromAddressXXXXXXXXXXXXXXXXXXXXXXX',
                        'to' => $this->usdtAddress,
                        'type' => 'Transfer',
                        'value' => $tooLongRaw,
                    ],
                    [
                        'transaction_id' => 'usdt_txid_ok_after_anomaly',
                        'token_info' => [
                            'symbol' => 'USDT',
                            'address' => 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t',
                            'decimals' => 6,
                        ],
                        'block_timestamp' => 1_700_000_000_000,
                        'from' => 'TFromAddressXXXXXXXXXXXXXXXXXXXXXXX',
                        'to' => $this->usdtAddress,
                        'type' => 'Transfer',
                        'value' => '1000000',
                    ],
                ],
            ], 200),
        ]);

        $stats = app(CryptoIncomingDetectionService::class)->detectUsdt();

        $this->assertSame(1, $stats['created']);
        $this->assertGreaterThanOrEqual(1, $stats['skipped']);
        $this->assertNull(CryptoIncomingTransaction::query()->where('txid', 'usdt_txid_anomaly')->first());
        $this->assertSame(
            '1',
            CryptoIncomingTransaction::query()->where('txid', 'usdt_txid_ok_after_anomaly')->value('amount')
        );
    }

    public function test_usdt_skips_non_official_token_contract(): void
    {
        Http::fake([
            'api.trongrid.io/v1/accounts/*/transactions/trc20*' => Http::response([
                'success' => true,
                'data' => [
                    [
                        'transaction_id' => 'usdt_txid_wrong_contract',
                        'token_info' => [
                            'symbol' => 'USDT',
                            'address' => 'TXYZFakeTokenContractAddressXXXXXXX',
                            'decimals' => 6,
                        ],
                        'block_timestamp' => 1_700_000_000_000,
                        'from' => 'TFromAddressXXXXXXXXXXXXXXXXXXXXXXX',
                        'to' => $this->usdtAddress,
                        'type' => 'Transfer',
                        'value' => '1000000',
                    ],
                    [
                        'transaction_id' => 'usdt_txid_missing_contract',
                        'token_info' => [
                            'symbol' => 'USDT',
                            'decimals' => 6,
                        ],
                        'block_timestamp' => 1_700_000_000_000,
                        'from' => 'TFromAddressXXXXXXXXXXXXXXXXXXXXXXX',
                        'to' => $this->usdtAddress,
                        'type' => 'Transfer',
                        'value' => '1000000',
                    ],
                ],
            ], 200),
        ]);

        $stats = app(CryptoIncomingDetectionService::class)->detectUsdt();

        $this->assertSame(0, $stats['created']);
        $this->assertSame(0, CryptoIncomingTransaction::query()->count());
    }

    public function test_usdt_skips_unexpected_decimals(): void
    {
        Http::fake([
            'api.trongrid.io/v1/accounts/*/transactions/trc20*' => Http::response([
                'success' => true,
                'data' => [
                    [
                        'transaction_id' => 'usdt_txid_bad_decimals',
                        'token_info' => [
                            'symbol' => 'USDT',
                            'address' => 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t',
                            'decimals' => 0,
                        ],
                        'block_timestamp' => 1_700_000_000_000,
                        'from' => 'TFromAddressXXXXXXXXXXXXXXXXXXXXXXX',
                        'to' => $this->usdtAddress,
                        'type' => 'Transfer',
                        'value' => '99999999999999999999999999999999999999999999999999999999999999999',
                    ],
                ],
            ], 200),
        ]);

        $stats = app(CryptoIncomingDetectionService::class)->detectUsdt();

        $this->assertSame(0, $stats['created']);
        $this->assertSame(0, CryptoIncomingTransaction::query()->count());
    }

    public function test_btc_ignores_history_entries_without_matching_vout(): void
    {
        Http::fake([
            'mempool.space/api/blocks/tip/height' => Http::response('800010', 200),
            'mempool.space/api/address/*/txs' => Http::response([
                [
                    'txid' => 'btc_spend_from_watch_address',
                    'vin' => [
                        [
                            'prevout' => [
                                'scriptpubkey_address' => $this->btcAddress,
                                'value' => 50_000,
                            ],
                        ],
                    ],
                    'vout' => [
                        [
                            'scriptpubkey_address' => 'bc1qotheraddressxxxxxxxxxxxxxxxxxxxxx',
                            'value' => 40_000,
                        ],
                    ],
                    'status' => [
                        'confirmed' => true,
                        'block_height' => 800000,
                        'block_time' => 1_700_000_000,
                    ],
                ],
                [
                    'txid' => 'btc_real_incoming',
                    'vout' => [
                        [
                            'scriptpubkey_address' => $this->btcAddress,
                            'value' => 25_000,
                        ],
                    ],
                    'status' => [
                        'confirmed' => true,
                        'block_height' => 800001,
                        'block_time' => 1_700_000_100,
                    ],
                ],
            ], 200),
        ]);

        $stats = app(CryptoIncomingDetectionService::class)->detectBtc();

        $this->assertSame(1, $stats['created']);
        $this->assertNull(CryptoIncomingTransaction::query()->where('txid', 'btc_spend_from_watch_address')->first());
        $row = CryptoIncomingTransaction::query()->where('txid', 'btc_real_incoming')->first();
        $this->assertNotNull($row);
        $this->assertSame('0.00025000', $row->amount);
        $this->assertSame($this->btcAddress, $row->to_address);
    }
}
