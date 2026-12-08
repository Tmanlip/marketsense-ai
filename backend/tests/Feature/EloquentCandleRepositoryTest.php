<?php

namespace Tests\Feature;

use App\Models\MarketCandle;
use App\Services\MarketData\DTOs\NormalizedCandle;
use App\Services\MarketData\Persistence\EloquentCandleRepository;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EloquentCandleRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private int $instrumentId;

    protected function setUp(): void
    {
        parent::setUp();

        $now = now();

        $providerId = DB::table('providers')->insertGetId([
            'code' => 'test_provider',
            'name' => 'Test Provider',
            'enabled' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $assetId = DB::table('assets')->insertGetId([
            'symbol' => 'TEST',
            'name' => 'Test Asset',
            'asset_type' => 'stock',
            'base_currency' => 'USD',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->instrumentId = DB::table('market_instruments')->insertGetId([
            'asset_id' => $assetId,
            'provider_id' => $providerId,
            'provider_symbol' => 'TEST.US',
            'exchange' => 'NASDAQ',
            'instrument_type' => 'stock',
            'quote_currency' => 'USD',
            'active' => true,
            'metadata' => json_encode([]),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function makeCandle(
        bool $isComplete,
        string $close,
        int $timestamp = 1798761600,
    ): NormalizedCandle {
        return new NormalizedCandle(
            providerCode: 'test_provider',
            providerSymbol: 'TEST.US',
            timeframe: '1D',
            timestamp: new DateTimeImmutable('@' . $timestamp),
            open: '100.00',
            high: '110.00',
            low: '90.00',
            close: $close,
            volume: '1000',
            isComplete: $isComplete,
            sourcePayload: ['test' => true],
        );
    }

    public function test_it_inserts_a_new_candle(): void
    {
        $repository = app(EloquentCandleRepository::class);

        $result = $repository->persist(
            $this->instrumentId,
            $this->makeCandle(false, '105.00')
        );

        $this->assertSame('inserted', $result);
        $this->assertDatabaseCount('market_candles', 1);

        $candle = MarketCandle::query()->firstOrFail();

        $this->assertFalse($candle->is_complete);
        $this->assertSame(['test' => true], $candle->source_payload);
    }

    public function test_it_updates_an_existing_incomplete_candle(): void
    {
        $repository = app(EloquentCandleRepository::class);

        $repository->persist(
            $this->instrumentId,
            $this->makeCandle(false, '101.00')
        );

        $result = $repository->persist(
            $this->instrumentId,
            $this->makeCandle(false, '102.00')
        );

        $this->assertSame('updated', $result);
        $this->assertDatabaseCount('market_candles', 1);

        $candle = MarketCandle::query()->firstOrFail();

        $this->assertSame('102.0000000000', $candle->close);
        $this->assertFalse($candle->is_complete);
    }

    public function test_it_allows_a_complete_candle_to_replace_an_incomplete_one(): void
    {
        $repository = app(EloquentCandleRepository::class);

        $repository->persist(
            $this->instrumentId,
            $this->makeCandle(false, '101.00')
        );

        $result = $repository->persist(
            $this->instrumentId,
            $this->makeCandle(true, '105.00')
        );

        $this->assertSame('updated', $result);

        $candle = MarketCandle::query()->firstOrFail();

        $this->assertTrue($candle->is_complete);
        $this->assertSame('105.0000000000', $candle->close);
    }

    public function test_it_does_not_allow_an_incomplete_candle_to_replace_a_complete_one(): void
    {
        $repository = app(EloquentCandleRepository::class);

        $repository->persist(
            $this->instrumentId,
            $this->makeCandle(true, '105.00')
        );

        $result = $repository->persist(
            $this->instrumentId,
            $this->makeCandle(false, '101.00')
        );

        $this->assertSame('skipped', $result);

        $candle = MarketCandle::query()->firstOrFail();

        $this->assertTrue($candle->is_complete);
        $this->assertSame('105.0000000000', $candle->close);
    }

    public function test_it_updates_an_existing_complete_candle_with_new_complete_data(): void
    {
        $repository = app(EloquentCandleRepository::class);

        $repository->persist(
            $this->instrumentId,
            $this->makeCandle(true, '105.00')
        );

        $result = $repository->persist(
            $this->instrumentId,
            $this->makeCandle(true, '108.00')
        );

        $this->assertSame('updated', $result);

        $candle = MarketCandle::query()->firstOrFail();

        $this->assertTrue($candle->is_complete);
        $this->assertSame('108.0000000000', $candle->close);
    }

    public function test_it_inserts_distinct_candles_for_distinct_timestamps(): void
    {
        $repository = app(EloquentCandleRepository::class);

        $first = $repository->persist(
            $this->instrumentId,
            $this->makeCandle(true, '105.00', 1798761600)
        );

        $second = $repository->persist(
            $this->instrumentId,
            $this->makeCandle(true, '108.00', 1798848000)
        );

        $this->assertSame('inserted', $first);
        $this->assertSame('inserted', $second);
        $this->assertDatabaseCount('market_candles', 2);
    }
}
