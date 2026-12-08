<?php

namespace App\Services\MarketData\Persistence;

use App\Models\MarketInstrument;
use App\Services\MarketData\Contracts\MarketInstrumentRepository;

class EloquentMarketInstrumentRepository implements MarketInstrumentRepository
{
    public function findWithProvider(int $instrumentId): ?MarketInstrument
    {
        return MarketInstrument::query()
            ->with('provider')
            ->find($instrumentId);
    }
}
