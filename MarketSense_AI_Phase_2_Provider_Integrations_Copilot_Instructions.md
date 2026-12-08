# MarketSense AI — Provider Integration Phase (Moomoo + Luno)
## GitHub Copilot Implementation Instructions

**Phase:** Provider Integrations  
**Prepared:** 30 November 2026  
**Project root:** `C:\Aiman\Personal\marketsense-ai`  
**Development environment:** Windows 11 + PowerShell + Docker Desktop / WSL2  
**Status at handover:** Documentation audit completed; credential configuration design underway; no provider credentials entered into the repository; no live provider API request has been made.

---

# 1. Purpose

Implement the first secure, read-only market-data integration layer for MarketSense AI using **Moomoo and Luno only**.

The work must establish provider adapters that can:

1. Discover instruments supported by each provider.
2. Retrieve historical OHLCV candles.
3. Retrieve quotes only where the provider API and the user's market-data entitlements support them.
4. Convert provider responses into a consistent internal market-data format.
5. Persist validated instruments and candles using the existing Laravel/PostgreSQL schema.
6. Report provider capability and connection status without leaking credentials.

This phase is an integration foundation. It is **not** the forecasting, recommendation, portfolio, or automated trading phase.

## Non-negotiable scope restrictions

- Provider allowlist: **Moomoo and Luno only**.
- Do not add GoldAPI, Yahoo Finance, Alpha Vantage, Binance, CoinGecko, Twelve Data, or any other provider.
- Do not add a new provider merely because an asset or market is unavailable.
- Do not place, modify, cancel, or otherwise submit live orders.
- Do not request Moomoo `trade:write`.
- Do not request Luno trading, withdrawal, transfer, send, account-write, or other write permissions.
- Do not expose provider credentials or OAuth tokens to React, browser storage, API responses, logs, exception traces, Git, or database plaintext fields.
- Do not delete, reset, recreate, or prune existing Docker volumes or databases.
- Do not overwrite the existing root `README-backend.md` or `backend/README.md`.
- Do not start the next phase until the acceptance criteria in this document have been tested and reported.

---

# 2. Existing Project Baseline — Preserve It

## 2.1 Architecture

| Component | Technology | Current role |
|---|---|---|
| Frontend | React + TypeScript + Vite + Material UI | Browser UI |
| Main backend | Laravel 12 / PHP 8.2 | Application API, auth, provider orchestration |
| Analytics | Python 3.11 + FastAPI | Future technical analysis and forecasting |
| Database | PostgreSQL 16 | Durable application and market-data storage |
| Cache / queue | Redis 7 | Cache and queue backend |
| Containers | Docker Compose | Local PostgreSQL, Redis, forecasting service |
| Local LLM | Ollama | Later constrained explanations only; not numeric forecasting |

## 2.2 Local services and ports

- Laravel: `http://127.0.0.1:8000`
- React/Vite: `http://localhost:5173`
- FastAPI: `http://127.0.0.1:8001`
- FastAPI health: `http://127.0.0.1:8001/health`
- PostgreSQL Docker host port: `5433` → container port `5432`
- PostgreSQL database: `marketsense`
- PostgreSQL user: `marketsense`
- Redis: `127.0.0.1:6379`

A native Windows PostgreSQL 18 service is already using port `5432`. Do not stop or uninstall it. Laravel connects to the Docker PostgreSQL instance through `127.0.0.1:5433`. Docker-to-Docker traffic uses the Compose service hostname and internal port `5432`.

Existing Docker containers:
- `marketsense-postgres`
- `marketsense-redis`
- `marketsense-forecasting`

Preserve named volume `marketsense_postgres_data`.

## 2.3 Current database foundation

The Phase 1.3 migrations and models are implemented and tested. Existing application tables:

- `providers`
- `assets`
- `market_instruments`
- `market_candles`
- `user_preferences`

Framework tables include users, sessions, cache, jobs, failed jobs, personal access tokens and migrations.

Existing model relationships:
- `User` has one `UserPreference`.
- `Provider` has many `MarketInstrument`.
- `Asset` has many `MarketInstrument`.
- `MarketInstrument` belongs to `Asset` and `Provider`, and has many `MarketCandle`.
- `MarketCandle` belongs to `MarketInstrument`.

The `ProviderSeeder` already seeds Moomoo and Luno. Use these records; do not create duplicate providers.

`market_candles` already uses decimal/numeric financial values, UTC timestamps, a unique key `(instrument_id, timeframe, timestamp)`, and OHLC/volume checks. Use idempotent upserts.

## 2.4 Existing verified health

The Laravel `/api/v1/health` endpoint previously returned HTTP 200 with PostgreSQL, Redis and FastAPI connected. Preserve this behaviour.

The React dashboard already displays Laravel API, PostgreSQL, Redis and FastAPI health. Do not redesign or remove it during this phase.

---

# 3. Provider Credential Status and Security Decisions

## 3.1 User-confirmed status

| Provider | User-confirmed status | Implementation consequence |
|---|---|---|
| Luno | Existing API key has the predefined **Read-only access** permission set | Do not create or request a more permissive key. Prefer public market-data calls first; only use the existing read-only key if the endpoint requires authentication. |
| Luno | UI offers no individual permission selection | The read-only preset is broader than the app's market-data requirement. Do not connect it until unauthenticated market-data access has been tested and the exact need for authentication is established. |
| Moomoo | OpenAPI application is registered | Application is registered, but active/approved status, Client ID availability, callback configuration and `quote:read` availability still need confirmation. |
| Moomoo | Other application details not yet verified | Do not assume a callback URI, client ID, token lifetime, refresh behaviour, or market entitlement. |

**Never ask the user to paste secrets into GitHub Copilot Chat or this conversation.** The user enters secrets only into local configuration or the provider's official authorization screen.

## 3.2 Luno permission decision

The uploaded Luno OpenAPI documentation describes HTTP Basic Authentication using:

- API key ID as the Basic Auth username.
- API key secret as the Basic Auth password.

The same documentation defines a predefined **Read-only access** permission set that includes viewing:
- balances,
- transactions,
- addresses,
- orders,
- withdrawals,
- beneficiaries,
- transfers,
- staking.

It does not include order creation or other write operations. It is nevertheless broader than the MarketSense market-data requirement.

Implementation order:

1. Test `GET /api/exchange/1/markets` without authentication.
2. Test `GET /api/exchange/1/candles` without authentication.
3. If candles return an authentication error, test with the existing read-only key locally.
4. Do not print request headers, Basic Auth values, key ID, key secret, or full credential-bearing exception context.
5. Do not create an API key with Trading access.
6. Do not call wallet, order, withdrawal, send, transfer, address creation or other account endpoints.

The OpenAPI operation itself lists `MP_None` for candles and has no explicit security block, but the documentation changelog says the candles endpoint became authenticated. Treat this as a documentation inconsistency and verify endpoint behaviour. Do not assume either interpretation without a test.

## 3.3 Moomoo authorization decision

The uploaded Moomoo OpenAPI specification describes OAuth 2.1 Authorization Code with PKCE as the recommended flow:

- No Client Secret is required for this documented PKCE flow.
- Client ID is used.
- PKCE method: SHA-256.
- Authorization URL: `https://webapi.moomoo.com/oauth2/authorize/confirm`
- Token URL: `https://webapi.moomoo.com/oauth2/token`
- API host: `https://webapi.moomoo.com`
- Default documented scope: `quote:read`.

Initial scope must be **only**:

```text
quote:read
```

Do not request:
- `trade:write`
- `quote:write`
- `trade:read`
- `accid:*`

The user must confirm the application is active/approved, Client ID is available, redirect URI can be configured, and `quote:read` is selectable. Do not invent a callback URI or token lifetime. OAuth callback details, refresh/revocation semantics and market-specific entitlements remain verification items.

---

# 4. API Reference — Exact Operations from Uploaded Specifications

The authoritative files supplied to this project are:

- `moomoo api documentation.json`
- `luno api documentation.json`

Use these files as the implementation source of truth. Do not replace their schemas with guessed endpoints or parameters. If the spec is ambiguous or incomplete, mark the behaviour `Needs verification` and isolate it behind an adapter/configuration boundary.

## 4.1 Moomoo API

### Base URL

```text
https://webapi.moomoo.com
```

### A. Instrument search

```http
GET /api/v1.0/quote/search-quote
```

Query parameters:

| Parameter | Required | Type / constraint | Meaning |
|---|---:|---|---|
| `keyword` | Yes | string, 1–200 characters | Instrument keyword, e.g. AAPL or 00700 |
| `page_size` | No | integer, default 10, min 1, max 100 | Number of returned rows |

The operation searches stocks, ETFs, plates, indexes, options and futures. The response includes market, prefixed code, name, localized names, security type and stock ID. The prefixed `code` is the provider symbol for other quote operations.

OAuth security in the spec: `quote:read`.

### B. Historical K-line

```http
GET /api/v1.0/quote/{symbol}/history-kline
```

Path parameter:

| Parameter | Required | Meaning |
|---|---:|---|
| `symbol` | Yes | Prefixed market symbol, e.g. market.symbol format |

Query parameters from the uploaded schema:

| Parameter | Required | Type / constraints | Documented default / meaning |
|---|---:|---|---|
| `start` | No | `YYYY-MM-DD` | Start date |
| `end` | No | `YYYY-MM-DD` | Empty by default |
| `next_time` | No | int64 | Default 0; historical pagination cursor |
| `ktype` | No | integer enum | Default 2; see enum below |
| `autype` | No | integer enum `[0,1,2]` | Default 1 |
| `num` | No | integer, 1–370 | Default 370; maximum 370 bars |
| `extended_time` | No | integer enum `[0,1,2]` | Default 0 |
| `pred_side` | No | integer enum `[0,1,2]` | Default 0 |
| `page_token` | No | string, up to 48 chars, 48 lowercase hex when present | Continuation token when quota protection is enabled |

`ktype` enum in the supplied schema:

```text
1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 14, 15, 26, 29,
101, 105, 110, 115, 130, 145
```

Do not guess the meaning of each numeric K-line enum. Create an explicit, reviewed mapping only after confirming the enum descriptions in the operation schema/documentation. Keep provider interval values separate from the app's normalized timeframe labels.

Pagination behaviour documented by Moomoo:

- Historical K-line pagination moves toward earlier data.
- `num` cannot exceed 370.
- `next_time` can be used for pagination.
- When history quota protection is enabled, the response may return `pagination.next_page_token`; pass it as `page_token` for the next page.
- Page tokens expire after 15 minutes.
- Tokens are bound to the current user, symbol and effective `start`, `ktype`, `autype`, `num`, `extended_time`, and `pred_side` values. Keep these values unchanged across token continuation.
- If quota protection is disabled, no page token is returned and sending `page_token` may return `-8 unsupported`; restart using `end` or `next_time`.
- Other rate limits still apply.

The schema lists OAuth `quote:read` for this operation.

### C. Market snapshot

```http
POST /api/v1.0/quote/snapshot
```

Description from the uploaded spec:

- Batch market snapshots / real-time quote.
- Subscription is required for each symbol.
- Maximum 400 codes per call.

OAuth security in the spec: `quote:read`.

Do not claim real-time quote support until the required subscription and the user's market entitlements are confirmed. Historical candles are the initial priority.

### Moomoo implementation cautions

- Instrument availability and quote permissions vary by market and account.
- Do not infer API entitlement from the Moomoo app's ability to display an instrument.
- Search for supported instruments before inserting them.
- Do not assume a spot-gold instrument exists. Search only Moomoo's supported catalogue for eligible gold-related ETFs/futures. If spot gold is unavailable, record it as unsupported; do not add a third-party provider.
- Futures have expiry/roll characteristics. Do not treat a futures contract as spot gold.
- Convert Moomoo candle timestamps from the documented source unit after verifying the exact response schema. The project storage format is UTC.
- Preserve provider payload fields only where useful; never persist auth material.

## 4.2 Luno API

### Base URL

```text
https://api.luno.com
```

### A. Market catalogue

```http
GET /api/exchange/1/markets
```

Optional query parameter:

| Parameter | Required | Type | Meaning |
|---|---:|---|---|
| `pair` | No | array of strings | Filter to specified pairs |

The operation returns supported market information including market ID, base and counter currencies, minimum/maximum price and volume, price/volume scales and trading status.

Use the live catalogue to discover supported pairs. Do not assume `XBTMYR`, `BTCMYR`, or any other pair exists until the response confirms it. Luno's documentation uses `XBT` for Bitcoin in its currency conventions; map symbols carefully without rewriting the provider's actual pair ID.

The documentation changelog dated 2026-10-21 states that `UNAVAILABLE` may be returned as a `trading_status` value. Treat only `ACTIVE` as tradable. For this phase, record market availability accurately; do not submit trades.

### B. Historical candles

```http
GET /api/exchange/1/candles
```

Required query parameters:

| Parameter | Required | Type | Meaning |
|---|---:|---|---|
| `pair` | Yes | string | Exact Luno market pair ID |
| `since` | Yes | int64 | Start timestamp in milliseconds |
| `duration` | Yes | int64 | Candle duration in seconds |

Documented candle durations in seconds:

```text
60, 300, 900, 1800, 3600, 10800, 14400, 28800,
86400, 259200, 604800
```

These correspond to:

| Seconds | Normalized timeframe |
|---:|---|
| 60 | 1m |
| 300 | 5m |
| 900 | 15m |
| 1800 | 30m |
| 3600 | 1h |
| 10800 | 3h |
| 14400 | 4h |
| 28800 | 8h |
| 86400 | 1d |
| 259200 | 3d |
| 604800 | 7d |

The supplied documentation indicates:
- Candle records are ordered oldest to newest.
- Up to 1,000 candles are returned per request.
- To retrieve more history, advance `since` based on the last returned candle and the requested duration.
- Timestamps are Unix milliseconds.
- OHLCV values are decimal strings.
- The endpoint's auth requirement is ambiguous: operation text says `MP_None`, but the changelog states the endpoint became authenticated. Verify unauthenticated first, then use the existing read-only key only if required.

Do not create a busy polling loop. Respect market-data caching/rate limits.

### Luno documented rate limit

The uploaded documentation states a general limit of 300 calls per minute. Market data may be cached for up to one second. Treat this as a ceiling, not a target. Implement conservative request pacing, bounded retries and backoff for 429 responses.

---

# 5. Internal Normalized Data Contract

Provider-specific response parsing must remain inside provider adapters. Laravel business logic and downstream analytics must not depend on raw provider response shapes.

A normalized candle should contain at least:

```json
{
  "provider_code": "luno",
  "provider_symbol": "XBTMYR",
  "timeframe": "1h",
  "timestamp": "2026-11-30T00:00:00Z",
  "open": "250000.0000000000",
  "high": "251000.0000000000",
  "low": "249000.0000000000",
  "close": "250500.0000000000",
  "volume": "0.1234567890",
  "is_complete": true,
  "source_payload": {}
}
```

This JSON is an illustrative shape only; the values and pair are not real market data.

Rules:

- Prices and volumes must remain decimal strings/decimal values; never use binary floating-point for financial persistence.
- Convert timestamps to UTC before persistence.
- Preserve source timestamp and provider symbol where useful for traceability.
- Validate `high >= low`, `high >= open`, `high >= close`, `low <= open`, `low <= close`, and `volume >= 0` when volume is present.
- Do not fabricate missing candles.
- Do not silently convert missing or invalid data to zero.
- Do not mark incomplete candles as complete.
- Use the existing candle unique key and upsert idempotently.
- Do not overwrite a candle with an older or less authoritative incomplete version without an explicit policy.

Suggested timeframe vocabulary:

```text
1m, 3m, 5m, 10m, 15m, 30m, 1h, 2h, 3h, 4h,
8h, 1d, 3d, 1w, 1mo
```

Only expose timeframes that the selected provider actually supports. Do not imply all providers support every timeframe.

---

# 6. Required Implementation Design

Copilot must inspect the existing repository before editing. Follow existing Laravel naming, conventions and dependency patterns. Do not generate a parallel architecture or duplicate existing models/migrations.

## 6.1 Suggested Laravel boundaries

Implement provider code under a clear namespace, for example:

```text
backend/app/Services/MarketData/
    Contracts/
        MarketDataProvider.php
    DTOs/
        ProviderInstrument.php
        NormalizedCandle.php
        ProviderCapability.php
    Providers/
        Moomoo/
            MoomooClient.php
            MoomooAuthService.php
            MoomooMarketDataProvider.php
            MoomooResponseMapper.php
        Luno/
            LunoClient.php
            LunoMarketDataProvider.php
            LunoResponseMapper.php
    Exceptions/
        ProviderAuthenticationException.php
        ProviderRateLimitException.php
        ProviderUnavailableException.php
        InvalidProviderResponseException.php
```

These are suggested paths, not permission to duplicate existing classes. Inspect the codebase first and adapt the structure if equivalent code already exists.

The provider-neutral interface should support the minimum operations needed in this phase:

```php
interface MarketDataProvider
{
    public function code(): string;

    public function listInstruments(array $filters = []): array;

    public function getCandles(
        string $providerSymbol,
        string $timeframe,
        ?DateTimeInterface $from = null,
        ?DateTimeInterface $to = null
    ): array;

    public function capabilities(): array;
}
```

A quote method may be added for Moomoo only if the snapshot subscription and entitlement requirements are implemented and tested. Do not pretend Luno and Moomoo have identical quote capabilities.

The DTOs should be typed and validated. Use Laravel HTTP client (`Illuminate\Support\Facades\Http`) unless the project already has a suitable HTTP abstraction. Apply explicit connect/overall timeouts and bounded retries. Do not retry non-transient 4xx errors indiscriminately.

## 6.2 Credential configuration

Use environment variables only for local secrets. Add placeholder keys to `.env.example`, never real values.

Potential variable names:

```dotenv
# Luno — leave empty when public market-data access works
LUNO_API_KEY_ID=
LUNO_API_KEY_SECRET=
LUNO_AUTH_ENABLED=false

# Moomoo OAuth PKCE
MOOMOO_CLIENT_ID=
MOOMOO_REDIRECT_URI=
MOOMOO_AUTHORIZATION_URL=https://webapi.moomoo.com/oauth2/authorize/confirm
MOOMOO_TOKEN_URL=https://webapi.moomoo.com/oauth2/token
MOOMOO_API_BASE_URL=https://webapi.moomoo.com
MOOMOO_SCOPES=quote:read
```

Do not add `MOOMOO_CLIENT_SECRET` unless a later official specification explicitly requires it; the uploaded PKCE scheme says no Client Secret.

Do not add credentials to:
- frontend `.env` or `VITE_*` variables,
- React source,
- `docker-compose.yml` committed literals,
- migrations or seeders,
- PostgreSQL plaintext columns,
- logs, telemetry, exception messages,
- README examples containing realistic secrets.

Ensure `.env` remains ignored by Git. Do not print environment values in commands or debugging output.

### Secret/token persistence

Before implementing token persistence, determine whether the application can safely use encrypted Laravel configuration/cache or whether durable token storage is required for the OAuth flow. Do not store tokens in plaintext.

If persistent storage is necessary:
- add a dedicated encrypted token store only after documenting why it is required;
- use Laravel encryption or a suitable secret-management mechanism;
- never return encrypted or decrypted token values through API responses;
- avoid storing tokens in the existing `providers` table;
- do not add a credentials table without a concrete requirement;
- define token expiry/refresh behaviour only from verified provider documentation or observed successful responses.

For this local MVP, do not invent token refresh semantics. If Moomoo's token lifetime/refresh contract is not verified, surface a clear reauthorization-required state instead of guessing.

## 6.3 Moomoo PKCE flow

Implement a backend-owned OAuth flow. React should only initiate the flow and display status. The backend must own state/verifier generation and token exchange.

Required security controls:
- cryptographically secure random `state`;
- cryptographically secure PKCE verifier;
- S256 challenge;
- state validation on callback;
- short-lived, one-time state/verifier storage;
- session/user binding as appropriate;
- callback URL allowlisting / exact redirect URI match;
- reject missing, expired, reused or mismatched state;
- do not log authorization codes, state, verifier, tokens or callback query values;
- HTTPS in production; localhost callback permitted for local development only if provider supports it.

The uploaded OpenAPI spec identifies authorization and token URLs, Client ID and S256 PKCE. It does not fully establish callback parameter names, token response fields, refresh semantics, token lifetime or revocation semantics. Inspect any additional official application instructions and the full OpenAPI auth scheme before finalizing those details. Mark unresolved items `Needs verification`; do not fabricate a working flow.

Request only `quote:read`. Do not add any order endpoint or trading scope.

## 6.4 Luno client

- Use `https://api.luno.com` as base URL.
- For authenticated calls, use HTTP Basic Auth with key ID and secret.
- Never build Basic Auth headers manually in a way that logs the secret.
- Use Laravel HTTP client's `withBasicAuth()` or an equivalent safe mechanism.
- Default to unauthenticated requests for public market-data endpoints until tested.
- Only set `LUNO_AUTH_ENABLED=true` if the candle endpoint actually requires authentication and the user has confirmed the existing key is available locally.
- No account, wallet, order, withdrawal, transfer, send or address operations.

## 6.5 Instrument discovery and mapping

Use live catalogue/search results to create or update records using the existing schema:

- `providers`
- `assets`
- `market_instruments`

Rules:
- Reuse existing Moomoo/Luno provider records.
- Use database transactions for related asset/instrument writes.
- Use `updateOrCreate`/upsert with the existing unique keys; do not create duplicates.
- Do not assume provider symbol equals canonical asset symbol.
- Keep `provider_symbol` exactly as returned by provider.
- Use `quote_currency` from provider catalogue/metadata.
- Use metadata JSONB for relevant provider-specific fields such as market ID, trading status, scales and security type.
- Do not insert a symbol if it was not returned by the provider or otherwise verified.
- For crypto, use the exact Luno pair ID from the market catalogue.
- For Moomoo, use the prefixed symbol from instrument search.
- Mark unsupported instruments explicitly in capability reporting; do not create fake placeholder instruments.

Gold-specific restriction:
- Search Moomoo only for supported gold-related ETFs/futures/instruments.
- Distinguish spot gold from a gold ETF or futures contract.
- Do not represent a gold ETF/futures price as spot gold.
- If no suitable spot benchmark is available through Moomoo, mark spot gold unavailable.
- Do not introduce GoldAPI or any replacement source.

---

# 7. Testing Requirements

All tests must be safe and deterministic. Use mocked HTTP responses for routine tests. Live tests must be explicit, read-only and opt-in.

## 7.1 Unit tests

At minimum:

### Moomoo
- instrument-search response mapping;
- historical K-line response mapping;
- K-line timestamp conversion;
- 370-bar request cap;
- pagination using `next_time`;
- page-token continuation preserving bound parameters;
- page-token expiry / unsupported handling;
- unsupported `ktype` rejected before request;
- snapshot batching never exceeds 400 symbols;
- snapshot capability marked unavailable unless subscription/entitlement confirmed;
- OAuth state mismatch/expiry/reuse rejected;
- PKCE S256 challenge generated correctly;
- no token or auth value appears in logs or API output.

### Luno
- market catalogue response mapping;
- exact pair ID preserved;
- trading status `ACTIVE` vs `UNAVAILABLE`;
- candle decimal-string parsing;
- timestamp milliseconds conversion;
- candle ordering oldest-to-newest;
- 1,000-candle pagination boundary;
- `since` advancement without duplicate records or infinite loops;
- supported duration mapping and unsupported duration rejected;
- unauthenticated endpoint success path;
- 401 path with auth disabled reported clearly;
- authenticated retry path uses Basic Auth only when configured;
- 429 rate-limit response/backoff;
- no credential values in logs or API output.

### Normalization / persistence
- invalid OHLC rejected;
- negative volume rejected;
- decimal precision retained;
- duplicate candle upsert is idempotent;
- timestamps stored in UTC;
- missing candles are not fabricated;
- incomplete candle status is preserved;
- provider errors are translated without leaking raw secrets.

## 7.2 Integration tests

- Laravel service container resolves both adapters.
- Provider records resolve to the existing seeded Moomoo and Luno records.
- Mocked market discovery can persist instruments without duplicates.
- Mocked candles can be persisted and re-read through Eloquent.
- Existing migrations and models remain compatible.
- No database reset or volume deletion is performed.

## 7.3 Build and regression tests

Run from the correct directories:

```powershell
# Backend
cd C:\Aiman\Personal\marketsense-ai\backend
php artisan test
php artisan migrate:status
php artisan route:list --path=api

# Frontend
cd C:\Aiman\Personal\marketsense-ai\frontend
npm run build

# Return to project root and check service state
cd C:\Aiman\Personal\marketsense-ai
docker compose ps
```

Also verify:

```powershell
curl.exe -i http://localhost:8000/api/v1/health
curl.exe -i http://localhost:8001/health
```

Expected existing health dependencies: database, Redis and forecasting API connected. Do not treat a provider being unconfigured as a failure of the core application health endpoint; provider status should be a separate capability/connection status.

## 7.4 Live provider tests

Only perform after local credential configuration and explicit user confirmation.

- Luno: first test public market catalogue and candles without auth; if candle authentication is required, use the existing read-only key locally.
- Moomoo: perform OAuth PKCE authorization only after application status, Client ID, callback and scope have been verified.
- Live tests must be read-only.
- Do not place or cancel orders.
- Do not call wallet/withdrawal/transfer/send endpoints.
- Redact tokens, authorization codes, key IDs and secrets from output.
- Report exact instrument, interval, result count, response status and timestamp range, but never credential material.

---

# 8. Provider Capability Matrix

Maintain a capability matrix in code documentation or a small project document. Use only these states:

- `Documented`
- `Implemented`
- `Mock-tested`
- `Live-tested`
- `Blocked`
- `Unsupported`
- `Needs verification`

Initial expected matrix:

| Capability | Moomoo | Luno |
|---|---|---|
| Authentication | OAuth 2.1 PKCE documented; app registration reported; application details pending | Basic Auth documented; existing key is read-only |
| Instrument discovery | `GET /api/v1.0/quote/search-quote` documented | `GET /api/exchange/1/markets` documented |
| Historical candles | `GET /api/v1.0/quote/{symbol}/history-kline` documented | `GET /api/exchange/1/candles` documented; auth ambiguity |
| Real-time quote | Snapshot documented; subscription required | Not part of the initial confirmed capability |
| Pagination | `next_time` and optional page token; max 370 bars | `since`; max 1,000 candles |
| Bursa/US coverage | Must be discovered and entitlement-tested | Not applicable unless pair catalogue provides it |
| Crypto coverage | Do not assume; not the selected primary source | Must be discovered from live pair catalogue |
| Gold spot | Needs verification; do not infer from ETF/futures | Not supported by current project scope |
| Gold ETF/futures | Search Moomoo catalogue; verify instrument and entitlement | Not applicable |
| Live API test | Pending | Pending |

Do not upgrade a capability to `Live-tested` until an actual successful request has been performed and recorded.

---

# 9. Suggested Implementation Order for Copilot

Copilot must work in small, reviewable increments. Do not attempt the entire phase in one giant code generation.

## Task 0 — Repository inspection (no code changes)

1. Inspect Laravel directory structure, existing service providers, config, routes, models, migrations, tests and `.env.example`.
2. Inspect existing React health dashboard and API client; avoid unnecessary UI changes.
3. Inspect `docker-compose.yml`, `.gitignore` and current environment variable conventions.
4. Confirm existing provider seeder/model/table names and unique constraints.
5. Report the proposed file list and any conflicts before editing.

**Stop and ask the user to approve the proposed structure before making broad changes.**

## Task 1 — Provider contracts and DTOs

1. Add provider-neutral interface.
2. Add typed normalized instrument/candle/capability DTOs.
3. Add provider-specific exception classes.
4. Add unit tests for DTO validation and decimal/timestamp handling.
5. No live HTTP calls yet.

## Task 2 — Luno adapter (public market-data first)

1. Implement Luno HTTP client without credentials by default.
2. Implement `GET /api/exchange/1/markets`.
3. Implement `GET /api/exchange/1/candles`.
4. Add exact pair and duration mapping.
5. Add 1,000-candle pagination with bounded progress checks.
6. Test unauthenticated behaviour using mocked tests first.
7. Add optional Basic Auth using env variables, disabled by default.
8. Never implement account or trading endpoints.
9. Report whether live candles work without auth. If not, ask the user to configure their existing read-only key locally; never ask for the secret in chat.

## Task 3 — Moomoo instrument search and K-line adapter

1. Implement the HTTP client and response envelope/error handling.
2. Implement instrument search.
3. Implement K-line retrieval with `num <= 370`.
4. Implement `next_time` pagination.
5. Implement optional page-token continuation only when the response supplies a valid token.
6. Keep all bound pagination parameters unchanged.
7. Add mapping for verified K-line types only.
8. Do not implement OAuth callback until Task 4's configuration facts are known.
9. Do not implement snapshot until subscription requirements and market entitlements are confirmed.

## Task 4 — Moomoo PKCE configuration and authorization

Before coding callback details, collect from the user only non-secret facts:
- application active/approved?
- Client ID visible?
- callback URI configurable or preconfigured?
- `quote:read` available?

Then:
1. Confirm exact callback URL with user and provider UI.
2. Implement secure state/verifier storage and S256 challenge.
3. Implement authorization redirect and callback validation.
4. Exchange code at documented token URL.
5. Inspect actual token response and official instructions to establish expiry/refresh behaviour.
6. Encrypt token storage if persistence is required.
7. Add reauthorization-required handling if refresh is not supported/verified.
8. Never expose tokens to frontend.
9. Test callback attack cases and no-secret logging.

## Task 5 — Instrument discovery and persistence

1. Pull provider catalogues/search results.
2. Map only real supported instruments.
3. Reuse existing providers/assets/instruments.
4. Add idempotent persistence.
5. Validate market, currency, instrument type and provider symbol.
6. Add tests for duplicates and unsupported instruments.
7. Gold coverage must remain explicitly differentiated between spot, ETF and futures.

## Task 6 — Candle ingestion service

1. Add an application service that accepts provider, instrument, timeframe and date range.
2. Resolve provider adapter from the container.
3. Retrieve and normalize candles.
4. Validate candles.
5. Upsert into `market_candles`.
6. Record useful ingestion outcome metadata only if an appropriate existing mechanism exists; do not introduce a large unrelated ingestion subsystem.
7. Do not add a recurring scheduler in this phase unless the user explicitly expands scope.

## Task 7 — Read-only API endpoints and status

Add only the minimal Laravel API routes/controllers needed to:
- inspect provider capability/connection state;
- request instrument discovery;
- trigger a bounded, explicit candle sync for a selected instrument.

Protect endpoints with the existing auth conventions. Validate all user-supplied provider symbols/timeframes/date ranges. Do not expose credential configuration or raw provider responses containing sensitive information.

Do not redesign the dashboard. A small provider status panel may be added only after backend capability reporting is stable and existing UI behaviour is preserved.

## Task 8 — Regression, documentation and handover

1. Run all backend tests.
2. Run frontend production build.
3. Verify health endpoints and Docker services.
4. Verify no `.env` or credentials are staged/tracked.
5. Update capability matrix accurately.
6. Record exact live-test results and unresolved limitations.
7. Only after the phase acceptance criteria pass, create the phase handover documents and ZIP.

---

# 10. Acceptance Criteria — Phase Completion

The phase is complete only when all applicable items are satisfied and evidence is recorded.

## Architecture and security
- [ ] Provider-neutral interface exists and is used by provider-specific adapters.
- [ ] Only Moomoo and Luno are implemented.
- [ ] No third-party market-data provider has been added.
- [ ] No live trading/order placement code has been added.
- [ ] No `trade:write` Moomoo scope has been requested or implemented.
- [ ] Luno API key is not used unless required for market candles and configured locally.
- [ ] No secrets or tokens appear in frontend code, API responses, logs, tests, Git or database plaintext.
- [ ] `.env` remains untracked and `.env.example` contains placeholders only.

## Luno
- [ ] Market catalogue parsing is implemented and tested.
- [ ] Supported pairs are discovered from the actual catalogue, not hardcoded assumptions.
- [ ] Candle parsing, timestamp conversion, decimal precision and pagination are tested.
- [ ] Authentication behaviour has been tested and documented.
- [ ] If live access is available, market catalogue and at least one candle request are live-tested read-only.

## Moomoo
- [ ] Instrument search parsing is implemented and tested.
- [ ] Historical K-line parsing, max-370 limit and pagination are tested.
- [ ] Application status, Client ID availability, callback URI and `quote:read` availability are confirmed.
- [ ] PKCE is implemented securely if provider configuration permits.
- [ ] OAuth token lifecycle is documented from verified behaviour; unknowns remain explicitly unresolved.
- [ ] If live access is available, at least one instrument search and historical K-line request are live-tested read-only.

## Persistence and regression
- [ ] Instruments are persisted idempotently using existing tables.
- [ ] Candles are persisted idempotently using existing unique key.
- [ ] Financial decimals and UTC timestamps are preserved.
- [ ] Existing database migrations are not destructively reset.
- [ ] `php artisan test` passes.
- [ ] `npm run build` passes.
- [ ] `/api/v1/health` and FastAPI `/health` pass.
- [ ] Docker containers and PostgreSQL data volume remain intact.

If provider access is blocked by approval, subscription, regional availability or permissions, report the provider capability as `Blocked` or `Needs verification`; do not falsely mark the phase as fully live-tested. The phase may be reported as implementation-complete with a clearly documented live-test blocker only if the user agrees.

---

# 11. Explicitly Out of Scope

Do not implement these in this phase:

- technical indicators or chart-pattern detection;
- numeric forecasting models;
- BUY/HOLD/SELL recommendation engine;
- Ollama market analysis or financial explanations;
- watchlists or portfolio transaction management;
- backtesting;
- fee modelling;
- continuous scheduled ingestion;
- cloud/Azure deployment;
- live trading, order submission, order modification or cancellation;
- additional data providers.

These belong to later project phases.

---

# 12. Required Copilot Working Protocol

Paste the following instructions into GitHub Copilot Chat at the beginning of the phase:

> You are implementing the Provider Integrations phase for MarketSense AI. Read this entire instruction file and inspect the existing repository before editing.
>
> Work in the exact task order in Section 9. Complete one bounded task at a time. Before each task, state the files you intend to inspect/change and the reason. Do not make broad unrelated refactors.
>
> Treat the uploaded `moomoo api documentation.json` and `luno api documentation.json` as the API source of truth. Use the exact paths, parameters, enums, pagination rules and auth details documented there. If an operation is ambiguous or a detail is absent, do not guess: mark it `Needs verification` and ask for the required non-secret information.
>
> Only Moomoo and Luno are allowed providers. Do not add GoldAPI or any other provider. Moomoo is read-only with `quote:read` only. Luno must use public market-data access first; if authentication is required, use the existing read-only key configured locally. Never request or implement order-write, transfer, withdrawal, send or other write permissions.
>
> Never ask the user to paste credentials, tokens, authorization codes, private keys or secrets into Copilot Chat. Do not print secrets in terminal output, logs, tests, exceptions or API responses. Use `.env` locally and placeholders in `.env.example`; verify `.env` is ignored by Git.
>
> Preserve the current Laravel 12 + React + FastAPI + PostgreSQL + Redis architecture, existing migrations, provider seed records, database contents and Docker volumes. Do not run `migrate:fresh`, `db:wipe`, `docker compose down -v`, `docker volume prune`, or any destructive reset command.
>
> Use decimal-safe financial handling, UTC timestamps, response validation, idempotent upserts, bounded retries and pagination progress checks. Do not fabricate instruments, pairs, candles or provider capabilities.
>
> Add mocked tests before live tests. Live tests must be explicitly read-only and must not submit trades. Run the backend test suite, frontend build and health checks after meaningful changes.
>
> Stop after each task and report: files changed, implementation details, commands run, test results, unresolved issues and the next task. Wait for user approval before proceeding to the next bounded task.
>
> Do not create phase handover documents until the phase is complete. At completion, create `PHASE_2_SUMMARY.md`, `NEXT_PHASE_INSTRUCTIONS.md`, `PROJECT_STATUS.md`, and a ZIP containing those documents. Distinguish implemented, mock-tested, live-tested, blocked and unsupported capabilities.

---

# 13. First Copilot Prompt — Start Here

After adding this Markdown file to the repository (suggested path: `docs/phases/PHASE_2_PROVIDER_INTEGRATIONS.md`), send Copilot this prompt:

> Read `docs/phases/PHASE_2_PROVIDER_INTEGRATIONS.md` completely. Start with **Task 0 — Repository inspection only**. Do not edit files yet.
>
> Inspect the current Laravel backend, provider models/seeder, market instrument and candle models/migrations, API routes, service providers, tests, `.env.example`, `.gitignore`, Docker Compose and React health dashboard.
>
> Then report:
> 1. What relevant code already exists.
> 2. What is missing.
> 3. Any conflicts between the proposed design and the actual repository.
> 4. The exact file list you propose for Task 1.
> 5. Any security or API-spec questions that must be resolved.
>
> Do not display environment values or credentials. Do not run destructive commands. Wait for my approval before editing.

---

# 14. Open Items Requiring User Confirmation

These are not implementation assumptions. Ask the user when the relevant task is reached.

## Moomoo
- [ ] Is the application active/approved?
- [ ] Is the Client ID visible in the application settings?
- [ ] Can the callback/redirect URI be configured, or is one already assigned?
- [ ] Is `quote:read` available?
- [ ] Which market permissions/subscriptions are enabled for Bursa Malaysia and US markets?
- [ ] Is there an accessible gold-related instrument? Is it spot, ETF or futures?
- [ ] What are the actual token expiry, refresh and revocation semantics?

## Luno
- [x] User has an existing API key.
- [x] User confirmed its permission set is Read-only access.
- [x] User confirmed Luno does not offer individual permission selection in their current key UI.
- [ ] Does the market catalogue endpoint work without authentication?
- [ ] Does the candles endpoint work without authentication?
- [ ] If candles require auth, can the existing read-only key be configured locally for this project?

Do not ask the user to disclose the values of any credentials.

---

# 15. Final Reporting Format

At the end of every bounded task, report:

1. **Task status:** Complete / Partially complete / Blocked.
2. **Files changed:** exact paths.
3. **API operations implemented:** exact method and path.
4. **Security:** scopes/permissions used; confirmation that secrets are not exposed.
5. **Tests:** commands and pass/fail results.
6. **Live test evidence:** endpoint, instrument, interval, result count and time range; no credentials.
7. **Capability matrix updates:** use only the defined statuses.
8. **Known issues and unresolved verification items.**
9. **Next task:** one bounded task only.

At phase completion, create:
- `PHASE_2_SUMMARY.md`
- `NEXT_PHASE_INSTRUCTIONS.md`
- `PROJECT_STATUS.md`
- `MarketSense_AI_Phase_2_Handover.zip`

Never claim live integration works unless a real read-only request succeeded.
