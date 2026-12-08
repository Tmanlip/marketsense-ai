import { api, initializeCsrfCookie } from '../../lib/api'
import type {
  AuthUser,
  LoginCredentials,
  LoginResponse,
  LogoutResponse,
} from './types'

export async function getCurrentUser(): Promise<AuthUser> {
  const response = await api.get<AuthUser>('/user')

  return response.data
}

export async function login(
  credentials: LoginCredentials,
): Promise<LoginResponse> {
  await initializeCsrfCookie()

  const response = await api.post<LoginResponse>(
    '/login',
    credentials,
  )

  return response.data
}

export async function logout(): Promise<LogoutResponse> {
  const response = await api.post<LogoutResponse>('/logout')

  return response.data
}