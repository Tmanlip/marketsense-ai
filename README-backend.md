# Laravel API

Generate the full Laravel 12 application in this directory from the repository root:

```powershell
composer create-project laravel/laravel backend "^12.0"
```

Then configure PostgreSQL in `backend/.env` (use `127.0.0.1` as DB_HOST when Laravel runs on the host), generate the application key and run migrations.

Planned Phase 1 backend responsibilities:
- Health and API version endpoints
- Authentication foundation
- User preferences and watchlists
- Asset/provider/instrument reference data
- Internal HTTP client for the Python forecasting service

Keep provider credentials on the server. Phase 1 uses read-only data access and does not place orders.
