import { api } from '../../lib/api'
import type { HealthResponse } from '../../types/health'

export async function getSystemHealth(): Promise<HealthResponse> {
  const response = await api.get<HealthResponse>('/health', {
    validateStatus: (status) => status === 200 || status === 503,
  })

  return response.data
}