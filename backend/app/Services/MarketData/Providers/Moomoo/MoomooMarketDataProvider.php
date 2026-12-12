<?php

namespace App\Services\MarketData\Providers\Moomoo;

use App\Services\MarketData\Contracts\MarketDataProvider;
use App\Services\MarketData\Exceptions\InvalidProviderResponseException;
use App\Services\MarketData\Exceptions\ProviderUnavailableException;
use App\Services\MarketData\Exceptions\MoomooUnauthorizedException;
use DateTimeInterface;
use App\Services\MarketData\Contracts\MarketCatalogueProvider;
use App\Services\MarketData\Contracts\CandleBatchProvider;
use App\Services\MarketData\DTOs\CandleBatch;
use App\Services\MarketData\Contracts\EtfCatalogueProvider;

class MoomooMarketDataProvider implements MarketDataProvider, MarketCatalogueProvider, EtfCatalogueProvider, CandleBatchProvider
{
    private const STOCK_SCREEN_MARKETS = [
        'HK' => 1,
        'US' => 2,
        'MY' => 8,
    ];

    private const STOCK_SCREEN_MAX_PAGES = 100;

    private const ETF_SCREEN_MARKETS = [
        'US', 'HK', 'JP', 'AU', 'SG', 'CA', 'MY', 'CN',
    ];

    private const ETF_SCREEN_MAX_PAGES = 100;

    public function __construct(
        private readonly MoomooClient $client,
        private readonly MoomooResponseMapper $mapper,
        private readonly MoomooAuthService $authService,
    ) {
    }

    public function code(): string
    {
        return 'moomoo';
    }

    public function listInstruments(array $filters = []): array
    {
        $keyword = $filters['keyword'] ?? null;
        if (!is_string($keyword) || $keyword === '') {
            throw new InvalidProviderResponseException(
                'Moomoo instrument search requires a keyword.'
            );
        }

        $pageSize = $filters['page_size'] ?? 10;
        if (!is_int($pageSize)) {
            throw new InvalidProviderResponseException(
                'Moomoo search page size must be an integer.'
            );
        }

        $payload = $this->requestWithTokenRefresh(
            fn (string $accessToken): array => $this->client->searchQuote(
                $keyword,
                $pageSize,
                $accessToken,
            )
        );
        return $this->mapper->mapInstruments($payload);
    }

    public function listMarketInstruments(
        string $market,
        int $pageSize = 300,
    ): array {
        $market = strtoupper(trim($market));

        if (!isset(self::STOCK_SCREEN_MARKETS[$market])) {
            throw new InvalidProviderResponseException(
                'Unsupported Moomoo Stock Screen market.'
            );
        }

        if ($pageSize < 1 || $pageSize > 300) {
            throw new InvalidProviderResponseException(
                'Moomoo Stock Screen page size must be between 1 and 300.'
            );
        }

        $parameters = [
            'screen_queries' => [
                [
                    'simple_field_query' => [
                        'simple_field' => 1,
                        'screen_value_list' => [
                            self::STOCK_SCREEN_MARKETS[$market],
                        ],
                    ],
                ],
            ],
            'limit' => $pageSize,
            'next_key' => '',
        ];

        $allInstruments = [];
        $discoveredSymbols = [];
        $seenCursors = [];

        $totalReported = null;
        $totalRowsReceived = 0;
        $pageDiagnostics = [];

        for (
            $pageNumber = 0;
            $pageNumber < self::STOCK_SCREEN_MAX_PAGES;
            $pageNumber++
        ) {
            $payload = $this->requestWithTokenRefresh(
                fn (string $accessToken): array => $this->client->stockScreen(
                    $parameters,
                    $accessToken,
                )
            );

            $instruments = $this->mapper->mapStockScreenInstruments($payload);
            $pageRows = count($instruments);
            $totalRowsReceived += $pageRows;

            $pagination = $payload['pagination'] ?? null;

            $pageDiagnostics[] = [
                'page' => $pageNumber + 1,
                'rows_received' => $pageRows,
                'total_reported' => $pagination['total'] ?? null,
                'has_more' => $pagination['has_more'] ?? null,
                'next_key_present' => !empty($pagination['next_key']),
            ];

            if (is_int($pagination['total'] ?? null)) {
                $totalReported = $pagination['total'];
            }

            foreach ($instruments as $instrument) {
                $symbol = $instrument->providerSymbol;

                if (isset($discoveredSymbols[$symbol])) {
                    continue;
                }

                $discoveredSymbols[$symbol] = true;
                $allInstruments[] = $instrument;
            }

            $pagination = $payload['pagination'] ?? null;

            if (!is_array($pagination)
                || !array_key_exists('has_more', $pagination)
                || !is_bool($pagination['has_more'])
            ) {
                throw new InvalidProviderResponseException(
                    'Moomoo Stock Screen returned invalid pagination metadata.'
                );
            }

            /**if ($pagination['has_more'] === false) {
                return $allInstruments;
            }**/
            
                if ($pagination['has_more'] === false) {
                    logger()->info('Moomoo market discovery pagination diagnostics', [
                        'market' => $market,
                        'provider_total' => $totalReported,
                        'total_rows_received' => $totalRowsReceived,
                        'unique_symbols' => count($allInstruments),
                        'duplicate_rows' => $totalRowsReceived - count($allInstruments),
                        'pages_fetched' => count($pageDiagnostics),
                        'pages' => $pageDiagnostics,
                    ]);

                    return $allInstruments;
                }

            $nextKey = $pagination['next_key'] ?? null;

            if (!is_string($nextKey) || trim($nextKey) === '') {
                throw new ProviderUnavailableException(
                    'Moomoo Stock Screen pagination is incomplete: next cursor is missing.'
                );
            }

            if (isset($seenCursors[$nextKey])) {
                throw new ProviderUnavailableException(
                    'Moomoo Stock Screen pagination made no progress.'
                );
            }

            if ($instruments === []) {
                throw new ProviderUnavailableException(
                    'Moomoo Stock Screen returned an empty page while more results exist.'
                );
            }

            $seenCursors[$nextKey] = true;
            $parameters['next_key'] = $nextKey;

            if ($pageNumber === self::STOCK_SCREEN_MAX_PAGES - 1) {
                throw new ProviderUnavailableException(
                    'Moomoo Stock Screen pagination exceeded the maximum of 100 pages. '
                    . 'The returned instrument catalogue would be incomplete.'
                );
            }
        }

        throw new ProviderUnavailableException(
            'Moomoo Stock Screen pagination could not be completed.'
        );
    }

    public function listEtfInstruments(
        string $market,
        int $pageSize = 500,
    ): array {
        $market = strtoupper(trim($market));

        if (!in_array($market, self::ETF_SCREEN_MARKETS, true)) {
            throw new InvalidProviderResponseException(
                'Unsupported Moomoo ETF Screen market.'
            );
        }

        if ($pageSize < 1 || $pageSize > 500) {
            throw new InvalidProviderResponseException(
                'Moomoo ETF Screen page size must be between 1 and 500.'
            );
        }

        $parameters = [
            'market' => $market,
            'offset' => 0,
            'limit' => $pageSize,
        ];

        $allInstruments = [];
        $discoveredSymbols = [];
        $seenPageSignatures = [];
        $reportedTotal = null;

        for (
            $pageNumber = 0;
            $pageNumber < self::ETF_SCREEN_MAX_PAGES;
            $pageNumber++
        ) {
            $payload = $this->requestWithTokenRefresh(
                fn (string $accessToken): array => $this->client->etfScreen(
                    $parameters,
                    $accessToken,
                )
            );

            $data = $payload['data'] ?? null;

            $topLevelPagination = $payload['pagination'] ?? null;
            $dataPagination = is_array($data)
                ? ($data['pagination'] ?? null)
                : null;


            if (!is_array($data)
                || !is_int($data['total'] ?? null)
                || $data['total'] < 0
            ) {
                throw new InvalidProviderResponseException(
                    'Moomoo ETF Screen returned invalid total metadata.'
                );
            }

            $pagination = $payload['pagination'] ?? null;

            $pagination = $payload['pagination'] ?? null;

            $completed = is_array($pagination)
                && is_bool($pagination['completed'] ?? null)
                    ? $pagination['completed']
                    : null;

            if ($reportedTotal !== null && $reportedTotal !== $data['total']) {
                throw new ProviderUnavailableException(
                    'Moomoo ETF catalogue changed during pagination.'
                );
            }

            $reportedTotal = $data['total'];

            $instruments = $this->mapper->mapEtfScreenInstruments($payload);
            $pageRows = count($instruments);

            if ($pageRows > $pageSize) {
                throw new InvalidProviderResponseException(
                    'Moomoo ETF Screen returned more rows than requested.'
                );
            }

            if ($pageRows === 0 && !$pagination['completed']) {
                throw new ProviderUnavailableException(
                    'Moomoo ETF Screen returned an empty page while more results exist.'
                );
            }

            $pageSignature = hash(
                'sha256',
                implode('|', array_map(
                    fn ($instrument) => $instrument->providerSymbol,
                    $instruments,
                ))
            );

            if ($pageRows > 0 && isset($seenPageSignatures[$pageSignature])) {
                throw new ProviderUnavailableException(
                    'Moomoo ETF Screen pagination repeated a page.'
                );
            }

            if ($pageRows > 0) {
                $seenPageSignatures[$pageSignature] = true;
            }

            foreach ($instruments as $instrument) {
                $symbol = $instrument->providerSymbol;

                if (isset($discoveredSymbols[$symbol])) {
                    continue;
                }

                $discoveredSymbols[$symbol] = true;
                $allInstruments[] = $instrument;
            }

            $nextOffset = $parameters['offset'] + $pageRows;

            if ($completed === null && $nextOffset < $reportedTotal) {
                throw new InvalidProviderResponseException(
                    'Moomoo ETF Screen omitted pagination metadata before the final page.'
                );
            }

            if ($completed === true || $nextOffset >= $reportedTotal) {
                return $allInstruments;
            }

            if ($completed === false && $nextOffset < $reportedTotal) {
                // Continue fetching the next page.
            }

            if ($pageRows === 0) {
                throw new ProviderUnavailableException(
                    'Moomoo ETF Screen pagination made no progress.'
                );
            }

            $parameters['offset'] += $pageRows;

            if ($parameters['offset'] >= $reportedTotal) {
                throw new ProviderUnavailableException(
                    'Moomoo ETF Screen pagination ended before completion.'
                );
            }

            if ($pageNumber === self::ETF_SCREEN_MAX_PAGES - 1) {
                throw new ProviderUnavailableException(
                    'Moomoo ETF Screen pagination exceeded the maximum of 100 pages. '
                    . 'The returned ETF catalogue would be incomplete.'
                );
            }
        }

        throw new ProviderUnavailableException(
            'Moomoo ETF Screen pagination could not be completed.'
        );
    }

    public function getCandles(
        string $providerSymbol,
        string $timeframe,
        ?DateTimeInterface $from = null,
        ?DateTimeInterface $to = null
    ): array {
        return $this->getCandleBatch(
            $providerSymbol,
            $timeframe,
            $from,
            $to
        )->candles;
    }

    public function getCandleBatch(
        string $providerSymbol,
        string $timeframe,
        ?DateTimeInterface $from = null,
        ?DateTimeInterface $to = null
    ): CandleBatch {
        if ($providerSymbol === '') {
            throw new InvalidProviderResponseException(
                'Moomoo provider symbol cannot be empty.'
            );
        }

        $ktype = $this->mapper->providerKlineType($timeframe);

        $parameters = [
            'ktype' => $ktype,
            'autype' => 1,
            'num' => 370,
            'extended_time' => 0,
            'pred_side' => 0,
            'end' => ($to ?? now())->format('Y-m-d'),
        ];

        if ($from !== null) {
            $parameters['start'] = $from->format('Y-m-d');
        }

        $allCandles = [];
        $seenTimestamps = [];
        $receivedCount = 0;
        $rejectedCount = 0;

        $boundParameters = $parameters;
        $previousNextTime = null;
        $previousPageToken = null;
        $maxPages = 100;

        for ($page = 0; $page < $maxPages; $page++) {
            $payload = $this->requestWithTokenRefresh(
                fn (string $accessToken) => $this->client->historyKline(
                    $providerSymbol,
                    $parameters,
                    $accessToken
                )
            );

            $batch = $this->mapper->mapCandleBatch(
                $payload,
                $providerSymbol,
                $timeframe
            );

            $receivedCount += $batch->receivedCount;
            $rejectedCount += $batch->rejectedCount;

            foreach ($batch->candles as $candle) {
                $timestamp = $candle->timestamp->getTimestamp();

                if (isset($seenTimestamps[$timestamp])) {
                    continue;
                }

                $seenTimestamps[$timestamp] = true;
                $allCandles[] = $candle;
            }

            $nextPage = $this->mapper->nextPage($payload);

            if (isset($nextPage['page_token'])) {
                $nextPageToken = $nextPage['page_token'];

                if (
                    $batch->receivedCount === 0 ||
                    $nextPageToken === $previousPageToken
                ) {
                    throw new ProviderUnavailableException(
                        'Moomoo history pagination made no progress.'
                    );
                }

                $previousPageToken = $nextPageToken;
                $parameters = $boundParameters;
                $parameters['page_token'] = $nextPageToken;

                continue;
            }

            if (isset($nextPage['next_time'])) {
                $nextTime = $nextPage['next_time'];

                if (
                    $batch->receivedCount === 0 ||
                    $nextTime === $previousNextTime
                ) {
                    throw new InvalidProviderResponseException(
                        'Moomoo history pagination made no progress.'
                    );
                }

                $previousNextTime = $nextTime;
                $parameters = $boundParameters;
                $parameters['next_time'] = $nextTime;

                continue;
            }

            return new CandleBatch(
                candles: $allCandles,
                receivedCount: $receivedCount,
                rejectedCount: $rejectedCount
            );
        }

        throw new ProviderUnavailableException(
            'Moomoo history pagination exceeded the maximum of 100 pages.'
        );
    }

    /**
     * @param callable(string): array $request
     */
    private function requestWithTokenRefresh(callable $request): array
    {
        $accessToken = $this->authService->getValidAccessToken('default');

        try {
            return $request($accessToken);
        } catch (MoomooUnauthorizedException) {
            $refreshedToken = $this->authService
                ->refreshAccessTokenAfterUnauthorized(
                    'default',
                    $accessToken,
                );

            // Retry the original request exactly once.
            return $request($refreshedToken);
        }
    }

    public function capabilities(): array
    {
        return [
            'authentication' => 'OAuth 2.1 PKCE documented; application details Need verification',
            'instrument_discovery' => 'Implemented',
            'historical_candles' => 'Needs verification',
            'real_time_quote' => 'Needs verification',
            'pagination' => 'next_time and optional page token; maximum 370 bars',
        ];
    }
}
