<?php

namespace Tests\Feature;

use App\Livewire\CheckoutOptions;
use App\Models\CheckoutDeliveryMethod;
use App\Support\CheckoutCityScope;
use Database\Seeders\CheckoutSettingsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

class CheckoutOptionsCityScopeTest extends TestCase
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

    public function test_city_scope_filters_deliveries_and_resets_unavailable_payment(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);

        $this->assertSame(
            [CheckoutCityScope::MOSCOW],
            CheckoutDeliveryMethod::query()->where('slug', 'moscow-courier')->value('city_scopes')
        );

        Livewire::test(CheckoutOptions::class)
            ->assertSet('selectedCityScope', CheckoutCityScope::MOSCOW)
            ->assertSet('selectedDeliverySlug', 'moscow-courier')
            ->assertSee('Доставка курьером по Мск')
            ->assertDontSee('Доставка курьером по Спб')
            ->assertSee('Доставка почтой РФ')
            ->set('selectedCityScope', CheckoutCityScope::SAINT_PETERSBURG)
            ->assertSet('selectedDeliverySlug', 'spb-courier')
            ->assertSee('Доставка курьером по Спб')
            ->assertDontSee('Доставка курьером по Мск')
            ->set('selectedCityScope', CheckoutCityScope::OTHER)
            ->assertDontSee('Доставка курьером по Мск')
            ->assertDontSee('Доставка курьером по Спб')
            ->assertSee('Доставка почтой РФ')
            ->assertSeeHtml('name="custom_city"')
            ->set('selectedDeliverySlug', 'russian-post')
            ->assertSet('selectedPaymentSlug', 'card-sbp')
            ->assertDontSeeHtml('value="cash"');
    }

    public function test_metro_section_depends_on_active_metro_field(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);

        $component = Livewire::test(CheckoutOptions::class)
            ->set('selectedCityScope', CheckoutCityScope::MOSCOW)
            ->set('selectedDeliverySlug', 'moscow-courier');

        // Metro UI is temporarily disabled (CheckoutFieldKey::METRO_SECTION_ENABLED).
        if (\App\Support\CheckoutFieldKey::METRO_SECTION_ENABLED) {
            $component
                ->assertSee('Станция метро')
                ->assertSeeHtml('name="fields[metro]"')
                ->assertSeeHtml('id="checkout-leaflet-map"');
        } else {
            $component
                ->assertDontSee('Станция метро')
                ->assertDontSeeHtml('name="fields[metro]"')
                ->assertDontSeeHtml('id="checkout-leaflet-map"')
                ->assertDontSeeHtml('leaflet.min.js');
        }

        $component
            ->assertSee('Email')
            ->assertSeeHtml('name="fields[email]"')
            ->assertSee('Telegram')
            ->assertDontSee('Дата доставки')
            ->assertDontSeeHtml('name="fields[delivery_date]"')
            ->assertDontSee('достаточно одного')
            ->set('selectedDeliverySlug', 'russian-post')
            ->assertDontSeeHtml('name="fields[metro]"')
            ->assertSeeHtml('name="fields[email]"')
            ->assertSee('Почтовый индекс')
            ->assertSee('ФИО получателя')
            ->assertDontSee('Дата доставки');
    }

    public function test_field_values_are_pruned_when_delivery_changes(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);

        Livewire::test(CheckoutOptions::class)
            ->set('selectedCityScope', CheckoutCityScope::MOSCOW)
            ->set('selectedDeliverySlug', 'moscow-courier')
            ->set('fieldValues.email', 'ivan@example.com')
            ->set('fieldValues.address', 'ул. Тверская, 1')
            ->set('selectedDeliverySlug', 'russian-post')
            ->assertSet('fieldValues.address', null)
            ->assertSet('fieldValues.email', 'ivan@example.com')
            ->assertSet('fieldValues.postal_code', '');
    }
}
