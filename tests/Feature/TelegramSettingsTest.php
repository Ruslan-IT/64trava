<?php

namespace Tests\Feature;

use App\Filament\Clusters\CheckoutSettings\CheckoutSettingsCluster;
use App\Filament\Clusters\CheckoutSettings\Pages\ManageOrderNotificationSettings;
use App\Filament\Pages\ManageTelegramSettings;
use App\Jobs\ImportProductsFromExcelJob;
use App\Models\OrderNotificationSetting;
use App\Models\PaymentGatewaySetting;
use App\Models\User;
use App\Services\TelegramService;
use App\Services\TelegramSettingsService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class TelegramSettingsTest extends TestCase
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

        Filament::setCurrentPanel('admin');

        PaymentGatewaySetting::query()
            ->where('gateway', PaymentGatewaySetting::GATEWAY_TELEGRAM)
            ->delete();

        app(TelegramSettingsService::class)->forgetCache();

        config([
            'services.telegram.bot_token' => 'test-token',
            'services.telegram.manager_chat_id' => '955',
            'services.telegram.import_user_ids' => '1001',
            'services.telegram.webhook_secret' => 'secret',
        ]);
    }

    public function test_missing_database_settings_keep_env_compatibility(): void
    {
        $settings = app(TelegramSettingsService::class);

        $this->assertSame('955', $settings->managerChatId());
        $this->assertSame(['1001'], $settings->importUserIds());
        $this->assertTrue(app(TelegramService::class)->importIsAllowed('1001'));
        $this->assertTrue(app(TelegramService::class)->importIsAllowed('955'));
        $this->assertFalse(app(TelegramService::class)->importIsAllowed('42'));
    }

    public function test_admin_can_save_manager_chat_id_and_application_uses_it(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(ManageTelegramSettings::class)
            ->assertSee('ID чата менеджера')
            ->fillForm([
                'manager_chat_id' => '123456',
                'import_user_ids' => "1001\n1002",
            ])
            ->call('save')
            ->assertHasNoErrors();

        $record = PaymentGatewaySetting::query()
            ->where('gateway', PaymentGatewaySetting::GATEWAY_TELEGRAM)
            ->first();

        $this->assertNotNull($record);
        $this->assertSame('123456', data_get($record->meta, 'manager_chat_id'));
        $this->assertSame('1001,1002', data_get($record->meta, 'import_user_ids'));

        config(['services.telegram.manager_chat_id' => '955']);
        app(TelegramSettingsService::class)->forgetCache();

        $this->assertSame('123456', app(TelegramSettingsService::class)->managerChatId());

        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
        ]);

        app(TelegramService::class)->sendMessage('Проверка чата');

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'sendMessage')
                && (string) ($request->data()['chat_id'] ?? '') === '123456';
        });
    }

    public function test_saved_import_user_ids_control_import_access(): void
    {
        app(TelegramSettingsService::class)->update([
            'manager_chat_id' => '955',
            'import_user_ids' => "2002, 3003",
        ]);

        config(['services.telegram.import_user_ids' => '1001']);
        app(TelegramSettingsService::class)->forgetCache();

        $telegram = app(TelegramService::class);

        $this->assertSame(['2002', '3003'], app(TelegramSettingsService::class)->importUserIds());
        $this->assertTrue($telegram->importIsAllowed('2002'));
        $this->assertTrue($telegram->importIsAllowed('3003'));
        $this->assertFalse($telegram->importIsAllowed('1001'));
        $this->assertTrue($telegram->paymentIsAllowed('2002'));
        $this->assertFalse($telegram->paymentIsAllowed('1001'));
    }

    public function test_allowed_import_user_can_queue_import_and_unknown_user_cannot(): void
    {
        app(TelegramSettingsService::class)->update([
            'manager_chat_id' => '955',
            'import_user_ids' => '2002',
        ]);

        Storage::fake('local');
        Queue::fake();
        Http::fake(function ($request) {
            if (str_contains($request->url(), 'getFile')) {
                return Http::response([
                    'ok' => true,
                    'result' => ['file_path' => 'documents/products.csv'],
                ]);
            }

            if (str_contains($request->url(), '/file/bot')) {
                return Http::response("Name,Type,Brand\nA,Feminised,Farm\n");
            }

            return Http::response(['ok' => true]);
        });

        $this->postWebhook(2002)->assertOk();
        Queue::assertPushed(ImportProductsFromExcelJob::class);

        Queue::fake();
        $this->postWebhook(42)->assertOk();
        Queue::assertNothingPushed();
        Http::assertSent(fn ($request) => str_contains((string) ($request->data()['text'] ?? ''), 'Недостаточно прав'));
    }

    public function test_empty_import_list_does_not_allow_every_user(): void
    {
        app(TelegramSettingsService::class)->update([
            'manager_chat_id' => '955',
            'import_user_ids' => '',
        ]);

        $telegram = app(TelegramService::class);

        $this->assertSame([], app(TelegramSettingsService::class)->importUserIds());
        $this->assertFalse($telegram->importIsAllowed('42'));
        $this->assertFalse($telegram->paymentIsAllowed('42'));
        $this->assertFalse($telegram->paymentIsAllowed('955'));
        $this->assertTrue($telegram->importIsAllowed('955'));
    }

    public function test_invalid_telegram_id_is_rejected(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);

        app(TelegramSettingsService::class)->update([
            'manager_chat_id' => 'chat-1',
            'import_user_ids' => '1001',
        ]);
    }

    public function test_checkout_settings_move_into_settings_without_losing_values(): void
    {
        $this->actingAs(User::factory()->create());

        $setting = OrderNotificationSetting::current();
        $setting->update(['manager_email' => 'orders-keep@example.com']);

        $labels = collect(Filament::getCurrentPanel()->getNavigation())
            ->flatMap(fn ($group) => $group->getItems())
            ->map(fn ($item) => $item->getLabel())
            ->all();

        $this->assertContains('Настройки Telegram', $labels);
        $this->assertContains('Оформление заказа', $labels);
        $this->assertNotContains('Настройки оформления заказа', $labels);

        $this->assertSame(
            url('/admin/checkout-settings'),
            CheckoutSettingsCluster::getUrl(panel: 'admin'),
        );

        Livewire::test(\App\Filament\Clusters\CheckoutSettings\Resources\CheckoutDeliveryMethods\Pages\ListCheckoutDeliveryMethods::class)
            ->assertSee('Варианты доставки');

        Livewire::test(ManageOrderNotificationSettings::class)
            ->assertSee('Email для уведомлений о новых заказах')
            ->assertSet('data.manager_email', 'orders-keep@example.com')
            ->fillForm(['manager_email' => 'orders-updated@example.com'])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('orders-updated@example.com', OrderNotificationSetting::current()->fresh()->manager_email);

        Livewire::test(ManageTelegramSettings::class)
            ->assertSee('Telegram ID пользователей для импорта');
    }

    private function postWebhook(int $userId)
    {
        return $this->postJson(route('telegram.webhook'), [
            'message' => [
                'from' => ['id' => $userId],
                'chat' => ['id' => $userId],
                'document' => [
                    'file_id' => 'file-1',
                    'file_name' => 'products.csv',
                ],
            ],
        ], [
            'X-Telegram-Bot-Api-Secret-Token' => 'secret',
        ]);
    }
}
