# MarketSense AI — Phase 1 Starter

Local-first foundation for a market analytics, forecasting, portfolio and backtesting platform.

## Stack
- React + TypeScript + Vite + Material UI
- Laravel 12 REST API (created locally with Composer)
- Python FastAPI forecasting service
- PostgreSQL + Redis via Docker Compose

## Prerequisites
- Docker Desktop
- Node.js 20.19+ or 22.12+
- PHP 8.2+ and Composer
- Python 3.11+

## 1. Configure environment
```powershell
Copy-Item .env.example .env
```

## 2. Start infrastructure and forecasting service
```powershell
docker compose up -d --build postgres redis forecasting
docker compose ps
```
PostgreSQL is exposed on `localhost:5432`; Redis on `localhost:6379`; FastAPI on `http://localhost:8001`.

## 3. Start the frontend
```powershell
cd frontend
npm install
npm run dev
```
Open `http://localhost:5173`.

## 4. Create the Laravel API
In a second terminal, from the repository root:
```powershell
composer create-project laravel/laravel backend "^12.0"
cd backend
Copy-Item .env.example .env
php artisan key:generate
```
Update the database section in `backend/.env`:
```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=marketsense
DB_USERNAME=marketsense
DB_PASSWORD=change_this_password
```
Install the PostgreSQL PHP extension (`pdo_pgsql`) and ensure it is enabled. Then:
```powershell
php artisan migrate
php artisan serve --host=0.0.0.0 --port=8000
```
Open `http://localhost:8000`.

> Laravel is intentionally created with Composer rather than shipping a partial Laravel framework tree. This keeps the generated application complete and compatible with Laravel's own installer.

## 5. Verify services
- Frontend: `http://localhost:5173`
- Laravel: `http://localhost:8000`
- FastAPI health: `http://localhost:8001/health`
- FastAPI docs: `http://localhost:8001/docs`
- PostgreSQL: `localhost:5432`
- Redis: `localhost:6379`

## 6. Stop services
```powershell
docker compose down
```
To remove local database data too:
```powershell
docker compose down -v
```
This permanently deletes the local PostgreSQL volume.

## Security
- Never commit `.env` files, API keys, OAuth tokens, or provider credentials.
- The starter uses placeholder credentials only.
- Phase 1 is read-only. Do not add broker order placement or trading permissions.
