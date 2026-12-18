<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\City;
use App\Models\Country;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Region;
use App\Services\CartService;
use App\Services\OrderExcelService;
use App\Services\TelegramService;
use Database\Seeders\CheckoutSettingsSeeder;
use Database\Seeders\GeoDictionarySeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class CheckoutGeoStoreTest extends TestCase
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

        $this->artisan('migrate', [
            '--path' => 'database/migrations/2026_12_17_170000_create_package_weight_settings_and_product_weight_columns.php',
            '--force' => true,
        ]);
        $this->artisan('migrate', [
            '--path' => 'database/migrations/2026_12_17_200000_add_pochta_tariff_settings.php',
            '--force' => true,
        ]);

        \App\Models\PackageWeightSetting::current()->update([
            'origin_postal_code' => '101000',
            'domestic_object_code' => '4030',
            'international_object_code' => '4031',
        ]);
    }

    public function test_store_saves_russian_city_from_directory(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->seed(GeoDictionarySeeder::class);
        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();

        $russia = Country::query()->where('slug', Country::SLUG_RUSSIA)->firstOrFail();
        $moscowRegion = Region::query()->where('country_id', $russia->id)->where('region_code', '77')->firstOrFail();
        $city = City::query()->updateOrCreate(
            ['region_id' => $moscowRegion->id, 'name' => 'Москва', 'is_manual' => false],
            ['type_name' => 'г', 'is_active' => true, 'gar_level' => 5]
        );

        $response = $this->post(route('checkout.store'), [
            'name' => 'Иван',
            'country_id' => $russia->id,
            'region_id' => $moscowRegion->id,
            'city_id' => $city->id,
            'custom_city' => 'Москва',
            'delivery' => 'moscow-courier',
            'payment_method' => 'cash',
            'fields' => [
                'email' => 'ivan@example.com',
            ],
        ]);

        $response->assertRedirect(route('order.success'));
        $order = session('order_success');
        $this->assertSame('Россия', $order['country']);
        $this->assertSame('Москва', $order['region']);
        $this->assertSame('Москва', $order['city_name']);
        $this->assertStringContainsString('Москва', $order['city']);
    }

    public function test_store_accepts_manual_russian_city_and_foreign_city(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->seed(GeoDictionarySeeder::class);
        Http::fake([
            'tariff.pochta.ru/*' => Http::response(['paynds' => 39000], 200),
        ]);
        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();

        $russia = Country::query()->where('slug', Country::SLUG_RUSSIA)->firstOrFail();
        $tatarstan = Region::query()->where('country_id', $russia->id)->where('region_code', '16')->firstOrFail();

        $response = $this->post(route('checkout.store'), [
            'name' => 'Иван',
            'country_id' => $russia->id,
            'region_id' => $tatarstan->id,
            'custom_city' => 'Иннополис',
            'delivery' => 'russian-post',
            'payment_method' => 'card-sbp',
            'fields' => [
                'email' => 'ivan@example.com',
                'postal_code' => '420500',
                'recipient_name' => 'Иван Иванов',
                'recipient_phone' => '+79990001122',
            ],
        ]);

        $response->assertRedirect();
        $this->assertStringContainsString('/payment', (string) $response->headers->get('Location'));

        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();
        $armenia = Country::query()->where('slug', 'armenia')->firstOrFail();

        $response = $this->post(route('checkout.store'), [
            'name' => 'Арам',
            'country_id' => $armenia->id,
            'custom_city' => 'Ереван',
            'delivery' => 'russian-post',
            'payment_method' => 'card-sbp',
            'fields' => [
                'email' => 'aram@example.com',
                'postal_code' => '0001',
                'recipient_name' => 'Арам Арамян',
                'recipient_phone' => '+37490001122',
            ],
        ]);

        $response->assertRedirect();
        $this->assertStringContainsString('/payment', (string) $response->headers->get('Location'));
    }

    public function test_store_rejects_city_from_another_region(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->seed(GeoDictionarySeeder::class);
        $this->putVariantInCart();

        $russia = Country::query()->where('slug', Country::SLUG_RUSSIA)->firstOrFail();
        $moscowRegion = Region::query()->where('country_id', $russia->id)->where('region_code', '77')->firstOrFail();
        $spbRegion = Region::query()->where('country_id', $russia->id)->where('region_code', '78')->firstOrFail();
        $spbCity = City::query()->updateOrCreate(
            ['region_id' => $spbRegion->id, 'name' => 'Санкт-Петербург', 'is_manual' => false],
            ['type_name' => 'г', 'is_active' => true, 'gar_level' => 5]
        );

        $response = $this->from(route('checkout.index'))->post(route('checkout.store'), [
            'name' => 'Иван',
            'country_id' => $russia->id,
            'region_id' => $moscowRegion->id,
            'city_id' => $spbCity->id,
            'custom_city' => 'Санкт-Петербург',
            'delivery' => 'moscow-courier',
            'payment_method' => 'cash',
            'fields' => [
                'email' => 'ivan@example.com',
            ],
        ]);

        $response->assertRedirect(route('checkout.index'));
        $response->assertSessionHasErrors(['city_id']);
    }

    private function putVariantInCart(): void
    {
        $brand = Brand::query()->create(['name' => 'Geo Farm '.uniqid()]);
        $product = Product::query()->create([
            'brand_id' => $brand->id,
            'name' => 'Geo Strain '.uniqid(),
            'price' => 1500,
            'seed_type' => 'F',
            'unit_packaging_weight_g' => '2',
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'GEO-'.uniqid(),
            'package_size' => 5,
            'price' => 1500,
            'stock' => 10,
        ]);

        app(CartService::class)->add($variant, 1);
    }

    private function mockCheckoutSideEffects(): void
    {
        $excel = Mockery::mock(OrderExcelService::class);
        $excel->shouldReceive('save')->once()->andReturn('ORD-geo.xlsx');
        $excel->shouldReceive('getFilePath')->andReturn(null);
        $this->app->instance(OrderExcelService::class, $excel);

        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('sendMessage')->andReturn(['status' => 200]);
        $telegram->shouldReceive('sendDocument')->andReturn(['status' => 200]);
        $this->app->instance(TelegramService::class, $telegram);
    }
}
