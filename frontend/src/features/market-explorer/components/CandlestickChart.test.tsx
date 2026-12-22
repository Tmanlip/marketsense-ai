/** @vitest-environment jsdom */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { cleanup, render, screen } from '@testing-library/react'

import type { MarketCandle } from '../types'
import CandlestickChart from './CandlestickChart'

const chartMocks = vi.hoisted(() => {
  const series = {
    setData: vi.fn(),
  }
  const chart = {
    addSeries: vi.fn(() => series),
    timeScale: vi.fn(() => ({ fitContent: vi.fn() })),
    applyOptions: vi.fn(),
    remove: vi.fn(),
  }

  return {
    series,
    chart,
    createChart: vi.fn((
      _container: HTMLElement,
      _options: {
        localization: {
          timeFormatter: (time: number) => string
        }
      },
    ) => chart),
  }
})

vi.mock('lightweight-charts', () => ({
  CandlestickSeries: {},
  ColorType: { Solid: 'solid' },
  createChart: chartMocks.createChart,
}))

const candles: MarketCandle[] = [
  {
    timestamp: '2026-12-16T04:00:00.000Z',
    open: '110.25',
    high: '115.50',
    low: '109.75',
    close: '114.125',
    volume: '5.5',
    is_complete: false,
  },
  {
    timestamp: '2026-12-16T03:00:00.000Z',
    open: '100.125',
    high: '111.25',
    low: '99.5',
    close: '110.75',
    volume: '8.25',
    is_complete: true,
  },
]

class ResizeObserverMock {
  observe = vi.fn()
  disconnect = vi.fn()
}

beforeEach(() => {
  vi.clearAllMocks()
  vi.stubGlobal('ResizeObserver', ResizeObserverMock)
})

afterEach(() => {
  cleanup()
  vi.unstubAllGlobals()
})

describe('CandlestickChart', () => {
  it('renders empty history without creating a chart', () => {
    render(<CandlestickChart candles={[]} timeframe="1d" quoteCurrency="USD" />)

    expect(screen.getByText(/No historical candles available/)).toBeTruthy()
    expect(screen.getByText('Historical candles · USD')).toBeTruthy()
    expect(chartMocks.createChart).not.toHaveBeenCalled()
  })

  it('shows a currency fallback when quote currency is null', () => {
    render(
      <CandlestickChart
        candles={[]}
        timeframe="1d"
        quoteCurrency={null}
      />,
    )

    expect(screen.getByText('Historical candles · —')).toBeTruthy()
  })

  it('sorts candles chronologically and preserves decimal OHLC values', () => {
    render(
      <CandlestickChart
        candles={candles}
        timeframe="1h"
        quoteCurrency="MYR"
      />,
    )

    const data = chartMocks.series.setData.mock.calls[0][0]
    expect(data).toEqual([
      {
        time: Math.floor(Date.parse('2026-12-16T03:00:00.000Z') / 1000),
        open: 100.125,
        high: 111.25,
        low: 99.5,
        close: 110.75,
      },
      {
        time: Math.floor(Date.parse('2026-12-16T04:00:00.000Z') / 1000),
        open: 110.25,
        high: 115.5,
        low: 109.75,
        close: 114.125,
        color: '#64748b',
        wickColor: '#94a3b8',
        borderColor: '#64748b',
      },
    ])
    expect(screen.getByText('Historical candles · MYR')).toBeTruthy()
    expect(screen.getByText('1H · Historical')).toBeTruthy()
  })

  it('formats the chart axis using Malaysia local time', () => {
    render(
      <CandlestickChart candles={candles} timeframe="1h" />,
    )

    const options = chartMocks.createChart.mock.calls[0][1]
    const formatted = options.localization.timeFormatter(
      Math.floor(Date.parse('2026-12-16T03:00:00.000Z') / 1000),
    )

    expect(formatted).toContain('11:00')
  })
})
