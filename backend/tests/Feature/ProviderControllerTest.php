<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MarketData\CandleIngestionService;
use App\Services\MarketData\InstrumentDiscoveryService;
use App\Services\MarketData\ProviderRegistry;
use App\Services\MarketData\Providers\Luno\LunoMarketDataProvider;
use App\Services\MarketData\Providers\Luno\LunoClient;
use App\Services\MarketData\Providers\Luno\LunoResponseMapper;
use App\Services\MarketData\Contracts\MarketCatalogueProvider;
use App\Services\MarketData\Providers\Moomoo\MoomooTokenStore;
use App\Services\MarketData\Contracts\MarketDataProvider;
use App\Jobs\InstrumentDiscoveryJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use App\Services\MarketData\Contracts\EtfCatalogueProvider;
use Mockery;
use Tests\TestCase;

class ProviderControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_provider_routes_require_authentication(): void
    {
        Authenticate::redirectUsing(fn () => '/login');

        $this->getJson('/api/v1/providers')->assertUnauthorized();
        $this->postJson('/api/v1/providers/luno/diagnostics')
            ->assertUnauthorized();
        $this->postJson('/api/v1/providers/discover', [])
            ->assertUnauthorized();
        $this->postJson('/api/v1/providers/candles/sync', [])
            ->assertUnauthorized();
    }

    public function test_provider_status_reports_moomoo_and_luno_without_credentials(): void
    {
        $user = User::factory()->create();

        $provider = new LunoMarketDataProvider(
            Mockery::mock(LunoClient::class),
            new LunoResponseMapper(),
        );

        $registry = Mockery::mock(ProviderRegistry::class);
        $registry->shouldReceive('resolve')
            ->twice()
            ->andReturn($provider);

        $this->app->instance(ProviderRegistry::class, $registry);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/providers');

        dump($response->status(), $response->json());
        
        $response->assertOk()
            ->assertJsonPath('providers.luno.enabled', true)
            ->assertJsonPath('providers.moomoo.enabled', true)
            ->assertJsonMissing(['access_token'])
            ->assertJsonMissingPath('providers.moomoo.access_token')
            ->assertJsonMissingPath('providers.moomoo.refresh_token')
            ->assertJsonMissingPath('providers.luno.api_key_id')
            ->assertJsonMissingPath('providers.luno.api_key_secret');
    }

    public function test_discovery_rejects_moomoo_without_keyword(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/providers/discover', [
                'provider' => 'moomoo',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['keyword']);
    }


    public function test_discovery_queues_job_and_returns_run_reference(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/providers/discover', [
                'provider' => 'luno',
                'pairs' => ['XBTMYR'],
            ]);

        $response->assertStatus(202)
            ->assertJsonPath('status', 'queued')
            ->assertJsonPath('run_id', fn ($id) => is_int($id))
            ->assertJsonPath(
                'status_url',
                fn ($url) => str_contains($url, '/api/v1/providers/discover/')
            );

        $runId = $response->json('run_id');

        $this->assertDatabaseHas('instrument_discovery_runs', [
            'id' => $runId,
            'user_id' => $user->id,
            'provider_code' => 'luno',
            'status' => 'queued',
        ]);

        Queue::assertPushed(
            InstrumentDiscoveryJob::class,
            fn ($job) => $job->discoveryRunId === $runId
        );
    }


    public function test_discovery_status_is_limited_to_own_runs(): void
    {
        $user = User::factory()->create();
        $anotherUser = User::factory()->create();

        $run = \App\Models\InstrumentDiscoveryRun::query()->create([
            'user_id' => $user->id,
            'provider_code' => 'luno',
            'filters' => ['pairs' => ['XBTMYR']],
            'status' => 'queued',
        ]);

        $this->actingAs($anotherUser, 'sanctum')
            ->getJson("/api/v1/providers/discover/{$run->id}")
            ->assertNotFound();

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/providers/discover/{$run->id}")
            ->assertOk()
            ->assertJsonPath('run_id', $run->id)
            ->assertJsonPath('status', 'queued')
            ->assertJsonPath('provider', 'luno');
    }

    public function test_sync_validates_instrument_timeframe_and_dates(): void
    {
        $user = User::factory()->create();

        $instrumentId = $this->createMarketInstrument(
            'luno',
            'XBTMYR',
        );

        // Test provider-specific timeframe validation.
        $unsupportedResponse = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/providers/candles/sync', [
                'instrument_id' => $instrumentId,
                'timeframe' => '3m',
            ]);

        $unsupportedResponse->assertStatus(422)
            ->assertJsonValidationErrors(['timeframe']);

        // Test ordinary request date validation separately.
        $invalidDateResponse = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/providers/candles/sync', [
                'instrument_id' => $instrumentId,
                'timeframe' => '1h',
                'from' => 'not-a-date',
            ]);

        $invalidDateResponse->assertStatus(422)
            ->assertJsonValidationErrors(['from']);
    }

    public function test_sync_returns_bounded_ingestion_result(): void
    {
        $user = User::factory()->create();

        $instrumentId = $this->createMarketInstrument(
            'luno',
            'XBTMYR',
        );

        $ingestion = Mockery::mock(CandleIngestionService::class);
        $ingestion->shouldReceive('sync')
            ->once()
            ->andReturn([
                'provider_code' => 'luno',
                'instrument_id' => $instrumentId,
                'provider_symbol' => 'XBTMYR',
                'timeframe' => '1h',
                'received_count' => 24,
                'inserted_count' => 24,
                'updated_count' => 0,
                'skipped_count' => 0,
            ]);

        $this->app->instance(CandleIngestionService::class, $ingestion);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/providers/candles/sync', [
                'instrument_id' => $instrumentId,
                'timeframe' => '1h',
                'from' => '2026-11-29T00:00:00Z',
                'to' => '2026-11-30T00:00:00Z',
            ]);

        dump($response->status(), $response->json());

        $response->assertOk()
            ->assertJson([
                'provider_symbol' => 'XBTMYR',
                'received_count' => 24,
            ])
            ->assertJsonMissing(['access_token', 'refresh_token']);
    }

    private function mockProviderRegistryForStatus(): void
    {
        $provider = new LunoMarketDataProvider(
            Mockery::mock(LunoClient::class),
            new LunoResponseMapper(),
        );

        $registry = Mockery::mock(ProviderRegistry::class);
        $registry->shouldReceive('resolve')
            ->twice()
            ->andReturn($provider);

        $this->app->instance(ProviderRegistry::class, $registry);
    }

    public function test_moomoo_status_reports_not_authorized_without_tokens(): void
    {
        config([
            'services.moomoo.client_id' => 'test-client',
            'services.moomoo.redirect_uri' => 'http://localhost/callback',
        ]);

        $this->mockProviderRegistryForStatus();

        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/providers');

        dump($response->status(), $response->json());

        $response->assertOk()
            ->assertJsonPath('providers.moomoo.configured', true)
            ->assertJsonPath('providers.moomoo.authorized', false)
            ->assertJsonPath('providers.moomoo.access_token_valid', false)
            ->assertJsonPath('providers.moomoo.refresh_available', false)
            ->assertJsonPath('providers.moomoo.authorization_status', 'not_authorized')
            ->assertJsonPath('providers.moomoo.reachability', 'not_checked');
    }

    public function test_moomoo_status_reports_valid_access_token(): void
    {
        config([
            'services.moomoo.client_id' => 'test-client',
            'services.moomoo.redirect_uri' => 'http://localhost/callback',
        ]);

        app(MoomooTokenStore::class)->storeTokens('default', [
            'access_token' => 'test-access-token',
            'refresh_token' => 'test-refresh-token',
            'expires_at' => time() + 3600,
            'scope' => 'quote:read',
        ]);

        $this->mockProviderRegistryForStatus();

        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/providers');

        dump($response->status(), $response->json());

        $response->assertOk()
            ->assertJsonPath('providers.moomoo.authorized', true)
            ->assertJsonPath('providers.moomoo.access_token_valid', true)
            ->assertJsonPath('providers.moomoo.refresh_available', true)
            ->assertJsonPath('providers.moomoo.authorization_status', 'authorized')
            ->assertJsonMissingPath('providers.moomoo.access_token')
            ->assertJsonMissingPath('providers.moomoo.refresh_token')
            ->assertJsonMissing([
                'test-access-token',
                'test-refresh-token',
            ]);
    }

    public function test_moomoo_status_reports_refresh_available_for_expired_token(): void
    {
        config([
            'services.moomoo.client_id' => 'test-client',
            'services.moomoo.redirect_uri' => 'http://localhost/callback',
        ]);

        app(MoomooTokenStore::class)->storeTokens('default', [
            'access_token' => 'expired-access-token',
            'refresh_token' => 'test-refresh-token',
            'expires_at' => time() - 60,
            'scope' => 'quote:read',
        ]);

        $this->mockProviderRegistryForStatus();

        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/providers');

        dump($response->status(), $response->json());

        $response->assertOk()
            ->assertJsonPath('providers.moomoo.authorized', true)
            ->assertJsonPath('providers.moomoo.access_token_valid', false)
            ->assertJsonPath('providers.moomoo.refresh_available', true)
            ->assertJsonPath('providers.moomoo.authorization_status', 'refresh_available');
    }

    public function test_luno_status_reports_public_access_without_credentials(): void
    {
        config([
            'services.luno.base_url' => 'https://api.luno.com',
            'services.luno.auth_enabled' => false,
            'services.luno.api_key_id' => null,
            'services.luno.api_key_secret' => null,
        ]);

        $this->mockProviderRegistryForStatus();

        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/providers');

        dump($response->status(), $response->json());

        $response->assertOk()
            ->assertJsonPath('providers.luno.enabled', true)
            ->assertJsonPath('providers.luno.configured', true)
            ->assertJsonPath('providers.luno.authentication_mode', 'public')
            ->assertJsonPath('providers.luno.authorization_status', 'not_required')
            ->assertJsonPath('providers.luno.reachability', 'not_checked');
    }

    public function test_luno_status_reports_missing_credentials_when_auth_enabled(): void
    {
        config([
            'services.luno.base_url' => 'https://api.luno.com',
            'services.luno.auth_enabled' => true,
            'services.luno.api_key_id' => null,
            'services.luno.api_key_secret' => null,
        ]);

        $this->mockProviderRegistryForStatus();

        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/providers');

        dump($response->status(), $response->json());

        $response->assertOk()
            ->assertJsonPath('providers.luno.enabled', true)
            ->assertJsonPath('providers.luno.configured', false)
            ->assertJsonPath('providers.luno.authentication_mode', 'basic_auth')
            ->assertJsonPath('providers.luno.authorization_status', 'credentials_missing');
    }

    public function test_luno_diagnostics_do_not_probe_when_credentials_are_missing(): void
    {
        Http::fake();
        config([
            'services.luno.base_url' => 'https://api.luno.com',
            'services.luno.auth_enabled' => true,
            'services.luno.api_key_id' => null,
            'services.luno.api_key_secret' => null,
        ]);

        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/providers/luno/diagnostics')
            ->assertOk()
            ->assertJsonPath('provider', 'luno')
            ->assertJsonPath('configured', false)
            ->assertJsonPath('authentication_status', 'not_configured')
            ->assertJsonPath('reachability', 'not_checked')
            ->assertJsonPath('error_code', 'configuration_incomplete')
            ->assertJsonPath('checked_at', null);

        Http::assertNothingSent();
    }

    public function test_luno_diagnostics_reports_connected_without_exposing_balance_or_credentials(): void
    {
        config([
            'services.luno.base_url' => 'https://api.luno.com',
            'services.luno.auth_enabled' => true,
            'services.luno.api_key_id' => 'diagnostic-key-id',
            'services.luno.api_key_secret' => 'diagnostic-key-secret',
        ]);
        Http::fake([
            'https://api.luno.com/api/1/balance' => Http::response([
                'balance' => [
                    ['asset' => 'BTC', 'balance' => '1.00000000'],
                ],
            ], 200),
        ]);

        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/providers/luno/diagnostics');

        $response->assertOk()
            ->assertJsonPath('provider', 'luno')
            ->assertJsonPath('configured', true)
            ->assertJsonPath('authentication_status', 'connected')
            ->assertJsonPath('reachability', 'reachable')
            ->assertJsonPath('error_code', null)
            ->assertJsonPath('checked_at', fn ($value) => is_string($value))
            ->assertJsonMissingPath('balance')
            ->assertJsonMissing([
                'diagnostic-key-id',
                'diagnostic-key-secret',
                '1.00000000',
            ]);
    }

    public function test_luno_diagnostics_sanitizes_authentication_failures(): void
    {
        config([
            'services.luno.base_url' => 'https://api.luno.com',
            'services.luno.auth_enabled' => true,
            'services.luno.api_key_id' => 'diagnostic-key-id',
            'services.luno.api_key_secret' => 'diagnostic-key-secret',
        ]);
        Http::fake([
            'https://api.luno.com/api/1/balance' => Http::response([
                'error' => 'invalid key diagnostic-key-secret',
            ], 401),
        ]);

        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/providers/luno/diagnostics');

        $response->assertOk()
            ->assertJsonPath('authentication_status', 'failed')
            ->assertJsonPath('reachability', 'reachable')
            ->assertJsonPath('error_code', 'authentication_failed')
            ->assertJsonMissing([
                'diagnostic-key-id',
                'diagnostic-key-secret',
                'invalid key diagnostic-key-secret',
            ]);
    }

    public function test_luno_diagnostics_sanitizes_provider_failures(): void
    {
        config([
            'services.luno.base_url' => 'https://api.luno.com',
            'services.luno.auth_enabled' => true,
            'services.luno.api_key_id' => 'diagnostic-key-id',
            'services.luno.api_key_secret' => 'diagnostic-key-secret',
        ]);
        Http::fake([
            'https://api.luno.com/api/1/balance' => Http::response([
                'error' => 'internal error diagnostic-key-secret',
            ], 503),
        ]);

        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/providers/luno/diagnostics');

        $response->assertOk()
            ->assertJsonPath('authentication_status', 'not_checked')
            ->assertJsonPath('reachability', 'unavailable')
            ->assertJsonPath('error_code', 'provider_unavailable')
            ->assertJsonMissing([
                'diagnostic-key-id',
                'diagnostic-key-secret',
                'internal error diagnostic-key-secret',
            ]);
    }

    public function test_moomoo_market_discovery_returns_persisted_catalogue_result(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/providers/discover', [
                'provider' => 'moomoo',
                'market' => 'HK',
            ]);

        $response->assertStatus(202)
            ->assertJsonPath('status', 'queued');

        $runId = $response->json('run_id');

        $this->assertDatabaseHas('instrument_discovery_runs', [
            'id' => $runId,
            'user_id' => $user->id,
            'provider_code' => 'moomoo',
            'market' => 'HK',
            'status' => 'queued',
        ]);

        Queue::assertPushed(
            InstrumentDiscoveryJob::class,
            fn ($job) => $job->discoveryRunId === $runId
        );
    }

    public function test_moomoo_market_discovery_accepts_custom_page_size(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/providers/discover', [
                'provider' => 'moomoo',
                'market' => 'US',
                'market_page_size' => 100,
            ]);

        $response->assertStatus(202)
            ->assertJsonPath('status', 'queued');

        $runId = $response->json('run_id');

        $this->assertDatabaseHas('instrument_discovery_runs', [
            'id' => $runId,
            'market' => 'US',
            'status' => 'queued',
            'filters->market_page_size' => 100,
        ]);
    }

    public function test_moomoo_etf_discovery_returns_persisted_catalogue_result(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/providers/discover', [
                'provider' => 'moomoo',
                'category' => 'etf',
                'market' => 'US',
            ]);

        $response->assertStatus(202)
            ->assertJsonPath('status', 'queued');

        $runId = $response->json('run_id');

        $this->assertDatabaseHas('instrument_discovery_runs', [
            'id' => $runId,
            'user_id' => $user->id,
            'provider_code' => 'moomoo',
            'category' => 'etf',
            'market' => 'US',
            'status' => 'queued',
        ]);

        Queue::assertPushed(
            InstrumentDiscoveryJob::class,
            fn ($job) => $job->discoveryRunId === $runId
        );
    }

    public function test_etf_discovery_rejects_missing_market(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/providers/discover', [
                'provider' => 'moomoo',
                'category' => 'etf',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['market']);
    }

    public function test_etf_discovery_rejects_luno_provider(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/providers/discover', [
                'provider' => 'luno',
                'category' => 'etf',
                'market' => 'US',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['provider']);
    }

    public function test_etf_discovery_rejects_keyword_combination(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/providers/discover', [
                'provider' => 'moomoo',
                'category' => 'etf',
                'market' => 'US',
                'keyword' => 'SPY',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['keyword']);
    }

    public function test_etf_discovery_accepts_all_supported_markets(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        foreach (['US', 'HK', 'JP', 'AU', 'SG', 'CA', 'MY', 'CN'] as $market) {
            $response = $this->actingAs($user, 'sanctum')
                ->postJson('/api/v1/providers/discover', [
                    'provider' => 'moomoo',
                    'category' => 'etf',
                    'market' => $market,
                ]);

            $response->assertStatus(202)
                ->assertJsonPath('status', 'queued');
        }

        $this->assertDatabaseCount('instrument_discovery_runs', 8);

        Queue::assertPushed(
            InstrumentDiscoveryJob::class,
            8
        );
    }

    public function test_market_discovery_rejects_unsupported_market(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/providers/discover', [
                'provider' => 'moomoo',
                'market' => 'SG',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['market']);
    }

    public function test_market_discovery_rejects_luno_provider(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/providers/discover', [
                'provider' => 'luno',
                'market' => 'HK',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['market']);
    }

    private function createMarketInstrument(
        string $providerCode,
        string $symbol,
    ): int {
        $now = now();

        $providerId = DB::table('providers')->insertGetId([
            'code' => $providerCode,
            'name' => ucfirst($providerCode),
            'enabled' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $assetId = DB::table('assets')->insertGetId([
            'symbol' => $symbol,
            'name' => $symbol,
            'asset_type' => $providerCode === 'luno' ? 'crypto' : 'stock',
            'base_currency' => 'MYR',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return DB::table('market_instruments')->insertGetId([
            'asset_id' => $assetId,
            'provider_id' => $providerId,
            'provider_symbol' => $symbol,
            'exchange' => strtoupper($providerCode),
            'instrument_type' => $providerCode === 'luno' ? 'crypto' : 'stock',
            'quote_currency' => 'MYR',
            'active' => true,
            'metadata' => json_encode([]),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
