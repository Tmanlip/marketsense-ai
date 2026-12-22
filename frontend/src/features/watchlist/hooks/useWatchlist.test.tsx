/** @vitest-environment jsdom */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { act, renderHook, waitFor } from '@testing-library/react'
import {
  QueryClient,
  QueryClientProvider,
} from '@tanstack/react-query'

import type { MarketInstrument } from '../../market-explorer/types'
import {
  addWatchlistItem,
  getWatchlist,
} from '../api'
import type { WatchlistItem } from '../types'
import { useWatchlist } from './useWatchlist'

vi.mock('../api', () => ({
  addWatchlistItem: vi.fn(),
  getWatchlist: vi.fn(),
  removeWatchlistItem: vi.fn(),
}))

const instrumentA: MarketInstrument = {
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

const instrumentB: MarketInstrument = {
  ...instrumentA,
  id: 22,
  provider_symbol: 'BTCMYR',
  market: 'Luno',
  exchange: 'Luno',
  asset: {
    ...instrumentA.asset,
    id: 11,
    symbol: 'BTC',
    name: 'Bitcoin',
    asset_type: 'crypto',
  },
  provider: {
    id: 3,
    code: 'luno',
    name: 'Luno',
    enabled: true,
  },
}

const itemA: WatchlistItem = {
  id: 7,
  market_instrument_id: instrumentA.id,
  created_at: '2026-12-21T00:00:00.000000Z',
  market_instrument: instrumentA,
}

const itemB: WatchlistItem = {
  ...itemA,
  id: 8,
  market_instrument_id: instrumentB.id,
  market_instrument: instrumentB,
}

function createWrapper(queryClient: QueryClient) {
  return ({ children }: { children: React.ReactNode }) => (
    <QueryClientProvider client={queryClient}>
      {children}
    </QueryClientProvider>
  )
}

beforeEach(() => {
  vi.clearAllMocks()
})

describe('useWatchlist', () => {
  it('uses a separate cache and request when the authenticated user changes', async () => {
    vi.mocked(getWatchlist)
      .mockResolvedValueOnce({ data: [itemA] })
      .mockResolvedValueOnce({ data: [itemB] })

    const queryClient = new QueryClient({
      defaultOptions: { queries: { retry: false } },
    })
    const { result, rerender } = renderHook(
      ({ userId }) => useWatchlist(userId),
      {
        initialProps: { userId: 1 },
        wrapper: createWrapper(queryClient),
      },
    )

    await waitFor(() => {
      expect(result.current.items[0]?.market_instrument_id).toBe(
        instrumentA.id,
      )
    })

    rerender({ userId: 2 })

    expect(result.current.items).toEqual([])
    await waitFor(() => {
      expect(result.current.items[0]?.market_instrument_id).toBe(
        instrumentB.id,
      )
    })
    expect(getWatchlist).toHaveBeenCalledTimes(2)
  })

  it('does not expose a watchlist when there is no authenticated user', () => {
    const queryClient = new QueryClient()
    const { result } = renderHook(
      () => useWatchlist(null),
      { wrapper: createWrapper(queryClient) },
    )

    expect(result.current.items).toEqual([])
    expect(result.current.isLoading).toBe(false)
    expect(getWatchlist).not.toHaveBeenCalled()
  })

  it('keeps duplicate add responses from creating duplicate UI entries', async () => {
    let savedItems: WatchlistItem[] = []
    vi.mocked(getWatchlist).mockImplementation(async () => ({
      data: [...savedItems],
    }))
    vi.mocked(addWatchlistItem).mockImplementation(async () => {
      savedItems = [itemA]
      return itemA
    })

    const queryClient = new QueryClient({
      defaultOptions: { queries: { retry: false } },
    })
    queryClient.setQueryData(['auth', 'user'], { id: 1 })
    const { result } = renderHook(
      () => useWatchlist(1),
      { wrapper: createWrapper(queryClient) },
    )

    await waitFor(() => expect(result.current.isLoading).toBe(false))
    await act(async () => {
      await result.current.addItem(instrumentA.id)
      await result.current.addItem(instrumentA.id)
    })

    await waitFor(() => {
      expect(result.current.items).toHaveLength(1)
    })
    expect(addWatchlistItem).toHaveBeenCalledTimes(2)
  })

  it('does not repopulate watchlist cache when a mutation finishes after logout', async () => {
    let resolveAdd: (item: WatchlistItem) => void = () => undefined
    vi.mocked(getWatchlist).mockResolvedValue({ data: [] })
    vi.mocked(addWatchlistItem).mockImplementation(
      () => new Promise((resolve) => {
        resolveAdd = resolve
      }),
    )

    const queryClient = new QueryClient({
      defaultOptions: { queries: { retry: false } },
    })
    queryClient.setQueryData(['auth', 'user'], { id: 1 })
    const { result } = renderHook(
      () => useWatchlist(1),
      { wrapper: createWrapper(queryClient) },
    )
    await waitFor(() => expect(result.current.isLoading).toBe(false))

    let addPromise: Promise<WatchlistItem> | undefined
    act(() => {
      addPromise = result.current.addItem(instrumentA.id)
    })

    await waitFor(() => {
      expect(addWatchlistItem).toHaveBeenCalledWith(instrumentA.id)
    })
    queryClient.removeQueries({ queryKey: ['watchlist'] })
    queryClient.setQueryData(['auth', 'user'], null)
    resolveAdd(itemA)
    await act(async () => {
      await addPromise
    })

    expect(
      queryClient.getQueryData(['watchlist', 1]),
    ).toBeUndefined()
  })
})
