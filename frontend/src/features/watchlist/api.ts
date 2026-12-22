import { api } from '../../lib/api'
import type {
  WatchlistItem,
  WatchlistItemResponse,
  WatchlistResponse,
} from './types'

export async function getWatchlist(): Promise<WatchlistResponse> {
  const response = await api.get<WatchlistResponse>('/watchlist')

  return response.data
}

export async function addWatchlistItem(
  marketInstrumentId: number,
): Promise<WatchlistItem> {
  const response = await api.post<WatchlistItemResponse>(
    '/watchlist/items',
    { market_instrument_id: marketInstrumentId },
  )

  return response.data.data
}

export async function removeWatchlistItem(
  marketInstrumentId: number,
): Promise<void> {
  await api.delete(`/watchlist/items/${marketInstrumentId}`)
}
