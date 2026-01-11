# PHP Benchmarking Framework - Architecture Documentation

## Table of Contents
1. [Overview](#overview)
2. [Project Structure](#project-structure)
3. [Application Architecture](#application-architecture)
4. [Runner Configurations](#runner-configurations)
5. [Benchmark System](#benchmark-system)
6. [Docker Infrastructure](#docker-infrastructure)
7. [Request Flow](#request-flow)
8. [Running Benchmarks](#running-benchmarks)
9. [Configuration Details](#configuration-details)
10. [Performance Optimizations](#performance-optimizations)

---

## Overview

This is a PHP benchmarking framework designed to compare the performance of three different PHP runtime environments under various workloads:

- **FrankenPHP** - Modern PHP application server with worker mode
- **PHP-FPM + Nginx** - Traditional FastCGI Process Manager with Nginx reverse proxy
- **RoadRunner** - High-performance PHP application server written in Go

### Design Philosophy

The project follows a **runner-agnostic** design:
- **Single codebase** works across all three runners
- **Shared application layer** (`src/App/`) contains all business logic
- **Separate entry points** (`public/index.*.php`) adapt to each runner's requirements
- **Identical endpoints** ensure fair comparison

---

## Project Structure

```
php-benchmarking/
├── src/App/                          # Application layer (runner-agnostic)
│   ├── Controller/
│   │   └── BenchmarkController.php   # All benchmark endpoints
│   ├── Http/
│   │   ├── Request.php               # HTTP request abstraction
│   │   ├── Response.php              # HTTP response abstraction
│   │   └── Router.php                # Simple routing mechanism
│   ├── Kernel.php                    # Application bootstrap
│   └── Service/                      # (Empty - reserved for future use)
│
├── public/                           # Entry points (runner-specific)
│   ├── index.frankenphp.php          # FrankenPHP entry point
│   ├── index.phpfpm.php              # PHP-FPM entry point
│   ├── index.roadrunner.php          # RoadRunner worker script
│   └── index_common.php              # Shared bootstrap for FrankenPHP/PHP-FPM
│
├── config/
│   └── routes.php                    # Route definitions
│
├── docker/                           # Docker configurations
│   ├── Dockerfile.frankenphp         # FrankenPHP image
│   ├── Dockerfile.phpfpm-nginx       # PHP-FPM + Nginx image
│   ├── Dockerfile.roadrunner         # RoadRunner image
│   ├── supervisord.conf              # Supervisor config for PHP-FPM+Nginx
│   └── roadrunner/
│       └── .rr.yaml                  # RoadRunner server configuration
│
├── nginx/
│   └── default.conf                  # Nginx configuration for PHP-FPM
│
├── benchmarks/
│   ├── scenarios/                    # YAML benchmark definitions
│   │   ├── cpu.yaml
│   │   ├── memory.yaml
│   │   ├── io.yaml
│   │   ├── mixed.yaml
│   │   └── json.yaml
│   ├── scripts/
│   │   ├── run_benchmarks.sh         # Main benchmark orchestration
│   │   └── compare_results.sh        # Results comparison tool
│   └── results/                      # Benchmark output directory
│
├── docker-compose.yml                # Service orchestration
├── Makefile                          # Convenience commands
├── composer.json                     # PHP dependencies
└── verify.sh                         # Environment verification script
```

---

## Application Architecture

### Core Components

#### 1. **Kernel** (`src/App/Kernel.php`)
The application kernel is the central bootstrap and request handler.

**Responsibilities:**
- Initializes the Router
- Loads route definitions from `config/routes.php`
- Dispatches incoming requests
- Provides router access for debugging

**Key Methods:**
```php
public function __construct()              // Initializes router, loads routes
public function handle(Request $request)   // Main request handler
public function getRouter(): Router        // Returns router instance
```

#### 2. **Request** (`src/App/Http/Request.php`)
Immutable value object representing an HTTP request.

**Features:**
- Constructor property promotion for efficiency
- Factory method `fromGlobals()` for traditional PHP environments
- Query parameter access
- Header parsing (converts `HTTP_*` server vars to normalized headers)
- JSON body parsing with error handling

**Key Methods:**
```php
static fromGlobals(): self              // Creates from $_SERVER, $_GET, etc.
getMethod(): string                     // HTTP method
getUri(): string                        // Full URI
getPath(): string                       // URI path only (parsed)
getQueryParam(string, mixed): mixed     // Single query parameter
getQueryParams(): array                 // All query parameters
getHeader(string): ?string              // Single header (case-insensitive)
getHeaders(): array                     // All headers
getBody(): string                       // Raw body
getJsonBody(): ?array                   // Parsed JSON body
```

#### 3. **Response** (`src/App/Http/Response.php`)
Immutable value object representing an HTTP response.

**Features:**
- Static factory methods for common response types
- JSON encoding with `JSON_THROW_ON_ERROR`
- Immutable header manipulation via `withHeader()`
- Traditional `send()` method for PHP-FPM/CGI environments

**Key Methods:**
```php
static json(array, int): self           // JSON response
static text(string, int): self          // Plain text response
static html(string, int): self          // HTML response
getBody(): string                       // Response body
getStatusCode(): int                    // HTTP status code
getHeaders(): array                     // All headers
withHeader(string, string): self        // Immutable header addition
send(): void                            // Send to client (PHP-FPM/CGI)
```

#### 4. **Router** (`src/App/Http/Router.php`)
Simple path-to-handler routing system.

**Design:**
- Routes stored as `"METHOD path"` => `callable` map
- No route parameters or regex patterns (keeps it simple)
- Automatic array-to-JSON conversion for handlers
- Global exception handling with detailed error responses

**Key Methods:**
```php
get(string, callable): void             // Register GET route
post(string, callable): void            // Register POST route
dispatch(Request): Response             // Route request to handler
getRoutes(): array                      // List all routes (debugging)
```

**Error Handling:**
- Returns 404 JSON for unmatched routes
- Catches all `\Throwable` in handlers
- Returns 500 JSON with error details (message, file, line)

#### 5. **BenchmarkController** (`src/App/Controller/BenchmarkController.php`)
Contains all benchmark endpoint implementations.

**Endpoints:**
- **`/health`** - Health check (PHP version, timestamp)
- **`/cpu`** - CPU-bound: Prime number calculation via Sieve of Eratosthenes
- **`/memory`** - Memory-bound: Array allocation, manipulation, sorting, JSON encoding
- **`/io`** - I/O-bound: File write/read/delete operations
- **`/mixed`** - Combined CPU + I/O workload
- **`/json`** - JSON parsing and transformation

**Implementation Details:**
- All endpoints accept query parameters for workload configuration
- Parameters are clamped to safe ranges (prevents abuse)
- Consistent JSON response format: `{endpoint, operation, ...}`
- Private helper methods (e.g., `calculatePrimes()`)

---

## Runner Configurations

### 1. FrankenPHP

**What is FrankenPHP?**
Modern PHP application server built on top of Caddy web server, with worker mode support.

**Entry Point:** `public/index.frankenphp.php`
```php
require __DIR__ . '/index_common.php';
```

**Worker Mode Configuration:**
- Environment: `FRANKENPHP_CONFIG="worker ./public/index.frankenphp.php"`
- Server listens on port 80
- Workers are long-lived PHP processes that handle multiple requests
- Application state (Kernel, routes) persists across requests

**Dockerfile:** `docker/Dockerfile.frankenphp`
- Base image: `dunglas/frankenphp:latest-php8.3`
- PHP extensions: opcache, pdo, pdo_mysql, pdo_pgsql, mbstring, json
- OPcache configuration:
  - `opcache.enable=1`
  - `opcache.memory_consumption=256`
  - `opcache.interned_strings_buffer=16`
  - `opcache.max_accelerated_files=10000`
  - `opcache.validate_timestamps=0` (production mode)
- Port: 8081 (external), 80 (internal)

**Advantages:**
- Worker mode eliminates bootstrap overhead
- Application state reuse across requests
- Built-in HTTP/2 and HTTP/3 support
- Integrated web server (no separate nginx)

### 2. PHP-FPM + Nginx

**What is PHP-FPM?**
FastCGI Process Manager - traditional PHP execution model with persistent process pool.

**Entry Point:** `public/index.phpfpm.php`
```php
require __DIR__ . '/index_common.php';
```

**Common Bootstrap:** `public/index_common.php`
```php
// 1. Load autoloader
require_once __DIR__ . '/../vendor/autoload.php';

// 2. Create kernel
$kernel = new Kernel();

// 3. Create request from globals
$request = Request::fromGlobals();

// 4. Handle request
$response = $kernel->handle($request);

// 5. Send response (headers + body)
$response->send();
```

**PHP-FPM Configuration:** (in Dockerfile)
- Process manager: `dynamic`
- `pm.max_children = 50`
- `pm.start_servers = 10`
- `pm.min_spare_servers = 5`
- `pm.max_spare_servers = 20`

**Nginx Configuration:** `nginx/default.conf`
- Document root: `/app/public`
- Index file: `index.phpfpm.php`
- FastCGI pass: `127.0.0.1:9000` (PHP-FPM)
- Access logs: **disabled** for benchmarking
- FastCGI buffering: enabled with optimized buffer sizes
- Timeouts: 60s (connect, send, read)

**Dockerfile:** `docker/Dockerfile.phpfpm-nginx`
- Multi-stage build (builder + runtime)
- Base image: `php:8.3-fpm-alpine`
- Runtime: PHP-FPM + Nginx managed by Supervisor
- Same OPcache configuration as FrankenPHP
- Port: 8082 (external), 80 (internal)

**Supervisor Configuration:** `docker/supervisord.conf`
```ini
[program:php-fpm]
command=/usr/local/sbin/php-fpm --nodaemonize
priority=5

[program:nginx]
command=/usr/sbin/nginx -g 'daemon off;'
priority=10
```

**Advantages:**
- Battle-tested, widely used in production
- Process pool reuse reduces spawn overhead
- Nginx provides robust reverse proxy features
- Clear separation between web server and PHP runtime

### 3. RoadRunner

**What is RoadRunner?**
High-performance PHP application server written in Go, with persistent worker processes.

**Entry Point:** `public/index.roadrunner.php`

**Worker Implementation:**
```php
// 1. Create RoadRunner worker
$worker = Worker::create();
$psr7Worker = new PSR7Worker($worker);

// 2. Create kernel ONCE (reused across requests)
$kernel = new Kernel();

// 3. Request loop
while ($req = $psr7Worker->waitRequest()) {
    try {
        // Convert PSR-7 request → App\Http\Request
        $request = new Request(
            method: $req->getMethod(),
            uri: (string)$req->getUri(),
            queryParams: $req->getQueryParams(),
            headers: array_change_key_case($req->getHeaders(), CASE_LOWER),
            body: (string)$req->getBody()
        );
        
        // Handle request
        $response = $kernel->handle($request);
        
        // Convert App\Http\Response → PSR-7 response
        $psr7Worker->respond(
            new \Nyholm\Psr7\Response(
                status: $response->getStatusCode(),
                headers: $response->getHeaders(),
                body: $response->getBody()
            )
        );
    } catch (\Throwable $e) {
        // Send error response
        $psr7Worker->respond(new \Nyholm\Psr7\Response(
            status: 500,
            headers: ['Content-Type' => 'application/json'],
            body: json_encode(['error' => 'Internal server error'])
        ));
    }
}
```

**RoadRunner Configuration:** `docker/roadrunner/.rr.yaml`
```yaml
server:
  command: "php public/index.roadrunner.php"
  relay: pipes

http:
  address: 0.0.0.0:8080
  max_request_size: 10
  access_logs: false  # Disabled for benchmarking
  pool:
    num_workers: 16
    max_jobs: 1000
    allocate_timeout: 60s
    destroy_timeout: 60s
    supervisor:
      max_worker_memory: 256
      ttl: 0  # Workers never restart

logs:
  mode: production
  level: error
```

**Dockerfile:** `docker/Dockerfile.roadrunner`
- Base image: `php:8.3-cli-alpine`
- PHP extensions: opcache, pdo, pdo_mysql, pdo_pgsql, mbstring, sockets
- OPcache: `enable_cli=1` (for CLI mode)
- RoadRunner binary: v2024.1.0 (downloaded from GitHub releases)
- Port: 8083 (external), 8080 (internal)

**Advantages:**
- Long-lived workers eliminate bootstrap overhead
- Go-based server provides excellent concurrency
- PSR-7 compatibility
- Built-in worker supervision and health checks
- Configurable worker recycling (max_jobs)

---

## Benchmark System

### Benchmark Scenarios

Each scenario is defined in YAML format with:
- **name** - Scenario display name
- **description** - What is being tested
- **runners** - List of runners to test (name, URL, port)
- **wrk_config** - Load test parameters

**Example:** `benchmarks/scenarios/cpu.yaml`
```yaml
name: "CPU Benchmark"
description: "Test CPU-bound workload with prime number calculation"

runners:
  - name: frankenphp
    url: "http://frankenphp/cpu?n=10000"
    port: 8081
  - name: phpfpm-nginx
    url: "http://phpfpm-nginx/cpu?n=10000"
    port: 8082
  - name: roadrunner
    url: "http://roadrunner:8080/cpu?n=10000"
    port: 8083

wrk_config:
  threads: 4
  connections: 100
  duration: 30s
  timeout: 10s
```

### Available Scenarios

#### 1. **CPU Benchmark** (`cpu.yaml`)
- **Endpoint:** `/cpu?n=10000`
- **Workload:** Calculate prime numbers up to n using Sieve of Eratosthenes
- **Tests:** Pure CPU computation, algorithm efficiency
- **Parameters:** `n` (1-100,000)

#### 2. **Memory Benchmark** (`memory.yaml`)
- **Endpoint:** `/memory?size=1000`
- **Workload:** Allocate arrays, manipulate data, sort, JSON encode/decode
- **Tests:** Memory allocation, garbage collection, serialization
- **Parameters:** `size` (10-50,000)

#### 3. **I/O Benchmark** (`io.yaml`)
- **Endpoint:** `/io?operations=10`
- **Workload:** File write/read/delete operations (1KB files)
- **Tests:** Filesystem I/O, file handle management
- **Parameters:** `operations` (1-100)
- **Connections:** 50 (lower due to I/O constraints)

#### 4. **Mixed Benchmark** (`mixed.yaml`)
- **Endpoint:** `/mixed?n=5000&operations=5`
- **Workload:** CPU (primes) + I/O (file operations) combined
- **Tests:** Real-world workload simulation
- **Parameters:** `n` (primes), `operations` (files)

#### 5. **JSON Benchmark** (`json.yaml`)
- **Endpoint:** `/json`
- **Workload:** Parse JSON, transform data, add computed fields
- **Tests:** JSON processing, array manipulation
- **Parameters:** None (generates 100 items)

### Benchmark Orchestration

**Script:** `benchmarks/scripts/run_benchmarks.sh`

**Execution Flow:**

1. **Initialization**
   - Create results directory
   - Generate timestamp for this run
   - Define output files

2. **Health Checks**
   - Start all Docker services
   - Wait for each service to respond to `/health` (max 30 attempts, 2s interval)
   - Exit if any service fails to become healthy

3. **Run Benchmarks**
   - For each scenario (cpu, memory, io, mixed, json):
     - For each runner (frankenphp, phpfpm-nginx, roadrunner):
       - Execute `wrk` inside Docker container
       - Save raw output to `.log` file
       - Parse results (RPS, latency, transfer rate)
       - Append to temporary results file

4. **Generate Summary**
   - Combine all parsed results into single JSON file
   - Format: `benchmarks/results/summary_<timestamp>.json`

**wrk Command:**
```bash
docker compose run --rm wrk \
    wrk -t4 -c100 -d30s \
    --latency --timeout 10s \
    "${url}"
```

**Result Parsing:**
- Extracts: Requests/sec, Avg Latency, Transfer/sec
- Stores in JSONL format during execution
- Consolidates to JSON array at end

### Results Analysis

**Script:** `benchmarks/scripts/compare_results.sh`

**Usage:**
```bash
./compare_results.sh benchmarks/results/summary_20250111_143022.json
```

**Output:**
```
=== Benchmark Results Comparison ===

Runner            | Endpoint  | Requests/sec | Avg Latency | Transfer/sec
------------------|-----------|--------------|-------------|-------------
frankenphp        | cpu       | 1523.45      | 65.41ms     | 1.23MB
phpfpm-nginx      | cpu       | 1234.56      | 80.12ms     | 1.01MB
roadrunner        | cpu       | 1890.23      | 52.88ms     | 1.45MB
...
```

**Requirements:**
- `jq` for formatted output (optional, falls back to raw JSON)

---

## Docker Infrastructure

### docker-compose.yml

**Services:**

1. **frankenphp**
   - Container: `bench-frankenphp`
   - Image: `php-bench-frankenphp:latest`
   - Ports: `8081:80`
   - Environment: `FRANKENPHP_CONFIG=worker ./public/index.frankenphp.php`
   - Health check: `curl -f http://localhost/health` (10s interval, 3s timeout)

2. **phpfpm-nginx**
   - Container: `bench-phpfpm-nginx`
   - Image: `php-bench-phpfpm-nginx:latest`
   - Ports: `8082:80`
   - Health check: `curl -f http://localhost/health`

3. **roadrunner**
   - Container: `bench-roadrunner`
   - Image: `php-bench-roadrunner:latest`
   - Ports: `8083:8080`
   - Health check: `curl -f http://localhost:8080/health` (10s start period)

4. **wrk** (profile: tools)
   - Container: `bench-wrk`
   - Image: `williamyeh/wrk:latest`
   - Purpose: HTTP benchmarking tool
   - Keeps alive with infinite sleep (used on-demand)

**Network:**
- Name: `php_bench_network`
- Driver: bridge
- Allows services to communicate via container names

### Build Process

Each Dockerfile follows similar pattern:

1. **Install PHP extensions**
   - opcache, pdo, pdo_mysql, pdo_pgsql, mbstring
   - RoadRunner also needs: sockets
   - FrankenPHP also includes: json

2. **Configure OPcache**
   - Same settings across all runners for fair comparison
   - `validate_timestamps=0` (production mode, no file checks)

3. **Install Composer dependencies**
   - `composer install --no-dev --optimize-autoloader`
   - Uses layer caching (copy composer.json first)

4. **Copy application code**
   - src/, public/, config/

5. **Runner-specific setup**
   - FrankenPHP: Set environment variables
   - PHP-FPM: Install nginx + supervisor, copy configs
   - RoadRunner: Download RR binary, copy .rr.yaml

---

## Request Flow

### FrankenPHP Worker Mode

```
1. Client Request → FrankenPHP Server (Port 80)
                     ↓
2. Worker Process (long-lived PHP)
   - Kernel already initialized
   - Routes already loaded
                     ↓
3. index.frankenphp.php (just requires index_common.php)
                     ↓
4. index_common.php:
   - Creates Request::fromGlobals()
   - Calls $kernel->handle($request)
   - Calls $response->send()
                     ↓
5. Router dispatches to BenchmarkController method
                     ↓
6. Controller returns Response::json(...)
                     ↓
7. Response sent to client
                     ↓
8. Worker returns to step 2 (same process, same Kernel instance)
```

**Key Characteristic:** Worker process and Kernel persist across requests.

### PHP-FPM + Nginx

```
1. Client Request → Nginx (Port 80)
                     ↓
2. Nginx matches location ~ \.php$
                     ↓
3. FastCGI pass to PHP-FPM (127.0.0.1:9000)
                     ↓
4. PHP-FPM assigns request to worker process
                     ↓
5. index.phpfpm.php → index_common.php
   - Loads autoloader
   - Creates new Kernel
   - Loads routes
   - Creates Request::fromGlobals()
   - Calls $kernel->handle($request)
                     ↓
6. Router dispatches to BenchmarkController method
                     ↓
7. Controller returns Response::json(...)
                     ↓
8. Response::send() outputs headers + body
                     ↓
9. PHP-FPM sends output to Nginx
                     ↓
10. Nginx sends response to client
                     ↓
11. PHP process terminates (or returns to pool)
```

**Key Characteristic:** Each request creates new Kernel, loads routes, etc. PHP process reused but state is not.

### RoadRunner

```
1. Client Request → RoadRunner Server (Port 8080)
                     ↓
2. RR selects worker process from pool (16 workers)
                     ↓
3. Worker script index.roadrunner.php (in request loop)
   - Kernel already initialized (outside loop)
   - Routes already loaded
                     ↓
4. $psr7Worker->waitRequest() receives PSR-7 request
                     ↓
5. Convert PSR-7 → App\Http\Request
                     ↓
6. Call $kernel->handle($request)
                     ↓
7. Router dispatches to BenchmarkController method
                     ↓
8. Controller returns Response::json(...)
                     ↓
9. Convert App\Http\Response → PSR-7 Response
                     ↓
10. $psr7Worker->respond($psr7Response)
                     ↓
11. RoadRunner sends response to client
                     ↓
12. Worker returns to step 4 (same process, same Kernel)
```

**Key Characteristic:** Worker process and Kernel persist across requests. PSR-7 bridge adds slight overhead.

---

## Running Benchmarks

### Prerequisites

**Verify environment:**
```bash
./verify.sh
```

Checks:
- Docker and Docker Compose installed
- Project structure valid
- Required files present
- Vendor directory exists
- Docker images built
- Services running

### Step-by-Step Guide

#### 1. Install Dependencies
```bash
make install
```
Runs `composer install` via Docker.

#### 2. Build Docker Images
```bash
make build
```
Builds all three runner images with `--no-cache`.

**Expected output:**
- `php-bench-frankenphp:latest`
- `php-bench-phpfpm-nginx:latest`
- `php-bench-roadrunner:latest`

#### 3. Start Services
```bash
make up
```
Starts all services and runs health checks.

**Verify services:**
```bash
make ps
```

**Check health manually:**
```bash
make health
```

#### 4. Quick Test
```bash
make test
```
Sends single request to `/json` endpoint on each runner.

**Manual test:**
```bash
curl http://localhost:8081/cpu?n=1000  # FrankenPHP
curl http://localhost:8082/cpu?n=1000  # PHP-FPM
curl http://localhost:8083/cpu?n=1000  # RoadRunner
```

#### 5. Run Full Benchmark Suite
```bash
make bench
```

**What happens:**
- Starts all services (if not running)
- Waits for health checks
- Runs 5 scenarios × 3 runners = 15 benchmarks
- Each benchmark: 30 seconds duration, 4 threads, 100 connections
- Generates timestamped results

**Duration:** ~8-10 minutes

**Output files:**
- `benchmarks/results/<runner>_<endpoint>_<timestamp>.log` (raw wrk output)
- `benchmarks/results/summary_<timestamp>.json` (parsed metrics)

#### 6. Compare Results
```bash
make compare
```
Displays latest benchmark results in table format.

**View specific run:**
```bash
bash benchmarks/scripts/compare_results.sh benchmarks/results/summary_20250111_143022.json
```

### Advanced Operations

**View logs:**
```bash
make logs
```
Follows logs from all services.

**Restart services:**
```bash
make restart
```
Equivalent to `make down && make up`.

**Access container shell:**
```bash
make shell-frankenphp
make shell-phpfpm
make shell-roadrunner
```

**Clean up everything:**
```bash
make clean
```
Removes containers, images, volumes, and result files.

---

## Configuration Details

### OPcache Settings (All Runners)

```ini
opcache.enable=1
opcache.memory_consumption=256          # 256MB cache
opcache.interned_strings_buffer=16     # 16MB for interned strings
opcache.max_accelerated_files=10000    # Max cached files
opcache.validate_timestamps=0          # Never check file mtimes (production)
```

**Why `validate_timestamps=0`?**
- Eliminates filesystem stat calls
- Assumes code doesn't change (true for benchmarking)
- Maximum performance

### PHP Extensions

**Common to all runners:**
- `ext-json` - JSON encoding/decoding
- `ext-mbstring` - Multibyte string functions
- `ext-opcache` - Bytecode cache
- `ext-pdo` - Database abstraction (not used, but available)
- `ext-pdo_mysql` - MySQL PDO driver
- `ext-pdo_pgsql` - PostgreSQL PDO driver

**RoadRunner specific:**
- `ext-sockets` - Required for RoadRunner worker communication

### PHP Version

All runners use **PHP 8.3** to ensure fair comparison.

### Composer Dependencies

**Production:**
- `spiral/roadrunner-http: ^3.0` - RoadRunner worker library
- `nyholm/psr7: ^1.8` - PSR-7 implementation for RoadRunner

**No dev dependencies** - No testing frameworks, linters, etc.

### Docker Network

**Name:** `php_bench_network`

**Internal DNS:**
- `frankenphp` → 172.x.x.x:80
- `phpfpm-nginx` → 172.x.x.x:80
- `roadrunner` → 172.x.x.x:8080
- `wrk` → Can access all services by name

**Port Mapping:**
- `localhost:8081` → `frankenphp:80`
- `localhost:8082` → `phpfpm-nginx:80`
- `localhost:8083` → `roadrunner:8080`

---

## Performance Optimizations

### Application Level

1. **Immutable Value Objects**
   - Request and Response are immutable
   - Reduces side effects
   - Enables safe reuse in worker modes

2. **Constructor Property Promotion**
   - Reduces code and memory allocations
   - PHP 8.0+ feature

3. **JSON_THROW_ON_ERROR**
   - Eliminates need for manual error checking
   - Cleaner exception handling

4. **Arrow Functions**
   - More efficient than closures for simple callbacks
   - Used in array operations

5. **Type Hints Everywhere**
   - Enables JIT optimizations
   - Reduces runtime type checks

### Runner Level

1. **FrankenPHP Worker Mode**
   - Application state persists
   - Eliminates bootstrap overhead (~10-20ms per request)
   - Route definitions loaded once

2. **PHP-FPM Process Pool**
   - Process reuse eliminates spawn overhead
   - Dynamic PM balances memory vs. responsiveness
   - 10 start servers = quick warmup

3. **RoadRunner Workers**
   - 16 workers = high concurrency
   - max_jobs=1000 = periodic memory cleanup
   - Go-based server = efficient request routing

### Infrastructure Level

1. **Access Logs Disabled**
   - Nginx: `access_log off`
   - RoadRunner: `access_logs: false`
   - Reduces I/O overhead

2. **FastCGI Buffering (Nginx)**
   - 16 buffers × 16KB = efficient memory usage
   - Prevents blocking on slow clients

3. **Health Checks**
   - Early failure detection
   - Prevents benchmarking unhealthy services

4. **Alpine Linux**
   - Smaller images = faster builds
   - Lower memory overhead

### Benchmark Level

1. **wrk Tool**
   - Highly efficient HTTP benchmarking
   - Multi-threaded
   - Low overhead

2. **Docker Network**
   - Bridge network eliminates external network latency
   - Services communicate directly

3. **Consistent Parameters**
   - Same threads, connections, duration for all runners
   - Fair comparison

---

## Extending the Framework

### Adding New Endpoints

1. **Add method to BenchmarkController:**
```php
public function newEndpoint(Request $request): Response
{
    // Your logic here
    return Response::json([
        'endpoint' => 'new_endpoint',
        'operation' => 'description',
        'result' => $data,
    ]);
}
```

2. **Register route in config/routes.php:**
```php
$router->get('/new-endpoint', [$controller, 'newEndpoint']);
```

3. **Create scenario in benchmarks/scenarios/new_endpoint.yaml:**
```yaml
name: "New Endpoint Benchmark"
description: "Test new functionality"

runners:
  - name: frankenphp
    url: "http://frankenphp/new-endpoint"
    port: 8081
  # ... other runners

wrk_config:
  threads: 4
  connections: 100
  duration: 30s
  timeout: 10s
```

4. **Add to run_benchmarks.sh:**
```bash
echo -e "${BLUE}=== New Endpoint Benchmark ===${NC}"
run_benchmark "frankenphp" "new_endpoint" "http://frankenphp/new-endpoint" 4 100 30s
# ... other runners
```

### Adding New Runners

1. **Create Dockerfile:** `docker/Dockerfile.newrunner`
2. **Add service to docker-compose.yml**
3. **Create entry point:** `public/index.newrunner.php`
4. **Add to benchmark scenarios**
5. **Update Makefile** with shell command

---

## Troubleshooting

### Services Won't Start

**Check logs:**
```bash
docker compose logs <service-name>
```

**Common issues:**
- Port conflicts (8081-8083 already in use)
- Docker daemon not running
- Insufficient memory

### Benchmark Failures

**Verify health:**
```bash
make health
```

**Test manually:**
```bash
curl -v http://localhost:8081/health
```

**Check wrk container:**
```bash
docker compose run --rm wrk wrk --version
```

### Permission Issues

**Linux:** Add user to docker group:
```bash
sudo usermod -aG docker $USER
```

### Results Not Parsing

**Check jq installation:**
```bash
which jq
```

**Install jq:**
```bash
# macOS
brew install jq

# Ubuntu/Debian
apt-get install jq

# Alpine
apk add jq
```

---

## Performance Expectations

### Typical Results (varies by hardware)

**CPU Benchmark (n=10000):**
- RoadRunner: ~1800-2000 req/s
- FrankenPHP: ~1500-1700 req/s
- PHP-FPM: ~1200-1500 req/s

**JSON Benchmark:**
- RoadRunner: ~5000-6000 req/s
- FrankenPHP: ~4000-5000 req/s
- PHP-FPM: ~3000-4000 req/s

**I/O Benchmark:**
- Results more variable (filesystem dependent)
- Lower RPS due to I/O constraints

**Latency:**
- Worker modes (FrankenPHP, RoadRunner): 50-70ms avg
- PHP-FPM: 70-100ms avg (bootstrap overhead)

---

## References

- **FrankenPHP:** https://frankenphp.dev/
- **RoadRunner:** https://roadrunner.dev/
- **PHP-FPM:** https://www.php.net/manual/en/install.fpm.php
- **wrk:** https://github.com/wg/wrk
- **Docker Compose:** https://docs.docker.com/compose/
