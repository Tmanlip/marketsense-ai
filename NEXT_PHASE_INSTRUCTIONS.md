# MarketSense AI — Next Phase Instructions

## Next phase scope

Phase 3 may begin only after user approval. Its initial scope is recommended to remain limited to provider operations and consume the Phase 2 foundation:

- Add a read-only Moomoo snapshot/real-time quote flow only after subscription and market entitlements are confirmed.
- Add a market discovery UI or API presentation layer for live persisted instruments.
- Add a bounded candle history UI or chart surface.
- Add scheduled ingestion only if explicitly approved; it is not required for Phase 2.
- Add Luno credential health reporting without exposing credentials.
- Begin forecasting or technical analysis only after stable market ingestion is accepted.

## Explicitly not included

- Live trading or order management.
- Moomoo `trade:write`, `trade:read`, `quote:write` or `accid:*` authorization.
- Luno trading, withdrawals, transfers or account-write operations.
- GoldAPI or another market-data provider.
- Gold spot representation based on a gold ETF or futures instrument.
- Continuous ingestion or automatic forecasting.

## Start protocol

Before Phase 3 code changes:

1. Re-run the Phase 2 capability matrix.
2. Define the exact Phase 3 feature boundary.
3. Inspect the relevant frontend and API surfaces.
4. Report intended files and wait for approval.
5. Work one bounded task at a time.
6. Use mocked tests before live calls.

## Live-provider rules

Live calls remain explicit and read-only. Never log or display provider credentials, OAuth authorization codes, access tokens or refresh tokens.