<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CandleIngestionRun;
use App\Models\MarketCandle;
use App\Models\MarketInstrument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class MarketDataOperationsController extends Controller
{
    private const TIMEFRAMES = [
        '1m', '3m', '5m', '10m', '15m', '30m',
        '1h', '2h', '3h', '4h', '8h',
        '1d', '3d', '1w', '1mo',
    ];

    /**
     * Show candle and ingestion freshness for an instrument.
     */
    public function freshness(
        Request $request,
        int $instrument,
    ): JsonResponse {
        $validated = $request->validate([
            'timeframe' => [
                'required',
                'string',
                'in:' . implode(',', self::TIMEFRAMES),
            ],
        ]);

        $marketInstrument = MarketInstrument::query()
            ->findOrFail($instrument);

        $timeframe = $validated['timeframe'];

        $candleQuery = MarketCandle::query()
            ->where('instrument_id', $marketInstrument->id)
            ->where('timeframe', $timeframe);

        $latestCandle = (clone $candleQuery)
            ->orderByDesc('timestamp')
            ->first(['timestamp', 'is_complete']);

            $latestCompleteCandle = (clone $candleQuery)
                ->where('is_complete', true)
                ->orderByDesc('timestamp')
                ->first(['timestamp']);

        $runQuery = CandleIngestionRun::query()
            ->where('instrument_id', $marketInstrument->id)
            ->where('timeframe', $timeframe);

        $latestAttempt = (clone $runQuery)
            ->orderByDesc('started_at')
            ->first([
                'id',
                'status',
                'started_at',
                'completed_at',
                'received_count',
                'processed_count',
                'inserted_count',
                'updated_count',
                'skipped_count',
                'error_code',
            ]);

        $lastSuccessfulIngestion = (clone $runQuery)
            ->where('status', 'succeeded')
            ->whereNotNull('completed_at')
            ->orderByDesc('completed_at')
            ->value('completed_at');

        return response()->json([
            'instrument_id' => $marketInstrument->id,
            'timeframe' => $timeframe,

            'latest_candle_at' => $latestCandle?->timestamp,
            'latest_candle_complete' => $latestCandle?->is_complete,
            'latest_complete_candle_at' => $latestCompleteCandle?->timestamp,

            'last_successful_ingestion_at' => $lastSuccessfulIngestion,

            'latest_ingestion_attempt' => $latestAttempt,
        ]);
    }

    /**
     * Show paginated ingestion history for an instrument.
     */
    public function ingestionRuns(
        Request $request,
        int $instrument,
    ): JsonResponse {
        $validated = $request->validate([
            'timeframe' => [
                'nullable',
                'string',
                'in:' . implode(',', self::TIMEFRAMES),
            ],
            'per_page' => [
                'nullable',
                'integer',
                'min:1',
                'max:100',
            ],
            'page' => [
                'nullable',
                'integer',
                'min:1',
            ],
        ]);

        $marketInstrument = MarketInstrument::query()
            ->findOrFail($instrument);

        $query = CandleIngestionRun::query()
            ->where('instrument_id', $marketInstrument->id);

        if (!empty($validated['timeframe'])) {
            $query->where('timeframe', $validated['timeframe']);
        }

        $runs = $query
            ->orderByDesc('started_at')
            ->paginate($validated['per_page'] ?? 20);

        $runs->through(function (CandleIngestionRun $run) {
            return [
                'id' => $run->id,
                'timeframe' => $run->timeframe,
                'status' => $run->status,
                'started_at' => $run->started_at,
                'completed_at' => $run->completed_at,
                'requested_from' => $run->requested_from,
                'requested_to' => $run->requested_to,
                'received_count' => $run->received_count,
                'processed_count' => $run->processed_count,
                'inserted_count' => $run->inserted_count,
                'updated_count' => $run->updated_count,
                'skipped_count' => $run->skipped_count,
                'error_code' => $run->error_code,
            ];
        });

        return response()->json($runs);
    }


    /**
     * Retrieve persisted candle history for an instrument.
     */
    public function candles(
        Request $request,
        int $instrument,
    ): JsonResponse {
        $validated = $request->validate([
            'timeframe' => [
                'required',
                'string',
                'in:' . implode(',', self::TIMEFRAMES),
            ],
            'from' => [
                'nullable',
                'date',
            ],
            'to' => [
                'nullable',
                'date',
            ],
            'per_page' => [
                'nullable',
                'integer',
                'min:1',
                'max:500',
            ],
            'page' => [
                'nullable',
                'integer',
                'min:1',
            ],
        ]);

        // Validate the requested date range.
        $from = isset($validated['from'])
            ? Carbon::parse($validated['from'])->utc()
            : null;

        $to = isset($validated['to'])
            ? Carbon::parse($validated['to'])->utc()
            : null;

        if ($from !== null && $to !== null && $to->lt($from)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'to' => 'The ending timestamp must be after or equal to the starting timestamp.',
            ]);
        }

        $marketInstrument = MarketInstrument::query()
            ->findOrFail($instrument);

        $query = MarketCandle::query()
            ->where('instrument_id', $marketInstrument->id)
            ->where('timeframe', $validated['timeframe']);

        if ($from !== null) {
            $query->where('timestamp', '>=', $from);
        }

        if ($to !== null) {
            $query->where('timestamp', '<=', $to);
        }

        $candles = $query
            ->orderBy('timestamp')
            ->paginate($validated['per_page'] ?? 500);

        $candles->through(function (MarketCandle $candle) {
            return [
                'timestamp' => $candle->timestamp,
                'open' => $candle->open,
                'high' => $candle->high,
                'low' => $candle->low,
                'close' => $candle->close,
                'volume' => $candle->volume,
                'is_complete' => $candle->is_complete,
            ];
        });

        return response()->json($candles);
    }

}
