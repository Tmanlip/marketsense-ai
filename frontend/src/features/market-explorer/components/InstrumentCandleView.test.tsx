/** @vitest-environment jsdom */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'

import { useCandles } from '../hooks/useCandles'
import { useMarketFreshness } from '../hooks/useMarketFreshness'
import { useCandleTimeframes } from '../hooks/useCandleTimeframes'
import type {
  MarketInstrument,
  PaginatedResponse,
  MarketCandle,
  MarketFreshness,
} from '../types'
import InstrumentCandleView from './InstrumentCandleView'

vi.mock('../hooks/useCandles', () => ({
  useCandles: vi.fn(),
}))

vi.mock('../hooks/useMarketFreshness', () => ({
  useMarketFreshness: vi.fn(),
}))

vi.mock('../hooks/useCandleTimeframes', () => ({
  useCandleTimeframes: vi.fn(),
}))

vi.mock('./CandlestickChart', () => ({
  default: ({ timeframe, quoteCurrency }: {
    timeframe: string
    quoteCurrency?: string | null
  }) => <div data-testid="candlestick-chart">{`${timeframe}:${quoteCurrency ?? '—'}`}</div>,
}))

const instrument: MarketInstrument = {
  id: 8,
  provider_symbol: 'XBTMYR',
  market: 'Luno',
  exchange: 'Luno',
  instrument_type: 'crypto_pair',
  quote_currency: 'MYR',
  active: true,
  asset: {
    id: 4,
    symbol: 'XBTMYR',
    name: 'BTC/MYR',
    asset_type: 'crypto',
    base_currency: 'BTC',
  },
  provider: {
    id: 1,
    code: 'luno',
    name: 'Luno',
    enabled: true,
  },
}

const candle: MarketCandle = {
  timestamp: '2026-12-16T03:00:00.000000Z',
  open: '100.2500000000',
  high: '110.5000000000',
  low: '95.1250000000',
  close: '108.7500000000',
  volume: '12.5000000000',
  is_complete: true,
}

function candlePage(
  data: MarketCandle[],
): PaginatedResponse<MarketCandle> {
  return {
    current_page: 1,
    data,
    from: data.length ? 1 : null,
    last_page: 1,
    per_page: 500,
    to: data.length ? data.length : null,
    total: data.length,
    next_page_url: null,
    prev_page_url: null,
  }
}

const freshnessData: MarketFreshness = {
  instrument_id: instrument.id,
  timeframe: '1d',
  latest_candle_at: candle.timestamp,
  latest_candle_complete: true,
  latest_complete_candle_at: candle.timestamp,
  last_successful_ingestion_at: candle.timestamp,
  latest_ingestion_attempt: null,
}

function renderCandleView(providerInstrument = instrument) {
  return render(<InstrumentCandleView instrument={providerInstrument} />)
}

afterEach(cleanup)

beforeEach(() => {
  vi.clearAllMocks()
  vi.mocked(useCandles).mockReturnValue({
    data: candlePage([candle]),
    isLoading: false,
    isError: false,
    error: null,
  } as ReturnType<typeof useCandles>)
  vi.mocked(useMarketFreshness).mockReturnValue({
    data: freshnessData,
    isLoading: false,
    isError: false,
  } as ReturnType<typeof useMarketFreshness>)
  vi.mocked(useCandleTimeframes).mockReturnValue({
    data: {
      instrument_id: instrument.id,
      timeframes: ['1d', '1h', '3h'],
    },
    isLoading: false,
    isError: false,
  } as ReturnType<typeof useCandleTimeframes>)
})

describe('InstrumentCandleView', () => {
  it('offers only intervals with persisted history and fetches the selected interval', async () => {
    renderCandleView()

    expect(
      (await screen.findByTestId('candlestick-chart')).textContent,
    ).toBe('1d:MYR')
    fireEvent.mouseDown(screen.getByRole('combobox', { name: 'Timeframe' }))

    expect(await screen.findByRole('option', { name: '3H' })).toBeTruthy()
    expect(screen.getByRole('option', { name: '1D' })).toBeTruthy()
    expect(screen.getByRole('option', { name: '1H' })).toBeTruthy()
    expect(screen.queryByRole('option', { name: '5M' })).toBeNull()
    expect(screen.queryByRole('option', { name: '4H' })).toBeNull()

    fireEvent.click(screen.getByRole('option', { name: '3H' }))
    await waitFor(() => {
      expect(useCandles).toHaveBeenLastCalledWith(
        instrument.id,
        expect.objectContaining({ timeframe: '3h' }),
        2000,
        true,
      )
    })
  })

  it('only exposes persisted intervals for a Moomoo instrument', async () => {
    const moomooInstrument = {
      ...instrument,
      provider: { ...instrument.provider, code: 'moomoo', name: 'Moomoo' },
    }
    vi.mocked(useCandleTimeframes).mockReturnValue({
      data: {
        instrument_id: moomooInstrument.id,
        timeframes: ['1mo'],
      },
      isLoading: false,
      isError: false,
    } as ReturnType<typeof useCandleTimeframes>)

    renderCandleView(moomooInstrument)
    fireEvent.mouseDown(screen.getByRole('combobox', { name: 'Timeframe' }))

    expect(await screen.findByRole('option', { name: '1MO' })).toBeTruthy()
    expect(screen.queryByRole('option', { name: '1D' })).toBeNull()
    expect(screen.queryByRole('option', { name: '1H' })).toBeNull()
  })

  it('shows no-history, loading, API error and stale-ingestion states', async () => {
    vi.mocked(useCandles).mockReturnValue({
      data: candlePage([]),
      isLoading: false,
      isError: false,
      error: null,
    } as ReturnType<typeof useCandles>)
    renderCandleView()
    expect(
      screen.getByText(/No persisted historical candles are available/),
    ).toBeTruthy()
    cleanup()

    vi.mocked(useCandles).mockReturnValue({
      data: undefined,
      isLoading: true,
      isError: false,
      error: null,
    } as ReturnType<typeof useCandles>)
    renderCandleView()
    expect(screen.getAllByRole('progressbar').length).toBeGreaterThan(0)
    cleanup()

    vi.mocked(useCandles).mockReturnValue({
      data: undefined,
      isLoading: false,
      isError: true,
      error: new Error('History request failed'),
    } as ReturnType<typeof useCandles>)
    renderCandleView()
    expect(screen.getByText('History request failed')).toBeTruthy()
    cleanup()

    vi.mocked(useCandles).mockReturnValue({
      data: candlePage([candle]),
      isLoading: false,
      isError: false,
      error: null,
    } as ReturnType<typeof useCandles>)
    vi.mocked(useMarketFreshness).mockReturnValue({
      data: {
        ...freshnessData,
        latest_ingestion_attempt: {
          id: 9,
          status: 'failed',
          started_at: candle.timestamp,
          completed_at: candle.timestamp,
          received_count: 0,
          processed_count: 0,
          inserted_count: 0,
          updated_count: 0,
          skipped_count: 0,
          error_code: 'provider_unavailable',
        },
      },
      isLoading: false,
      isError: false,
    } as ReturnType<typeof useMarketFreshness>)
    renderCandleView()
    expect(screen.getByText(/stored history may be stale/)).toBeTruthy()
  })

  it('labels the latest candle in Malaysia time', () => {
    renderCandleView()

    expect(screen.getByText(/Latest: 16 Dec 2026, 11:00/)).toBeTruthy()
    expect(
      screen.getByText(/Persisted history only; this chart does not show live quotes/),
    ).toBeTruthy()
  })

  it('uses a fallback when quote currency is missing', async () => {
    renderCandleView({
      ...instrument,
      quote_currency: null,
    })

    expect(await screen.findByText('BTC/MYR · XBTMYR · Luno · —')).toBeTruthy()
    expect(
      (await screen.findByTestId('candlestick-chart')).textContent,
    ).toBe('1d:—')
  })

  it('shows loading and errors while retrieving available intervals', () => {
    vi.mocked(useCandleTimeframes).mockReturnValue({
      data: undefined,
      isLoading: true,
      isError: false,
    } as ReturnType<typeof useCandleTimeframes>)
    renderCandleView()
    expect(screen.getAllByRole('progressbar').length).toBeGreaterThan(0)
    cleanup()

    vi.mocked(useCandleTimeframes).mockReturnValue({
      data: undefined,
      isLoading: false,
      isError: true,
    } as ReturnType<typeof useCandleTimeframes>)
    renderCandleView()
    expect(
      screen.getByText('Unable to retrieve intervals with persisted candle history.'),
    ).toBeTruthy()
  })

  it('does not request candle data when no interval has persisted history', () => {
    vi.mocked(useCandleTimeframes).mockReturnValue({
    data: {
      instrument_id: instrument.id,
      timeframes: [] as string[],
    },
    isLoading: false,
    isError: false,
    } as ReturnType<typeof useCandleTimeframes>)

    renderCandleView()

    expect(
    screen.getByText('No persisted candle history is available for this instrument.'),
    ).toBeTruthy()
    expect(useCandles).toHaveBeenLastCalledWith(
    instrument.id,
    expect.objectContaining({ timeframe: '' }),
    2000,
    false,
    )
  })
})
