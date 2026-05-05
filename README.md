# Time Entry App

Laravel 13 application running entirely inside Docker. PHP 8.4, MySQL 8.4, Nginx, and a Node container that serves Vite with hot module reloading.

All commands below run **inside the containers**. Nothing needs to be installed on the host beyond Docker.

## Prerequisites

- [Docker Desktop](https://www.docker.com/products/docker-desktop/) 4.x or newer (Docker Engine 24+ and Docker Compose v2)
- ~3 GB of free disk space for images and the MySQL volume
- Free local TCP ports: `8000` (web), `5173` (Vite HMR), `3306` (MySQL)

> If any of those ports are already in use, override them in `.env` (`APP_PORT`, `VITE_PORT`, `DB_FORWARD_PORT`).

## Project layout

```
time-entry-app/
├── docker/
│   ├── nginx/default.conf      # Nginx vhost (proxies PHP-FPM)
│   ├── node/Dockerfile         # Node 22 image for Vite
│   └── php/
│       ├── Dockerfile          # PHP 8.4-fpm + extensions
│       └── php.ini             # Custom PHP settings
├── docker-compose.yml          # app, web, mysql, node services
├── .env                        # Application + container settings
├── app/                        # Application code (MVC + service layer)
│   ├── Http/Controllers
│   ├── Http/Requests           # Form Requests (validation)
│   ├── Http/Resources          # API Resources (response shaping)
│   ├── Models                  # Eloquent models
│   └── Services                # Service layer (business logic)
├── routes/
│   ├── api.php
│   └── web.php
└── tests/                      # PHPUnit suite
```

## First-time setup

```bash
# 1. cd into the project
cd time-entry-app

# 2. Copy the env template if you don't have a local .env yet
cp .env.example .env       # PowerShell: Copy-Item .env.example .env

# 3. Build and start everything (one command)
docker compose up -d --build
```

The first build pulls the base images and compiles PHP extensions; expect 3–5 minutes. Subsequent boots take a few seconds.

Once the containers are healthy:

```bash
# Install PHP dependencies (runs inside the app container)
docker compose exec app composer install

# Generate an application key
docker compose exec app php artisan key:generate

# Run database migrations (and seed)
docker compose exec app php artisan migrate --seed
```

The `node` container automatically runs `npm install && npm run dev` on start, so the Vite dev server with HMR is already up at `http://localhost:5173`.

## Day-to-day commands

All examples assume you're at the project root.

| Action | Command |
|---|---|
| Start the stack | `docker compose up -d` |
| Stop the stack | `docker compose down` |
| Rebuild after Dockerfile change | `docker compose up -d --build` |
| Tail logs | `docker compose logs -f` |
| Shell into PHP container | `docker compose exec app sh` |
| Run an Artisan command | `docker compose exec app php artisan <cmd>` |
| Run Composer | `docker compose exec app composer <cmd>` |
| Run npm | `docker compose exec node npm <cmd>` |
| MySQL shell | `docker compose exec mysql mysql -utime_entry -psecret time_entry` |

## Migrations and seeders

```bash
# Apply pending migrations
docker compose exec app php artisan migrate

# Roll back the latest batch
docker compose exec app php artisan migrate:rollback

# Wipe the database and re-run all migrations
docker compose exec app php artisan migrate:fresh

# Run all seeders
docker compose exec app php artisan db:seed

# Re-create the schema and seed in one shot
docker compose exec app php artisan migrate:fresh --seed
```

## Running tests

The PHPUnit suite is configured (in `phpunit.xml`) to use SQLite in-memory, so tests are fast and isolated from the dev database.

```bash
# Full suite
docker compose exec app php artisan test

# Filter to a single test or group
docker compose exec app php artisan test --filter=ExampleTest

# Plain PHPUnit if you prefer
docker compose exec app vendor/bin/phpunit
```

## Accessing the application

| Service | URL / Connection |
|---|---|
| Web app (Nginx → PHP-FPM) | http://localhost:8000 |
| Health check | http://localhost:8000/up |
| Vite dev server (HMR) | http://localhost:5173 |
| MySQL (from host) | `127.0.0.1:3306`, user `time_entry`, password `secret`, database `time_entry` |

## Resetting the environment

```bash
# Stop containers and delete the MySQL volume (destroys data)
docker compose down -v

# Rebuild from scratch
docker compose up -d --build
```

## Tech stack

- Laravel 13 / PHP 8.4 (FPM, Alpine)
- MySQL 8.4
- Nginx 1.27 (Alpine)
- Node 22 (Alpine) running Vite for the frontend
- Eloquent ORM, Form Requests, API Resources
- PHPUnit 12 for automated tests
