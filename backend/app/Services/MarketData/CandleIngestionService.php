<?php

namespace App\Services\MarketData;

use App\Services\MarketData\Contracts\CandleRepository;
use App\Services\MarketData\Contracts\CandleIngestionRunRepository;
use App\Services\MarketData\Contracts\MarketInstrumentRepository;
use App\Services\MarketData\DTOs\NormalizedCandle;
use App\Services\MarketData\Exceptions\InvalidProviderResponseException;
use App\Services\MarketData\Exceptions\MoomooUnauthorizedException;
use App\Services\MarketData\Exceptions\ProviderAuthenticationException;
use App\Services\MarketData\Exceptions\ProviderRateLimitException;
use App\Services\MarketData\Exceptions\ProviderUnavailableException;
use DateTimeInterface;
use Throwable;
use App\Services\MarketData\Contracts\CandleBatchProvider;

class CandleIngestionService
{
    public function __construct(
        private readonly ProviderRegistry $providers,
        private readonly CandleRepository $candles,
        private readonly MarketInstrumentRepository $instrumentRepository,
        private readonly CandleIngestionRunRepository $ingestionRuns,
    ) {
    }

    public function sync(
        int $instrumentId,
        string $timeframe,
        ?DateTimeInterface $from = null,
        ?DateTimeInterface $to = null,
    ): array {
        if ($from !== null && $to !== null && $to < $from) {
            throw new InvalidProviderResponseException(
                'Candle range end must not be before its start.'
            );
        }

        $instrument = $this->instrumentRepository->findWithProvider($instrumentId);

        if ($instrument === null) {
            throw new InvalidProviderResponseException(
                'Market instrument does not exist.'
            );
        }

        if (!$instrument->active) {
            throw new InvalidProviderResponseException(
                'Market instrument is unavailable.'
            );
        }

        $providerCode = $instrument->provider?->code;

        if (!is_string($providerCode) || $providerCode === '') {
            throw new InvalidProviderResponseException(
                'Market instrument provider is invalid.'
            );
        }

        // Create the ingestion record only after instrument validation.
        $run = $this->ingestionRuns->start(
            $instrumentId,
            $timeframe,
            $from,
            $to,
        );

        try {
            $provider = $this->providers->resolve($providerCode);

            if ($provider instanceof CandleBatchProvider) {
                $batch = $provider->getCandleBatch(
                    $instrument->provider_symbol,
                    $timeframe,
                    $from,
                    $to
                );

                $normalized = $batch->candles;
                $receivedCount = $batch->receivedCount;
                $rejectedCount = $batch->rejectedCount;
            } else {
                $normalized = $provider->getCandles(
                    $instrument->provider_symbol,
                    $timeframe,
                    $from,
                    $to
                );

                $receivedCount = count($normalized);
                $rejectedCount = 0;
            }

            $this->ingestionRuns->recordReceived($run, $receivedCount);

            if ($rejectedCount > 0) {
                $this->ingestionRuns->recordRejected($run, $rejectedCount);
            }

            $counts = [
                'inserted' => 0,
                'updated' => 0,
                'skipped' => 0,
            ];

            foreach ($normalized as $candle) {
                if (!$candle instanceof NormalizedCandle) {
                    throw new InvalidProviderResponseException(
                        'Candle ingestion received an invalid normalized candle.'
                    );
                }

                if (
                    $candle->providerCode !== $providerCode
                    || $candle->providerSymbol !== $instrument->provider_symbol
                    || $candle->timeframe !== $timeframe
                ) {
                    throw new InvalidProviderResponseException(
                        'Candle provider identity or timeframe does not match the selected instrument.'
                    );
                }

                $result = $this->candles->persist(
                    $instrumentId,
                    $candle,
                );

                if (!array_key_exists($result, $counts)) {
                    throw new InvalidProviderResponseException(
                        'Candle persistence returned an invalid result.'
                    );
                }

                $counts[$result]++;

                $this->ingestionRuns->recordProcessed(
                    $run,
                    $result,
                );
            }

            $this->ingestionRuns->complete($run);

            return [
                'received_count' => $receivedCount,
                'rejected_count' => $rejectedCount,
                'inserted_count' => $counts['inserted'],
                'updated_count' => $counts['updated'],
                'skipped_count' => $counts['skipped'],
                'processed_count' => array_sum($counts),
                'ingestion_run_id' => $run->getKey(),
                'status' => $rejectedCount > 0 ? 'partial' : 'succeeded',
            ];
        } catch (Throwable $exception) {
            $errorCode = match (true) {
                $exception instanceof MoomooUnauthorizedException =>
                    'provider_unauthorized',

                $exception instanceof ProviderAuthenticationException =>
                    'provider_authentication_failed',

                $exception instanceof ProviderRateLimitException =>
                    'provider_rate_limited',

                $exception instanceof ProviderUnavailableException =>
                    'provider_unavailable',

                $exception instanceof InvalidProviderResponseException =>
                    'invalid_provider_response',

                default => 'ingestion_failed',
            };

            // Preserve the original exception if history recording also fails.
            try {
                $this->ingestionRuns->fail($run, $errorCode);
            } catch (Throwable) {
                // Do not mask the original ingestion exception.
            }

            throw $exception;
        }
    }
}
