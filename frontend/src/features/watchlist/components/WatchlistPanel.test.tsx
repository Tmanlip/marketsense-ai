/** @vitest-environment jsdom */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'

import type { MarketInstrument } from '../../market-explorer/types'
import {
  getWatchlist,
  removeWatchlistItem,
} from '../api'
import type { WatchlistItem } from '../types'
import WatchlistPanel from './WatchlistPanel'

vi.mock('../api', () => ({
  addWatchlistItem: vi.fn(),
  getWatchlist: vi.fn(),
  removeWatchlistItem: vi.fn(),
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

function renderPanel(onSelect = vi.fn(), userId = 1) {
  const queryClient = new QueryClient({
    defaultOptions: {
      queries: { retry: false },
    },
  })
  queryClient.setQueryData(['auth', 'user'], { id: userId })

  return {
    onSelect,
    ...render(
      <QueryClientProvider client={queryClient}>
        <WatchlistPanel
          userId={userId}
          selectedInstrumentId={null}
          onSelect={onSelect}
        />
      </QueryClientProvider>,
    ),
  }
}

afterEach(cleanup)

beforeEach(() => {
  vi.clearAllMocks()
  vi.mocked(getWatchlist).mockResolvedValue({ data: [] })
  vi.mocked(removeWatchlistItem).mockImplementation(async () => {
    vi.mocked(getWatchlist).mockResolvedValue({ data: [] })
  })
})

describe('WatchlistPanel', () => {
  it('shows a loading state while the watchlist is loading', () => {
    vi.mocked(getWatchlist).mockImplementationOnce(
      () => new Promise(() => undefined),
    )

    renderPanel()

    expect(screen.getByRole('progressbar')).toBeTruthy()
  })

  it('shows the empty-watchlist state', async () => {
    renderPanel()

    expect(
      await screen.findByText(/Your watchlist is empty/),
    ).toBeTruthy()
  })

  it('shows saved instrument details and selects the existing instrument', async () => {
    vi.mocked(getWatchlist).mockResolvedValueOnce({ data: [item] })
    const onSelect = vi.fn()
    renderPanel(onSelect)

    fireEvent.click(await screen.findByText('MAYBANK'))

    expect(onSelect).toHaveBeenCalledWith(instrument)
    expect(screen.getByText('Maybank · MY · Moomoo')).toBeTruthy()
  })

  it("removes the selected user's saved instrument", async () => {
    vi.mocked(getWatchlist).mockResolvedValueOnce({ data: [item] })
    renderPanel()

    fireEvent.click(
      await screen.findByRole('button', {
        name: 'Remove MAYBANK from watchlist',
      }),
    )

    await waitFor(() => {
      expect(removeWatchlistItem).toHaveBeenCalledWith(instrument.id)
    })
    expect(
      await screen.findByText(/Your watchlist is empty/),
    ).toBeTruthy()
  })

  it('shows a retryable load error', async () => {
    vi.mocked(getWatchlist).mockRejectedValueOnce(
      new Error('Watchlist request failed'),
    )
    renderPanel()

    expect(await screen.findByText('Watchlist request failed')).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Retry' })).toBeTruthy()
  })
})
