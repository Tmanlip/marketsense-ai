<?php

namespace App\Services\MarketData\Contracts;

use App\Services\MarketData\DTOs\CandleBatch;
use DateTimeInterface;

interface CandleBatchProvider
{
    public function getCandleBatch(
        string $providerSymbol,
        string $timeframe,
        ?DateTimeInterface $from = null,
        ?DateTimeInterface $to = null,
    ): CandleBatch;
}
