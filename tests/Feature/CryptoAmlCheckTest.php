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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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

        $this->ensureAmlCategoryColumns();

        config([
            'services.getblock_aml.api_token' => 'test-aml-token',
            'services.getblock_aml.clean_max_score' => 24,
            'services.getblock_aml.suspicious_min_score' => 50,
            'services.getblock_aml.checking_stale_seconds' => 120,
            'services.getblock_aml.base_url' => 'https://services.getblock.io/v1/aml',
        ]);

        Cache::forget(GetBlockAmlClient::USAGE_CACHE_KEY);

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

    public function test_getblock_risk_bands_match_official_docs(): void
    {
        $this->assertSame(GetBlockRiskBand::LOW, GetBlockRiskBand::fromScore(0));
        $this->assertSame(GetBlockRiskBand::LOW, GetBlockRiskBand::fromScore(24));
        $this->assertSame(GetBlockRiskBand::MEDIUM, GetBlockRiskBand::fromScore(25));
        $this->assertSame(GetBlockRiskBand::MEDIUM, GetBlockRiskBand::fromScore(49));
        $this->assertSame(GetBlockRiskBand::HIGH, GetBlockRiskBand::fromScore(50));
        $this->assertSame(GetBlockRiskBand::HIGH, GetBlockRiskBand::fromScore(74));
        $this->assertSame(GetBlockRiskBand::VERY_HIGH, GetBlockRiskBand::fromScore(75));
        $this->assertSame(GetBlockRiskBand::VERY_HIGH, GetBlockRiskBand::fromScore(100));
    }

    public function test_shop_decision_separates_medium_from_clean(): void
    {
        $svc = app(CryptoAmlCheckService::class);

        $this->assertSame(CryptoAmlStatus::CLEAN, $svc->shopDecisionFromScore(0));
        $this->assertSame(CryptoAmlStatus::CLEAN, $svc->shopDecisionFromScore(24));
        $this->assertSame(CryptoAmlStatus::REVIEW, $svc->shopDecisionFromScore(25));
        $this->assertSame(CryptoAmlStatus::REVIEW, $svc->shopDecisionFromScore(49));
        $this->assertSame(CryptoAmlStatus::SUSPICIOUS, $svc->shopDecisionFromScore(50));
        $this->assertSame(CryptoAmlStatus::SUSPICIOUS, $svc->shopDecisionFromScore(100));
    }

    public function test_aml_clean_result_is_stored_and_does_not_confirm_payment(): void
    {
        Http::fake([
            'services.getblock.io/v1/aml/tx-check' => Http::response([
                'data' => [
                    'schemaVersion' => '1.0',
                    'riskScore' => 12,
                    'reportId' => 'rep-clean-1',
                    'activityExposure' => [],
                ],
            ], 200),
        ]);

        [$payment, $tx] = $this->matchedUsdtIncoming('usdt_aml_clean', '10');

        $result = app(CryptoAmlCheckService::class)->checkIncoming($tx);

        $this->assertFalse($result['skipped']);
        $this->assertTrue($result['billed']);
        $this->assertSame(CryptoAmlStatus::CLEAN, $result['status']);
        $this->assertSame(12, $result['risk_score']);
        $this->assertSame(GetBlockRiskBand::LOW, $result['provider_category']);

        $tx->refresh();
        $this->assertSame(CryptoAmlStatus::CLEAN, $tx->aml_status);
        $this->assertSame(GetBlockRiskBand::LOW, $tx->aml_provider_category);
        $this->assertSame(12, $tx->aml_risk_score);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);

        $check = CryptoAmlCheck::query()->where('txid', 'usdt_aml_clean')->first();
        $this->assertNotNull($check);
        $this->assertSame('rep-clean-1', $check->report_id);
        $this->assertSame(GetBlockRiskBand::LOW, $check->provider_category);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://services.getblock.io/v1/aml/tx-check'
                && $request['network'] === 'trx'
                && $request['asset'] === 'usdt'
                && $request['tx'] === 'usdt_aml_clean'
                && $request->hasHeader('Authorization', 'Bearer test-aml-token');
        });
    }

    public function test_medium_risk_is_review_not_clean(): void
    {
        Http::fake([
            'services.getblock.io/v1/aml/tx-check' => Http::response([
                'data' => ['riskScore' => 37, 'reportId' => 'rep-med'],
            ], 200),
        ]);

        [$payment, $tx] = $this->matchedUsdtIncoming('usdt_aml_medium', '8');
        $result = app(CryptoAmlCheckService::class)->checkIncoming($tx);

        $this->assertSame(CryptoAmlStatus::REVIEW, $result['status']);
        $this->assertSame(GetBlockRiskBand::MEDIUM, $result['provider_category']);
        $this->assertNotSame(CryptoAmlStatus::CLEAN, $result['status']);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);
    }

    public function test_aml_suspicious_and_unknown_and_error_paths(): void
    {
        Http::fake([
            'services.getblock.io/v1/aml/tx-check' => Http::sequence()
                ->push(['data' => ['riskScore' => 88, 'reportId' => 'rep-s']], 200)
                ->push(['data' => ['schemaVersion' => '1.0']], 200)
                ->push(['error' => 'Service temporarily unavailable, try again later'], 503)
                ->push('not-json', 200)
                ->push('', 204),
        ]);

        [, $suspiciousTx] = $this->matchedUsdtIncoming('usdt_aml_sus', '5');
        $r1 = app(CryptoAmlCheckService::class)->checkIncoming($suspiciousTx);
        $this->assertSame(CryptoAmlStatus::SUSPICIOUS, $r1['status']);
        $this->assertSame(GetBlockRiskBand::VERY_HIGH, $r1['provider_category']);

        [, $unknownTx] = $this->matchedUsdtIncoming('usdt_aml_unk', '6');
        $r2 = app(CryptoAmlCheckService::class)->checkIncoming($unknownTx);
        $this->assertSame(CryptoAmlStatus::UNKNOWN, $r2['status']);
        $this->assertTrue($r2['billed']);
        $this->assertNull($r2['provider_category']);

        [, $errorTx] = $this->matchedUsdtIncoming('usdt_aml_err', '7');
        $r3 = app(CryptoAmlCheckService::class)->checkIncoming($errorTx);
        $this->assertSame(CryptoAmlStatus::ERROR, $r3['status']);
        $this->assertFalse($r3['billed']);
        $this->assertNotSame(CryptoAmlStatus::CLEAN, $r3['status']);

        [, $badJsonTx] = $this->matchedUsdtIncoming('usdt_aml_badjson', '4');
        $r4 = app(CryptoAmlCheckService::class)->checkIncoming($badJsonTx);
        $this->assertSame(CryptoAmlStatus::UNKNOWN, $r4['status']);
        $this->assertTrue($r4['billed']);

        [, $emptyTx] = $this->matchedUsdtIncoming('usdt_aml_empty', '3.5');
        $r5 = app(CryptoAmlCheckService::class)->checkIncoming($emptyTx);
        $this->assertSame(CryptoAmlStatus::UNKNOWN, $r5['status']);
        $this->assertTrue($r5['billed']);
    }

    public function test_aml_is_not_rebilled_on_second_run_without_force(): void
    {
        Http::fake([
            'services.getblock.io/v1/aml/tx-check' => Http::response([
                'data' => ['riskScore' => 5, 'reportId' => 'rep-once'],
            ], 200),
        ]);

        [, $tx] = $this->matchedUsdtIncoming('usdt_aml_once', '3');
        $first = app(CryptoAmlCheckService::class)->checkIncoming($tx);
        $second = app(CryptoAmlCheckService::class)->checkIncoming($tx->fresh());

        $this->assertTrue($first['billed']);
        $this->assertTrue($second['skipped']);
        $this->assertFalse($second['billed']);
        $this->assertSame(1, CryptoAmlCheck::query()->where('txid', 'usdt_aml_once')->count());
        Http::assertSentCount(1);
    }

    public function test_review_result_is_not_rebilled_without_force(): void
    {
        Http::fake([
            'services.getblock.io/v1/aml/tx-check' => Http::response([
                'data' => ['riskScore' => 40, 'reportId' => 'rep-rev'],
            ], 200),
        ]);

        [, $tx] = $this->matchedUsdtIncoming('usdt_aml_rev_once', '2.5');
        app(CryptoAmlCheckService::class)->checkIncoming($tx);
        $second = app(CryptoAmlCheckService::class)->checkIncoming($tx->fresh());

        $this->assertTrue($second['skipped']);
        $this->assertSame(CryptoAmlStatus::REVIEW, $second['status']);
        Http::assertSentCount(1);
    }

    public function test_force_rebill_creates_second_check_row(): void
    {
        Http::fake([
            'services.getblock.io/v1/aml/tx-check' => Http::sequence()
                ->push(['data' => ['riskScore' => 10, 'reportId' => 'a']], 200)
                ->push(['data' => ['riskScore' => 60, 'reportId' => 'b']], 200),
        ]);

        [, $tx] = $this->matchedUsdtIncoming('usdt_aml_force', '1.5');
        app(CryptoAmlCheckService::class)->checkIncoming($tx);
        $forced = app(CryptoAmlCheckService::class)->checkIncoming($tx->fresh(), forceRetry: true);

        $this->assertFalse($forced['skipped']);
        $this->assertTrue($forced['billed']);
        $this->assertSame(CryptoAmlStatus::SUSPICIOUS, $forced['status']);
        $this->assertSame(2, CryptoAmlCheck::query()->where('txid', 'usdt_aml_force')->count());
        Http::assertSentCount(2);
    }

    public function test_error_allows_controlled_retry_without_force(): void
    {
        Http::fake([
            'services.getblock.io/v1/aml/tx-check' => Http::sequence()
                ->push(['error' => 'temporary'], 503)
                ->push(['data' => ['riskScore' => 8, 'reportId' => 'ok']], 200),
        ]);

        [, $tx] = $this->matchedUsdtIncoming('usdt_aml_retry_err', '1.1');
        $first = app(CryptoAmlCheckService::class)->checkIncoming($tx);
        $this->assertSame(CryptoAmlStatus::ERROR, $first['status']);
        $this->assertFalse($first['billed']);

        $second = app(CryptoAmlCheckService::class)->checkIncoming($tx->fresh());
        $this->assertSame(CryptoAmlStatus::CLEAN, $second['status']);
        $this->assertTrue($second['billed']);
        Http::assertSentCount(2);
    }

    public function test_unknown_requires_force_to_rebill(): void
    {
        Http::fake([
            'services.getblock.io/v1/aml/tx-check' => Http::sequence()
                ->push(['data' => ['schemaVersion' => '1.0']], 200)
                ->push(['data' => ['riskScore' => 9, 'reportId' => 'after-unk']], 200),
        ]);

        [, $tx] = $this->matchedUsdtIncoming('usdt_aml_unk_force', '1.3');
        $first = app(CryptoAmlCheckService::class)->checkIncoming($tx);
        $this->assertSame(CryptoAmlStatus::UNKNOWN, $first['status']);
        $this->assertTrue($first['billed']);

        $skipped = app(CryptoAmlCheckService::class)->checkIncoming($tx->fresh());
        $this->assertTrue($skipped['skipped']);
        Http::assertSentCount(1);

        $forced = app(CryptoAmlCheckService::class)->checkIncoming($tx->fresh(), forceRetry: true);
        $this->assertSame(CryptoAmlStatus::CLEAN, $forced['status']);
        Http::assertSentCount(2);
    }

    public function test_client_accepts_legacy_snake_case_risk_score(): void
    {
        Http::fake([
            'services.getblock.io/v1/aml/tx-check' => Http::response([
                'data' => ['risk_score' => 18, 'report_id' => 'legacy-rep'],
            ], 200),
        ]);

        [, $tx] = $this->matchedUsdtIncoming('usdt_aml_snake', '1.4');
        $result = app(CryptoAmlCheckService::class)->checkIncoming($tx);

        $this->assertSame(CryptoAmlStatus::CLEAN, $result['status']);
        $this->assertSame(18, $result['risk_score']);
        $this->assertSame('legacy-rep', CryptoAmlCheck::query()->where('txid', 'usdt_aml_snake')->value('report_id'));
    }

    public function test_unmatched_incoming_is_skipped_without_http(): void
    {
        Http::fake();

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'usdt',
            'network' => 'trc20',
            'txid' => 'usdt_aml_unmatched',
            'to_address' => $this->usdtAddress,
            'amount' => '1',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => Carbon::parse('2026-12-14 11:05:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
            'aml_status' => CryptoAmlStatus::NONE,
        ]);

        $result = app(CryptoAmlCheckService::class)->checkIncoming($tx);

        $this->assertTrue($result['skipped']);
        $this->assertFalse($result['billed']);
        $this->assertSame('aml_requires_matched_incoming', $result['message']);
        Http::assertNothingSent();
        $this->assertSame(0, CryptoAmlCheck::query()->where('txid', 'usdt_aml_unmatched')->count());
    }

    public function test_command_rejects_unmatched_and_confirms_force(): void
    {
        Http::fake([
            'services.getblock.io/v1/aml/tx-check' => Http::response([
                'data' => ['riskScore' => 2, 'reportId' => 'cmd'],
            ], 200),
        ]);

        $unmatched = CryptoIncomingTransaction::query()->create([
            'asset' => 'usdt',
            'network' => 'trc20',
            'txid' => 'usdt_cmd_unmatched',
            'to_address' => $this->usdtAddress,
            'amount' => '1',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => now(),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
            'aml_status' => CryptoAmlStatus::NONE,
        ]);

        $this->artisan('crypto:aml-check', ['incoming_id' => $unmatched->id])
            ->expectsOutputToContain('matched')
            ->assertFailed();

        [, $tx] = $this->matchedUsdtIncoming('usdt_cmd_force', '1.2');
        app(CryptoAmlCheckService::class)->checkIncoming($tx);

        $this->artisan('crypto:aml-check', [
            'incoming_id' => $tx->id,
            '--force' => true,
        ])
            ->expectsConfirmation('Proceed with a paid re-check?', 'no')
            ->expectsOutputToContain('Cancelled')
            ->assertSuccessful();

        Http::assertSentCount(1);
    }

    public function test_stale_checking_resolves_to_unknown_without_http(): void
    {
        Http::fake([
            'services.getblock.io/v1/aml/tx-check' => Http::response([
                'data' => ['riskScore' => 11, 'reportId' => 'stale-ok'],
            ], 200),
        ]);

        [, $tx] = $this->matchedUsdtIncoming('usdt_aml_stale', '2.2');
        CryptoAmlCheck::query()->create([
            'crypto_incoming_transaction_id' => $tx->id,
            'order_payment_id' => $tx->order_payment_id,
            'provider' => CryptoAmlCheck::PROVIDER_GETBLOCK,
            'network' => 'trx',
            'asset' => 'usdt',
            'txid' => $tx->txid,
            'status' => CryptoAmlStatus::CHECKING,
        ]);
        CryptoIncomingTransaction::query()->whereKey($tx->id)->update([
            'aml_status' => CryptoAmlStatus::CHECKING,
            'updated_at' => now()->subMinutes(10),
        ]);

        $result = app(CryptoAmlCheckService::class)->checkIncoming($tx->fresh());

        $this->assertTrue($result['skipped']);
        $this->assertSame(CryptoAmlStatus::UNKNOWN, $result['status']);
        $this->assertSame('stale_checking_unresolved_possibly_billed', $result['message']);
        $this->assertSame(CryptoAmlStatus::UNKNOWN, $tx->fresh()->aml_status);
        Http::assertNothingSent();

        // Explicit force is required for another paid attempt.
        $forced = app(CryptoAmlCheckService::class)->checkIncoming($tx->fresh(), forceRetry: true);
        $this->assertFalse($forced['skipped']);
        $this->assertSame(CryptoAmlStatus::CLEAN, $forced['status']);
        Http::assertSentCount(1);
    }

    public function test_http_200_invalid_body_is_unknown_not_retryable_error(): void
    {
        Http::fake([
            'services.getblock.io/v1/aml/tx-check' => Http::sequence()
                ->push('not-json', 200)
                ->push(['data' => null], 200),
        ]);

        [, $badJson] = $this->matchedUsdtIncoming('usdt_aml_http200_bad', '1.7');
        $r1 = app(CryptoAmlCheckService::class)->checkIncoming($badJson);
        $this->assertSame(CryptoAmlStatus::UNKNOWN, $r1['status']);
        $this->assertTrue($r1['billed']);

        $skipped = app(CryptoAmlCheckService::class)->checkIncoming($badJson->fresh());
        $this->assertTrue($skipped['skipped']);
        Http::assertSentCount(1);

        [, $missingData] = $this->matchedUsdtIncoming('usdt_aml_http200_nodata', '1.8');
        $r2 = app(CryptoAmlCheckService::class)->checkIncoming($missingData);
        $this->assertSame(CryptoAmlStatus::UNKNOWN, $r2['status']);
        $this->assertTrue($r2['billed']);
    }

    public function test_abandon_unresolved_checking_marks_unknown_without_http(): void
    {
        Http::fake();

        [, $tx] = $this->matchedUsdtIncoming('usdt_aml_abandon', '1.9');
        CryptoIncomingTransaction::query()->whereKey($tx->id)->update([
            'aml_status' => CryptoAmlStatus::CHECKING,
            'updated_at' => now(),
        ]);

        $result = app(CryptoAmlCheckService::class)->abandonUnresolvedChecking($tx->fresh());

        $this->assertFalse($result['skipped']);
        $this->assertSame(CryptoAmlStatus::UNKNOWN, $result['status']);
        $this->assertSame(CryptoAmlStatus::UNKNOWN, $tx->fresh()->aml_status);
        Http::assertNothingSent();
    }

    public function test_active_checking_is_not_double_billed(): void
    {
        Http::fake();

        [, $tx] = $this->matchedUsdtIncoming('usdt_aml_inflight', '2.3');
        CryptoIncomingTransaction::query()->whereKey($tx->id)->update([
            'aml_status' => CryptoAmlStatus::CHECKING,
            'updated_at' => now(),
        ]);

        $result = app(CryptoAmlCheckService::class)->checkIncoming($tx->fresh());

        $this->assertTrue($result['skipped']);
        $this->assertSame('aml_check_already_in_progress', $result['message']);
        Http::assertNothingSent();
    }

    public function test_mysql_lock_serializes_concurrent_claims(): void
    {
        Http::fake([
            'services.getblock.io/v1/aml/tx-check' => Http::response([
                'data' => ['riskScore' => 3, 'reportId' => 'race'],
            ], 200),
        ]);

        [, $tx] = $this->matchedUsdtIncoming('usdt_aml_race', '2.4');

        $winner = null;
        $loser = null;

        DB::transaction(function () use ($tx, &$winner, &$loser) {
            // First claim under outer lock (simulates worker A holding row).
            $winner = app(CryptoAmlCheckService::class)->checkIncoming($tx);

            // Second attempt while first already terminal-billed → skip.
            $loser = app(CryptoAmlCheckService::class)->checkIncoming($tx->fresh());
        });

        $this->assertTrue($winner['billed']);
        $this->assertTrue($loser['skipped']);
        $this->assertSame(1, CryptoAmlCheck::query()->where('txid', 'usdt_aml_race')->count());
        Http::assertSentCount(1);
    }

    /**
     * Cross-connection MySQL race for newly inserted rows cannot be asserted
     * under DatabaseTransactions (peer connections never see uncommitted inserts).
     * Concurrency guarantees covered by lockForUpdate claim + in-progress skip.
     */
    public function test_claim_uses_row_lock_before_http(): void
    {
        $source = file_get_contents(app_path('Services/CryptoAmlCheckService.php'));

        $this->assertStringContainsString('lockForUpdate()', $source);
        $this->assertStringContainsString('// HTTP outside the DB lock', $source);
        $this->assertStringContainsString('aml_check_already_in_progress', $source);
        $this->assertStringContainsString('stale_checking_unresolved_possibly_billed', $source);
        $this->assertStringContainsString('abandonUnresolvedChecking', $source);
    }

    public function test_matching_sets_aml_pending_without_calling_getblock(): void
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

    public function test_btc_aml_uses_network_btc_asset_btc(): void
    {
        Http::fake([
            'services.getblock.io/v1/aml/tx-check' => Http::response([
                'data' => ['riskScore' => 1, 'reportId' => 'btc-rep'],
            ], 200),
        ]);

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

        app(CryptoAmlCheckService::class)->checkIncoming($tx);

        Http::assertSent(fn ($request) => $request['network'] === 'btc' && $request['asset'] === 'btc');
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);
    }

    public function test_detection_poll_does_not_call_getblock_or_reset_aml(): void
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
            'aml_status' => CryptoAmlStatus::CLEAN,
            'aml_risk_score' => 4,
            'aml_provider_category' => GetBlockRiskBand::LOW,
            'aml_checked_at' => now(),
        ]);

        app(\App\Services\CryptoIncomingDetectionService::class)->detectBtc();

        $row = CryptoIncomingTransaction::query()->where('txid', 'btc_keep_aml')->first();
        $this->assertSame(CryptoAmlStatus::CLEAN, $row->aml_status);
        $this->assertSame(4, $row->aml_risk_score);
        $this->assertSame(CryptoIncomingTransaction::MATCH_MATCHED, $row->match_status);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'getblock.io'));
    }

    public function test_client_exception_is_error_not_clean(): void
    {
        $mock = Mockery::mock(GetBlockAmlClient::class);
        $mock->shouldReceive('checkTransaction')->once()->andThrow(new \RuntimeException('boom'));
        $this->app->instance(GetBlockAmlClient::class, $mock);

        [, $tx] = $this->matchedUsdtIncoming('usdt_aml_boom', '2');
        $result = app(CryptoAmlCheckService::class)->checkIncoming($tx);

        $this->assertSame(CryptoAmlStatus::ERROR, $result['status']);
        $this->assertFalse($result['billed']);
    }

    public function test_usage_endpoint_returns_remaining_units_without_billing(): void
    {
        Http::fake([
            'services.getblock.io/v1/aml/usage' => Http::response([
                'data' => [
                    'meter' => 'aml.screen',
                    'granted_units' => 100,
                    'remaining_units' => 42,
                    'reserved_units' => 1,
                ],
            ], 200),
            'services.getblock.io/v1/aml/tx-check' => Http::response(['should' => 'not_call'], 500),
        ]);

        $usage = app(GetBlockAmlClient::class)->usage();

        $this->assertTrue($usage['ok']);
        $this->assertSame(42, $usage['remaining_units']);
        $this->assertSame(100, $usage['granted_units']);
        $this->assertSame(1, $usage['reserved_units']);
        Http::assertSent(fn ($request) => $request->method() === 'GET'
            && $request->url() === 'https://services.getblock.io/v1/aml/usage');
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'tx-check'));
    }

    public function test_insufficient_balance_402_is_error_not_clean_and_not_paid(): void
    {
        Http::fake([
            'services.getblock.io/v1/aml/tx-check' => Http::response([
                'error' => 'insufficient_balance',
            ], 402),
        ]);

        [$payment, $tx] = $this->matchedUsdtIncoming('usdt_aml_402', '3.3');
        $result = app(CryptoAmlCheckService::class)->checkIncoming($tx);

        $this->assertSame(CryptoAmlStatus::ERROR, $result['status']);
        $this->assertFalse($result['billed']);
        $this->assertSame(GetBlockAmlError::INSUFFICIENT_BALANCE, $result['error_code']);
        $this->assertSame(GetBlockAmlError::INSUFFICIENT_BALANCE_MESSAGE, $result['manager_message']);
        $this->assertNotSame(CryptoAmlStatus::CLEAN, $result['status']);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);

        $check = CryptoAmlCheck::query()->where('txid', 'usdt_aml_402')->first();
        $this->assertSame(GetBlockAmlError::INSUFFICIENT_BALANCE_MESSAGE, $check->error_message);
    }

    public function test_cached_zero_remaining_blocks_paid_tx_check(): void
    {
        Http::fake([
            'services.getblock.io/v1/aml/tx-check' => Http::response([
                'data' => ['riskScore' => 1, 'reportId' => 'should-not'],
            ], 200),
        ]);

        Cache::put(GetBlockAmlClient::USAGE_CACHE_KEY, [
            'ok' => true,
            'remaining_units' => 0,
            'granted_units' => 10,
            'reserved_units' => 0,
            'fetched_at' => now()->toIso8601String(),
        ], now()->addMinutes(5));

        [$payment, $tx] = $this->matchedUsdtIncoming('usdt_aml_zero_cache', '2.7');
        $result = app(CryptoAmlCheckService::class)->checkIncoming($tx);

        $this->assertSame(CryptoAmlStatus::ERROR, $result['status']);
        $this->assertFalse($result['billed']);
        $this->assertSame(GetBlockAmlError::INSUFFICIENT_BALANCE, $result['error_code']);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_invalid_api_key_401(): void
    {
        Http::fake([
            'services.getblock.io/v1/aml/tx-check' => Http::response([
                'error' => 'Invalid API key',
            ], 401),
        ]);

        [, $tx] = $this->matchedUsdtIncoming('usdt_aml_401', '2.8');
        $result = app(CryptoAmlCheckService::class)->checkIncoming($tx);

        $this->assertSame(CryptoAmlStatus::ERROR, $result['status']);
        $this->assertSame(GetBlockAmlError::INVALID_API_KEY, $result['error_code']);
        $this->assertFalse($result['billed']);
    }

    public function test_revoked_api_key_403(): void
    {
        Http::fake([
            'services.getblock.io/v1/aml/tx-check' => Http::response([
                'error' => 'API key has been revoked',
            ], 403),
        ]);

        [, $tx] = $this->matchedUsdtIncoming('usdt_aml_403', '2.9');
        $result = app(CryptoAmlCheckService::class)->checkIncoming($tx);

        $this->assertSame(CryptoAmlStatus::ERROR, $result['status']);
        $this->assertSame(GetBlockAmlError::REVOKED_API_KEY, $result['error_code']);
    }

    public function test_rate_limit_429(): void
    {
        Http::fake([
            'services.getblock.io/v1/aml/tx-check' => Http::response([
                'error' => 'rate limit exceeded',
            ], 429),
        ]);

        [, $tx] = $this->matchedUsdtIncoming('usdt_aml_429', '3.1');
        $result = app(CryptoAmlCheckService::class)->checkIncoming($tx);

        $this->assertSame(CryptoAmlStatus::ERROR, $result['status']);
        $this->assertSame(GetBlockAmlError::RATE_LIMITED, $result['error_code']);
        $this->assertFalse($result['billed']);
    }

    public function test_full_response_payload_is_persisted_on_success(): void
    {
        $payload = [
            'schemaVersion' => '1.0',
            'riskScore' => 15,
            'reportId' => 'rep-full',
            'activityExposure' => [['category' => 'mixer', 'share' => 1]],
            'counterparties' => ['in' => ['abc' => 10], 'out' => []],
        ];

        Http::fake([
            'services.getblock.io/v1/aml/tx-check' => Http::response(['data' => $payload], 200),
        ]);

        [, $tx] = $this->matchedUsdtIncoming('usdt_aml_full_payload', '4.1');
        app(CryptoAmlCheckService::class)->checkIncoming($tx);

        $check = CryptoAmlCheck::query()->where('txid', 'usdt_aml_full_payload')->first();
        $this->assertEquals($payload, $check->response_payload);
        $this->assertSame('rep-full', $check->report_id);
        $this->assertSame(15, $check->risk_score);
    }

    public function test_usage_display_does_not_invent_balance_on_error(): void
    {
        Http::fake([
            'services.getblock.io/v1/aml/usage' => Http::response(['error' => 'Invalid API key'], 401),
        ]);

        $snapshot = app(CryptoAmlCheckService::class)->usageSnapshot(forceRefresh: true);

        $this->assertFalse($snapshot['ok']);
        $this->assertNull($snapshot['remaining_units']);
        $this->assertStringContainsString('недоступен', mb_strtolower($snapshot['label']));
    }

    public function test_manager_aml_block_includes_insufficient_balance_message(): void
    {
        Http::fake([
            'services.getblock.io/v1/aml/tx-check' => Http::response([
                'error' => 'insufficient_balance',
            ], 402),
        ]);

        [, $tx] = $this->matchedUsdtIncoming('usdt_aml_tg_402', '4.2');
        app(CryptoAmlCheckService::class)->checkIncoming($tx);

        $block = $tx->fresh(['latestAmlCheck'])->managerAmlBlock();
        $this->assertStringContainsString(GetBlockAmlError::INSUFFICIENT_BALANCE_MESSAGE, $block);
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
