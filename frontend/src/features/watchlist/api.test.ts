import { beforeEach, describe, expect, it, vi } from 'vitest'

import { api } from '../../lib/api'
import type { MarketInstrument } from '../market-explorer/types'
import {
  addWatchlistItem,
  getWatchlist,
  removeWatchlistItem,
} from './api'
import type { WatchlistItem } from './types'

vi.mock('../../lib/api', () => ({
  api: {
    delete: vi.fn(),
    get: vi.fn(),
    post: vi.fn(),
  },
}))

const instrument: MarketInstrument = {
  id: 21,
  provider_symbol: 'MAYBANK',
  market: 'MY',
  exchange: 'MY',
  instrument_type: 'stock',
  quote_currency: 'MYR',
  active: true,
  asset: {
    id: 10,
    symbol: '1155',
    name: 'Maybank',
    asset_type: 'stock',
    base_currency: 'MYR',
  },
  provider: {
    id: 2,
    code: 'moomoo',
    name: 'Moomoo',
    enabled: true,
  },
}

const item: WatchlistItem = {
  id: 7,
  market_instrument_id: instrument.id,
  created_at: '2026-12-21T00:00:00.000000Z',
  market_instrument: instrument,
}

beforeEach(() => {
  vi.clearAllMocks()
})

describe('watchlist API', () => {
  it('reads the backend data envelope from GET /watchlist', async () => {
    vi.mocked(api.get).mockResolvedValueOnce({
      data: { data: [item] },
    } as never)

    await expect(getWatchlist()).resolves.toEqual({ data: [item] })
    expect(api.get).toHaveBeenCalledWith('/watchlist')
  })

  it('posts the market instrument ID and unwraps the item response', async () => {
    vi.mocked(api.post).mockResolvedValueOnce({
      data: { data: item },
    } as never)

    await expect(addWatchlistItem(instrument.id)).resolves.toEqual(item)
    expect(api.post).toHaveBeenCalledWith('/watchlist/items', {
      market_instrument_id: instrument.id,
    })
  })

  it('deletes by market instrument ID and expects no response body', async () => {
    vi.mocked(api.delete).mockResolvedValueOnce({ status: 204 } as never)

    await expect(removeWatchlistItem(instrument.id)).resolves.toBeUndefined()
    expect(api.delete).toHaveBeenCalledWith(
      `/watchlist/items/${instrument.id}`,
    )
  })
})
