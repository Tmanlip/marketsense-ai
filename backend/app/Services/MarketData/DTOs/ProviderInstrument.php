<?php

namespace App\Services\MarketData\DTOs;

use App\Services\MarketData\Exceptions\InvalidProviderResponseException;

final class ProviderInstrument
{
    public function __construct(
        public readonly string $providerCode,
        public readonly string $providerSymbol,
        public readonly string $name,
        public readonly ?string $market,
        public readonly string $instrumentType,
        public readonly ?string $quoteCurrency,
        public readonly bool $active,
        public readonly array $metadata = [],
    ) {
        if ($providerCode === '') {
            throw new InvalidProviderResponseException('Provider code cannot be empty.');
        }

        if ($providerSymbol === '') {
            throw new InvalidProviderResponseException('Provider symbol cannot be empty.');
        }

        if ($name === '') {
            throw new InvalidProviderResponseException('Instrument name cannot be empty.');
        }

        if ($instrumentType === '') {
            throw new InvalidProviderResponseException('Instrument type cannot be empty.');
        }
    }

    public function toArray(): array
    {
        return [
            'provider_code' => $this->providerCode,
            'provider_symbol' => $this->providerSymbol,
            'name' => $this->name,
            'market' => $this->market,
            'instrument_type' => $this->instrumentType,
            'quote_currency' => $this->quoteCurrency,
            'active' => $this->active,
            'metadata' => $this->metadata,
        ];
    }
}
