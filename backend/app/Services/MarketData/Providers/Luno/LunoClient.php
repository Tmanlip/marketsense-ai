<?php

namespace App\Services\MarketData\Providers\Luno;

use App\Services\MarketData\Exceptions\ProviderAuthenticationException;
use App\Services\MarketData\Exceptions\ProviderRateLimitException;
use App\Services\MarketData\Exceptions\ProviderUnavailableException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class LunoClient
{
    private const RETRY_LIMIT = 2;

    public function checkAuthentication(): void
    {
        if (!config('services.luno.auth_enabled', false)) {
            throw new ProviderAuthenticationException(
                'Luno authentication is not enabled.'
            );
        }

        $response = $this->getWithBackoff('/api/1/balance', []);

        $this->assertSuccessfulResponse($response);
    }

    public function getMarkets(?array $pairs = null): array
    {
        $parameters = [];
        if ($pairs !== null && $pairs !== []) {
            $parameters['pair'] = array_values($pairs);
        }

        $response = $this->getWithBackoff('/api/exchange/1/markets', $parameters);

        $this->assertSuccessfulResponse($response);

        $payload = $response->json();
        if (!is_array($payload)) {
            throw new ProviderUnavailableException('Luno market catalogue response was invalid.');
        }

        return $payload;
    }

    public function getCandles(
        string $pair,
        int $sinceMilliseconds,
        int $durationSeconds,
        int $pageLimit = 1000,
    ): array {
        $response = $this->getWithBackoff('/api/exchange/1/candles', [
                'pair' => $pair,
                'since' => $sinceMilliseconds,
                'duration' => $durationSeconds,
            ]);

        $this->assertSuccessfulResponse($response);

        $payload = $response->json();
        if (!is_array($payload)) {
            throw new ProviderUnavailableException('Luno candles response was invalid.');
        }

        $candles = $payload['candles'] ?? $payload;
        if (!is_array($candles)) {
            throw new ProviderUnavailableException('Luno candles response was invalid.');
        }

        return array_slice($candles, 0, $pageLimit);
    }

    private function request(): PendingRequest
    {
        $request = Http::acceptJson()
            ->connectTimeout((int) config('services.luno.connect_timeout', 5))
            ->timeout((int) config('services.luno.timeout', 15))
            ->baseUrl(rtrim((string) config('services.luno.base_url'), '/'));

        if (config('services.luno.auth_enabled', false)) {
            $keyId = config('services.luno.api_key_id');
            $keySecret = config('services.luno.api_key_secret');

            if (!is_string($keyId) || $keyId === ''
                || !is_string($keySecret) || $keySecret === ''
            ) {
                throw new ProviderAuthenticationException(
                    'Luno authentication is enabled but local credentials are incomplete.'
                );
            }

            $request = $request->withBasicAuth($keyId, $keySecret);
        }

        return $request;
    }

    private function getWithBackoff(string $url, array $parameters): Response
    {
        for ($attempt = 0; $attempt <= self::RETRY_LIMIT; $attempt++) {
            try {
                $response = $this->request()->get($url, $parameters);
            } catch (\Illuminate\Http\Client\ConnectionException $exception) {
                if ($attempt === self::RETRY_LIMIT) {
                    throw new ProviderUnavailableException(
                        'Luno could not be reached.',
                        previous: $exception,
                    );
                }

                $this->waitBeforeRetry($attempt);
                continue;
            }

            if (($response->status() === 429 || $response->serverError())
                && $attempt < self::RETRY_LIMIT
            ) {
                $this->waitBeforeRetry($attempt);
                continue;
            }

            return $response;
        }

        throw new ProviderUnavailableException('Luno request exhausted its bounded retries.');
    }

    private function waitBeforeRetry(int $attempt): void
    {
        $milliseconds = app()->environment('testing') ? 1 : 1000 * (2 ** $attempt);
        usleep($milliseconds * 1000);
    }

    private function assertSuccessfulResponse(Response $response): void
    {
        if ($response->status() === 401 || $response->status() === 403) {
            throw new ProviderAuthenticationException(
                'Luno authentication is required or the configured read-only key is not authorized.'
            );
        }

        if ($response->status() === 429) {
            throw new ProviderRateLimitException('Luno market-data rate limit reached.');
        }

        if ($response->serverError()) {
            throw new ProviderUnavailableException('Luno is temporarily unavailable.');
        }

        if (!$response->successful()) {
            throw new ProviderUnavailableException('Luno market-data request failed.');
        }
    }
}
