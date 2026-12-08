<?php

namespace App\Services\MarketData\DTOs;

use App\Services\MarketData\Exceptions\InvalidProviderResponseException;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

final class NormalizedCandle
{
    public readonly DateTimeImmutable $timestamp;

    public function __construct(
        public readonly string $providerCode,
        public readonly string $providerSymbol,
        public readonly string $timeframe,
        DateTimeInterface $timestamp,
        public readonly string $open,
        public readonly string $high,
        public readonly string $low,
        public readonly string $close,
        public readonly ?string $volume,
        public readonly bool $isComplete,
        public readonly array $sourcePayload = [],
    ) {
        if ($providerCode === '') {
            throw new InvalidProviderResponseException('Provider code cannot be empty.');
        }

        if ($providerSymbol === '') {
            throw new InvalidProviderResponseException('Provider symbol cannot be empty.');
        }

        if ($timeframe === '') {
            throw new InvalidProviderResponseException('Candle timeframe cannot be empty.');
        }

        foreach ([
            'open' => $open,
            'high' => $high,
            'low' => $low,
            'close' => $close,
        ] as $field => $value) {
            if (!self::isDecimalString($value)) {
                throw new InvalidProviderResponseException("Candle {$field} must be a decimal string.");
            }
        }

        if ($volume !== null && !self::isDecimalString($volume)) {
            throw new InvalidProviderResponseException('Candle volume must be a decimal string or null.');
        }

        if (self::compareDecimals($high, $low) < 0
            || self::compareDecimals($high, $open) < 0
            || self::compareDecimals($high, $close) < 0
            || self::compareDecimals($low, $open) > 0
            || self::compareDecimals($low, $close) > 0
        ) {
            throw new InvalidProviderResponseException('Candle OHLC values are invalid.');
        }

        if ($volume !== null && self::compareDecimals($volume, '0') < 0) {
            throw new InvalidProviderResponseException('Candle volume cannot be negative.');
        }

        $utcTimestamp = DateTimeImmutable::createFromInterface($timestamp)
            ->setTimezone(new DateTimeZone('UTC'));

        $this->timestamp = $utcTimestamp;
    }

    public function toArray(): array
    {
        return [
            'provider_code' => $this->providerCode,
            'provider_symbol' => $this->providerSymbol,
            'timeframe' => $this->timeframe,
            'timestamp' => $this->timestamp->format('Y-m-d\TH:i:s\Z'),
            'open' => $this->open,
            'high' => $this->high,
            'low' => $this->low,
            'close' => $this->close,
            'volume' => $this->volume,
            'is_complete' => $this->isComplete,
            'source_payload' => $this->sourcePayload,
        ];
    }

    private static function isDecimalString(string $value): bool
    {
        return preg_match('/^-?(?:0|[1-9]\d*)(?:\.\d+)?$/', $value) === 1;
    }

    private static function compareDecimals(string $left, string $right): int
    {
        [$leftNegative, $leftInteger, $leftFraction] = self::splitDecimal($left);
        [$rightNegative, $rightInteger, $rightFraction] = self::splitDecimal($right);

        if ($leftNegative !== $rightNegative) {
            return $leftNegative ? -1 : 1;
        }

        $integerComparison = strlen($leftInteger) <=> strlen($rightInteger);
        if ($integerComparison === 0) {
            $integerComparison = strcmp($leftInteger, $rightInteger);
        }

        if ($integerComparison === 0) {
            $fractionLength = max(strlen($leftFraction), strlen($rightFraction));
            $leftFraction = str_pad($leftFraction, $fractionLength, '0');
            $rightFraction = str_pad($rightFraction, $fractionLength, '0');
            $fractionComparison = strcmp($leftFraction, $rightFraction);
        } else {
            $fractionComparison = 0;
        }

        $comparison = $integerComparison !== 0
            ? $integerComparison
            : $fractionComparison;

        return $leftNegative ? -$comparison : $comparison;
    }

    private static function splitDecimal(string $value): array
    {
        $negative = str_starts_with($value, '-');
        $unsigned = $negative ? substr($value, 1) : $value;
        [$integer, $fraction] = array_pad(explode('.', $unsigned, 2), 2, '');

        $integer = ltrim($integer, '0');
        $integer = $integer === '' ? '0' : $integer;
        $fraction = rtrim($fraction, '0');

        if ($integer === '0' && $fraction === '') {
            $negative = false;
        }

        return [$negative, $integer, $fraction];
    }
}
