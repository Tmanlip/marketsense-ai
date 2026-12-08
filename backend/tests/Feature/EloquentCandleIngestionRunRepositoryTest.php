<?php

namespace Tests\Feature;

use App\Models\CandleIngestionRun;
use App\Services\MarketData\Persistence\EloquentCandleIngestionRunRepository;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class EloquentCandleIngestionRunRepositoryTest extends TestCase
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

    public function test_it_creates_a_running_ingestion_record(): void
    {
        $repository = app(EloquentCandleIngestionRunRepository::class);

        $from = new DateTimeImmutable('2026-11-01T00:00:00Z');
        $to = new DateTimeImmutable('2026-11-30T00:00:00Z');

        $run = $repository->start(
            $this->instrumentId,
            '1h',
            $from,
            $to,
        );

        $this->assertInstanceOf(CandleIngestionRun::class, $run);
        $this->assertSame('running', $run->status);
        $this->assertSame($this->instrumentId, $run->instrument_id);
        $this->assertSame('1h', $run->timeframe);
        $this->assertNotNull($run->started_at);
        $this->assertNull($run->completed_at);

        $this->assertDatabaseHas('candle_ingestion_runs', [
            'id' => $run->id,
            'instrument_id' => $this->instrumentId,
            'timeframe' => '1h',
            'status' => 'running',
        ]);
    }

    public function test_it_records_received_candle_count(): void
    {
        $repository = app(EloquentCandleIngestionRunRepository::class);

        $run = $repository->start($this->instrumentId, '1h');

        $repository->recordReceived($run, 25);

        $this->assertDatabaseHas('candle_ingestion_runs', [
            'id' => $run->id,
            'received_count' => 25,
            'processed_count' => 0,
        ]);
    }

    public function test_it_records_inserted_updated_and_skipped_candles(): void
    {
        $repository = app(EloquentCandleIngestionRunRepository::class);

        $run = $repository->start($this->instrumentId, '1h');

        $repository->recordReceived($run, 3);

        $repository->recordProcessed($run, 'inserted');
        $repository->recordProcessed($run, 'updated');
        $repository->recordProcessed($run, 'skipped');

        $run->refresh();

        $this->assertSame(3, $run->processed_count);
        $this->assertSame(1, $run->inserted_count);
        $this->assertSame(1, $run->updated_count);
        $this->assertSame(1, $run->skipped_count);

        $this->assertDatabaseHas('candle_ingestion_runs', [
            'id' => $run->id,
            'processed_count' => 3,
            'inserted_count' => 1,
            'updated_count' => 1,
            'skipped_count' => 1,
        ]);
    }

    public function test_it_rejects_an_invalid_persistence_result(): void
    {
        $repository = app(EloquentCandleIngestionRunRepository::class);

        $run = $repository->start($this->instrumentId, '1h');

        try {
            $repository->recordProcessed($run, 'invalid');
            $this->fail('Expected an InvalidArgumentException.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame(
                'Invalid candle persistence result.',
                $exception->getMessage(),
            );
        }

        $run->refresh();

        $this->assertSame(0, $run->processed_count);
    }

    public function test_it_marks_a_run_as_succeeded(): void
    {
        $repository = app(EloquentCandleIngestionRunRepository::class);

        $run = $repository->start($this->instrumentId, '1h');

        $repository->recordReceived($run, 10);
        $repository->complete($run);

        $run->refresh();

        $this->assertSame('succeeded', $run->status);
        $this->assertNotNull($run->completed_at);
        $this->assertNull($run->error_code);
    }

    public function test_it_marks_a_run_as_failed_when_no_candles_were_processed(): void
    {
        $repository = app(EloquentCandleIngestionRunRepository::class);

        $run = $repository->start($this->instrumentId, '1h');

        $repository->fail($run, 'provider_unavailable');

        $run->refresh();

        $this->assertSame('failed', $run->status);
        $this->assertSame('provider_unavailable', $run->error_code);
        $this->assertSame(0, $run->processed_count);
        $this->assertNotNull($run->completed_at);
    }

    public function test_it_marks_a_run_as_partial_when_some_candles_were_processed(): void
    {
        $repository = app(EloquentCandleIngestionRunRepository::class);

        $run = $repository->start($this->instrumentId, '1h');

        $repository->recordReceived($run, 3);
        $repository->recordProcessed($run, 'inserted');

        $repository->fail($run, 'provider_unavailable');

        $run->refresh();

        $this->assertSame('partial', $run->status);
        $this->assertSame('provider_unavailable', $run->error_code);
        $this->assertSame(1, $run->processed_count);
        $this->assertSame(1, $run->inserted_count);
        $this->assertNotNull($run->completed_at);
    }
}
