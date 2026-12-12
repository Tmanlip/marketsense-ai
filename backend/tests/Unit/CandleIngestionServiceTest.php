<?php

namespace Tests\Unit;

use App\Models\CandleIngestionRun;
use App\Models\MarketInstrument;
use App\Models\Provider;
use App\Services\MarketData\CandleIngestionService;
use App\Services\MarketData\Contracts\CandleIngestionRunRepository;
use App\Services\MarketData\Contracts\CandleBatchProvider;
use App\Services\MarketData\DTOs\CandleBatch;
use App\Services\MarketData\Contracts\CandleRepository;
use App\Services\MarketData\Contracts\MarketDataProvider;
use App\Services\MarketData\Contracts\MarketInstrumentRepository;
use App\Services\MarketData\DTOs\NormalizedCandle;
use App\Services\MarketData\ProviderRegistry;
use DateTimeImmutable;
use Mockery;
use Tests\TestCase;
use App\Services\MarketData\Exceptions\ProviderAuthenticationException;
use App\Services\MarketData\Exceptions\ProviderRateLimitException;
use App\Services\MarketData\Exceptions\ProviderUnavailableException;

class CandleIngestionServiceTest extends TestCase
{
    public function test_it_rejects_an_unknown_instrument_without_requesting_provider(): void
    {
        $providerRegistry = Mockery::mock(ProviderRegistry::class);
        $providerRegistry->shouldNotReceive('resolve');

        $repository = Mockery::mock(CandleRepository::class);

        $instrumentRepository = Mockery::mock(MarketInstrumentRepository::class);
        $instrumentRepository->shouldReceive('findWithProvider')
            ->once()
            ->with(999999)
            ->andReturnNull();

        $ingestionRunRepository = Mockery::mock(
            CandleIngestionRunRepository::class
        );
        $ingestionRunRepository->shouldNotReceive('start');

        $service = new CandleIngestionService(
            $providerRegistry,
            $repository,
            $instrumentRepository,
            $ingestionRunRepository,
        );

        $this->expectException(
            \App\Services\MarketData\Exceptions\InvalidProviderResponseException::class
        );

        $service->sync(999999, '1h');
    }

    public function test_it_counts_inserted_candles_and_completes_ingestion_run(): void
    {
        $candle = new NormalizedCandle(
            providerCode: 'luno',
            providerSymbol: 'XBTMYR',
            timeframe: '1h',
            timestamp: new DateTimeImmutable('2026-11-30T00:00:00Z'),
            open: '250000',
            high: '251000',
            low: '249000',
            close: '250500',
            volume: '1',
            isComplete: true,
        );

        $provider = Mockery::mock(MarketDataProvider::class);
        $provider->shouldReceive('getCandles')
            ->once()
            ->andReturn([$candle]);

        $providerRegistry = Mockery::mock(ProviderRegistry::class);
        $providerRegistry->shouldReceive('resolve')
            ->once()
            ->with('luno')
            ->andReturn($provider);

        $repository = Mockery::mock(CandleRepository::class);
        $repository->shouldReceive('persist')
            ->once()
            ->with(101, $candle)
            ->andReturn('inserted');

        $instrument = new MarketInstrument([
            'provider_symbol' => 'XBTMYR',
            'active' => true,
        ]);
        $instrument->setAttribute('id', 101);
        $instrument->setRelation('provider', new Provider([
            'code' => 'luno',
        ]));

        $instrumentRepository = Mockery::mock(MarketInstrumentRepository::class);
        $instrumentRepository->shouldReceive('findWithProvider')
            ->once()
            ->with(101)
            ->andReturn($instrument);

        $run = new CandleIngestionRun();
        $run->setAttribute('id', 1);

        $ingestionRunRepository = Mockery::mock(
            CandleIngestionRunRepository::class
        );

        $ingestionRunRepository->shouldReceive('start')
            ->once()
            ->with(
                101,
                '1h',
                Mockery::type(DateTimeImmutable::class),
                null,
            )
            ->andReturn($run);

        $ingestionRunRepository->shouldReceive('recordReceived')
            ->once()
            ->with($run, 1);

        $ingestionRunRepository->shouldReceive('recordProcessed')
            ->once()
            ->with($run, 'inserted');

        $ingestionRunRepository->shouldReceive('complete')
            ->once()
            ->with($run);

        $ingestionRunRepository->shouldNotReceive('fail');

        $service = new CandleIngestionService(
            $providerRegistry,
            $repository,
            $instrumentRepository,
            $ingestionRunRepository,
        );

        $result = $service->sync(
            101,
            '1h',
            new DateTimeImmutable('2026-11-30T00:00:00Z'),
        );

        $this->assertSame(1, $result['inserted_count']);
        $this->assertSame(1, $result['received_count']);
        $this->assertSame(1, $result['processed_count']);
        $this->assertSame(1, $result['ingestion_run_id']);
        $this->assertSame('succeeded', $result['status']);
    }

    public function test_it_rejects_a_provider_identity_mismatch_and_records_failure(): void
    {
        $provider = Mockery::mock(MarketDataProvider::class);
        $provider->shouldReceive('getCandles')
            ->once()
            ->andReturn([
                new NormalizedCandle(
                    providerCode: 'luno',
                    providerSymbol: 'WRONGPAIR',
                    timeframe: '1h',
                    timestamp: new DateTimeImmutable('2026-11-30T00:00:00Z'),
                    open: '250000',
                    high: '251000',
                    low: '249000',
                    close: '250500',
                    volume: '1',
                    isComplete: true,
                ),
            ]);

        $providerRegistry = Mockery::mock(ProviderRegistry::class);
        $providerRegistry->shouldReceive('resolve')
            ->once()
            ->with('luno')
            ->andReturn($provider);

        $repository = Mockery::mock(CandleRepository::class);
        $repository->shouldNotReceive('persist');

        $instrument = new MarketInstrument([
            'provider_symbol' => 'XBTMYR',
            'active' => true,
        ]);
        $instrument->setAttribute('id', 101);
        $instrument->setRelation('provider', new Provider([
            'code' => 'luno',
        ]));

        $instrumentRepository = Mockery::mock(MarketInstrumentRepository::class);
        $instrumentRepository->shouldReceive('findWithProvider')
            ->once()
            ->with(101)
            ->andReturn($instrument);

        $run = new CandleIngestionRun();
        $run->setAttribute('id', 1);

        $ingestionRunRepository = Mockery::mock(
            CandleIngestionRunRepository::class
        );

        $ingestionRunRepository->shouldReceive('start')
            ->once()
            ->with(101, '1h', null, null)
            ->andReturn($run);

        $ingestionRunRepository->shouldReceive('recordReceived')
            ->once()
            ->with($run, 1);

        $ingestionRunRepository->shouldReceive('fail')
            ->once()
            ->with($run, 'invalid_provider_response');

        $ingestionRunRepository->shouldNotReceive('recordProcessed');
        $ingestionRunRepository->shouldNotReceive('complete');

        $service = new CandleIngestionService(
            $providerRegistry,
            $repository,
            $instrumentRepository,
            $ingestionRunRepository,
        );

        $this->expectException(
            \App\Services\MarketData\Exceptions\InvalidProviderResponseException::class
        );

        $service->sync(101, '1h');
    }

    public function test_it_records_partial_ingestion_when_persistence_fails_after_a_successful_candle(): void
    {
        $firstCandle = new NormalizedCandle(
            providerCode: 'luno',
            providerSymbol: 'XBTMYR',
            timeframe: '1h',
            timestamp: new DateTimeImmutable('2026-11-30T00:00:00Z'),
            open: '250000',
            high: '251000',
            low: '249000',
            close: '250500',
            volume: '1',
            isComplete: true,
        );

        $secondCandle = new NormalizedCandle(
            providerCode: 'luno',
            providerSymbol: 'XBTMYR',
            timeframe: '1h',
            timestamp: new DateTimeImmutable('2026-11-30T01:00:00Z'),
            open: '250500',
            high: '252000',
            low: '250000',
            close: '251500',
            volume: '2',
            isComplete: true,
        );

        $provider = Mockery::mock(MarketDataProvider::class);
        $provider->shouldReceive('getCandles')
            ->once()
            ->andReturn([$firstCandle, $secondCandle]);

        $providerRegistry = Mockery::mock(ProviderRegistry::class);
        $providerRegistry->shouldReceive('resolve')
            ->once()
            ->with('luno')
            ->andReturn($provider);

        $repository = Mockery::mock(CandleRepository::class);
        $repository->shouldReceive('persist')
            ->once()
            ->with(101, $firstCandle)
            ->andReturn('inserted');

        $repository->shouldReceive('persist')
            ->once()
            ->with(101, $secondCandle)
            ->andThrow(new ProviderUnavailableException('Simulated persistence failure.'));

        $instrument = new MarketInstrument([
            'provider_symbol' => 'XBTMYR',
            'active' => true,
        ]);
        $instrument->setAttribute('id', 101);
        $instrument->setRelation('provider', new Provider([
            'code' => 'luno',
        ]));

        $instrumentRepository = Mockery::mock(MarketInstrumentRepository::class);
        $instrumentRepository->shouldReceive('findWithProvider')
            ->once()
            ->with(101)
            ->andReturn($instrument);

        $run = new CandleIngestionRun();
        $run->setAttribute('id', 1);
        $run->setAttribute('processed_count', 0);
        $run->setAttribute('inserted_count', 0);

        $ingestionRunRepository = Mockery::mock(CandleIngestionRunRepository::class);

        $ingestionRunRepository->shouldReceive('start')
            ->once()
            ->andReturn($run);

        $ingestionRunRepository->shouldReceive('recordReceived')
            ->once()
            ->with($run, 2);

        $ingestionRunRepository->shouldReceive('recordProcessed')
            ->once()
            ->with($run, 'inserted')
            ->andReturnUsing(function ($actualRun, $result): void {
                $actualRun->processed_count++;
                $actualRun->{$result . '_count'}++;
            });

        $ingestionRunRepository->shouldReceive('fail')
            ->once()
            ->with(
                Mockery::on(fn ($actualRun) =>
                    $actualRun === $run && $actualRun->processed_count === 1
                ),
                'provider_unavailable',
            );

        $ingestionRunRepository->shouldNotReceive('complete');

        $service = new CandleIngestionService(
            $providerRegistry,
            $repository,
            $instrumentRepository,
            $ingestionRunRepository,
        );

        $this->expectException(ProviderUnavailableException::class);

        $service->sync(101, '1h');
    }

    public function test_it_records_provider_authentication_failure(): void
    {
        $provider = Mockery::mock(MarketDataProvider::class);
        $provider->shouldReceive('getCandles')
            ->once()
            ->andThrow(new ProviderAuthenticationException('Simulated authentication failure.'));

        $providerRegistry = Mockery::mock(ProviderRegistry::class);
        $providerRegistry->shouldReceive('resolve')
            ->once()
            ->with('luno')
            ->andReturn($provider);

        $instrument = new MarketInstrument([
            'provider_symbol' => 'XBTMYR',
            'active' => true,
        ]);
        $instrument->setAttribute('id', 101);
        $instrument->setRelation('provider', new Provider([
            'code' => 'luno',
        ]));

        $instrumentRepository = Mockery::mock(MarketInstrumentRepository::class);
        $instrumentRepository->shouldReceive('findWithProvider')
            ->once()
            ->with(101)
            ->andReturn($instrument);

        $run = new CandleIngestionRun();
        $run->setAttribute('id', 2);
        $run->setAttribute('processed_count', 0);

        $ingestionRunRepository = Mockery::mock(CandleIngestionRunRepository::class);
        $ingestionRunRepository->shouldReceive('start')
            ->once()
            ->andReturn($run);

        $ingestionRunRepository->shouldReceive('fail')
            ->once()
            ->with($run, 'provider_authentication_failed');

        $ingestionRunRepository->shouldNotReceive('recordReceived');
        $ingestionRunRepository->shouldNotReceive('recordProcessed');
        $ingestionRunRepository->shouldNotReceive('complete');

        $service = new CandleIngestionService(
            $providerRegistry,
            Mockery::mock(CandleRepository::class),
            $instrumentRepository,
            $ingestionRunRepository,
        );

        $this->expectException(ProviderAuthenticationException::class);

        $service->sync(101, '1h');
    }

    public function test_it_records_provider_rate_limit_failure(): void
    {
        $provider = Mockery::mock(MarketDataProvider::class);
        $provider->shouldReceive('getCandles')
            ->once()
            ->andThrow(new ProviderRateLimitException('Simulated rate limit.'));

        $providerRegistry = Mockery::mock(ProviderRegistry::class);
        $providerRegistry->shouldReceive('resolve')
            ->once()
            ->with('luno')
            ->andReturn($provider);

        $instrument = new MarketInstrument([
            'provider_symbol' => 'XBTMYR',
            'active' => true,
        ]);
        $instrument->setAttribute('id', 101);
        $instrument->setRelation('provider', new Provider([
            'code' => 'luno',
        ]));

        $instrumentRepository = Mockery::mock(MarketInstrumentRepository::class);
        $instrumentRepository->shouldReceive('findWithProvider')
            ->once()
            ->with(101)
            ->andReturn($instrument);

        $run = new CandleIngestionRun();
        $run->setAttribute('id', 3);
        $run->setAttribute('processed_count', 0);

        $ingestionRunRepository = Mockery::mock(CandleIngestionRunRepository::class);
        $ingestionRunRepository->shouldReceive('start')
            ->once()
            ->andReturn($run);

        $ingestionRunRepository->shouldReceive('fail')
            ->once()
            ->with($run, 'provider_rate_limited');

        $ingestionRunRepository->shouldNotReceive('recordReceived');
        $ingestionRunRepository->shouldNotReceive('recordProcessed');
        $ingestionRunRepository->shouldNotReceive('complete');

        $service = new CandleIngestionService(
            $providerRegistry,
            Mockery::mock(CandleRepository::class),
            $instrumentRepository,
            $ingestionRunRepository,
        );

        $this->expectException(ProviderRateLimitException::class);

        $service->sync(101, '1h');
    }

    public function test_it_completes_successfully_when_provider_returns_no_candles(): void
    {
        $provider = Mockery::mock(MarketDataProvider::class);
        $provider->shouldReceive('getCandles')
            ->once()
            ->andReturn([]);

        $providerRegistry = Mockery::mock(ProviderRegistry::class);
        $providerRegistry->shouldReceive('resolve')
            ->once()
            ->with('luno')
            ->andReturn($provider);

        $instrument = new MarketInstrument([
            'provider_symbol' => 'XBTMYR',
            'active' => true,
        ]);
        $instrument->setAttribute('id', 101);
        $instrument->setRelation('provider', new Provider([
            'code' => 'luno',
        ]));

        $instrumentRepository = Mockery::mock(MarketInstrumentRepository::class);
        $instrumentRepository->shouldReceive('findWithProvider')
            ->once()
            ->with(101)
            ->andReturn($instrument);

        $run = new CandleIngestionRun();
        $run->setAttribute('id', 4);
        $run->setAttribute('processed_count', 0);

        $ingestionRunRepository = Mockery::mock(CandleIngestionRunRepository::class);
        $ingestionRunRepository->shouldReceive('start')
            ->once()
            ->andReturn($run);

        $ingestionRunRepository->shouldReceive('recordReceived')
            ->once()
            ->with($run, 0);

        $ingestionRunRepository->shouldReceive('complete')
            ->once()
            ->with($run);

        $ingestionRunRepository->shouldNotReceive('recordProcessed');
        $ingestionRunRepository->shouldNotReceive('fail');

        $service = new CandleIngestionService(
            $providerRegistry,
            Mockery::mock(CandleRepository::class),
            $instrumentRepository,
            $ingestionRunRepository,
        );

        $result = $service->sync(101, '1h');

        $this->assertSame(0, $result['received_count']);
        $this->assertSame(0, $result['processed_count']);
        $this->assertSame(0, $result['inserted_count']);
        $this->assertSame(4, $result['ingestion_run_id']);
        $this->assertSame('succeeded', $result['status']);
    }

    public function test_it_records_rejected_candles_and_completes_as_partial(): void
    {
        $firstCandle = new NormalizedCandle(
            providerCode: 'moomoo',
            providerSymbol: 'US.AAPL',
            timeframe: '1h',
            timestamp: new DateTimeImmutable('2026-11-30T00:00:00Z'),
            open: '250',
            high: '255',
            low: '248',
            close: '253',
            volume: '100',
            isComplete: true,
        );

        $secondCandle = new NormalizedCandle(
            providerCode: 'moomoo',
            providerSymbol: 'US.AAPL',
            timeframe: '1h',
            timestamp: new DateTimeImmutable('2026-11-30T01:00:00Z'),
            open: '253',
            high: '258',
            low: '251',
            close: '256',
            volume: '120',
            isComplete: true,
        );

        $provider = Mockery::mock(
            MarketDataProvider::class . ', ' . CandleBatchProvider::class
        );

        $provider->shouldReceive('getCandleBatch')
            ->once()
            ->with('US.AAPL', '1h', null, null)
            ->andReturn(new CandleBatch(
                candles: [$firstCandle, $secondCandle],
                receivedCount: 3,
                rejectedCount: 1,
            ));

        $provider->shouldNotReceive('getCandles');

        $providerRegistry = Mockery::mock(ProviderRegistry::class);
        $providerRegistry->shouldReceive('resolve')
            ->once()
            ->with('moomoo')
            ->andReturn($provider);

        $repository = Mockery::mock(CandleRepository::class);

        $repository->shouldReceive('persist')
            ->once()
            ->with(101, $firstCandle)
            ->andReturn('inserted');

        $repository->shouldReceive('persist')
            ->once()
            ->with(101, $secondCandle)
            ->andReturn('inserted');

        $instrument = new MarketInstrument([
            'provider_symbol' => 'US.AAPL',
            'active' => true,
        ]);

        $instrument->setAttribute('id', 101);
        $instrument->setRelation('provider', new Provider([
            'code' => 'moomoo',
        ]));

        $instrumentRepository = Mockery::mock(
            MarketInstrumentRepository::class
        );

        $instrumentRepository->shouldReceive('findWithProvider')
            ->once()
            ->with(101)
            ->andReturn($instrument);

        $run = new CandleIngestionRun();
        $run->setAttribute('id', 5);

        $ingestionRunRepository = Mockery::mock(
            CandleIngestionRunRepository::class
        );

        $ingestionRunRepository->shouldReceive('start')
            ->once()
            ->with(101, '1h', null, null)
            ->andReturn($run);

        $ingestionRunRepository->shouldReceive('recordReceived')
            ->once()
            ->with($run, 3);

        $ingestionRunRepository->shouldReceive('recordRejected')
            ->once()
            ->with($run, 1);

        $ingestionRunRepository->shouldReceive('recordProcessed')
            ->twice()
            ->with($run, 'inserted');

        $ingestionRunRepository->shouldReceive('complete')
            ->once()
            ->with($run);

        $ingestionRunRepository->shouldNotReceive('fail');

        $service = new CandleIngestionService(
            $providerRegistry,
            $repository,
            $instrumentRepository,
            $ingestionRunRepository,
        );

        $result = $service->sync(101, '1h');

        $this->assertSame(3, $result['received_count']);
        $this->assertSame(1, $result['rejected_count']);
        $this->assertSame(2, $result['inserted_count']);
        $this->assertSame(2, $result['processed_count']);
        $this->assertSame(5, $result['ingestion_run_id']);
        $this->assertSame('partial', $result['status']);
    }

}
