<?php

namespace App\Services\MarketData;

use App\Services\MarketData\Contracts\MarketDataProvider;
use App\Services\MarketData\Exceptions\InvalidProviderResponseException;
use App\Services\MarketData\Providers\Luno\LunoMarketDataProvider;
use App\Services\MarketData\Providers\Moomoo\MoomooMarketDataProvider;
use Illuminate\Contracts\Container\Container;

class ProviderRegistry
{
    public function __construct(
        private readonly Container $container,
    ) {
    }

    public function resolve(string $providerCode): MarketDataProvider
    {
        $provider = match ($providerCode) {
            'luno' => $this->container->make(LunoMarketDataProvider::class),
            'moomoo' => $this->container->make(MoomooMarketDataProvider::class),
            default => null,
        };

        if (!$provider instanceof MarketDataProvider) {
            throw new InvalidProviderResponseException(
                "Unsupported provider code: {$providerCode}"
            );
        }

        return $provider;
    }
}
