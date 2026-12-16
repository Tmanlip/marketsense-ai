# MarketSense AI - Provider Capability Matrix

**Audit date:** 2026-12-15 (`Asia/Kuala_Lumpur`)

**Evidence basis:** source inspection, mocked tests, prior Phase 2 live-test
records, current local status/database reads, and the bounded live searches
listed below.

`Verified` applies only to the specific behavior and evidence described;
it does not imply broad market coverage, current provider reachability, or
entitlement for every instrument.

## Moomoo

| Capability | Status | Evidence and limits |
|---|---|---|
| OAuth registration and PKCE | Verified | Registration and PKCE are implemented and covered by mocked tests. Prior Phase 2 records report successful live registration, authorization, and `quote:read` consent. At audit time, the sanitized local status reported configured, authorized, valid access token, refresh available, and `quote:read`; this is not a remote reachability check. |
| Search Quote instrument discovery | Verified | The code uses Moomoo Search Quote. Prior live search returned 10 AAPL instruments. Earlier approved enrichment searches exactly matched `US.AAPL`, `BMS.0486`, `BMS.5359`, and `BMS.0475`. The Task 1 audit also made three read-only searches, each capped at 20 results: `BTC` returned 20, `Gold` returned 20, and `XAU` returned 8. This does not establish complete market coverage. |
| Snapshot / real-time quotes in this application | Unsupported | There is no snapshot client/provider operation. A mocked provider test confirms snapshot is not in the initial capability. Provider-side subscription and market entitlements were not checked. |
| US securities (`US.AAPL` sample) | Verified | `US.AAPL` search and 1-day history were previously live-tested. |
| Broad US market coverage | Needs verification | One instrument's search and history do not establish coverage of all supported US instruments. |
| Bursa sample instruments | Verified | Three Bursa symbols were live exact matches: `BMS.0486`, `BMS.5359`, and `BMS.0475`. |
| Broad Bursa Malaysia coverage | Needs verification | Stock Screen supports market `MY`, and ETF Screen accepts `MY`; no full-market live catalogue test was performed. |
| Cryptocurrency Search Quote discovery | Verified | The bounded `BTC` search returned crypto-typed entries including `CC.BTC`, `CC.BTCUSD`, `CC.BTCHKD`, and `CC.BTCUSDT`. The search also returned ETFs, futures, and equities. |
| Cryptocurrency candle and quote coverage | Needs verification | No crypto candle or real-time quote entitlement was tested. |
| Gold ETF/futures discovery | Verified | `Gold` search returned examples including `US.GLD` (ETF), `US.GCmain`, `US.GC2612`, and `US.GC2702` (futures). These remain ETF/futures instruments, not spot gold. |
| Gold spot | Needs verification | No spot-gold product or quote entitlement was confirmed. `FX.XAUUSD` was returned as `forex`; that search result alone does not establish that it is an appropriate spot-gold instrument. Do not represent an ETF, future, or unverified FX pair as spot gold. |
| 1-day historical candles | Verified | Prior Phase 2 live test retrieved and persisted five `US.AAPL` 1-day candles. |
| Other historical candle intervals | Needs verification | The adapter maps `1m`, `3m`, `5m`, `10m`, `15m`, `30m`, `1h`, `2h`, `3h`, `4h`, `1d`, `1w`, and `1mo`. Mapper tests explicitly cover a subset; they do not prove provider-side live availability or entitlement for those intervals. |

## Luno

| Capability | Status | Evidence and limits |
|---|---|---|
| Market catalogue and pair discovery | Verified | Prior Phase 2 live catalogue returned 142 markets, recorded as 142 active pairs. The catalogue is dynamic and was not re-fetched during this audit. Mapper tests cover pair identity and active status. |
| Authenticated historical candles | Verified | Prior live test first received HTTP 401 without authentication, then retrieved and persisted five `XBTMYR` 1-hour candles using the existing read-only key. At audit time, local configuration indicated authentication enabled and credentials configured; no authentication request was made, so current key validity is not confirmed. |
| Other historical candle intervals | Needs verification | The adapter maps `1m`, `5m`, `15m`, `30m`, `1h`, `3h`, `4h`, `8h`, `1d`, `3d`, and `1w`. Tests explicitly cover mapper behavior for `1m` and `1w`; only `1h` has recorded live evidence. |
| Real-time quote | Unsupported | No real-time quote operation is implemented by the Luno provider. |

## Audit test evidence

The following mocked provider tests ran on 2026-12-15 from
`backend`; no tests made live provider requests:

```text
php artisan test tests/Unit/MoomooAuthServiceTest.php tests/Unit/MoomooClientTest.php tests/Unit/MoomooMarketDataProviderTest.php tests/Unit/MoomooResponseMapperTest.php tests/Unit/MoomooRegistrationServiceTest.php tests/Unit/LunoClientTest.php tests/Unit/LunoMarketDataProviderTest.php tests/Unit/LunoResponseMapperTest.php tests/Unit/ProviderCapabilityTest.php

77 passed (227 assertions)
```

The current local Moomoo status was read through `MoomooAuthService::getStatus()`,
which returned only status fields and no credential values. Luno configuration
was checked as booleans only. These local checks do not establish remote
provider reachability.

## Current database mapping check

A read-only query on 2026-12-15 confirmed the previously approved records:

| ID | Provider symbol | Asset | Instrument type | Asset type |
|---:|---|---|---|---|
| 4 | `US.AAPL` | Apple | stock | stock |
| 156 | `BMS.0486` | EMITS | stock | stock |
| 158 | `BMS.5359` | IOIREIT | etf | etf |
| 169 | `BMS.0475` | GBBOND | stock | stock |

No database writes were made during this audit.

## Phase 3 readiness notes

- **Task 2:** Authenticated `GET /api/v1/providers` and persisted,
  paginated `GET /api/v1/market-instruments` already exist. The persisted
  instrument listing now supports an exact `market` filter and response
  alias backed by the existing `exchange` value; `exchange` remains in the
  response for compatibility. Since the schema has no separate market
  field, the alias preserves the stored value. The separate
  `POST /api/v1/providers/discover` workflow calls a provider and persists
  results; it is not a read-only browse endpoint. Reuse/refine the existing
  surfaces rather than duplicating them.
- **Task 3:** Authenticated
  `GET /api/v1/market-instruments/{instrument}/candles` reads persisted
  candles, validates provider intervals and date ranges, sorts
  chronologically, and caps `per_page` at 500. Its paginated response now
  includes instrument ID, timeframe, quote currency, and an `available` or
  `empty` history status. Provider reachability remains separate and is not
  checked by this persisted-history endpoint.
- **Task 4:** `POST /api/v1/providers/luno/diagnostics` explicitly checks
  configured Luno authentication with a read-only balance request, discards
  the returned account data, and reports only sanitized status categories.
  The ordinary provider-status request and Moomoo status remain local-only
  and do not probe provider reachability. No live Luno diagnostics request
  has been run; explicitly invoking the endpoint makes a bounded
  authenticated provider request.
- **Task 5:** The Market Explorer uses persisted instrument search, provider
  status, and explicit Luno diagnostics. Provider status is not treated as
  instrument availability, and no quote is fabricated.
- **Task 6:** The existing Lightweight Charts dependency renders persisted
  candles only. Authenticated
  `GET /api/v1/market-instruments/{instrument}/candle-timeframes` lists only
  adapter-supported intervals that have persisted rows. Candle timestamps
  are displayed in `Asia/Kuala_Lumpur`; no live quote or ingestion is
  triggered by chart navigation.
- **Task 7:** On 2026-12-16, the full Laravel suite passed (212 tests, 862
  assertions), and the frontend suite passed (16 tests) with a successful
  TypeScript/production build. No browser-based end-to-end flow was run;
  local Laravel/Vite servers were not running. No FastAPI tests were needed
  because that service was unchanged.
- **Snapshot quotes:** No Moomoo snapshot operation exists in this
  application. Provider contract/entitlement verification is blocked until
  a documented endpoint and a separately approved implementation/test
  approach are available.

The Task 1 audit made three approved, read-only Moomoo Search Quote calls
(`BTC`, `Gold`, `XAU`, page size 20). They performed no persistence. No
snapshot request, Luno request, or database write was made during this
audit. The existing Moomoo provider automatically retries after a 401 by
refreshing OAuth; the captured command output does not establish whether
that retry path ran.
