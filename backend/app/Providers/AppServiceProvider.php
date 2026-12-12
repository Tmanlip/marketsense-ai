<?php

namespace App\Providers;

use App\Services\MarketData\Contracts\InstrumentRepository;
use App\Services\MarketData\InstrumentDiscoveryService;
use App\Services\MarketData\Persistence\EloquentInstrumentRepository;
use App\Services\MarketData\Contracts\CandleRepository;
use App\Services\MarketData\Persistence\EloquentCandleRepository;
use App\Services\MarketData\Contracts\MarketInstrumentRepository;
use App\Services\MarketData\Persistence\EloquentMarketInstrumentRepository;
use App\Services\MarketData\CandleIngestionService;
use App\Services\MarketData\ProviderRegistry;
use App\Services\MarketData\Providers\Luno\LunoClient;
use App\Services\MarketData\Providers\Luno\LunoMarketDataProvider;
use App\Services\MarketData\Providers\Moomoo\MoomooClient;
use App\Services\MarketData\Providers\Moomoo\MoomooAuthService;
use App\Services\MarketData\Providers\Moomoo\MoomooMarketDataProvider;
use App\Services\MarketData\Providers\Moomoo\MoomooInstrumentEnrichmentService;
use App\Services\MarketData\Providers\Moomoo\MoomooResponseMapper;
use App\Services\MarketData\Providers\Moomoo\MoomooTokenStore;
use App\Services\MarketData\Providers\Moomoo\MoomooRegistrationService;
use Illuminate\Support\ServiceProvider;
use App\Services\MarketData\Contracts\CandleIngestionRunRepository;
use App\Services\MarketData\Persistence\EloquentCandleIngestionRunRepository;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LunoClient::class);
        $this->app->singleton(LunoMarketDataProvider::class);
        $this->app->singleton(MoomooClient::class);
        $this->app->singleton(MoomooTokenStore::class);
        $this->app->singleton(MoomooAuthService::class);
        $this->app->singleton(MoomooRegistrationService::class);
        $this->app->singleton(MoomooResponseMapper::class);
        $this->app->singleton(MoomooMarketDataProvider::class);
        $this->app->singleton(MoomooInstrumentEnrichmentService::class);
        $this->app->singleton(
            InstrumentRepository::class,
            EloquentInstrumentRepository::class,
        );
        $this->app->singleton(InstrumentDiscoveryService::class);
        $this->app->singleton(
            CandleRepository::class,
            EloquentCandleRepository::class,
        );
        $this->app->singleton(
            MarketInstrumentRepository::class,
            EloquentMarketInstrumentRepository::class,
        );

        $this->app->singleton(
            CandleIngestionRunRepository::class,
            EloquentCandleIngestionRunRepository::class,
        );

        $this->app->singleton(ProviderRegistry::class);
        $this->app->singleton(CandleIngestionService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
