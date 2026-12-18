<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\OrderPayment;
use App\Models\PackageWeightSetting;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CartService;
use App\Services\OrderExcelService;
use App\Services\TelegramService;
use App\Support\CheckoutCityScope;
use Database\Seeders\CheckoutSettingsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\TestCase;

class CheckoutStoreTest extends TestCase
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

        Mail::fake();

        $this->artisan('migrate', [
            '--path' => 'database/migrations/2026_12_17_150000_create_order_notification_tables.php',
            '--force' => true,
        ]);
        $this->artisan('migrate', [
            '--path' => 'database/migrations/2026_12_17_170000_create_package_weight_settings_and_product_weight_columns.php',
            '--force' => true,
        ]);
        $this->artisan('migrate', [
            '--path' => 'database/migrations/2026_12_17_200000_add_pochta_tariff_settings.php',
            '--force' => true,
        ]);
    }

    public function test_store_rejects_missing_email(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->putVariantInCart();

        $response = $this->from(route('checkout.index'))->post(route('checkout.store'), [
            'name' => 'Иван',
            'city_scope' => CheckoutCityScope::MOSCOW,
            'delivery' => 'moscow-courier',
            'payment_method' => 'cash',
            'fields' => [
                'telegram' => '@ivan',
                'phone' => '',
                'comment' => 'После 18:00',
            ],
        ]);

        $response->assertRedirect(route('checkout.index'));
        $response->assertSessionHasErrors(['fields.email']);
    }

    public function test_store_rejects_invalid_email(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->putVariantInCart();

        $response = $this->from(route('checkout.index'))->post(route('checkout.store'), [
            'name' => 'Иван',
            'city_scope' => CheckoutCityScope::MOSCOW,
            'delivery' => 'moscow-courier',
            'payment_method' => 'cash',
            'fields' => [
                'email' => 'not-an-email',
            ],
        ]);

        $response->assertRedirect(route('checkout.index'));
        $response->assertSessionHasErrors(['fields.email']);
    }

    public function test_store_rejects_unavailable_payment_for_delivery(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->putVariantInCart();

        $response = $this->from(route('checkout.index'))->post(route('checkout.store'), [
            'name' => 'Иван',
            'city_scope' => CheckoutCityScope::MOSCOW,
            'delivery' => 'russian-post',
            'payment_method' => 'cash',
            'fields' => [
                'email' => 'ivan@example.com',
                'city' => 'Казань',
                'postal_code' => '420000',
                'recipient_name' => 'Иван Иванов',
                'recipient_phone' => '+79990001122',
            ],
        ]);

        $response->assertRedirect(route('checkout.index'));
        $response->assertSessionHasErrors(['payment_method']);
    }

    public function test_store_accepts_moscow_courier_with_email_only(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();

        $response = $this->post(route('checkout.store'), [
            'name' => 'Иван',
            'city_scope' => CheckoutCityScope::MOSCOW,
            'delivery' => 'moscow-courier',
            'payment_method' => 'cash',
            'fields' => [
                'email' => 'ivan@example.com',
            ],
        ]);

        $response->assertRedirect(route('order.success'));
        $this->assertNotEmpty(session('order_success'));
        $this->assertSame('ivan@example.com', session('order_success')['email']);
        $this->assertSame('Доставка курьером по Мск', session('order_success')['delivery_method']);
        $this->assertSame('Москва', session('order_success')['city']);
    }

    public function test_store_accepts_moscow_courier_without_phone_telegram_address_comment(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();

        $response = $this->post(route('checkout.store'), [
            'name' => 'Иван',
            'city_scope' => CheckoutCityScope::MOSCOW,
            'delivery' => 'moscow-courier',
            'payment_method' => 'cash',
            'fields' => [
                'email' => 'buyer@example.com',
                'telegram' => '',
                'phone' => '',
                'address' => '',
                'comment' => '',
            ],
        ]);

        $response->assertRedirect(route('order.success'));
        $response->assertSessionDoesntHaveErrors();
        $this->assertSame('buyer@example.com', session('order_success')['email']);
        $this->assertSame('', (string) session('order_success')['phone']);
        $this->assertSame('', (string) session('order_success')['address']);
        $this->assertSame('', (string) session('order_success')['comment']);
    }

    public function test_store_accepts_moscow_courier_without_delivery_date(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();

        $response = $this->post(route('checkout.store'), [
            'name' => 'Иван',
            'city_scope' => CheckoutCityScope::MOSCOW,
            'delivery' => 'moscow-courier',
            'payment_method' => 'cash',
            'fields' => [
                'email' => 'ivan@example.com',
                'telegram' => '@ivan',
                'address' => 'ул. Тверская, 1',
            ],
        ]);

        $response->assertRedirect(route('order.success'));
        $response->assertSessionDoesntHaveErrors();
        $this->assertSame('ул. Тверская, 1', session('order_success')['address']);
        $this->assertStringNotContainsString('м. ', (string) session('order_success')['address']);
    }

    public function test_store_accepts_russian_post_order(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        PackageWeightSetting::current()->update([
            'origin_postal_code' => '101000',
            'domestic_object_code' => '4030',
            'international_object_code' => '4031',
        ]);
        Http::fake([
            'tariff.pochta.ru/*' => Http::response(['paynds' => 39000], 200),
        ]);
        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();

        $response = $this->post(route('checkout.store'), [
            'name' => 'Иван',
            'city_scope' => CheckoutCityScope::OTHER,
            'custom_city' => 'Казань',
            'delivery' => 'russian-post',
            'payment_method' => 'card-sbp',
            'delivery_price' => 1,
            'fields' => [
                'email' => 'ivan@example.com',
                'city' => 'Казань',
                'postal_code' => '420000',
                'recipient_name' => 'Иван Иванов',
                'recipient_phone' => '+79990001122',
            ],
        ]);

        $payment = OrderPayment::query()->first();
        $this->assertNotNull($payment);
        $response->assertRedirect();
        $this->assertStringContainsString(
            '/order/'.$payment->order_number.'/payment',
            (string) $response->headers->get('Location')
        );
        // Goods 1500 + Pochta 390 (from paynds), browser delivery_price ignored.
        $this->assertSame(1890.0, (float) $payment->amount);
        $this->assertSame('card-sbp', $payment->payment_method);
        Http::assertSentCount(1);
    }

    public function test_store_rejects_russian_post_when_tariff_fails(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        PackageWeightSetting::current()->update(['origin_postal_code' => '101000']);
        Http::fake([
            'tariff.pochta.ru/*' => Http::response(['errors' => [['msg' => 'Нет тарифа']]], 200),
        ]);
        $this->putVariantInCart();

        $response = $this->from(route('checkout.index'))->post(route('checkout.store'), [
            'name' => 'Иван',
            'city_scope' => CheckoutCityScope::OTHER,
            'custom_city' => 'Казань',
            'delivery' => 'russian-post',
            'payment_method' => 'card-sbp',
            'fields' => [
                'email' => 'ivan@example.com',
                'city' => 'Казань',
                'postal_code' => '420000',
                'recipient_name' => 'Иван Иванов',
                'recipient_phone' => '+79990001122',
            ],
        ]);

        $response->assertRedirect(route('checkout.index'));
        $response->assertSessionHasErrors('delivery');
        $this->assertSame(0, OrderPayment::query()->count());
    }

    private function putVariantInCart(): void
    {
        $brand = Brand::query()->create(['name' => 'Checkout Farm '.uniqid()]);
        $product = Product::query()->create([
            'brand_id' => $brand->id,
            'name' => 'Checkout Strain '.uniqid(),
            'price' => 1500,
            'seed_type' => 'F',
            'unit_packaging_weight_g' => '2',
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'CHK-'.uniqid(),
            'package_size' => 5,
            'price' => 1500,
            'stock' => 10,
        ]);

        app(CartService::class)->add($variant, 1);
    }

    private function mockCheckoutSideEffects(): void
    {
        $excel = Mockery::mock(OrderExcelService::class);
        $excel->shouldReceive('save')->once()->andReturn('ORD-test.xlsx');
        $excel->shouldReceive('getFilePath')->andReturn(null);
        $this->app->instance(OrderExcelService::class, $excel);

        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('sendMessage')->andReturn(['status' => 200]);
        $telegram->shouldReceive('sendDocument')->andReturn(['status' => 200]);
        $this->app->instance(TelegramService::class, $telegram);
    }
}
