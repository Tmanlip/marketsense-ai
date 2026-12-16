<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MarketCandleHistoryControllerTest extends TestCase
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
        bool $complete = true,
        ?string $volume = '1000',
        string $timeframe = '1h',
    ): void {
        $now = now();

        DB::table('market_candles')->insert([
            'instrument_id' => $this->instrumentId,
            'timeframe' => $timeframe,
            'timestamp' => $timestamp,
            'open' => '100.0000000000',
            'high' => '105.0000000000',
            'low' => '98.0000000000',
            'close' => '103.0000000000',
            'volume' => $volume,
            'is_complete' => $complete,
            'source_payload' => json_encode([
                'internal_test_payload' => true,
            ]),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function endpoint(string $query = ''): string
    {
        return "/api/v1/market-instruments/{$this->instrumentId}/candles{$query}";
    }

    public function test_candle_history_requires_authentication(): void
    {
        $this->getJson($this->endpoint('?timeframe=1h'))
            ->assertUnauthorized();
    }

    public function test_candle_timeframes_requires_authentication(): void
    {
        $this->getJson(
            "/api/v1/market-instruments/{$this->instrumentId}/candle-timeframes"
        )->assertUnauthorized();
    }

    public function test_candle_timeframes_lists_only_supported_intervals_with_persisted_history(): void
    {
        Http::fake();
        $this->insertCandle('2026-12-01 08:00:00+00', timeframe: '1h');
        $this->insertCandle('2026-12-01 09:00:00+00', timeframe: '1d');
        $this->insertCandle('2026-12-01 10:00:00+00', timeframe: 'invalid');

        $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson(
                "/api/v1/market-instruments/{$this->instrumentId}/candle-timeframes"
            )
            ->assertOk()
            ->assertJsonPath('instrument_id', $this->instrumentId)
            ->assertExactJson([
                'instrument_id' => $this->instrumentId,
                'timeframes' => ['1h', '1d'],
            ]);

        Http::assertNothingSent();
        $this->assertDatabaseCount('market_candles', 3);
        $this->assertDatabaseCount('candle_ingestion_runs', 0);
    }

    public function test_candle_timeframes_returns_empty_list_when_no_history_exists(): void
    {
        $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson(
                "/api/v1/market-instruments/{$this->instrumentId}/candle-timeframes"
            )
            ->assertOk()
            ->assertExactJson([
                'instrument_id' => $this->instrumentId,
                'timeframes' => [],
            ]);
    }

    public function test_candle_timeframes_returns_not_found_for_unknown_instrument(): void
    {
        $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson('/api/v1/market-instruments/999999/candle-timeframes')
            ->assertNotFound();
    }

    public function test_candle_history_requires_a_valid_timeframe(): void
    {
        $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson($this->endpoint('?timeframe=invalid'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['timeframe']);
    }

    public function test_it_returns_persisted_ohlcv_candles(): void
    {
        $this->insertCandle('2026-12-01 08:00:00+00');

        $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson($this->endpoint('?timeframe=1h'))
            ->assertOk()
            ->assertJsonPath('instrument_id', $this->instrumentId)
            ->assertJsonPath('timeframe', '1h')
            ->assertJsonPath('quote_currency', 'USD')
            ->assertJsonPath('history_status', 'available')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.open', '100.0000000000')
            ->assertJsonPath('data.0.high', '105.0000000000')
            ->assertJsonPath('data.0.low', '98.0000000000')
            ->assertJsonPath('data.0.close', '103.0000000000')
            ->assertJsonPath('data.0.volume', '1000.0000000000')
            ->assertJsonPath('data.0.is_complete', true);
    }

    public function test_empty_history_is_explicit_and_does_not_call_providers_or_write_data(): void
    {
        Http::fake();

        $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson($this->endpoint('?timeframe=1h'))
            ->assertOk()
            ->assertJsonPath('instrument_id', $this->instrumentId)
            ->assertJsonPath('timeframe', '1h')
            ->assertJsonPath('quote_currency', 'USD')
            ->assertJsonPath('history_status', 'empty')
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('total', 0);

        Http::assertNothingSent();
        $this->assertDatabaseCount('market_candles', 0);
        $this->assertDatabaseCount('candle_ingestion_runs', 0);
    }

    public function test_candles_are_returned_in_chronological_order(): void
    {
        $this->insertCandle('2026-12-01 10:00:00+00');
        $this->insertCandle('2026-12-01 08:00:00+00');
        $this->insertCandle('2026-12-01 09:00:00+00');

        $response = $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson($this->endpoint('?timeframe=1h'));

        $response->assertOk()
            ->assertJsonPath(
                'data.0.timestamp',
                '2026-12-01T08:00:00.000000Z',
            )
            ->assertJsonPath(
                'data.1.timestamp',
                '2026-12-01T09:00:00.000000Z',
            )
            ->assertJsonPath(
                'data.2.timestamp',
                '2026-12-01T10:00:00.000000Z',
            );
    }

    public function test_it_filters_candles_using_inclusive_date_boundaries(): void
    {
        $this->insertCandle('2026-12-01 08:00:00+00');
        $this->insertCandle('2026-12-01 09:00:00+00');
        $this->insertCandle('2026-12-01 10:00:00+00');
        $this->insertCandle('2026-12-01 11:00:00+00');

        $response = $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson($this->endpoint(
                '?timeframe=1h&from=2026-12-01T09:00:00Z&to=2026-12-01T10:00:00Z'
            ));

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath(
                'data.0.timestamp',
                '2026-12-01T09:00:00.000000Z',
            )
            ->assertJsonPath(
                'data.1.timestamp',
                '2026-12-01T10:00:00.000000Z',
            );
    }

    public function test_it_rejects_an_invalid_date_range(): void
    {
        $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson($this->endpoint(
                '?timeframe=1h&from=2026-12-02T00:00:00Z&to=2026-12-01T00:00:00Z'
            ))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['to']);
    }

    public function test_it_includes_incomplete_candles(): void
    {
        $this->insertCandle('2026-12-01 08:00:00+00', true);
        $this->insertCandle('2026-12-01 09:00:00+00', false);

        $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson($this->endpoint('?timeframe=1h'))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.is_complete', true)
            ->assertJsonPath('data.1.is_complete', false);
    }

    public function test_it_does_not_expose_raw_provider_payload(): void
    {
        $this->insertCandle('2026-12-01 08:00:00+00');

        $response = $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson($this->endpoint('?timeframe=1h'));

        $response->assertOk()
            ->assertJsonMissingPath('data.0.source_payload');
    }

    public function test_it_supports_pagination(): void
    {
        for ($hour = 1; $hour <= 5; $hour++) {
            $this->insertCandle(
                sprintf('2026-12-01 %02d:00:00+00', $hour)
            );
        }

        $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson($this->endpoint('?timeframe=1h&per_page=2&page=2'))
            ->assertOk()
            ->assertJsonPath('per_page', 2)
            ->assertJsonPath('current_page', 2)
            ->assertJsonPath('total', 5)
            ->assertJsonCount(2, 'data');
    }

    public function test_it_limits_page_size_to_500(): void
    {
        $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson($this->endpoint('?timeframe=1h&per_page=501'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page']);
    }

    public function test_it_rejects_invalid_pagination_parameters(): void
    {
        $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson($this->endpoint('?timeframe=1h&per_page=0&page=0'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'per_page',
                'page',
            ]);
    }

    public function test_it_returns_not_found_for_unknown_instrument(): void
    {
        $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson('/api/v1/market-instruments/999999/candles?timeframe=1h')
            ->assertNotFound();
    }

    public function test_it_returns_null_volume_when_volume_is_unavailable(): void
    {
        $this->insertCandle(
            '2026-12-01 08:00:00+00',
            true,
            null,
        );

        $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson($this->endpoint('?timeframe=1h'))
            ->assertOk()
            ->assertJsonPath('data.0.volume', null);
    }
}
