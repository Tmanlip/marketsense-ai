<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InstrumentControllerTest extends TestCase
{
    use RefreshDatabase;

    private int $providerId;
    private int $assetId;
    private int $instrumentId;

    protected function setUp(): void
    {
        parent::setUp();

        $now = now();

        $this->providerId = DB::table('providers')->insertGetId([
            'code' => 'moomoo',
            'name' => 'Moomoo',
            'enabled' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->assetId = DB::table('assets')->insertGetId([
            'symbol' => 'AAPL',
            'name' => 'Apple Inc.',
            'asset_type' => 'stock',
            'base_currency' => 'USD',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->instrumentId = DB::table('market_instruments')
            ->insertGetId([
                'asset_id' => $this->assetId,
                'provider_id' => $this->providerId,
                'provider_symbol' => 'AAPL.US',
                'exchange' => 'US',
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

    public function test_instrument_search_requires_authentication(): void
    {
        $this->getJson('/api/v1/market-instruments')
            ->assertUnauthorized();
    }

    public function test_it_returns_persisted_instruments_with_asset_and_provider(): void
    {
        $response = $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson('/api/v1/market-instruments');

        $response->assertOk()
            ->assertJsonPath('data.0.id', $this->instrumentId)
            ->assertJsonPath('data.0.provider_symbol', 'AAPL.US')
            ->assertJsonPath('data.0.market', 'US')
            ->assertJsonPath('data.0.exchange', 'US')
            ->assertJsonPath('data.0.active', true)
            ->assertJsonPath('data.0.asset.symbol', 'AAPL')
            ->assertJsonPath('data.0.asset.name', 'Apple Inc.')
            ->assertJsonPath('data.0.provider.code', 'moomoo')
            ->assertJsonPath('data.0.provider.enabled', true)
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('per_page', 20);
    }

    public function test_it_searches_by_provider_symbol(): void
    {
        $response = $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson('/api/v1/market-instruments?q=AAPL.US');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.provider_symbol', 'AAPL.US');
    }

    public function test_it_searches_by_asset_symbol_and_name(): void
    {
        $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson('/api/v1/market-instruments?q=AAPL')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson('/api/v1/market-instruments?q=Apple')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_it_filters_by_provider_and_asset_type(): void
    {
        $response = $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson(
                '/api/v1/market-instruments?provider=moomoo&asset_type=stock'
            );

        $response->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_it_filters_by_market_using_the_existing_exchange_value(): void
    {
        $response = $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson('/api/v1/market-instruments?market=US');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.market', 'US');
    }

    public function test_it_filters_by_instrument_type_and_quote_currency(): void
    {
        $response = $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson(
                '/api/v1/market-instruments?instrument_type=stock&quote_currency=USD'
            );

        $response->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_it_filters_by_active_status(): void
    {
        DB::table('market_instruments')
            ->where('id', $this->instrumentId)
            ->update(['active' => false]);

        $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson('/api/v1/market-instruments?active=0')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson('/api/v1/market-instruments?active=1')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_it_rejects_invalid_filters_and_pagination(): void
    {
        $response = $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson(
                '/api/v1/market-instruments?per_page=101&page=0&active=invalid'
            );

        $response->assertUnprocessable()
            ->assertJsonValidationErrors([
                'per_page',
                'page',
                'active',
            ]);
    }

    public function test_it_limits_page_size_to_100(): void
    {
        $response = $this->actingAs($this->authenticatedUser(), 'sanctum')
            ->getJson('/api/v1/market-instruments?per_page=100');

        $response->assertOk()
            ->assertJsonPath('per_page', 100);
    }
}
