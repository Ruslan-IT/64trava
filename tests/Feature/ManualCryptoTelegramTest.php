<?php

namespace Tests\Feature;

use App\Models\CheckoutPaymentMethod;
use App\Models\OrderPayment;
use App\Services\CryptoWalletSettingsService;
use App\Services\FlowPaySettingsService;
use App\Services\ManualCryptoInvoiceService;
use App\Services\OrderExcelService;
use App\Services\OrderPaymentActionService;
use App\Services\TelegramService;
use App\Support\OrderPaymentStatus;
use Database\Seeders\CheckoutSettingsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\TestCase;

class ManualCryptoTelegramTest extends TestCase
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

        config([
            'services.telegram.webhook_secret' => 'test-secret',
            'services.telegram.import_user_ids' => '955149250',
            'services.telegram.manager_chat_id' => '955149250',
        ]);

        app(CryptoWalletSettingsService::class)->forgetCache();
        app(FlowPaySettingsService::class)->forgetCache();

        app(FlowPaySettingsService::class)->update([
            'is_enabled' => false,
            'base_url' => 'https://flowpay.network',
            'api_key' => 'test-key',
            'fx_mode' => FlowPaySettingsService::FX_MODE_MANUAL,
            'fx_manual_rate' => 100,
            'fx_markup_percent' => 0,
        ]);

        $this->seed(CheckoutSettingsSeeder::class);
        $this->configureWallets();
        Cache::flush();
        Mail::fake();
    }

    public function test_new_btc_invoice_notifies_manager_with_action_buttons(): void
    {
        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('sendMessage')
            ->once()
            ->withArgs(function (string $message, $chatId, $markup) {
                return str_contains($message, 'ORD-20261214-100100-101')
                    && str_contains($message, 'BTC')
                    && str_contains($message, '0.00030000')
                    && is_array($markup)
                    && ($markup['inline_keyboard'][0][0]['text'] ?? null) === 'Оплата принята'
                    && ($markup['inline_keyboard'][1][0]['text'] ?? null) === 'Оплата отклонена'
                    && str_starts_with((string) ($markup['inline_keyboard'][0][0]['callback_data'] ?? ''), 'payment:confirm:');
            })
            ->andReturn(['status' => 200, 'body' => json_encode([
                'ok' => true,
                'result' => [
                    'message_id' => 501,
                    'chat' => ['id' => 955149250],
                ],
            ])]);
        $this->app->instance(TelegramService::class, $telegram);

        $created = app(ManualCryptoInvoiceService::class)->create(
            'ORD-20261214-100100-101',
            1500,
            'btc',
            $this->method(OrderPayment::METHOD_CRYPTO_BTC),
        );

        $this->assertSame(501, data_get($created['payment']->fresh()->payment_details, 'telegram_manager_message_id'));
        $this->assertSame('955149250', data_get($created['payment']->fresh()->payment_details, 'telegram_manager_chat_id'));
    }

    public function test_new_usdt_invoice_notifies_manager(): void
    {
        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('sendMessage')
            ->once()
            ->withArgs(function (string $message) {
                return str_contains($message, 'USDT')
                    && str_contains($message, 'TRON (TRC-20)')
                    && str_contains($message, '15.00');
            })
            ->andReturn(['status' => 200, 'body' => json_encode(['ok' => true])]);
        $this->app->instance(TelegramService::class, $telegram);

        app(ManualCryptoInvoiceService::class)->create(
            'ORD-20261214-100100-102',
            1500,
            'usdt',
            $this->method(OrderPayment::METHOD_CRYPTO_USDT),
        );
    }

    public function test_create_or_reuse_does_not_resend_telegram(): void
    {
        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('sendMessage')
            ->once()
            ->andReturn(['status' => 200, 'body' => json_encode(['ok' => true])]);
        $this->app->instance(TelegramService::class, $telegram);

        $service = app(ManualCryptoInvoiceService::class);
        $method = $this->method(OrderPayment::METHOD_CRYPTO_BTC);

        $service->createOrReuse('ORD-20261214-100100-103', 1500, 'btc', $method);
        $service->createOrReuse('ORD-20261214-100100-103', 1500, 'btc', $method);
    }

    public function test_telegram_confirm_marks_crypto_paid_without_receipt(): void
    {
        $this->bindQuietTelegram();
        $created = $this->createCrypto('btc', 'ORD-20261214-100100-104');

        $this->assertTrue($created['payment']->canBeConfirmed());
        $this->assertNull($created['payment']->receipt_path);

        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('paymentIsAllowed')->with('955149250')->andReturn(true);
        $telegram->shouldReceive('answerCallbackQuery')->once();
        $telegram->shouldReceive('editMessageReplyMarkup')->once();
        $telegram->shouldReceive('sendMessage')->andReturn(['status' => 200, 'body' => json_encode(['ok' => true])]);
        $this->app->instance(TelegramService::class, $telegram);

        $excel = Mockery::mock(OrderExcelService::class);
        $excel->shouldReceive('find')->andReturn([
            'number' => $created['payment']->order_number,
            'email' => 'buyer@example.com',
        ]);
        $this->app->instance(OrderExcelService::class, $excel);

        $this->postJson(route('telegram.webhook'), [
            'callback_query' => [
                'id' => 'cb-1',
                'from' => ['id' => 955149250],
                'data' => 'payment:confirm:'.$created['payment']->id,
                'message' => [
                    'message_id' => 10,
                    'chat' => ['id' => 955149250],
                ],
            ],
        ], [
            'X-Telegram-Bot-Api-Secret-Token' => 'test-secret',
        ])->assertOk();

        $this->assertSame(OrderPaymentStatus::PAID, $created['payment']->fresh()->status);
        Mail::assertSent(\App\Mail\OrderPaymentConfirmed::class);
    }

    public function test_telegram_reject_with_reason_marks_crypto_rejected(): void
    {
        $this->bindQuietTelegram();
        $created = $this->createCrypto('usdt', 'ORD-20261214-100100-105');

        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('paymentIsAllowed')->andReturn(true);
        $telegram->shouldReceive('answerCallbackQuery')->once();
        $telegram->shouldReceive('editMessageReplyMarkup')->once();
        $telegram->shouldReceive('sendMessage')
            ->once()
            ->withArgs(fn (string $text) => str_contains($text, 'Укажите причину'))
            ->andReturn(['status' => 200, 'body' => json_encode(['ok' => true])]);
        $telegram->shouldReceive('sendMessage')
            ->once()
            ->withArgs(fn (string $text) => str_contains($text, 'Оплата отклонена'))
            ->andReturn(['status' => 200, 'body' => json_encode(['ok' => true])]);
        $telegram->shouldReceive('sendMessage')
            ->once()
            ->withArgs(fn (string $text) => str_contains($text, 'Причина отклонения принята'))
            ->andReturn(['status' => 200, 'body' => json_encode(['ok' => true])]);
        $this->app->instance(TelegramService::class, $telegram);

        $excel = Mockery::mock(OrderExcelService::class);
        $excel->shouldReceive('find')->andReturn([
            'number' => $created['payment']->order_number,
            'email' => 'buyer@example.com',
        ]);
        $this->app->instance(OrderExcelService::class, $excel);

        $this->postJson(route('telegram.webhook'), [
            'callback_query' => [
                'id' => 'cb-2',
                'from' => ['id' => 955149250],
                'data' => 'payment:reject:'.$created['payment']->id,
                'message' => [
                    'message_id' => 11,
                    'chat' => ['id' => 955149250],
                ],
            ],
        ], [
            'X-Telegram-Bot-Api-Secret-Token' => 'test-secret',
        ])->assertOk();

        $this->postJson(route('telegram.webhook'), [
            'message' => [
                'message_id' => 12,
                'from' => ['id' => 955149250],
                'chat' => ['id' => 955149250],
                'text' => 'Неверная сеть перевода',
            ],
        ], [
            'X-Telegram-Bot-Api-Secret-Token' => 'test-secret',
        ])->assertOk();

        $payment = $created['payment']->fresh();
        $this->assertSame(OrderPaymentStatus::REJECTED, $payment->status);
        $this->assertSame('Неверная сеть перевода', $payment->rejection_reason);
        Mail::assertSent(\App\Mail\OrderPaymentRejected::class);
    }

    public function test_repeat_confirm_is_blocked(): void
    {
        $this->bindQuietTelegram();
        $created = $this->createCrypto('btc', 'ORD-20261214-100100-106');
        app(OrderPaymentActionService::class)->confirm($created['payment']);

        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('paymentIsAllowed')->andReturn(true);
        $telegram->shouldReceive('answerCallbackQuery')
            ->once()
            ->withArgs(fn ($id, $text) => str_contains((string) $text, 'уже нельзя'));
        $telegram->shouldReceive('editMessageReplyMarkup')->once();
        $this->app->instance(TelegramService::class, $telegram);

        $this->postJson(route('telegram.webhook'), [
            'callback_query' => [
                'id' => 'cb-3',
                'from' => ['id' => 955149250],
                'data' => 'payment:confirm:'.$created['payment']->id,
                'message' => [
                    'message_id' => 13,
                    'chat' => ['id' => 955149250],
                ],
            ],
        ], [
            'X-Telegram-Bot-Api-Secret-Token' => 'test-secret',
        ])->assertOk();

        $this->assertSame(OrderPaymentStatus::PAID, $created['payment']->fresh()->status);
    }

    public function test_foreign_telegram_user_cannot_confirm(): void
    {
        $this->bindQuietTelegram();
        $created = $this->createCrypto('usdt', 'ORD-20261214-100100-107');

        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('paymentIsAllowed')->with('111')->andReturn(false);
        $telegram->shouldReceive('sendMessage')
            ->once()
            ->withArgs(fn (string $text) => str_contains($text, 'Недостаточно прав'));
        $telegram->shouldReceive('answerCallbackQuery')->once();
        $this->app->instance(TelegramService::class, $telegram);

        $this->postJson(route('telegram.webhook'), [
            'callback_query' => [
                'id' => 'cb-4',
                'from' => ['id' => 111],
                'data' => 'payment:confirm:'.$created['payment']->id,
                'message' => [
                    'message_id' => 14,
                    'chat' => ['id' => 111],
                ],
            ],
        ], [
            'X-Telegram-Bot-Api-Secret-Token' => 'test-secret',
        ])->assertOk();

        $this->assertSame(OrderPaymentStatus::PENDING, $created['payment']->fresh()->status);
    }

    public function test_reject_reason_from_other_chat_is_ignored(): void
    {
        $this->bindQuietTelegram();
        $created = $this->createCrypto('btc', 'ORD-20261214-100100-108');

        Cache::put('telegram:payment_reject:955149250', [
            'payment_id' => $created['payment']->id,
            'chat_id' => '955149250',
            'message_id' => 20,
        ], now()->addMinutes(15));

        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('paymentIsAllowed')->andReturn(true);
        $telegram->shouldReceive('sendMessage')->never();
        $this->app->instance(TelegramService::class, $telegram);

        $this->postJson(route('telegram.webhook'), [
            'message' => [
                'from' => ['id' => 955149250],
                'chat' => ['id' => 999999],
                'text' => 'Чужая причина',
            ],
        ], [
            'X-Telegram-Bot-Api-Secret-Token' => 'test-secret',
        ])->assertOk();

        $this->assertSame(OrderPaymentStatus::PENDING, $created['payment']->fresh()->status);
        $this->assertTrue(Cache::has('telegram:payment_reject:955149250'));
    }

    public function test_status_endpoint_updates_after_confirm(): void
    {
        $this->bindQuietTelegram();
        $created = $this->createCrypto('usdt', 'ORD-20261214-100100-109');

        $this->getJson(route('order.crypto-payment.status', [
            'orderNumber' => $created['payment']->order_number,
            'token' => $created['token'],
        ]))->assertJson(['status' => OrderPaymentStatus::PENDING, 'is_paid' => false]);

        app(OrderPaymentActionService::class)->confirm($created['payment']);

        $this->getJson(route('order.crypto-payment.status', [
            'orderNumber' => $created['payment']->order_number,
            'token' => $created['token'],
        ]))->assertJson(['status' => OrderPaymentStatus::PAID, 'is_paid' => true]);

        $this->get(route('order.crypto-payment', [
            'orderNumber' => $created['payment']->order_number,
            'token' => $created['token'],
        ]))->assertOk()->assertSee('Оплата принята');
    }

    public function test_sbp_still_requires_receipt_for_confirm(): void
    {
        $payment = OrderPayment::query()->create([
            'order_number' => 'ORD-20261214-100100-110',
            'amount' => 1500,
            'payment_method' => OrderPayment::METHOD_CARD_SBP,
            'provider' => OrderPayment::PROVIDER_MANUAL,
            'status' => OrderPaymentStatus::PENDING,
            'access_token_hash' => hash('sha256', 'token'),
            'payment_details' => [],
        ]);

        $this->assertFalse($payment->canBeConfirmed());
        $this->assertFalse($payment->canBeRejected());

        $payment->forceFill([
            'status' => OrderPaymentStatus::REVIEW,
            'receipt_path' => 'order-receipts/test/receipt.jpg',
        ])->save();

        $this->assertTrue($payment->fresh()->canBeConfirmed());
        $this->assertTrue($payment->fresh()->canBeRejected());
        $this->assertFalse($payment->fresh()->isManualCrypto());
    }

    /**
     * @return array{token: string, payment: OrderPayment}
     */
    private function createCrypto(string $asset, string $orderNumber): array
    {
        $slug = $asset === 'btc'
            ? OrderPayment::METHOD_CRYPTO_BTC
            : OrderPayment::METHOD_CRYPTO_USDT;

        return app(ManualCryptoInvoiceService::class)->create(
            $orderNumber,
            1500,
            $asset,
            $this->method($slug),
        );
    }

    private function bindQuietTelegram(): void
    {
        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('sendMessage')->andReturn([
            'status' => 200,
            'body' => json_encode(['ok' => true]),
        ]);
        $this->app->instance(TelegramService::class, $telegram);
    }

    private function configureWallets(): void
    {
        app(CryptoWalletSettingsService::class)->update([
            'btc_enabled' => true,
            'usdt_enabled' => true,
            'btc_address' => 'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4',
            'usdt_address' => 'TXYZopYRdj2D9XRtbG411XZZ3kM5VkAeBf',
            'btc_usd_rate' => 50000,
        ]);
    }

    private function method(string $slug): CheckoutPaymentMethod
    {
        return CheckoutPaymentMethod::query()->where('slug', $slug)->firstOrFail();
    }
}
