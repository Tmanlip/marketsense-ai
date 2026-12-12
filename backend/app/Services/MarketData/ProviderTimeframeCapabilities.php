<?php

namespace App\Services\MarketData;

use App\Models\MarketInstrument;
use App\Services\MarketData\Providers\Luno\LunoResponseMapper;
use App\Services\MarketData\Providers\Moomoo\MoomooResponseMapper;

class ProviderTimeframeCapabilities
{
    /**
     * Return the adapter-supported timeframes for a provider.
     */
    public function forProvider(string $providerCode): array
    {
        return match ($providerCode) {
            'moomoo' => array_keys(
                MoomooResponseMapper::SUPPORTED_KLINE_TYPES
            ),

            'luno' => array_keys(
                LunoResponseMapper::SUPPORTED_DURATIONS
            ),

            default => [],
        };
    }

    /**
     * Return the adapter-supported timeframes for an instrument.
     */
    public function forInstrument(MarketInstrument $instrument): array
    {
        $instrument->loadMissing('provider');

        if (!$instrument->provider) {
            return [];
        }

        return $this->forProvider($instrument->provider->code);
    }

    /**
     * Check whether a timeframe is supported by an instrument's provider.
     */
    public function supports(
        MarketInstrument $instrument,
        string $timeframe,
    ): bool {
        return in_array(
            $timeframe,
            $this->forInstrument($instrument),
            true,
        );
    }
}