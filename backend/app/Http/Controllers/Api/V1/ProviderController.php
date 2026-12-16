<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Jobs\InstrumentDiscoveryJob;
use App\Models\InstrumentDiscoveryRun;
use App\Services\MarketData\CandleIngestionService;
use App\Services\MarketData\Exceptions\InvalidProviderResponseException;
use App\Services\MarketData\Exceptions\ProviderAuthenticationException;
use App\Services\MarketData\Exceptions\ProviderRateLimitException;
use App\Services\MarketData\Exceptions\ProviderUnavailableException;
use App\Services\MarketData\ProviderRegistry;
use App\Services\MarketData\Providers\Luno\LunoClient;
use App\Services\MarketData\Providers\Moomoo\MoomooAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use App\Models\MarketInstrument;
use App\Services\MarketData\ProviderTimeframeCapabilities;
use Throwable;

class ProviderController extends Controller
{
    public function checkLunoDiagnostics(LunoClient $lunoClient): JsonResponse
    {
        $baseUrl = config('services.luno.base_url');
        $baseUrlConfigured = is_string($baseUrl) && $baseUrl !== '';
        $authEnabled = (bool) config('services.luno.auth_enabled', false);
        $credentialsConfigured = is_string(config('services.luno.api_key_id'))
            && config('services.luno.api_key_id') !== ''
            && is_string(config('services.luno.api_key_secret'))
            && config('services.luno.api_key_secret') !== '';
        $configured = $baseUrlConfigured
            && (!$authEnabled || $credentialsConfigured);

        if (!$authEnabled || !$configured) {
            return $this->lunoDiagnosticsResponse(
                $configured,
                'not_configured',
                'not_checked',
                $authEnabled ? 'configuration_incomplete' : null,
            );
        }

        try {
            $lunoClient->checkAuthentication();
        } catch (ProviderAuthenticationException) {
            return $this->lunoDiagnosticsResponse(
                true,
                'failed',
                'reachable',
                'authentication_failed',
            );
        } catch (ProviderRateLimitException) {
            return $this->lunoDiagnosticsResponse(
                true,
                'not_checked',
                'reachable',
                'rate_limited',
            );
        } catch (ProviderUnavailableException) {
            return $this->lunoDiagnosticsResponse(
                true,
                'not_checked',
                'unavailable',
                'provider_unavailable',
            );
        }

        return $this->lunoDiagnosticsResponse(
            true,
            'connected',
            'reachable',
            null,
        );
    }

    public function status(
        ProviderRegistry $registry,
        MoomooAuthService $moomooAuth,
    ): JsonResponse {
        $providers = [];

        foreach (['luno', 'moomoo'] as $code) {
            try {
                $provider = $registry->resolve($code);
            } catch (Throwable) {
                $providers[$code] = [
                    'enabled' => false,
                    'configured' => false,
                    'capabilities' => [],
                    'reachability' => 'not_checked',
                ];

                continue;
            }

            $providers[$code] = [
                'enabled' => true,
                'capabilities' => $provider->capabilities(),
            ];

            if ($code === 'luno') {
                $authEnabled = (bool) config('services.luno.auth_enabled', false);
                $keyId = config('services.luno.api_key_id');
                $keySecret = config('services.luno.api_key_secret');
                $baseUrl = config('services.luno.base_url');

                $credentialsConfigured = is_string($keyId)
                    && $keyId !== ''
                    && is_string($keySecret)
                    && $keySecret !== '';

                $configured = is_string($baseUrl)
                    && $baseUrl !== ''
                    && (!$authEnabled || $credentialsConfigured);

                $providers[$code] = array_merge($providers[$code], [
                    'configured' => $configured,
                    'authentication_mode' => $authEnabled
                        ? 'basic_auth'
                        : 'public',
                    'authorization_status' => !$authEnabled
                        ? 'not_required'
                        : ($credentialsConfigured
                            ? 'configured_unverified'
                            : 'credentials_missing'),
                    'reachability' => 'not_checked',
                ]);
            }

            if ($code === 'moomoo') {
                // Market-data requests use the application-wide default token.
                $oauth = $moomooAuth->getStatus('default');

                $authorizationStatus = match (true) {
                    $oauth['access_token_valid'] => 'authorized',
                    $oauth['refresh_available'] => 'refresh_available',
                    $oauth['authorized'] => 'reauthorization_required',
                    default => 'not_authorized',
                };

                $providers[$code] = array_merge($providers[$code], [
                    'configured' => $oauth['configured'],
                    'authentication_mode' => 'oauth',
                    'authorized' => $oauth['authorized'],
                    'access_token_valid' => $oauth['access_token_valid'],
                    'refresh_available' => $oauth['refresh_available'],
                    'authorization_status' => $authorizationStatus,
                    'scope' => $oauth['scope'],
                    'reachability' => 'not_checked',
                ]);
            }
        }

        return response()->json([
            'providers' => $providers,
        ]);
    }

    public function discover(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'provider' => ['required', 'string', 'in:luno,moomoo'],
            'category' => ['nullable', 'string', 'in:etf'],
            'keyword' => ['nullable', 'string', 'max:200'],
            'pairs' => ['nullable', 'array', 'max:100'],
            'pairs.*' => ['string', 'max:50'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:100'],
            'market' => [
                'nullable',
                'string',
                'in:HK,US,MY,JP,AU,SG,CA,CN',
            ],
            'market_page_size' => [
                'nullable',
                'integer',
                'min:1',
                'max:500',
            ],
        ]);

        $providerCode = $validated['provider'];
        $category = $validated['category'] ?? null;
        $market = $validated['market'] ?? null;
        $keyword = $validated['keyword'] ?? null;

        if ($category === 'etf') {
            if ($providerCode !== 'moomoo') {
                throw ValidationException::withMessages([
                    'provider' => 'ETF catalogue discovery is only supported by Moomoo.',
                ]);
            }

            if ($market === null) {
                throw ValidationException::withMessages([
                    'market' => 'A market is required for ETF catalogue discovery.',
                ]);
            }

            if ($keyword !== null) {
                throw ValidationException::withMessages([
                    'keyword' => 'Use either keyword discovery or ETF catalogue discovery, not both.',
                ]);
            }
        } elseif ($market !== null) {
            if ($providerCode !== 'moomoo') {
                throw ValidationException::withMessages([
                    'market' => 'Market catalogue discovery is only supported by Moomoo.',
                ]);
            }

            if (!in_array($market, ['HK', 'US', 'MY'], true)) {
                throw ValidationException::withMessages([
                    'market' => 'Stock catalogue discovery currently supports HK, US and MY only.',
                ]);
            }

            if ($keyword !== null) {
                throw ValidationException::withMessages([
                    'keyword' => 'Use either keyword discovery or market catalogue discovery, not both.',
                ]);
            }
        }

        if (
            $providerCode === 'moomoo'
            && $category === null
            && $market === null
            && empty($keyword)
        ) {
            throw ValidationException::withMessages([
                'keyword' => 'A Moomoo search keyword is required.',
            ]);
        }

        // Store only the parameters required by the discovery job.
        if ($category === 'etf' || $market !== null) {
            $filters = [
                'market_page_size' => $validated['market_page_size']
                    ?? ($category === 'etf' ? 500 : 300),
            ];
        } elseif ($providerCode === 'luno') {
            $filters = [
                'pairs' => $validated['pairs'] ?? null,
            ];
        } else {
            $filters = [
                'keyword' => $keyword,
                'page_size' => $validated['page_size'] ?? 10,
            ];
        }

        $run = InstrumentDiscoveryRun::query()->create([
            'user_id' => $request->user()->id,
            'provider_code' => $providerCode,
            'category' => $category,
            'market' => $market,
            'filters' => $filters,
            'status' => 'queued',
        ]);

        InstrumentDiscoveryJob::dispatch($run->id);

        return response()->json([
            'run_id' => $run->id,
            'status' => $run->status,
            'status_url' => url("/api/v1/providers/discover/{$run->id}"),
        ], 202);
    }

    public function showDiscoveryRun(
        Request $request,
        int $run,
    ): JsonResponse {
        $discoveryRun = InstrumentDiscoveryRun::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($run);

        return response()->json([
            'run_id' => $discoveryRun->id,
            'provider' => $discoveryRun->provider_code,
            'category' => $discoveryRun->category,
            'market' => $discoveryRun->market,
            'status' => $discoveryRun->status,
            'total_count' => $discoveryRun->total_count,
            'persisted_count' => $discoveryRun->persisted_count,
            'error_code' => $discoveryRun->error_code,
            'started_at' => $discoveryRun->started_at,
            'completed_at' => $discoveryRun->completed_at,
            'created_at' => $discoveryRun->created_at,
        ]);
    }

    public function sync(
        Request $request,
        CandleIngestionService $ingestion,
        ProviderTimeframeCapabilities $timeframeCapabilities,
    ): JsonResponse {
        $validated = $request->validate([
            'instrument_id' => ['required', 'integer', 'min:1'],
            'timeframe' => ['required', 'string', 'max:10'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $marketInstrument = MarketInstrument::query()
            ->findOrFail((int) $validated['instrument_id']);

        if (!$timeframeCapabilities->supports(
            $marketInstrument,
            $validated['timeframe'],
        )) {
            throw ValidationException::withMessages([
                'timeframe' => [
                    "The {$validated['timeframe']} timeframe is not supported by the {$marketInstrument->provider->code} provider.",
                ],
            ]);
        }

        $from = isset($validated['from'])
            ? Carbon::parse($validated['from'])->utc()
            : null;

        $to = isset($validated['to'])
            ? Carbon::parse($validated['to'])->utc()
            : null;

        try {
            $result = $ingestion->sync(
                (int) $validated['instrument_id'],
                $validated['timeframe'],
                $from,
                $to,
            );

            return response()->json($result);
        } catch (ProviderAuthenticationException $exception) {
            return $this->providerError(
                'authentication_required',
                'Provider authorization is required.',
                401,
            );
        } catch (ProviderRateLimitException $exception) {
            return $this->providerError(
                'rate_limited',
                'Provider rate limit reached.',
                429,
            );
        } catch (ProviderUnavailableException|InvalidProviderResponseException $exception) {
            Log::warning('Market instrument discovery failed.', [
                'provider' => $marketInstrument->provider->code,
                'exception' => get_class($exception),
                'message' => $exception->getMessage(),
            ]);

            return $this->providerError(
                'provider_unavailable',
                'Provider data is unavailable.',
                502,
            );
        } catch (Throwable $exception) {
            Log::error('Unexpected market discovery exception.', [
                'provider' => $marketInstrument->provider->code,
                'exception' => get_class($exception),
                'message' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }

    private function providerError(
        string $code,
        string $message,
        int $status,
    ): JsonResponse {
        return response()->json([
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ], $status);
    }

    private function lunoDiagnosticsResponse(
        bool $configured,
        string $authenticationStatus,
        string $reachability,
        ?string $errorCode,
    ): JsonResponse {
        $checked = $reachability !== 'not_checked';

        return response()->json([
            'provider' => 'luno',
            'configured' => $configured,
            'authentication_status' => $authenticationStatus,
            'reachability' => $reachability,
            'error_code' => $errorCode,
            'checked_at' => $checked
                ? Carbon::now('UTC')->toIso8601String()
                : null,
        ]);
    }
}
