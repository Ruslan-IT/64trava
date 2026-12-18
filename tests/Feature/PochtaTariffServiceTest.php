<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Country;
use App\Models\PackageWeightSetting;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\PackageWeightCalculator;
use App\Services\PochtaTariffService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PochtaTariffServiceTest extends TestCase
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

        Cache::flush();
        PackageWeightSetting::query()->delete();
        PackageWeightSetting::current()->update([
            'average_seed_weight_g' => '0.02',
            'postal_packaging_weight_g' => '10',
            'origin_postal_code' => '101000',
            'domestic_object_code' => '4030',
            'international_object_code' => '4031',
        ]);
    }

    public function test_non_russian_post_slug_is_detected(): void
    {
        $service = app(PochtaTariffService::class);
        $this->assertFalse($service->isRussianPost('moscow-courier'));
        $this->assertTrue($service->isRussianPost('russian-post'));
    }

    public function test_domestic_quote_uses_from_to_weight_object(): void
    {
        Http::fake([
            'tariff.pochta.ru/*' => Http::response([
                'paynds' => 39000,
                'pay' => 31967,
                'nds' => 7033,
                'name' => 'Посылка',
            ], 200),
        ]);

        $variant = $this->seedVariant();
        $russia = Country::query()->updateOrCreate(
            ['slug' => Country::SLUG_RUSSIA],
            ['name' => 'Россия', 'iso2' => 'RU', 'is_active' => true, 'has_region_directory' => true, 'sort_order' => 1]
        );

        $quote = app(PochtaTariffService::class)->quoteFromCart(
            cart: [$variant->id => ['variant_id' => $variant->id, 'quantity' => 1]],
            country: $russia,
            destinationPostalCode: '190000',
        );

        $this->assertTrue($quote->ok);
        $this->assertSame(390.0, $quote->amountRub);
        $this->assertSame('4030', $quote->snapshot['object']);
        $this->assertSame('101000', $quote->snapshot['from']);
        $this->assertSame('190000', $quote->snapshot['to']);

        Http::assertSent(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $query);

            return str_contains($request->url(), 'tariff.pochta.ru/v2/calculate/tariff')
                && ($query['object'] ?? null) == '4030'
                && ($query['from'] ?? null) == '101000'
                && ($query['to'] ?? null) == '190000'
                && isset($query['weight'])
                && ! isset($query['country-to']);
        });
    }

    public function test_international_quote_uses_country_to_ptm2(): void
    {
        Http::fake([
            'tariff.pochta.ru/*' => Http::response([
                'paynds' => 60146,
                'pay' => 49300,
                'name' => 'Посылка обыкновенная международная исходящая',
            ], 200),
        ]);

        $variant = $this->seedVariant();
        $armenia = Country::query()->updateOrCreate(
            ['slug' => 'armenia'],
            [
                'name' => 'Армения',
                'iso2' => 'AM',
                'pochta_country_code' => 51,
                'is_active' => true,
                'has_region_directory' => false,
                'sort_order' => 2,
            ]
        );

        $quote = app(PochtaTariffService::class)->quoteFromCart(
            cart: [$variant->id => ['variant_id' => $variant->id, 'quantity' => 1]],
            country: $armenia,
            destinationPostalCode: null,
        );

        $this->assertTrue($quote->ok);
        $this->assertSame(601.46, $quote->amountRub);
        $this->assertSame(51, $quote->snapshot['country_to']);
        $this->assertSame('4031', $quote->snapshot['object']);

        Http::assertSent(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $query);

            return ($query['object'] ?? null) == '4031'
                && ($query['country-to'] ?? null) == '51'
                && ($query['from'] ?? null) == '101000'
                && ! isset($query['to']);
        });
    }

    public function test_incomplete_weight_blocks_quote(): void
    {
        Http::fake();

        $brand = Brand::query()->create(['name' => 'NoWeight '.uniqid()]);
        $product = Product::query()->create([
            'brand_id' => $brand->id,
            'name' => 'NoWeight Product',
            'price' => 100,
            'seed_type' => 'F',
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'NW-'.uniqid(),
            'package_size' => 0,
            'price' => 100,
            'stock' => 1,
        ]);

        $russia = Country::query()->updateOrCreate(
            ['slug' => Country::SLUG_RUSSIA],
            ['name' => 'Россия', 'iso2' => 'RU', 'is_active' => true, 'has_region_directory' => true, 'sort_order' => 1]
        );

        $quote = app(PochtaTariffService::class)->quoteFromCart(
            cart: [$variant->id => ['variant_id' => $variant->id, 'quantity' => 1]],
            country: $russia,
            destinationPostalCode: '190000',
        );

        $this->assertFalse($quote->ok);
        $this->assertSame('weight', $quote->status);
        Http::assertNothingSent();
    }

    public function test_api_error_is_not_free_delivery(): void
    {
        Http::fake([
            'tariff.pochta.ru/*' => Http::response([
                'errors' => [['msg' => 'Индекс не найден']],
            ], 200),
        ]);

        $variant = $this->seedVariant();
        $russia = Country::query()->updateOrCreate(
            ['slug' => Country::SLUG_RUSSIA],
            ['name' => 'Россия', 'iso2' => 'RU', 'is_active' => true, 'has_region_directory' => true, 'sort_order' => 1]
        );

        $quote = app(PochtaTariffService::class)->quoteFromCart(
            cart: [$variant->id => ['variant_id' => $variant->id, 'quantity' => 1]],
            country: $russia,
            destinationPostalCode: '000000',
        );

        $this->assertFalse($quote->ok);
        $this->assertNull($quote->amountRub);
        $this->assertStringContainsString('Индекс', $quote->message);
    }

    public function test_identical_requests_use_cache(): void
    {
        Http::fake([
            'tariff.pochta.ru/*' => Http::response(['paynds' => 39000], 200),
        ]);

        $variant = $this->seedVariant();
        $russia = Country::query()->updateOrCreate(
            ['slug' => Country::SLUG_RUSSIA],
            ['name' => 'Россия', 'iso2' => 'RU', 'is_active' => true, 'has_region_directory' => true, 'sort_order' => 1]
        );
        $service = app(PochtaTariffService::class);
        $cart = [$variant->id => ['variant_id' => $variant->id, 'quantity' => 1]];

        $first = $service->quoteFromCart($cart, $russia, '190000');
        $second = $service->quoteFromCart($cart, $russia, '190000');

        $this->assertTrue($first->ok);
        $this->assertTrue($second->ok);
        Http::assertSentCount(1);
    }

    public function test_missing_origin_postal_blocks_quote(): void
    {
        Http::fake();
        PackageWeightSetting::current()->update(['origin_postal_code' => null]);

        $variant = $this->seedVariant();
        $russia = Country::query()->updateOrCreate(
            ['slug' => Country::SLUG_RUSSIA],
            ['name' => 'Россия', 'iso2' => 'RU', 'is_active' => true, 'has_region_directory' => true, 'sort_order' => 1]
        );

        $quote = app(PochtaTariffService::class)->quoteFromCart(
            cart: [$variant->id => ['variant_id' => $variant->id, 'quantity' => 1]],
            country: $russia,
            destinationPostalCode: '190000',
        );

        $this->assertFalse($quote->ok);
        $this->assertSame('config', $quote->status);
        Http::assertNothingSent();
    }

    public function test_iso2_is_not_used_as_country_to(): void
    {
        Http::fake([
            'tariff.pochta.ru/*' => Http::response(['paynds' => 50000], 200),
        ]);

        $variant = $this->seedVariant();
        $country = Country::query()->updateOrCreate(
            ['slug' => 'kazakhstan'],
            [
                'name' => 'Казахстан',
                'iso2' => 'KZ',
                'pochta_country_code' => 398,
                'is_active' => true,
                'has_region_directory' => false,
                'sort_order' => 3,
            ]
        );

        app(PochtaTariffService::class)->quoteFromCart(
            cart: [$variant->id => ['variant_id' => $variant->id, 'quantity' => 1]],
            country: $country,
            destinationPostalCode: null,
        );

        Http::assertSent(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $query);

            return ($query['country-to'] ?? null) == '398'
                && ($query['country-to'] ?? null) != 'KZ';
        });
    }

    private function seedVariant(): ProductVariant
    {
        $brand = Brand::query()->create(['name' => 'Pochta Farm '.uniqid()]);
        $product = Product::query()->create([
            'brand_id' => $brand->id,
            'name' => 'Pochta Strain '.uniqid(),
            'price' => 1000,
            'seed_type' => 'F',
            'unit_packaging_weight_g' => '2',
        ]);

        return ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'POCHTA-'.uniqid(),
            'package_size' => 10,
            'price' => 1000,
            'stock' => 10,
        ]);
    }
}
