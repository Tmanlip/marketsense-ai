<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MarketInstrument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InstrumentController extends Controller
{
    /**
     * Search persisted market instruments.
     *
     * This endpoint only reads from the local database.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'provider' => ['nullable', 'string', 'max:30'],
            'market' => ['nullable', 'string', 'max:50'],
            'asset_type' => ['nullable', 'string', 'max:30'],
            'instrument_type' => ['nullable', 'string', 'max:30'],
            'quote_currency' => ['nullable', 'string', 'max:10'],
            'active' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = MarketInstrument::query()
            ->with([
                'asset:id,symbol,name,asset_type,base_currency',
                'provider:id,code,name,enabled',
            ]);

        // Search provider symbol, asset symbol, or asset name.
        if (!empty($validated['q'])) {
            $keyword = $validated['q'];

            $query->where(function ($builder) use ($keyword) {
                $builder->where(
                    'provider_symbol',
                    'ilike',
                    "%{$keyword}%"
                )->orWhereHas('asset', function ($assetQuery) use ($keyword) {
                    $assetQuery->where('symbol', 'ilike', "%{$keyword}%")
                        ->orWhere('name', 'ilike', "%{$keyword}%");
                });
            });
        }

        // Filter by provider code.
        if (!empty($validated['provider'])) {
            $query->whereHas('provider', function ($builder) use ($validated) {
                $builder->where('code', $validated['provider']);
            });
        }

        if (!empty($validated['market'])) {
            $query->where('exchange', $validated['market']);
        }

        // Filter by underlying asset type.
        if (!empty($validated['asset_type'])) {
            $query->whereHas('asset', function ($builder) use ($validated) {
                $builder->where('asset_type', $validated['asset_type']);
            });
        }

        // Filter by instrument type.
        if (!empty($validated['instrument_type'])) {
            $query->where(
                'instrument_type',
                $validated['instrument_type']
            );
        }

        // Filter by quotation currency.
        if (!empty($validated['quote_currency'])) {
            $query->where(
                'quote_currency',
                strtoupper($validated['quote_currency'])
            );
        }

        // Filter by active status, including active=false.
        if (array_key_exists('active', $validated)) {
            $query->where('active', $validated['active']);
        }

        $instruments = $query
            ->orderBy('provider_symbol')
            ->paginate($validated['per_page'] ?? 20);

        $instruments->through(function (MarketInstrument $instrument) {
            return [
                'id' => $instrument->id,
                'provider_symbol' => $instrument->provider_symbol,
                'market' => $instrument->exchange,
                'exchange' => $instrument->exchange,
                'instrument_type' => $instrument->instrument_type,
                'quote_currency' => $instrument->quote_currency,
                'active' => $instrument->active,

                'asset' => [
                    'id' => $instrument->asset->id,
                    'symbol' => $instrument->asset->symbol,
                    'name' => $instrument->asset->name,
                    'asset_type' => $instrument->asset->asset_type,
                    'base_currency' => $instrument->asset->base_currency,
                ],

                'provider' => [
                    'id' => $instrument->provider->id,
                    'code' => $instrument->provider->code,
                    'name' => $instrument->provider->name,
                    'enabled' => $instrument->provider->enabled,
                ],
            ];
        });

        return response()->json($instruments);
    }
}
