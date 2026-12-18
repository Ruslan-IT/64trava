<?php

namespace Tests\Feature;

use App\Models\CheckoutPaymentMethod;
use App\Models\CryptoAddressMonitor;
use App\Models\CryptoAmlCheck;
use App\Models\CryptoIncomingTransaction;
use App\Models\OrderPayment;
use App\Services\CryptoAmlCheckService;
use App\Services\CryptoIncomingMatcherService;
use App\Services\CryptoWalletSettingsService;
use App\Services\ManualCryptoManagerNotifyService;
use App\Services\TelegramService;
use App\Support\CryptoAmlStatus;
use App\Support\GetBlockRiskBand;
use App\Support\OrderPaymentStatus;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class CryptoManagerAmlUiTest extends TestCase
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
            'services.getblock_net_aml.api_token' => 'test-net-token',
            'services.getblock_net_aml.url' => 'https://api.getblock.net/rpc/v1/request',
            'services.getblock_net_aml.poll_interval_ms' => 1,
            'services.getblock_net_aml.poll_max_attempts' => 5,
            'services.getblock_net_aml.score_scale_confirmed' => false,
            'services.telegram.manager_chat_id' => '955149250',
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
    }

    public function test_match_updates_telegram_once_and_keeps_confirm_buttons(): void
    {
        $telegram = Mockery::mock(TelegramService::class);
        $payment = $this->createPayment('USDT', '9', $this->usdtAddress, Carbon::parse('2026-12-14 11:00:00'));
        $payment->forceFill([
            'payment_details' => array_merge($payment->payment_details ?? [], [
                'telegram_manager_message_id' => 42,
                'telegram_manager_chat_id' => '955149250',
            ]),
        ])->save();

        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('editMessageText')
            ->once()
            ->withArgs(function (string $chatId, int $messageId, string $text, $markup) use ($payment) {
                return $chatId === '955149250'
                    && $messageId === 42
                    && str_contains($text, 'Сопоставлена входящая транзакция')
                    && str_contains($text, 'usdt_mgr_match')
                    && str_contains($text, 'PENDING')
                    && ($markup['inline_keyboard'][0][0]['callback_data'] ?? '') === 'payment:confirm:'.$payment->id
                    && ($markup['inline_keyboard'][1][0]['callback_data'] ?? '') === 'payment:reject:'.$payment->id;
            })
            ->andReturn(['status' => 200, 'body' => json_encode(['ok' => true])]);
        $telegram->shouldReceive('sendMessage')->never();
        $this->app->instance(TelegramService::class, $telegram);

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'usdt',
            'network' => 'trc20',
            'txid' => 'usdt_mgr_match',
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
        $payment->refresh();

        $this->assertSame(CryptoIncomingTransaction::MATCH_MATCHED, $tx->match_status);
        $this->assertSame(CryptoAmlStatus::PENDING, $tx->aml_status);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->status);
        $this->assertNotEmpty(data_get($payment->payment_details, 'telegram_matched_notified_at'));

        // Second match attempt / notify must not resend.
        app(ManualCryptoManagerNotifyService::class)->notifyMatchedOnce($payment->fresh(), $tx->fresh());
    }

    public function test_aml_result_updates_telegram_and_does_not_auto_pay(): void
    {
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
                    'result' => [
                        'check' => ['hash' => 'mgr-rev'],
                        'meta' => ['cheks_left' => '5', 'cheks_used' => '1'],
                    ],
                ], 200);
            }
            if ($method === 'checkup.getresult') {
                return Http::response([
                    'jsonrpc' => '2.0',
                    'id' => $request['id'],
                    'result' => [
                        'check' => [
                            'hash' => 'mgr-rev',
                            'status' => 'SUCCESS',
                            'report' => ['riskscore' => 40],
                        ],
                    ],
                ], 200);
            }

            return Http::response(['error' => 'unexpected'], 500);
        });

        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('editMessageText')
            ->once()
            ->withArgs(function (string $chatId, int $messageId, string $text, $markup) {
                return str_contains($text, 'REVIEW')
                    && str_contains($text, 'riskScore: 40')
                    && str_contains($text, 'reportId: mgr-rev')
                    && is_array($markup);
            })
            ->andReturn(['status' => 200, 'body' => json_encode(['ok' => true])]);
        $this->app->instance(TelegramService::class, $telegram);

        [$payment, $tx] = $this->matchedUsdt('usdt_mgr_aml', '5');
        $payment->forceFill([
            'payment_details' => array_merge($payment->payment_details ?? [], [
                'telegram_manager_message_id' => 77,
                'telegram_manager_chat_id' => '955149250',
                'telegram_matched_notified_at' => now()->toIso8601String(),
            ]),
        ])->save();

        $result = app(CryptoAmlCheckService::class)->checkIncoming($tx);

        $this->assertSame(CryptoAmlStatus::REVIEW, $result['status']);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);
        $this->assertNull($tx->fresh()->aml_provider_category);
        $this->assertNotEmpty(data_get($payment->fresh()->payment_details, 'telegram_aml_fingerprint'));
    }

    public function test_clean_confirm_warning_is_not_auto_safe_copy(): void
    {
        [$payment, $tx] = $this->matchedUsdt('usdt_mgr_clean_warn', '4');
        $tx->forceFill([
            'aml_status' => CryptoAmlStatus::CLEAN,
            'aml_risk_score' => 10,
            'aml_provider_category' => GetBlockRiskBand::LOW,
            'aml_checked_at' => now(),
        ])->save();

        $warning = $payment->fresh()->cryptoConfirmWarning();
        $this->assertNotNull($warning);
        $this->assertStringContainsString('не означает', mb_strtolower($warning));
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->status);
    }

    public function test_suspicious_confirm_warning_mentions_high_risk(): void
    {
        [$payment, $tx] = $this->matchedUsdt('usdt_mgr_sus_warn', '3');
        $tx->forceFill([
            'aml_status' => CryptoAmlStatus::SUSPICIOUS,
            'aml_risk_score' => 90,
            'aml_provider_category' => GetBlockRiskBand::VERY_HIGH,
            'aml_checked_at' => now(),
        ])->save();

        $warning = $payment->fresh()->cryptoConfirmWarning();
        $this->assertNotNull($warning);
        $this->assertTrue(CryptoAmlStatus::requiresManagerAttention(CryptoAmlStatus::SUSPICIOUS));
    }

    public function test_checking_confirm_warning_is_present(): void
    {
        [$payment, $tx] = $this->matchedUsdt('usdt_mgr_chk_warn', '2.1');
        $tx->forceFill(['aml_status' => CryptoAmlStatus::CHECKING])->save();

        $warning = $payment->fresh()->cryptoConfirmWarning();
        $this->assertNotNull($warning);
        $this->assertStringContainsString('выполняется', mb_strtolower($warning));
    }

    public function test_second_matched_incoming_updates_telegram_again(): void
    {
        $payment = $this->createPayment('USDT', '20', $this->usdtAddress, Carbon::parse('2026-12-14 11:00:00'));
        $payment->forceFill([
            'payment_details' => array_merge($payment->payment_details ?? [], [
                'telegram_manager_message_id' => 88,
                'telegram_manager_chat_id' => '955149250',
                'telegram_matched_notified_at' => now()->toIso8601String(),
                'telegram_matched_incoming_id' => 111,
            ]),
        ])->save();

        $tx = CryptoIncomingTransaction::query()->create([
            'asset' => 'usdt',
            'network' => 'trc20',
            'txid' => 'usdt_mgr_second_match',
            'to_address' => $this->usdtAddress,
            'amount' => '5',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => Carbon::parse('2026-12-14 11:10:00'),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_PARTIAL,
            'order_payment_id' => $payment->id,
            'matched_at' => now(),
            'aml_status' => CryptoAmlStatus::PENDING,
        ]);

        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('editMessageText')
            ->once()
            ->withArgs(fn ($chatId, $messageId, $text) => str_contains($text, 'usdt_mgr_second_match'))
            ->andReturn(['status' => 200, 'body' => json_encode(['ok' => true])]);
        $this->app->instance(TelegramService::class, $telegram);

        app(ManualCryptoManagerNotifyService::class)->notifyMatchedOnce($payment->fresh(), $tx);
        $this->assertSame($tx->id, (int) data_get($payment->fresh()->payment_details, 'telegram_matched_incoming_id'));
    }

    public function test_message_not_modified_does_not_send_follow_up(): void
    {
        [$payment, $tx] = $this->matchedUsdt('usdt_mgr_not_modified', '2.7');
        $payment->forceFill([
            'payment_details' => array_merge($payment->payment_details ?? [], [
                'telegram_manager_message_id' => 91,
                'telegram_manager_chat_id' => '955149250',
            ]),
        ])->save();
        $tx->forceFill([
            'aml_status' => CryptoAmlStatus::CLEAN,
            'aml_risk_score' => 3,
            'aml_provider_category' => GetBlockRiskBand::LOW,
            'aml_checked_at' => now(),
        ])->save();

        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('editMessageText')
            ->once()
            ->andReturn(['status' => 200, 'body' => json_encode([
                'ok' => false,
                'description' => 'Bad Request: message is not modified',
            ])]);
        $telegram->shouldReceive('sendMessage')->never();
        $this->app->instance(TelegramService::class, $telegram);

        app(ManualCryptoManagerNotifyService::class)->notifyAmlResultOnce($payment->fresh(), $tx->fresh());
        $this->assertNotEmpty(data_get($payment->fresh()->payment_details, 'telegram_aml_fingerprint'));
    }

    public function test_compose_message_includes_explorer_and_aml_fields(): void
    {
        [$payment, $tx] = $this->matchedUsdt('usdt_mgr_compose', '2');
        $tx->forceFill([
            'aml_status' => CryptoAmlStatus::ERROR,
            'aml_checked_at' => now(),
        ])->save();
        CryptoAmlCheck::query()->create([
            'crypto_incoming_transaction_id' => $tx->id,
            'order_payment_id' => $payment->id,
            'provider' => CryptoAmlCheck::PROVIDER_GETBLOCK,
            'network' => 'trx',
            'asset' => 'usdt',
            'txid' => $tx->txid,
            'status' => CryptoAmlStatus::ERROR,
            'error_message' => 'http_503',
            'checked_at' => now(),
        ]);

        $text = app(ManualCryptoManagerNotifyService::class)->composeManagerMessage($payment->fresh(), $tx->fresh(['latestAmlCheck']));

        $this->assertStringContainsString('TRON TRC-20', $text);
        $this->assertStringContainsString('ERROR', $text);
        $this->assertStringContainsString('tronscan.org', $text);
        $this->assertStringContainsString('не считается безопасным', mb_strtolower($text));
    }

    /**
     * @return array{0: OrderPayment, 1: CryptoIncomingTransaction}
     */
    private function matchedUsdt(string $txid, string $amount): array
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
            'order_number' => 'ORD-MGR-'.uniqid(),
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
                'provider' => OrderPayment::PROVIDER_MANUAL_CRYPTO,
            ],
        ]);

        OrderPayment::query()->whereKey($payment->id)->update([
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        return $payment->fresh();
    }
}
