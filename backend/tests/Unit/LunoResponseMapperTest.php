<?php

namespace Tests\Unit;

use App\Services\MarketData\Exceptions\InvalidProviderResponseException;
use App\Services\MarketData\Providers\Luno\LunoResponseMapper;
use Tests\TestCase;

class LunoResponseMapperTest extends TestCase
{
    private LunoResponseMapper $mapper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mapper = new LunoResponseMapper();
    }

    public function test_it_maps_the_live_market_catalogue_and_preserves_pair_id(): void
    {
        $instruments = $this->mapper->mapMarkets([
            'markets' => [
                [
                    'market_id' => 'XBTMYR',
                    'base_currency' => 'XBT',
                    'counter_currency' => 'MYR',
                    'trading_status' => 'ACTIVE',
                    'min_volume' => '0.001',
                    'volume_scale' => 8,
                ],
                [
                    'market_id' => 'ETHMYR',
                    'base_currency' => 'ETH',
                    'counter_currency' => 'MYR',
                    'trading_status' => 'UNAVAILABLE',
                ],
            ],
        ]);

        $this->assertCount(2, $instruments);
        $this->assertSame('XBTMYR', $instruments[0]->providerSymbol);
        $this->assertSame('MYR', $instruments[0]->quoteCurrency);
        $this->assertTrue($instruments[0]->active);
        $this->assertFalse($instruments[1]->active);
        $this->assertSame('UNAVAILABLE', $instruments[1]->metadata['trading_status']);
    }

    public function test_it_maps_documented_durations_and_rejects_unknown_values(): void
    {
        $this->assertSame(60, $this->mapper->durationSeconds('1m'));
        $this->assertSame(604800, $this->mapper->durationSeconds('1w'));

        $this->expectException(InvalidProviderResponseException::class);
        $this->mapper->durationSeconds('2m');
    }

    public function test_it_maps_decimal_candles_and_sorts_oldest_first(): void
    {
        $candles = $this->mapper->mapCandles([
            'candles' => [
                [
                    'timestamp' => 1764475200000,
                    'open' => '250000.1234567890',
                    'high' => '251000.0000000000',
                    'low' => '249000.0000000000',
                    'close' => '250500.5000000000',
                    'volume' => '0.1234567890',
                ],
                [
                    'timestamp' => 1764471600000,
                    'open' => '249000',
                    'high' => '250000',
                    'low' => '248000',
                    'close' => '249500',
                    'volume' => null,
                ],
            ],
        ], 'XBTMYR', '1h');

        $this->assertSame('XBTMYR', $candles[0]->providerSymbol);
        $this->assertSame('250000.1234567890', $candles[1]->open);
        $this->assertSame('0.1234567890', $candles[1]->volume);
        $this->assertSame('2025-11-30', $candles[0]->timestamp->format('Y-m-d'));
    }

    public function test_it_rejects_invalid_candle_payload_fields(): void
    {
        $this->expectException(InvalidProviderResponseException::class);

        $this->mapper->mapCandles([
            'candles' => [
                [
                    'timestamp' => 'not-a-timestamp',
                    'open' => '250000',
                    'high' => '251000',
                    'low' => '249000',
                    'close' => '250500',
                    'volume' => '1',
                ],
            ],
        ], 'XBTMYR', '1h');
    }
}
