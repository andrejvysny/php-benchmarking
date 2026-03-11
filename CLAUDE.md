# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

PHP runtime benchmarking framework comparing 5 runtimes across CPU, memory, I/O, JSON, and database workloads. Pure PHP (no framework), PHP 8.3+, Docker-based.

**Runners:** FrankenPHP (8081), PHP-FPM+Nginx (8082), RoadRunner (8083), OpenSwoole (8084), ReactPHP (8085)

## Commands

```bash
make build          # Build all Docker images (no cache)
make up             # Start services + health check
make down           # Stop services
make restart        # down + up
make health         # Curl health endpoints on all runners
make test           # Quick curl test /json on all runners
make bench          # Full benchmark suite (wrk against all runners)
make compare        # Compare latest results
make install        # composer install via Docker
make db-seed        # Seed MySQL (100K users, 500K posts, 1M comments)
make db-seed-fresh  # Truncate + reseed from scratch
make db-stats       # Show table row counts
make db-health      # Check /database/health endpoint
make shell-frankenphp|shell-phpfpm|shell-roadrunner|shell-openswoole|shell-reactphp  # Container shells
make clean          # Remove containers, images, results
```

No automated test suite exists. Validation is via `make health` and `make test`.

## Architecture

**Request flow:** HTTP -> Runner entry point (`public/index.{runner}.php`) -> `Kernel::handle()` -> `Router::dispatch()` -> Controller method -> `Response::json()`

- `src/App/Kernel.php` — Central dispatcher, loads routes from `config/routes.php`
- `src/App/Http/Router.php` — Closure-based routing (GET/POST, no params/middleware)
- `src/App/Http/Request.php` — HTTP abstraction (`fromGlobals()` for FPM/FrankenPHP)
- `src/App/Http/Response.php` — Static factories: `json()`, `text()`, `html()`
- `src/App/Controller/BenchmarkController.php` — CPU/memory/IO/mixed/JSON endpoints
- `src/App/Controller/DatabaseController.php` — 16 database query endpoints
- `src/App/Database/ConnectionPool.php` — PDO pool (5-20 connections, metrics)
- `public/index.php` — FrankenPHP entry (via Caddy php_server)
- `public/index_common.php` — Shared FPM/FrankenPHP bootstrap
- `public/index.roadrunner.php` — Long-running PSR-7 worker loop
- `public/index.openswoole.php` — OpenSwoole coroutine HTTP server
- `public/index.reactphp.php` — ReactPHP event-loop HTTP server

**Runner types:**

- Traditional (per-request bootstrap): FrankenPHP, PHP-FPM+Nginx
- Long-running (reuse Kernel): RoadRunner, OpenSwoole, ReactPHP

**Benchmarks:** `benchmarks/scripts/run_benchmarks.sh` orchestrates wrk load tests across all healthy runners. Database benchmarks auto-skip if MySQL unhealthy.

**Docker:** 6 services in `docker-compose.yml` — 5 runners + MySQL 8.0. Each runner has its own Dockerfile in `docker/`.

## Code Style

- `declare(strict_types=1);` on every file
- Type hints on all params, returns, and properties
- PSR-4: `App\` -> `src/App/`
- Constructor property promotion, PHP 8.3+ features
- JSON responses always include `endpoint` and `operation` fields
- Catch `\Throwable`, return structured error JSON
- Core PHP classes with leading backslash: `\Throwable`, `\JsonException`
- 4-space indent, opening brace same line, LF line endings
- Performance matters — minimize allocations in benchmark endpoints

## Adding Endpoints

1. Add method to relevant Controller
2. Register route in `config/routes.php`
3. Return `Response::json([...])` with endpoint/operation fields
4. Create YAML scenario in `benchmarks/scenarios/`

## Database

MySQL 8.0, db `benchmark_db`, user `benchmark_user:benchmark_pass`. Schema in `docker/mysql/init.sql` (users, posts, comments, categories, tags, followers, post_tags). Seeders in `benchmarks/scripts/seeding/`.
