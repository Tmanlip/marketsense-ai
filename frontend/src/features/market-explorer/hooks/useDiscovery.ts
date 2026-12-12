
import {
  useMutation,
  useQuery,
  useQueryClient,
} from '@tanstack/react-query'
import { useEffect } from 'react'
import {
  getDiscoveryRun,
  startDiscovery,
} from '../api'
import type { DiscoveryRequest } from '../types'

export function useStartDiscovery() {
  return useMutation({
    mutationFn: (payload: DiscoveryRequest) =>
      startDiscovery(payload),
  })
}

export function useDiscoveryRun(runId: number | null) {
  const queryClient = useQueryClient()

  const query = useQuery({
    queryKey: ['instrument-discovery', runId],
    queryFn: () => getDiscoveryRun(runId!),
    enabled: runId !== null,
    staleTime: 0,
    refetchInterval: (currentQuery) => {
      const status = currentQuery.state.data?.status

      return status === 'queued' || status === 'running'
        ? 2000
        : false
    },
    refetchOnWindowFocus: true,
  })

  const status = query.data?.status

  useEffect(() => {
    if (status === 'succeeded') {
      queryClient.invalidateQueries({
        queryKey: ['market-instruments'],
      })
    }
  }, [status, queryClient])

  return query
}
