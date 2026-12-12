<?php

namespace App\Services\MarketData\Providers\Moomoo;

use App\Services\MarketData\DTOs\NormalizedCandle;
use App\Services\MarketData\DTOs\ProviderInstrument;
use App\Services\MarketData\DTOs\CandleBatch;
use App\Services\MarketData\Exceptions\InvalidProviderResponseException;
use DateTimeImmutable;

class MoomooResponseMapper
{
    public function mapInstruments(array $payload): array
    {
        $rows = $payload['data'] ?? $payload['list'] ?? $payload;
        if (is_array($rows)
            && isset($rows['items'])
            && is_array($rows['items'])
        ) {
            $rows = $rows['items'];
        }
        if (isset($rows['instruments']) && is_array($rows['instruments'])) {
            $rows = $rows['instruments'];
        }

        if (!is_array($rows)) {
            throw new InvalidProviderResponseException(
                'Moomoo instrument search response is invalid.'
            );
        }

        $instruments = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new InvalidProviderResponseException(
                    'Moomoo instrument search returned an invalid row.'
                );
            }

            $symbol = $row['code'] ?? $row['symbol'] ?? null;
            $name = $row['name'] ?? $row['name_en'] ?? null;

            $securityType = $row['sec_type']
                ?? $row['security_type']
                ?? $row['type']
                ?? null;

            if (!is_string($securityType) || trim($securityType) === '') {
                $securityType = 'unknown';
            }

            if (!is_string($symbol) || $symbol === ''
                || !is_string($name) || $name === ''
            ) {
                throw new InvalidProviderResponseException(
                    'Moomoo instrument row is missing provider symbol or name.'
                );
            }

            $instruments[] = new ProviderInstrument(
                providerCode: 'moomoo',
                providerSymbol: $symbol,
                name: $name,
                market: isset($row['market']) && is_string($row['market'])
                    ? $row['market']
                    : null,
                instrumentType: strtolower(str_replace(
                    [' ', '-'],
                    '_',
                    trim($securityType)
                )),
                quoteCurrency: isset($row['currency']) && is_string($row['currency'])
                    ? $row['currency']
                    : null,
                active: true,
                metadata: array_filter([
                    'stock_id' => $row['stock_id'] ?? null,
                    'security_type' => $securityType,
                    'name_localized' => $row['name_localized']
                        ?? $row['sc_name']
                        ?? $row['tc_name']
                        ?? null,
                    'sc_name' => $row['sc_name'] ?? null,
                    'tc_name' => $row['tc_name'] ?? null,
                ], fn ($value) => $value !== null),
            );
        }

        return $instruments;
    }

    public const SUPPORTED_KLINE_TYPES = [
        '1m' => 1,
        '3m' => 10,
        '5m' => 6,
        '10m' => 26,
        '15m' => 7,
        '30m' => 8,
        '1h' => 9,
        '2h' => 14,
        '3h' => 29,
        '4h' => 15,
        '1d' => 2,
        '1w' => 3,
        '1mo' => 4,
    ];

    public function providerKlineType(string $timeframe): int
    {
        if (!isset(self::SUPPORTED_KLINE_TYPES[$timeframe])) {
            throw new InvalidProviderResponseException(
                "Unsupported Moomoo timeframe: {$timeframe}"
            );
        }

        return self::SUPPORTED_KLINE_TYPES[$timeframe];
    }


    public function mapStockScreenInstruments(array $payload): array
    {
        $rows = $payload['data']['items'] ?? null;

        if (!is_array($rows)) {
            throw new InvalidProviderResponseException(
                'Moomoo Stock Screen response is missing instrument rows.'
            );
        }

        $instruments = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new InvalidProviderResponseException(
                    'Moomoo Stock Screen returned an invalid instrument row.'
                );
            }

            $symbol = $row['code'] ?? null;
            $name = $row['name'] ?? null;

            if (!is_string($symbol) || trim($symbol) === ''
                || !is_string($name) || trim($name) === ''
            ) {
                throw new InvalidProviderResponseException(
                    'Moomoo Stock Screen row is missing provider symbol or name.'
                );
            }

            // Derive the exchange prefix from the returned provider symbol.
            $market = str_contains($symbol, '.')
                ? explode('.', $symbol, 2)[0]
                : null;

            $instruments[] = new ProviderInstrument(
                providerCode: 'moomoo',
                providerSymbol: $symbol,
                name: $name,
                market: $market,
                instrumentType: 'unknown',
                quoteCurrency: null,
                active: true,
                metadata: array_filter([
                    'discovery_source' => 'stock_screen',
                    'name_localized' => $row['sc_name'] ?? $row['tc_name'] ?? null,
                    'sc_name' => $row['sc_name'] ?? null,
                    'tc_name' => $row['tc_name'] ?? null,
                ], fn ($value) => $value !== null),
            );
        }

        return $instruments;
    }
    

    public function mapEtfScreenInstruments(array $payload): array
    {
        $rows = $payload['data']['items'] ?? null;

        if (!is_array($rows)) {
            throw new InvalidProviderResponseException(
                'Moomoo ETF Screen response is missing instrument rows.'
            );
        }

        $instruments = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new InvalidProviderResponseException(
                    'Moomoo ETF Screen returned an invalid instrument row.'
                );
            }

            $symbol = $row['code'] ?? null;
            $name = $row['name'] ?? null;

            if (!is_string($symbol) || trim($symbol) === ''
                || !is_string($name) || trim($name) === ''
            ) {
                throw new InvalidProviderResponseException(
                    'Moomoo ETF Screen row is missing provider symbol or name.'
                );
            }

            $market = str_contains($symbol, '.')
                ? explode('.', $symbol, 2)[0]
                : null;

            $instruments[] = new ProviderInstrument(
                providerCode: 'moomoo',
                providerSymbol: $symbol,
                name: $name,
                market: $market,
                instrumentType: 'etf',
                quoteCurrency: null,
                active: true,
                metadata: [
                    'discovery_source' => 'etf_screen',
                ],
            );
        }

        return $instruments;
    }

    public function mapCandles(
        array $payload,
        string $providerSymbol,
        string $timeframe,
    ): array {
        return $this->mapCandleRows(
            $payload,
            $providerSymbol,
            $timeframe,
            false,
        )->candles;
    }

    public function mapCandleBatch(
        array $payload,
        string $providerSymbol,
        string $timeframe,
    ): CandleBatch {
        return $this->mapCandleRows(
            $payload,
            $providerSymbol,
            $timeframe,
            true,
        );
    }

    private function mapCandleRows(
        array $payload,
        string $providerSymbol,
        string $timeframe,
        bool $rejectInvalidOhlc,
    ): CandleBatch {
        $rows = $payload['data']['kline_list']
            ?? $payload['candles']
            ?? $payload['kline_list']
            ?? null;

        if (!is_array($rows)) {
            throw new InvalidProviderResponseException(
                'Moomoo history K-line response is missing candle rows.'
            );
        }

        $mapped = [];
        $rejectedCount = 0;

        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new InvalidProviderResponseException(
                    'Moomoo history K-line returned an invalid row.'
                );
            }

            $timestamp = $row['time_key']
                ?? $row['timestamp']
                ?? $row['time']
                ?? null;

            $open = $row['open'] ?? null;
            $high = $row['high'] ?? null;
            $low = $row['low'] ?? null;
            $close = $row['close'] ?? null;
            $volume = $row['volume'] ?? null;

            if (!is_int($timestamp)
                && !(is_string($timestamp) && ctype_digit($timestamp))) {
                throw new InvalidProviderResponseException(
                    'Moomoo candle timestamp is missing or invalid.'
                );
            }

            $open = $this->numberToDecimalString($open, 'open');
            $high = $this->numberToDecimalString($high, 'high');
            $low = $this->numberToDecimalString($low, 'low');
            $close = $this->numberToDecimalString($close, 'close');

            $volume = $this->volumeToDecimalString(
                $volume,
                $payload['data']['volume_precision'] ?? 0,
            );

            $timestampSeconds = intdiv((int) $timestamp, 1000);

            try {
                $mapped[] = new NormalizedCandle(
                    providerCode: 'moomoo',
                    providerSymbol: $providerSymbol,
                    timeframe: $timeframe,
                    timestamp: new DateTimeImmutable('@' . $timestampSeconds),
                    open: $open,
                    high: $high,
                    low: $low,
                    close: $close,
                    volume: $volume,
                    isComplete: isset($row['is_complete'])
                        ? (bool) $row['is_complete']
                        : true,
                    sourcePayload: $row,
                );
            } catch (InvalidProviderResponseException $exception) {
                if (
                    !$rejectInvalidOhlc
                    || $exception->getMessage() !== 'Candle OHLC values are invalid.'
                ) {
                    throw $exception;
                }

                $rejectedCount++;
            }
        }

        usort(
            $mapped,
            fn (NormalizedCandle $left, NormalizedCandle $right) =>
                $left->timestamp <=> $right->timestamp
        );

        return new CandleBatch(
            candles: $mapped,
            receivedCount: count($rows),
            rejectedCount: $rejectedCount,
        );
    }


    private function numberToDecimalString(mixed $value, string $field): string
    {
        if (is_string($value) && preg_match('/^-?(?:0|[1-9]\d*)(?:\.\d+)?$/', $value) === 1) {
            return $value;
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            $encoded = json_encode($value, JSON_PRESERVE_ZERO_FRACTION);
            if (is_string($encoded)) {
                return $encoded;
            }
        }

        throw new InvalidProviderResponseException(
            "Moomoo candle {$field} must be numeric."
        );
    }

    private function volumeToDecimalString(mixed $value, mixed $precision): ?string
    {
        if ($value === null) {
            return null;
        }

        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            throw new InvalidProviderResponseException(
                'Moomoo candle volume must be numeric.'
            );
        }

        $precision = is_int($precision)
            ? $precision
            : (is_string($precision) && ctype_digit($precision) ? (int) $precision : 0);

        $volume = (string) (int) $value;
        if ($precision <= 0) {
            return $volume;
        }

        $unsigned = ltrim($volume, '-');
        $negative = str_starts_with($volume, '-');
        $unsigned = str_pad($unsigned, $precision + 1, '0', STR_PAD_LEFT);
        $integer = substr($unsigned, 0, -$precision);
        $fraction = substr($unsigned, -$precision);
        $fraction = rtrim($fraction, '0');

        return ($negative ? '-' : '')
            . $integer
            . ($fraction !== '' ? '.' . $fraction : '');
    }

    public function nextPage(array $payload): array
    {
        $pagination = $payload['pagination']
            ?? $payload['data']['pagination']
            ?? [];

        $nextTime = $pagination['next_time']
            ?? $payload['next_time']
            ?? null;
        $pageToken = $pagination['next_page_token'] ?? null;

        return [
            'next_time' => is_int($nextTime) || (is_string($nextTime) && ctype_digit($nextTime))
                ? (int) $nextTime
                : null,
            'page_token' => is_string($pageToken) && $pageToken !== ''
                ? $pageToken
                : null,
        ];
    }
}
