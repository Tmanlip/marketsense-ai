import { useEffect, useMemo, useState } from 'react'

import {
  Alert,
  Box,
  Chip,
  CircularProgress,
  FormControl,
  InputLabel,
  MenuItem,
  Paper,
  Select,
  Stack,
  Typography,
} from '@mui/material'

import CandlestickChart from './CandlestickChart'
import { useCandles } from '../hooks/useCandles'
import { useMarketFreshness } from '../hooks/useMarketFreshness'
import { useCandleTimeframes } from '../hooks/useCandleTimeframes'
import type { MarketInstrument } from '../types'

const HISTORY_RANGES = ['1M', '3M', '6M', '1Y', '3Y', '5Y', 'ALL']

function formatMalaysiaTime(value: string): string {
  return new Intl.DateTimeFormat('en-MY', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Asia/Kuala_Lumpur',
  }).format(new Date(value))
}

function historyRangeDates(range: string): { from: string; to: string } | null {
  if (range === 'ALL') {
    return null
  }

  const to = new Date()
  const from = new Date(to)

  switch (range) {
    case '1M':
      from.setMonth(from.getMonth() - 1)
      break
    case '3M':
      from.setMonth(from.getMonth() - 3)
      break
    case '6M':
      from.setMonth(from.getMonth() - 6)
      break
    case '1Y':
      from.setFullYear(from.getFullYear() - 1)
      break
    case '3Y':
      from.setFullYear(from.getFullYear() - 3)
      break
    case '5Y':
      from.setFullYear(from.getFullYear() - 5)
      break
  }

  return {
    from: from.toISOString(),
    to: to.toISOString(),
  }
}

export default function InstrumentCandleView({
  instrument,
}: {
  instrument: MarketInstrument
}) {
  const availableTimeframes = useCandleTimeframes(instrument.id)
  const timeframes = availableTimeframes.data?.timeframes ?? []
  const [selectedTimeframe, setSelectedTimeframe] = useState('1d')
  const [selectedHistoryRange, setSelectedHistoryRange] = useState('1M')

  useEffect(() => {
    if (timeframes.length > 0 && !timeframes.includes(selectedTimeframe)) {
      setSelectedTimeframe(timeframes[0])
    }
  }, [selectedTimeframe, timeframes])

  const effectiveTimeframe = timeframes.includes(selectedTimeframe)
    ? selectedTimeframe
    : timeframes[0] ?? ''
  const candleRange = useMemo(
    () => historyRangeDates(selectedHistoryRange),
    [selectedHistoryRange],
  )

  const {
    data: candleData,
    isLoading: isCandlesLoading,
    isError: isCandlesError,
    error: candlesError,
  } = useCandles(
    instrument.id,
    {
      timeframe: effectiveTimeframe,
      per_page: 500,
      ...(candleRange ?? {}),
    },
    selectedHistoryRange === 'ALL' ? null : 2000,
    timeframes.length > 0 && !availableTimeframes.isLoading,
  )
  const freshness = useMarketFreshness(
    timeframes.includes(effectiveTimeframe) ? instrument.id : null,
    effectiveTimeframe,
  )
  const candles = candleData?.data ?? []
  const latestCandleTimestamp = candles[candles.length - 1]?.timestamp

  return (
    <Paper variant="outlined" sx={{ p: 3 }}>
      <Stack spacing={3}>
        <Stack
          direction={{ xs: 'column', sm: 'row' }}
          justifyContent="space-between"
          alignItems={{ xs: 'flex-start', sm: 'center' }}
          spacing={2}
        >
          <Box>
            <Typography variant="h6" fontWeight={700}>
              Historical price data
            </Typography>
            <Typography variant="body2" color="text.secondary">
              {instrument.asset.name} · {instrument.provider_symbol} ·{' '}
              {instrument.provider.name} · {instrument.quote_currency ?? '—'}
            </Typography>
            <Typography variant="caption" color="text.secondary">
              Persisted history only; this chart does not show live quotes.
            </Typography>
          </Box>

          <Stack
            direction={{ xs: 'column', sm: 'row' }}
            spacing={1.5}
            sx={{ width: { xs: '100%', sm: 'auto' } }}
          >
            <FormControl size="small" sx={{ minWidth: 140 }}>
              <InputLabel id="chart-timeframe-label">Timeframe</InputLabel>
              <Select
                labelId="chart-timeframe-label"
                value={effectiveTimeframe}
                label="Timeframe"
                onChange={(event) => setSelectedTimeframe(event.target.value)}
                disabled={timeframes.length === 0}
              >
                {timeframes.map((timeframe) => (
                  <MenuItem key={timeframe} value={timeframe}>
                    {timeframe.toUpperCase()}
                  </MenuItem>
                ))}
              </Select>
            </FormControl>

            <FormControl size="small" sx={{ minWidth: 140 }}>
              <InputLabel id="chart-history-range-label">
                History range
              </InputLabel>
              <Select
                labelId="chart-history-range-label"
                value={selectedHistoryRange}
                label="History range"
                onChange={(event) => setSelectedHistoryRange(event.target.value)}
              >
                {HISTORY_RANGES.map((range) => (
                  <MenuItem key={range} value={range}>
                    {range === 'ALL' ? 'All history' : range}
                  </MenuItem>
                ))}
              </Select>
            </FormControl>
          </Stack>
        </Stack>

        {availableTimeframes.isLoading && (
          <Box sx={{ display: 'flex', justifyContent: 'center', py: 3 }}>
            <CircularProgress size={28} />
          </Box>
        )}

        {availableTimeframes.isError && (
          <Alert severity="error">
            Unable to retrieve intervals with persisted candle history.
          </Alert>
        )}

        {!availableTimeframes.isLoading
          && !availableTimeframes.isError
          && timeframes.length === 0 && (
          <Alert severity="warning">
            No persisted candle history is available for this instrument.
          </Alert>
        )}

        {timeframes.length > 0 && isCandlesLoading && (
          <Box sx={{ display: 'flex', justifyContent: 'center', py: 5 }}>
            <CircularProgress />
          </Box>
        )}

        {timeframes.length > 0 && isCandlesError && (
          <Alert severity="error">
            {candlesError instanceof Error
              ? candlesError.message
              : 'Unable to retrieve historical market data.'}
          </Alert>
        )}

        {timeframes.length > 0
          && !isCandlesLoading
          && !isCandlesError
          && candleData && (
          <>
            <Stack direction="row" spacing={1} flexWrap="wrap">
              <Chip
                label={`${candleData.total} candles available`}
                variant="outlined"
              />
              <Chip
                label={`Showing ${candleData.data.length} candles`}
                variant="outlined"
              />
              <Chip
                label={`Interval: ${effectiveTimeframe.toUpperCase()}`}
                variant="outlined"
              />
              <Chip
                label={`Latest: ${latestCandleTimestamp
                  ? formatMalaysiaTime(latestCandleTimestamp)
                  : 'No candle history'}`}
                variant="outlined"
              />
            </Stack>

            {candles.length === 0 ? (
              <Alert severity="info">
                No persisted historical candles are available for this
                instrument and interval.
              </Alert>
            ) : (
              <CandlestickChart
                candles={candles}
                timeframe={effectiveTimeframe}
                quoteCurrency={instrument.quote_currency}
              />
            )}
          </>
        )}

        <Stack spacing={1}>
          <Typography variant="subtitle2">
            Persisted data freshness · {effectiveTimeframe.toUpperCase()}
          </Typography>

          {freshness.isLoading && (
            <Typography variant="body2" color="text.secondary">
              Checking the latest stored candle...
            </Typography>
          )}

          {freshness.isError && (
            <Alert severity="warning">
              Unable to retrieve persisted candle freshness.
            </Alert>
          )}

          {freshness.data && (
            <>
              <Typography variant="body2" color="text.secondary">
                Latest stored candle:{' '}
                {freshness.data.latest_candle_at
                  ? formatMalaysiaTime(freshness.data.latest_candle_at)
                  : 'No candle history recorded'}
              </Typography>

              {freshness.data.latest_ingestion_attempt
                && ['failed', 'partial'].includes(
                  freshness.data.latest_ingestion_attempt.status,
                ) && (
                  <Alert severity="warning">
                    The latest ingestion did not complete successfully; stored
                    history may be stale.
                    {freshness.data.latest_ingestion_attempt.error_code
                      ? ` (${freshness.data.latest_ingestion_attempt.error_code})`
                      : ''}
                  </Alert>
                )}
            </>
          )}
        </Stack>
      </Stack>
    </Paper>
  )
}
