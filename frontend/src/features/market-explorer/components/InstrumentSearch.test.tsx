/** @vitest-environment jsdom */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'

import {
  getDiscoveryRun,
  getInstruments,
  startDiscovery,
} from '../api'
import {
  addWatchlistItem,
  getWatchlist,
  removeWatchlistItem,
} from '../../watchlist/api'
import type {
  MarketInstrument,
  PaginatedResponse,
} from '../types'
import type { WatchlistItem } from '../../watchlist/types'
import InstrumentSearch from './InstrumentSearch'

vi.mock('../api', () => ({
  getDiscoveryRun: vi.fn(),
  getInstruments: vi.fn(),
  startDiscovery: vi.fn(),
  getCandles: vi.fn(),
  getLatestCandles: vi.fn(),
  getMarketFreshness: vi.fn(),
  getIngestionRuns: vi.fn(),
  getProviderStatus: vi.fn(),
  checkLunoDiagnostics: vi.fn(),
}))

vi.mock('../../watchlist/api', () => ({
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

function instrumentPage(
  data: MarketInstrument[],
): PaginatedResponse<MarketInstrument> {
  return {
    current_page: 1,
    data,
    from: data.length > 0 ? 1 : null,
    last_page: 1,
    per_page: 20,
    to: data.length > 0 ? data.length : null,
    total: data.length,
    next_page_url: null,
    prev_page_url: null,
  }
}

function watchlistItem(
  marketInstrument: MarketInstrument,
): WatchlistItem {
  return {
    id: marketInstrument.id + 100,
    market_instrument_id: marketInstrument.id,
    created_at: '2026-12-21T00:00:00.000000Z',
    market_instrument: marketInstrument,
  }
}

function renderInstrumentSearch() {
  const queryClient = new QueryClient({
    defaultOptions: {
      queries: { retry: false },
    },
  })
  queryClient.setQueryData(['auth', 'user'], { id: 1 })

  return render(
    <QueryClientProvider client={queryClient}>
      <InstrumentSearch
        userId={1}
        selectedInstrumentId={null}
        onSelect={vi.fn()}
      />
    </QueryClientProvider>,
  )
}

afterEach(() => {
  cleanup()
})

beforeEach(() => {
  vi.clearAllMocks()
  vi.mocked(getInstruments).mockResolvedValue(instrumentPage([instrument]))
  vi.mocked(getWatchlist).mockResolvedValue({ data: [] })
  vi.mocked(addWatchlistItem).mockImplementation(async (instrumentId) => {
    const item = watchlistItem({ ...instrument, id: instrumentId })
    vi.mocked(getWatchlist).mockResolvedValue({ data: [item] })
    return item
  })
  vi.mocked(removeWatchlistItem).mockImplementation(async () => {
    vi.mocked(getWatchlist).mockResolvedValue({ data: [] })
  })
  vi.mocked(startDiscovery).mockResolvedValue({
    run_id: 1,
    status: 'queued',
    status_url: '/api/v1/providers/discover/1',
  })
})

describe('InstrumentSearch', () => {
  it('shows loading, empty and error states from persisted search', async () => {
    vi.mocked(getInstruments).mockImplementationOnce(
      () => new Promise(() => undefined),
    )
    const loadingView = renderInstrumentSearch()
    expect(screen.getByRole('progressbar')).toBeTruthy()
    loadingView.unmount()

    vi.mocked(getInstruments).mockResolvedValueOnce(instrumentPage([]))
    renderInstrumentSearch()
    expect(await screen.findByText('No matching instruments found.')).toBeTruthy()
    cleanup()

    vi.mocked(getInstruments).mockRejectedValueOnce(new Error('Search failed'))
    renderInstrumentSearch()
    expect(await screen.findByText('Search failed')).toBeTruthy()
  })

  it('renders persisted instrument identity, market, currency and availability', async () => {
    renderInstrumentSearch()

    expect(await screen.findByText('MAYBANK')).toBeTruthy()
    expect(screen.getByText('MYR')).toBeTruthy()
    expect(screen.getByText('Available')).toBeTruthy()
    expect(screen.getByText('Maybank · stock · MY')).toBeTruthy()
  })

  it('shows a fallback for instruments without a quote currency', async () => {
    vi.mocked(getInstruments).mockResolvedValueOnce(
      instrumentPage([{ ...instrument, quote_currency: null }]),
    )
    renderInstrumentSearch()

    expect(await screen.findByText('MAYBANK')).toBeTruthy()
    const currencyChip = screen.getByText('—')
    expect(currencyChip.closest('.MuiChip-root')).toBeTruthy()
  })

  it('adds and removes a search result from the watchlist with feedback', async () => {
    renderInstrumentSearch()

    const addButton = await screen.findByRole('button', {
      name: 'Add MAYBANK to watchlist',
    })
    fireEvent.click(addButton)

    await waitFor(() => {
      expect(addWatchlistItem).toHaveBeenCalledWith(instrument.id)
    })
    expect(await screen.findByText('MAYBANK added to your watchlist.')).toBeTruthy()
    expect(await screen.findByText('Watchlist')).toBeTruthy()

    fireEvent.click(
      screen.getByRole('button', {
        name: 'Remove MAYBANK from watchlist',
      }),
    )

    await waitFor(() => {
      expect(removeWatchlistItem).toHaveBeenCalledWith(instrument.id)
    })
    expect(
      await screen.findByText('MAYBANK removed from your watchlist.'),
    ).toBeTruthy()
  })

  it('shows watchlist mutation failures', async () => {
    vi.mocked(addWatchlistItem).mockRejectedValueOnce(
      new Error('Watchlist unavailable'),
    )
    renderInstrumentSearch()

    fireEvent.click(
      await screen.findByRole('button', {
        name: 'Add MAYBANK to watchlist',
      }),
    )

    expect(await screen.findByText('Watchlist unavailable')).toBeTruthy()
  })

  it('keeps watchlist controls disabled when saved state cannot be loaded', async () => {
    vi.mocked(getWatchlist).mockRejectedValueOnce(
      new Error('Watchlist request failed'),
    )
    renderInstrumentSearch()

    expect(
      await screen.findByText(/Unable to check saved instruments/),
    ).toBeTruthy()
    expect(
      (screen.getByRole('button', {
        name: 'Add MAYBANK to watchlist',
      }) as HTMLButtonElement).disabled,
    ).toBe(true)
  })

  it('applies search, market and asset-type filters to bounded API requests', async () => {
    renderInstrumentSearch()
    await screen.findByText('MAYBANK')
    vi.mocked(getInstruments).mockClear()

    fireEvent.change(
      screen.getByLabelText('Symbol or company name'),
      { target: { value: 'Maybank' } },
    )
    fireEvent.click(screen.getByRole('button', { name: 'Search' }))

    await waitFor(() => {
      expect(getInstruments).toHaveBeenCalledWith(
        expect.objectContaining({
          q: 'Maybank',
          per_page: 20,
          page: 1,
        }),
      )
    })

    fireEvent.mouseDown(screen.getAllByRole('combobox', { name: 'Market' })[0])
    fireEvent.click(await screen.findByRole('option', { name: 'MY' }))
    fireEvent.mouseDown(screen.getByRole('combobox', { name: 'Asset type' }))
    fireEvent.click(await screen.findByRole('option', { name: 'Stocks' }))

    await waitFor(() => {
      expect(getInstruments).toHaveBeenLastCalledWith(
        expect.objectContaining({
          q: 'Maybank',
          market: 'MY',
          asset_type: 'stock',
          per_page: 20,
          page: 1,
        }),
      )
    })
  })
})
