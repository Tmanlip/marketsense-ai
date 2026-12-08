<?php

namespace Tests\Unit;

use App\Services\MarketData\Providers\Luno\LunoClient;
use App\Services\MarketData\Providers\Luno\LunoMarketDataProvider;
use App\Services\MarketData\Providers\Luno\LunoResponseMapper;
use DateTimeImmutable;
use Mockery;
use Tests\TestCase;

class LunoMarketDataProviderTest extends TestCase
{
    public function test_it_rejects_an_unknown_duration_before_requesting_luno(): void
    {
        $client = Mockery::mock(LunoClient::class);
        $client->shouldNotReceive('getCandles');

        $provider = new LunoMarketDataProvider(
            $client,
            new LunoResponseMapper(),
        );

        $this->expectException(\App\Services\MarketData\Exceptions\InvalidProviderResponseException::class);
        $provider->getCandles(
            'XBTMYR',
            '2m',
            new DateTimeImmutable('2026-11-29T00:00:00Z'),
        );
    }

    public function test_it_advances_since_after_a_full_1000_candle_page(): void
    {
        $firstTimestamp = 1764460800000;
        $firstPage = [];
        for ($index = 0; $index < 1000; $index++) {
            $firstPage[] = [
                'timestamp' => $firstTimestamp + ($index * 3600 * 1000),
                'open' => '250000',
                'high' => '251000',
                'low' => '249000',
                'close' => '250500',
                'volume' => '1',
            ];
        }

        $secondTimestamp = $firstTimestamp + (1000 * 3600 * 1000);
        $secondPage = [[
            'timestamp' => $secondTimestamp,
            'open' => '250500',
            'high' => '251500',
            'low' => '250000',
            'close' => '251000',
            'volume' => '1',
        ]];

        $client = Mockery::mock(LunoClient::class);
        $client->shouldReceive('getCandles')
            ->twice()
            ->andReturn(['candles' => $firstPage], ['candles' => $secondPage]);

        $provider = new LunoMarketDataProvider(
            $client,
            new LunoResponseMapper(),
        );

        $candles = $provider->getCandles(
            'XBTMYR',
            '1h',
            new DateTimeImmutable('@' . intdiv($firstTimestamp, 1000)),
            new DateTimeImmutable('@' . intdiv($secondTimestamp, 1000)),
        );

        $this->assertCount(1001, $candles);
    }
}
