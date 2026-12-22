
<?php

use App\Http\Controllers\Api\V1\AuthenticationController;
use App\Http\Controllers\Api\V1\InstrumentController;
use App\Http\Controllers\Api\V1\MarketDataOperationsController;
use App\Http\Controllers\Api\V1\MoomooOAuthController;
use App\Http\Controllers\Api\V1\ProviderController;
use App\Http\Controllers\Api\V1\SystemHealthController;
use App\Http\Controllers\Api\V1\WatchlistController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    // Public system health endpoint
    Route::get('/health', [SystemHealthController::class, 'show']);

    // Authenticated user endpoint
    Route::get('/user', function (Request $request) {
        return $request->user();
    })->middleware('auth:sanctum');

    Route::get(
        '/providers/moomoo/oauth/authorize',
        [MoomooOAuthController::class, 'authorize']
    )->middleware('auth:sanctum');

    Route::get(
        '/providers/moomoo/oauth/callback',
        [MoomooOAuthController::class, 'callback']
    );

    Route::post(
        '/providers/moomoo/oauth/refresh',
        [MoomooOAuthController::class, 'refresh']
    )->middleware('auth:sanctum');

    Route::post(
        '/providers/moomoo/oauth/register',
        [MoomooOAuthController::class, 'register']
    )->middleware('auth:sanctum');

    Route::get(
        '/providers/moomoo/oauth/status',
        [MoomooOAuthController::class, 'status']
    )->middleware('auth:sanctum');

    Route::get(
        '/providers',
        [ProviderController::class, 'status']
    )->middleware('auth:sanctum');

    Route::post(
        '/providers/luno/diagnostics',
        [ProviderController::class, 'checkLunoDiagnostics']
    )->middleware('auth:sanctum');

    Route::post(
        '/providers/discover',
        [ProviderController::class, 'discover']
    )->middleware('auth:sanctum');

    Route::get('/providers/discover/{run}', [ProviderController::class, 'showDiscoveryRun'])
        ->middleware('auth:sanctum');

    Route::post(
        '/providers/candles/sync',
        [ProviderController::class, 'sync']
    )->middleware('auth:sanctum');

    Route::get(
        '/market-instruments',
        [InstrumentController::class, 'index']
    )->middleware('auth:sanctum');

    Route::get(
        '/watchlist',
        [WatchlistController::class, 'index']
    )->middleware('auth:sanctum');

    Route::post(
        '/watchlist/items',
        [WatchlistController::class, 'store']
    )->middleware('auth:sanctum');

    Route::delete(
        '/watchlist/items/{marketInstrument}',
        [WatchlistController::class, 'destroy']
    )->middleware('auth:sanctum');

    Route::get(
        '/market-instruments/{instrument}/freshness',
        [MarketDataOperationsController::class, 'freshness']
    )->middleware('auth:sanctum');

    Route::get(
        '/market-instruments/{instrument}/candle-timeframes',
        [MarketDataOperationsController::class, 'candleTimeframes']
    )->middleware('auth:sanctum');

    Route::get(
        '/market-instruments/{instrument}/ingestion-runs',
        [MarketDataOperationsController::class, 'ingestionRuns']
    )->middleware('auth:sanctum');

    Route::get(
        '/market-instruments/{instrument}/candles',
        [MarketDataOperationsController::class, 'candles']
    )->middleware('auth:sanctum');

    // Authentication
    Route::post(
        '/login',
        [AuthenticationController::class, 'login']
    )->middleware('throttle:10,1');

    Route::post(
        '/logout',
        [AuthenticationController::class, 'logout']
    )->middleware('auth:sanctum');
});
