# MarketSense AI — Project Status

## Architecture

- React/TypeScript/Vite frontend.
- Laravel 12 backend.
- FastAPI forecasting service.
- PostgreSQL 16.
- Redis 7.
- Docker Compose local environment.

During the 2026-12-16 closeout port check, PostgreSQL (5433), Redis (6379),
and forecasting API (8001) were listening. Laravel API (8000) and Vite
(5173) were not listening; Docker Compose container health was not checked.

## Phase 1

Completed foundation:

- Health endpoints.
- PostgreSQL, Redis and FastAPI integration.
- Provider, asset, instrument and candle database foundation.
- Existing migrations remain applied.

## Phase 2

Provider integration implementation is complete.

### Moomoo

- OAuth client registration succeeded.
- OAuth 2.1 PKCE succeeded.
- `quote:read` was granted and token storage was verified.
- Live AAPL instrument search succeeded.
- Live 1-day `US.AAPL` K-line retrieval succeeded.
- 10 search instruments and 5 AAPL candles were persisted.

### Luno

- Public market catalogue succeeded.
- Public candle access was tested and requires authentication.
- Existing read-only key was configured locally.
- Authenticated `XBTMYR` 1-hour candles succeeded.
- 142 active market entries and 5 `XBTMYR` candles were persisted.

## Remaining verification

- Moomoo snapshot/real-time quote entitlement.
- Moomoo Bursa Malaysia, cryptocurrency and gold coverage.
- Moomoo additional K-line timeframe/live entitlement tests.
- Gold spot availability without a replacement provider.

These items are `Needs verification` or explicit later-scope work, not evidence of failed implementation.

## Post-Phase-3 next scope

Forecasting features and watchlists remain future scope and require
separately approved requirements.

## Phase 3 — Provider operations and market data experience

Tasks 1–6 have been implemented, tested, and pushed to `main`. Task 7
automated validation passed; closeout documentation is local and pending
user review.

- Provider capability evidence and limitations are recorded in
  `docs/PHASE_2_CAPABILITY_MATRIX.md`.
- Authenticated provider status and persisted instrument discovery are
  available. Provider reachability is not inferred from local credentials.
- Luno has an explicit, authenticated, read-only diagnostics action. No
  live diagnostics request was performed during Phase 3.
- Candle history and available candle intervals are read from persisted
  data. Chart navigation does not trigger provider requests or ingestion.
- The Market Explorer presents provider status, instrument filters, history,
  freshness, and empty/error states. Historical timestamps are displayed in
  `Asia/Kuala_Lumpur`.
- No migrations, scheduled ingestion, trading, withdrawal, transfer, or
  account-write features were added.

### Phase 3 validation

- Laravel full suite: 212 passed (862 assertions) against the dedicated
  `marketsense_test` database.
- Frontend: 4 Vitest files and 16 tests passed.
- Frontend TypeScript check and Vite production build passed; Vite reports a
  generated chunk over 500 kB.
- FastAPI tests were not run because the forecasting service was unchanged.
- Browser-based end-to-end flows were not run; Laravel and Vite dev servers
  were not listening during validation.

### Remaining verification

- Moomoo snapshot/real-time quote and subscription entitlement.
- Broad Bursa coverage, cryptocurrency candle coverage, and suitable gold
  spot availability.
- Live Luno diagnostic behavior.
- Frontend production dependency advisories reported in the Phase 3 summary
  remain unresolved; the suggested fixes require major upgrades.

Phase 3 closeout is awaiting user review. Do not mark the phase accepted
until the summary and handover deliverables have been reviewed.