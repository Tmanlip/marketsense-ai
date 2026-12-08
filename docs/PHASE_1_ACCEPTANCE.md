# Phase 1 — Acceptance checklist

- [ ] Repository initialized with `main` and `develop` branches
- [ ] React + TypeScript frontend starts on port 5173
- [ ] Laravel 12 API starts on port 8000
- [ ] FastAPI starts on port 8001 and `/health` returns `{"status":"ok","service":"forecasting"}`
- [ ] PostgreSQL accepts connections on port 5432
- [ ] Redis responds to `PING` on port 6379
- [ ] Laravel can connect to PostgreSQL
- [ ] Laravel can call FastAPI `/health`
- [ ] Python service can connect to PostgreSQL
- [ ] Environment files and credentials are excluded from Git
- [ ] README contains reproducible setup instructions

## Exit criteria
Do not begin live provider ingestion until all services pass the checks above and the database migration baseline is committed.
