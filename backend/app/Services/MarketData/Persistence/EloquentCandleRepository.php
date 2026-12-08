<?php

namespace App\Services\MarketData\Persistence;

use App\Services\MarketData\Contracts\CandleRepository;
use App\Services\MarketData\DTOs\NormalizedCandle;
use Illuminate\Support\Facades\DB;

class EloquentCandleRepository implements CandleRepository
{
    public function persist(int $instrumentId, NormalizedCandle $candle): string
    {
        return DB::transaction(function () use ($instrumentId, $candle) {
            $now = now();

            $identity = [
                'instrument_id' => $instrumentId,
                'timeframe' => $candle->timeframe,
                'timestamp' => $candle->timestamp,
            ];

            $candleValues = [
                'open' => $candle->open,
                'high' => $candle->high,
                'low' => $candle->low,
                'close' => $candle->close,
                'volume' => $candle->volume,
                'is_complete' => $candle->isComplete,
                'source_payload' => json_encode(
                    $candle->sourcePayload,
                    JSON_THROW_ON_ERROR
                ),
            ];

            // Attempt an atomic insert. PostgreSQL handles a concurrent
            // insert for the same unique key without raising a duplicate error.
            $inserted = DB::table('market_candles')->insertOrIgnore([
                ...$identity,
                ...$candleValues,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($inserted === 1) {
                return 'inserted';
            }

            // A complete candle must never be replaced by an incomplete one.
            $updateQuery = DB::table('market_candles')
                ->where('instrument_id', $instrumentId)
                ->where('timeframe', $candle->timeframe)
                ->where('timestamp', $candle->timestamp);

            if (!$candle->isComplete) {
                $updateQuery->where('is_complete', false);
            }

            $updated = $updateQuery->update([
                ...$candleValues,
                'updated_at' => $now,
            ]);

            return $updated > 0 ? 'updated' : 'skipped';
        });
    }
}
