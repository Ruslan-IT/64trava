<?php

namespace Tests\Unit;

use App\Models\City;
use App\Models\Country;
use App\Models\Region;
use App\Support\CheckoutCityScope;
use App\Support\CheckoutGeo;
use PHPUnit\Framework\TestCase;

class CheckoutGeoTest extends TestCase
{
    public function test_resolve_city_scope_for_russia_and_foreign(): void
    {
        $russia = new Country(['slug' => Country::SLUG_RUSSIA, 'name' => 'Россия']);
        $armenia = new Country(['slug' => 'armenia', 'name' => 'Армения']);

        $moscow = new Region(['name' => 'г. Москва', 'region_code' => '77']);
        $mo = new Region(['name' => 'Московская область', 'region_code' => '50']);
        $spb = new Region(['name' => 'г. Санкт-Петербург', 'region_code' => '78']);

        $this->assertSame(CheckoutCityScope::OTHER, CheckoutGeo::resolveCityScope($armenia, null, null, 'Ереван'));
        $this->assertSame(CheckoutCityScope::MOSCOW, CheckoutGeo::resolveCityScope($russia, $moscow, null, ''));
        $this->assertSame(CheckoutCityScope::OTHER, CheckoutGeo::resolveCityScope($russia, $mo, null, 'Химки'));
        $this->assertSame(CheckoutCityScope::SAINT_PETERSBURG, CheckoutGeo::resolveCityScope($russia, $spb, null, ''));
        $this->assertSame(
            CheckoutCityScope::MOSCOW,
            CheckoutGeo::resolveCityScope($russia, $moscow, new City(['name' => 'Москва']), '')
        );
    }

    public function test_display_city_prefers_directory_then_manual(): void
    {
        $russia = new Country(['slug' => Country::SLUG_RUSSIA, 'name' => 'Россия']);
        $city = new City(['name' => 'Казань']);

        $this->assertSame(
            'Казань',
            CheckoutGeo::displayCity($russia, null, $city, 'Игнор', CheckoutCityScope::OTHER)
        );
        $this->assertSame(
            'Набережные Челны',
            CheckoutGeo::displayCity($russia, null, null, 'Набережные Челны', CheckoutCityScope::OTHER)
        );
    }
}
