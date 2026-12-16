import { useEffect, useRef } from 'react'

import {
  CandlestickSeries,
  ColorType,
  createChart,
  type Time,
  type UTCTimestamp,
} from 'lightweight-charts'

import type { MarketCandle } from '../types'

interface CandlestickChartProps {
  candles: MarketCandle[]
  timeframe: string
  quoteCurrency?: string
}

function formatMalaysiaTime(time: Time): string {
  if (typeof time !== 'number') {
    return ''
  }

  return new Intl.DateTimeFormat('en-MY', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Asia/Kuala_Lumpur',
  }).format(new Date(time * 1000))
}

export default function CandlestickChart({
  candles,
  timeframe,
  quoteCurrency,
}: CandlestickChartProps) {
  const containerRef = useRef<HTMLDivElement | null>(null)

  useEffect(() => {
    const container = containerRef.current

    if (!container) return

    const chart = createChart(container, {
      width: container.clientWidth,
      height: 420,

      layout: {
        background: {
          type: ColorType.Solid,
          color: '#121d2e',
        },
        textColor: '#cbd5e1',
      },

      grid: {
        vertLines: { color: '#263449' },
        horzLines: { color: '#263449' },
      },

      rightPriceScale: {
        borderColor: '#40516a',
      },

      timeScale: {
        borderColor: '#40516a',
        timeVisible: true,
        secondsVisible: false,
      },

      localization: {
        timeFormatter: formatMalaysiaTime,
      },
    })

    const candlestickSeries = chart.addSeries(CandlestickSeries, {
      upColor: '#26a69a',
      downColor: '#ef5350',
      borderVisible: false,
      wickUpColor: '#26a69a',
      wickDownColor: '#ef5350',
    })

    const chartData = candles
      .map((candle) => ({
        time: Math.floor(
          new Date(candle.timestamp).getTime() / 1000,
        ) as UTCTimestamp,
        open: Number(candle.open),
        high: Number(candle.high),
        low: Number(candle.low),
        close: Number(candle.close),

        // Incomplete candles are visually distinguished.
        ...(candle.is_complete
          ? {}
          : {
              color: '#64748b',
              wickColor: '#94a3b8',
              borderColor: '#64748b',
            }),
      }))
      .filter(
        (candle) =>
          Number.isFinite(candle.time) &&
          Number.isFinite(candle.open) &&
          Number.isFinite(candle.high) &&
          Number.isFinite(candle.low) &&
          Number.isFinite(candle.close),
      )
      .sort((a, b) => Number(a.time) - Number(b.time))

    candlestickSeries.setData(chartData)
    chart.timeScale().fitContent()

    const resizeObserver = new ResizeObserver((entries) => {
      const entry = entries[0]

      if (entry) {
        chart.applyOptions({
          width: Math.floor(entry.contentRect.width),
        })
      }
    })

    resizeObserver.observe(container)

    return () => {
      resizeObserver.disconnect()
      chart.remove()
    }
  }, [candles, timeframe])

  return (
    <div>
      <div
        style={{
          display: 'flex',
          justifyContent: 'space-between',
          marginBottom: '12px',
          color: '#cbd5e1',
          fontSize: '14px',
        }}
      >
        <strong>
          Historical candles{quoteCurrency ? ` · ${quoteCurrency}` : ''}
        </strong>
        <span>{timeframe.toUpperCase()} · Historical</span>
      </div>

      {candles.length === 0 ? (
        <div style={{ padding: '40px', textAlign: 'center' }}>
          No historical candles available for this instrument.
        </div>
      ) : (
        <div
          ref={containerRef}
          style={{
            width: '100%',
            minHeight: '420px',
          }}
        />
      )}

      <div
        style={{
          display: 'flex',
          gap: '16px',
          marginTop: '12px',
          fontSize: '12px',
          color: '#94a3b8',
        }}
      >
        <span>● Completed candle</span>
        <span style={{ color: '#94a3b8' }}>● Incomplete candle</span>
      </div>
    </div>
  )
}
