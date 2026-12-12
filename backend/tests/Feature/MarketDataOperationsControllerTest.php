<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MarketDataOperationsControllerTest extends TestCase
{
    use RefreshDatabase;

    private int $instrumentId;

    protected function setUp(): void
    {
        parent::setUp();

        $now = now();

        $providerId = DB::table('providers')->insertGetId([
            'code' => 'moomoo',
            'name' => 'Moomoo',
            'enabled' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $assetId = DB::table('assets')->insertGetId([
            'symbol' => 'AAPL',
            'name' => 'Apple Inc.',
            'asset_type' => 'stock',
            'base_currency' => 'USD',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->instrumentId = DB::table('market_instruments')
            ->insertGetId([
                'asset_id' => $assetId,
                'provider_id' => $providerId,
                'provider_symbol' => 'AAPL.US',
                'exchange' => 'NASDAQ',
                'instrument_type' => 'stock',
                'quote_currency' => 'USD',
                'active' => true,
                'metadata' => json_encode([]),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
    }

    private function authenticatedUser(): User
    {
        $user = new User();
        $user->setAttribute('id', 42);

        return $user;
    }

    private function insertCandle(
        string $timestamp,
        bool $complete,
    ): void {
        $now = now();

        DB::table('market_candles')->insert([
            'instrument_id' => $this->instrumentId,
            'timeframe' => '1h',
            'timestamp' => $timestamp,
            'open' => 100,
            'high' => 105,
            'low' => 98,
            'close' => 103,
            'volume' => 1000,
            'is_complete' => $complete,
            'source_payload' => json_encode([
                'internal_test_payload' => true,
            ]),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function insertIngestionRun(
        string $timeframe,
        string $status,
        string $startedAt,
        ?string $completedAt,
        ?string $errorCode = null,
    ): int {
        $now = now();

        return DB::table('candle_ingestion_runs')->insertGetId([
            'instrument_id' => $this->instrumentId,
            'timeframe' => $timeframe,
            'status' => $status,
            'started_at' => $startedAt,
            'completed_at' => $completedAt,
            'received_count' => 10,
            'processed_count' => $status === 'succeeded' ? 10 : 0,
            'inserted_count' => $status === 'succeeded' ? 8 : 0,
            'updated_count' => $status === 'succeeded' ? 2 : 0,
            'skipped_count' => 0,
            'error_code' => $errorCode,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function test_freshness_requires_authentication(): void
    {
        $this->getJson(
            "/api/v1/market-instruments/{$this->instrumentId}/freshness?timeframe=1h"
        )->assertUnauthorized();
    }

    public function test_freshness_requires_a_valid_timeframe(): void
    {
        $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson(
                "/api/v1/market-instruments/{$this->instrumentId}/freshness?timeframe=invalid"
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['timeframe']);
    }

    public function test_freshness_returns_latest_and_latest_complete_candles(): void
    {
        $this->insertCandle('2026-12-01 08:00:00+00', true);
        $this->insertCandle('2026-12-01 09:00:00+00', true);
        $this->insertCandle('2026-12-01 10:00:00+00', false);

        $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson(
                "/api/v1/market-instruments/{$this->instrumentId}/freshness?timeframe=1h"
            )
            ->assertOk()
            ->assertJsonPath('instrument_id', $this->instrumentId)
            ->assertJsonPath('timeframe', '1h')
            ->assertJsonPath('latest_candle_complete', false)
            ->assertJsonPath('latest_complete_candle_at', '2026-12-01T09:00:00.000000Z')
            ->assertJsonPath('last_successful_ingestion_at', null)
            ->assertJsonPath('latest_ingestion_attempt', null);
    }

    public function test_freshness_distinguishes_last_success_from_latest_failed_attempt(): void
    {
        $this->insertIngestionRun(
            '1h',
            'succeeded',
            '2026-12-01 08:00:00+00',
            '2026-12-01 08:05:00+00',
        );

        $this->insertIngestionRun(
            '1h',
            'failed',
            '2026-12-01 10:00:00+00',
            '2026-12-01 10:01:00+00',
            'provider_unavailable',
        );

        $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson(
                "/api/v1/market-instruments/{$this->instrumentId}/freshness?timeframe=1h"
            )
            ->assertOk()
            ->assertJsonPath(
                'latest_ingestion_attempt.status',
                'failed',
            )
            ->assertJsonPath(
                'latest_ingestion_attempt.error_code',
                'provider_unavailable',
            )
            ->assertJsonPath(
                'latest_ingestion_attempt.received_count',
                10,
            )
            ->assertJsonPath(
                'last_successful_ingestion_at',
                '2026-12-01T08:05:00.000000Z',
            );
    }

    public function test_freshness_does_not_expose_raw_candle_payload(): void
    {
        $this->insertCandle('2026-12-01 08:00:00+00', true);

        $response = $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson(
                "/api/v1/market-instruments/{$this->instrumentId}/freshness?timeframe=1h"
            );

        $response->assertOk()
            ->assertJsonMissingPath('source_payload')
            ->assertJsonMissingPath('latest_ingestion_attempt.source_payload');
    }

    public function test_freshness_returns_not_found_for_unknown_instrument(): void
    {
        $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson('/api/v1/market-instruments/999999/freshness?timeframe=1h')
            ->assertNotFound();
    }

    public function test_ingestion_history_requires_authentication(): void
    {
        $this->getJson(
            "/api/v1/market-instruments/{$this->instrumentId}/ingestion-runs"
        )->assertUnauthorized();
    }

    public function test_ingestion_history_returns_paginated_runs(): void
    {
        $this->insertIngestionRun(
            '1h',
            'succeeded',
            '2026-12-01 08:00:00+00',
            '2026-12-01 08:05:00+00',
        );

        $this->insertIngestionRun(
            '4h',
            'failed',
            '2026-12-01 10:00:00+00',
            '2026-12-01 10:01:00+00',
            'provider_unavailable',
        );

        $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson(
                "/api/v1/market-instruments/{$this->instrumentId}/ingestion-runs?per_page=1"
            )
            ->assertOk()
            ->assertJsonPath('per_page', 1)
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.status', 'failed')
            ->assertJsonPath('data.0.error_code', 'provider_unavailable');
    }

    public function test_ingestion_history_can_filter_by_timeframe(): void
    {
        $this->insertIngestionRun(
            '1h',
            'succeeded',
            '2026-12-01 08:00:00+00',
            '2026-12-01 08:05:00+00',
        );

        $this->insertIngestionRun(
            '4h',
            'failed',
            '2026-12-01 10:00:00+00',
            '2026-12-01 10:01:00+00',
            'provider_unavailable',
        );

        $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson(
                "/api/v1/market-instruments/{$this->instrumentId}/ingestion-runs?timeframe=1h"
            )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.timeframe', '1h');
    }

    public function test_ingestion_history_rejects_invalid_filters(): void
    {
        $user = $this->authenticatedUser();

        // Test unsupported provider timeframe.
        $this->actingAs($user, 'sanctum')
            ->getJson(
                "/api/v1/market-instruments/{$this->instrumentId}/ingestion-runs?timeframe=8h"
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['timeframe']);

        // Test pagination validation independently.
        $this->actingAs($user, 'sanctum')
            ->getJson(
                "/api/v1/market-instruments/{$this->instrumentId}/ingestion-runs?per_page=101&page=0"
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'per_page',
                'page',
            ]);
    }

    public function test_ingestion_history_returns_not_found_for_unknown_instrument(): void
    {
        $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson('/api/v1/market-instruments/999999/ingestion-runs')
            ->assertNotFound();
    }
}
