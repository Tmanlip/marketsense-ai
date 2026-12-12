<?php

namespace App\Jobs;

use App\Models\InstrumentDiscoveryRun;
use App\Services\MarketData\Contracts\EtfCatalogueProvider;
use App\Services\MarketData\Contracts\MarketCatalogueProvider;
use App\Services\MarketData\Exceptions\InvalidProviderResponseException;
use App\Services\MarketData\Exceptions\ProviderAuthenticationException;
use App\Services\MarketData\Exceptions\ProviderRateLimitException;
use App\Services\MarketData\Exceptions\ProviderUnavailableException;
use App\Services\MarketData\InstrumentDiscoveryService;
use App\Services\MarketData\ProviderRegistry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class InstrumentDiscoveryJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(
        public readonly int $discoveryRunId,
    ) {
        $this->onQueue('market-data');
    }

    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(
        ProviderRegistry $registry,
        InstrumentDiscoveryService $discovery,
    ): void {
        $run = InstrumentDiscoveryRun::query()
            ->find($this->discoveryRunId);

        if ($run === null || in_array(
            $run->status,
            ['succeeded', 'failed'],
            true
        )) {
            return;
        }

        if ($run->status === 'queued') {
            $run->update([
                'status' => 'running',
                'started_at' => now(),
            ]);
        }

        $provider = $registry->resolve($run->provider_code);

        if ($run->category === 'etf') {
            if (!$provider instanceof EtfCatalogueProvider) {
                throw new InvalidProviderResponseException(
                    'Provider does not support ETF catalogue discovery.'
                );
            }

            $result = $discovery->discoverEtfs(
                $provider,
                $run->market,
                $run->filters['market_page_size'] ?? 500,
            );
        } elseif ($run->market !== null) {
            if (!$provider instanceof MarketCatalogueProvider) {
                throw new InvalidProviderResponseException(
                    'Provider does not support market catalogue discovery.'
                );
            }

            $result = $discovery->discoverMarket(
                $provider,
                $run->market,
                $run->filters['market_page_size'] ?? 300,
            );
        } else {
            $result = $discovery->discover(
                $provider,
                $run->filters ?? [],
            );
        }

        $instrumentCount = $result['instrument_count'];

        $run->update([
            'status' => 'succeeded',
            'total_count' => $instrumentCount,
            'persisted_count' => $instrumentCount,
            'completed_at' => now(),
            'error_code' => null,
        ]);
    }

    public function failed(Throwable $exception): void
    {
        $run = InstrumentDiscoveryRun::query()
            ->find($this->discoveryRunId);

        if ($run === null || $run->status === 'succeeded') {
            return;
        }

        $errorCode = match (true) {
            $exception instanceof ProviderAuthenticationException
                => 'authentication_required',

            $exception instanceof ProviderRateLimitException
                => 'rate_limited',

            $exception instanceof ProviderUnavailableException
                => 'provider_unavailable',

            $exception instanceof InvalidProviderResponseException
                => 'invalid_provider_response',

            default => 'discovery_failed',
        };

        $run->update([
            'status' => 'failed',
            'completed_at' => now(),
            'error_code' => $errorCode,
        ]);
    }
}
