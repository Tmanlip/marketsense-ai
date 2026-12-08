<?php

namespace App\Services\MarketData\Contracts;

use App\Services\MarketData\DTOs\ProviderInstrument;

interface InstrumentRepository
{
    public function persist(ProviderInstrument $instrument): int;
}
