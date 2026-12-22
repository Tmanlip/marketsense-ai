import {
  useMutation,
  useQuery,
  useQueryClient,
} from '@tanstack/react-query'

import {
  addWatchlistItem,
  getWatchlist,
  removeWatchlistItem,
} from '../api'
import type { AuthUser } from '../../auth/types'
import type { WatchlistItem, WatchlistResponse } from '../types'

interface WatchlistMutationVariables {
  userId: number
  marketInstrumentId: number
}

export const watchlistQueryKey = (userId: number | null) =>
  ['watchlist', userId] as const

function uniqueWatchlistItems(items: WatchlistItem[]): WatchlistItem[] {
  const byInstrumentId = new Map<number, WatchlistItem>()

  items.forEach((item) => {
    if (!byInstrumentId.has(item.market_instrument_id)) {
      byInstrumentId.set(item.market_instrument_id, item)
    }
  })

  return [...byInstrumentId.values()]
}

export function useWatchlist(userId: number | null) {
  const queryClient = useQueryClient()
  const queryKey = watchlistQueryKey(userId)

  const query = useQuery({
    queryKey,
    queryFn: getWatchlist,
    enabled: userId !== null,
    retry: false,
    staleTime: 30 * 1000,
    refetchOnWindowFocus: false,
  })

  const addMutation = useMutation({
    mutationFn: ({
      marketInstrumentId,
    }: WatchlistMutationVariables) => addWatchlistItem(marketInstrumentId),
    onSuccess: (item, variables) => {
      const activeUser = queryClient.getQueryData<AuthUser>([
        'auth',
        'user',
      ])

      if (activeUser?.id !== variables.userId) {
        return
      }

      const userQueryKey = watchlistQueryKey(variables.userId)
      queryClient.setQueryData<WatchlistResponse>(
        userQueryKey,
        (current) => ({
          data: uniqueWatchlistItems([
            ...(current?.data ?? []),
            item,
          ]),
        }),
      )
      void queryClient.invalidateQueries({ queryKey: userQueryKey })
    },
  })

  const removeMutation = useMutation({
    mutationFn: ({
      marketInstrumentId,
    }: WatchlistMutationVariables) => removeWatchlistItem(marketInstrumentId),
    onSuccess: (_result, variables) => {
      const activeUser = queryClient.getQueryData<AuthUser>([
        'auth',
        'user',
      ])

      if (activeUser?.id !== variables.userId) {
        return
      }

      const userQueryKey = watchlistQueryKey(variables.userId)
      queryClient.setQueryData<WatchlistResponse>(
        userQueryKey,
        (current) => ({
          data: (current?.data ?? []).filter(
            (item) =>
              item.market_instrument_id !== variables.marketInstrumentId,
          ),
        }),
      )
      void queryClient.invalidateQueries({ queryKey: userQueryKey })
    },
  })

  return {
    items: uniqueWatchlistItems(query.data?.data ?? []),
    isLoading: query.isLoading,
    isError: query.isError,
    error: query.error,
    refetch: query.refetch,
    addItem: (marketInstrumentId: number) => {
      if (userId === null) {
        return Promise.reject(new Error('Authentication is required.'))
      }

      return addMutation.mutateAsync({ userId, marketInstrumentId })
    },
    isAdding: addMutation.isPending,
    addingInstrumentId: addMutation.variables?.marketInstrumentId,
    removeItem: (marketInstrumentId: number) => {
      if (userId === null) {
        return Promise.reject(new Error('Authentication is required.'))
      }

      return removeMutation.mutateAsync({ userId, marketInstrumentId })
    },
    isRemoving: removeMutation.isPending,
    removingInstrumentId: removeMutation.variables?.marketInstrumentId,
    removeError: removeMutation.error,
  }
}
