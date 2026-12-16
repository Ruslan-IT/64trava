<?php

namespace Tests\Feature;

use App\Livewire\CheckoutOptions;
use App\Models\CheckoutDeliveryMethod;
use App\Models\City;
use App\Models\Country;
use App\Models\Region;
use App\Support\CheckoutCityScope;
use Database\Seeders\CheckoutSettingsSeeder;
use Database\Seeders\GeoDictionarySeeder;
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
        $this->seed(GeoDictionarySeeder::class);

        $this->assertSame(
            [CheckoutCityScope::MOSCOW],
            CheckoutDeliveryMethod::query()->where('slug', 'moscow-courier')->value('city_scopes')
        );

        $russia = Country::query()->where('slug', Country::SLUG_RUSSIA)->firstOrFail();
        $tatarstan = Region::query()->where('country_id', $russia->id)->where('region_code', '16')->firstOrFail();
        $leningrad = Region::query()->where('country_id', $russia->id)->where('region_code', '47')->firstOrFail();
        $armenia = Country::query()->where('slug', 'armenia')->firstOrFail();

        Livewire::test(CheckoutOptions::class)
            ->assertSet('selectedCityScope', CheckoutCityScope::OTHER)
            ->assertSee('Доставка почтой РФ')
            ->assertDontSeeHtml('>Москва</option>')
            ->assertDontSeeHtml('>Санкт-Петербург</option>')
            ->assertDontSeeHtml('>Севастополь</option>')
            ->set('customCity', 'Москва')
            ->assertSet('selectedCityScope', CheckoutCityScope::MOSCOW)
            ->assertSee('Доставка курьером по Мск')
            ->assertDontSee('Доставка курьером по Спб')
            ->set('customCity', 'Санкт-Петербург')
            ->assertSet('selectedCityScope', CheckoutCityScope::SAINT_PETERSBURG)
            ->assertSee('Доставка курьером по Спб')
            ->assertDontSee('Доставка курьером по Мск')
            ->set('selectedRegionId', $tatarstan->id)
            ->set('customCity', 'Казань')
            ->assertSet('selectedCityScope', CheckoutCityScope::OTHER)
            ->assertDontSee('Доставка курьером по Мск')
            ->assertDontSee('Доставка курьером по Спб')
            ->assertSee('Доставка почтой РФ')
            ->assertSeeHtml('name="custom_city"')
            ->set('selectedDeliverySlug', 'russian-post')
            ->assertSet('selectedPaymentSlug', 'card-sbp')
            ->assertDontSeeHtml('value="cash"')
            ->set('selectedCountryId', $armenia->id)
            ->assertSet('selectedRegionId', null)
            ->assertSet('selectedCityId', null)
            ->assertSeeHtml('name="custom_city"')
            ->set('selectedCountryId', $russia->id)
            ->set('selectedRegionId', $leningrad->id)
            ->assertSet('selectedCityScope', CheckoutCityScope::OTHER);
    }

    public function test_checkout_region_list_excludes_federal_cities_by_fias_code(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->seed(GeoDictionarySeeder::class);

        $component = Livewire::test(CheckoutOptions::class);
        $regions = $component->instance()->regions();

        $this->assertFalse(
            $regions->contains(fn (Region $region) => $region->isFederalCity()),
            'Federal cities must not appear in checkout region options'
        );
        $this->assertFalse($regions->contains(fn (Region $region) => $region->region_code === '77'));
        $this->assertFalse($regions->contains(fn (Region $region) => $region->region_code === '78'));
        $this->assertFalse($regions->contains(fn (Region $region) => $region->region_code === '92'));
        $this->assertTrue($regions->contains(fn (Region $region) => $region->region_code === '16'));
        $this->assertTrue($regions->contains(fn (Region $region) => $region->region_code === '02'));
        $this->assertSame(86, $regions->count());
    }

    public function test_city_search_is_limited_to_selected_region(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->seed(GeoDictionarySeeder::class);

        $russia = Country::query()->where('slug', Country::SLUG_RUSSIA)->firstOrFail();
        $bashkortostan = Region::query()->where('country_id', $russia->id)->where('region_code', '02')->firstOrFail();
        $tatarstan = Region::query()->where('country_id', $russia->id)->where('region_code', '16')->firstOrFail();

        City::query()->updateOrCreate(
            ['region_id' => $bashkortostan->id, 'name' => 'Уфа', 'is_manual' => false],
            ['type_name' => 'г', 'is_active' => true, 'gar_level' => 5]
        );
        City::query()->updateOrCreate(
            ['region_id' => $tatarstan->id, 'name' => 'Казань', 'is_manual' => false],
            ['type_name' => 'г', 'is_active' => true, 'gar_level' => 5]
        );

        $component = Livewire::test(CheckoutOptions::class)
            ->set('selectedCountryId', $russia->id)
            ->set('selectedRegionId', $bashkortostan->id)
            ->set('customCity', 'Каз');

        $this->assertTrue(
            $component->instance()->cityOptions()->isEmpty(),
            'City options must stay empty for a foreign-region search term'
        );

        $component->set('customCity', 'Уф');

        $this->assertTrue(
            $component->instance()->cityOptions()->contains(
                fn (City $city) => $city->name === 'Уфа' && (int) $city->region_id === (int) $bashkortostan->id
            ),
            'Ufa from the selected region must appear in search results'
        );

        $ufa = City::query()
            ->where('region_id', $bashkortostan->id)
            ->where('name', 'Уфа')
            ->firstOrFail();

        $component
            ->call('selectCity', $ufa->id)
            ->assertSet('selectedCityId', $ufa->id)
            ->assertSet('customCity', 'Уфа')
            ->assertSet('citySuggestionsOpen', false)
            ->set('customCity', 'Мойпосёлок')
            ->assertSet('selectedCityId', null);
    }

    public function test_metro_section_depends_on_active_metro_field(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->seed(GeoDictionarySeeder::class);

        $component = Livewire::test(CheckoutOptions::class)
            ->set('customCity', 'Москва')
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
        $this->seed(GeoDictionarySeeder::class);

        Livewire::test(CheckoutOptions::class)
            ->set('customCity', 'Москва')
            ->set('selectedDeliverySlug', 'moscow-courier')
            ->set('fieldValues.email', 'ivan@example.com')
            ->set('fieldValues.address', 'ул. Тверская, 1')
            ->set('selectedDeliverySlug', 'russian-post')
            ->assertSet('fieldValues.address', null)
            ->assertSet('fieldValues.email', 'ivan@example.com')
            ->assertSet('fieldValues.postal_code', '');
    }
}
