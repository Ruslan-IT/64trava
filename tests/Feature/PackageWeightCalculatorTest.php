<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\PackageWeightSetting;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\PackageWeightCalculator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PackageWeightCalculatorTest extends TestCase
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

        PackageWeightSetting::query()->delete();
        PackageWeightSetting::current()->update([
            'average_seed_weight_g' => '0.020000',
            'postal_packaging_weight_g' => '10.0000',
        ]);
    }

    public function test_default_seed_weight_is_0_02(): void
    {
        PackageWeightSetting::query()->delete();
        $settings = PackageWeightSetting::current();

        $this->assertSame('0.020000', $settings->averageSeedWeightGrams());
        $this->assertSame('10.0000', $settings->postalPackagingWeightGrams());
    }

    public function test_example_two_packs_of_ten_seeds(): void
    {
        $variant = $this->makeSeedVariant(
            seedsPerPack: 10,
            unitPackagingG: '2',
        );

        $result = app(PackageWeightCalculator::class)->calculateLines([
            ['variant_id' => $variant->id, 'quantity' => 2],
        ]);

        // Seeds 2*10*0.02=0.4; packs 2*2=4; postal 10 → 14.4 g
        $this->assertTrue($result->isComplete);
        $this->assertSame('14.400000', $result->totalWeightGrams());
        $this->assertSame(15, $result->totalWeightGramsCeil());
        $this->assertSame(1, count($result->lines));
    }

    public function test_changing_seed_weight_affects_all_seed_products(): void
    {
        $variantA = $this->makeSeedVariant(seedsPerPack: 5, unitPackagingG: '0');
        $variantB = $this->makeSeedVariant(seedsPerPack: 10, unitPackagingG: '0');

        PackageWeightSetting::current()->update([
            'average_seed_weight_g' => '0.05',
            'postal_packaging_weight_g' => '0',
        ]);

        $result = app(PackageWeightCalculator::class)->calculateLines([
            ['variant_id' => $variantA->id, 'quantity' => 1],
            ['variant_id' => $variantB->id, 'quantity' => 1],
        ]);

        // 5*0.05 + 10*0.05 = 0.75
        $this->assertSame('0.750000', $result->totalWeightGrams());
    }

    public function test_product_and_variant_packaging_weights_are_persisted(): void
    {
        $product = $this->makeProduct(['unit_packaging_weight_g' => '2.5']);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'WT-'.uniqid(),
            'package_size' => 3,
            'price' => 100,
            'stock' => 10,
            'unit_packaging_weight_g' => '3.5',
        ]);

        $this->assertSame('2.5000', (string) $product->fresh()->unit_packaging_weight_g);
        $this->assertSame('3.5000', (string) $variant->fresh()->unit_packaging_weight_g);
        $this->assertSame(3, $variant->fresh()->package_size);
    }

    public function test_quantity_of_identical_packs_is_multiplied(): void
    {
        $variant = $this->makeSeedVariant(seedsPerPack: 10, unitPackagingG: '1');

        PackageWeightSetting::current()->update([
            'postal_packaging_weight_g' => '0',
        ]);

        $result = app(PackageWeightCalculator::class)->calculateLines([
            ['variant_id' => $variant->id, 'quantity' => 4],
        ]);

        // 4 * (10*0.02 + 1) = 4 * 1.2 = 4.8
        $this->assertSame('4.800000', $result->totalWeightGrams());
    }

    public function test_multiple_products_are_summed_and_postal_added_once(): void
    {
        $a = $this->makeSeedVariant(seedsPerPack: 10, unitPackagingG: '2');
        $b = $this->makeSeedVariant(seedsPerPack: 5, unitPackagingG: '1');

        $result = app(PackageWeightCalculator::class)->calculateLines([
            ['variant_id' => $a->id, 'quantity' => 1],
            ['variant_id' => $b->id, 'quantity' => 2],
        ]);

        // A: 10*0.02+2=2.2
        // B: 2*(5*0.02+1)=2.2
        // postal 10 → 14.4
        $this->assertSame('14.400000', $result->totalWeightGrams());
        $this->assertSame('10.000000', $result->postalPackagingWeightGrams());
    }

    public function test_settings_change_affects_next_calculation(): void
    {
        $variant = $this->makeSeedVariant(seedsPerPack: 10, unitPackagingG: '0');

        $before = app(PackageWeightCalculator::class)->calculateLines([
            ['variant_id' => $variant->id, 'quantity' => 1],
        ]);
        $this->assertSame('10.200000', $before->totalWeightGrams());

        PackageWeightSetting::current()->update([
            'average_seed_weight_g' => '0.1',
            'postal_packaging_weight_g' => '5',
        ]);

        $after = app(PackageWeightCalculator::class)->calculateLines([
            ['variant_id' => $variant->id, 'quantity' => 1],
        ]);
        $this->assertSame('6.000000', $after->totalWeightGrams());
    }

    public function test_absolute_weight_products_are_not_treated_as_seeds(): void
    {
        $product = $this->makeProduct([
            'unit_packaging_weight_g' => '999',
            'weight_g' => '50',
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'ABS-'.uniqid(),
            'package_size' => 10,
            'price' => 100,
            'stock' => 5,
        ]);

        PackageWeightSetting::current()->update([
            'postal_packaging_weight_g' => '0',
        ]);

        $result = app(PackageWeightCalculator::class)->calculateLines([
            ['variant_id' => $variant->id, 'quantity' => 2],
        ]);

        $this->assertSame('absolute', $result->lines[0]['mode']);
        $this->assertSame('100.000000', $result->totalWeightGrams());
    }

    public function test_variant_packaging_override_is_used(): void
    {
        $product = $this->makeProduct(['unit_packaging_weight_g' => '2']);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'OVR-'.uniqid(),
            'package_size' => 10,
            'price' => 100,
            'stock' => 5,
            'unit_packaging_weight_g' => '5',
        ]);

        PackageWeightSetting::current()->update([
            'postal_packaging_weight_g' => '0',
        ]);

        $result = app(PackageWeightCalculator::class)->calculateLines([
            ['variant_id' => $variant->id, 'quantity' => 1],
        ]);

        // 10*0.02 + 5 = 5.2
        $this->assertSame('5.200000', $result->totalWeightGrams());
    }

    public function test_missing_weight_data_does_not_invent_mass(): void
    {
        $product = $this->makeProduct();
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'MISS-'.uniqid(),
            'package_size' => 0,
            'price' => 100,
            'stock' => 1,
        ]);

        $result = app(PackageWeightCalculator::class)->calculateLines([
            ['variant_id' => $variant->id, 'quantity' => 1],
        ]);

        $this->assertFalse($result->isComplete);
        $this->assertNull($result->lines[0]['line_weight_mg']);
        $this->assertSame('10.000000', $result->totalWeightGrams()); // only postal
        $this->assertSame('missing_seed_count_and_weight', $result->lines[0]['reason']);
    }

    public function test_calculate_from_cart_uses_server_cart_rows(): void
    {
        $variant = $this->makeSeedVariant(seedsPerPack: 10, unitPackagingG: '2');

        $result = app(PackageWeightCalculator::class)->calculateFromCart([
            $variant->id => [
                'variant_id' => $variant->id,
                'quantity' => 2,
            ],
        ]);

        $this->assertSame('14.400000', $result->totalWeightGrams());
    }

    public function test_seeder_does_not_overwrite_admin_values(): void
    {
        PackageWeightSetting::current()->update([
            'average_seed_weight_g' => '0.07',
            'postal_packaging_weight_g' => '12.5',
        ]);

        PackageWeightSetting::current();

        $settings = PackageWeightSetting::current()->fresh();
        $this->assertSame('0.070000', (string) $settings->average_seed_weight_g);
        $this->assertSame('12.5000', (string) $settings->postal_packaging_weight_g);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function makeProduct(array $extra = []): Product
    {
        $brand = Brand::query()->create(['name' => 'Weight Farm '.uniqid()]);

        return Product::query()->create(array_merge([
            'brand_id' => $brand->id,
            'name' => 'Weight Strain '.uniqid(),
            'price' => 1000,
            'seed_type' => 'F',
        ], $extra));
    }

    private function makeSeedVariant(int $seedsPerPack, string $unitPackagingG): ProductVariant
    {
        $product = $this->makeProduct([
            'unit_packaging_weight_g' => $unitPackagingG,
        ]);

        return ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'SEED-'.uniqid(),
            'package_size' => $seedsPerPack,
            'price' => 500,
            'stock' => 20,
        ]);
    }
}
