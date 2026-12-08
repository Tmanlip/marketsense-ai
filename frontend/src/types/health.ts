export type DependencyStatus = 'connected' | 'unavailable'

export interface HealthResponse {
  status: 'ok' | 'degraded'
  service: string
  version: string
  timestamp: string
  dependencies: {
    database: DependencyStatus
    redis: DependencyStatus
    forecasting_api: DependencyStatus
  }
}