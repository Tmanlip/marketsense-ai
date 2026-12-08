<?php

namespace App\Services\MarketData\DTOs;

use App\Services\MarketData\Exceptions\InvalidProviderResponseException;

final class ProviderCapability
{
    private const VALID_STATUSES = [
        'Documented',
        'Implemented',
        'Mock-tested',
        'Live-tested',
        'Blocked',
        'Unsupported',
        'Needs verification',
    ];

    public function __construct(
        public readonly string $providerCode,
        public readonly string $capability,
        public readonly string $status,
        public readonly array $details = [],
    ) {
        if ($providerCode === '') {
            throw new InvalidProviderResponseException('Provider code cannot be empty.');
        }

        if ($capability === '') {
            throw new InvalidProviderResponseException('Capability name cannot be empty.');
        }

        if (!in_array($status, self::VALID_STATUSES, true)) {
            throw new InvalidProviderResponseException('Capability status is not valid.');
        }
    }

    public function toArray(): array
    {
        return [
            'provider_code' => $this->providerCode,
            'capability' => $this->capability,
            'status' => $this->status,
            'details' => $this->details,
        ];
    }
}
