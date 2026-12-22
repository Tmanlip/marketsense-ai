/** @vitest-environment jsdom */

import { act, renderHook } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { beforeEach, describe, expect, it, vi } from 'vitest'

import type { AuthUser } from './types'
import { logout } from './api'
import { useAuth } from './useAuth'

vi.mock('./api', () => ({
  getCurrentUser: vi.fn(),
  login: vi.fn(),
  logout: vi.fn(),
}))

const user: AuthUser = {
  id: 5,
  name: 'Test User',
  email: 'user@example.test',
  email_verified_at: null,
}

beforeEach(() => {
  vi.clearAllMocks()
  vi.mocked(logout).mockResolvedValue({ message: 'Logged out' })
})

describe('useAuth watchlist cache cleanup', () => {
  it('removes user watchlist cache after logout succeeds', async () => {
    const queryClient = new QueryClient()
    queryClient.setQueryData(['auth', 'user'], user)
    queryClient.setQueryData(['watchlist', user.id], {
      data: [{ market_instrument_id: 21 }],
    })

    const wrapper = ({ children }: { children: React.ReactNode }) => (
      <QueryClientProvider client={queryClient}>
        {children}
      </QueryClientProvider>
    )
    const { result } = renderHook(() => useAuth(), { wrapper })

    await act(async () => {
      await result.current.logout()
    })

    expect(queryClient.getQueryData(['watchlist', user.id])).toBeUndefined()
    expect(queryClient.getQueryCache().findAll({
      queryKey: ['watchlist'],
    })).toHaveLength(0)
    expect(queryClient.getQueryData(['auth', 'user'])).toBeNull()
  })
})
