<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Throwable;

class SystemHealthController extends Controller
{
    public function show(): JsonResponse
    {
        $checks = [
            'database' => 'unavailable',
            'redis' => 'unavailable',
            'forecasting_api' => 'unavailable',
        ];

        // PostgreSQL connectivity
        try {
            DB::select('SELECT 1');
            $checks['database'] = 'connected';
        } catch (Throwable $exception) {
            // Do not expose internal database errors.
        }

        // Redis connectivity
        try {
            Redis::connection()->ping();
            $checks['redis'] = 'connected';
        } catch (Throwable $exception) {
            // Do not expose internal Redis errors.
        }

        // FastAPI connectivity
        try {
            $baseUrl = rtrim(
                config('services.analytics.base_url'),
                '/'
            );

            $response = Http::acceptJson()
                ->timeout(2)
                ->get($baseUrl . '/health');

            if ($response->successful()) {
                $checks['forecasting_api'] = 'connected';
            }
        } catch (Throwable $exception) {
            // Do not expose internal service errors.
        }

        $healthy = collect($checks)->every(
            fn ($status) => $status === 'connected'
        );

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'service' => 'MarketSense AI API',
            'version' => '0.1.0',
            'timestamp' => now()->utc()->toISOString(),
            'dependencies' => $checks,
        ], $healthy ? 200 : 503);
    }
}
