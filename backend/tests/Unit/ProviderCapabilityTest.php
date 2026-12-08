<?php

namespace Tests\Unit;

use App\Services\MarketData\DTOs\ProviderCapability;
use App\Services\MarketData\Exceptions\InvalidProviderResponseException;
use PHPUnit\Framework\TestCase;

class ProviderCapabilityTest extends TestCase
{
    public function test_it_accepts_documented_statuses(): void
    {
        $capability = new ProviderCapability(
            providerCode: 'moomoo',
            capability: 'Historical candles',
            status: 'Documented',
        );

        $this->assertSame('Documented', $capability->status);
    }

    public function test_it_rejects_unknown_statuses(): void
    {
        $this->expectException(InvalidProviderResponseException::class);

        new ProviderCapability(
            providerCode: 'moomoo',
            capability: 'Historical candles',
            status: 'Available',
        );
    }
}
