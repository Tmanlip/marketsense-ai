import axios from 'axios'   

import {
  useMutation,
  useQuery,
  useQueryClient,
} from '@tanstack/react-query'

import {
  getCurrentUser,
  login,
  logout,
} from './api'

import type { LoginCredentials } from './types'

const AUTH_QUERY_KEY = ['auth', 'user']

export function useAuth() {
  const queryClient = useQueryClient()

  // Check whether a Laravel session already exists.
  const currentUser = useQuery({
    queryKey: AUTH_QUERY_KEY,
    queryFn: getCurrentUser,
    retry: false,
    refetchOnMount: false,
    staleTime: 5 * 60 * 1000,
  })

    const isUnauthorized =
    currentUser.isError &&
    axios.isAxiosError(currentUser.error) &&
    currentUser.error.response?.status === 401

    const isAuthUnavailable =
    currentUser.isError && !isUnauthorized

  // Login and cache the authenticated user.
  const loginMutation = useMutation({
    mutationFn: (credentials: LoginCredentials) =>
      login(credentials),

    onSuccess: (response) => {
      queryClient.removeQueries({ queryKey: ['watchlist'] })
      queryClient.setQueryData(
        AUTH_QUERY_KEY,
        response.user,
      )
    },
  })

  // Logout and clear the authenticated user.
  const logoutMutation = useMutation({
    mutationFn: logout,

    onSuccess: () => {
      queryClient.removeQueries({ queryKey: ['watchlist'] })
      queryClient.setQueryData(AUTH_QUERY_KEY, null)
    },
  })

  return {
    user: currentUser.data ?? null,

    isAuthenticated: Boolean(currentUser.data),

    isLoading: currentUser.isLoading,

    isError: currentUser.isError,

    login: loginMutation.mutateAsync,

    logout: logoutMutation.mutateAsync,

    isLoggingIn: loginMutation.isPending,

    isLoggingOut: logoutMutation.isPending,

    loginError: loginMutation.error,

    isUnauthorized,
    
    isAuthUnavailable,
  }
}
