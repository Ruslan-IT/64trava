<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CartService;
use App\Services\OrderExcelService;
use App\Services\TelegramService;
use App\Support\CheckoutCityScope;
use Database\Seeders\CheckoutSettingsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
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

    public function test_store_rejects_missing_contact_group(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->putVariantInCart();

        $response = $this->from(route('checkout.index'))->post(route('checkout.store'), [
            'name' => 'Иван',
            'city_scope' => CheckoutCityScope::MOSCOW,
            'delivery' => 'moscow-courier',
            'payment_method' => 'cash',
            'fields' => [
                'metro' => 'Киевская',
                'delivery_date' => '2026-12-10',
                'comment' => 'После 18:00',
            ],
        ]);

        $response->assertRedirect(route('checkout.index'));
        $response->assertSessionHasErrors(['fields.telegram', 'fields.phone']);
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
                'telegram' => '@ivan',
                'city' => 'Казань',
                'postal_code' => '420000',
                'recipient_name' => 'Иван Иванов',
                'recipient_phone' => '+79990001122',
            ],
        ]);

        $response->assertRedirect(route('checkout.index'));
        $response->assertSessionHasErrors(['payment_method']);
    }

    public function test_store_accepts_moscow_courier_with_telegram_or_group(): void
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
                'telegram' => '@ivan',
                'phone' => '',
                'metro' => 'Киевская',
                'address' => '',
                'delivery_date' => '2026-12-10',
                'comment' => 'После 18:00',
            ],
        ]);

        $response->assertRedirect(route('order.success'));
        $this->assertNotEmpty(session('order_success'));
        $this->assertSame('Доставка курьером по Мск', session('order_success')['delivery_method']);
        $this->assertSame('Москва', session('order_success')['city']);
        $this->assertSame('@ivan', session('order_success')['phone']);
        $this->assertStringContainsString('м. Киевская', session('order_success')['address']);
    }

    public function test_store_accepts_moscow_courier_without_metro(): void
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
                'telegram' => '@ivan',
                'phone' => '',
                'address' => 'ул. Тверская, 1',
                'delivery_date' => '2026-12-10',
                'comment' => 'Без метро',
            ],
        ]);

        $response->assertRedirect(route('order.success'));
        $response->assertSessionDoesntHaveErrors();
        $this->assertNotEmpty(session('order_success'));
        $this->assertSame('ул. Тверская, 1', session('order_success')['address']);
        $this->assertStringNotContainsString('м. ', (string) session('order_success')['address']);
    }

    public function test_store_accepts_russian_post_order(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();

        $response = $this->post(route('checkout.store'), [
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

        $payment = \App\Models\OrderPayment::query()->first();
        $this->assertNotNull($payment);
        $response->assertRedirect();
        $this->assertStringContainsString(
            '/order/'.$payment->order_number.'/payment',
            (string) $response->headers->get('Location')
        );
        $this->assertSame(1500.0, (float) $payment->amount);
        $this->assertSame('card-sbp', $payment->payment_method);
    }

    private function putVariantInCart(): void
    {
        $brand = Brand::query()->create(['name' => 'Checkout Farm '.uniqid()]);
        $product = Product::query()->create([
            'brand_id' => $brand->id,
            'name' => 'Checkout Strain '.uniqid(),
            'price' => 1500,
            'seed_type' => 'F',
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
