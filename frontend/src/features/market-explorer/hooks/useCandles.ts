
import { useQuery } from '@tanstack/react-query'

import { getCandles } from '../api'
import type { CandleSearchParams } from '../types'

export function useCandles(
  instrumentId: number | null,
  params: CandleSearchParams,
) {
  return useQuery({
    queryKey: ['market-candles', instrumentId, params],

    queryFn: () => {
      if (instrumentId === null) {
        throw new Error('No instrument selected.')
      }

      return getCandles(instrumentId, params)
    },

    enabled: instrumentId !== null && instrumentId > 0,

    staleTime: 60 * 1000,

    refetchOnWindowFocus: false,
  })
}
