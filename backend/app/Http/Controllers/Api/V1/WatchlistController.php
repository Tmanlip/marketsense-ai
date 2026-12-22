<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MarketInstrument;
use App\Models\WatchlistItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WatchlistController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $items = $request->user()
            ->watchlistItems()
            ->with([
                'marketInstrument.asset',
                'marketInstrument.provider',
            ])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (WatchlistItem $item) => $this->formatItem($item));

        return response()->json(['data' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'market_instrument_id' => ['required'],
        ]);

        $instrumentId = filter_var(
            $validated['market_instrument_id'],
            FILTER_VALIDATE_INT
        );

        if ($instrumentId === false || $instrumentId < 1) {
            abort(404);
        }

        $instrument = MarketInstrument::query()->findOrFail($instrumentId);

        $item = $request->user()
            ->watchlistItems()
            ->firstOrCreate([
                'market_instrument_id' => $instrument->id,
            ]);

        $item->load([
            'marketInstrument.asset',
            'marketInstrument.provider',
        ]);

        return response()->json(
            ['data' => $this->formatItem($item)],
            $item->wasRecentlyCreated ? 201 : 200
        );
    }

    public function destroy(
        Request $request,
        int $marketInstrument
    ): JsonResponse {
        MarketInstrument::query()->findOrFail($marketInstrument);

        $item = $request->user()
            ->watchlistItems()
            ->where('market_instrument_id', $marketInstrument)
            ->firstOrFail();

        $item->delete();

        return response()->json(null, 204);
    }

    private function formatItem(WatchlistItem $item): array
    {
        $instrument = $item->marketInstrument;
        $asset = $instrument->asset;
        $provider = $instrument->provider;

        return [
            'id' => $item->id,
            'market_instrument_id' => $instrument->id,
            'created_at' => $item->created_at,
            'market_instrument' => [
                'id' => $instrument->id,
                'provider_symbol' => $instrument->provider_symbol,
                'market' => $instrument->exchange,
                'exchange' => $instrument->exchange,
                'instrument_type' => $instrument->instrument_type,
                'quote_currency' => $instrument->quote_currency,
                'active' => $instrument->active,
                'asset' => [
                    'id' => $asset->id,
                    'symbol' => $asset->symbol,
                    'name' => $asset->name,
                    'asset_type' => $asset->asset_type,
                    'base_currency' => $asset->base_currency,
                ],
                'provider' => [
                    'id' => $provider->id,
                    'code' => $provider->code,
                    'name' => $provider->name,
                    'enabled' => $provider->enabled,
                ],
            ],
        ];
    }
}
