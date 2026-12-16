<?php

namespace App\Support;

use App\Models\City;
use App\Models\Country;
use App\Models\Region;

class CheckoutGeo
{
    public static function resolveCityScope(?Country $country, ?Region $region, ?City $city, string $manualCity): string
    {
        if (! $country || ! $country->isRussia()) {
            return CheckoutCityScope::OTHER;
        }

        $haystack = mb_strtolower(trim(implode(' ', array_filter([
            $region?->name,
            $city?->name,
            $manualCity,
        ]))));

        if (
            str_contains($haystack, 'москва')
            || ($region && $region->region_code === '77')
            || ($city && $region && $region->region_code === '77')
        ) {
            // Москва как субъект / город, не вся Московская область.
            if ($region && $region->region_code === '50') {
                return CheckoutCityScope::OTHER;
            }

            return CheckoutCityScope::MOSCOW;
        }

        if (
            str_contains($haystack, 'санкт-петербург')
            || str_contains($haystack, 'петербург')
            || ($region && $region->region_code === '78')
        ) {
            if ($region && $region->region_code === '47') {
                return CheckoutCityScope::OTHER;
            }

            return CheckoutCityScope::SAINT_PETERSBURG;
        }

        return CheckoutCityScope::OTHER;
    }

    public static function displayCity(
        ?Country $country,
        ?Region $region,
        ?City $city,
        string $manualCity,
        string $cityScope,
    ): string {
        if ($city) {
            return $city->name;
        }

        $manual = trim($manualCity);
        if ($manual !== '') {
            return $manual;
        }

        if ($country && ! $country->isRussia()) {
            return $country->name;
        }

        return CheckoutCityScope::options()[$cityScope] ?? $manual;
    }
}
