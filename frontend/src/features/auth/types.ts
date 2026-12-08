export interface AuthUser {
  id: number
  name: string
  email: string
  email_verified_at: string | null
}

export interface LoginCredentials {
  email: string
  password: string
}

export interface LoginResponse {
  message: string
  user: AuthUser
}

export interface LogoutResponse {
  message: string
}