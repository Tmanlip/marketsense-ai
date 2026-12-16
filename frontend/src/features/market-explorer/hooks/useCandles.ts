import { useQuery } from '@tanstack/react-query'

import { getLatestCandles } from '../api'
import type { CandleSearchParams } from '../types'

export function useCandles(
  instrumentId: number | null,
  params: CandleSearchParams,
  maxCandles: number | null = 2000,
  enabled = true,
) {
  return useQuery({
    queryKey: ['market-candles', instrumentId, params, maxCandles],

    queryFn: () => {
      if (instrumentId === null) {
        throw new Error('No instrument selected.')
      }

      return getLatestCandles(instrumentId, params, maxCandles)
    },

    enabled: enabled && instrumentId !== null && instrumentId > 0,
    staleTime: 60 * 1000,
    refetchOnWindowFocus: false,
  })
}
