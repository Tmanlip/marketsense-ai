<?php

namespace App\Services\MarketData\Persistence;

use App\Models\Asset;
use App\Models\MarketInstrument;
use App\Models\Provider;
use App\Services\MarketData\Contracts\InstrumentRepository;
use App\Services\MarketData\DTOs\ProviderInstrument;
use App\Services\MarketData\Exceptions\InvalidProviderResponseException;
use Illuminate\Support\Facades\DB;

class EloquentInstrumentRepository implements InstrumentRepository
{

    public function enrichMetadata(
        int $instrumentId,
        string $instrumentType,
        array $metadata,
    ): bool {
        $instrumentType = strtolower(trim($instrumentType));

        if ($instrumentType === '' || $instrumentType === 'unknown') {
            return false;
        }

        $assetType = $this->assetType($instrumentType);

        if ($assetType === 'unknown') {
            return false;
        }

        return DB::transaction(function () use (
            $instrumentId,
            $instrumentType,
            $assetType,
            $metadata,
        ) {
            $instrument = MarketInstrument::query()
                ->lockForUpdate()
                ->find($instrumentId);

            if ($instrument === null) {
                return false;
            }

            $currentType = strtolower(trim($instrument->instrument_type));

            // Do not overwrite an existing, conflicting classification.
            if ($currentType !== 'unknown' && $currentType !== $instrumentType) {
                return false;
            }

            $asset = Asset::query()
                ->lockForUpdate()
                ->find($instrument->asset_id);

            if ($asset === null) {
                return false;
            }

            // Respect the unique (symbol, asset_type) constraint.
            $conflictingAsset = Asset::query()
                ->where('symbol', $asset->symbol)
                ->where('asset_type', $assetType)
                ->where('id', '!=', $asset->id)
                ->lockForUpdate()
                ->exists();

            if ($conflictingAsset) {
                return false;
            }

            // Keep the same asset record and asset_id.
            $asset->asset_type = $assetType;
            $asset->save();

            // Only accept meaningful enrichment metadata.
            $verifiedMetadata = array_filter(
                $metadata,
                fn ($value) => $value !== null
                    && !(is_string($value)
                        && (
                            trim($value) === ''
                            || strtolower(trim($value)) === 'unknown'
                        )),
            );

            $instrument->instrument_type = $instrumentType;
            $instrument->metadata = $this->mergeMetadata(
                $instrument->metadata ?? [],
                $verifiedMetadata,
            );

            $instrument->save();

            return true;
        });
    }


    public function persist(ProviderInstrument $instrument): int
    {
        return DB::transaction(function () use ($instrument) {
            $provider = Provider::query()
                ->where('code', $instrument->providerCode)
                ->first();

            if ($provider === null) {
                throw new InvalidProviderResponseException(
                    'Provider record does not exist for discovered instruments.'
                );
            }

            $existingInstrument = MarketInstrument::query()
                ->where('provider_id', $provider->id)
                ->where('provider_symbol', $instrument->providerSymbol)
                ->lockForUpdate()
                ->first();

            $instrumentType = $this->resolveInstrumentType(
                $instrument->instrumentType,
                $existingInstrument?->instrument_type,
            );

            $metadata = $this->mergeMetadata(
                $existingInstrument?->metadata ?? [],
                $instrument->metadata,
            );

            $assetSymbol = $this->assetSymbol($instrument, $metadata);
            $assetType = $this->assetType($instrumentType);

            $baseCurrency = $metadata['base_currency']
                ?? $this->baseCurrency($instrumentType, $metadata);

            $assetName = $instrumentType === 'crypto_pair'
                ? $assetSymbol
                : $instrument->name;

            $asset = Asset::query()->firstOrNew([
                'symbol' => $assetSymbol,
                'asset_type' => $assetType,
            ]);

            $asset->name = $assetName;

            if (is_string($baseCurrency) && trim($baseCurrency) !== '') {
                $asset->base_currency = $baseCurrency;
            }

            $asset->save();

            $marketInstrument = $existingInstrument
                ?? new MarketInstrument();

            $marketInstrument->provider_id = $provider->id;
            $marketInstrument->provider_symbol = $instrument->providerSymbol;
            $marketInstrument->asset_id = $asset->id;
            $marketInstrument->exchange = $instrument->market
                ?? $existingInstrument?->exchange;
            $marketInstrument->instrument_type = $instrumentType;
            $marketInstrument->quote_currency = $instrument->quoteCurrency
                ?? $existingInstrument?->quote_currency;
            $marketInstrument->active = $instrument->active;
            $marketInstrument->metadata = $metadata;

            $marketInstrument->save();

            return (int) $marketInstrument->id;
        });
    }


    public function persistMany(array $instruments): array
    {
        if ($instruments === []) {
            return [];
        }

        $uniqueInstruments = [];

        foreach ($instruments as $instrument) {
            if (!$instrument instanceof ProviderInstrument) {
                throw new InvalidProviderResponseException(
                    'Instrument discovery returned an invalid instrument.'
                );
            }

            $uniqueInstruments[$instrument->providerSymbol] = $instrument;
        }

        $instrumentIds = [];

        foreach (array_chunk(array_values($uniqueInstruments), 100) as $chunk) {
            $chunkIds = DB::transaction(function () use ($chunk) {
                $providerCode = $chunk[0]->providerCode;

                foreach ($chunk as $instrument) {
                    if ($instrument->providerCode !== $providerCode) {
                        throw new InvalidProviderResponseException(
                            'A persistence batch cannot contain multiple providers.'
                        );
                    }
                }

                $provider = Provider::query()
                    ->where('code', $providerCode)
                    ->first();

                if ($provider === null) {
                    throw new InvalidProviderResponseException(
                        'Provider record does not exist for discovered instruments.'
                    );
                }

                $symbols = array_map(
                    fn ($instrument) => $instrument->providerSymbol,
                    $chunk
                );

                $existingInstruments = MarketInstrument::query()
                    ->where('provider_id', $provider->id)
                    ->whereIn('provider_symbol', $symbols)
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('provider_symbol');

                $records = [];
                $assetIdentities = [];

                foreach ($chunk as $instrument) {
                    $existing = $existingInstruments->get(
                        $instrument->providerSymbol
                    );

                    $instrumentType = $this->resolveInstrumentType(
                        $instrument->instrumentType,
                        $existing?->instrument_type,
                    );

                    $metadata = $this->mergeMetadata(
                        $existing?->metadata ?? [],
                        $instrument->metadata,
                    );

                    $assetSymbol = $this->assetSymbol(
                        $instrument,
                        $metadata
                    );

                    $assetType = $this->assetType($instrumentType);

                    $identity = $assetType . '|' . $assetSymbol;

                    $assetIdentities[$identity] = [
                        'symbol' => $assetSymbol,
                        'asset_type' => $assetType,
                        'name' => $instrumentType === 'crypto_pair'
                            ? $assetSymbol
                            : $instrument->name,
                        'base_currency' => $metadata['base_currency']
                            ?? $this->baseCurrency($instrumentType, $metadata),
                    ];

                    $records[] = [
                        'instrument' => $instrument,
                        'existing' => $existing,
                        'identity' => $identity,
                        'instrument_type' => $instrumentType,
                        'metadata' => $metadata,
                    ];
                }

                $assetSymbols = array_values(array_unique(array_column(
                    array_values($assetIdentities),
                    'symbol'
                )));

                $assetTypes = array_values(array_unique(array_column(
                    array_values($assetIdentities),
                    'asset_type'
                )));

                $existingAssets = Asset::query()
                    ->whereIn('symbol', $assetSymbols)
                    ->whereIn('asset_type', $assetTypes)
                    ->lockForUpdate()
                    ->get()
                    ->keyBy(fn ($asset) => $asset->asset_type . '|' . $asset->symbol);

                $now = now();
                $assetRows = [];

                foreach ($assetIdentities as $identity => $assetData) {
                    $existingAsset = $existingAssets->get($identity);

                    $baseCurrency = $assetData['base_currency'];

                    if (!is_string($baseCurrency) || trim($baseCurrency) === '') {
                        $baseCurrency = $existingAsset?->base_currency;
                    }

                    $assetRows[] = [
                        'symbol' => $assetData['symbol'],
                        'asset_type' => $assetData['asset_type'],
                        'name' => $assetData['name'],
                        'base_currency' => $baseCurrency,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                Asset::query()->upsert(
                    $assetRows,
                    ['symbol', 'asset_type'],
                    ['name', 'base_currency', 'updated_at']
                );

                $assets = Asset::query()
                    ->whereIn('symbol', $assetSymbols)
                    ->whereIn('asset_type', $assetTypes)
                    ->get()
                    ->keyBy(fn ($asset) => $asset->asset_type . '|' . $asset->symbol);

                $marketRows = [];

                foreach ($records as $record) {
                    $instrument = $record['instrument'];
                    $existing = $record['existing'];

                    $asset = $assets->get($record['identity']);

                    if ($asset === null) {
                        throw new InvalidProviderResponseException(
                            'Asset could not be resolved after bulk persistence.'
                        );
                    }

                    $marketRows[] = [
                        'provider_id' => $provider->id,
                        'provider_symbol' => $instrument->providerSymbol,
                        'asset_id' => $asset->id,
                        'exchange' => $instrument->market
                            ?? $existing?->exchange,
                        'instrument_type' => $record['instrument_type'],
                        'quote_currency' => $instrument->quoteCurrency
                            ?? $existing?->quote_currency,
                        'active' => $instrument->active,
                        'metadata' => json_encode(
                            $record['metadata'],
                            JSON_THROW_ON_ERROR
                        ),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                MarketInstrument::query()->upsert(
                    $marketRows,
                    ['provider_id', 'provider_symbol'],
                    [
                        'asset_id',
                        'exchange',
                        'instrument_type',
                        'quote_currency',
                        'active',
                        'metadata',
                        'updated_at',
                    ]
                );

                $persistedIds = MarketInstrument::query()
                    ->where('provider_id', $provider->id)
                    ->whereIn('provider_symbol', $symbols)
                    ->pluck('id', 'provider_symbol');

                return array_map(
                    fn ($instrument) => (int) $persistedIds->get(
                        $instrument->providerSymbol
                    ),
                    $chunk
                );
            });

            array_push($instrumentIds, ...$chunkIds);
        }

        return $instrumentIds;
    }


    private function resolveInstrumentType(
        string $incomingType,
        ?string $existingType,
    ): string {
        $incomingType = strtolower(trim($incomingType));

        if ($incomingType !== '' && $incomingType !== 'unknown') {
            return $incomingType;
        }

        if ($existingType !== null
            && strtolower(trim($existingType)) !== ''
            && strtolower(trim($existingType)) !== 'unknown'
        ) {
            return $existingType;
        }

        return 'unknown';
    }

    private function mergeMetadata(
        array $existing,
        array $incoming,
    ): array {
        foreach ($incoming as $key => $value) {
            if ($value === null
                || (is_string($value) && trim($value) === '')
            ) {
                continue;
            }

            if (is_string($value)
                && strtolower(trim($value)) === 'unknown'
                && isset($existing[$key])
                && $existing[$key] !== null
                && strtolower(trim((string) $existing[$key])) !== 'unknown'
            ) {
                continue;
            }

            $existing[$key] = $value;
        }

        return $existing;
    }



    private function assetSymbol(
        ProviderInstrument $instrument,
        array $metadata,
    ): string {
        if (isset($metadata['base_currency'])
            && is_string($metadata['base_currency'])
            && $metadata['base_currency'] !== ''
        ) {
            return $metadata['base_currency'];
        }

        $providerSymbol = $instrument->providerSymbol;
        $dotPosition = strpos($providerSymbol, '.');

        return $dotPosition === false
            ? $providerSymbol
            : substr($providerSymbol, $dotPosition + 1);
    }



    private function assetType(string $instrumentType): string
    {
        return match ($instrumentType) {
            'crypto_pair' => 'cryptocurrency',
            'etf' => 'etf',
            'future', 'futures' => 'future',
            'stock' => 'stock',
            'warrant' => 'warrant',
            'wealth_manage' => 'wealth_manage',
            default => 'unknown',
        };
    }


    private function baseCurrency(
        string $instrumentType,
        array $metadata,
    ): ?string {
        if ($instrumentType === 'crypto_pair') {
            return $metadata['base_currency'] ?? null;
        }

        return null;
    }

}
