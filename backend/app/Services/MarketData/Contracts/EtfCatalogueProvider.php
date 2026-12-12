<?php

namespace App\Services\MarketData\Contracts;

interface EtfCatalogueProvider
{
    public function listEtfInstruments(
        string $market,
        int $pageSize = 500,
    ): array;
}
