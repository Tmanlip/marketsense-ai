
export interface MarketInstrument {
  id: number
  provider_symbol: string
  exchange: string | null
  instrument_type: string
  quote_currency: string
  active: boolean

  asset: {
    id: number
    symbol: string
    name: string
    asset_type: string
    base_currency: string | null
  }

  provider: {
    id: number
    code: string
    name: string
    enabled: boolean
  }
}

export interface PaginatedResponse<T> {
  current_page: number
  data: T[]
  from: number | null
  last_page: number
  per_page: number
  to: number | null
  total: number
  next_page_url: string | null
  prev_page_url: string | null
}

export interface InstrumentSearchParams {
  q?: string
  provider?: string
  asset_type?: string
  instrument_type?: string
  quote_currency?: string
  active?: boolean
  per_page?: number
  page?: number
}

export interface MarketCandle {
  timestamp: string
  open: number | string
  high: number | string
  low: number | string
  close: number | string
  volume: number | string | null
  is_complete: boolean
}

export interface CandleSearchParams {
  timeframe: string
  from?: string
  to?: string
  per_page?: number
  page?: number
}

export interface IngestionAttempt {
  id: number
  status: 'running' | 'succeeded' | 'partial' | 'failed'
  started_at: string
  completed_at: string | null
  received_count: number | null
  processed_count: number
  inserted_count: number | null
  updated_count: number | null
  skipped_count: number
  error_code: string | null
}

export interface MarketFreshness {
  instrument_id: number
  timeframe: string
  latest_candle_at: string | null
  latest_candle_complete: boolean | null
  latest_complete_candle_at: string | null
  last_successful_ingestion_at: string | null
  latest_ingestion_attempt: IngestionAttempt | null
}

export interface IngestionRun {
  id: number
  timeframe: string
  status: 'running' | 'succeeded' | 'partial' | 'failed'
  started_at: string
  completed_at: string | null
  requested_from: string | null
  requested_to: string | null
  received_count: number | null
  processed_count: number
  inserted_count: number | null
  updated_count: number | null
  skipped_count: number
  error_code: string | null
}
