<?php

namespace App\Services\MarketData\Contracts;

use App\Models\CandleIngestionRun;

interface CandleIngestionRunRepository
{
    /**
     * Create a new ingestion run.
     */
    public function start(
        int $instrumentId,
        string $timeframe,
        ?\DateTimeInterface $from = null,
        ?\DateTimeInterface $to = null,
    ): CandleIngestionRun;

    /**
     * Record the number of candles received from the provider.
     */
    public function recordReceived(
        CandleIngestionRun $run,
        int $receivedCount,
    ): void;

    /**
     * Record the number of provider candles rejected during validation.
     */
    public function recordRejected(
        CandleIngestionRun $run,
        int $rejectedCount,
    ): void;

    /**
     * Record the result of processing one candle.
     */
    public function recordProcessed(
        CandleIngestionRun $run,
        string $result,
    ): void;

    /**
     * Mark an ingestion run as successfully completed.
     */
    public function complete(CandleIngestionRun $run): void;

    /**
     * Mark an ingestion run as failed or partially completed.
     */
    public function fail(
        CandleIngestionRun $run,
        string $errorCode,
    ): void;
}
