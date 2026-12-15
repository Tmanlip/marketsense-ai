<?php

namespace App\Services\MarketData\Providers\Moomoo;

use App\Services\MarketData\Contracts\InstrumentRepository;
use App\Services\MarketData\Contracts\MarketInstrumentRepository;
use InvalidArgumentException;

class MoomooInstrumentEnrichmentService
{
    private const SUPPORTED_TYPES = [
        'stock' => 'stock',
        'etf' => 'etf',
        'warrant' => 'warrant',
        'future' => 'future',
    ];

    public function __construct(
        private readonly MoomooMarketDataProvider $provider,
        private readonly InstrumentRepository $instrumentRepository,
        private readonly MarketInstrumentRepository $marketInstrumentRepository,
    ) {
    }

    /**
     * Enrich only the explicitly supplied instrument IDs.
     *
     * @param array<int> $instrumentIds
     * @return array{requested_count:int,results:array<int,array<string,mixed>>,summary:array<string,int>}
     */
    public function enrich(
        array $instrumentIds,
        bool $dryRun = false,
    ): array
    {
        if ($instrumentIds === []) {
            throw new InvalidArgumentException(
                'At least one explicitly selected instrument ID is required.'
            );
        }

        foreach ($instrumentIds as $instrumentId) {
            if (!is_int($instrumentId) || $instrumentId < 1) {
                throw new InvalidArgumentException(
                    'Instrument IDs must be positive integers.'
                );
            }
        }

        if (count($instrumentIds) !== count(array_unique($instrumentIds))) {
            throw new InvalidArgumentException(
                'Duplicate instrument IDs are not allowed.'
            );
        }

        $results = [];

        foreach ($instrumentIds as $instrumentId) {
            $results[] = $this->enrichOne($instrumentId, $dryRun);
        }

        $summary = [
            'enriched' => 0,
            'unmatched' => 0,
            'would_enrich' => 0,
            'ambiguous' => 0,
            'unsupported' => 0,
            'skipped' => 0,
            'persistence_conflict' => 0,
            'not_found' => 0,
        ];

        foreach ($results as $result) {
            $summary[$result['status']]++;
        }

        return [
            'requested_count' => count($instrumentIds),
            'results' => $results,
            'summary' => $summary,
        ];
    }

    private function enrichOne(
        int $instrumentId,
        bool $dryRun,
    ): array
    {
        $instrument = $this->marketInstrumentRepository
            ->findWithProvider($instrumentId);

        if ($instrument === null) {
            return $this->result($instrumentId, 'not_found');
        }

        if ($instrument->provider?->code !== 'moomoo') {
            return $this->result($instrumentId, 'skipped', [
                'reason' => 'not_moomoo',
            ]);
        }

        if (strtolower(trim((string) $instrument->instrument_type)) !== 'unknown') {
            return $this->result($instrumentId, 'skipped', [
                'reason' => 'already_classified',
            ]);
        }

        $instrument->loadMissing('asset');
        $assetName = $instrument->asset?->name;

        if (!is_string($assetName) || trim($assetName) === '') {
            return $this->result($instrumentId, 'skipped', [
                'reason' => 'missing_asset_name',
            ]);
        }

        $matches = $this->provider->listInstruments([
            'keyword' => $assetName,
            'page_size' => 100,
        ]);

        $exactMatches = array_values(array_filter(
            $matches,
            fn ($candidate) => $candidate->providerCode === 'moomoo'
                && $candidate->providerSymbol === $instrument->provider_symbol,
        ));

        if ($exactMatches === []) {
            return $this->result($instrumentId, 'unmatched');
        }

        if (count($exactMatches) !== 1) {
            return $this->result($instrumentId, 'ambiguous', [
                'exact_match_count' => count($exactMatches),
            ]);
        }

        $candidate = $exactMatches[0];
        $securityType = strtolower(trim($candidate->instrumentType));
        $instrumentType = self::SUPPORTED_TYPES[$securityType] ?? null;

        if ($instrumentType === null) {
            return $this->result($instrumentId, 'unsupported', [
                'security_type' => $candidate->metadata['security_type']
                    ?? $candidate->instrumentType,
            ]);
        }

        if ($dryRun) {
            return $this->result($instrumentId, 'would_enrich', [
                'instrument_type' => $instrumentType,
                'provider_symbol' => $candidate->providerSymbol,
            ]);
        }

        $updated = $this->instrumentRepository->enrichMetadata(
            $instrumentId,
            $instrumentType,
            $candidate->metadata,
        );

        if (!$updated) {
            return $this->result($instrumentId, 'persistence_conflict', [
                'instrument_type' => $instrumentType,
            ]);
        }

        return $this->result($instrumentId, 'enriched', [
            'instrument_type' => $instrumentType,
            'provider_symbol' => $candidate->providerSymbol,
        ]);
    }

    private function result(
        int $instrumentId,
        string $status,
        array $details = [],
    ): array {
        return [
            'instrument_id' => $instrumentId,
            'status' => $status,
            ...$details,
        ];
    }
}
