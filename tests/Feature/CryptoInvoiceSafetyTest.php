<?php

namespace Tests\Feature;

use App\Models\CheckoutPaymentMethod;
use App\Models\CryptoAddressMonitor;
use App\Models\CryptoIncomingTransaction;
use App\Models\OrderPayment;
use App\Models\User;
use App\Services\CryptoIncomingManualMatchService;
use App\Services\CryptoIncomingMatcherService;
use App\Services\CryptoWalletSettingsService;
use App\Services\FlowPaySettingsService;
use App\Services\ManualCryptoInvoiceExpiryService;
use App\Services\ManualCryptoInvoiceService;
use App\Services\ManualCryptoManagerNotifyService;
use App\Services\TelegramService;
use App\Support\CryptoAmlStatus;
use App\Support\OrderPaymentStatus;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class CryptoInvoiceSafetyTest extends TestCase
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

        Http::preventStrayRequests();

        $this->artisan('migrate', [
            '--path' => 'database/migrations/2026_12_18_180000_add_manual_match_fields_to_crypto_incoming_transactions.php',
            '--force' => true,
        ]);

        $this->app->instance(
            ManualCryptoManagerNotifyService::class,
            Mockery::mock(ManualCryptoManagerNotifyService::class)->shouldIgnoreMissing()
        );

        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('sendMessage')->andReturn([
            'status' => 200,
            'body' => json_encode(['ok' => true]),
        ]);
        $this->app->instance(TelegramService::class, $telegram);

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

        app(CryptoWalletSettingsService::class)->update([
            'btc_enabled' => true,
            'usdt_enabled' => true,
            'btc_address' => $this->btcAddress,
            'usdt_address' => $this->usdtAddress,
            'btc_usd_rate' => 50000,
        ]);

        CryptoAddressMonitor::query()->updateOrCreate(
            ['asset' => 'btc', 'address' => $this->btcAddress],
            ['monitored_from_at' => Carbon::parse('2026-12-14 10:00:00')],
        );
        CryptoAddressMonitor::query()->updateOrCreate(
            ['asset' => 'usdt', 'address' => $this->usdtAddress],
            ['monitored_from_at' => Carbon::parse('2026-12-14 10:00:00')],
        );
    }

    public function test_new_btc_invoice_expires_in_sixty_minutes(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-18 12:00:00'));

        $payment = $this->createInvoice('ORD-SAFE-BTC-TTL', 10000, 'btc');

        $this->assertNotNull($payment->expires_at);
        $this->assertTrue($payment->expires_at->equalTo(Carbon::parse('2026-12-18 13:00:00')));
        $this->assertSame('0.00200000', $payment->pay_amount);
        $this->assertSame('0.00200000', $payment->payment_details['base_pay_amount']);

        Carbon::setTestNow();
    }

    public function test_new_usdt_invoice_expires_in_sixty_minutes(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-18 12:00:00'));

        $payment = $this->createInvoice('ORD-SAFE-USDT-TTL', 1500, 'usdt');

        $this->assertNotNull($payment->expires_at);
        $this->assertTrue($payment->expires_at->equalTo(Carbon::parse('2026-12-18 13:00:00')));
        $this->assertSame('15.00', $payment->pay_amount);
        $this->assertSame('15.00', $payment->payment_details['base_pay_amount']);

        Carbon::setTestNow();
    }

    public function test_reopening_invoice_does_not_extend_expires_at(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-18 12:00:00'));
        $created = app(ManualCryptoInvoiceService::class)->create(
            'ORD-SAFE-REUSE',
            10000,
            'btc',
            $this->cryptoMethod(),
        );
        $expires = $created['payment']->expires_at?->toDateTimeString();

        Carbon::setTestNow(Carbon::parse('2026-12-18 12:20:00'));
        $reused = app(ManualCryptoInvoiceService::class)->createOrReuse(
            'ORD-SAFE-REUSE',
            10000,
            'btc',
            $this->cryptoMethod(),
        );

        $this->assertSame($expires, $reused['payment']->fresh()->expires_at?->toDateTimeString());
        $this->assertSame($created['payment']->pay_amount, $reused['payment']->fresh()->pay_amount);

        Carbon::setTestNow();
    }

    public function test_duplicate_active_btc_amount_is_bumped_by_one_satoshi(): void
    {
        $first = $this->createInvoice('ORD-SAFE-BTC-UNIQ-1', 10000, 'btc');
        $second = $this->createInvoice('ORD-SAFE-BTC-UNIQ-2', 10000, 'btc');

        $this->assertSame('0.00200000', $first->pay_amount);
        $this->assertSame('0.00200001', $second->pay_amount);
        $this->assertSame('0.00200000', $second->payment_details['base_pay_amount']);
        $this->assertSame('0.00200001', $second->payment_details['pay_amount']);
        $this->assertNotSame($first->pay_amount, $second->pay_amount);
    }

    public function test_duplicate_active_usdt_amount_is_bumped_by_one_cent(): void
    {
        $first = $this->createInvoice('ORD-SAFE-USDT-UNIQ-1', 1500, 'usdt');
        $second = $this->createInvoice('ORD-SAFE-USDT-UNIQ-2', 1500, 'usdt');

        $this->assertSame('15.00', $first->pay_amount);
        $this->assertSame('15.01', $second->pay_amount);
        $this->assertSame('15.00', $second->payment_details['base_pay_amount']);
        $this->assertSame('15.01', $second->payment_details['pay_amount']);
    }

    public function test_expired_and_paid_amounts_are_not_treated_as_occupied(): void
    {
        $expired = $this->createInvoice('ORD-SAFE-BTC-EXP-AMT', 10000, 'btc');
        $expired->forceFill(['status' => OrderPaymentStatus::EXPIRED])->save();

        $paid = $this->createInvoice('ORD-SAFE-BTC-PAID-AMT', 10000, 'btc');
        $paid->forceFill(['status' => OrderPaymentStatus::PAID])->save();

        $fresh = $this->createInvoice('ORD-SAFE-BTC-FREE-AMT', 10000, 'btc');

        $this->assertSame('0.00200000', $fresh->pay_amount);
    }

    public function test_underpaid_amount_stays_occupied(): void
    {
        $underpaid = $this->createInvoice('ORD-SAFE-BTC-UNDER-AMT', 10000, 'btc');
        $underpaid->forceFill(['status' => OrderPaymentStatus::UNDERPAID])->save();

        $next = $this->createInvoice('ORD-SAFE-BTC-UNDER-NEXT', 10000, 'btc');

        $this->assertSame('0.00200001', $next->pay_amount);
    }

    public function test_expiry_marks_only_due_pending_without_assigned_tx(): void
    {
        $due = $this->makePayment('ORD-EXP-DUE', 'BTC', '0.01000000', $this->btcAddress, now()->subHours(2), now()->subMinute());
        $future = $this->makePayment('ORD-EXP-FUTURE', 'BTC', '0.01000001', $this->btcAddress, now()->subMinutes(10), now()->addMinutes(20));
        $historical = $this->makePayment('ORD-EXP-HIST', 'BTC', '0.01000002', $this->btcAddress, now()->subHours(3), null);
        $underpaid = $this->makePayment('ORD-EXP-UNDER', 'BTC', '0.01000003', $this->btcAddress, now()->subHours(2), now()->subMinute(), OrderPaymentStatus::UNDERPAID);
        $paid = $this->makePayment('ORD-EXP-PAID', 'BTC', '0.01000004', $this->btcAddress, now()->subHours(2), now()->subMinute(), OrderPaymentStatus::PAID);
        $review = $this->makePayment('ORD-EXP-REVIEW', 'BTC', '0.01000005', $this->btcAddress, now()->subHours(2), now()->subMinute(), OrderPaymentStatus::REVIEW);
        $rejected = $this->makePayment('ORD-EXP-REJ', 'BTC', '0.01000006', $this->btcAddress, now()->subHours(2), now()->subMinute(), OrderPaymentStatus::REJECTED);

        $assignedPayment = $this->makePayment('ORD-EXP-ASSIGNED', 'BTC', '0.01000007', $this->btcAddress, now()->subHours(2), now()->subMinute());
        CryptoIncomingTransaction::query()->create([
            'asset' => 'btc',
            'network' => 'bitcoin',
            'txid' => 'btc_assigned_keep',
            'to_address' => $this->btcAddress,
            'amount' => '0.01000007',
            'confirmed' => true,
            'confirmations' => 2,
            'occurred_at' => now()->subHour(),
            'detected_at' => now()->subHour(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_MATCHED,
            'order_payment_id' => $assignedPayment->id,
            'matched_at' => now()->subHour(),
        ]);

        app(ManualCryptoInvoiceExpiryService::class)->expireDue();

        $this->assertSame(OrderPaymentStatus::EXPIRED, $due->fresh()->status);
        $this->assertSame(OrderPaymentStatus::PENDING, $future->fresh()->status);
        $this->assertSame(OrderPaymentStatus::PENDING, $historical->fresh()->status);
        $this->assertNull($historical->fresh()->expires_at);
        $this->assertSame(OrderPaymentStatus::UNDERPAID, $underpaid->fresh()->status);
        $this->assertSame(OrderPaymentStatus::PAID, $paid->fresh()->status);
        $this->assertSame(OrderPaymentStatus::REVIEW, $review->fresh()->status);
        $this->assertSame(OrderPaymentStatus::REJECTED, $rejected->fresh()->status);
        $this->assertSame(OrderPaymentStatus::PENDING, $assignedPayment->fresh()->status);
    }

    public function test_late_tx_is_kept_unassigned_and_flagged(): void
    {
        $payment = $this->makePayment(
            'ORD-LATE-KEEP',
            'USDT',
            '7.00',
            $this->usdtAddress,
            Carbon::parse('2026-12-14 11:00:00'),
            Carbon::parse('2026-12-14 12:00:00'),
        );

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'usdt',
            'network' => 'trc20',
            'txid' => 'usdt_late_keep',
            'to_address' => $this->usdtAddress,
            'amount' => '7.00',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => Carbon::parse('2026-12-14 13:00:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        $this->assertSame('ambiguous', app(CryptoIncomingMatcherService::class)->matchOne($tx));

        $tx->refresh();
        $this->assertNull($tx->order_payment_id);
        $this->assertTrue($tx->is_late);
        $this->assertSame(CryptoIncomingTransaction::MATCH_AMBIGUOUS, $tx->match_status);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);
        $this->assertSame(1, CryptoIncomingTransaction::query()->where('txid', 'usdt_late_keep')->count());
    }

    public function test_ambiguous_tx_is_not_assigned_automatically(): void
    {
        $first = $this->makePayment('ORD-AMB-1', 'BTC', '0.00005243', $this->btcAddress, Carbon::parse('2026-12-18 06:11:26'), null);
        $second = $this->makePayment('ORD-AMB-2', 'BTC', '0.00005243', $this->btcAddress, Carbon::parse('2026-12-18 09:35:33'), null);

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'btc',
            'network' => 'bitcoin',
            'txid' => 'btc_ambiguous_control',
            'to_address' => $this->btcAddress,
            'amount' => '0.00005243',
            'confirmed' => true,
            'confirmations' => 14,
            'occurred_at' => Carbon::parse('2026-12-18 09:47:04'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        $this->assertSame('ambiguous', app(CryptoIncomingMatcherService::class)->matchOne($tx));
        app(CryptoIncomingMatcherService::class)->matchPending('btc');

        $tx->refresh();
        $this->assertSame(CryptoIncomingTransaction::MATCH_AMBIGUOUS, $tx->match_status);
        $this->assertNull($tx->order_payment_id);
        $this->assertSame(OrderPaymentStatus::PENDING, $first->fresh()->status);
        $this->assertSame(OrderPaymentStatus::PENDING, $second->fresh()->status);
    }

    public function test_manual_match_checks_asset_address_and_amount(): void
    {
        $manager = User::factory()->create();
        $payment = $this->makePayment('ORD-MAN-OK', 'BTC', '0.00005243', $this->btcAddress, Carbon::parse('2026-12-18 09:35:33'), null);
        $otherAsset = $this->makePayment('ORD-MAN-USDT', 'USDT', '0.00005243', $this->usdtAddress, Carbon::parse('2026-12-18 09:35:33'), null);
        $otherAddress = $this->makePayment('ORD-MAN-ADDR', 'BTC', '0.00005243', 'bc1qotheraddressxxxxxxxxxxxxxxxxxx000', Carbon::parse('2026-12-18 09:35:33'), null);
        $otherAmount = $this->makePayment('ORD-MAN-AMT', 'BTC', '0.00005244', $this->btcAddress, Carbon::parse('2026-12-18 09:35:33'), null);

        $tx = $this->ambiguousBtcTx('btc_manual_checks');
        $service = app(CryptoIncomingManualMatchService::class);

        $this->expectManualFailure($service, $tx, $otherAsset, $manager, 'Актив');
        $this->expectManualFailure($service, $tx, $otherAddress, $manager, 'Адрес');
        $this->expectManualFailure($service, $tx, $otherAmount, $manager, 'кандидат');

        $assigned = $service->assign($tx->fresh(), $payment, $manager, 'control order');
        $this->assertSame($payment->id, $assigned->order_payment_id);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);
    }

    public function test_manual_match_cannot_assign_same_tx_twice_and_keeps_history(): void
    {
        $manager = User::factory()->create();
        $first = $this->makePayment('ORD-MAN-A', 'BTC', '0.00005243', $this->btcAddress, Carbon::parse('2026-12-18 06:11:26'), null);
        $second = $this->makePayment('ORD-20261218-093533-430', 'BTC', '0.00005243', $this->btcAddress, Carbon::parse('2026-12-18 09:35:33'), null);
        $tx = $this->ambiguousBtcTx('7dd68807916a0b18eddbe3a22e2a66126775db8e7b23fe5101e6917e17b92de0');

        $service = app(CryptoIncomingManualMatchService::class);
        $candidates = $service->candidates($tx);
        $this->assertCount(2, $candidates);

        $assigned = $service->assign($tx, $second, $manager, 'buyer paid control order');

        $this->assertSame($second->id, $assigned->order_payment_id);
        $this->assertSame(CryptoIncomingTransaction::MATCH_SOURCE_MANUAL, $assigned->match_source);
        $this->assertSame($manager->id, $assigned->matched_by);
        $this->assertSame('buyer paid control order', $assigned->match_comment);
        $this->assertNotNull($assigned->matched_at);
        $this->assertSame(CryptoAmlStatus::PENDING, $assigned->aml_status);
        $this->assertSame(OrderPaymentStatus::PENDING, $second->fresh()->status);
        $this->assertSame(OrderPaymentStatus::PENDING, $first->fresh()->status);

        $this->expectException(RuntimeException::class);
        $service->assign($assigned->fresh(), $first, $manager, 'should fail');
    }

    public function test_late_tx_is_not_assigned_to_new_invoice_with_reused_amount(): void
    {
        $invoiceA = $this->makePayment(
            'ORD-LATE-A',
            'BTC',
            '0.00400000',
            $this->btcAddress,
            Carbon::parse('2026-12-18 10:00:00'),
            Carbon::parse('2026-12-18 11:00:00'),
        );

        Carbon::setTestNow(Carbon::parse('2026-12-18 11:05:00'));
        app(ManualCryptoInvoiceExpiryService::class)->expireDue();
        $this->assertSame(OrderPaymentStatus::EXPIRED, $invoiceA->fresh()->status);

        $invoiceB = $this->makePayment(
            'ORD-LATE-B',
            'BTC',
            '0.00400000',
            $this->btcAddress,
            Carbon::parse('2026-12-18 11:10:00'),
            Carbon::parse('2026-12-18 12:10:00'),
        );
        $this->assertSame(OrderPaymentStatus::PENDING, $invoiceB->status);
        $this->assertSame($invoiceA->pay_amount, $invoiceB->pay_amount);

        $lateTx = CryptoIncomingTransaction::query()->create([
            'asset' => 'btc',
            'network' => 'bitcoin',
            'txid' => 'btc_late_reuse_a',
            'to_address' => $this->btcAddress,
            'amount' => '0.00400000',
            'confirmed' => true,
            'confirmations' => 2,
            'occurred_at' => Carbon::parse('2026-12-18 11:20:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        $this->assertTrue($lateTx->occurred_at->gt($invoiceA->expires_at));
        $this->assertTrue($invoiceB->created_at->lte($lateTx->occurred_at));

        $this->assertSame('ambiguous', app(CryptoIncomingMatcherService::class)->matchOne($lateTx));
        $lateTx->refresh();

        $this->assertNull($lateTx->order_payment_id);
        $this->assertTrue($lateTx->is_late);
        $this->assertSame(CryptoIncomingTransaction::HOLD_REUSED, $lateTx->match_note);
        $this->assertSame(CryptoIncomingTransaction::MATCH_AMBIGUOUS, $lateTx->match_status);
        $this->assertSame(OrderPaymentStatus::EXPIRED, $invoiceA->fresh()->status);
        $this->assertSame(OrderPaymentStatus::PENDING, $invoiceB->fresh()->status);

        Carbon::setTestNow();
    }

    public function test_late_tx_stays_unassigned_after_matcher_rerun(): void
    {
        $this->test_late_tx_is_not_assigned_to_new_invoice_with_reused_amount();

        $lateTx = CryptoIncomingTransaction::query()->where('txid', 'btc_late_reuse_a')->firstOrFail();
        app(CryptoIncomingMatcherService::class)->matchPending('btc');
        $lateTx->refresh();

        $this->assertNull($lateTx->order_payment_id);
        $this->assertTrue($lateTx->is_late);
        $this->assertSame(CryptoIncomingTransaction::MATCH_AMBIGUOUS, $lateTx->match_status);
        $this->assertSame(CryptoIncomingTransaction::HOLD_REUSED, $lateTx->match_note);
    }

    public function test_redetection_does_not_reset_late_flag(): void
    {
        CryptoAddressMonitor::query()->where('asset', 'btc')->update([
            'monitored_from_at' => Carbon::parse('2026-12-18 09:00:00'),
        ]);

        $invoiceA = $this->makePayment(
            'ORD-LATE-REDETECT-A',
            'BTC',
            '0.00500000',
            $this->btcAddress,
            Carbon::parse('2026-12-18 10:00:00'),
            Carbon::parse('2026-12-18 11:00:00'),
            OrderPaymentStatus::EXPIRED,
        );

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'btc',
            'network' => 'bitcoin',
            'txid' => 'btc_late_redetect',
            'to_address' => $this->btcAddress,
            'amount' => '0.00500000',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => Carbon::parse('2026-12-18 11:30:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        app(CryptoIncomingMatcherService::class)->matchOne($tx);
        $tx->refresh();
        $this->assertTrue($tx->is_late);

        Http::fake([
            'mempool.space/api/blocks/tip/height' => Http::response('800100', 200),
            'mempool.space/api/address/*/txs' => Http::response([
                [
                    'txid' => 'btc_late_redetect',
                    'vout' => [[
                        'scriptpubkey_address' => $this->btcAddress,
                        'value' => 500_000,
                    ]],
                    'status' => [
                        'confirmed' => true,
                        'block_height' => 800090,
                        'block_time' => Carbon::parse('2026-12-18 11:30:00')->timestamp,
                    ],
                ],
            ], 200),
        ]);

        app(\App\Services\CryptoIncomingDetectionService::class)->detectBtc();
        $tx->refresh();

        $this->assertTrue($tx->is_late);
        $this->assertNull($tx->order_payment_id);
        $this->assertSame(CryptoIncomingTransaction::MATCH_AMBIGUOUS, $tx->match_status);
        $this->assertSame(CryptoIncomingTransaction::HOLD_LATE, $tx->match_note);
        $this->assertSame(OrderPaymentStatus::EXPIRED, $invoiceA->fresh()->status);
        $this->assertSame(11, $tx->confirmations);
    }

    public function test_manager_can_manually_assign_late_tx_to_expired_invoice(): void
    {
        $manager = User::factory()->create();
        $invoiceA = $this->makePayment(
            'ORD-LATE-MANUAL-A',
            'BTC',
            '0.00600000',
            $this->btcAddress,
            Carbon::parse('2026-12-18 10:00:00'),
            Carbon::parse('2026-12-18 11:00:00'),
            OrderPaymentStatus::EXPIRED,
        );
        $invoiceB = $this->makePayment(
            'ORD-LATE-MANUAL-B',
            'BTC',
            '0.00600000',
            $this->btcAddress,
            Carbon::parse('2026-12-18 11:10:00'),
            Carbon::parse('2026-12-18 12:10:00'),
        );

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'btc',
            'network' => 'bitcoin',
            'txid' => 'btc_late_manual_a',
            'to_address' => $this->btcAddress,
            'amount' => '0.00600000',
            'confirmed' => true,
            'confirmations' => 2,
            'occurred_at' => Carbon::parse('2026-12-18 11:20:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        app(CryptoIncomingMatcherService::class)->matchOne($tx);
        $tx->refresh();
        $this->assertTrue($tx->is_late);
        $this->assertNull($tx->order_payment_id);

        $assigned = app(CryptoIncomingManualMatchService::class)->assign(
            $tx,
            $invoiceA,
            $manager,
            'late payment belongs to expired invoice A',
        );

        $this->assertSame($invoiceA->id, $assigned->order_payment_id);
        $this->assertSame(CryptoIncomingTransaction::MATCH_LATE, $assigned->match_status);
        $this->assertTrue($assigned->is_late);
        $this->assertSame(CryptoIncomingTransaction::MATCH_SOURCE_MANUAL, $assigned->match_source);
        $this->assertSame(OrderPaymentStatus::EXPIRED, $invoiceA->fresh()->status);
        $this->assertSame(OrderPaymentStatus::PENDING, $invoiceB->fresh()->status);
    }

    public function test_timely_tx_for_new_invoice_still_auto_matches(): void
    {
        $this->makePayment(
            'ORD-TIMELY-A',
            'BTC',
            '0.00700000',
            $this->btcAddress,
            Carbon::parse('2026-12-18 10:00:00'),
            Carbon::parse('2026-12-18 11:00:00'),
            OrderPaymentStatus::EXPIRED,
        );
        $invoiceB = $this->makePayment(
            'ORD-TIMELY-B',
            'BTC',
            '0.00700001',
            $this->btcAddress,
            Carbon::parse('2026-12-18 11:10:00'),
            Carbon::parse('2026-12-18 12:10:00'),
        );

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'btc',
            'network' => 'bitcoin',
            'txid' => 'btc_timely_b',
            'to_address' => $this->btcAddress,
            'amount' => '0.00700001',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => Carbon::parse('2026-12-18 11:40:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        // TX is timely for B, but it arrived after A expired and the amount differs.
        // It may be a late overpay of A, so automatic assignment is unsafe.
        $this->assertSame('ambiguous', app(CryptoIncomingMatcherService::class)->matchOne($tx));
        $tx->refresh();
        $this->assertNull($tx->order_payment_id);
        $this->assertTrue($tx->is_late);
        $this->assertSame(CryptoIncomingTransaction::HOLD_LATE, $tx->match_note);
        $this->assertSame(OrderPaymentStatus::PENDING, $invoiceB->fresh()->status);
    }

    public function test_two_same_amount_txs_with_different_times_are_not_mixed(): void
    {
        $invoiceA = $this->makePayment(
            'ORD-MIX-A',
            'BTC',
            '0.00800000',
            $this->btcAddress,
            Carbon::parse('2026-12-18 10:00:00'),
            Carbon::parse('2026-12-18 11:00:00'),
            OrderPaymentStatus::EXPIRED,
        );
        $invoiceB = $this->makePayment(
            'ORD-MIX-B',
            'BTC',
            '0.00800000',
            $this->btcAddress,
            Carbon::parse('2026-12-18 11:10:00'),
            Carbon::parse('2026-12-18 12:10:00'),
        );

        $lateTx = CryptoIncomingTransaction::query()->create([
            'asset' => 'btc',
            'network' => 'bitcoin',
            'txid' => 'btc_mix_late',
            'to_address' => $this->btcAddress,
            'amount' => '0.00800000',
            'confirmed' => true,
            'confirmations' => 2,
            'occurred_at' => Carbon::parse('2026-12-18 11:20:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);
        $laterTx = CryptoIncomingTransaction::query()->create([
            'asset' => 'btc',
            'network' => 'bitcoin',
            'txid' => 'btc_mix_later',
            'to_address' => $this->btcAddress,
            'amount' => '0.00800000',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => Carbon::parse('2026-12-18 11:40:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        $matcher = app(CryptoIncomingMatcherService::class);
        $this->assertSame('ambiguous', $matcher->matchOne($lateTx));
        $this->assertSame('ambiguous', $matcher->matchOne($laterTx));

        $lateTx->refresh();
        $laterTx->refresh();
        $this->assertNull($lateTx->order_payment_id);
        $this->assertNull($laterTx->order_payment_id);
        $this->assertTrue($lateTx->is_late);
        $this->assertTrue($laterTx->is_late);
        $this->assertSame(CryptoIncomingTransaction::MATCH_AMBIGUOUS, $lateTx->match_status);
        $this->assertSame(CryptoIncomingTransaction::MATCH_AMBIGUOUS, $laterTx->match_status);
        $this->assertSame(CryptoIncomingTransaction::HOLD_REUSED, $lateTx->match_note);
        $this->assertSame(CryptoIncomingTransaction::HOLD_REUSED, $laterTx->match_note);
        $this->assertNotSame($lateTx->id, $laterTx->id);
        $this->assertSame(OrderPaymentStatus::EXPIRED, $invoiceA->fresh()->status);
        $this->assertSame(OrderPaymentStatus::PENDING, $invoiceB->fresh()->status);
    }

    public function test_manual_match_of_late_tx_sets_late_without_paying(): void
    {
        $manager = User::factory()->create();
        $payment = $this->makePayment(
            'ORD-LATE-MANUAL',
            'BTC',
            '0.00300000',
            $this->btcAddress,
            Carbon::parse('2026-12-18 10:00:00'),
            Carbon::parse('2026-12-18 11:00:00'),
            OrderPaymentStatus::EXPIRED,
        );

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'btc',
            'network' => 'bitcoin',
            'txid' => 'btc_late_manual',
            'to_address' => $this->btcAddress,
            'amount' => '0.00300000',
            'confirmed' => true,
            'confirmations' => 3,
            'occurred_at' => Carbon::parse('2026-12-18 11:30:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
            'is_late' => true,
            'match_note' => CryptoIncomingTransaction::LATE_NOTE,
        ]);

        $assigned = app(CryptoIncomingManualMatchService::class)->assign($tx, $payment, $manager, 'late payment');

        $this->assertSame(CryptoIncomingTransaction::MATCH_LATE, $assigned->match_status);
        $this->assertTrue($assigned->is_late);
        $this->assertSame(OrderPaymentStatus::EXPIRED, $payment->fresh()->status);
        $this->assertTrue($payment->fresh()->canBeConfirmed());
    }

    public function test_late_partial_tx_is_not_assigned_to_another_order(): void
    {
        $invoiceA = $this->makePayment(
            'ORD-LATE-PART-A',
            'BTC',
            '0.01000000',
            $this->btcAddress,
            Carbon::parse('2026-12-18 10:00:00'),
            Carbon::parse('2026-12-18 11:00:00'),
            OrderPaymentStatus::EXPIRED,
        );
        $invoiceB = $this->makePayment(
            'ORD-LATE-PART-B',
            'BTC',
            '0.00400000',
            $this->btcAddress,
            Carbon::parse('2026-12-18 11:10:00'),
            Carbon::parse('2026-12-18 12:10:00'),
        );

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'btc',
            'network' => 'bitcoin',
            'txid' => 'btc_late_partial',
            'to_address' => $this->btcAddress,
            'amount' => '0.00400000',
            'confirmed' => true,
            'confirmations' => 2,
            'occurred_at' => Carbon::parse('2026-12-18 11:20:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        $this->assertSame('ambiguous', app(CryptoIncomingMatcherService::class)->matchOne($tx));
        $tx->refresh();

        $this->assertNull($tx->order_payment_id);
        $this->assertTrue($tx->is_late);
        $this->assertSame(CryptoIncomingTransaction::HOLD_LATE, $tx->match_note);
        $this->assertSame(OrderPaymentStatus::EXPIRED, $invoiceA->fresh()->status);
        $this->assertSame(OrderPaymentStatus::PENDING, $invoiceB->fresh()->status);
    }

    public function test_late_overpay_tx_is_not_assigned_to_another_order(): void
    {
        $invoiceA = $this->makePayment(
            'ORD-LATE-OVER-A',
            'BTC',
            '0.01000000',
            $this->btcAddress,
            Carbon::parse('2026-12-18 10:00:00'),
            Carbon::parse('2026-12-18 11:00:00'),
            OrderPaymentStatus::EXPIRED,
        );
        $invoiceB = $this->makePayment(
            'ORD-LATE-OVER-B',
            'BTC',
            '0.01200000',
            $this->btcAddress,
            Carbon::parse('2026-12-18 11:10:00'),
            Carbon::parse('2026-12-18 12:10:00'),
        );

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'btc',
            'network' => 'bitcoin',
            'txid' => 'btc_late_over',
            'to_address' => $this->btcAddress,
            'amount' => '0.01200000',
            'confirmed' => true,
            'confirmations' => 2,
            'occurred_at' => Carbon::parse('2026-12-18 11:20:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        $this->assertSame('ambiguous', app(CryptoIncomingMatcherService::class)->matchOne($tx));
        $tx->refresh();

        $this->assertNull($tx->order_payment_id);
        $this->assertTrue($tx->is_late);
        $this->assertSame(OrderPaymentStatus::EXPIRED, $invoiceA->fresh()->status);
        $this->assertSame(OrderPaymentStatus::PENDING, $invoiceB->fresh()->status);
    }

    public function test_timely_tx_with_reused_amount_is_held_when_assignment_is_ambiguous(): void
    {
        $invoiceA = $this->makePayment(
            'ORD-REUSE-TIME-A',
            'BTC',
            '0.00900000',
            $this->btcAddress,
            Carbon::parse('2026-12-18 10:00:00'),
            Carbon::parse('2026-12-18 11:00:00'),
            OrderPaymentStatus::EXPIRED,
        );
        $invoiceB = $this->makePayment(
            'ORD-REUSE-TIME-B',
            'BTC',
            '0.00900000',
            $this->btcAddress,
            Carbon::parse('2026-12-18 11:10:00'),
            Carbon::parse('2026-12-18 12:10:00'),
        );

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'btc',
            'network' => 'bitcoin',
            'txid' => 'btc_timely_reused_amount',
            'to_address' => $this->btcAddress,
            'amount' => '0.00900000',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => Carbon::parse('2026-12-18 11:40:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        $this->assertTrue($tx->occurred_at->lte($invoiceB->expires_at));
        $this->assertSame('ambiguous', app(CryptoIncomingMatcherService::class)->matchOne($tx));
        $tx->refresh();

        $this->assertNull($tx->order_payment_id);
        $this->assertSame(CryptoIncomingTransaction::HOLD_REUSED, $tx->match_note);
        $this->assertSame('Повторно использованная сумма', $tx->holdReasonLabel());
        $this->assertSame(OrderPaymentStatus::EXPIRED, $invoiceA->fresh()->status);
        $this->assertSame(OrderPaymentStatus::PENDING, $invoiceB->fresh()->status);
    }

    public function test_conflict_free_timely_tx_still_auto_matches(): void
    {
        $payment = $this->makePayment(
            'ORD-CLEAN-TIMELY',
            'BTC',
            '0.01100000',
            $this->btcAddress,
            Carbon::parse('2026-12-18 11:10:00'),
            Carbon::parse('2026-12-18 12:10:00'),
        );

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'btc',
            'network' => 'bitcoin',
            'txid' => 'btc_clean_timely',
            'to_address' => $this->btcAddress,
            'amount' => '0.01100000',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => Carbon::parse('2026-12-18 11:40:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        $this->assertSame('matched', app(CryptoIncomingMatcherService::class)->matchOne($tx));
        $tx->refresh();
        $this->assertSame($payment->id, $tx->order_payment_id);
        $this->assertSame(CryptoIncomingTransaction::MATCH_MATCHED, $tx->match_status);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);
    }

    public function test_manual_time_conflict_without_comment_is_rejected(): void
    {
        $manager = User::factory()->create();
        $invoiceA = $this->makePayment(
            'ORD-CONFLICT-A',
            'BTC',
            '0.01300000',
            $this->btcAddress,
            Carbon::parse('2026-12-18 10:00:00'),
            Carbon::parse('2026-12-18 11:00:00'),
            OrderPaymentStatus::EXPIRED,
        );
        $invoiceB = $this->makePayment(
            'ORD-CONFLICT-B',
            'BTC',
            '0.01300000',
            $this->btcAddress,
            Carbon::parse('2026-12-18 11:10:00'),
            Carbon::parse('2026-12-18 12:10:00'),
        );

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'btc',
            'network' => 'bitcoin',
            'txid' => 'btc_conflict_no_comment',
            'to_address' => $this->btcAddress,
            'amount' => '0.01300000',
            'confirmed' => true,
            'confirmations' => 2,
            'occurred_at' => Carbon::parse('2026-12-18 11:20:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        app(CryptoIncomingMatcherService::class)->matchOne($tx);
        $tx->refresh();

        $this->expectManualFailure(
            app(CryptoIncomingManualMatchService::class),
            $tx,
            $invoiceB,
            $manager,
            'комментарий',
        );
        $this->assertSame(OrderPaymentStatus::EXPIRED, $invoiceA->fresh()->status);
        $this->assertNull($tx->fresh()->order_payment_id);
    }

    public function test_manual_time_conflict_with_comment_is_saved(): void
    {
        $manager = User::factory()->create();
        $this->makePayment(
            'ORD-CONFLICT-SAVE-A',
            'BTC',
            '0.01400000',
            $this->btcAddress,
            Carbon::parse('2026-12-18 10:00:00'),
            Carbon::parse('2026-12-18 11:00:00'),
            OrderPaymentStatus::EXPIRED,
        );
        $invoiceB = $this->makePayment(
            'ORD-CONFLICT-SAVE-B',
            'BTC',
            '0.01400000',
            $this->btcAddress,
            Carbon::parse('2026-12-18 11:10:00'),
            Carbon::parse('2026-12-18 12:10:00'),
        );

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'btc',
            'network' => 'bitcoin',
            'txid' => 'btc_conflict_with_comment',
            'to_address' => $this->btcAddress,
            'amount' => '0.01400000',
            'confirmed' => true,
            'confirmations' => 2,
            'occurred_at' => Carbon::parse('2026-12-18 11:20:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        app(CryptoIncomingMatcherService::class)->matchOne($tx);

        $assigned = app(CryptoIncomingManualMatchService::class)->assign(
            $tx->fresh(),
            $invoiceB,
            $manager,
            'buyer confirmed this payment belongs to the new invoice',
        );

        $this->assertSame($invoiceB->id, $assigned->order_payment_id);
        $this->assertSame('buyer confirmed this payment belongs to the new invoice', $assigned->match_comment);
        $this->assertSame(CryptoIncomingTransaction::MATCH_SOURCE_MANUAL, $assigned->match_source);
        $this->assertSame($manager->id, $assigned->matched_by);
        $this->assertSame(OrderPaymentStatus::PENDING, $invoiceB->fresh()->status);
    }

    public function test_held_partial_amount_is_visible_with_reason_even_without_exact_invoice(): void
    {
        $payment = $this->makePayment(
            'ORD-PARTIAL-VISIBLE',
            'USDT',
            '20.00',
            $this->usdtAddress,
            Carbon::parse('2026-12-18 11:00:00'),
            Carbon::parse('2026-12-18 12:00:00'),
        );

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'usdt',
            'network' => 'trc20',
            'txid' => 'usdt_partial_visible',
            'to_address' => $this->usdtAddress,
            'amount' => '5.00',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => Carbon::parse('2026-12-18 11:20:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        app(CryptoIncomingMatcherService::class)->matchOne($tx);
        $tx->refresh();

        $this->assertTrue($tx->needsManualResolution());
        $this->assertSame('Частичная сумма', $tx->holdReasonLabel());
        $this->assertTrue(
            app(CryptoIncomingManualMatchService::class)->candidates($tx)->contains('id', $payment->id)
        );
    }

    public function test_confirmed_tx_without_occurred_at_is_held(): void
    {
        $payment = $this->makePayment(
            'ORD-NO-TIME',
            'BTC',
            '0.01500000',
            $this->btcAddress,
            Carbon::parse('2026-12-18 11:00:00'),
            Carbon::parse('2026-12-18 12:00:00'),
        );

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'btc',
            'network' => 'bitcoin',
            'txid' => 'btc_no_time',
            'to_address' => $this->btcAddress,
            'amount' => '0.01500000',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => null,
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        $this->assertSame('ambiguous', app(CryptoIncomingMatcherService::class)->matchOne($tx));
        $tx->refresh();
        $this->assertNull($tx->order_payment_id);
        $this->assertSame(CryptoIncomingTransaction::HOLD_NO_TIME, $tx->match_note);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);
    }

    public function test_filament_view_shows_hold_reason_and_invoice_times(): void
    {
        \Filament\Facades\Filament::setCurrentPanel('admin');
        $this->actingAs(User::factory()->create());

        $invoiceA = $this->makePayment(
            'ORD-UI-A',
            'BTC',
            '0.01600000',
            $this->btcAddress,
            Carbon::parse('2026-12-18 10:00:00'),
            Carbon::parse('2026-12-18 11:00:00'),
            OrderPaymentStatus::EXPIRED,
        );
        $this->makePayment(
            'ORD-UI-B',
            'BTC',
            '0.01600000',
            $this->btcAddress,
            Carbon::parse('2026-12-18 11:10:00'),
            Carbon::parse('2026-12-18 12:10:00'),
        );

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'btc',
            'network' => 'bitcoin',
            'txid' => 'btc_ui_hold_reason',
            'to_address' => $this->btcAddress,
            'amount' => '0.01600000',
            'confirmed' => true,
            'confirmations' => 3,
            'occurred_at' => Carbon::parse('2026-12-18 11:25:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
        ]);

        app(CryptoIncomingMatcherService::class)->matchOne($tx);

        \Livewire\Livewire::test(\App\Filament\Resources\CryptoIncomingTransactions\Pages\ViewCryptoIncomingTransaction::class, [
            'record' => $tx->getKey(),
        ])
            ->assertSee('btc_ui_hold_reason')
            ->assertSee('Повторно использованная сумма')
            ->assertSee('18.12.2026 11:25')
            ->assertSee('ORD-UI-A')
            ->assertSee('ORD-UI-B')
            ->assertSee('18.12.2026 10:00')
            ->assertSee('18.12.2026 11:00')
            ->assertSee('18.12.2026 12:10')
            ->assertSee($invoiceA->status);
    }

    private function expectManualFailure(
        CryptoIncomingManualMatchService $service,
        CryptoIncomingTransaction $tx,
        OrderPayment $payment,
        User $manager,
        string $needle,
    ): void {
        try {
            $service->assign($tx->fresh(), $payment, $manager);
            $this->fail('Manual match should have been rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString($needle, $exception->getMessage());
            $this->assertNull($tx->fresh()->order_payment_id);
        }
    }

    private function createInvoice(string $orderNumber, float $amountRub, string $asset): OrderPayment
    {
        return app(ManualCryptoInvoiceService::class)->create(
            $orderNumber,
            $amountRub,
            $asset,
            $this->cryptoMethod(),
        )['payment']->fresh();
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

    private function makePayment(
        string $orderNumber,
        string $currency,
        string $payAmount,
        string $address,
        Carbon $createdAt,
        ?Carbon $expiresAt,
        string $status = OrderPaymentStatus::PENDING,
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
            'order_number' => $orderNumber,
            'amount' => 1000,
            'payment_method' => $method->slug,
            'provider' => OrderPayment::PROVIDER_MANUAL_CRYPTO,
            'pay_currency' => $currency,
            'pay_amount' => $payAmount,
            'status' => $status,
            'access_token_hash' => hash('sha256', 'token-'.$orderNumber),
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

    private function ambiguousBtcTx(string $txid): CryptoIncomingTransaction
    {
        return CryptoIncomingTransaction::query()->create([
            'asset' => 'btc',
            'network' => 'bitcoin',
            'txid' => $txid,
            'to_address' => $this->btcAddress,
            'amount' => '0.00005243',
            'confirmed' => true,
            'confirmations' => 14,
            'occurred_at' => Carbon::parse('2026-12-18 09:47:04'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_AMBIGUOUS,
            'match_note' => 'multiple invoices with same remaining amount',
        ]);
    }
}
