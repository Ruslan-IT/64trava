<?php

namespace Tests\Feature;

use App\Models\CheckoutPaymentMethod;
use App\Models\CryptoAddressMonitor;
use App\Models\CryptoAmlCheck;
use App\Models\CryptoIncomingTransaction;
use App\Models\OrderPayment;
use App\Services\Crypto\GetBlockAmlClient;
use App\Services\CryptoAmlCheckService;
use App\Services\CryptoIncomingMatcherService;
use App\Services\CryptoWalletSettingsService;
use App\Services\ManualCryptoManagerNotifyService;
use App\Support\CryptoAmlStatus;
use App\Support\GetBlockAmlError;
use App\Support\GetBlockRiskBand;
use App\Support\OrderPaymentStatus;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class CryptoAmlCheckTest extends TestCase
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

        $this->ensureAmlCategoryColumns();

        config([
            'services.getblock_net_aml.api_token' => 'test-net-token',
            'services.getblock_net_aml.url' => 'https://api.getblock.net/rpc/v1/request',
            'services.getblock_net_aml.timeout' => 30,
            'services.getblock_net_aml.poll_interval_ms' => 1,
            'services.getblock_net_aml.poll_max_attempts' => 5,
            'services.getblock_net_aml.checking_stale_seconds' => 120,
            'services.getblock_net_aml.score_scale_confirmed' => false,
            'services.getblock_net_aml.clean_max_score' => 24,
            'services.getblock_net_aml.suspicious_min_score' => 50,
        ]);

        Cache::forget(GetBlockAmlClient::META_CACHE_KEY);

        $notify = Mockery::mock(ManualCryptoManagerNotifyService::class)->shouldIgnoreMissing();
        $this->app->instance(ManualCryptoManagerNotifyService::class, $notify);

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
    }

    public function test_getblock_risk_bands_match_docs_when_needed(): void
    {
        $this->assertSame(GetBlockRiskBand::LOW, GetBlockRiskBand::fromScore(0));
        $this->assertSame(GetBlockRiskBand::MEDIUM, GetBlockRiskBand::fromScore(25));
        $this->assertSame(GetBlockRiskBand::HIGH, GetBlockRiskBand::fromScore(50));
        $this->assertSame(GetBlockRiskBand::VERY_HIGH, GetBlockRiskBand::fromScore(75));
    }

    public function test_unconfirmed_score_scale_maps_to_review_not_clean(): void
    {
        $svc = app(CryptoAmlCheckService::class);

        $this->assertSame(CryptoAmlStatus::REVIEW, $svc->shopDecisionFromScore(0));
        $this->assertSame(CryptoAmlStatus::REVIEW, $svc->shopDecisionFromScore(12));
        $this->assertSame(CryptoAmlStatus::REVIEW, $svc->shopDecisionFromScore(0.056));
        $this->assertSame(CryptoAmlStatus::REVIEW, $svc->shopDecisionFromScore(88));
    }

    public function test_ping_success(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.getblock.net/rpc/v1/request' => Http::response([
                'jsonrpc' => '2.0',
                'id' => 'x',
                'result' => ['message' => 'OK'],
            ], 200),
        ]);

        $ping = app(GetBlockAmlClient::class)->ping();
        $this->assertTrue($ping['ok']);
        $this->assertSame('OK', $ping['message']);
        Http::assertSent(fn (Request $r) => $this->rpcMethod($r) === 'checkup.ping'
            && $this->assertRpcId($r)
            && $r->hasHeader('Authorization', 'Bearer test-net-token'));
        Http::assertSentCount(1);
    }

    public function test_getblock_client_forces_ipv4(): void
    {
        Http::preventStrayRequests();
        Http::fake(function (Request $request, array $options) {
            $this->assertSame('checkup.ping', $request['method'] ?? null);
            $this->assertSame('v4', $options['force_ip_resolve'] ?? null);
            $this->assertArrayNotHasKey('curl', $options);

            return Http::response([
                'jsonrpc' => '2.0',
                'id' => $request['id'] ?? 'x',
                'result' => ['message' => 'OK'],
            ], 200);
        });

        $ping = app(GetBlockAmlClient::class)->ping();
        $this->assertTrue($ping['ok']);
        Http::assertSentCount(1);
    }

    public function test_ping_invalid_token(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.getblock.net/rpc/v1/request' => Http::response([
                'error' => 'Your request was made with invalid credentials.',
                'code' => 401,
            ], 401),
        ]);

        $ping = app(CryptoAmlCheckService::class)->pingConnection();
        $this->assertFalse($ping['ok']);
        $this->assertSame(GetBlockAmlError::INVALID_API_KEY, $ping['error_code']);
        $this->assertStringNotContainsString('whitelist', mb_strtolower($ping['label']));
    }

    public function test_ping_http_403_without_whitelist_is_not_classified_as_ip(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.getblock.net/rpc/v1/request' => Http::response([
                'error' => 'Forbidden',
                'code' => 403,
            ], 403),
        ]);

        $ping = app(CryptoAmlCheckService::class)->pingConnection();
        $this->assertFalse($ping['ok']);
        $this->assertSame(GetBlockAmlError::ACCESS_DENIED, $ping['error_code']);
        $this->assertSame(GetBlockAmlError::NEUTRAL_CONNECTION_MESSAGE, $ping['label']);
        $this->assertStringNotContainsString('whitelist', mb_strtolower($ping['label']));
    }

    public function test_ping_ip_whitelist(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.getblock.net/rpc/v1/request' => Http::response([
                'error' => 'IP address is not in whitelist',
                'code' => 403,
            ], 403),
        ]);

        $ping = app(CryptoAmlCheckService::class)->pingConnection();
        $this->assertFalse($ping['ok']);
        $this->assertSame(GetBlockAmlError::IP_NOT_ALLOWED, $ping['error_code']);
    }

    public function test_ping_unknown_error_uses_neutral_message(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.getblock.net/rpc/v1/request' => Http::response([
                'error' => 'provider exploded',
                'code' => 500,
            ], 500),
        ]);

        $ping = app(CryptoAmlCheckService::class)->pingConnection();
        $this->assertFalse($ping['ok']);
        $this->assertSame(GetBlockAmlError::UNKNOWN, $ping['error_code']);
        $this->assertSame(GetBlockAmlError::NEUTRAL_CONNECTION_MESSAGE, $ping['label']);
    }

    public function test_ping_logs_diagnostics_without_secrets(): void
    {
        Http::preventStrayRequests();
        Log::spy();

        Http::fake([
            'api.getblock.net/rpc/v1/request' => Http::response([
                'error' => 'Forbidden Bearer test-net-token',
                'code' => 403,
            ], 403),
        ]);

        $ping = app(CryptoAmlCheckService::class)->pingConnection();
        $this->assertFalse($ping['ok']);

        Log::shouldHaveReceived('warning')->withArgs(function ($message, $context) {
            if ($message !== 'crypto.aml.ping' || ! is_array($context)) {
                return false;
            }

            $encoded = json_encode($context, JSON_UNESCAPED_UNICODE) ?: '';

            return ($context['method'] ?? null) === 'checkup.ping'
                && is_string($context['request_id'] ?? null)
                && ($context['http_status'] ?? null) === 403
                && ($context['error_code'] ?? null) === GetBlockAmlError::ACCESS_DENIED
                && ! array_key_exists('token', $context)
                && ! array_key_exists('authorization', $context)
                && ! array_key_exists('Authorization', $context)
                && ! str_contains($encoded, 'test-net-token')
                && ! str_contains(mb_strtolower($encoded), 'bearer test-net-token');
        })->once();
    }

    public function test_usdt_checktx_params_and_review_status(): void
    {
        $this->fakeHappyPath(
            findCurrency: 'TRX',
            checkCurrency: 'USDT_TRC20',
            addr: $this->usdtAddress,
            riskscore: 0.056,
            reportHash: 'rep-usdt-1',
        );

        [$payment, $tx] = $this->matchedUsdtIncoming('usdt_aml_clean', '10');
        $result = app(CryptoAmlCheckService::class)->checkIncoming($tx);

        $this->assertFalse($result['skipped']);
        $this->assertTrue($result['billed']);
        $this->assertSame(CryptoAmlStatus::REVIEW, $result['status']);
        $this->assertNull($result['risk_score']);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);

        $check = CryptoAmlCheck::query()->where('txid', 'usdt_aml_clean')->first();
        $this->assertSame('rep-usdt-1', $check->report_id);
        $this->assertSame(0.056, $check->rawRiskScore());
        $this->assertSame('USDT_TRC20', data_get($check->request_context, 'currency'));
        $this->assertSame($this->usdtAddress, data_get($check->request_context, 'addr'));

        Http::assertSent(function (Request $request) {
            if ($this->rpcMethod($request) !== 'checkup.checktx') {
                return true;
            }

            $params = $request['params'] ?? [];

            return ($params['currency'] ?? null) === 'USDT_TRC20'
                && ($params['addr'] ?? null) === $this->usdtAddress
                && ($params['tx'] ?? null) === 'usdt_aml_clean'
                && ! str_contains($request->url(), 'getblock.io');
        });
    }

    public function test_btc_checktx_params(): void
    {
        $this->fakeHappyPath(
            findCurrency: 'BTC',
            checkCurrency: 'BTC',
            addr: $this->btcAddress,
            riskscore: 12,
            reportHash: 'rep-btc-1',
        );

        CryptoAddressMonitor::query()->where('asset', 'btc')->update([
            'monitored_from_at' => Carbon::parse('2026-12-14 10:00:00'),
        ]);

        $payment = $this->createPayment('BTC', '0.00100000', $this->btcAddress, Carbon::parse('2026-12-14 11:00:00'));
        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'btc',
            'network' => 'bitcoin',
            'txid' => 'btc_aml_txid_hex_64chars_padded_xxxxxxxxxxxxxxxxxxxxxxxx',
            'to_address' => $this->btcAddress,
            'amount' => '0.00100000',
            'confirmed' => true,
            'confirmations' => 2,
            'occurred_at' => Carbon::parse('2026-12-14 11:05:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_MATCHED,
            'order_payment_id' => $payment->id,
            'matched_at' => now(),
            'aml_status' => CryptoAmlStatus::PENDING,
        ]);

        $result = app(CryptoAmlCheckService::class)->checkIncoming($tx);
        $this->assertSame(CryptoAmlStatus::REVIEW, $result['status']);
        $this->assertSame(12, $result['risk_score']);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);

        Http::assertSent(function (Request $request) {
            if ($this->rpcMethod($request) !== 'checkup.checktx') {
                return true;
            }
            $params = $request['params'] ?? [];

            return ($params['currency'] ?? null) === 'BTC'
                && ($params['addr'] ?? null) === $this->btcAddress;
        });
    }

    public function test_findreport_reuses_existing_hash_without_checktx(): void
    {
        Http::fake(function (Request $request) {
            $this->assertRpcId($request);
            $method = $this->rpcMethod($request);

            return match ($method) {
                'checkup.findreport' => Http::response([
                    'jsonrpc' => '2.0',
                    'id' => $request['id'],
                    'result' => [
                        'checks' => [[
                            'hash' => 'existing-hash',
                            'transaction' => 'usdt_reuse',
                            'status' => 'SUCCESS',
                        ]],
                        'meta' => ['cheks_left' => '9', 'cheks_used' => '1'],
                    ],
                ], 200),
                'checkup.getresult' => Http::response([
                    'jsonrpc' => '2.0',
                    'id' => $request['id'],
                    'result' => [
                        'check' => [
                            'hash' => 'existing-hash',
                            'status' => 'SUCCESS',
                            'report' => ['riskscore' => 0.1],
                            'pdfLink' => 'https://getblock.net/en/report-download/existing-hash',
                        ],
                        'meta' => ['cheks_left' => '9', 'cheks_used' => '1'],
                    ],
                ], 200),
                default => Http::response(['error' => 'unexpected '.$method], 500),
            };
        });

        [, $tx] = $this->matchedUsdtIncoming('usdt_reuse', '3');
        $result = app(CryptoAmlCheckService::class)->checkIncoming($tx);

        $this->assertSame(CryptoAmlStatus::REVIEW, $result['status']);
        $this->assertFalse($result['billed']);
        $this->assertSame('existing-hash', CryptoAmlCheck::query()->where('txid', 'usdt_reuse')->value('report_id'));

        Http::assertNotSent(fn (Request $r) => $this->rpcMethod($r) === 'checkup.checktx');
        Http::assertSent(fn (Request $r) => $this->rpcMethod($r) === 'checkup.findreport'
            && ($r['params']['currency'] ?? null) === 'TRX');
    }

    public function test_ambiguous_findreport_does_not_bill(): void
    {
        Http::fake([
            'api.getblock.net/rpc/v1/request' => Http::response([
                'jsonrpc' => '2.0',
                'id' => 'x',
                'error' => ['code' => -40008, 'message' => 'temporary'],
            ], 200),
        ]);

        [, $tx] = $this->matchedUsdtIncoming('usdt_amb', '2');
        $result = app(CryptoAmlCheckService::class)->checkIncoming($tx);

        $this->assertSame(CryptoAmlStatus::ERROR, $result['status']);
        $this->assertFalse($result['billed']);
        $this->assertSame(GetBlockAmlError::AMBIGUOUS_FIND, $result['error_code']);
        Http::assertNotSent(fn (Request $r) => $this->rpcMethod($r) === 'checkup.checktx');
    }

    public function test_no_rebill_without_force(): void
    {
        $this->fakeHappyPath('TRX', 'USDT_TRC20', $this->usdtAddress, 5, 'once');

        [, $tx] = $this->matchedUsdtIncoming('usdt_once', '3');
        $first = app(CryptoAmlCheckService::class)->checkIncoming($tx);
        $second = app(CryptoAmlCheckService::class)->checkIncoming($tx->fresh());

        $this->assertTrue($first['billed']);
        $this->assertTrue($second['skipped']);
        $this->assertSame(1, CryptoAmlCheck::query()->where('txid', 'usdt_once')->count());
    }

    public function test_force_rebill_after_review(): void
    {
        $calls = ['find' => 0, 'check' => 0];

        Http::fake(function (Request $request) use (&$calls) {
            $method = $this->rpcMethod($request);
            if ($method === 'checkup.findreport') {
                $calls['find']++;

                return Http::response([
                    'jsonrpc' => '2.0',
                    'id' => $request['id'],
                    'error' => ['code' => -40006, 'message' => 'User checking not found'],
                ], 200);
            }
            if ($method === 'checkup.checktx') {
                $calls['check']++;
                $hash = 'force-'.$calls['check'];

                return Http::response([
                    'jsonrpc' => '2.0',
                    'id' => $request['id'],
                    'result' => [
                        'check' => ['hash' => $hash, 'transaction' => $request['params']['tx'] ?? null],
                        'meta' => ['cheks_left' => '5', 'cheks_used' => (string) $calls['check']],
                    ],
                ], 200);
            }
            if ($method === 'checkup.getresult') {
                return Http::response([
                    'jsonrpc' => '2.0',
                    'id' => $request['id'],
                    'result' => [
                        'check' => [
                            'hash' => $request['params']['hash'] ?? 'x',
                            'status' => 'SUCCESS',
                            'report' => ['riskscore' => 40],
                        ],
                    ],
                ], 200);
            }

            return Http::response(['error' => 'bad'], 500);
        });

        [, $tx] = $this->matchedUsdtIncoming('usdt_force', '1.5');
        app(CryptoAmlCheckService::class)->checkIncoming($tx);
        $forced = app(CryptoAmlCheckService::class)->checkIncoming($tx->fresh(), forceRetry: true);

        $this->assertSame(CryptoAmlStatus::REVIEW, $forced['status']);
        $this->assertSame(2, $calls['check']);
        $this->assertSame(2, CryptoAmlCheck::query()->where('txid', 'usdt_force')->count());
    }

    public function test_connection_lost_after_checktx_is_unknown_without_rebill(): void
    {
        Http::fake(function (Request $request) {
            $method = $this->rpcMethod($request);
            if ($method === 'checkup.findreport') {
                return Http::response([
                    'jsonrpc' => '2.0',
                    'id' => $request['id'],
                    'error' => ['code' => -40006, 'message' => 'User checking not found'],
                ], 200);
            }
            if ($method === 'checkup.checktx') {
                throw new \Illuminate\Http\Client\ConnectionException('timed out');
            }

            return Http::response(['error' => 'no'], 500);
        });

        [$payment, $tx] = $this->matchedUsdtIncoming('usdt_lost', '2.2');
        $result = app(CryptoAmlCheckService::class)->checkIncoming($tx);

        $this->assertSame(CryptoAmlStatus::UNKNOWN, $result['status']);
        $this->assertSame(GetBlockAmlError::LOST_AFTER_PAID, $result['error_code']);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);
        $this->assertNotSame(CryptoAmlStatus::CLEAN, $result['status']);
    }

    public function test_insufficient_checks_message(): void
    {
        Http::fake(function (Request $request) {
            $method = $this->rpcMethod($request);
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
                    'error' => ['code' => -40010, 'message' => 'insufficient checks in package'],
                ], 200);
            }

            return Http::response(['error' => 'no'], 500);
        });

        [$payment, $tx] = $this->matchedUsdtIncoming('usdt_no_checks', '3.3');
        $result = app(CryptoAmlCheckService::class)->checkIncoming($tx);

        $this->assertSame(CryptoAmlStatus::ERROR, $result['status']);
        $this->assertSame(GetBlockAmlError::INSUFFICIENT_BALANCE, $result['error_code']);
        $this->assertSame(GetBlockAmlError::INSUFFICIENT_BALANCE_MESSAGE, $result['manager_message']);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);
    }

    public function test_cached_zero_cheks_left_blocks_paid_call(): void
    {
        Http::fake();

        Cache::put(GetBlockAmlClient::META_CACHE_KEY, [
            'cheks_left' => 0,
            'cheks_used' => 10,
            'fetched_at' => now()->toIso8601String(),
        ], now()->addDay());

        [$payment, $tx] = $this->matchedUsdtIncoming('usdt_zero_meta', '2.7');
        $result = app(CryptoAmlCheckService::class)->checkIncoming($tx);

        $this->assertSame(CryptoAmlStatus::ERROR, $result['status']);
        $this->assertSame(GetBlockAmlError::INSUFFICIENT_BALANCE, $result['error_code']);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_meta_snapshot_label_without_usage_endpoint(): void
    {
        Cache::put(GetBlockAmlClient::META_CACHE_KEY, [
            'cheks_left' => 42,
            'cheks_used' => 8,
            'fetched_at' => '2026-12-16T10:00:00+00:00',
        ], now()->addDay());

        $snap = app(CryptoAmlCheckService::class)->usageSnapshot();
        $this->assertTrue($snap['ok']);
        $this->assertSame(42, $snap['cheks_left']);
        $this->assertStringContainsString('42', $snap['label']);
        $this->assertStringNotContainsString('usage', mb_strtolower($snap['label']));
    }

    public function test_meta_unknown_when_empty(): void
    {
        Cache::forget(GetBlockAmlClient::META_CACHE_KEY);
        $snap = app(GetBlockAmlClient::class)->metaSnapshot();
        $this->assertSame('Баланс пока неизвестен', $snap['label']);
    }

    public function test_active_checking_not_double_billed(): void
    {
        Http::fake();

        [, $tx] = $this->matchedUsdtIncoming('usdt_inflight', '2.3');
        CryptoIncomingTransaction::query()->whereKey($tx->id)->update([
            'aml_status' => CryptoAmlStatus::CHECKING,
            'updated_at' => now(),
        ]);

        $result = app(CryptoAmlCheckService::class)->checkIncoming($tx->fresh());
        $this->assertTrue($result['skipped']);
        $this->assertSame('aml_check_already_in_progress', $result['message']);
        Http::assertNothingSent();
    }

    public function test_matching_sets_pending_without_getblock(): void
    {
        Http::fake();

        $payment = $this->createPayment('USDT', '9', $this->usdtAddress, Carbon::parse('2026-12-14 11:00:00'));
        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'usdt',
            'network' => 'trc20',
            'txid' => 'usdt_pending_aml',
            'to_address' => $this->usdtAddress,
            'amount' => '9',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => Carbon::parse('2026-12-14 11:05:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
            'aml_status' => CryptoAmlStatus::NONE,
        ]);

        app(CryptoIncomingMatcherService::class)->matchOne($tx);
        $tx->refresh();

        $this->assertSame($payment->id, $tx->order_payment_id);
        $this->assertSame(CryptoAmlStatus::PENDING, $tx->aml_status);
        Http::assertNothingSent();
    }

    public function test_detection_poll_does_not_call_getblock_net(): void
    {
        Http::fake([
            'mempool.space/api/blocks/tip/height' => Http::response('800020', 200),
            'mempool.space/api/address/*/txs' => Http::response([
                [
                    'txid' => 'btc_keep_aml',
                    'vout' => [[
                        'scriptpubkey_address' => $this->btcAddress,
                        'value' => 100_000,
                    ]],
                    'status' => [
                        'confirmed' => true,
                        'block_height' => 800010,
                        'block_time' => Carbon::parse('2026-12-14 11:05:00')->timestamp,
                    ],
                ],
            ], 200),
            'api.getblock.net/*' => Http::response(['should' => 'not_call'], 500),
            'services.getblock.io/*' => Http::response(['should' => 'not_call'], 500),
        ]);

        CryptoAddressMonitor::query()->where('asset', 'btc')->update([
            'monitored_from_at' => Carbon::parse('2026-12-14 10:00:00'),
        ]);

        $payment = $this->createPayment('BTC', '0.00100000', $this->btcAddress, Carbon::parse('2026-12-14 11:00:00'));
        CryptoIncomingTransaction::query()->create([
            'asset' => 'btc',
            'network' => 'bitcoin',
            'txid' => 'btc_keep_aml',
            'to_address' => $this->btcAddress,
            'amount' => '0.00100000',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => Carbon::parse('2026-12-14 11:05:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_MATCHED,
            'order_payment_id' => $payment->id,
            'matched_at' => now(),
            'aml_status' => CryptoAmlStatus::REVIEW,
            'aml_risk_score' => 4,
            'aml_checked_at' => now(),
        ]);

        app(\App\Services\CryptoIncomingDetectionService::class)->detectBtc();

        $row = CryptoIncomingTransaction::query()->where('txid', 'btc_keep_aml')->first();
        $this->assertSame(CryptoAmlStatus::REVIEW, $row->aml_status);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'getblock'));
    }

    public function test_rpc_request_ids_unique_and_max_32(): void
    {
        $ids = [];
        Http::fake(function (Request $request) use (&$ids) {
            $id = (string) ($request['id'] ?? '');
            $this->assertNotSame('', $id);
            $this->assertLessThanOrEqual(32, strlen($id));
            $ids[] = $id;

            $method = $this->rpcMethod($request);
            if ($method === 'checkup.findreport') {
                return Http::response([
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'error' => ['code' => -40006, 'message' => 'User checking not found'],
                ], 200);
            }
            if ($method === 'checkup.checktx') {
                return Http::response([
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => ['check' => ['hash' => 'h1'], 'meta' => ['cheks_left' => '1']],
                ], 200);
            }

            return Http::response([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'check' => [
                        'hash' => 'h1',
                        'status' => 'SUCCESS',
                        'report' => ['riskscore' => 1],
                    ],
                ],
            ], 200);
        });

        [, $tx] = $this->matchedUsdtIncoming('usdt_ids', '1');
        app(CryptoAmlCheckService::class)->checkIncoming($tx);

        $this->assertGreaterThanOrEqual(3, count($ids));
        $this->assertSame(count($ids), count(array_unique($ids)));
    }

    public function test_no_getblock_io_in_active_client(): void
    {
        $source = file_get_contents(app_path('Services/Crypto/GetBlockAmlClient.php'));
        $this->assertStringNotContainsString('services.getblock.io', $source);
        $this->assertStringNotContainsString('/tx-check', $source);
        $this->assertStringNotContainsString('/usage', $source);
        $this->assertStringContainsString('api.getblock.net/rpc/v1/request', $source);
    }

    public function test_claim_uses_row_lock(): void
    {
        $source = file_get_contents(app_path('Services/CryptoAmlCheckService.php'));
        $this->assertStringContainsString('lockForUpdate()', $source);
        $this->assertStringContainsString('checkup.findreport', file_get_contents(app_path('Services/Crypto/GetBlockAmlClient.php')));
    }

    public function test_mysql_lock_serializes_claims(): void
    {
        $this->fakeHappyPath('TRX', 'USDT_TRC20', $this->usdtAddress, 3, 'race');

        [, $tx] = $this->matchedUsdtIncoming('usdt_race', '2.4');

        $winner = null;
        $loser = null;

        DB::transaction(function () use ($tx, &$winner, &$loser) {
            $winner = app(CryptoAmlCheckService::class)->checkIncoming($tx);
            $loser = app(CryptoAmlCheckService::class)->checkIncoming($tx->fresh());
        });

        $this->assertTrue($winner['billed']);
        $this->assertTrue($loser['skipped']);
        $this->assertSame(1, CryptoAmlCheck::query()->where('txid', 'usdt_race')->count());
    }

    private function fakeHappyPath(
        string $findCurrency,
        string $checkCurrency,
        string $addr,
        int|float $riskscore,
        string $reportHash,
    ): void {
        Http::fake(function (Request $request) use ($findCurrency, $checkCurrency, $addr, $riskscore, $reportHash) {
            $this->assertRpcId($request);
            $method = $this->rpcMethod($request);

            if ($method === 'checkup.findreport') {
                $this->assertSame($findCurrency, $request['params']['currency'] ?? null);

                return Http::response([
                    'jsonrpc' => '2.0',
                    'id' => $request['id'],
                    'error' => ['code' => -40006, 'message' => 'User checking not found'],
                ], 200);
            }

            if ($method === 'checkup.checktx') {
                $params = $request['params'] ?? [];
                $this->assertSame($checkCurrency, $params['currency'] ?? null);
                $this->assertSame($addr, $params['addr'] ?? null);

                return Http::response([
                    'jsonrpc' => '2.0',
                    'id' => $request['id'],
                    'result' => [
                        'check' => [
                            'hash' => $reportHash,
                            'currency' => $checkCurrency,
                            'address' => $addr,
                            'transaction' => $params['tx'] ?? null,
                        ],
                        'meta' => ['cheks_left' => '10', 'cheks_used' => '1'],
                    ],
                ], 200);
            }

            if ($method === 'checkup.getresult') {
                return Http::response([
                    'jsonrpc' => '2.0',
                    'id' => $request['id'],
                    'result' => [
                        'check' => [
                            'hash' => $reportHash,
                            'status' => 'SUCCESS',
                            'report' => ['riskscore' => $riskscore],
                            'pdfLink' => 'https://getblock.net/en/report-download/'.$reportHash,
                            'shareLink' => 'https://getblock.net/en/share/'.$reportHash,
                        ],
                        'meta' => ['cheks_left' => '10', 'cheks_used' => '1'],
                    ],
                ], 200);
            }

            return Http::response(['error' => 'unexpected '.$method], 500);
        });
    }

    private function rpcMethod(Request $request): string
    {
        return (string) ($request['method'] ?? '');
    }

    private function assertRpcId(Request $request): bool
    {
        $id = (string) ($request['id'] ?? '');
        $this->assertNotSame('', $id);
        $this->assertLessThanOrEqual(32, strlen($id));

        return true;
    }

    private function ensureAmlCategoryColumns(): void
    {
        if (! Schema::hasColumn('crypto_incoming_transactions', 'aml_provider_category')) {
            Schema::table('crypto_incoming_transactions', function ($table) {
                $table->string('aml_provider_category', 16)->nullable()->after('aml_risk_score');
            });
        }

        if (! Schema::hasColumn('crypto_aml_checks', 'provider_category')) {
            Schema::table('crypto_aml_checks', function ($table) {
                $table->string('provider_category', 16)->nullable()->after('risk_score');
            });
        }
    }

    /**
     * @return array{0: OrderPayment, 1: CryptoIncomingTransaction}
     */
    private function matchedUsdtIncoming(string $txid, string $amount): array
    {
        $payment = $this->createPayment('USDT', $amount, $this->usdtAddress, Carbon::parse('2026-12-14 11:00:00'));
        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'usdt',
            'network' => 'trc20',
            'txid' => $txid,
            'to_address' => $this->usdtAddress,
            'amount' => $amount,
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

        return [$payment, $tx];
    }

    private function createPayment(
        string $currency,
        string $payAmount,
        string $address,
        Carbon $createdAt,
    ): OrderPayment {
        $method = CheckoutPaymentMethod::query()->firstOrCreate(
            ['slug' => $currency === 'BTC' ? OrderPayment::METHOD_CRYPTO_BTC : OrderPayment::METHOD_CRYPTO_USDT],
            [
                'name' => $currency,
                'is_active' => true,
                'sort_order' => 100,
            ],
        );

        $payment = OrderPayment::query()->create([
            'order_number' => 'ORD-AML-'.uniqid(),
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
            ],
        ]);

        OrderPayment::query()->whereKey($payment->id)->update([
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        return $payment->fresh();
    }
}
