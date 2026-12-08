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

}
