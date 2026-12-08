
import axios from 'axios'

const API_BASE_URL =
  import.meta.env.VITE_API_BASE_URL || 'http://localhost:8000/api/v1'

export const api = axios.create({
  baseURL: API_BASE_URL,
  withCredentials: true,
  withXSRFToken: true,
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
})

/**
 * Initialize Laravel Sanctum CSRF protection.
 * Call this before login or other state-changing requests.
 */
export async function initializeCsrfCookie(): Promise<void> {
  await axios.get('http://localhost:8000/sanctum/csrf-cookie', {
    withCredentials: true,
  })
}
