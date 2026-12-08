import { useQuery } from '@tanstack/react-query'
import { getSystemHealth } from './api'

export function useSystemHealth() {
  return useQuery({
    queryKey: ['system-health'],
    queryFn: getSystemHealth,
    staleTime: 10_000,
    refetchInterval: 30_000,
    retry: 1,
  })
}