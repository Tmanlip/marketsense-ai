<?php

namespace Tests\Unit;

use App\Services\MarketData\Contracts\InstrumentRepository;
use App\Services\MarketData\Contracts\MarketDataProvider;
use App\Services\MarketData\DTOs\ProviderInstrument;
use App\Services\MarketData\InstrumentDiscoveryService;
use Mockery;
use App\Services\MarketData\Contracts\MarketCatalogueProvider;
use Tests\TestCase;

class InstrumentDiscoveryServiceTest extends TestCase
{
    public function test_it_persists_discovered_instruments_once_without_duplicates(): void
    {
        $instrument = new ProviderInstrument(
            providerCode: 'luno',
            providerSymbol: 'XBTMYR',
            name: 'Bitcoin / Malaysian Ringgit',
            market: 'Luno',
            instrumentType: 'crypto_pair',
            quoteCurrency: 'MYR',
            active: true,
            metadata: ['base_currency' => 'XBT'],
        );

        $provider = Mockery::mock(MarketDataProvider::class);
        $provider->shouldReceive('code')->andReturn('luno');
        $provider->shouldReceive('listInstruments')
            ->once()
            ->andReturn([$instrument, $instrument]);

        $repository = Mockery::mock(InstrumentRepository::class);
        $repository->shouldReceive('persistMany')
            ->once()
            ->with([$instrument])
            ->andReturn([101]);

        $service = new InstrumentDiscoveryService($repository);
        $result = $service->discover($provider);

        $this->assertSame('luno', $result['provider_code']);
        $this->assertSame(1, $result['instrument_count']);
        $this->assertSame([101], $result['instrument_ids']);
    }

    public function test_it_rejects_an_invalid_discovery_item(): void
    {
        $provider = Mockery::mock(MarketDataProvider::class);

        $provider->shouldReceive('code')
                ->once()
                ->andReturn('luno');

        $provider->shouldReceive('listInstruments') 
            ->once()
            ->andReturn(['invalid']);

        $repository = Mockery::mock(InstrumentRepository::class);
        $repository->shouldNotReceive('persistMany');

        $service = new InstrumentDiscoveryService($repository);

        $this->expectException(\App\Services\MarketData\Exceptions\InvalidProviderResponseException::class);
        $service->discover($provider);
    }

    public function test_it_discovers_and_persists_market_catalogue_instruments(): void
    {
        $instrument = new ProviderInstrument(
            providerCode: 'moomoo',
            providerSymbol: 'HK.00700',
            name: 'Tencent',
            market: 'HK',
            instrumentType: 'unknown',
            quoteCurrency: null,
            active: true,
            metadata: ['discovery_source' => 'stock_screen'],
        );

        $provider = Mockery::mock(MarketCatalogueProvider::class);
        $provider->shouldReceive('code')
            ->once()
            ->andReturn('moomoo');

        $provider->shouldReceive('listMarketInstruments')
            ->once()
            ->with('HK', 300)
            ->andReturn([$instrument, $instrument]);

        $repository = Mockery::mock(InstrumentRepository::class);
        $repository->shouldReceive('persistMany')
            ->once()
            ->with([$instrument])
            ->andReturn([201]);

        $service = new InstrumentDiscoveryService($repository);

        $result = $service->discoverMarket($provider, 'HK');

        $this->assertSame('moomoo', $result['provider_code']);
        $this->assertSame(1, $result['instrument_count']);
        $this->assertSame([201], $result['instrument_ids']);
    }

    public function test_market_discovery_uses_the_requested_page_size(): void
    {
        $provider = Mockery::mock(MarketCatalogueProvider::class);
        $provider->shouldReceive('code')
            ->once()
            ->andReturn('moomoo');

        $provider->shouldReceive('listMarketInstruments')
            ->once()
            ->with('US', 100)
            ->andReturn([]);

        $repository = Mockery::mock(InstrumentRepository::class);
        $repository->shouldReceive('persistMany')
            ->once()
            ->with([])
            ->andReturn([]);

        $service = new InstrumentDiscoveryService($repository);

        $result = $service->discoverMarket($provider, 'US', 100);

        $this->assertSame('moomoo', $result['provider_code']);
        $this->assertSame(0, $result['instrument_count']);
        $this->assertSame([], $result['instrument_ids']);
    }

    public function test_market_discovery_rejects_invalid_instruments(): void
    {
        $provider = Mockery::mock(MarketCatalogueProvider::class);
        $provider->shouldReceive('code')
            ->once()
            ->andReturn('moomoo');

        $provider->shouldReceive('listMarketInstruments')
            ->once()
            ->with('MY', 300)
            ->andReturn(['invalid']);

        $repository = Mockery::mock(InstrumentRepository::class);
        $repository->shouldNotReceive('persistMany');

        $service = new InstrumentDiscoveryService($repository);

        $this->expectException(
            \App\Services\MarketData\Exceptions\InvalidProviderResponseException::class
        );

        $service->discoverMarket($provider, 'MY');
    }

}
