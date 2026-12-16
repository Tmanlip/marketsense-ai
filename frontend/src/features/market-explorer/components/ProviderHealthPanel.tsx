import {
  Alert,
  Box,
  Button,
  Chip,
  CircularProgress,
  Paper,
  Stack,
  Typography,
} from '@mui/material'

import {
  useLunoDiagnostics,
  useProviderStatus,
} from '../hooks/useProviderHealth'
import type {
  LunoDiagnosticsResponse,
  ProviderStatus,
} from '../types'

function formatStatusTime(value: string | null): string {
  if (!value) {
    return 'Not checked'
  }

  return new Intl.DateTimeFormat('en-MY', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Asia/Kuala_Lumpur',
  }).format(new Date(value))
}

function lunoStatusLabel(status: ProviderStatus): string {
  switch (status.authorization_status) {
    case 'not_required':
      return 'Public access; authentication not required'
    case 'configured_unverified':
      return 'Credentials configured; not verified'
    case 'credentials_missing':
      return 'Credentials missing'
    default:
      return status.authorization_status ?? 'Status unavailable'
  }
}

function moomooStatusLabel(status: ProviderStatus): string {
  if (status.access_token_valid) {
    return 'OAuth token is valid locally; provider reachability not checked'
  }

  if (status.refresh_available) {
    return 'Refresh token available; provider reachability not checked'
  }

  if (status.authorized) {
    return 'Authorization exists; reauthorization may be required'
  }

  return 'Not authorized'
}

function diagnosticSeverity(
  result: LunoDiagnosticsResponse,
): 'success' | 'warning' | 'error' | 'info' {
  if (result.authentication_status === 'connected') {
    return 'success'
  }

  if (result.authentication_status === 'failed') {
    return 'error'
  }

  if (
    result.reachability === 'unavailable'
    || result.error_code === 'rate_limited'
  ) {
    return 'warning'
  }

  return 'info'
}

function diagnosticMessage(result: LunoDiagnosticsResponse): string {
  if (result.authentication_status === 'connected') {
    return 'Luno accepted the configured read-only credentials.'
  }

  if (result.authentication_status === 'failed') {
    return 'Luno rejected the configured credentials or permissions.'
  }

  if (result.error_code === 'rate_limited') {
    return 'Luno is reachable, but the diagnostic was rate limited; authentication was not verified.'
  }

  if (result.error_code === 'provider_unavailable') {
    return 'Luno could not be reached; authentication was not verified.'
  }

  return 'Authenticated diagnostics were not run because configuration is incomplete.'
}

export default function ProviderHealthPanel() {
  const providerStatus = useProviderStatus()
  const diagnostics = useLunoDiagnostics()

  return (
    <Paper variant="outlined" sx={{ p: 3 }}>
      <Stack spacing={2}>
        <Box>
          <Typography variant="h6" fontWeight={700}>
            Provider status
          </Typography>
          <Typography variant="body2" color="text.secondary">
            Authentication state and provider reachability are reported
            separately. Status checks do not imply quote availability.
          </Typography>
        </Box>

        {providerStatus.isLoading && (
          <Box sx={{ display: 'flex', justifyContent: 'center', py: 2 }}>
            <CircularProgress size={28} />
          </Box>
        )}

        {providerStatus.isError && (
          <Alert
            severity="error"
            action={
              <Button
                color="inherit"
                size="small"
                onClick={() => void providerStatus.refetch()}
              >
                Retry
              </Button>
            }
          >
            Unable to retrieve provider status.
          </Alert>
        )}

        {providerStatus.data && (
          <Stack
            direction={{ xs: 'column', md: 'row' }}
            spacing={2}
          >
            <Paper variant="outlined" sx={{ p: 2, flex: 1 }}>
              <Stack spacing={1}>
                <Typography fontWeight={700}>Moomoo</Typography>
                <Typography variant="body2">
                  {moomooStatusLabel(providerStatus.data.providers.moomoo)}
                </Typography>
                <Chip
                  size="small"
                  label={`Reachability: ${providerStatus.data.providers.moomoo.reachability.replace('_', ' ')}`}
                  sx={{ alignSelf: 'flex-start' }}
                />
              </Stack>
            </Paper>

            <Paper variant="outlined" sx={{ p: 2, flex: 1 }}>
              <Stack spacing={1}>
                <Typography fontWeight={700}>Luno</Typography>
                <Typography variant="body2">
                  {lunoStatusLabel(providerStatus.data.providers.luno)}
                </Typography>
                <Chip
                  size="small"
                  label={`Reachability: ${providerStatus.data.providers.luno.reachability.replace('_', ' ')}`}
                  sx={{ alignSelf: 'flex-start' }}
                />
                <Button
                  variant="outlined"
                  size="small"
                  onClick={() => diagnostics.mutate()}
                  disabled={diagnostics.isPending}
                  sx={{ alignSelf: 'flex-start' }}
                >
                  {diagnostics.isPending
                    ? 'Checking Luno...'
                    : 'Check Luno credentials'}
                </Button>
                <Typography variant="caption" color="text.secondary">
                  Sends an explicit read-only balance request. The returned
                  account data is not displayed or stored.
                </Typography>
              </Stack>
            </Paper>
          </Stack>
        )}

        {diagnostics.isError && (
          <Alert severity="error">
            Unable to complete the Luno diagnostic request.
          </Alert>
        )}

        {diagnostics.data && (
          <Alert severity={diagnosticSeverity(diagnostics.data)}>
            <Stack spacing={0.5}>
              <Typography variant="body2">
                {diagnosticMessage(diagnostics.data)}
              </Typography>
              <Typography variant="caption">
                Checked: {formatStatusTime(diagnostics.data.checked_at)}
                {' · '}Reachability: {diagnostics.data.reachability.replace('_', ' ')}
              </Typography>
            </Stack>
          </Alert>
        )}
      </Stack>
    </Paper>
  )
}
