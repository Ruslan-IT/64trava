<?php

namespace Tests\Feature;

use App\Models\CheckoutDeliveryMethod;
use App\Models\CheckoutPaymentMethod;
use Database\Seeders\CheckoutSettingsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class CheckoutSettingsSeederTest extends TestCase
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

    public function test_checkout_settings_seeder_fills_delivery_and_payment_catalog(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);

        $this->assertSame(5, CheckoutDeliveryMethod::query()->count());
        $this->assertSame(4, CheckoutPaymentMethod::query()->count());

        $moscow = CheckoutDeliveryMethod::query()->where('slug', 'moscow-courier')->first();
        $this->assertNotNull($moscow);
        $this->assertTrue($moscow->fields()->where('field_key', 'email')->where('is_required', true)->exists());
        $this->assertTrue($moscow->fields()->where('field_key', 'metro')->exists());
        $this->assertFalse($moscow->fields()->where('field_key', 'delivery_date')->where('is_active', true)->exists());
        $this->assertSame(4, $moscow->paymentMethods()->count());

        $post = CheckoutDeliveryMethod::query()->where('slug', 'russian-post')->first();
        $this->assertNotNull($post);
        $this->assertFalse($post->paymentMethods()->where('slug', 'cash')->exists());
        $this->assertTrue($post->fields()->where('field_key', 'email')->exists());
        $this->assertTrue($post->fields()->where('field_key', 'postal_code')->exists());

        $cash = CheckoutPaymentMethod::query()->where('slug', 'cash')->first();
        $this->assertNotNull($cash);
        $this->assertEquals(20000, (float) $cash->prepayment_threshold);
    }
}
