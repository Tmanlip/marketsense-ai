<?php

namespace App\Services\MarketData\Contracts;

use App\Services\MarketData\DTOs\NormalizedCandle;

interface CandleRepository
{
    public function persist(int $instrumentId, NormalizedCandle $candle): string;
}
