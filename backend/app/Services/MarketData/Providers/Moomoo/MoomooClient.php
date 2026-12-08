<?php

namespace App\Services\MarketData\Providers\Moomoo;

use App\Services\MarketData\Exceptions\ProviderAuthenticationException;
use App\Services\MarketData\Exceptions\ProviderRateLimitException;
use App\Services\MarketData\Exceptions\ProviderUnavailableException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use App\Services\MarketData\Exceptions\MoomooUnauthorizedException;
use App\Services\MarketData\Exceptions\InvalidProviderResponseException;

class MoomooClient
{
    private const RETRY_LIMIT = 2;

    public function searchQuote(
        string $keyword,
        int $pageSize = 10,
        ?string $accessToken = null,
    ): array
    {
        if ($keyword === '' || strlen($keyword) > 200) {
            throw new \InvalidArgumentException('Moomoo search keyword is invalid.');
        }

        if ($pageSize < 1 || $pageSize > 100) {
            throw new \InvalidArgumentException('Moomoo search page size is invalid.');
        }

        $response = $this->getWithBackoff('/api/v1.0/quote/search-quote', [
            'keyword' => $keyword,
            'page_size' => $pageSize,
        ], $accessToken);

        return $this->decodeResponse($response, 'Moomoo instrument search');
    }

    public function stockScreen(
        array $parameters,
        ?string $accessToken = null,
    ): array {
        $allowed = [
            'screen_queries',
            'retrieve_queries',
            'sort',
            'sorts',
            'next_key',
            'limit',
            'watchlist_stock_ids',
            'holding_stock_ids',
            'user_stock_list_mode',
        ];

        foreach (array_keys($parameters) as $parameter) {
            if (!in_array($parameter, $allowed, true)) {
                throw new \InvalidArgumentException(
                    'Unsupported Moomoo stock screen parameter.'
                );
            }
        }

        if (!isset($parameters['screen_queries'])
            || !is_array($parameters['screen_queries'])
            || $parameters['screen_queries'] === []
        ) {
            throw new \InvalidArgumentException(
                'Moomoo stock screen requires screen_queries.'
            );
        }

        $limit = $parameters['limit'] ?? 200;

        if (!is_int($limit) || $limit < 1 || $limit > 300) {
            throw new \InvalidArgumentException(
                'Moomoo stock screen limit must be between 1 and 300.'
            );
        }

        if (isset($parameters['next_key'])
            && (!is_string($parameters['next_key'])
                || strlen($parameters['next_key']) > 1000
                || !preg_match('/^-?[0-9]*$/', $parameters['next_key']))
        ) {
            throw new \InvalidArgumentException(
                'Moomoo stock screen pagination cursor is invalid.'
            );
        }

        $parameters['limit'] = $limit;

        $response = $this->postWithBackoff(
            '/api/v1.0/quote/stock-screen',
            $parameters,
            $accessToken,
        );

        $payload = $this->decodeResponse($response, 'Moomoo stock screen');

        $retCode = $payload['ret_code'] ?? null;

        if (!is_int($retCode)) {
            throw new InvalidProviderResponseException(
                'Moomoo stock screen response is missing a valid return code.'
            );
        }

        if ($retCode !== 0) {
            throw match ($retCode) {
                -3, -8 => new InvalidProviderResponseException(
                    'Moomoo stock screen rejected the request.'
                ),
                -9 => new ProviderAuthenticationException(
                    'Moomoo stock screen permission is unavailable.'
                ),
                -10 => new ProviderUnavailableException(
                    'Moomoo stock screen returned no data.'
                ),
                -11 => new ProviderRateLimitException(
                    'Moomoo stock screen rate limit reached.'
                ),
                default => new ProviderUnavailableException(
                    'Moomoo stock screen returned an unsuccessful response.'
                ),
            };
        }

        return $payload;
    }

    public function etfScreen(
        array $parameters,
        ?string $accessToken = null,
    ): array {
        $allowed = [
            'market',
            'screen_groups',
            'sorts',
            'need_fields',
            'offset',
            'limit',
        ];

        foreach (array_keys($parameters) as $parameter) {
            if (!in_array($parameter, $allowed, true)) {
                throw new \InvalidArgumentException(
                    'Unsupported Moomoo ETF screen parameter.'
                );
            }
        }

        $markets = ['US', 'HK', 'JP', 'AU', 'SG', 'CA', 'MY', 'CN'];

        if (!isset($parameters['market'])
            || !is_string($parameters['market'])
            || !in_array($parameters['market'], $markets, true)
        ) {
            throw new \InvalidArgumentException(
                'Moomoo ETF screen requires a supported market.'
            );
        }

        $offset = $parameters['offset'] ?? 0;
        $limit = $parameters['limit'] ?? 500;

        if (!is_int($offset) || $offset < 0) {
            throw new \InvalidArgumentException(
                'Moomoo ETF screen offset must be a non-negative integer.'
            );
        }

        if (!is_int($limit) || $limit < 1 || $limit > 500) {
            throw new \InvalidArgumentException(
                'Moomoo ETF screen limit must be between 1 and 500.'
            );
        }

        $parameters['offset'] = $offset;
        $parameters['limit'] = $limit;

        $response = $this->postWithBackoff(
            '/api/v1.0/quote/etf-screen',
            $parameters,
            $accessToken,
        );

        $payload = $this->decodeResponse($response, 'Moomoo ETF screen');

        $retCode = $payload['ret_code'] ?? null;

        if (!is_int($retCode)) {
            throw new InvalidProviderResponseException(
                'Moomoo ETF screen response is missing a valid return code.'
            );
        }

        if ($retCode !== 0) {
            throw match ($retCode) {
                -3, -8 => new InvalidProviderResponseException(
                    'Moomoo ETF screen rejected the request.'
                ),
                -9 => new ProviderAuthenticationException(
                    'Moomoo ETF screen permission is unavailable.'
                ),
                -10 => new ProviderUnavailableException(
                    'Moomoo ETF screen returned no data.'
                ),
                -11 => new ProviderRateLimitException(
                    'Moomoo ETF screen rate limit reached.'
                ),
                default => new ProviderUnavailableException(
                    'Moomoo ETF screen returned an unsuccessful response.'
                ),
            };
        }

        return $payload;
    }

    public function historyKline(
        string $symbol,
        array $parameters,
        ?string $accessToken = null,
    ): array {
        if ($symbol === '') {
            throw new \InvalidArgumentException('Moomoo provider symbol is required.');
        }

        $allowed = [
            'start',
            'end',
            'next_time',
            'ktype',
            'autype',
            'num',
            'extended_time',
            'pred_side',
            'page_token',
        ];

        foreach (array_keys($parameters) as $parameter) {
            if (!in_array($parameter, $allowed, true)) {
                throw new \InvalidArgumentException(
                    'Unsupported Moomoo history parameter.'
                );
            }
        }

        if (($parameters['num'] ?? 370) < 1
            || ($parameters['num'] ?? 370) > 370
        ) {
            throw new \InvalidArgumentException(
                'Moomoo history num must be between 1 and 370.'
            );
        }

        $response = $this->getWithBackoff(
            '/api/v1.0/quote/' . rawurlencode($symbol) . '/history-kline',
            $parameters,
            $accessToken,
        );

        return $this->decodeResponse($response, 'Moomoo history K-line');
    }

    private function getWithBackoff(
        string $url,
        array $parameters,
        ?string $accessToken = null,
    ): Response {
        for ($attempt = 0; $attempt <= self::RETRY_LIMIT; $attempt++) {
            try {
                $response = $this->request($accessToken)->get($url, $parameters);
            } catch (\Illuminate\Http\Client\ConnectionException $exception) {
                if ($attempt === self::RETRY_LIMIT) {
                    throw new ProviderUnavailableException(
                        'Moomoo could not be reached.',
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

            if ($response->status() === 401) {
                throw new MoomooUnauthorizedException(
                    'Moomoo access token was rejected.'
                );
            }

            if ($response->status() === 403) {
                throw new ProviderAuthenticationException(
                    'Moomoo quote:read permission is unavailable.'
                );
            }

            if ($response->status() === 429) {
                throw new ProviderRateLimitException(
                    'Moomoo quote rate limit reached.'
                );
            }

            if ($response->serverError()) {
                throw new ProviderUnavailableException(
                    'Moomoo is temporarily unavailable.'
                );
            }

            if (!$response->successful()) {
                throw new ProviderUnavailableException(
                    'Moomoo market-data request failed.'
                );
            }

            return $response;
        }

        throw new ProviderUnavailableException(
            'Moomoo request exhausted its bounded retries.'
        );
    }

            private function postWithBackoff(
            string $url,
            array $parameters,
            ?string $accessToken = null,
        ): Response {
            for ($attempt = 0; $attempt <= self::RETRY_LIMIT; $attempt++) {
                try {
                    $response = $this->request($accessToken)->post($url, $parameters);
                } catch (\Illuminate\Http\Client\ConnectionException $exception) {
                    if ($attempt === self::RETRY_LIMIT) {
                        throw new ProviderUnavailableException(
                            'Moomoo could not be reached.',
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

                if ($response->status() === 401) {
                    throw new MoomooUnauthorizedException(
                        'Moomoo access token was rejected.'
                    );
                }

                if ($response->status() === 403) {
                    throw new ProviderAuthenticationException(
                        'Moomoo quote:read permission is unavailable.'
                    );
                }

                if ($response->status() === 429) {
                    throw new ProviderRateLimitException(
                        'Moomoo quote rate limit reached.'
                    );
                }

                if ($response->serverError()) {
                    throw new ProviderUnavailableException(
                        'Moomoo is temporarily unavailable.'
                    );
                }

                if (!$response->successful()) {
                    throw new ProviderUnavailableException(
                        'Moomoo market-data request failed.'
                    );
                }

                return $response;
            }

            throw new ProviderUnavailableException(
                'Moomoo request exhausted its bounded retries.'
            );
        }

    private function request(?string $accessToken): PendingRequest
    {
        $request = Http::acceptJson()
            ->connectTimeout((int) config('services.moomoo.connect_timeout', 5))
            ->timeout((int) config('services.moomoo.timeout', 15))
            ->baseUrl(rtrim((string) config(
                'services.moomoo.base_url',
                'https://webapi.moomoo.com'
            ), '/'));

        if ($accessToken !== null && $accessToken !== '') {
            $request = $request->withToken($accessToken);
        }

        return $request;
    }

    private function decodeResponse(Response $response, string $operation): array
    {
        $payload = $response->json();
        if (!is_array($payload)) {
            throw new ProviderUnavailableException(
                "{$operation} returned an invalid response."
            );
        }

        return $payload;
    }

    private function waitBeforeRetry(int $attempt): void
    {
        $milliseconds = app()->environment('testing') ? 1 : 1000 * (2 ** $attempt);
        usleep($milliseconds * 1000);
    }
}
