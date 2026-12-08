<?php

namespace Tests\Unit;

use App\Services\MarketData\DTOs\NormalizedCandle;
use App\Services\MarketData\Exceptions\InvalidProviderResponseException;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class NormalizedCandleTest extends TestCase
{
    public function test_it_preserves_decimal_strings_and_converts_timestamp_to_utc(): void
    {
        $candle = new NormalizedCandle(
            providerCode: 'luno',
            providerSymbol: 'XBTMYR',
            timeframe: '1h',
            timestamp: new DateTimeImmutable('2026-11-30T08:30:00+08:00'),
            open: '250000.1234567890',
            high: '251000.0000000000',
            low: '249000.0000000000',
            close: '250500.5000000000',
            volume: '0.1234567890',
            isComplete: true,
            sourcePayload: ['timestamp' => 1764475200000],
        );

        $this->assertSame('250000.1234567890', $candle->open);
        $this->assertSame('0.1234567890', $candle->volume);
        $this->assertSame('2026-11-30T00:30:00Z', $candle->toArray()['timestamp']);
    }

    public function test_it_rejects_invalid_ohlc_values(): void
    {
        $this->expectException(InvalidProviderResponseException::class);

        new NormalizedCandle(
            providerCode: 'luno',
            providerSymbol: 'XBTMYR',
            timeframe: '1h',
            timestamp: new DateTimeImmutable('2026-11-30T00:00:00Z'),
            open: '250000',
            high: '249000',
            low: '248000',
            close: '250000',
            volume: '1',
            isComplete: true,
        );
    }

    public function test_it_rejects_negative_volume(): void
    {
        $this->expectException(InvalidProviderResponseException::class);

        new NormalizedCandle(
            providerCode: 'luno',
            providerSymbol: 'XBTMYR',
            timeframe: '1h',
            timestamp: new DateTimeImmutable('2026-11-30T00:00:00Z'),
            open: '250000',
            high: '251000',
            low: '249000',
            close: '250500',
            volume: '-0.1',
            isComplete: true,
        );
    }

    public function test_it_rejects_non_decimal_strings(): void
    {
        $this->expectException(InvalidProviderResponseException::class);

        new NormalizedCandle(
            providerCode: 'luno',
            providerSymbol: 'XBTMYR',
            timeframe: '1h',
            timestamp: new DateTimeImmutable('2026-11-30T00:00:00Z'),
            open: 'not-a-number',
            high: '251000',
            low: '249000',
            close: '250500',
            volume: '1.0',
            isComplete: true,
        );
    }
}
