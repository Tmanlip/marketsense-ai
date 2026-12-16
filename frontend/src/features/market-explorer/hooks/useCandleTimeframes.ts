import { useQuery } from '@tanstack/react-query'

import { getCandleTimeframes } from '../api'

export function useCandleTimeframes(instrumentId: number) {
  return useQuery({
    queryKey: ['candle-timeframes', instrumentId],
    queryFn: () => getCandleTimeframes(instrumentId),
    staleTime: 30 * 1000,
    refetchOnWindowFocus: false,
  })
}
