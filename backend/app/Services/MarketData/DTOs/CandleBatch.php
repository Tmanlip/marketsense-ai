<?php

namespace App\Services\MarketData\DTOs;

final class CandleBatch
{
    /**
     * @param array<NormalizedCandle> $candles
     */
    public function __construct(
        public readonly array $candles,
        public readonly int $receivedCount,
        public readonly int $rejectedCount = 0,
    ) {
        if ($receivedCount < 0 || $rejectedCount < 0) {
            throw new \InvalidArgumentException(
                'Candle batch counts cannot be negative.'
            );
        }

        if ($rejectedCount > $receivedCount) {
            throw new \InvalidArgumentException(
                'Rejected candle count cannot exceed received count.'
            );
        }

        foreach ($candles as $candle) {
            if (!$candle instanceof NormalizedCandle) {
                throw new \InvalidArgumentException(
                    'Candle batch contains an invalid candle.'
                );
            }
        }

        if (count($candles) + $rejectedCount > $receivedCount) {
            throw new \InvalidArgumentException(
                'Candle batch counts are inconsistent.'
            );
        }
    }
}
