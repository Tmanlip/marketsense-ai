
import { api } from '../../lib/api'

import type {
  MarketInstrument,
  PaginatedResponse,
  InstrumentSearchParams,
  MarketCandle,
  CandleSearchParams,
  MarketFreshness,
  IngestionRun,
} from './types'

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
