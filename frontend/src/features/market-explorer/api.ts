
import { api } from '../../lib/api'

import type {
  MarketInstrument,
  PaginatedResponse,
  InstrumentSearchParams,
  MarketCandle,
  CandleSearchParams,
  MarketFreshness,
  IngestionRun,
  DiscoveryRequest,
  DiscoveryQueuedResponse,
  DiscoveryRun,
  ProviderStatusResponse,
  LunoDiagnosticsResponse,
  CandleTimeframesResponse,
} from './types'

export async function getCandleTimeframes(
  instrumentId: number,
): Promise<CandleTimeframesResponse> {
  const response = await api.get<CandleTimeframesResponse>(
    `/market-instruments/${instrumentId}/candle-timeframes`,
  )

  return response.data
}

export async function getProviderStatus(): Promise<ProviderStatusResponse> {
  const response = await api.get<ProviderStatusResponse>('/providers')

  return response.data
}

export async function checkLunoDiagnostics(): Promise<LunoDiagnosticsResponse> {
  const response = await api.post<LunoDiagnosticsResponse>(
    '/providers/luno/diagnostics',
  )

  return response.data
}

// Search persisted market instruments.
export async function getInstruments(
  params: InstrumentSearchParams = {},
): Promise<PaginatedResponse<MarketInstrument>> {
    const response = await api.get<
    PaginatedResponse<MarketInstrument>
    >('/market-instruments', {
    params,
    paramsSerializer: {
        serialize: (queryParams) => {
        const searchParams = new URLSearchParams()

        Object.entries(queryParams).forEach(([key, value]) => {
            if (value !== undefined && value !== null) {
            searchParams.append(
                key,
                key === 'active' ? (value ? '1' : '0') : String(value),
            )
            }
        })

        return searchParams.toString()
        },
    },
    })

  return response.data
}

// Retrieve persisted historical candles.
export async function getCandles(
  instrumentId: number,
  params: CandleSearchParams,
): Promise<PaginatedResponse<MarketCandle>> {
  const response = await api.get<
    PaginatedResponse<MarketCandle>
  >(`/market-instruments/${instrumentId}/candles`, {
    params,
  })

  return response.data
}



// Retrieve the latest candles within the requested date range.
// By default, limit chart data to 2,000 candles.
// Pass null as maxCandles to retrieve the complete history.
export async function getLatestCandles(
  instrumentId: number,
  params: CandleSearchParams,
  maxCandles: number | null = 2000,
): Promise<PaginatedResponse<MarketCandle>> {
  const pageSize = 500

  // Request lightweight pagination metadata first.
  const metadata = await getCandles(instrumentId, {
    ...params,
    per_page: 1,
    page: 1,
  })

  if (metadata.total === 0) {
    return {
      ...metadata,
      data: [],
      current_page: 1,
      per_page: pageSize,
      from: null,
      to: null,
    }
  }

  const lastPage = Math.ceil(metadata.total / pageSize)

  const pagesToFetch =
    maxCandles === null
      ? lastPage
      : Math.min(lastPage, Math.ceil(maxCandles / pageSize))

  // Fetch the newest pages, preserving chronological order.
  const firstPage = lastPage - pagesToFetch + 1

  const pages = await Promise.all(
    Array.from({ length: pagesToFetch }, (_, index) =>
      getCandles(instrumentId, {
        ...params,
        per_page: pageSize,
        page: firstPage + index,
      }),
    ),
  )

  const allCandles = pages.flatMap((page) => page.data)

  return {
    ...metadata,
    data: allCandles,
    current_page: firstPage,
    last_page: lastPage,
    per_page: pageSize,
    from: (firstPage - 1) * pageSize + 1,
    to: (firstPage - 1) * pageSize + allCandles.length,
    next_page_url: null,
    prev_page_url: null,
  }
}

// Retrieve market data freshness.
export async function getMarketFreshness(
  instrumentId: number,
  timeframe: string,
): Promise<MarketFreshness> {
  const response = await api.get<MarketFreshness>(
    `/market-instruments/${instrumentId}/freshness`,
    {
      params: { timeframe },
    },
  )

  return response.data
}

// Retrieve ingestion history.
export async function getIngestionRuns(
  instrumentId: number,
  params: {
    timeframe?: string
    per_page?: number
    page?: number
  } = {},
): Promise<PaginatedResponse<IngestionRun>> {
  const response = await api.get<
    PaginatedResponse<IngestionRun>
  >(`/market-instruments/${instrumentId}/ingestion-runs`, {
    params,
  })

  return response.data
}


/**
 * Start an asynchronous instrument catalogue discovery.
 */
export async function startDiscovery(
  payload: DiscoveryRequest,
): Promise<DiscoveryQueuedResponse> {
  const response = await api.post<DiscoveryQueuedResponse>(
    '/providers/discover',
    payload,
  )

  return response.data
}

/**
 * Retrieve the status of an instrument discovery run.
 */
export async function getDiscoveryRun(
  runId: number,
): Promise<DiscoveryRun> {
  const response = await api.get<DiscoveryRun>(
    `/providers/discover/${runId}`,
  )

  return response.data
}
