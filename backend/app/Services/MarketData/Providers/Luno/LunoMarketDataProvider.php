<?php

namespace App\Services\MarketData\Providers\Luno;

use App\Services\MarketData\Contracts\MarketDataProvider;
use App\Services\MarketData\DTOs\NormalizedCandle;
use App\Services\MarketData\Exceptions\InvalidProviderResponseException;
use App\Services\MarketData\Exceptions\ProviderUnavailableException;
use DateTimeInterface;

class LunoMarketDataProvider implements MarketDataProvider
{
    public function __construct(
        private readonly LunoClient $client,
        private readonly LunoResponseMapper $mapper,
    ) {
    }

    public function code(): string
    {
        return 'luno';
    }

    public function listInstruments(array $filters = []): array
    {
        $pairs = $filters['pairs'] ?? null;
        if ($pairs !== null && !is_array($pairs)) {
            throw new InvalidProviderResponseException('Luno pair filter must be an array.');
        }

        return $this->mapper->mapMarkets(
            $this->client->getMarkets($pairs)
        );
    }

    public function getCandles(
        string $providerSymbol,
        string $timeframe,
        ?DateTimeInterface $from = null,
        ?DateTimeInterface $to = null,
    ): array {
        if ($providerSymbol === '') {
            throw new InvalidProviderResponseException('Luno pair symbol cannot be empty.');
        }

        $durationSeconds = $this->mapper->durationSeconds($timeframe);
        $since = $from
            ? (int) $from->format('Uv')
            : (int) now()->setTimezone('UTC')->subDays(30)->format('Uv');
        $toMilliseconds = $to ? (int) $to->format('Uv') : null;

        $allCandles = [];
        $seenTimestamps = [];

        for ($page = 0; $page < 100; $page++) {
            $payload = $this->client->getCandles(
                $providerSymbol,
                $since,
                $durationSeconds,
                1000,
            );

            $candles = $this->mapper->mapCandles(
                $payload,
                $providerSymbol,
                $timeframe,
            );

            $lastTimestamp = null;
            foreach ($candles as $candle) {
                $timestampMilliseconds = (int) $candle->timestamp->format('Uv');
                if ($toMilliseconds !== null && $timestampMilliseconds > $toMilliseconds) {
                    continue;
                }

                $key = $timestampMilliseconds;
                if (!isset($seenTimestamps[$key])) {
                    $seenTimestamps[$key] = true;
                    $allCandles[] = $candle;
                }

                $lastTimestamp = $timestampMilliseconds;
            }

            if (count($candles) < 1000) {
                break;
            }

            if ($lastTimestamp === null) {
                throw new ProviderUnavailableException('Luno candle pagination made no progress.');
            }

            $nextSince = $lastTimestamp + $durationSeconds * 1000;
            if ($nextSince <= $since) {
                throw new ProviderUnavailableException('Luno candle pagination made no progress.');
            }

            $since = $nextSince;
        }

        usort($allCandles, fn (NormalizedCandle $left, NormalizedCandle $right) =>
            $left->timestamp <=> $right->timestamp
        );

        return $allCandles;
    }

    public function capabilities(): array
    {
        return [
            'authentication' => 'Basic Auth documented; existing key is read-only',
            'instrument_discovery' => 'Implemented',
            'historical_candles' => 'Implemented',
            'real_time_quote' => 'Unsupported',
            'pagination' => 'since; maximum 1,000 candles',
        ];
    }
}
