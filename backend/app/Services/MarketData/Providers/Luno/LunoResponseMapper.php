<?php

namespace App\Services\MarketData\Providers\Luno;

use App\Services\MarketData\DTOs\NormalizedCandle;
use App\Services\MarketData\DTOs\ProviderInstrument;
use App\Services\MarketData\Exceptions\InvalidProviderResponseException;
use DateTimeImmutable;

class LunoResponseMapper
{
    public const SUPPORTED_DURATIONS = [
        '1m' => 60,
        '5m' => 300,
        '15m' => 900,
        '30m' => 1800,
        '1h' => 3600,
        '3h' => 10800,
        '4h' => 14400,
        '8h' => 28800,
        '1d' => 86400,
        '3d' => 259200,
        '1w' => 604800,
    ];

    public function mapMarkets(array $payload): array
    {
        $markets = $payload['markets'] ?? $payload;
        if (!is_array($markets)) {
            throw new InvalidProviderResponseException('Luno market catalogue is missing markets.');
        }

        $instruments = [];
        foreach ($markets as $market) {
            if (!is_array($market)) {
                throw new InvalidProviderResponseException('Luno market catalogue contains an invalid entry.');
            }

            $pair = $market['market_id'] ?? $market['pair'] ?? null;
            $base = $market['base_currency'] ?? null;
            $counter = $market['counter_currency'] ?? null;
            $status = $market['trading_status'] ?? null;

            if (!is_string($pair) || $pair === ''
                || !is_string($base) || $base === ''
                || !is_string($counter) || $counter === ''
            ) {
                throw new InvalidProviderResponseException('Luno market entry is missing required fields.');
            }

            $instruments[] = new ProviderInstrument(
                providerCode: 'luno',
                providerSymbol: $pair,
                name: $base . '/' . $counter,
                market: 'Luno',
                instrumentType: 'crypto_pair',
                quoteCurrency: $counter,
                active: $status === 'ACTIVE',
                metadata: array_filter([
                    'market_id' => $pair,
                    'base_currency' => $base,
                    'counter_currency' => $counter,
                    'trading_status' => is_string($status) ? $status : null,
                    'minimum_price' => $market['min_price'] ?? null,
                    'maximum_price' => $market['max_price'] ?? null,
                    'minimum_volume' => $market['min_volume'] ?? null,
                    'maximum_volume' => $market['max_volume'] ?? null,
                    'price_scale' => $market['price_scale'] ?? null,
                    'volume_scale' => $market['volume_scale'] ?? null,
                ], fn ($value) => $value !== null),
            );
        }

        return $instruments;
    }

    public function durationSeconds(string $timeframe): int
    {
        if (!isset(self::SUPPORTED_DURATIONS[$timeframe])) {
            throw new InvalidProviderResponseException(
                "Unsupported Luno timeframe: {$timeframe}"
            );
        }

        return self::SUPPORTED_DURATIONS[$timeframe];
    }

    public function mapCandles(
        array $payload,
        string $providerSymbol,
        string $timeframe,
    ): array {
        $candles = $payload['candles'] ?? $payload;
        if (!is_array($candles)) {
            throw new InvalidProviderResponseException('Luno candle response is invalid.');
        }

        $mapped = [];
        foreach ($candles as $candle) {
            if (!is_array($candle)) {
                throw new InvalidProviderResponseException('Luno candle entry is invalid.');
            }

            $timestamp = $candle['timestamp'] ?? null;
            $open = $candle['open'] ?? null;
            $high = $candle['high'] ?? null;
            $low = $candle['low'] ?? null;
            $close = $candle['close'] ?? null;
            $volume = $candle['volume'] ?? null;

            if (!is_int($timestamp) && !(is_string($timestamp) && ctype_digit($timestamp))) {
                throw new InvalidProviderResponseException('Luno candle timestamp is invalid.');
            }

            foreach ([
                'open' => $open,
                'high' => $high,
                'low' => $low,
                'close' => $close,
            ] as $field => $value) {
                if (!is_string($value)) {
                    throw new InvalidProviderResponseException("Luno candle {$field} must be a decimal string.");
                }
            }

            if ($volume !== null && !is_string($volume)) {
                throw new InvalidProviderResponseException('Luno candle volume must be a decimal string or null.');
            }

            $timestampSeconds = intdiv((int) $timestamp, 1000);

            $mapped[] = new NormalizedCandle(
                providerCode: 'luno',
                providerSymbol: $providerSymbol,
                timeframe: $timeframe,
                timestamp: (new DateTimeImmutable('@' . $timestampSeconds)),
                open: $open,
                high: $high,
                low: $low,
                close: $close,
                volume: $volume,
                isComplete: true,
                sourcePayload: $candle,
            );
        }

        usort($mapped, fn (NormalizedCandle $left, NormalizedCandle $right) =>
            $left->timestamp <=> $right->timestamp
        );

        return $mapped;
    }
}
