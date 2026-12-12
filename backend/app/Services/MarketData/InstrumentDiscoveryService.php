<?php

namespace App\Services\MarketData;

use App\Services\MarketData\Contracts\InstrumentRepository;
use App\Services\MarketData\Contracts\MarketCatalogueProvider;
use App\Services\MarketData\Contracts\EtfCatalogueProvider;
use App\Services\MarketData\Contracts\MarketDataProvider;
use App\Services\MarketData\Exceptions\InvalidProviderResponseException;
use App\Services\MarketData\DTOs\ProviderInstrument;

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

    public function discoverEtfs(
        EtfCatalogueProvider $provider,
        string $market,
        int $pageSize = 500,
    ): array {
        return $this->persistDiscoveredInstruments(
            $provider->code(),
            $provider->listEtfInstruments($market, $pageSize),
        );
    }


    private function persistDiscoveredInstruments(
        string $providerCode,
        array $instruments,
    ): array {
        $uniqueInstruments = [];
        $discoveredSymbols = [];

        foreach ($instruments as $instrument) {
            if (!$instrument instanceof ProviderInstrument) {
                throw new InvalidProviderResponseException(
                    'Instrument discovery returned an invalid instrument.'
                );
            }

            if ($instrument->providerCode !== $providerCode) {
                throw new InvalidProviderResponseException(
                    'Discovered instrument provider does not match the requested provider.'
                );
            }

            $providerSymbol = $instrument->providerSymbol;

            if (isset($discoveredSymbols[$providerSymbol])) {
                continue;
            }

            $discoveredSymbols[$providerSymbol] = true;
            $uniqueInstruments[] = $instrument;
        }

        $instrumentIds = $this->repository->persistMany(
            $uniqueInstruments
        );

        return [
            'provider_code' => $providerCode,
            'instrument_count' => count($instrumentIds),
            'instrument_ids' => $instrumentIds,
        ];
    }

}
