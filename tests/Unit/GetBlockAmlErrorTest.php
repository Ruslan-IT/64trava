<?php

namespace Tests\Unit;

use App\Support\GetBlockAmlError;
use PHPUnit\Framework\TestCase;

class GetBlockAmlErrorTest extends TestCase
{
    public function test_http_401_is_invalid_credentials_not_whitelist(): void
    {
        $this->assertSame(
            GetBlockAmlError::INVALID_API_KEY,
            GetBlockAmlError::classify(401, null, 'Your request was made with invalid credentials.')
        );
    }

    public function test_http_403_without_whitelist_text_is_access_denied(): void
    {
        $this->assertSame(
            GetBlockAmlError::ACCESS_DENIED,
            GetBlockAmlError::classify(403, null, 'Forbidden')
        );
        $this->assertSame(
            GetBlockAmlError::ACCESS_DENIED,
            GetBlockAmlError::classify(403, null, null)
        );
    }

    public function test_explicit_whitelist_error_is_ip_not_allowed(): void
    {
        $this->assertSame(
            GetBlockAmlError::IP_NOT_ALLOWED,
            GetBlockAmlError::classify(403, null, 'IP address is not in whitelist')
        );
    }

    public function test_insufficient_checks_stays_separate(): void
    {
        $this->assertSame(
            GetBlockAmlError::INSUFFICIENT_BALANCE,
            GetBlockAmlError::classify(200, -40008, 'Insufficient checks left')
        );
    }

    public function test_unknown_error_uses_neutral_manager_message(): void
    {
        $this->assertSame(GetBlockAmlError::UNKNOWN, GetBlockAmlError::classify(500, null, 'provider exploded'));
        $this->assertSame(
            GetBlockAmlError::NEUTRAL_CONNECTION_MESSAGE,
            GetBlockAmlError::managerMessage(GetBlockAmlError::UNKNOWN, 'provider exploded')
        );
        $this->assertSame(
            GetBlockAmlError::NEUTRAL_CONNECTION_MESSAGE,
            GetBlockAmlError::managerMessage(GetBlockAmlError::ACCESS_DENIED, 'Forbidden')
        );
        $this->assertStringNotContainsString(
            'whitelist',
            mb_strtolower(GetBlockAmlError::managerMessage(GetBlockAmlError::ACCESS_DENIED, 'Forbidden'))
        );
    }
}
