<?php

namespace App\Services\MarketData\Contracts;

use App\Services\MarketData\DTOs\ProviderInstrument;

interface InstrumentRepository
{
    public function persist(ProviderInstrument $instrument): int;

    /**
     * Persist multiple instruments efficiently.
     *
     * @param array<ProviderInstrument> $instruments
     * @return array<int>
     */
    public function persistMany(array $instruments): array;

    public function enrichMetadata(
        int $instrumentId,
        string $instrumentType,
        array $metadata,
    ): bool;
}
