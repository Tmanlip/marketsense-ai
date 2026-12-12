<?php

namespace Tests\Unit;

use App\Services\MarketData\Exceptions\ProviderAuthenticationException;
use App\Services\MarketData\Exceptions\MoomooUnauthorizedException;
use App\Services\MarketData\Providers\Moomoo\MoomooClient;
use App\Services\MarketData\Providers\Moomoo\MoomooMarketDataProvider;
use App\Services\MarketData\Providers\Moomoo\MoomooResponseMapper;
use App\Services\MarketData\DTOs\CandleBatch;
use App\Services\MarketData\Providers\Moomoo\MoomooAuthService;
use App\Services\MarketData\Exceptions\InvalidProviderResponseException;
use Mockery;
use Tests\TestCase;

use App\Services\MarketData\DTOs\NormalizedCandle;
use App\Services\MarketData\Exceptions\ProviderUnavailableException;
use DateTimeImmutable;

class MoomooMarketDataProviderTest extends TestCase
{

    private function makeCandleBatch(array $candles, int $receivedCount): CandleBatch
    {
        return new CandleBatch(
            candles: $candles,
            receivedCount: $receivedCount,
            rejectedCount: 0,
        );
    }
    
    public function test_snapshot_is_not_part_of_the_initial_capability(): void
    {
        $provider = new MoomooMarketDataProvider(
            Mockery::mock(MoomooClient::class),
            new MoomooResponseMapper(),
            Mockery::mock(MoomooAuthService::class),
        );

        $capabilities = $provider->capabilities();

        $this->assertSame('Needs verification', $capabilities['real_time_quote']);
    }

    public function test_instrument_discovery_requires_an_authorized_access_token(): void
    {
        $authService = Mockery::mock(MoomooAuthService::class);

        $authService->shouldReceive('getValidAccessToken')
            ->once()
            ->with('default')
            ->andThrow(new ProviderAuthenticationException(
                'Moomoo authorization is unavailable. Reauthorization is required.'
            ));

        $provider = new MoomooMarketDataProvider(
            Mockery::mock(MoomooClient::class),
            new MoomooResponseMapper(),
            $authService,
        );

        $this->expectException(ProviderAuthenticationException::class);
        $provider->listInstruments(['keyword' => 'AAPL']);
    }

    public function test_instrument_search_refreshes_token_and_retries_after_401(): void
    {
        $authService = Mockery::mock(MoomooAuthService::class);

        $authService->shouldReceive('getValidAccessToken')
            ->once()
            ->with('default')
            ->andReturn('old-access-token');

        $authService->shouldReceive('refreshAccessTokenAfterUnauthorized')
            ->once()
            ->with('default', 'old-access-token')
            ->andReturn('new-access-token');

        $client = Mockery::mock(MoomooClient::class);

        $client->shouldReceive('searchQuote')
            ->once()
            ->with('AAPL', 10, 'old-access-token')
            ->andThrow(new MoomooUnauthorizedException('Token rejected.'));

        $client->shouldReceive('searchQuote')
            ->once()
            ->with('AAPL', 10, 'new-access-token')
            ->andReturn(['data' => []]);

        $mapper = Mockery::mock(MoomooResponseMapper::class);

        $mapper->shouldReceive('mapInstruments')
            ->once()
            ->with(['data' => []])
            ->andReturn([]);

        $provider = new MoomooMarketDataProvider(
            $client,
            $mapper,
            $authService,
        );

        $this->assertSame(
            [],
            $provider->listInstruments(['keyword' => 'AAPL'])
        );
    }

    public function test_instrument_search_does_not_retry_more_than_once(): void
    {
        $authService = Mockery::mock(MoomooAuthService::class);

        $authService->shouldReceive('getValidAccessToken')
            ->once()
            ->with('default')
            ->andReturn('old-access-token');

        $authService->shouldReceive('refreshAccessTokenAfterUnauthorized')
            ->once()
            ->with('default', 'old-access-token')
            ->andReturn('new-access-token');

        $client = Mockery::mock(MoomooClient::class);

        $client->shouldReceive('searchQuote')
            ->once()
            ->with('AAPL', 10, 'old-access-token')
            ->andThrow(new MoomooUnauthorizedException('Token rejected.'));

        $client->shouldReceive('searchQuote')
            ->once()
            ->with('AAPL', 10, 'new-access-token')
            ->andThrow(new MoomooUnauthorizedException('Token rejected again.'));

        $provider = new MoomooMarketDataProvider(
            $client,
            Mockery::mock(MoomooResponseMapper::class),
            $authService,
        );

        $this->expectException(MoomooUnauthorizedException::class);

        $provider->listInstruments(['keyword' => 'AAPL']);
    }

    public function test_instrument_search_does_not_refresh_after_403(): void
    {
        $authService = Mockery::mock(MoomooAuthService::class);

        $authService->shouldReceive('getValidAccessToken')
            ->once()
            ->with('default')
            ->andReturn('valid-access-token');

        $authService->shouldNotReceive('refreshAccessTokenAfterUnauthorized');

        $client = Mockery::mock(MoomooClient::class);

        $client->shouldReceive('searchQuote')
            ->once()
            ->with('AAPL', 10, 'valid-access-token')
            ->andThrow(new ProviderAuthenticationException(
                'Moomoo quote:read permission is unavailable.'
            ));

        $provider = new MoomooMarketDataProvider(
            $client,
            Mockery::mock(MoomooResponseMapper::class),
            $authService,
        );

        $this->expectException(ProviderAuthenticationException::class);

        $provider->listInstruments(['keyword' => 'AAPL']);
    }

    public function test_candle_history_retries_failed_page_after_401(): void
    {
        $parameters = [
            'ktype' => 1,
            'autype' => 1,
            'num' => 370,
            'extended_time' => 0,
            'pred_side' => 0,
            'end' => now()->format('Y-m-d'),
        ];

        $authService = Mockery::mock(MoomooAuthService::class);

        $authService->shouldReceive('getValidAccessToken')
            ->once()
            ->with('default')
            ->andReturn('old-access-token');

        $authService->shouldReceive('refreshAccessTokenAfterUnauthorized')
            ->once()
            ->with('default', 'old-access-token')
            ->andReturn('new-access-token');

        $client = Mockery::mock(MoomooClient::class);

        $client->shouldReceive('historyKline')
            ->once()
            ->with('US.AAPL', $parameters, 'old-access-token')
            ->andThrow(new MoomooUnauthorizedException('Token rejected.'));

        $client->shouldReceive('historyKline')
            ->once()
            ->with('US.AAPL', $parameters, 'new-access-token')
            ->andReturn(['data' => ['candles' => []]]);

        $mapper = Mockery::mock(MoomooResponseMapper::class);

        $mapper->shouldReceive('providerKlineType')
            ->once()
            ->with('1D')
            ->andReturn(1);

        $mapper->shouldReceive('mapCandleBatch')
            ->once()
            ->with(['data' => ['candles' => []]], 'US.AAPL', '1D')
            ->andReturn($this->makeCandleBatch([], 0));

        $mapper->shouldReceive('nextPage')
            ->once()
            ->with(['data' => ['candles' => []]])
            ->andReturn([
                'page_token' => null,
                'next_time' => null,
            ]);

        $provider = new MoomooMarketDataProvider(
            $client,
            $mapper,
            $authService,
        );

        $candles = $provider->getCandles('US.AAPL', '1D');

        $this->assertSame([], $candles);
    }

    private function makeCandle(int $timestamp): NormalizedCandle
    {
        return new NormalizedCandle(
            providerCode: 'moomoo',
            providerSymbol: 'US.AAPL',
            timeframe: '1D',
            timestamp: new DateTimeImmutable('@' . $timestamp),
            open: '100.00',
            high: '105.00',
            low: '95.00',
            close: '102.00',
            volume: '1000',
            isComplete: true,
        );
    }

    public function test_candle_history_retrieves_multiple_pages(): void
    {
        $authService = Mockery::mock(MoomooAuthService::class);
        $authService->shouldReceive('getValidAccessToken')
            ->twice()
            ->with('default')
            ->andReturn('valid-token');

        $client = Mockery::mock(MoomooClient::class);

        $firstPayload = ['page' => 1];
        $secondPayload = [
            'data' => [
                'items' => [
                    ['code' => 'HK.00005', 'name' => 'HSBC'],
                ],
            ],
            'pagination' => [
                'has_more' => false,
                'next_key' => '',
            ],
        ];

        $client->shouldReceive('historyKline')
            ->once()
            ->with('US.AAPL', Mockery::on(
                fn ($parameters) => !isset($parameters['page_token'])
            ), 'valid-token')
            ->andReturn($firstPayload);

        $client->shouldReceive('historyKline')
            ->once()
            ->with('US.AAPL', Mockery::on(
                fn ($parameters) => $parameters['page_token'] === 'page-2'
            ), 'valid-token')
            ->andReturn($secondPayload);

        $mapper = Mockery::mock(MoomooResponseMapper::class);

        $mapper->shouldReceive('providerKlineType')
            ->once()
            ->with('1D')
            ->andReturn(1);

        $mapper->shouldReceive('mapCandleBatch')
            ->once()
            ->with($firstPayload, 'US.AAPL', '1D')
            ->andReturn($this->makeCandleBatch(
                [$this->makeCandle(1735689600)],
                1
            ));

        $mapper->shouldReceive('mapCandleBatch')
            ->once()
            ->with($secondPayload, 'US.AAPL', '1D')
            ->andReturn($this->makeCandleBatch(
                [$this->makeCandle(1735776000)],
                1
            ));

        $mapper->shouldReceive('nextPage')
            ->once()
            ->with($firstPayload)
            ->andReturn([
                'page_token' => 'page-2',
                'next_time' => null,
            ]);

        $mapper->shouldReceive('nextPage')
            ->once()
            ->with($secondPayload)
            ->andReturn([
                'page_token' => null,
                'next_time' => null,
            ]);

        $provider = new MoomooMarketDataProvider(
            $client,
            $mapper,
            $authService,
        );

        $candles = $provider->getCandles('US.AAPL', '1D');

        $this->assertCount(2, $candles);
    }

    public function test_candle_history_can_complete_exactly_100_pages(): void
    {
        $authService = Mockery::mock(MoomooAuthService::class);
        $authService->shouldReceive('getValidAccessToken')
            ->times(100)
            ->with('default')
            ->andReturn('valid-token');

        $client = Mockery::mock(MoomooClient::class);
        $client->shouldReceive('historyKline')
            ->times(100)
            ->andReturn(['data' => []]);

        $mapper = Mockery::mock(MoomooResponseMapper::class);
        $mapper->shouldReceive('providerKlineType')
            ->once()
            ->with('1D')
            ->andReturn(1);

        $mapper->shouldReceive('mapCandleBatch')
            ->times(100)
            ->andReturnUsing(fn () => $this->makeCandleBatch(
                [$this->makeCandle(1735689600)],
                1
            ));

        $mapper->shouldReceive('nextPage')
            ->times(100)
            ->andReturnUsing(function () {
                static $page = 0;
                $page++;

                return [
                    'page_token' => $page < 100 ? 'page-' . ($page + 1) : null,
                    'next_time' => null,
                ];
            });

        $provider = new MoomooMarketDataProvider(
            $client,
            $mapper,
            $authService,
        );

        $candles = $provider->getCandles('US.AAPL', '1D');

        $this->assertCount(1, $candles);
    }

    public function test_candle_history_throws_when_page_100_has_more_data(): void
    {
        $authService = Mockery::mock(MoomooAuthService::class);
        $authService->shouldReceive('getValidAccessToken')
            ->times(100)
            ->with('default')
            ->andReturn('valid-token');

        $client = Mockery::mock(MoomooClient::class);
        $client->shouldReceive('historyKline')
            ->times(100)
            ->andReturn(['data' => []]);

        $mapper = Mockery::mock(MoomooResponseMapper::class);
        $mapper->shouldReceive('providerKlineType')
            ->once()
            ->with('1D')
            ->andReturn(1);

        $mapper->shouldReceive('mapCandleBatch')
            ->times(100)
            ->andReturnUsing(fn () => $this->makeCandleBatch(
                [$this->makeCandle(1735689600)],
                1
            ));

        $mapper->shouldReceive('nextPage')
            ->times(100)
            ->andReturnUsing(function () {
                static $page = 0;
                $page++;

                return [
                    'page_token' => 'page-' . ($page + 1),
                    'next_time' => null,
                ];
            });

        $provider = new MoomooMarketDataProvider(
            $client,
            $mapper,
            $authService,
        );

        $this->expectException(ProviderUnavailableException::class);
        $this->expectExceptionMessage('exceeded the maximum of 100 pages');

        $provider->getCandles('US.AAPL', '1D');
    }

    public function test_candle_history_rejects_repeated_page_token(): void
    {
        $authService = Mockery::mock(MoomooAuthService::class);
        $authService->shouldReceive('getValidAccessToken')
            ->twice()
            ->with('default')
            ->andReturn('valid-token');

        $client = Mockery::mock(MoomooClient::class);
        $client->shouldReceive('historyKline')
            ->twice()
            ->andReturn(['data' => []]);

        $mapper = Mockery::mock(MoomooResponseMapper::class);
        $mapper->shouldReceive('providerKlineType')
            ->once()
            ->with('1D')
            ->andReturn(1);

        $mapper->shouldReceive('mapCandleBatch')
            ->twice()
            ->andReturnUsing(fn () => $this->makeCandleBatch(
                [$this->makeCandle(1735689600)],
                1
            ));

        $mapper->shouldReceive('nextPage')
            ->twice()
            ->andReturn([
                'page_token' => 'repeated-token',
                'next_time' => null,
            ]);

        $provider = new MoomooMarketDataProvider(
            $client,
            $mapper,
            $authService,
        );

        $this->expectException(ProviderUnavailableException::class);
        $this->expectExceptionMessage('pagination made no progress');

        $provider->getCandles('US.AAPL', '1D');
    }

    public function test_market_discovery_retrieves_multiple_stock_screen_pages(): void
    {
        $authService = Mockery::mock(MoomooAuthService::class);

        $authService->shouldReceive('getValidAccessToken')
            ->twice()
            ->with('default')
            ->andReturn('valid-token');

        $client = Mockery::mock(MoomooClient::class);

        $firstPayload = [
            'data' => [
                'items' => [
                    ['code' => 'HK.00700', 'name' => 'TENCENT'],
                ],
            ],
            'pagination' => [
                'has_more' => true,
                'next_key' => '5',
            ],
        ];

        $secondPayload = [
            'data' => [
                'items' => [
                    ['code' => 'HK.00005', 'name' => 'HSBC'],
                ],
            ],
            'pagination' => [
                'has_more' => false,
                'next_key' => '',
            ],
        ];

        $client->shouldReceive('stockScreen')
            ->once()
            ->with(
                Mockery::on(fn ($parameters) =>
                    $parameters['screen_queries'][0]['simple_field_query']
                        ['screen_value_list'] === [1]
                    && $parameters['limit'] === 300
                    && $parameters['next_key'] === ''
                ),
                'valid-token',
            )
            ->andReturn($firstPayload);

        $client->shouldReceive('stockScreen')
            ->once()
            ->with(
                Mockery::on(fn ($parameters) =>
                    $parameters['next_key'] === '5'
                ),
                'valid-token',
            )
            ->andReturn($secondPayload);

        $provider = new MoomooMarketDataProvider(
            $client,
            new MoomooResponseMapper(),
            $authService,
        );

        $instruments = $provider->listMarketInstruments('HK');

        $this->assertCount(2, $instruments);
        $this->assertSame('HK.00700', $instruments[0]->providerSymbol);
        $this->assertSame('HK.00005', $instruments[1]->providerSymbol);
    }

    public function test_market_discovery_rejects_repeated_stock_screen_cursor(): void
    {
        $authService = Mockery::mock(MoomooAuthService::class);

        $authService->shouldReceive('getValidAccessToken')
            ->twice()
            ->with('default')
            ->andReturn('valid-token');

        $client = Mockery::mock(MoomooClient::class);

        $payload = [
            'data' => [
                'items' => [
                    ['code' => 'HK.00700', 'name' => 'TENCENT'],
                ],
            ],
            'pagination' => [
                'has_more' => true,
                'next_key' => '5',
            ],
        ];

        $client->shouldReceive('stockScreen')
            ->twice()
            ->andReturn($payload);

        $provider = new MoomooMarketDataProvider(
            $client,
            new MoomooResponseMapper(),
            $authService,
        );

        $this->expectException(ProviderUnavailableException::class);
        $this->expectExceptionMessage('pagination made no progress');

        $provider->listMarketInstruments('HK');
    }

    public function test_market_discovery_rejects_missing_pagination_metadata(): void
    {
        $authService = Mockery::mock(MoomooAuthService::class);

        $authService->shouldReceive('getValidAccessToken')
            ->once()
            ->with('default')
            ->andReturn('valid-token');

        $client = Mockery::mock(MoomooClient::class);

        $client->shouldReceive('stockScreen')
            ->once()
            ->andReturn([
                'data' => [
                    'items' => [
                        ['code' => 'HK.00700', 'name' => 'TENCENT'],
                    ],
                ],
            ]);

        $provider = new MoomooMarketDataProvider(
            $client,
            new MoomooResponseMapper(),
            $authService,
        );

        $this->expectException(InvalidProviderResponseException::class);

        $provider->listMarketInstruments('HK');
    }

    public function test_etf_discovery_retrieves_multiple_offset_pages(): void
    {
        $authService = Mockery::mock(MoomooAuthService::class);

        $authService->shouldReceive('getValidAccessToken')
            ->twice()
            ->with('default')
            ->andReturn('valid-token');

        $client = Mockery::mock(MoomooClient::class);

        $firstPayload = [
            'data' => [
                'total' => 3,
                'items' => [
                    ['code' => 'US.SPY', 'name' => 'SPDR S&P 500 ETF'],
                    ['code' => 'US.QQQ', 'name' => 'Invesco QQQ ETF'],
                ],
            ],
            'pagination' => ['completed' => false],
        ];

        $secondPayload = [
            'data' => [
                'total' => 3,
                'items' => [
                    ['code' => 'US.IWM', 'name' => 'iShares Russell 2000 ETF'],
                ],
            ],
            'pagination' => ['completed' => true],
        ];

        $client->shouldReceive('etfScreen')
            ->once()
            ->with([
                'market' => 'US',
                'offset' => 0,
                'limit' => 2,
            ], 'valid-token')
            ->andReturn($firstPayload);

        $client->shouldReceive('etfScreen')
            ->once()
            ->with([
                'market' => 'US',
                'offset' => 2,
                'limit' => 2,
            ], 'valid-token')
            ->andReturn($secondPayload);

        $provider = new MoomooMarketDataProvider(
            $client,
            new MoomooResponseMapper(),
            $authService,
        );

        $instruments = $provider->listEtfInstruments('US', 2);

        $this->assertCount(3, $instruments);
        $this->assertSame('US.SPY', $instruments[0]->providerSymbol);
        $this->assertSame('US.QQQ', $instruments[1]->providerSymbol);
        $this->assertSame('US.IWM', $instruments[2]->providerSymbol);
        $this->assertSame('etf', $instruments[0]->instrumentType);
    }

    public function test_etf_discovery_rejects_repeated_pages(): void
    {
        $authService = Mockery::mock(MoomooAuthService::class);

        $authService->shouldReceive('getValidAccessToken')
            ->twice()
            ->with('default')
            ->andReturn('valid-token');

        $client = Mockery::mock(MoomooClient::class);

        $payload = [
            'data' => [
                'total' => 2,
                'items' => [
                    ['code' => 'US.SPY', 'name' => 'SPDR S&P 500 ETF'],
                ],
            ],
            'pagination' => ['completed' => false],
        ];

        $client->shouldReceive('etfScreen')
            ->twice()
            ->andReturn($payload);

        $provider = new MoomooMarketDataProvider(
            $client,
            new MoomooResponseMapper(),
            $authService,
        );

        $this->expectException(ProviderUnavailableException::class);
        $this->expectExceptionMessage('repeated a page');

        $provider->listEtfInstruments('US', 1);
    }

    public function test_etf_discovery_rejects_missing_pagination_metadata(): void
    {
        $authService = Mockery::mock(MoomooAuthService::class);

        $authService->shouldReceive('getValidAccessToken')
            ->once()
            ->with('default')
            ->andReturn('valid-token');

        $client = Mockery::mock(MoomooClient::class);

        $client->shouldReceive('etfScreen')
            ->once()
            ->andReturn([
                'data' => [
                    'total' => 2,
                    'items' => [
                        ['code' => 'US.SPY', 'name' => 'SPDR S&P 500 ETF'],
                    ],
                ],
            ]);

        $provider = new MoomooMarketDataProvider(
            $client,
            new MoomooResponseMapper(),
            $authService,
        );

        $this->expectException(InvalidProviderResponseException::class);
        $this->expectExceptionMessage(
            'omitted pagination metadata before the final page'
        );

        $provider->listEtfInstruments('US');
    }

    public function test_etf_discovery_accepts_final_page_without_completion_metadata(): void
    {
        $authService = Mockery::mock(MoomooAuthService::class);

        $authService->shouldReceive('getValidAccessToken')
            ->twice()
            ->with('default')
            ->andReturn('valid-token');

        $client = Mockery::mock(MoomooClient::class);

        $firstItems = array_map(
            fn ($number) => [
                'code' => 'US.ETF' . str_pad((string) $number, 4, '0', STR_PAD_LEFT),
                'name' => 'ETF ' . $number,
            ],
            range(1, 500),
        );

        $secondItems = array_map(
            fn ($number) => [
                'code' => 'US.ETF' . str_pad((string) $number, 4, '0', STR_PAD_LEFT),
                'name' => 'ETF ' . $number,
            ],
            range(501, 751),
        );

        $firstPayload = [
            'data' => [
                'total' => 751,
                'items' => $firstItems,
            ],
            'pagination' => [
                'completed' => false,
            ],
        ];

        // Simulate Moomoo's final response omitting pagination metadata.
        $secondPayload = [
            'data' => [
                'total' => 751,
                'items' => $secondItems,
            ],
        ];

        $client->shouldReceive('etfScreen')
            ->once()
            ->with([
                'market' => 'US',
                'offset' => 0,
                'limit' => 500,
            ], 'valid-token')
            ->andReturn($firstPayload);

        $client->shouldReceive('etfScreen')
            ->once()
            ->with([
                'market' => 'US',
                'offset' => 500,
                'limit' => 500,
            ], 'valid-token')
            ->andReturn($secondPayload);

        $provider = new MoomooMarketDataProvider(
            $client,
            new MoomooResponseMapper(),
            $authService,
        );

        $instruments = $provider->listEtfInstruments('US', 500);

        $this->assertCount(751, $instruments);
        $this->assertSame('US.ETF0001', $instruments[0]->providerSymbol);
        $this->assertSame('US.ETF0751', $instruments[750]->providerSymbol);
    }

}
