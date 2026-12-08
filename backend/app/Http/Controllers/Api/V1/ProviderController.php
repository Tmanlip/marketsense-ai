<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\MarketData\CandleIngestionService;
use App\Services\MarketData\Exceptions\InvalidProviderResponseException;
use App\Services\MarketData\Exceptions\ProviderAuthenticationException;
use App\Services\MarketData\Exceptions\ProviderRateLimitException;
use App\Services\MarketData\Exceptions\ProviderUnavailableException;
use App\Services\MarketData\Contracts\MarketCatalogueProvider;
use App\Services\MarketData\InstrumentDiscoveryService;
use App\Services\MarketData\ProviderRegistry;
use Illuminate\Support\Facades\Log;
use App\Services\MarketData\Providers\Moomoo\MoomooAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Throwable;

class ProviderController extends Controller
{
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


    public function discover(
        Request $request,
        ProviderRegistry $registry,
        InstrumentDiscoveryService $discovery,
    ): JsonResponse {
        $validated = $request->validate([
            'provider' => ['required', 'string', 'in:luno,moomoo'],
            'keyword' => ['nullable', 'string', 'max:200'],
            'pairs' => ['nullable', 'array', 'max:100'],
            'pairs.*' => ['string', 'max:50'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:100'],
            'market' => ['nullable', 'string', 'in:HK,US,MY'],
            'market_page_size' => ['nullable', 'integer', 'min:1', 'max:300'],
        ]);

        $market = $validated['market'] ?? null;
        $keyword = $validated['keyword'] ?? null;

        if ($market !== null && $validated['provider'] !== 'moomoo') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'market' => 'Market catalogue discovery is only supported by Moomoo.',
            ]);
        }

        if ($market !== null && $keyword !== null) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'keyword' => 'Use either keyword discovery or market catalogue discovery, not both.',
            ]);
        }

        if ($validated['provider'] === 'moomoo' && $market === null
            && empty($keyword)
        ) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'keyword' => 'A Moomoo search keyword is required.',
            ]);
        }

        try {
            $provider = $registry->resolve($validated['provider']);

            if ($market !== null) {
                if (!$provider instanceof MarketCatalogueProvider) {
                    throw new InvalidProviderResponseException(
                        'Provider does not support market catalogue discovery.'
                    );
                }

                $result = $discovery->discoverMarket(
                    $provider,
                    $market,
                    $validated['market_page_size'] ?? 300,
                );
            } else {
                $filters = $validated['provider'] === 'luno'
                    ? ['pairs' => $validated['pairs'] ?? null]
                    : [
                        'keyword' => $keyword,
                        'page_size' => $validated['page_size'] ?? 10,
                    ];

                $result = $discovery->discover($provider, $filters);
            }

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
            \Illuminate\Support\Facades\Log::warning(
                'Market instrument discovery failed.',
                [
                    'provider' => $validated['provider'],
                    'market' => $validated['market'] ?? null,
                    'exception' => get_class($exception),
                    'message' => $exception->getMessage(),
                ]
            );

            return $this->providerError(
                'provider_unavailable',
                'Provider data is unavailable.',
                502,
            );
        }
    }

    public function sync(
        Request $request,
        CandleIngestionService $ingestion,
    ): JsonResponse {
        $validated = $request->validate([
            'instrument_id' => ['required', 'integer', 'min:1'],
            'timeframe' => [
                'required',
                'string',
                'in:1m,3m,5m,10m,15m,30m,1h,2h,3h,4h,8h,1d,3d,1w,1mo',
            ],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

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
                'provider' => $validated['provider'],
                'market' => $validated['market'] ?? null,
                'exception' => get_class($exception),
                'message' => $exception->getMessage(),
            ]);

            return $this->providerError(
                'provider_unavailable',
                'Provider data is unavailable.',
                502,
            );
        }

        catch (\Throwable $exception) {
            Log::error('Unexpected market discovery exception.', [
                'provider' => $validated['provider'],
                'market' => $validated['market'] ?? null,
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
}
