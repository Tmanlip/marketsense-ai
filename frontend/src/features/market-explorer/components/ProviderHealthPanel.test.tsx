/** @vitest-environment jsdom */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'

import {
  checkLunoDiagnostics,
  getProviderStatus,
} from '../api'
import type {
  LunoDiagnosticsResponse,
  ProviderStatusResponse,
} from '../types'
import ProviderHealthPanel from './ProviderHealthPanel'

vi.mock('../api', () => ({
  getProviderStatus: vi.fn(),
  checkLunoDiagnostics: vi.fn(),
  getInstruments: vi.fn(),
  getCandles: vi.fn(),
  getLatestCandles: vi.fn(),
  getMarketFreshness: vi.fn(),
  getIngestionRuns: vi.fn(),
  startDiscovery: vi.fn(),
  getDiscoveryRun: vi.fn(),
}))

const providerStatus: ProviderStatusResponse = {
  providers: {
    luno: {
      enabled: true,
      configured: true,
      capabilities: {},
      reachability: 'not_checked',
      authentication_mode: 'basic_auth',
      authorization_status: 'configured_unverified',
    },
    moomoo: {
      enabled: true,
      configured: true,
      capabilities: {},
      reachability: 'not_checked',
      authentication_mode: 'oauth',
      authorization_status: 'authorized',
      authorized: true,
      access_token_valid: true,
      refresh_available: true,
    },
  },
}

function renderProviderHealthPanel() {
  const queryClient = new QueryClient({
    defaultOptions: {
      queries: { retry: false },
    },
  })

  return render(
    <QueryClientProvider client={queryClient}>
      <ProviderHealthPanel />
    </QueryClientProvider>,
  )
}

afterEach(() => {
  cleanup()
})

beforeEach(() => {
  vi.clearAllMocks()
  vi.mocked(getProviderStatus).mockResolvedValue(providerStatus)
  vi.mocked(checkLunoDiagnostics).mockResolvedValue({
    provider: 'luno',
    configured: true,
    authentication_status: 'connected',
    reachability: 'reachable',
    error_code: null,
    checked_at: '2026-12-16T03:00:00+00:00',
  })
})

describe('ProviderHealthPanel', () => {
  it('shows loading and error states for provider status', async () => {
    vi.mocked(getProviderStatus).mockImplementationOnce(
      () => new Promise(() => undefined),
    )
    const loadingView = renderProviderHealthPanel()
    expect(screen.getByRole('progressbar')).toBeTruthy()
    loadingView.unmount()

    vi.mocked(getProviderStatus).mockRejectedValueOnce(
      new Error('Backend unavailable'),
    )
    renderProviderHealthPanel()
    expect(await screen.findByText('Unable to retrieve provider status.')).toBeTruthy()
  })

  it('shows sanitized provider states and does not check Luno automatically', async () => {
    renderProviderHealthPanel()

    expect(await screen.findByText('Moomoo')).toBeTruthy()
    expect(
      screen.getByText(
        'OAuth token is valid locally; provider reachability not checked',
      ),
    ).toBeTruthy()
    expect(
      screen.getByText('Credentials configured; not verified'),
    ).toBeTruthy()
    expect(checkLunoDiagnostics).not.toHaveBeenCalled()
  })

  it('runs Luno diagnostics only after an explicit click and renders its result', async () => {
    const result: LunoDiagnosticsResponse = {
      provider: 'luno',
      configured: true,
      authentication_status: 'connected',
      reachability: 'reachable',
      error_code: null,
      checked_at: '2026-12-16T03:00:00+00:00',
    }
    vi.mocked(checkLunoDiagnostics).mockResolvedValueOnce(result)

    renderProviderHealthPanel()

    fireEvent.click(
      await screen.findByRole('button', { name: 'Check Luno credentials' }),
    )

    expect(await screen.findByText(
      'Luno accepted the configured read-only credentials.',
    )).toBeTruthy()
    expect(checkLunoDiagnostics).toHaveBeenCalledTimes(1)
  })

  it('shows safe failure categories without displaying provider error bodies', async () => {
    vi.mocked(checkLunoDiagnostics).mockResolvedValueOnce({
      provider: 'luno',
      configured: true,
      authentication_status: 'failed',
      reachability: 'reachable',
      error_code: 'authentication_failed',
      checked_at: '2026-12-16T03:00:00+00:00',
    })

    renderProviderHealthPanel()
    fireEvent.click(
      await screen.findByRole('button', { name: 'Check Luno credentials' }),
    )

    expect(await screen.findByText(
      'Luno rejected the configured credentials or permissions.',
    )).toBeTruthy()
    expect(screen.queryByText(/diagnostic-key-secret|invalid key/i)).toBeNull()
  })
})
