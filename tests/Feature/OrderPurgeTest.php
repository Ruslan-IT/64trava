<?php

namespace Tests\Feature;

use App\Filament\Pages\Orders;
use App\Models\Brand;
use App\Models\Category;
use App\Models\CryptoAddressMonitor;
use App\Models\CryptoAmlCheck;
use App\Models\CryptoIncomingTransaction;
use App\Models\OrderMailDispatch;
use App\Models\OrderNotificationSetting;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\PromoCode;
use App\Models\User;
use App\Services\OrderExcelService;
use App\Services\OrderPurgeService;
use App\Support\OrderPaymentStatus;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class OrderPurgeTest extends TestCase
{
    use DatabaseTransactions;

    private string $ordersDirectory;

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

        $this->ordersDirectory = storage_path('framework/testing/orders-'.uniqid());
        File::ensureDirectoryExists($this->ordersDirectory);

        $this->app->instance(OrderExcelService::class, new OrderExcelService($this->ordersDirectory));

        Storage::fake('local');
        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->ordersDirectory);

        parent::tearDown();
    }

    public function test_purge_deletes_orders_and_owned_related_records(): void
    {
        $admin = User::factory()->create();
        $fixture = $this->seedOrderGraph($admin);

        app(OrderPurgeService::class)->purgeAll();

        $this->assertSame([], glob($this->ordersDirectory.'/*.xlsx') ?: []);
        $this->assertNull(OrderPayment::query()->find($fixture['payment']->id));
        $this->assertNull(CryptoIncomingTransaction::query()->find($fixture['matched']->id));
        $this->assertNull(CryptoAmlCheck::query()->find($fixture['aml']->id));
        $this->assertSame(0, OrderMailDispatch::query()->where('order_number', $fixture['paid_number'])->count());
        $this->assertNull(PromoCode::query()->find($fixture['issued_promo']->id));
        $this->assertFalse(Storage::disk('local')->exists($fixture['receipt_path']));
        $this->assertFalse(Storage::disk('public')->exists('order-images/'.$fixture['paid_number'].'/row-2.jpg'));
    }

    public function test_purge_keeps_unrelated_catalog_users_settings_and_shared_records(): void
    {
        $admin = User::factory()->create();
        $fixture = $this->seedOrderGraph($admin);

        $category = Category::query()->create([
            'name' => 'Keep Category '.uniqid(),
            'slug' => 'keep-category-'.uniqid(),
        ]);
        $brand = Brand::query()->create(['name' => 'Keep Brand '.uniqid()]);
        $product = Product::query()->create([
            'brand_id' => $brand->id,
            'name' => 'Keep Product '.uniqid(),
            'price' => 1000,
            'seed_type' => 'F',
        ]);
        $setting = OrderNotificationSetting::query()->create([
            'manager_email' => 'manager-keep@example.com',
        ]);
        $monitor = CryptoAddressMonitor::query()->create([
            'asset' => 'btc',
            'address' => 'bc1qkeep'.uniqid(),
            'monitored_from_at' => now(),
        ]);
        $legacyPromo = PromoCode::query()->create([
            'code' => 'TRAVA-LEGACY',
            'amount' => 100,
            'status' => 'active',
            'order_number' => null,
        ]);

        Storage::disk('public')->put('products/keep.jpg', 'product-image');

        app(OrderPurgeService::class)->purgeAll();

        $this->assertNotNull(User::query()->find($admin->id));
        $this->assertNotNull(Category::query()->find($category->id));
        $this->assertNotNull(Product::query()->find($product->id));
        $this->assertNotNull(OrderNotificationSetting::query()->find($setting->id));
        $this->assertNotNull(CryptoAddressMonitor::query()->find($monitor->id));
        $this->assertNotNull(CryptoIncomingTransaction::query()->find($fixture['unmatched']->id));
        $this->assertNotNull(PromoCode::query()->find($legacyPromo->id));
        $this->assertNotNull(PromoCode::query()->find($fixture['reused_promo']->id));
        $this->assertNull($fixture['reused_promo']->fresh()->order_number);
        $this->assertTrue(Storage::disk('public')->exists('products/keep.jpg'));
    }

    public function test_guest_cannot_open_orders_or_run_purge(): void
    {
        $admin = User::factory()->create();
        $fixture = $this->seedOrderGraph($admin);

        $this->get('/admin/orders')->assertRedirect('/admin/login');

        Livewire::test(Orders::class)
            ->call('deleteAllOrders')
            ->assertForbidden();

        $this->assertNotNull(OrderPayment::query()->find($fixture['payment']->id));
        $this->assertNotEmpty(glob($this->ordersDirectory.'/*.xlsx') ?: []);
    }

    public function test_purge_requires_confirmation_phrase(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin);
        $fixture = $this->seedOrderGraph($admin);

        Livewire::test(Orders::class)
            ->call('deleteAllOrders')
            ->assertHasErrors(['deleteConfirmation']);

        Livewire::test(Orders::class)
            ->call('beginDeleteAllOrders')
            ->assertSee('Заказов к удалению')
            ->set('deleteConfirmation', 'удалить')
            ->call('deleteAllOrders')
            ->assertHasErrors(['deleteConfirmation']);

        $this->assertNotNull(OrderPayment::query()->find($fixture['payment']->id));
        $this->assertNotNull(PromoCode::query()->find($fixture['issued_promo']->id));
        $this->assertNotEmpty(glob($this->ordersDirectory.'/*.xlsx') ?: []);
    }

    public function test_confirmed_admin_purge_refreshes_empty_orders_page(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin);
        $fixture = $this->seedOrderGraph($admin);

        Livewire::test(Orders::class)
            ->assertSee('Удалить все заказы')
            ->assertSee($fixture['paid_number'])
            ->call('beginDeleteAllOrders')
            ->set('deleteConfirmation', OrderPurgeService::CONFIRMATION_PHRASE)
            ->call('deleteAllOrders')
            ->assertHasNoErrors()
            ->assertSee('Заказов пока нет')
            ->assertDontSee($fixture['paid_number']);

        $this->assertNull(OrderPayment::query()->find($fixture['payment']->id));
        $this->assertSame([], glob($this->ordersDirectory.'/*.xlsx') ?: []);
    }

    public function test_database_error_does_not_leave_partially_deleted_orders(): void
    {
        $admin = User::factory()->create();
        $fixture = $this->seedOrderGraph($admin);

        DB::connection()->beforeExecuting(function (string $query): void {
            if (str_contains(strtolower($query), 'delete from `order_payments`')) {
                throw new RuntimeException('forced purge failure');
            }
        });

        try {
            app(OrderPurgeService::class)->purgeAll();
            $this->fail('Ожидалась ошибка удаления платежей.');
        } catch (RuntimeException $exception) {
            $this->assertSame('forced purge failure', $exception->getMessage());
        }

        $this->assertNotNull(OrderPayment::query()->find($fixture['payment']->id));
        $this->assertNotNull(CryptoIncomingTransaction::query()->find($fixture['matched']->id));
        $this->assertNotNull(CryptoAmlCheck::query()->find($fixture['aml']->id));
        $this->assertSame(1, OrderMailDispatch::query()->where('order_number', $fixture['paid_number'])->count());
        $this->assertNotNull(PromoCode::query()->find($fixture['issued_promo']->id));
        $this->assertNotEmpty(glob($this->ordersDirectory.'/*.xlsx') ?: []);
        $this->assertTrue(Storage::disk('local')->exists($fixture['receipt_path']));
    }

    /**
     * @return array{
     *     paid_number: string,
     *     payment: OrderPayment,
     *     matched: CryptoIncomingTransaction,
     *     unmatched: CryptoIncomingTransaction,
     *     aml: CryptoAmlCheck,
     *     issued_promo: PromoCode,
     *     reused_promo: PromoCode,
     *     receipt_path: string
     * }
     */
    private function seedOrderGraph(User $admin): array
    {
        $paidNumber = 'ORD-20261223-120000-101';
        $nextNumber = 'ORD-20261223-120100-202';
        $receiptPath = 'order-receipts/'.$paidNumber.'/receipt.jpg';

        $this->saveOrder($paidNumber, 'TRAVA-ISSUED', 0);
        $this->saveOrder($nextNumber, 'TRAVA-REUSED', 150);

        $payment = OrderPayment::query()->create([
            'order_number' => $paidNumber,
            'amount' => 1500,
            'payment_method' => 'card-sbp',
            'provider' => OrderPayment::PROVIDER_MANUAL,
            'status' => OrderPaymentStatus::PAID,
            'access_token_hash' => hash('sha256', 'token'),
            'receipt_path' => $receiptPath,
            'receipt_uploaded_at' => now(),
            'paid_at' => now(),
            'confirmed_by' => $admin->id,
        ]);

        OrderPayment::query()->create([
            'order_number' => $nextNumber,
            'amount' => 1350,
            'payment_method' => 'cash',
            'provider' => OrderPayment::PROVIDER_MANUAL,
            'status' => OrderPaymentStatus::PENDING,
            'access_token_hash' => hash('sha256', 'token-2'),
        ]);

        $matched = CryptoIncomingTransaction::query()->create([
            'asset' => 'usdt',
            'network' => 'trc20',
            'txid' => 'matched-'.uniqid(),
            'to_address' => 'TXYZmatched',
            'amount' => '10.00',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => now(),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_MATCHED,
            'order_payment_id' => $payment->id,
            'matched_at' => now(),
        ]);

        $unmatched = CryptoIncomingTransaction::query()->create([
            'asset' => 'btc',
            'network' => 'bitcoin',
            'txid' => 'unmatched-'.uniqid(),
            'to_address' => 'bc1qunmatched',
            'amount' => '0.01000000',
            'confirmed' => true,
            'confirmations' => 1,
            'occurred_at' => now(),
            'detected_at' => now(),
            'last_seen_at' => now(),
            'match_status' => CryptoIncomingTransaction::MATCH_UNMATCHED,
            'order_payment_id' => null,
        ]);

        $aml = CryptoAmlCheck::query()->create([
            'crypto_incoming_transaction_id' => $matched->id,
            'order_payment_id' => $payment->id,
            'provider' => 'getblock',
            'network' => 'trc20',
            'asset' => 'usdt',
            'txid' => $matched->txid,
            'status' => 'clean',
        ]);

        OrderMailDispatch::query()->create([
            'order_number' => $paidNumber,
            'recipient_type' => OrderMailDispatch::TYPE_CUSTOMER,
            'recipient_email' => 'buyer@example.com',
            'status' => OrderMailDispatch::STATUS_SENT,
        ]);

        $issuedPromo = PromoCode::query()->create([
            'code' => 'TRAVA-ISSUED',
            'amount' => 60,
            'status' => 'active',
            'order_number' => $paidNumber,
            'activated_at' => now(),
        ]);

        $reusedPromo = PromoCode::query()->create([
            'code' => 'TRAVA-REUSED',
            'amount' => 150,
            'status' => 'used',
            'order_number' => $paidNumber,
            'activated_at' => now(),
            'used_at' => now(),
        ]);

        Storage::disk('local')->put($receiptPath, 'receipt');
        Storage::disk('public')->put('order-images/'.$paidNumber.'/row-2.jpg', 'order-image');

        return [
            'paid_number' => $paidNumber,
            'payment' => $payment,
            'matched' => $matched,
            'unmatched' => $unmatched,
            'aml' => $aml,
            'issued_promo' => $issuedPromo,
            'reused_promo' => $reusedPromo,
            'receipt_path' => $receiptPath,
        ];
    }

    private function saveOrder(string $number, string $promoCode, float $discount): void
    {
        app(OrderExcelService::class)->save([
            'number' => $number,
            'created_at' => '23.12.2026 12:00:00',
            'name' => 'Иван',
            'phone' => '',
            'email' => 'ivan@example.com',
            'city' => 'Москва',
            'address' => '',
            'comment' => '',
            'payment_method' => 'Наличные',
            'promo_code' => $promoCode,
            'subtotal' => 1500,
            'discount' => $discount,
            'delivery' => 0,
            'total' => 1500 - $discount,
            'delivery_method' => 'Курьер',
            'extra_fields' => [],
            'items' => [],
            'bonuses' => [],
        ]);
    }
}
