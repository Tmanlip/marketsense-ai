<?php

namespace Tests\Unit;

use App\Services\MarketData\Exceptions\InvalidProviderResponseException;
use App\Services\MarketData\Providers\Moomoo\MoomooResponseMapper;
use PHPUnit\Framework\TestCase;

class MoomooResponseMapperTest extends TestCase
{
    private MoomooResponseMapper $mapper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mapper = new MoomooResponseMapper();
    }

    public function test_it_maps_moomoo_instrument_search_rows(): void
    {
        $instruments = $this->mapper->mapInstruments([
            'data' => [
                [
                    'market' => 'US',
                    'code' => 'US.AAPL',
                    'name' => 'Apple Inc.',
                    'stock_id' => 123,
                    'security_type' => 'STOCK',
                ],
            ],
        ]);

        $this->assertCount(1, $instruments);
        $this->assertSame('US.AAPL', $instruments[0]->providerSymbol);
        $this->assertSame('Apple Inc.', $instruments[0]->name);
        $this->assertSame('stock', $instruments[0]->instrumentType);
        $this->assertSame(123, $instruments[0]->metadata['stock_id']);
    }

    public function test_it_rejects_missing_instrument_identity_fields(): void
    {
        $this->expectException(InvalidProviderResponseException::class);

        $this->mapper->mapInstruments([
            'data' => [['market' => 'US', 'code' => 'US.AAPL']],
        ]);
    }

    public function test_it_maps_verified_ktype_values(): void
    {
        $this->assertSame(1, $this->mapper->providerKlineType('1m'));
        $this->assertSame(6, $this->mapper->providerKlineType('5m'));
        $this->assertSame(9, $this->mapper->providerKlineType('1h'));
        $this->assertSame(14, $this->mapper->providerKlineType('2h'));
        $this->assertSame(2, $this->mapper->providerKlineType('1d'));
        $this->assertSame(3, $this->mapper->providerKlineType('1w'));
        $this->assertSame(4, $this->mapper->providerKlineType('1mo'));
    }

    public function test_it_rejects_an_unmapped_ktype(): void
    {
        $this->expectException(InvalidProviderResponseException::class);
        $this->mapper->providerKlineType('3d');
    }

    public function test_it_maps_next_time_pagination(): void
    {
        $page = $this->mapper->nextPage([
            'pagination' => [
                'next_time' => 1764475200,
            ],
        ]);

        $this->assertSame(1764475200, $page['next_time']);
        $this->assertNull($page['page_token']);
    }

    public function test_it_maps_page_token_pagination(): void
    {
        $page = $this->mapper->nextPage([
            'data' => [
                'pagination' => [
                    'next_page_token' => 'ab12cd34',
                ],
            ],
        ]);

        $this->assertNull($page['next_time']);
        $this->assertSame('ab12cd34', $page['page_token']);
    }

    public function test_it_rejects_missing_kline_rows(): void
    {
        $this->expectException(InvalidProviderResponseException::class);

        $this->mapper->mapCandles(
            ['data' => []],
            'US.AAPL',
            '1h',
        );
    }

    public function test_it_maps_actual_moomoo_search_response_fields(): void
    {
        $instruments = $this->mapper->mapInstruments([
            'data' => [
                [
                    'market' => 'BMS',
                    'code' => 'BMS.1155',
                    'name' => 'MAYBANK',
                    'sc_name' => '马来亚银行',
                    'tc_name' => '馬來亞銀行',
                    'stock_id' => 83893613193641,
                    'sec_type' => 'STOCK',
                ],
            ],
        ]);

        $this->assertCount(1, $instruments);
        $this->assertSame('BMS.1155', $instruments[0]->providerSymbol);
        $this->assertSame('BMS', $instruments[0]->market);
        $this->assertSame('stock', $instruments[0]->instrumentType);
        $this->assertSame('马来亚银行', $instruments[0]->metadata['sc_name']);
        $this->assertSame('馬來亞銀行', $instruments[0]->metadata['tc_name']);
        $this->assertNull($instruments[0]->quoteCurrency);
    }

    public function test_it_maps_moomoo_hong_kong_instrument_response(): void
    {
        $instruments = $this->mapper->mapInstruments([
            'data' => [
                [
                    'market' => 'HK',
                    'code' => 'HK.00700',
                    'name' => 'TENCENT',
                    'stock_id' => 54047868453564,
                    'sec_type' => 'STOCK',
                ],
            ],
        ]);

        $this->assertCount(1, $instruments);
        $this->assertSame('HK.00700', $instruments[0]->providerSymbol);
        $this->assertSame('HK', $instruments[0]->market);
        $this->assertSame('stock', $instruments[0]->instrumentType);
    }

    public function test_it_maps_empty_security_type_as_unknown(): void
    {
        $instruments = $this->mapper->mapInstruments([
            'data' => [
                [
                    'market' => 'PP',
                    'code' => 'PP.AAPL-USDC',
                    'name' => 'Apple PERP',
                    'stock_id' => 88537463839756,
                    'sec_type' => '',
                ],
            ],
        ]);

        $this->assertCount(1, $instruments);
        $this->assertSame('PP.AAPL-USDC', $instruments[0]->providerSymbol);
        $this->assertSame('PP', $instruments[0]->market);
        $this->assertSame('unknown', $instruments[0]->instrumentType);
    }

    public function test_it_maps_stock_screen_instruments(): void
    {
        $instruments = $this->mapper->mapStockScreenInstruments([
            'data' => [
                'items' => [
                    [
                        'code' => 'BMS.0486',
                        'name' => 'EMITS',
                        'sc_name' => 'EMITS SC',
                        'tc_name' => 'EMITS TC',
                        'results' => null,
                    ],
                    [
                        'code' => 'HK.00700',
                        'name' => 'TENCENT',
                        'sc_name' => '腾讯控股',
                        'tc_name' => '騰訊控股',
                        'results' => null,
                    ],
                ],
            ],
        ]);

        $this->assertCount(2, $instruments);

        $this->assertSame('BMS.0486', $instruments[0]->providerSymbol);
        $this->assertSame('BMS', $instruments[0]->market);
        $this->assertSame('unknown', $instruments[0]->instrumentType);
        $this->assertSame('stock_screen', $instruments[0]->metadata['discovery_source']);

        $this->assertSame('HK.00700', $instruments[1]->providerSymbol);
        $this->assertSame('HK', $instruments[1]->market);
        $this->assertSame('腾讯控股', $instruments[1]->metadata['sc_name']);
        $this->assertSame('騰訊控股', $instruments[1]->metadata['tc_name']);

        $this->assertNull($instruments[0]->quoteCurrency);
    }

    public function test_it_rejects_invalid_stock_screen_rows(): void
    {
        $this->expectException(InvalidProviderResponseException::class);

        $this->mapper->mapStockScreenInstruments([
            'data' => [
                'items' => [
                    ['code' => 'BMS.0486'],
                ],
            ],
        ]);
    }

    public function test_it_maps_etf_screen_instruments(): void
    {
        $instruments = $this->mapper->mapEtfScreenInstruments([
            'data' => [
                'total' => 2,
                'items' => [
                    [
                        'code' => 'US.SPY',
                        'name' => 'SPDR S&P 500 ETF',
                        'values' => [],
                    ],
                    [
                        'code' => 'HK.02800',
                        'name' => 'TRACKER FUND OF HONG KONG',
                        'values' => [],
                    ],
                ],
                'pagination' => [
                    'completed' => true,
                ],
            ],
        ]);

        $this->assertCount(2, $instruments);

        $this->assertSame('US.SPY', $instruments[0]->providerSymbol);
        $this->assertSame('US', $instruments[0]->market);
        $this->assertSame('SPDR S&P 500 ETF', $instruments[0]->name);
        $this->assertSame('etf', $instruments[0]->instrumentType);
        $this->assertSame('etf_screen', $instruments[0]->metadata['discovery_source']);

        $this->assertSame('HK.02800', $instruments[1]->providerSymbol);
        $this->assertSame('HK', $instruments[1]->market);

        $this->assertNull($instruments[0]->quoteCurrency);
    }

    public function test_it_rejects_invalid_etf_screen_rows(): void
    {
        $this->expectException(InvalidProviderResponseException::class);

        $this->mapper->mapEtfScreenInstruments([
            'data' => [
                'items' => [
                    [
                        'code' => 'US.SPY',
                        // Missing ETF name
                    ],
                ],
            ],
        ]);
    }

}
