<?php

namespace Tests\Unit;

use App\Services\MarketData\Exceptions\ProviderAuthenticationException;
use App\Services\MarketData\Exceptions\ProviderRateLimitException;
use App\Services\MarketData\Providers\Moomoo\MoomooClient;
use App\Services\MarketData\Exceptions\MoomooUnauthorizedException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use App\Services\MarketData\Exceptions\InvalidProviderResponseException;
use App\Services\MarketData\Exceptions\ProviderUnavailableException;

class MoomooClientTest extends TestCase
{
    protected function tearDown(): void
    {
        Http::preventStrayRequests();
        parent::tearDown();
    }

    public function test_instrument_search_uses_quote_read_bearer_token(): void
    {
        config(['services.moomoo.base_url' => 'https://webapi.moomoo.com']);

        Http::fake([
            'https://webapi.moomoo.com/api/v1.0/quote/search-quote*' => Http::response([
                'data' => [],
            ], 200),
        ]);

        app(MoomooClient::class)->searchQuote('AAPL', 10, 'test-token');

        Http::assertSent(function (Request $request) {
            return str_contains($request->url(), '/search-quote')
                && $request->hasHeader('Authorization', 'Bearer test-token');
        });
    }

    public function test_history_request_never_exceeds_370_bars(): void
    {
        Http::fake([
            'https://webapi.moomoo.com/api/v1.0/quote/*/history-kline*' => Http::response([
                'data' => ['candles' => []],
            ], 200),
        ]);

        $payload = app(MoomooClient::class)->historyKline(
            'US.AAPL',
            ['ktype' => 1, 'num' => 370],
            'test-token',
        );

        $this->assertSame([], $payload['data']['candles']);
    }

    public function test_history_request_rejects_more_than_370_bars(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(MoomooClient::class)->historyKline(
            'US.AAPL',
            ['ktype' => 1, 'num' => 371],
            'test-token',
        );
    }

    public function test_401_reports_authorization_required(): void
    {
        Http::fake([
            'https://webapi.moomoo.com/api/v1.0/quote/search-quote*' => Http::response([], 401),
        ]);

        $this->expectException(ProviderAuthenticationException::class);

        app(MoomooClient::class)->searchQuote('AAPL', 10, 'test-token');
    }

    public function test_429_is_reported_as_a_provider_rate_limit(): void
    {
        Http::fake([
            'https://webapi.moomoo.com/api/v1.0/quote/search-quote*' => Http::response([], 429),
        ]);

        $this->expectException(ProviderRateLimitException::class);

        app(MoomooClient::class)->searchQuote('AAPL', 10, 'test-token');
    }

    public function test_401_throws_specific_unauthorized_exception(): void
    {
        Http::fake([
            'https://webapi.moomoo.com/api/v1.0/quote/search-quote*'
                => Http::response([], 401),
        ]);

        $this->expectException(MoomooUnauthorizedException::class);

        app(MoomooClient::class)->searchQuote('AAPL', 10, 'test-token');
    }

    public function test_403_does_not_get_classified_as_expired_token(): void
    {
        Http::fake([
            'https://webapi.moomoo.com/api/v1.0/quote/search-quote*'
                => Http::response([], 403),
        ]);

        try {
            app(MoomooClient::class)->searchQuote('AAPL', 10, 'test-token');
            $this->fail('Expected an authentication exception.');
        } catch (MoomooUnauthorizedException $exception) {
            $this->fail('A 403 must not be classified as an expired token.');
        } catch (ProviderAuthenticationException $exception) {
            $this->assertSame(
                'Moomoo quote:read permission is unavailable.',
                $exception->getMessage()
            );
        }
    }

    public function test_stock_screen_uses_post_with_quote_read_bearer_token(): void
    {
        config(['services.moomoo.base_url' => 'https://webapi.moomoo.com']);

        $payload = [
            'screen_queries' => [
                ['simple_field_query' => ['test' => true]],
            ],
            'limit' => 300,
            'next_key' => '',
        ];

        Http::fake([
            'https://webapi.moomoo.com/api/v1.0/quote/stock-screen'
                => Http::response([
                    'ret_code' => 0,
                    'ret_msg' => 'success',
                    'data' => ['items' => []],
                ], 200),
        ]);

        app(MoomooClient::class)->stockScreen($payload, 'test-token');

        Http::assertSent(function (Request $request) use ($payload) {
            return $request->method() === 'POST'
                && str_contains($request->url(), '/quote/stock-screen')
                && $request->hasHeader('Authorization', 'Bearer test-token')
                && $request->data() === $payload;
        });
    }

    public function test_stock_screen_rejects_limit_above_300(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(MoomooClient::class)->stockScreen([
            'screen_queries' => [
                ['simple_field_query' => ['test' => true]],
            ],
            'limit' => 301,
        ], 'test-token');
    }

    public function test_stock_screen_rejects_permission_denied_business_response(): void
    {
        Http::fake([
            'https://webapi.moomoo.com/api/v1.0/quote/stock-screen'
                => Http::response([
                    'ret_code' => -9,
                    'ret_msg' => 'permission denied',
                ], 200),
        ]);

        $this->expectException(ProviderAuthenticationException::class);

        app(MoomooClient::class)->stockScreen([
            'screen_queries' => [
                ['simple_field_query' => ['test' => true]],
            ],
        ], 'test-token');
    }

    public function test_stock_screen_rejects_rate_limited_business_response(): void
    {
        Http::fake([
            'https://webapi.moomoo.com/api/v1.0/quote/stock-screen'
                => Http::response([
                    'ret_code' => -11,
                    'ret_msg' => 'rate limited',
                ], 200),
        ]);

        $this->expectException(ProviderRateLimitException::class);

        app(MoomooClient::class)->stockScreen([
            'screen_queries' => [
                ['simple_field_query' => ['test' => true]],
            ],
        ], 'test-token');
    }

    public function test_stock_screen_rejects_invalid_parameter_business_response(): void
    {
        Http::fake([
            'https://webapi.moomoo.com/api/v1.0/quote/stock-screen'
                => Http::response([
                    'ret_code' => -3,
                    'ret_msg' => 'invalid parameter',
                ], 200),
        ]);

        $this->expectException(InvalidProviderResponseException::class);

        app(MoomooClient::class)->stockScreen([
            'screen_queries' => [
                ['simple_field_query' => ['test' => true]],
            ],
        ], 'test-token');
    }

    public function test_stock_screen_rejects_no_data_business_response(): void
    {
        Http::fake([
            'https://webapi.moomoo.com/api/v1.0/quote/stock-screen'
                => Http::response([
                    'ret_code' => -10,
                    'ret_msg' => 'no data',
                ], 200),
        ]);

        $this->expectException(ProviderUnavailableException::class);

        app(MoomooClient::class)->stockScreen([
            'screen_queries' => [
                ['simple_field_query' => ['test' => true]],
            ],
        ], 'test-token');
    }

    public function test_stock_screen_rejects_missing_business_return_code(): void
    {
        Http::fake([
            'https://webapi.moomoo.com/api/v1.0/quote/stock-screen'
                => Http::response([
                    'data' => ['items' => []],
                ], 200),
        ]);

        $this->expectException(InvalidProviderResponseException::class);

        app(MoomooClient::class)->stockScreen([
            'screen_queries' => [
                ['simple_field_query' => ['test' => true]],
            ],
        ], 'test-token');
    }

    public function test_etf_screen_uses_post_with_quote_read_bearer_token(): void
    {
        config(['services.moomoo.base_url' => 'https://webapi.moomoo.com']);

        $payload = [
            'market' => 'MY',
            'offset' => 0,
            'limit' => 500,
        ];

        Http::fake([
            'https://webapi.moomoo.com/api/v1.0/quote/etf-screen'
                => Http::response([
                    'ret_code' => 0,
                    'ret_msg' => 'success',
                    'data' => [
                        'total' => 1,
                        'items' => [
                            [
                                'code' => 'MY.XXXX',
                                'name' => 'Example ETF',
                                'values' => [],
                            ],
                        ],
                        'pagination' => ['completed' => true],
                    ],
                ], 200),
        ]);

        app(MoomooClient::class)->etfScreen($payload, 'test-token');

        Http::assertSent(function (Request $request) use ($payload) {
            return $request->method() === 'POST'
                && str_contains($request->url(), '/quote/etf-screen')
                && $request->hasHeader('Authorization', 'Bearer test-token')
                && $request->data() === $payload;
        });
    }

    public function test_etf_screen_rejects_unsupported_market(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(MoomooClient::class)->etfScreen([
            'market' => 'BMS',
        ], 'test-token');
    }

    public function test_etf_screen_rejects_invalid_pagination_parameters(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(MoomooClient::class)->etfScreen([
            'market' => 'MY',
            'offset' => -1,
            'limit' => 500,
        ], 'test-token');
    }

    public function test_etf_screen_rejects_permission_denied_business_response(): void
    {
        Http::fake([
            'https://webapi.moomoo.com/api/v1.0/quote/etf-screen'
                => Http::response([
                    'ret_code' => -9,
                    'ret_msg' => 'permission denied',
                ], 200),
        ]);

        $this->expectException(ProviderAuthenticationException::class);

        app(MoomooClient::class)->etfScreen([
            'market' => 'MY',
        ], 'test-token');
    }

}
