
import { useQuery } from '@tanstack/react-query'

import { getMarketFreshness } from '../api'

export function useMarketFreshness(
  instrumentId: number | null,
  timeframe: string,
) {
  return useQuery({
    queryKey: ['market-freshness', instrumentId, timeframe],

    queryFn: () => {
      if (instrumentId === null) {
        throw new Error('No instrument selected.')
      }

      return getMarketFreshness(instrumentId, timeframe)
    },

    enabled: instrumentId !== null && instrumentId > 0 && timeframe !== '',

    staleTime: 30 * 1000,

    refetchInterval: 60 * 1000,

    refetchOnWindowFocus: false,
  })
}
