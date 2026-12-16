/** @vitest-environment jsdom */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'

import {
  getDiscoveryRun,
  getInstruments,
  startDiscovery,
} from '../api'
import type {
  MarketInstrument,
  PaginatedResponse,
} from '../types'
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

function renderInstrumentSearch() {
  const queryClient = new QueryClient({
    defaultOptions: {
      queries: { retry: false },
    },
  })

  return render(
    <QueryClientProvider client={queryClient}>
      <InstrumentSearch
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
