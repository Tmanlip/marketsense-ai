<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\MarketInstrument;
use App\Models\Provider;
use App\Services\MarketData\DTOs\ProviderInstrument;
use App\Services\MarketData\Persistence\EloquentInstrumentRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EloquentInstrumentRepositoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_luno_pairs_share_the_same_underlying_asset_without_overwriting_its_name(): void
    {
        Provider::query()->create([
            'code' => 'luno',
            'name' => 'Luno',
            'enabled' => true,
        ]);

        $repository = new EloquentInstrumentRepository();

        $firstId = $repository->persist(new ProviderInstrument(
            providerCode: 'luno',
            providerSymbol: 'AAVEMYR',
            name: 'AAVE/MYR',
            market: 'Luno',
            instrumentType: 'crypto_pair',
            quoteCurrency: 'MYR',
            active: true,
            metadata: [
                'base_currency' => 'AAVE',
                'counter_currency' => 'MYR',
            ],
        ));

        $secondId = $repository->persist(new ProviderInstrument(
            providerCode: 'luno',
            providerSymbol: 'AAVEZAR',
            name: 'AAVE/ZAR',
            market: 'Luno',
            instrumentType: 'crypto_pair',
            quoteCurrency: 'ZAR',
            active: true,
            metadata: [
                'base_currency' => 'AAVE',
                'counter_currency' => 'ZAR',
            ],
        ));

        $first = MarketInstrument::with('asset')->findOrFail($firstId);
        $second = MarketInstrument::with('asset')->findOrFail($secondId);

        // Both trading pairs must reference the same underlying asset.
        $this->assertSame($first->asset_id, $second->asset_id);

        // The shared asset must have a stable, pair-independent name.
        $this->assertSame('AAVE', $second->asset->name);

        // Both instruments must retain their individual quote currencies.
        $this->assertSame('MYR', $first->quote_currency);
        $this->assertSame('ZAR', $second->quote_currency);

        // Both provider symbols must remain independently identifiable.
        $this->assertSame('AAVEMYR', $first->provider_symbol);
        $this->assertSame('AAVEZAR', $second->provider_symbol);

        $this->assertDatabaseCount('assets', 1);
        $this->assertDatabaseCount('market_instruments', 2);
    }

    public function test_stock_asset_name_preserves_provider_name(): void
    {
        Provider::query()->create([
            'code' => 'moomoo',
            'name' => 'Moomoo',
            'enabled' => true,
        ]);

        $repository = new EloquentInstrumentRepository();

        $instrumentId = $repository->persist(new ProviderInstrument(
            providerCode: 'moomoo',
            providerSymbol: 'US.AAPL',
            name: 'Apple Inc.',
            market: 'NASDAQ',
            instrumentType: 'stock',
            quoteCurrency: 'USD',
            active: true,
            metadata: [
                'security_type' => 'stock',
            ],
        ));

        $instrument = MarketInstrument::with('asset')
            ->findOrFail($instrumentId);

        $this->assertSame('AAPL', $instrument->asset->symbol);
        $this->assertSame('Apple Inc.', $instrument->asset->name);
        $this->assertSame('stock', $instrument->asset->asset_type);
        $this->assertSame('USD', $instrument->quote_currency);
    }

    public function test_unknown_moomoo_instrument_is_not_classified_as_stock(): void
    {
        Provider::query()->create([
            'code' => 'moomoo',
            'name' => 'Moomoo',
            'enabled' => true,
        ]);

        $repository = new EloquentInstrumentRepository();

        $instrumentId = $repository->persist(new ProviderInstrument(
            providerCode: 'moomoo',
            providerSymbol: 'PP.AAPL-USDC',
            name: 'Apple PERP',
            market: 'PP',
            instrumentType: 'unknown',
            quoteCurrency: null,
            active: true,
            metadata: [
                'stock_id' => 88537463839756,
                'security_type' => 'unknown',
            ],
        ));

        $instrument = MarketInstrument::with('asset')
            ->findOrFail($instrumentId);

        $this->assertSame('PP', $instrument->exchange);
        $this->assertSame('unknown', $instrument->instrument_type);
        $this->assertSame('unknown', $instrument->asset->asset_type);
        $this->assertSame('Apple PERP', $instrument->asset->name);
        $this->assertNull($instrument->quote_currency);
    }

    public function test_stock_screen_instrument_can_be_enriched_by_search_quote(): void
    {
        Provider::query()->create([
            'code' => 'moomoo',
            'name' => 'Moomoo',
            'enabled' => true,
        ]);

        $repository = new EloquentInstrumentRepository();

        $firstId = $repository->persist(new ProviderInstrument(
            providerCode: 'moomoo',
            providerSymbol: 'BMS.1155',
            name: 'MAYBANK',
            market: 'BMS',
            instrumentType: 'unknown',
            quoteCurrency: null,
            active: true,
            metadata: [
                'discovery_source' => 'stock_screen',
                'name_localized' => 'MAYBANK',
            ],
        ));

        $secondId = $repository->persist(new ProviderInstrument(
            providerCode: 'moomoo',
            providerSymbol: 'BMS.1155',
            name: 'MAYBANK',
            market: 'BMS',
            instrumentType: 'stock',
            quoteCurrency: null,
            active: true,
            metadata: [
                'stock_id' => 83893613193641,
                'security_type' => 'STOCK',
                'name_localized' => 'MAYBANK',
            ],
        ));

        $instrument = MarketInstrument::with('asset')
            ->findOrFail($secondId);

        $this->assertSame($firstId, $secondId);
        $this->assertSame('stock', $instrument->instrument_type);
        $this->assertSame('stock', $instrument->asset->asset_type);
        $this->assertSame(83893613193641, $instrument->metadata['stock_id']);
        $this->assertSame('STOCK', $instrument->metadata['security_type']);
        $this->assertSame('stock_screen', $instrument->metadata['discovery_source']);
        $this->assertDatabaseCount('market_instruments', 1);
    }

    public function test_stock_screen_does_not_overwrite_enriched_instrument_metadata(): void
    {
        Provider::query()->create([
            'code' => 'moomoo',
            'name' => 'Moomoo',
            'enabled' => true,
        ]);

        $repository = new EloquentInstrumentRepository();

        $instrumentId = $repository->persist(new ProviderInstrument(
            providerCode: 'moomoo',
            providerSymbol: 'BMS.1155',
            name: 'MAYBANK',
            market: 'BMS',
            instrumentType: 'stock',
            quoteCurrency: 'MYR',
            active: true,
            metadata: [
                'stock_id' => 83893613193641,
                'security_type' => 'STOCK',
            ],
        ));

        $repository->persist(new ProviderInstrument(
            providerCode: 'moomoo',
            providerSymbol: 'BMS.1155',
            name: 'MAYBANK',
            market: 'BMS',
            instrumentType: 'unknown',
            quoteCurrency: null,
            active: true,
            metadata: [
                'discovery_source' => 'stock_screen',
            ],
        ));

        $instrument = MarketInstrument::with('asset')
            ->findOrFail($instrumentId);

        $this->assertSame('stock', $instrument->instrument_type);
        $this->assertSame('stock', $instrument->asset->asset_type);
        $this->assertSame('MYR', $instrument->quote_currency);
        $this->assertSame(83893613193641, $instrument->metadata['stock_id']);
        $this->assertSame('STOCK', $instrument->metadata['security_type']);
        $this->assertSame('stock_screen', $instrument->metadata['discovery_source']);
        $this->assertDatabaseCount('market_instruments', 1);
    }

    public function test_persist_many_creates_multiple_instruments_and_returns_their_ids(): void
    {
        Provider::query()->create([
            'code' => 'moomoo',
            'name' => 'Moomoo',
            'enabled' => true,
        ]);

        $repository = new EloquentInstrumentRepository();

        $instruments = [
            new ProviderInstrument(
                providerCode: 'moomoo',
                providerSymbol: 'US.AAPL',
                name: 'Apple Inc.',
                market: 'NASDAQ',
                instrumentType: 'stock',
                quoteCurrency: 'USD',
                active: true,
                metadata: ['security_type' => 'STOCK'],
            ),
            new ProviderInstrument(
                providerCode: 'moomoo',
                providerSymbol: 'US.MSFT',
                name: 'Microsoft Corporation',
                market: 'NASDAQ',
                instrumentType: 'stock',
                quoteCurrency: 'USD',
                active: true,
                metadata: ['security_type' => 'STOCK'],
            ),
        ];

        $ids = $repository->persistMany($instruments);

        $this->assertCount(2, $ids);
        $this->assertDatabaseCount('market_instruments', 2);
        $this->assertDatabaseCount('assets', 2);

        $this->assertDatabaseHas('market_instruments', [
            'id' => $ids[0],
            'provider_symbol' => 'US.AAPL',
        ]);

        $this->assertDatabaseHas('market_instruments', [
            'id' => $ids[1],
            'provider_symbol' => 'US.MSFT',
        ]);
    }

    public function test_persist_many_deduplicates_repeated_provider_symbols(): void
    {
        Provider::query()->create([
            'code' => 'moomoo',
            'name' => 'Moomoo',
            'enabled' => true,
        ]);

        $repository = new EloquentInstrumentRepository();

        $instruments = [
            new ProviderInstrument(
                providerCode: 'moomoo',
                providerSymbol: 'US.AAPL',
                name: 'Apple Inc.',
                market: 'NASDAQ',
                instrumentType: 'unknown',
                quoteCurrency: null,
                active: true,
                metadata: ['discovery_source' => 'stock_screen'],
            ),
            new ProviderInstrument(
                providerCode: 'moomoo',
                providerSymbol: 'US.AAPL',
                name: 'Apple Inc.',
                market: 'NASDAQ',
                instrumentType: 'stock',
                quoteCurrency: 'USD',
                active: true,
                metadata: ['security_type' => 'STOCK'],
            ),
        ];

        $ids = $repository->persistMany($instruments);

        $this->assertCount(1, $ids);
        $this->assertDatabaseCount('market_instruments', 1);

        $instrument = MarketInstrument::with('asset')
            ->findOrFail($ids[0]);

        $this->assertSame('stock', $instrument->instrument_type);
        $this->assertSame('STOCK', $instrument->metadata['security_type']);
        $this->assertSame('USD', $instrument->quote_currency);
    }

    public function test_persist_many_preserves_existing_enriched_metadata(): void
    {
        Provider::query()->create([
            'code' => 'moomoo',
            'name' => 'Moomoo',
            'enabled' => true,
        ]);

        $repository = new EloquentInstrumentRepository();

        $existingId = $repository->persist(new ProviderInstrument(
            providerCode: 'moomoo',
            providerSymbol: 'BMS.1155',
            name: 'MAYBANK',
            market: 'BMS',
            instrumentType: 'stock',
            quoteCurrency: 'MYR',
            active: true,
            metadata: [
                'stock_id' => 83893613193641,
                'security_type' => 'STOCK',
            ],
        ));

        $ids = $repository->persistMany([
            new ProviderInstrument(
                providerCode: 'moomoo',
                providerSymbol: 'BMS.1155',
                name: 'MAYBANK',
                market: 'BMS',
                instrumentType: 'unknown',
                quoteCurrency: null,
                active: true,
                metadata: [
                    'discovery_source' => 'stock_screen',
                ],
            ),
        ]);

        $instrument = MarketInstrument::with('asset')
            ->findOrFail($ids[0]);

        $this->assertSame($existingId, $ids[0]);
        $this->assertSame('stock', $instrument->instrument_type);
        $this->assertSame('MYR', $instrument->quote_currency);
        $this->assertSame(83893613193641, $instrument->metadata['stock_id']);
        $this->assertSame('STOCK', $instrument->metadata['security_type']);
        $this->assertSame('stock_screen', $instrument->metadata['discovery_source']);
        $this->assertDatabaseCount('market_instruments', 1);
    }

    public function test_persist_many_returns_empty_array_for_empty_input(): void
    {
        $repository = new EloquentInstrumentRepository();

        $ids = $repository->persistMany([]);

        $this->assertSame([], $ids);
        $this->assertDatabaseCount('market_instruments', 0);
        $this->assertDatabaseCount('assets', 0);
    }

    public function test_persist_many_processes_instruments_across_multiple_batches(): void
    {
        Provider::query()->create([
            'code' => 'moomoo',
            'name' => 'Moomoo',
            'enabled' => true,
        ]);

        $repository = new EloquentInstrumentRepository();

        $instruments = [];

        for ($i = 1; $i <= 101; $i++) {
            $symbol = sprintf('US.STK%03d', $i);

            $instruments[] = new ProviderInstrument(
                providerCode: 'moomoo',
                providerSymbol: $symbol,
                name: 'Test Stock ' . $i,
                market: 'NASDAQ',
                instrumentType: 'stock',
                quoteCurrency: 'USD',
                active: true,
                metadata: ['security_type' => 'STOCK'],
            );
        }

        $ids = $repository->persistMany($instruments);

        $this->assertCount(101, $ids);
        $this->assertCount(101, array_unique($ids));
        $this->assertDatabaseCount('market_instruments', 101);
        $this->assertDatabaseCount('assets', 101);
    }

    public function test_enrichment_updates_classification_without_changing_asset_or_quote_currency(): void
    {
        Provider::query()->create([
            'code' => 'moomoo',
            'name' => 'Moomoo',
            'enabled' => true,
        ]);

        $repository = new EloquentInstrumentRepository();

        $instrumentId = $repository->persist(new ProviderInstrument(
            providerCode: 'moomoo',
            providerSymbol: 'US.AAPL',
            name: 'Apple',
            market: 'US',
            instrumentType: 'unknown',
            quoteCurrency: 'USD',
            active: true,
            metadata: [
                'discovery_source' => 'stock_screen',
                'stock_id' => 205189,
            ],
        ));

        $instrumentBefore = MarketInstrument::findOrFail($instrumentId);
        $originalAssetId = $instrumentBefore->asset_id;

        $result = $repository->enrichMetadata(
            $instrumentId,
            'stock',
            [
                'security_type' => 'STOCK',
                'stock_id' => 205189,
            ],
        );

        $instrument = MarketInstrument::findOrFail($instrumentId);

        $this->assertTrue($result);
        $this->assertSame($originalAssetId, $instrument->asset_id);
        $this->assertSame('USD', $instrument->quote_currency);
        $this->assertSame('stock', $instrument->instrument_type);
        $this->assertSame('stock_screen', $instrument->metadata['discovery_source']);
        $this->assertSame('STOCK', $instrument->metadata['security_type']);
        $this->assertSame(205189, $instrument->metadata['stock_id']);
    }

    public function test_enrichment_rejects_unknown_classification(): void
    {
        Provider::query()->create([
            'code' => 'moomoo',
            'name' => 'Moomoo',
            'enabled' => true,
        ]);

        $repository = new EloquentInstrumentRepository();

        $instrumentId = $repository->persist(new ProviderInstrument(
            providerCode: 'moomoo',
            providerSymbol: 'US.AAPL',
            name: 'Apple',
            market: 'US',
            instrumentType: 'stock',
            quoteCurrency: 'USD',
            active: true,
            metadata: [
                'security_type' => 'STOCK',
            ],
        ));

        $result = $repository->enrichMetadata(
            $instrumentId,
            'unknown',
            [
                'security_type' => 'unknown',
            ],
        );

        $instrument = MarketInstrument::findOrFail($instrumentId);

        $this->assertFalse($result);
        $this->assertSame('stock', $instrument->instrument_type);
        $this->assertSame('STOCK', $instrument->metadata['security_type']);
    }

}
