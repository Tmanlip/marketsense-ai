import { useState } from 'react'

import InstrumentSearch from './features/market-explorer/components/InstrumentSearch'
import type { MarketInstrument } from './features/market-explorer/types'
import InstrumentCandleView from './features/market-explorer/components/InstrumentCandleView'
import ProviderHealthPanel from './features/market-explorer/components/ProviderHealthPanel'
import WatchlistPanel from './features/watchlist/components/WatchlistPanel'

import {
  AppBar,
  Box,
  Chip,
  Container,
  Grid,
  Paper,
  Stack,
  Typography,
  Toolbar,
  Alert,
  Button,
  CircularProgress,
} from '@mui/material'

import { useSystemHealth } from './features/system-health/useSystemHealth'
import { useQueryClient } from '@tanstack/react-query'
import { useAuth } from './features/auth/useAuth'
import LoginPage from './features/auth/LoginPage'

const markets = [
  {
    title: 'Malaysia stocks',
    detail: 'Bursa Malaysia · MYR',
    state: 'Planned',
  },
  {
    title: 'US stocks',
    detail: 'NASDAQ / NYSE · USD',
    state: 'Planned',
  },
  {
    title: 'Cryptocurrency',
    detail: 'Bitcoin and supported Luno pairs',
    state: 'Planned',
  },
  {
    title: 'Gold',
    detail: 'Spot gold · XAU/USD and MYR view',
    state: 'Planned',
  },
]

type DisplayStatus =
  | 'connected'
  | 'unavailable'
  | 'checking'
  | 'unknown'
  | 'degraded'

function getStatusLabel(status: DisplayStatus): string {
  const labels: Record<DisplayStatus, string> = {
    connected: 'Connected',
    unavailable: 'Unavailable',
    checking: 'Checking...',
    unknown: 'Unknown',
    degraded: 'Degraded',
  }

  return labels[status]
}

function getStatusColor(
  status: DisplayStatus,
): 'success' | 'error' | 'warning' | 'default' {
  switch (status) {
    case 'connected':
      return 'success'
    case 'unavailable':
      return 'error'
    case 'degraded':
      return 'warning'
    default:
      return 'default'
  }
}

function Dashboard({
  userId,
  userName,
  onLogout,
  isLoggingOut,
}: {
  userId: number
  userName: string
  onLogout: () => void
  isLoggingOut: boolean
}) {
  const [selectedInstrument, setSelectedInstrument] =
    useState<MarketInstrument | null>(null)

  const { data, isLoading, isError, error, dataUpdatedAt } =
    useSystemHealth()

  const apiStatus: DisplayStatus = isLoading
    ? 'checking'
    : isError
      ? 'unavailable'
      : 'connected'

  const dependencyStatus = (
    status?: 'connected' | 'unavailable',
  ): DisplayStatus => {
    if (isLoading) return 'checking'
    if (isError || !data) return 'unknown'
    return status ?? 'unknown'
  }

  const services = [
    {
      name: 'Laravel API',
      status: apiStatus,
    },
    {
      name: 'PostgreSQL',
      status: dependencyStatus(data?.dependencies.database),
    },
    {
      name: 'Redis',
      status: dependencyStatus(data?.dependencies.redis),
    },
    {
      name: 'Python Forecasting API',
      status: dependencyStatus(data?.dependencies.forecasting_api),
    },
  ]

  const systemStatus: DisplayStatus = isLoading
    ? 'checking'
    : isError
      ? 'unavailable'
      : data?.status === 'ok'
        ? 'connected'
        : 'degraded'

  const lastChecked = dataUpdatedAt
    ? new Intl.DateTimeFormat('en-MY', {
        dateStyle: 'medium',
        timeStyle: 'medium',
        timeZone: 'Asia/Kuala_Lumpur',
      }).format(dataUpdatedAt)
    : null

  return (
    <Box sx={{ minHeight: '100vh', bgcolor: 'background.default' }}>
      <AppBar position="static" color="transparent" elevation={0}>
        <Toolbar>
          <Typography variant="h6" fontWeight={800} sx={{ flexGrow: 1 }}>
            MarketSense AI
          </Typography>

          <Stack direction="row" spacing={1.5} alignItems="center">
            <Chip
              label="Local development · Phase 1"
              color="primary"
              variant="outlined"
            />

            <Typography variant="body2" color="text.secondary">
              {userName}
            </Typography>

            <Button
              color="inherit"
              variant="outlined"
              size="small"
              onClick={onLogout}
              disabled={isLoggingOut}
            >
              {isLoggingOut ? 'Signing out...' : 'Sign out'}
            </Button>
          </Stack>
        </Toolbar>
      </AppBar>

      <Container maxWidth="lg" sx={{ py: 6 }}>
        <Stack spacing={2} sx={{ mb: 4 }}>
          <Typography variant="h3" fontWeight={800}>
            Market intelligence workspace
          </Typography>

          <Typography color="text.secondary" maxWidth={720}>
            A unified workspace for market data, technical analysis, price
            forecasts, risk-aware recommendations, portfolio tracking and
            strategy backtesting.
          </Typography>
        </Stack>

        {/* Supported markets */}
        <Grid container spacing={2}>
          {markets.map((market) => (
            <Grid item xs={12} sm={6} md={3} key={market.title}>
              <Paper
                variant="outlined"
                sx={{ p: 2.5, height: '100%' }}
              >
                <Typography variant="h6" fontWeight={700}>
                  {market.title}
                </Typography>

                <Typography
                  color="text.secondary"
                  variant="body2"
                  sx={{ mt: 1, minHeight: 40 }}
                >
                  {market.detail}
                </Typography>

                <Chip
                  size="small"
                  label={market.state}
                  sx={{ mt: 2 }}
                />
              </Paper>
            </Grid>
          ))}
        </Grid>

        <Box sx={{ mt: 4 }}>
          <ProviderHealthPanel />
        </Box>

        {/* Market Explorer */}
        <Stack spacing={2} sx={{ mt: 4 }}>
          <Typography variant="h5" fontWeight={800}>
            Market Explorer
          </Typography>

          <InstrumentSearch
            userId={userId}
            selectedInstrumentId={selectedInstrument?.id ?? null}
            onSelect={setSelectedInstrument}
          />

          <WatchlistPanel
            userId={userId}
            selectedInstrumentId={selectedInstrument?.id ?? null}
            onSelect={setSelectedInstrument}
          />

          {selectedInstrument && (
            <Paper variant="outlined" sx={{ p: 3 }}>
              <Typography variant="h6" fontWeight={700}>
                {selectedInstrument.asset.name}
              </Typography>

              <Typography color="text.secondary">
                {selectedInstrument.provider_symbol} ·{' '}
                {selectedInstrument.provider.name} ·{' '}
                {selectedInstrument.quote_currency ?? '—'}
              </Typography>

              <Typography variant="body2" sx={{ mt: 2 }}>
                Market: {selectedInstrument.market ?? selectedInstrument.exchange ?? 'Not specified'}
              </Typography>

              <Typography variant="body2">
                Instrument type: {selectedInstrument.instrument_type}
              </Typography>

              <Typography variant="body2">
                Asset type: {selectedInstrument.asset.asset_type}
              </Typography>

            </Paper>
          )}

          {selectedInstrument && (
            <InstrumentCandleView instrument={selectedInstrument} />
          )}
        </Stack>

        {/* Live system health */}
        <Paper variant="outlined" sx={{ p: 3, mt: 3 }}>
          <Stack
            direction={{ xs: 'column', sm: 'row' }}
            justifyContent="space-between"
            alignItems={{ xs: 'flex-start', sm: 'center' }}
            spacing={2}
          >
            <Typography variant="h6" fontWeight={700}>
              Phase 1 system status
            </Typography>

            <Chip
              label={`System: ${getStatusLabel(systemStatus)}`}
              color={getStatusColor(systemStatus)}
              variant="outlined"
            />
          </Stack>

          <Typography color="text.secondary" sx={{ mt: 1, mb: 3 }}>
            Live connectivity checks for the application backend and its
            supporting services.
          </Typography>

          <Grid container spacing={2}>
            {services.map((service) => (
              <Grid item xs={12} sm={6} md={3} key={service.name}>
                <Paper
                  variant="outlined"
                  sx={{ p: 2, height: '100%' }}
                >
                  <Typography
                    variant="body2"
                    color="text.secondary"
                    sx={{ mb: 1 }}
                  >
                    {service.name}
                  </Typography>

                  <Chip
                    size="small"
                    label={getStatusLabel(service.status)}
                    color={getStatusColor(service.status)}
                  />
                </Paper>
              </Grid>
            ))}
          </Grid>

          {isError && (
            <Typography color="error" variant="body2" sx={{ mt: 2 }}>
              Unable to retrieve system health. Check whether the Laravel API
              is running.
              {error instanceof Error ? ` ${error.message}` : ''}
            </Typography>
          )}

          {data && (
            <Stack spacing={0.5} sx={{ mt: 3 }}>
              <Typography variant="caption" color="text.secondary">
                Backend: {data.service} · Version {data.version}
              </Typography>

              <Typography variant="caption" color="text.secondary">
                Last checked: {lastChecked ?? 'Not available'}
              </Typography>
            </Stack>
          )}
        </Paper>
      </Container>
    </Box>
  )
}

export default function App() {
  const queryClient = useQueryClient()

  const {
    user,
    isAuthenticated,
    isLoading,
    isUnauthorized,
    isAuthUnavailable,
    login,
    loginError,
    isLoggingIn,
    logout,
    isLoggingOut,
  } = useAuth()

  async function handleLogout() {
    try {
      await logout()
    } catch {
      // Keep the current session if logout fails.
    }
  }

  if (isLoading) {
    return (
      <Box
        sx={{
          minHeight: '100vh',
          display: 'flex',
          alignItems: 'center',
          justifyContent: 'center',
          flexDirection: 'column',
          gap: 2,
        }}
      >
        <CircularProgress />
        <Typography color="text.secondary">
          Checking authentication...
        </Typography>
      </Box>
    )
  }

  if (isAuthUnavailable) {
    return (
      <Container maxWidth="sm" sx={{ py: 8 }}>
        <Alert
          severity="error"
          action={
            <Button
              color="inherit"
              size="small"
              onClick={() =>
                void queryClient.invalidateQueries({
                  queryKey: ['auth', 'user'],
                })
              }
            >
              Retry
            </Button>
          }
        >
          Unable to verify your session. Check whether the Laravel API is
          running.
        </Alert>
      </Container>
    )
  }

  if (isUnauthorized) {
    return (
      <LoginPage
        login={login}
        isLoggingIn={isLoggingIn}
        loginError={loginError}
      />
    )
  }

  if (!isAuthenticated || !user) {
    return (
      <LoginPage
        login={login}
        isLoggingIn={isLoggingIn}
        loginError={loginError}
      />
    )
  }

  return (
    <Dashboard
      userId={user.id}
      userName={user.name}
      onLogout={() => void handleLogout()}
      isLoggingOut={isLoggingOut}
    />
  )
}