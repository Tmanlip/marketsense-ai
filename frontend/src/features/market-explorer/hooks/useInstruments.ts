import { useQuery } from '@tanstack/react-query'

import { getInstruments } from '../api'
import type { InstrumentSearchParams } from '../types'

export function useInstruments(
  params: InstrumentSearchParams = {},
  enabled = true,
) {
  return useQuery({
    queryKey: ['market-instruments', params],
    queryFn: () => getInstruments(params),
    enabled,
    staleTime: 30 * 1000,
    refetchOnWindowFocus: false,
  })
}
