<?php

namespace Tests\Unit;

use App\Services\MarketData\DTOs\ProviderInstrument;
use App\Services\MarketData\Exceptions\InvalidProviderResponseException;
use PHPUnit\Framework\TestCase;

class ProviderInstrumentTest extends TestCase
{
    public function test_it_creates_a_typed_provider_instrument(): void
    {
        $instrument = new ProviderInstrument(
            providerCode: 'luno',
            providerSymbol: 'XBTMYR',
            name: 'Bitcoin / Malaysian Ringgit',
            market: null,
            instrumentType: 'crypto_pair',
            quoteCurrency: 'MYR',
            active: true,
            metadata: ['trading_status' => 'ACTIVE'],
        );

        $this->assertSame('luno', $instrument->providerCode);
        $this->assertSame('XBTMYR', $instrument->providerSymbol);
        $this->assertSame('ACTIVE', $instrument->metadata['trading_status']);
    }

    public function test_it_rejects_an_empty_provider_symbol(): void
    {
        $this->expectException(InvalidProviderResponseException::class);

        new ProviderInstrument(
            providerCode: 'luno',
            providerSymbol: '',
            name: 'Bitcoin',
            market: null,
            instrumentType: 'crypto_pair',
            quoteCurrency: 'MYR',
            active: true,
        );
    }
}
