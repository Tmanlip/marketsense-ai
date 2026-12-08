<?php

namespace App\Services\MarketData\Persistence;

use App\Models\CandleIngestionRun;
use App\Services\MarketData\Contracts\CandleIngestionRunRepository;

class EloquentCandleIngestionRunRepository implements CandleIngestionRunRepository
{
    public function start(
        int $instrumentId,
        string $timeframe,
        ?\DateTimeInterface $from = null,
        ?\DateTimeInterface $to = null,
    ): CandleIngestionRun {
        return CandleIngestionRun::create([
            'instrument_id' => $instrumentId,
            'timeframe' => $timeframe,
            'status' => 'running',
            'started_at' => now(),
            'requested_from' => $from,
            'requested_to' => $to,
        ]);
    }

    public function recordReceived(
        CandleIngestionRun $run,
        int $receivedCount,
    ): void {
        $run->received_count = $receivedCount;
        $run->save();
    }

    public function recordProcessed(
        CandleIngestionRun $run,
        string $result,
    ): void {
        if (!in_array($result, ['inserted', 'updated', 'skipped'], true)) {
            throw new \InvalidArgumentException(
                'Invalid candle persistence result.'
            );
        }

        $counter = $result . '_count';

        $run->processed_count++;
        $run->{$counter}++;
        $run->save();
    }

    public function complete(CandleIngestionRun $run): void
    {
        $run->status = 'succeeded';
        $run->completed_at = now();
        $run->save();
    }

    public function fail(
        CandleIngestionRun $run,
        string $errorCode,
    ): void {
        $run->status = $run->processed_count > 0
            ? 'partial'
            : 'failed';

        $run->completed_at = now();
        $run->error_code = $errorCode;
        $run->save();
    }
}