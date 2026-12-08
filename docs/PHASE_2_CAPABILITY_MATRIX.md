# MarketSense AI — Phase 2 Capability Matrix

| Capability | Moomoo | Luno |
|---|---|---|
| Authentication | `Live-tested` — OAuth client registration, PKCE, `quote:read` consent and token storage succeeded | `Live-tested` — public candles returned 401; existing read-only key succeeded through HTTP Basic Auth |
| Instrument discovery | `Live-tested` — live search for `AAPL` returned 10 instruments; 10 were persisted idempotently | `Live-tested` — public catalogue returned 142 markets and 142 ACTIVE pairs; persisted idempotently |
| Historical candles | `Live-tested` — live `US.AAPL` 1-day K-line request returned 5 bars, persisted from 2026-11-23 through 2026-11-30 UTC | `Live-tested` — authenticated `XBTMYR` 1-hour request returned 5 bars, persisted from 2026-11-30 23:00 through 2026-12-01 03:00 UTC |
| Real-time quote | `Needs verification` — snapshot is not implemented | `Unsupported` — no real-time quote capability |
| Pagination | `Implemented` — `next_time` and optional page token progress checks | `Implemented` — `since` advancement and 1,000-candle boundaries |
| Bursa/US coverage | `Needs verification` | `Unsupported` |
| Crypto coverage | `Needs verification` | `Live-tested` — exact `XBTMYR` pair was discovered and candles persisted |
| Gold spot | `Needs verification`; no alternate provider added | `Unsupported` |
| Gold ETF/futures | `Needs verification` | `Unsupported` |
| Live API test | `Live-tested` — live instrument search and 5-bar 1-day K-line request succeeded | `Live-tested` — public catalogue succeeded; authenticated XBTMYR 1-hour request succeeded |

Only these statuses are used:

- `Documented`
- `Implemented`
- `Mock-tested`
- `Live-tested`
- `Blocked`
- `Unsupported`
- `Needs verification`

