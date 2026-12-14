<?php

namespace Tests\Feature;

use App\Services\TelegramService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class TelegramWebhookCallbackTest extends TestCase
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
            'services.telegram.bot_token' => '123:ABC',
        ]);
    }

    public function test_edit_message_reply_markup_sends_json_encoded_keyboard(): void
    {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => true], 200),
        ]);

        $result = app(TelegramService::class)->editMessageReplyMarkup('955149250', 42);

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'editMessageReplyMarkup')) {
                return false;
            }

            $markup = $request['reply_markup'] ?? null;

            return is_string($markup)
                && str_contains($markup, 'inline_keyboard')
                && json_decode($markup, true) === ['inline_keyboard' => []];
        });

        $this->assertSame(200, $result['status']);
    }

    public function test_unknown_callback_data_still_answers_callback_query(): void
    {
        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('paymentIsAllowed')->with('955149250')->andReturn(true);
        $telegram->shouldReceive('answerCallbackQuery')
            ->once()
            ->withArgs(fn (string $id, string $text) => $id === 'cb-unknown' && str_contains($text, 'Неизвестное'));
        $telegram->shouldReceive('editMessageReplyMarkup')->never();
        $this->app->instance(TelegramService::class, $telegram);

        $this->postJson(route('telegram.webhook'), [
            'callback_query' => [
                'id' => 'cb-unknown',
                'from' => ['id' => 955149250],
                'data' => 'not-a-payment-action',
                'message' => [
                    'message_id' => 99,
                    'chat' => ['id' => 955149250],
                ],
            ],
        ], [
            'X-Telegram-Bot-Api-Secret-Token' => 'test-secret',
        ])->assertOk()->assertSee('ok');
    }

    public function test_webhook_info_command_surfaces_404_delivery_error(): void
    {
        Http::fake([
            'api.telegram.org/*/getWebhookInfo' => Http::response([
                'ok' => true,
                'result' => [
                    'url' => 'https://d7s.monster/telegram/webhook',
                    'pending_update_count' => 0,
                    'last_error_message' => 'Wrong response from the webhook: 404 Not Found',
                    'allowed_updates' => ['message', 'callback_query'],
                ],
            ], 200),
        ]);

        config(['app.url' => 'http://64trava.local']);

        $this->artisan('telegram:webhook-info')
            ->expectsOutputToContain('https://d7s.monster/telegram/webhook')
            ->expectsOutputToContain('404')
            ->assertExitCode(0);
    }

    public function test_telegram_webhook_route_is_registered_and_accepts_post(): void
    {
        $telegram = Mockery::mock(TelegramService::class);
        $this->app->instance(TelegramService::class, $telegram);

        $this->postJson(route('telegram.webhook'), [
            'update_id' => 1,
        ], [
            'X-Telegram-Bot-Api-Secret-Token' => 'test-secret',
        ])->assertOk()->assertSee('ok');
    }
}
