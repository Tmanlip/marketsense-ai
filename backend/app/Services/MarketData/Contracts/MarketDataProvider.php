<?php

namespace App\Services\MarketData\Contracts;

use DateTimeInterface;

interface MarketDataProvider
{
    public function code(): string;

    public function listInstruments(array $filters = []): array;

    public function getCandles(
        string $providerSymbol,
        string $timeframe,
        ?DateTimeInterface $from = null,
        ?DateTimeInterface $to = null
    ): array;

    public function capabilities(): array;
}
