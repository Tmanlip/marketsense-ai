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
