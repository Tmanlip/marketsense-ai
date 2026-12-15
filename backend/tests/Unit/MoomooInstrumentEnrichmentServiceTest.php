<?php

namespace Tests\Unit;

use App\Models\Asset;
use App\Models\MarketInstrument;
use App\Models\Provider;
use App\Services\MarketData\Contracts\InstrumentRepository;
use App\Services\MarketData\Contracts\MarketInstrumentRepository;
use App\Services\MarketData\DTOs\ProviderInstrument;
use App\Services\MarketData\Providers\Moomoo\MoomooInstrumentEnrichmentService;
use App\Services\MarketData\Providers\Moomoo\MoomooMarketDataProvider;
use InvalidArgumentException;
use Mockery;
use Tests\TestCase;

class MoomooInstrumentEnrichmentServiceTest extends TestCase
{
    private function makeInstrument(
        int $id = 4,
        string $providerCode = 'moomoo',
        string $instrumentType = 'unknown',
        string $assetName = 'Apple Inc.',
        string $providerSymbol = 'US.AAPL',
    ): MarketInstrument {
        $instrument = new MarketInstrument();
        $instrument->id = $id;
        $instrument->provider_symbol = $providerSymbol;
        $instrument->instrument_type = $instrumentType;
        $instrument->setRelation('provider', new Provider([
            'code' => $providerCode,
            'name' => strtoupper($providerCode),
        ]));
        $instrument->setRelation('asset', new Asset([
            'name' => $assetName,
        ]));

        return $instrument;
    }

    private function makeCandidate(
        string $symbol = 'US.AAPL',
        string $type = 'stock',
        string $providerCode = 'moomoo',
        array $metadata = ['security_type' => 'STOCK', 'stock_id' => 205189],
    ): ProviderInstrument {
        return new ProviderInstrument(
            providerCode: $providerCode,
            providerSymbol: $symbol,
            name: 'Apple Inc.',
            market: 'US',
            instrumentType: $type,
            quoteCurrency: null,
            active: true,
            metadata: $metadata,
        );
    }

    public function test_it_enriches_only_the_explicitly_selected_unknown_moomoo_instrument(): void
    {
        $marketRepository = Mockery::mock(MarketInstrumentRepository::class);
        $marketRepository->shouldReceive('findWithProvider')
            ->once()
            ->with(4)
            ->andReturn($this->makeInstrument());

        $provider = Mockery::mock(MoomooMarketDataProvider::class);
        $provider->shouldReceive('listInstruments')
            ->once()
            ->with(['keyword' => 'Apple Inc.', 'page_size' => 100])
            ->andReturn([$this->makeCandidate()]);

        $repository = Mockery::mock(InstrumentRepository::class);
        $repository->shouldReceive('enrichMetadata')
            ->once()
            ->with(4, 'stock', ['security_type' => 'STOCK', 'stock_id' => 205189])
            ->andReturn(true);

        $service = new MoomooInstrumentEnrichmentService(
            $provider,
            $repository,
            $marketRepository,
        );

        $result = $service->enrich([4]);

        $this->assertSame(1, $result['requested_count']);
        $this->assertSame('enriched', $result['results'][0]['status']);
        $this->assertSame(1, $result['summary']['enriched']);
    }

    public function test_it_rejects_empty_or_invalid_id_selections(): void
    {
        $service = new MoomooInstrumentEnrichmentService(
            Mockery::mock(MoomooMarketDataProvider::class),
            Mockery::mock(InstrumentRepository::class),
            Mockery::mock(MarketInstrumentRepository::class),
        );

        try {
            $service->enrich([]);
            $this->fail('Expected an empty selection to be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('At least one', $exception->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        $service->enrich([4, '156']);
    }

    public function test_it_rejects_duplicate_ids(): void
    {
        $service = new MoomooInstrumentEnrichmentService(
            Mockery::mock(MoomooMarketDataProvider::class),
            Mockery::mock(InstrumentRepository::class),
            Mockery::mock(MarketInstrumentRepository::class),
        );

        $this->expectException(InvalidArgumentException::class);
        $service->enrich([4, 4]);
    }

    public function test_it_skips_non_moomoo_instruments_without_searching(): void
    {
        $marketRepository = Mockery::mock(MarketInstrumentRepository::class);
        $marketRepository->shouldReceive('findWithProvider')
            ->once()
            ->with(4)
            ->andReturn($this->makeInstrument(providerCode: 'luno'));

        $provider = Mockery::mock(MoomooMarketDataProvider::class);
        $provider->shouldNotReceive('listInstruments');

        $repository = Mockery::mock(InstrumentRepository::class);
        $repository->shouldNotReceive('enrichMetadata');

        $service = new MoomooInstrumentEnrichmentService(
            $provider,
            $repository,
            $marketRepository,
        );

        $result = $service->enrich([4]);

        $this->assertSame('skipped', $result['results'][0]['status']);
        $this->assertSame('not_moomoo', $result['results'][0]['reason']);
    }

    public function test_it_skips_instruments_that_are_already_classified(): void
    {
        $marketRepository = Mockery::mock(MarketInstrumentRepository::class);
        $marketRepository->shouldReceive('findWithProvider')
            ->once()
            ->with(4)
            ->andReturn($this->makeInstrument(instrumentType: 'stock'));

        $provider = Mockery::mock(MoomooMarketDataProvider::class);
        $provider->shouldNotReceive('listInstruments');

        $repository = Mockery::mock(InstrumentRepository::class);
        $repository->shouldNotReceive('enrichMetadata');

        $service = new MoomooInstrumentEnrichmentService(
            $provider,
            $repository,
            $marketRepository,
        );

        $result = $service->enrich([4]);

        $this->assertSame('skipped', $result['results'][0]['status']);
        $this->assertSame('already_classified', $result['results'][0]['reason']);
    }

    public function test_dry_run_reports_exact_supported_match_without_persisting(): void
    {
        $marketRepository = Mockery::mock(MarketInstrumentRepository::class);
        $marketRepository->shouldReceive('findWithProvider')
            ->once()
            ->with(4)
            ->andReturn($this->makeInstrument());

        $provider = Mockery::mock(MoomooMarketDataProvider::class);
        $provider->shouldReceive('listInstruments')
            ->once()
            ->with(['keyword' => 'Apple Inc.', 'page_size' => 100])
            ->andReturn([$this->makeCandidate()]);

        $repository = Mockery::mock(InstrumentRepository::class);
        $repository->shouldNotReceive('enrichMetadata');

        $service = new MoomooInstrumentEnrichmentService(
            $provider,
            $repository,
            $marketRepository,
        );

        $result = $service->enrich([4], true);

        $this->assertSame('would_enrich', $result['results'][0]['status']);
        $this->assertSame('stock', $result['results'][0]['instrument_type']);
        $this->assertSame('US.AAPL', $result['results'][0]['provider_symbol']);
        $this->assertSame(1, $result['summary']['would_enrich']);
        $this->assertSame(0, $result['summary']['enriched']);
    }

    public function test_it_reports_an_unmatched_provider_symbol(): void
    {
        $marketRepository = Mockery::mock(MarketInstrumentRepository::class);
        $marketRepository->shouldReceive('findWithProvider')
            ->once()
            ->andReturn($this->makeInstrument());

        $provider = Mockery::mock(MoomooMarketDataProvider::class);
        $provider->shouldReceive('listInstruments')
            ->once()
            ->andReturn([$this->makeCandidate(symbol: 'US.MSFT')]);

        $repository = Mockery::mock(InstrumentRepository::class);
        $repository->shouldNotReceive('enrichMetadata');

        $service = new MoomooInstrumentEnrichmentService(
            $provider,
            $repository,
            $marketRepository,
        );

        $result = $service->enrich([4]);

        $this->assertSame('unmatched', $result['results'][0]['status']);
    }

    public function test_it_reports_multiple_exact_matches_as_ambiguous(): void
    {
        $marketRepository = Mockery::mock(MarketInstrumentRepository::class);
        $marketRepository->shouldReceive('findWithProvider')
            ->once()
            ->andReturn($this->makeInstrument());

        $provider = Mockery::mock(MoomooMarketDataProvider::class);
        $provider->shouldReceive('listInstruments')
            ->once()
            ->andReturn([
                $this->makeCandidate(),
                $this->makeCandidate(),
            ]);

        $repository = Mockery::mock(InstrumentRepository::class);
        $repository->shouldNotReceive('enrichMetadata');

        $service = new MoomooInstrumentEnrichmentService(
            $provider,
            $repository,
            $marketRepository,
        );

        $result = $service->enrich([4]);

        $this->assertSame('ambiguous', $result['results'][0]['status']);
        $this->assertSame(2, $result['results'][0]['exact_match_count']);
    }

    public function test_it_reports_unsupported_security_types_without_persisting(): void
    {
        $marketRepository = Mockery::mock(MarketInstrumentRepository::class);
        $marketRepository->shouldReceive('findWithProvider')
            ->once()
            ->andReturn($this->makeInstrument());

        $provider = Mockery::mock(MoomooMarketDataProvider::class);
        $provider->shouldReceive('listInstruments')
            ->once()
            ->andReturn([
                $this->makeCandidate(
                    type: 'plate',
                    metadata: ['security_type' => 'PLATE'],
                ),
            ]);

        $repository = Mockery::mock(InstrumentRepository::class);
        $repository->shouldNotReceive('enrichMetadata');

        $service = new MoomooInstrumentEnrichmentService(
            $provider,
            $repository,
            $marketRepository,
        );

        $result = $service->enrich([4]);

        $this->assertSame('unsupported', $result['results'][0]['status']);
        $this->assertSame('PLATE', $result['results'][0]['security_type']);
    }

    public function test_it_reports_missing_records_and_persistence_conflicts(): void
    {
        $marketRepository = Mockery::mock(MarketInstrumentRepository::class);
        $marketRepository->shouldReceive('findWithProvider')
            ->once()
            ->with(4)
            ->andReturn(null);
        $marketRepository->shouldReceive('findWithProvider')
            ->once()
            ->with(156)
            ->andReturn($this->makeInstrument(id: 156));

        $provider = Mockery::mock(MoomooMarketDataProvider::class);
        $provider->shouldReceive('listInstruments')
            ->once()
            ->andReturn([$this->makeCandidate()]);

        $repository = Mockery::mock(InstrumentRepository::class);
        $repository->shouldReceive('enrichMetadata')
            ->once()
            ->with(156, 'stock', Mockery::type('array'))
            ->andReturn(false);

        $service = new MoomooInstrumentEnrichmentService(
            $provider,
            $repository,
            $marketRepository,
        );

        $result = $service->enrich([4, 156]);

        $this->assertSame('not_found', $result['results'][0]['status']);
        $this->assertSame('persistence_conflict', $result['results'][1]['status']);
        $this->assertSame(1, $result['summary']['not_found']);
        $this->assertSame(1, $result['summary']['persistence_conflict']);
    }
}
