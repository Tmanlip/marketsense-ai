<?php

namespace App\Services\MarketData;

use App\Services\MarketData\Contracts\InstrumentRepository;
use App\Services\MarketData\Contracts\MarketCatalogueProvider;
use App\Services\MarketData\Contracts\MarketDataProvider;
use App\Services\MarketData\Exceptions\InvalidProviderResponseException;

class InstrumentDiscoveryService
{
    public function __construct(
        private readonly InstrumentRepository $repository,
    ) {
    }

    public function discover(MarketDataProvider $provider, array $filters = []): array
    {
        return $this->persistDiscoveredInstruments(
            $provider->code(),
            $provider->listInstruments($filters),
        );
    }

    public function discoverMarket(
        MarketCatalogueProvider $provider,
        string $market,
        int $pageSize = 300,
    ): array {
        return $this->persistDiscoveredInstruments(
            $provider->code(),
            $provider->listMarketInstruments($market, $pageSize),
        );
    }

    private function persistDiscoveredInstruments(
        string $providerCode,
        array $instruments,
    ): array {
        $instrumentIds = [];
        $discoveredSymbols = [];

        foreach ($instruments as $instrument) {
            if (!is_object($instrument)
                || !method_exists($instrument, 'toArray')
            ) {
                throw new InvalidProviderResponseException(
                    'Instrument discovery returned an invalid instrument.'
                );
            }

            $providerSymbol = $instrument->providerSymbol;

            if (isset($discoveredSymbols[$providerSymbol])) {
                continue;
            }

            $discoveredSymbols[$providerSymbol] = true;
            $instrumentIds[] = $this->repository->persist($instrument);
        }

        return [
            'provider_code' => $providerCode,
            'instrument_count' => count($instrumentIds),
            'instrument_ids' => $instrumentIds,
        ];
    }
}
