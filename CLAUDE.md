# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

PHP runtime benchmarking framework comparing 6 runtimes across CPU, memory, I/O, JSON, database, streaming, concurrent, and API workloads. Pure PHP (no framework), PHP 8.3+, Docker-based, JIT-enabled.

**Runners:** FrankenPHP (8081), PHP-FPM+Nginx (8082), RoadRunner (8083), OpenSwoole (8084), ReactPHP (8085), FrankenPHP Worker (8086)

**Note:** FrankenPHP images are Debian-based (only available image); all others are Alpine. This is a known limitation — different libc/allocator may affect micro-benchmarks.

## Configuration

- `BENCH_WORKERS` env var controls worker count (default: 4 for benchmarks). Affects FPM pool, RoadRunner workers, OpenSwoole workers, FrankenPHP worker count.
- `APP_DEBUG` env var (0/1) controls error detail exposure in responses.
- Docker resource limits: 2 CPU / 512MB per runner (1G for MySQL).
- JIT: `opcache.jit=tracing` with 256MB buffer on NTS runtimes (FPM, RoadRunner, OpenSwoole, ReactPHP). JIT disabled on FrankenPHP (ZTS build causes deadlocks with JIT).
- OPcache: 512MB memory, 32MB interned strings.

## Commands

```bash
# Docker lifecycle
make build          # Build all Docker images (no cache)
make up             # Start services + health check
make down           # Stop services
make restart        # down + up
make health         # Curl health endpoints on all runners
make test           # Quick curl test /json on all runners

# Benchmarking
make bench          # Full benchmark suite (wrk against all runners)
make compare        # Compare latest results

# Analysis (Python)
make analyze-setup  # Create venv + install Python deps
make analyze        # Generate HTML benchmark report (via ./bench analyze)
make notebook       # Launch Jupyter notebook (via ./bench notebook)

# Database
make install        # composer install via Docker
make db-seed        # Seed MySQL (100K users, 500K posts, 1M comments)
make db-seed-fresh  # Truncate + reseed from scratch
make db-stats       # Show table row counts
make db-health      # Check /database/health endpoint

# Shells
make shell-frankenphp|shell-frankenphp-worker|shell-phpfpm|shell-roadrunner|shell-openswoole|shell-reactphp
make shell-mysql    # MySQL CLI

make clean          # Remove containers, images, results
```

**`./bench` CLI** — Python-based unified CLI wrapping Docker and wrk. Auto-uses `benchmarks/analysis/venv` if present. Key subcommands: `setup`, `up`, `down`, `health`, `run`, `analyze`, `notebook`.

No automated test suite exists. Validation is via `make health` and `make test`.

## Architecture

**Request flow:** HTTP -> Runner entry point (`public/index.{runner}.php`) -> `Kernel::handle()` -> `Router::dispatch()` -> Controller method -> `Response::json()`

- `src/App/Kernel.php` — Central dispatcher, loads routes from `config/routes.php`
- `src/App/Http/Router.php` — Closure-based routing (GET/POST, no params/middleware), debug-aware errors
- `src/App/Http/Request.php` — HTTP abstraction (`fromGlobals()` for FPM/FrankenPHP)
- `src/App/Http/Response.php` — Static factories: `json()`, `text()`, `html()`. Auto Content-Length.
- `src/App/Controller/BenchmarkController.php` — CPU/memory/IO/mixed/JSON/streaming/concurrent endpoints
- `src/App/Controller/DatabaseController.php` — 17 database query endpoints + parallel queries
- `src/App/Controller/ApiController.php` — Real-world API simulation (pagination, feed, search)
- `src/App/Database/ConnectionPool.php` — PDO pool (5-20 connections, metrics, executeWithTiming)
- `src/App/Database/ConnectionFactory.php` — PDO factory with hardcoded MySQL credentials (docker-only)

**Entry points:**

- `public/index.php` — FrankenPHP standard entry (Caddy `php_server` directive)
- `public/index.frankenphp.php` — Alias used by FrankenPHP standard Dockerfile
- `public/index_common.php` — Shared bootstrap for FPM/FrankenPHP (creates Kernel, dispatches `Request::fromGlobals()`)
- `public/index.phpfpm.php` — PHP-FPM+Nginx entry (requires `index_common.php`)
- `public/index.frankenphp-worker.php` — FrankenPHP worker mode (long-running `frankenphp_handle_request()` loop)
- `public/index.roadrunner.php` — RoadRunner PSR-7 worker loop
- `public/index.openswoole.php` — OpenSwoole coroutine HTTP server
- `public/index.reactphp.php` — ReactPHP event-loop HTTP server

**Runner types:**

- Traditional (per-request bootstrap): FrankenPHP standard, PHP-FPM+Nginx
- Long-running (reuse Kernel across requests): FrankenPHP worker, RoadRunner, OpenSwoole, ReactPHP

**Benchmarks:** `benchmarks/scripts/run_benchmarks.sh` orchestrates wrk load tests with warmup/cooldown across all healthy runners. Database benchmarks auto-skip if MySQL unhealthy. Python analysis suite in `benchmarks/analysis/` (runner.py defines scenarios, metrics.py parses wrk output, docker.py wraps compose).

**Docker:** 8 services in `docker-compose.yml` — 6 runners + MySQL 8.0 + wrk (tools profile, used only during benchmarks). Each runner has its own Dockerfile in `docker/`. Network: `php_bench_network` (bridge). wrk runs inside this network using internal hostnames (e.g., `http://roadrunner:8080`).

## Code Style

- `declare(strict_types=1);` on every file
- Type hints on all params, returns, and properties
- PSR-4: `App\` -> `src/App/`
- Constructor property promotion, PHP 8.3+ features
- JSON responses always include `endpoint` and `operation` fields
- Catch `\Throwable`, return structured error JSON (details hidden when APP_DEBUG=0)
- Core PHP classes with leading backslash: `\Throwable`, `\JsonException`
- 4-space indent, opening brace same line, LF line endings
- Performance matters — minimize allocations in benchmark endpoints

## Adding Endpoints

1. Add method to relevant Controller
2. Register route in `config/routes.php`
3. Return `Response::json([...])` with endpoint/operation fields
4. Create YAML scenario in `benchmarks/scenarios/`

## Database

MySQL 8.0, db `benchmark_db`, user `benchmark_user:benchmark_pass`. Schema in `docker/mysql/init.sql` (users, posts, comments, categories, tags, followers, post_tags). Seeders in `benchmarks/scripts/seeding/` (BaseSeeder + UsersSeeder/PostsSeeder/CommentsSeeder/FollowersSeeder). Run via `make db-seed`.
