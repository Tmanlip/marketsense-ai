
import { useState, type FormEvent } from 'react'
import axios from 'axios'

import {
  Alert,
  Box,
  Button,
  Container,
  Paper,
  Stack,
  TextField,
  Typography,
} from '@mui/material'

import type {
  LoginCredentials,
  LoginResponse,
} from './types'

interface LoginPageProps {
  login: (credentials: LoginCredentials) => Promise<LoginResponse>
  isLoggingIn: boolean
  loginError: unknown
}

export default function LoginPage({
  login,
  isLoggingIn,
  loginError,
}: LoginPageProps) {

  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()

    await login({ email, password }).catch(() => {
      // The mutation exposes the error through loginError.
    })
  }

  const errorMessage = axios.isAxiosError<{
    message?: string
    errors?: Record<string, string[]>
  }>(loginError)
    ? loginError.response?.data?.errors?.email?.[0] ??
      loginError.response?.data?.message ??
      'Unable to sign in. Please try again.'
    : loginError
      ? 'Unable to sign in. Please try again.'
      : null

  return (
    <Container
      maxWidth="sm"
      sx={{
        minHeight: '100vh',
        display: 'flex',
        alignItems: 'center',
        justifyContent: 'center',
        py: 4,
      }}
    >
      <Paper
        variant="outlined"
        sx={{
          width: '100%',
          p: { xs: 3, sm: 5 },
        }}
      >
        <Stack spacing={3}>
          <Box>
            <Typography
              variant="h4"
              fontWeight={800}
              gutterBottom
            >
              MarketSense AI
            </Typography>

            <Typography color="text.secondary">
              Sign in to your market intelligence workspace.
            </Typography>
          </Box>

          {errorMessage && (
            <Alert severity="error">
              {errorMessage}
            </Alert>
          )}

          <Box
            component="form"
            onSubmit={handleSubmit}
          >
            <Stack spacing={2.5}>
              <TextField
                label="Email address"
                type="email"
                value={email}
                onChange={(event) => setEmail(event.target.value)}
                autoComplete="username"
                required
                fullWidth
              />

              <TextField
                label="Password"
                type="password"
                value={password}
                onChange={(event) => setPassword(event.target.value)}
                autoComplete="current-password"
                required
                fullWidth
              />

              <Button
                type="submit"
                variant="contained"
                size="large"
                disabled={isLoggingIn || !email || !password}
                fullWidth
              >
                {isLoggingIn ? 'Signing in...' : 'Sign in'}
              </Button>
            </Stack>
          </Box>

          <Typography
            variant="caption"
            color="text.secondary"
            textAlign="center"
          >
            Secure access · Local development
          </Typography>
        </Stack>
      </Paper>
    </Container>
  )
}
