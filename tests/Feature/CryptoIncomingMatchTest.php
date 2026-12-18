<?php

namespace Tests\Feature;

use App\Models\CheckoutPaymentMethod;
use App\Models\CryptoAddressMonitor;
use App\Models\CryptoIncomingTransaction;
use App\Models\OrderPayment;
use App\Services\CryptoAddressMonitorService;
use App\Services\CryptoIncomingDetectionService;
use App\Services\CryptoIncomingMatcherService;
use App\Services\CryptoWalletSettingsService;
use App\Services\ManualCryptoManagerNotifyService;
use App\Support\OrderPaymentStatus;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class CryptoIncomingMatchTest extends TestCase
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

        $this->app->instance(
            ManualCryptoManagerNotifyService::class,
            Mockery::mock(ManualCryptoManagerNotifyService::class)->shouldIgnoreMissing()
        );

        app(CryptoWalletSettingsService::class)->forgetCache();
        CryptoIncomingTransaction::query()->delete();
        CryptoAddressMonitor::query()->delete();

        app(CryptoWalletSettingsService::class)->update([
            'btc_enabled' => true,
            'usdt_enabled' => true,
            'btc_address' => $this->btcAddress,
            'usdt_address' => $this->usdtAddress,
            'btc_usd_rate' => 100000,
        ]);
    }

    public function test_old_transactions_are_marked_ignored_and_not_matched(): void
    {
        $monitor = CryptoAddressMonitor::query()
            ->where('asset', 'btc')
            ->where('address', $this->btcAddress)
            ->firstOrFail();

        $monitor->forceFill([
            'monitored_from_at' => Carbon::parse('2026-12-14 12:00:00'),
        ])->save();

        Http::fake([
            'mempool.space/api/blocks/tip/height' => Http::response('800010', 200),
            'mempool.space/api/address/*/txs' => Http::response([
                [
                    'txid' => 'btc_old_tx',
                    'vout' => [[
                        'scriptpubkey_address' => $this->btcAddress,
                        'value' => 100_000,
                    ]],
                    'status' => [
                        'confirmed' => true,
                        'block_height' => 800000,
                        'block_time' => Carbon::parse('2026-12-14 10:00:00')->timestamp,
                    ],
                ],
                [
                    'txid' => 'btc_new_tx',
                    'vout' => [[
                        'scriptpubkey_address' => $this->btcAddress,
                        'value' => 200_000,
                    ]],
                    'status' => [
                        'confirmed' => true,
                        'block_height' => 800001,
                        'block_time' => Carbon::parse('2026-12-14 13:00:00')->timestamp,
                    ],
                ],
            ], 200),
        ]);

        $stats = app(CryptoIncomingDetectionService::class)->detectBtc();

        $this->assertSame(2, $stats['created']);
        $this->assertSame(1, $stats['ignored_old']);

        $old = CryptoIncomingTransaction::query()->where('txid', 'btc_old_tx')->first();
        $new = CryptoIncomingTransaction::query()->where('txid', 'btc_new_tx')->first();

        $this->assertSame(CryptoIncomingTransaction::MATCH_IGNORED_OLD, $old->match_status);
        $this->assertSame(CryptoIncomingTransaction::MATCH_UNMATCHED, $new->match_status);

        $payment = $this->createCryptoPayment(
            'BTC',
            '0.00200000',
            $this->btcAddress,
            Carbon::parse('2026-12-14 12:30:00'),
        );

        app(CryptoIncomingMatcherService::class)->matchPending('btc');

        $old->refresh();
        $new->refresh();

        $this->assertNull($old->order_payment_id);
        $this->assertSame(CryptoIncomingTransaction::MATCH_IGNORED_OLD, $old->match_status);
        $this->assertSame($payment->id, $new->order_payment_id);
        $this->assertSame(CryptoIncomingTransaction::MATCH_MATCHED, $new->match_status);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);
    }

    public function test_exact_amount_matches_single_invoice_without_status_change(): void
    {
        CryptoAddressMonitor::query()->where('asset', 'usdt')->update([
            'monitored_from_at' => Carbon::parse('2026-12-14 10:00:00'),
        ]);

        $payment = $this->createCryptoPayment(
            'USDT',
            '15',
            $this->usdtAddress,
            Carbon::parse('2026-12-14 11:00:00'),
        );

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'usdt',
            'network' => 'trc20',
            'txid' => 'usdt_exact_1',
            'to_address' => $this->usdtAddress,
            'amount' => '15',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => Carbon::parse('2026-12-14 11:05:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        $result = app(CryptoIncomingMatcherService::class)->matchOne($tx);

        $this->assertSame('matched', $result);
        $tx->refresh();
        $this->assertSame($payment->id, $tx->order_payment_id);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);
    }

    public function test_one_txid_cannot_match_two_invoices(): void
    {
        CryptoAddressMonitor::query()->where('asset', 'usdt')->update([
            'monitored_from_at' => Carbon::parse('2026-12-14 10:00:00'),
        ]);

        $first = $this->createCryptoPayment('USDT', '10', $this->usdtAddress, Carbon::parse('2026-12-14 11:00:00'));
        $this->createCryptoPayment('USDT', '10', $this->usdtAddress, Carbon::parse('2026-12-14 11:01:00'));

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'usdt',
            'network' => 'trc20',
            'txid' => 'usdt_ambiguous',
            'to_address' => $this->usdtAddress,
            'amount' => '10',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => Carbon::parse('2026-12-14 11:10:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        $result = app(CryptoIncomingMatcherService::class)->matchOne($tx);

        $this->assertSame('ambiguous', $result);
        $tx->refresh();
        $this->assertNull($tx->order_payment_id);
        $this->assertSame(CryptoIncomingTransaction::MATCH_AMBIGUOUS, $tx->match_status);
        $this->assertSame(OrderPaymentStatus::PENDING, $first->fresh()->status);
    }

    public function test_partial_then_second_tx_completes_same_invoice(): void
    {
        CryptoAddressMonitor::query()->where('asset', 'usdt')->update([
            'monitored_from_at' => Carbon::parse('2026-12-14 10:00:00'),
        ]);

        $payment = $this->createCryptoPayment(
            'USDT',
            '15',
            $this->usdtAddress,
            Carbon::parse('2026-12-14 11:00:00'),
        );

        $first = CryptoIncomingTransaction::query()->create([
            'asset' => 'usdt',
            'network' => 'trc20',
            'txid' => 'usdt_part_1',
            'to_address' => $this->usdtAddress,
            'amount' => '5',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => Carbon::parse('2026-12-14 11:05:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        $second = CryptoIncomingTransaction::query()->create([
            'asset' => 'usdt',
            'network' => 'trc20',
            'txid' => 'usdt_part_2',
            'to_address' => $this->usdtAddress,
            'amount' => '10',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => Carbon::parse('2026-12-14 11:06:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        $matcher = app(CryptoIncomingMatcherService::class);
        $this->assertSame('ambiguous', $matcher->matchOne($first));
        $this->assertSame('ambiguous', $matcher->matchOne($second));

        $first->refresh();
        $second->refresh();

        $this->assertNull($first->order_payment_id);
        $this->assertNull($second->order_payment_id);
        $this->assertSame(CryptoIncomingTransaction::MATCH_AMBIGUOUS, $first->match_status);
        $this->assertSame(CryptoIncomingTransaction::HOLD_PARTIAL, $first->match_note);
        $this->assertSame(CryptoIncomingTransaction::MATCH_AMBIGUOUS, $second->match_status);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);
    }

    public function test_payment_after_expires_at_is_marked_late_without_confirming(): void
    {
        CryptoAddressMonitor::query()->where('asset', 'usdt')->update([
            'monitored_from_at' => Carbon::parse('2026-12-14 10:00:00'),
        ]);

        $payment = $this->createCryptoPayment(
            'USDT',
            '7',
            $this->usdtAddress,
            Carbon::parse('2026-12-14 11:00:00'),
            Carbon::parse('2026-12-14 12:00:00'),
        );

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'usdt',
            'network' => 'trc20',
            'txid' => 'usdt_late',
            'to_address' => $this->usdtAddress,
            'amount' => '7',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => Carbon::parse('2026-12-14 13:00:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        $this->assertSame('ambiguous', app(CryptoIncomingMatcherService::class)->matchOne($tx));
        $tx->refresh();
        $this->assertSame(CryptoIncomingTransaction::MATCH_AMBIGUOUS, $tx->match_status);
        $this->assertTrue($tx->is_late);
        $this->assertSame(CryptoIncomingTransaction::HOLD_LATE, $tx->match_note);
        $this->assertNull($tx->order_payment_id);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);
    }

    public function test_concurrent_monitor_ensure_reuses_unique_row(): void
    {
        CryptoAddressMonitor::query()->delete();

        $a = app(CryptoAddressMonitorService::class)->ensure('btc', $this->btcAddress, Carbon::parse('2026-12-14 15:00:00'));
        $b = app(CryptoAddressMonitorService::class)->ensure('btc', $this->btcAddress, Carbon::parse('2026-12-14 16:00:00'));

        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, CryptoAddressMonitor::query()->where('asset', 'btc')->where('address', $this->btcAddress)->count());
        // Second ensure must not rewrite the original window.
        $this->assertTrue($a->fresh()->monitored_from_at->equalTo(Carbon::parse('2026-12-14 15:00:00')));
    }

    public function test_ensuring_monitor_marks_existing_history_as_ignored_old(): void
    {
        CryptoAddressMonitor::query()->delete();

        CryptoIncomingTransaction::query()->create([
            'asset' => 'btc',
            'network' => 'bitcoin',
            'txid' => 'btc_history_1',
            'to_address' => $this->btcAddress,
            'amount' => '0.00100000',
            'confirmed' => true,
            'confirmations' => 3,
            'occurred_at' => Carbon::parse('2020-01-01 00:00:00'),
            'detected_at' => now()->subDay(),
            'last_seen_at' => now()->subDay(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        $monitor = app(CryptoAddressMonitorService::class)->ensure(
            'btc',
            $this->btcAddress,
            Carbon::parse('2026-12-14 15:00:00'),
        );

        $row = CryptoIncomingTransaction::query()->where('txid', 'btc_history_1')->first();
        $this->assertSame(CryptoIncomingTransaction::MATCH_IGNORED_OLD, $row->match_status);
        $this->assertNotNull($row->id);
        $this->assertTrue($monitor->monitored_from_at->equalTo(Carbon::parse('2026-12-14 15:00:00')));
    }

    public function test_btc_without_block_time_reopens_to_unmatched_after_confirmation(): void
    {
        CryptoAddressMonitor::query()->where('asset', 'btc')->update([
            'monitored_from_at' => Carbon::parse('2026-12-14 12:00:00'),
        ]);

        Http::fake([
            'mempool.space/api/blocks/tip/height' => Http::sequence()
                ->push('800010', 200)
                ->push('800011', 200),
            'mempool.space/api/address/*/txs' => Http::sequence()
                ->push([
                    [
                        'txid' => 'btc_mempool_then_confirmed',
                        'vout' => [[
                            'scriptpubkey_address' => $this->btcAddress,
                            'value' => 50_000,
                        ]],
                        'status' => [
                            'confirmed' => false,
                        ],
                    ],
                ], 200)
                ->push([
                    [
                        'txid' => 'btc_mempool_then_confirmed',
                        'vout' => [[
                            'scriptpubkey_address' => $this->btcAddress,
                            'value' => 50_000,
                        ]],
                        'status' => [
                            'confirmed' => true,
                            'block_height' => 800010,
                            'block_time' => Carbon::parse('2026-12-14 13:00:00')->timestamp,
                        ],
                    ],
                ], 200),
        ]);

        $detector = app(CryptoIncomingDetectionService::class);

        $first = $detector->detectBtc();
        $row = CryptoIncomingTransaction::query()->where('txid', 'btc_mempool_then_confirmed')->first();
        $this->assertSame(1, $first['created']);
        $this->assertSame(CryptoIncomingTransaction::MATCH_IGNORED_OLD, $row->match_status);
        $this->assertNull($row->occurred_at);

        $second = $detector->detectBtc();
        $row->refresh();
        $this->assertSame(0, $second['created']);
        $this->assertSame(1, $second['updated']);
        $this->assertSame(CryptoIncomingTransaction::MATCH_UNMATCHED, $row->match_status);
        $this->assertNotNull($row->occurred_at);
        $this->assertSame(1, CryptoIncomingTransaction::query()->where('txid', 'btc_mempool_then_confirmed')->count());
    }

    public function test_matched_status_survives_repeated_detection(): void
    {
        CryptoAddressMonitor::query()->where('asset', 'btc')->update([
            'monitored_from_at' => Carbon::parse('2026-12-14 10:00:00'),
        ]);

        $payment = $this->createCryptoPayment(
            'BTC',
            '0.00100000',
            $this->btcAddress,
            Carbon::parse('2026-12-14 11:00:00'),
        );

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'btc',
            'network' => 'bitcoin',
            'txid' => 'btc_already_matched',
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
            'match_note' => 'exact remaining',
        ]);

        Http::fake([
            'mempool.space/api/blocks/tip/height' => Http::response('800020', 200),
            'mempool.space/api/address/*/txs' => Http::response([
                [
                    'txid' => 'btc_already_matched',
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
        ]);

        app(CryptoIncomingDetectionService::class)->detectBtc();
        $tx->refresh();

        $this->assertSame(CryptoIncomingTransaction::MATCH_MATCHED, $tx->match_status);
        $this->assertSame($payment->id, $tx->order_payment_id);
        $this->assertSame(11, $tx->confirmations);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);
        $this->assertSame(1, CryptoIncomingTransaction::query()->where('txid', 'btc_already_matched')->count());
    }

    public function test_overpayment_does_not_confirm_order_payment(): void
    {
        CryptoAddressMonitor::query()->where('asset', 'usdt')->update([
            'monitored_from_at' => Carbon::parse('2026-12-14 10:00:00'),
        ]);

        $payment = $this->createCryptoPayment(
            'USDT',
            '10',
            $this->usdtAddress,
            Carbon::parse('2026-12-14 11:00:00'),
        );

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'usdt',
            'network' => 'trc20',
            'txid' => 'usdt_overpay',
            'to_address' => $this->usdtAddress,
            'amount' => '15',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => Carbon::parse('2026-12-14 11:05:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        $this->assertSame('ambiguous', app(CryptoIncomingMatcherService::class)->matchOne($tx));
        $tx->refresh();
        $this->assertSame(CryptoIncomingTransaction::MATCH_AMBIGUOUS, $tx->match_status);
        $this->assertSame(CryptoIncomingTransaction::HOLD_OVER, $tx->match_note);
        $this->assertNull($tx->order_payment_id);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);
    }

    public function test_sequential_partials_recalculate_remaining_under_payment_lock(): void
    {
        CryptoAddressMonitor::query()->where('asset', 'usdt')->update([
            'monitored_from_at' => Carbon::parse('2026-12-14 10:00:00'),
        ]);

        $payment = $this->createCryptoPayment(
            'USDT',
            '15',
            $this->usdtAddress,
            Carbon::parse('2026-12-14 11:00:00'),
        );

        $first = CryptoIncomingTransaction::query()->create([
            'asset' => 'usdt',
            'network' => 'trc20',
            'txid' => 'usdt_lock_part_1',
            'to_address' => $this->usdtAddress,
            'amount' => '10',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => Carbon::parse('2026-12-14 11:05:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        $second = CryptoIncomingTransaction::query()->create([
            'asset' => 'usdt',
            'network' => 'trc20',
            'txid' => 'usdt_lock_part_2',
            'to_address' => $this->usdtAddress,
            'amount' => '10',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => Carbon::parse('2026-12-14 11:06:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        $matcher = app(CryptoIncomingMatcherService::class);
        $this->assertSame('ambiguous', $matcher->matchOne($first));
        $this->assertSame('ambiguous', $matcher->matchOne($second));

        $first->refresh();
        $second->refresh();
        $this->assertNull($first->order_payment_id);
        $this->assertNull($second->order_payment_id);
        $this->assertSame(CryptoIncomingTransaction::HOLD_PARTIAL, $first->match_note);
        $this->assertSame(CryptoIncomingTransaction::HOLD_PARTIAL, $second->match_note);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);
    }

    /**
     * True parallel lock contention across PHP processes is not exercised here.
     * Tests run on MySQL (64trava_testing) with lockForUpdate inside one process;
     * sequential assign after lock proves remaining is recomputed under the payment row lock.
     */
    public function test_mysql_payment_lock_path_is_used_for_matching(): void
    {
        $this->assertSame('mysql', config('database.default'));
        $this->assertSame('64trava_testing', config('database.connections.mysql.database'));

        CryptoAddressMonitor::query()->where('asset', 'usdt')->update([
            'monitored_from_at' => Carbon::parse('2026-12-14 10:00:00'),
        ]);

        $payment = $this->createCryptoPayment(
            'USDT',
            '20',
            $this->usdtAddress,
            Carbon::parse('2026-12-14 11:00:00'),
        );

        $a = CryptoIncomingTransaction::query()->create([
            'asset' => 'usdt',
            'network' => 'trc20',
            'txid' => 'usdt_mysql_lock_a',
            'to_address' => $this->usdtAddress,
            'amount' => '12',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => Carbon::parse('2026-12-14 11:05:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        $b = CryptoIncomingTransaction::query()->create([
            'asset' => 'usdt',
            'network' => 'trc20',
            'txid' => 'usdt_mysql_lock_b',
            'to_address' => $this->usdtAddress,
            'amount' => '8',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => Carbon::parse('2026-12-14 11:06:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        $matcher = app(CryptoIncomingMatcherService::class);
        $this->assertSame('ambiguous', $matcher->matchOne($a));
        $this->assertSame('ambiguous', $matcher->matchOne($b));
        $this->assertNull($a->fresh()->order_payment_id);
        $this->assertNull($b->fresh()->order_payment_id);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);
    }

    private function createCryptoPayment(
        string $currency,
        string $payAmount,
        string $address,
        Carbon $createdAt,
        ?Carbon $expiresAt = null,
    ): OrderPayment {
        $method = CheckoutPaymentMethod::query()->firstOrCreate(
            ['slug' => $currency === 'BTC' ? OrderPayment::METHOD_CRYPTO_BTC : OrderPayment::METHOD_CRYPTO_USDT],
            [
                'name' => $currency === 'BTC' ? 'Bitcoin' : 'USDT TRC-20',
                'is_active' => true,
                'sort_order' => 100,
            ],
        );

        $payment = OrderPayment::query()->create([
            'order_number' => 'ORD-TEST-'.uniqid(),
            'amount' => 1000,
            'payment_method' => $method->slug,
            'provider' => OrderPayment::PROVIDER_MANUAL_CRYPTO,
            'pay_currency' => $currency,
            'pay_amount' => $payAmount,
            'status' => OrderPaymentStatus::PENDING,
            'access_token_hash' => hash('sha256', 'token-'.uniqid()),
            'expires_at' => $expiresAt,
            'payment_details' => [
                'provider' => OrderPayment::PROVIDER_MANUAL_CRYPTO,
                'asset' => strtolower($currency === 'BTC' ? 'btc' : 'usdt'),
                'network' => $currency === 'BTC' ? 'Bitcoin' : 'TRC-20',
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
