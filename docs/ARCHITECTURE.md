# MarketSense AI — Phase 1 Architecture

```mermaid
flowchart LR
  U[Browser] --> FE[React + TypeScript]
  FE --> API[Laravel REST API]
  API --> DB[(PostgreSQL)]
  API --> R[(Redis)]
  API --> ML[FastAPI Forecasting Service]
  ML --> DB
  ML --> R
```

Laravel is the public application API and owns users, preferences, watchlists, portfolios and business rules. FastAPI is an internal service for data science, indicators, forecasts and backtesting. PostgreSQL is the system of record. Redis supports queues and caching.

## Design constraints
- Store timestamps in UTC; display in `Asia/Kuala_Lumpur`.
- Use `NUMERIC`/decimal types for prices and quantities, not floating point.
- Separate an underlying asset (e.g. Bitcoin) from a provider-specific instrument/pair (e.g. BTCMYR on Luno).
- Keep market data ingestion and forecasting reproducible and versioned.
- Start with read-only provider access. No automatic order execution in the MVP.
- Persist provider provenance and ingestion timestamps for auditability.
