import type { MarketInstrument } from '../market-explorer/types'

export interface WatchlistItem {
  id: number
  market_instrument_id: number
  created_at: string
  market_instrument: MarketInstrument
}

export interface WatchlistResponse {
  data: WatchlistItem[]
}

export interface WatchlistItemResponse {
  data: WatchlistItem
}
