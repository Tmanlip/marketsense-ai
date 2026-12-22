<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WatchlistControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_watchlist_routes_require_authentication(): void
    {
        $this->getJson('/api/v1/watchlist')
            ->assertUnauthorized();

        $this->postJson('/api/v1/watchlist/items', [
            'market_instrument_id' => 1,
        ])->assertUnauthorized();

        $this->deleteJson('/api/v1/watchlist/items/1')
            ->assertUnauthorized();
    }

    public function test_authenticated_user_receives_an_empty_watchlist(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/watchlist')
            ->assertOk()
            ->assertExactJson(['data' => []]);
    }

    public function test_authenticated_user_can_add_an_instrument(): void
    {
        $user = User::factory()->create();
        $instrument = $this->createInstrument('AAPL.US');

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/watchlist/items', [
                'market_instrument_id' => $instrument,
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.market_instrument_id', $instrument)
            ->assertJsonPath(
                'data.market_instrument.provider_symbol',
                'AAPL.US'
            )
            ->assertJsonPath('data.market_instrument.asset.symbol', 'AAPL')
            ->assertJsonPath('data.market_instrument.provider.code', 'moomoo');

        $this->assertDatabaseHas('watchlist_items', [
            'user_id' => $user->id,
            'market_instrument_id' => $instrument,
        ]);
    }

    public function test_client_cannot_choose_watchlist_owner(): void
    {
        $user = User::factory()->create();
        $anotherUser = User::factory()->create();
        $instrument = $this->createInstrument('MSFT.US');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/watchlist/items', [
                'market_instrument_id' => $instrument,
                'user_id' => $anotherUser->id,
            ])
            ->assertCreated();

        $this->assertDatabaseHas('watchlist_items', [
            'user_id' => $user->id,
            'market_instrument_id' => $instrument,
        ]);
        $this->assertDatabaseMissing('watchlist_items', [
            'user_id' => $anotherUser->id,
            'market_instrument_id' => $instrument,
        ]);
    }

    public function test_adding_the_same_instrument_twice_does_not_duplicate_it(): void
    {
        $user = User::factory()->create();
        $instrument = $this->createInstrument('NVDA.US');
        $endpoint = '/api/v1/watchlist/items';

        $this->actingAs($user, 'sanctum')
            ->postJson($endpoint, ['market_instrument_id' => $instrument])
            ->assertCreated();

        $this->postJson($endpoint, [
            'market_instrument_id' => $instrument,
        ])->assertOk()
            ->assertJsonPath('data.market_instrument_id', $instrument);

        $this->assertDatabaseCount('watchlist_items', 1);
    }

    public function test_invalid_or_nonexistent_instrument_ids_return_not_found(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum');

        $this->postJson('/api/v1/watchlist/items', [
            'market_instrument_id' => 'not-an-id',
        ])->assertNotFound();

        $this->postJson('/api/v1/watchlist/items', [
            'market_instrument_id' => 999999,
        ])->assertNotFound();
    }

    public function test_missing_instrument_id_fails_validation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/watchlist/items', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['market_instrument_id']);
    }

    public function test_authenticated_user_can_retrieve_their_watchlist(): void
    {
        $user = User::factory()->create();
        $instrument = $this->createInstrument('TSLA.US');
        $this->addWatchlistItem($user, $instrument);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/watchlist')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.market_instrument_id', $instrument)
            ->assertJsonPath(
                'data.0.market_instrument.provider_symbol',
                'TSLA.US'
            );
    }

    public function test_watchlist_entries_are_ordered_oldest_added_first(): void
    {
        $user = User::factory()->create();
        $olderInstrument = $this->createInstrument('IBM.US');
        $newerInstrument = $this->createInstrument('ORCL.US');

        $this->addWatchlistItem(
            $user,
            $newerInstrument,
            now()->subMinute()
        );
        $this->addWatchlistItem(
            $user,
            $olderInstrument,
            now()->subMinutes(2)
        );

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/watchlist')
            ->assertOk()
            ->assertJsonPath(
                'data.0.market_instrument_id',
                $olderInstrument
            )
            ->assertJsonPath(
                'data.1.market_instrument_id',
                $newerInstrument
            );
    }

    public function test_authenticated_user_can_remove_their_instrument(): void
    {
        $user = User::factory()->create();
        $instrument = $this->createInstrument('AMZN.US');
        $this->addWatchlistItem($user, $instrument);

        $this->actingAs($user, 'sanctum')
            ->deleteJson("/api/v1/watchlist/items/{$instrument}")
            ->assertNoContent();

        $this->assertDatabaseMissing('watchlist_items', [
            'user_id' => $user->id,
            'market_instrument_id' => $instrument,
        ]);
    }

    public function test_removing_an_instrument_not_on_the_watchlist_returns_not_found(): void
    {
        $user = User::factory()->create();
        $instrument = $this->createInstrument('META.US');

        $this->actingAs($user, 'sanctum')
            ->deleteJson("/api/v1/watchlist/items/{$instrument}")
            ->assertNotFound();
    }

    public function test_user_cannot_retrieve_another_users_watchlist_entries(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $instrument = $this->createInstrument('GOOG.US');
        $this->addWatchlistItem($userB, $instrument);

        $this->actingAs($userA, 'sanctum')
            ->getJson('/api/v1/watchlist')
            ->assertOk()
            ->assertExactJson(['data' => []]);
    }

    public function test_user_cannot_remove_another_users_watchlist_entry(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $instrument = $this->createInstrument('COST.US');
        $this->addWatchlistItem($userB, $instrument);

        $this->actingAs($userA, 'sanctum')
            ->deleteJson("/api/v1/watchlist/items/{$instrument}")
            ->assertNotFound();

        $this->assertDatabaseHas('watchlist_items', [
            'user_id' => $userB->id,
            'market_instrument_id' => $instrument,
        ]);
    }

    private function createInstrument(string $providerSymbol): int
    {
        $now = now();
        $providerId = DB::table('providers')
            ->where('code', 'moomoo')
            ->value('id');

        if ($providerId === null) {
            $providerId = DB::table('providers')->insertGetId([
                'code' => 'moomoo',
                'name' => 'Moomoo',
                'enabled' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $symbol = explode('.', $providerSymbol)[0];
        $assetId = DB::table('assets')->insertGetId([
            'symbol' => $symbol,
            'name' => "{$symbol} Inc.",
            'asset_type' => 'stock',
            'base_currency' => 'USD',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return DB::table('market_instruments')->insertGetId([
            'asset_id' => $assetId,
            'provider_id' => $providerId,
            'provider_symbol' => $providerSymbol,
            'exchange' => 'US',
            'instrument_type' => 'stock',
            'quote_currency' => 'USD',
            'active' => true,
            'metadata' => json_encode([]),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function addWatchlistItem(
        User $user,
        int $instrumentId,
        ?Carbon $createdAt = null,
    ): void {
        $timestamp = $createdAt ?? now();

        $item = $user->watchlistItems()->create([
            'market_instrument_id' => $instrumentId,
        ]);

        DB::table('watchlist_items')
            ->where('id', $item->id)
            ->update([
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
    }
}
