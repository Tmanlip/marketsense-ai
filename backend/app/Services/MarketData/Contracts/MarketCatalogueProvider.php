<?php

namespace App\Services\MarketData\Contracts;

interface MarketCatalogueProvider
{
    public function listMarketInstruments(
        string $market,
        int $pageSize = 300,
    ): array;
}
