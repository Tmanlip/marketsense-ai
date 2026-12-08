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
use Illuminate\Auth\Middleware\Authenticate;
use Mockery;
use Tests\TestCase;

class ProviderControllerTest extends TestCase
{
    public function test_provider_routes_require_authentication(): void
    {
        Authenticate::redirectUsing(fn () => '/login');

        $this->getJson('/api/v1/providers')->assertUnauthorized();
        $this->postJson('/api/v1/providers/discover', [])
            ->assertUnauthorized();
        $this->postJson('/api/v1/providers/candles/sync', [])
            ->assertUnauthorized();
    }

    public function test_provider_status_reports_moomoo_and_luno_without_credentials(): void
    {
        $user = new User();
        $user->setAttribute('id', 42);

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

        $response->assertOk()
            ->assertJsonPath('providers.luno.enabled', true)
            ->assertJsonPath('providers.moomoo.enabled', true)
            ->assertJsonMissing(['access_token']);
    }

    public function test_discovery_rejects_moomoo_without_keyword(): void
    {
        $user = new User();
        $user->setAttribute('id', 42);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/providers/discover', [
                'provider' => 'moomoo',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['keyword']);
    }

    public function test_discovery_uses_registry_and_returns_no_raw_provider_payload(): void
    {
        $user = new User();
        $user->setAttribute('id', 42);

        $provider = new LunoMarketDataProvider(
            Mockery::mock(LunoClient::class),
            new LunoResponseMapper(),
        );

        $registry = Mockery::mock(ProviderRegistry::class);
        $registry->shouldReceive('resolve')
            ->once()
            ->with('luno')
            ->andReturn($provider);

        $discovery = Mockery::mock(InstrumentDiscoveryService::class);
        $discovery->shouldReceive('discover')
            ->once()
            ->andReturn([
                'provider_code' => 'luno',
                'instrument_count' => 0,
                'instrument_ids' => [],
            ]);

        $this->app->instance(ProviderRegistry::class, $registry);
        $this->app->instance(InstrumentDiscoveryService::class, $discovery);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/providers/discover', [
                'provider' => 'luno',
                'pairs' => ['XBTMYR'],
            ]);

        $response->assertOk()
            ->assertJson([
                'provider_code' => 'luno',
                'instrument_count' => 0,
                'instrument_ids' => [],
            ]);
    }

    public function test_sync_validates_instrument_timeframe_and_dates(): void
    {
        $user = new User();
        $user->setAttribute('id', 42);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/providers/candles/sync', [
                'instrument_id' => 0,
                'timeframe' => 'unknown',
                'from' => 'not-a-date',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors([
                'instrument_id',
                'timeframe',
                'from',
            ]);
    }

    public function test_sync_returns_bounded_ingestion_result(): void
    {
        $user = new User();
        $user->setAttribute('id', 42);

        $ingestion = Mockery::mock(CandleIngestionService::class);
        $ingestion->shouldReceive('sync')
            ->once()
            ->andReturn([
                'provider_code' => 'luno',
                'instrument_id' => 101,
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
                'instrument_id' => 101,
                'timeframe' => '1h',
                'from' => '2026-11-29T00:00:00Z',
                'to' => '2026-11-30T00:00:00Z',
            ]);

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

        $user = new User();
        $user->setAttribute('id', 42);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/providers');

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

        $user = new User();
        $user->setAttribute('id', 42);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/providers');

        $response->assertOk()
            ->assertJsonPath('providers.moomoo.authorized', true)
            ->assertJsonPath('providers.moomoo.access_token_valid', true)
            ->assertJsonPath('providers.moomoo.refresh_available', true)
            ->assertJsonPath('providers.moomoo.authorization_status', 'authorized')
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

        $user = new User();
        $user->setAttribute('id', 42);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/providers');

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

        $user = new User();
        $user->setAttribute('id', 42);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/providers');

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

        $user = new User();
        $user->setAttribute('id', 42);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/providers');

        $response->assertOk()
            ->assertJsonPath('providers.luno.enabled', true)
            ->assertJsonPath('providers.luno.configured', false)
            ->assertJsonPath('providers.luno.authentication_mode', 'basic_auth')
            ->assertJsonPath('providers.luno.authorization_status', 'credentials_missing');
    }

    public function test_moomoo_market_discovery_returns_persisted_catalogue_result(): void
    {
        $user = new User();
        $user->setAttribute('id', 42);

        $provider = Mockery::mock(
            MarketDataProvider::class . ', ' . MarketCatalogueProvider::class
        );

        $registry = Mockery::mock(ProviderRegistry::class);
        $registry->shouldReceive('resolve')
            ->once()
            ->with('moomoo')
            ->andReturn($provider);

        $discovery = Mockery::mock(InstrumentDiscoveryService::class);
        $discovery->shouldReceive('discoverMarket')
            ->once()
            ->with($provider, 'HK', 300)
            ->andReturn([
                'provider_code' => 'moomoo',
                'instrument_count' => 0,
                'instrument_ids' => [],
            ]);

        $this->app->instance(ProviderRegistry::class, $registry);
        $this->app->instance(InstrumentDiscoveryService::class, $discovery);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/providers/discover', [
                'provider' => 'moomoo',
                'market' => 'HK',
            ])
            ->assertOk()
            ->assertJson([
                'provider_code' => 'moomoo',
                'instrument_count' => 0,
                'instrument_ids' => [],
            ]);
    }

    public function test_moomoo_market_discovery_accepts_custom_page_size(): void
    {
        $user = new User();
        $user->setAttribute('id', 42);

        $provider = Mockery::mock(
            MarketDataProvider::class . ', ' . MarketCatalogueProvider::class
        );

        $registry = Mockery::mock(ProviderRegistry::class);
        $registry->shouldReceive('resolve')
            ->once()
            ->with('moomoo')
            ->andReturn($provider);

        $discovery = Mockery::mock(InstrumentDiscoveryService::class);
        $discovery->shouldReceive('discoverMarket')
            ->once()
            ->with($provider, 'US', 100)
            ->andReturn([
                'provider_code' => 'moomoo',
                'instrument_count' => 0,
                'instrument_ids' => [],
            ]);

        $this->app->instance(ProviderRegistry::class, $registry);
        $this->app->instance(InstrumentDiscoveryService::class, $discovery);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/providers/discover', [
                'provider' => 'moomoo',
                'market' => 'US',
                'market_page_size' => 100,
            ])
            ->assertOk();
    }

    public function test_market_discovery_rejects_unsupported_market(): void
    {
        $user = new User();
        $user->setAttribute('id', 42);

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
        $user = new User();
        $user->setAttribute('id', 42);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/providers/discover', [
                'provider' => 'luno',
                'market' => 'HK',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['market']);
    }

}
