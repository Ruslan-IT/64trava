<?php

namespace Tests\Unit;

use App\Support\CheckoutCityScope;
use App\Support\CheckoutFieldKey;
use App\Support\CheckoutSubmission;
use PHPUnit\Framework\TestCase;

class CheckoutSubmissionTest extends TestCase
{
    public function test_resolve_city_uses_scope_labels_and_custom_city(): void
    {
        $this->assertSame(
            'Москва',
            CheckoutSubmission::resolveCity(CheckoutCityScope::MOSCOW, '', [])
        );

        $this->assertSame(
            'Санкт-Петербург',
            CheckoutSubmission::resolveCity(CheckoutCityScope::SAINT_PETERSBURG, '', [])
        );

        $this->assertSame(
            'Казань',
            CheckoutSubmission::resolveCity(CheckoutCityScope::OTHER, 'Казань', [
                CheckoutFieldKey::CITY => 'Ignored',
            ])
        );
    }

    public function test_resolve_address_combines_known_parts(): void
    {
        $address = CheckoutSubmission::resolveAddress([
            CheckoutFieldKey::METRO => 'Киевская',
            CheckoutFieldKey::ADDRESS => 'ул. Арбат, 1',
            CheckoutFieldKey::POSTAL_CODE => '119002',
        ]);

        $this->assertSame('м. Киевская, ул. Арбат, 1, индекс 119002', $address);
    }

    public function test_resolve_phone_prefers_phone_then_recipient_then_telegram(): void
    {
        $this->assertSame(
            '+7999',
            CheckoutSubmission::resolvePhone([
                CheckoutFieldKey::PHONE => '+7999',
                CheckoutFieldKey::TELEGRAM => '@tg',
            ])
        );

        $this->assertSame(
            '@tg',
            CheckoutSubmission::resolvePhone([
                CheckoutFieldKey::TELEGRAM => '@tg',
            ])
        );
    }
}
