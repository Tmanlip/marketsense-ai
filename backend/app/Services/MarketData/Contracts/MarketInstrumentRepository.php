<?php

namespace App\Services\MarketData\Contracts;

use App\Models\MarketInstrument;

interface MarketInstrumentRepository
{
    public function findWithProvider(int $instrumentId): ?MarketInstrument;
}
