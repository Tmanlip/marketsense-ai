import { useMutation, useQuery } from '@tanstack/react-query'

import {
  checkLunoDiagnostics,
  getProviderStatus,
} from '../api'

export function useProviderStatus() {
  return useQuery({
    queryKey: ['provider-status'],
    queryFn: getProviderStatus,
    staleTime: 30 * 1000,
    refetchInterval: 60 * 1000,
    refetchOnWindowFocus: false,
  })
}

export function useLunoDiagnostics() {
  return useMutation({
    mutationFn: checkLunoDiagnostics,
  })
}
