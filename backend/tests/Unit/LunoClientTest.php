<?php

namespace Tests\Unit;

use App\Services\MarketData\Exceptions\ProviderAuthenticationException;
use App\Services\MarketData\Exceptions\ProviderRateLimitException;
use App\Services\MarketData\Providers\Luno\LunoClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LunoClientTest extends TestCase
{
    protected function tearDown(): void
    {
        Http::preventStrayRequests();
        parent::tearDown();
    }

    public function test_public_market_catalogue_request_has_no_basic_auth(): void
    {
        config([
            'services.luno.base_url' => 'https://api.luno.com',
            'services.luno.auth_enabled' => false,
        ]);

        Http::fake([
            'https://api.luno.com/api/exchange/1/markets*' => Http::response([
                'markets' => [],
            ], 200),
        ]);

        $payload = app(LunoClient::class)->getMarkets();

        $this->assertSame([], $payload['markets']);
        Http::assertSent(function (Request $request) {
            return str_contains($request->url(), '/api/exchange/1/markets')
                && !$request->hasHeader('Authorization');
        });
    }

    public function test_auth_disabled_reports_a_401_clearly(): void
    {
        config([
            'services.luno.base_url' => 'https://api.luno.com',
            'services.luno.auth_enabled' => false,
        ]);

        Http::fake([
            'https://api.luno.com/api/exchange/1/candles*' => Http::response([], 401),
        ]);

        $this->expectException(ProviderAuthenticationException::class);

        app(LunoClient::class)->getCandles('XBTMYR', 1764471600000, 3600);
    }

    public function test_basic_auth_is_used_only_when_enabled_and_configured(): void
    {
        config([
            'services.luno.base_url' => 'https://api.luno.com',
            'services.luno.auth_enabled' => true,
            'services.luno.api_key_id' => 'test-key-id',
            'services.luno.api_key_secret' => 'test-key-secret',
        ]);

        Http::fake([
            'https://api.luno.com/api/exchange/1/candles*' => Http::response([], 200),
        ]);

        app(LunoClient::class)->getCandles('XBTMYR', 1764471600000, 3600);

        Http::assertSent(function (Request $request) {
            return $request->hasHeader('Authorization', 'Basic dGVzdC1rZXktaWQ6dGVzdC1rZXktc2VjcmV0');
        });
    }

    public function test_429_is_retried_with_bounded_backoff(): void
    {
        config([
            'services.luno.base_url' => 'https://api.luno.com',
            'services.luno.auth_enabled' => false,
        ]);

        Http::fake([
            'https://api.luno.com/api/exchange/1/candles*' => Http::sequence()
                ->push([], 429)
                ->push([], 429)
                ->push(['candles' => []], 200),
        ]);

        $payload = app(LunoClient::class)->getCandles('XBTMYR', 1764471600000, 3600);

        $this->assertSame([], $payload);
        $this->assertCount(3, Http::recorded());
    }

    public function test_repeated_429_throws_a_rate_limit_exception(): void
    {
        config([
            'services.luno.base_url' => 'https://api.luno.com',
            'services.luno.auth_enabled' => false,
        ]);

        Http::fake([
            'https://api.luno.com/api/exchange/1/candles*' => Http::response([], 429),
        ]);

        $this->expectException(ProviderRateLimitException::class);

        app(LunoClient::class)->getCandles('XBTMYR', 1764471600000, 3600);
    }
}
