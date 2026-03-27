# Agent Guidelines for PHP Benchmarking Project

## Project Overview

PHP benchmarking framework comparing 6 runtimes (FrankenPHP, PHP-FPM+Nginx, RoadRunner, OpenSwoole, ReactPHP, FrankenPHP Worker) across CPU, memory, I/O, JSON, database, streaming, concurrent, and API workloads. Core app is runner-agnostic, with separate entry points per runner.

## Build/Test Commands

### Docker Operations

```bash
make build              # Build all Docker images (no cache)
make up                 # Start services + health check
make down               # Stop all services
make restart            # down + up
make ps                 # Show running containers
make logs               # Follow all logs
```

### Running Tests

**Note:** No automated test suite exists. Use verification and manual testing:

```bash
./verify.sh             # Verify environment setup (Docker, files, services)
make test               # Quick curl test of /json endpoint on all runners
make health             # Health check all runners via curl
```

### Benchmarking

```bash
make bench              # Run full benchmark suite (all scenarios, all runners)
make compare            # Compare latest benchmark results
```

### Development

```bash
make install            # composer install via Docker
make shell-frankenphp   # Access FrankenPHP container
make shell-frankenphp-worker  # Access FrankenPHP Worker container
make shell-phpfpm       # Access PHP-FPM container
make shell-roadrunner   # Access RoadRunner container
make shell-openswoole   # Access OpenSwoole container
make shell-reactphp     # Access ReactPHP container
make shell-mysql        # MySQL CLI
```

### Database

```bash
make db-seed            # Seed MySQL (100K users, 500K posts, 1M comments)
make db-seed-fresh      # Truncate + reseed
make db-stats           # Show table row counts
make db-health          # Check /database/health
```

### Analysis (Python)

```bash
make analyze-setup      # Create venv + install deps
make analyze            # Generate HTML report
make notebook           # Launch Jupyter notebook
./bench compare         # Compare latest results (table format)
```

### Cleanup

```bash
make clean              # Remove containers, images, and results
```

## Code Style Guidelines

### Strict Types

- **Always** use `declare(strict_types=1);` after opening `<?php` tag
- All files must declare strict types

### Type Hints

- **Required** on all parameters, return types, and properties
- Use constructor property promotion with types:

```php
public function __construct(
    private string $method,
    private array $headers = [],
) {}
```

- Use native types: `string`, `int`, `bool`, `array`, `float`, `void`
- For arrays with known structure, use docblock type hints:

```php
/** @var array<string, callable> */
private array $routes = [];
```

### Naming Conventions

- **Classes:** PascalCase (`BenchmarkController`, `Router`)
- **Methods:** camelCase (`getQueryParam`, `calculatePrimes`)
- **Properties:** camelCase (`$queryParams`, `$statusCode`)
- **Constants:** SCREAMING_SNAKE_CASE (`STATUS_TEXTS`)
- **Namespaces:** PSR-4 compliant - `App\` maps to `src/App/`

### File Organization

- One class per file
- Filename matches class name (`Router.php` for `Router` class)
- Entry points: `index.{runner}.php` (e.g., `index.frankenphp.php`)

### Imports

- Use explicit `use` statements, no wildcards
- Group by namespace (external, then internal)
- Reference core PHP classes with leading backslash: `\Throwable`, `\JsonException`

```php
use App\Http\Request;
use App\Http\Response;
use App\Kernel;
```

### Method Organization

1. Constructor with property promotion
2. Public static factory methods (`fromGlobals()`, `json()`)
3. Public instance methods
4. Private/protected methods

### Error Handling

- Always use try-catch for operations that may throw
- Catch `\Throwable` for broad error handling
- Return structured JSON responses with error details:

```php
try {
    $response = $handler($request);
    return $response;
} catch (\Throwable $e) {
    return Response::json([
        'error' => 'Internal server error',
        'message' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
    ], 500);
}
```

### Response Format

- Always return JSON via `Response::json()`
- Include `endpoint` and `operation` fields:

```php
return Response::json([
    'endpoint' => 'cpu',
    'operation' => 'prime_calculation',
    'result' => $data,
]);
```

### Modern PHP Features

- **Use PHP 8.3+ features:**
  - Constructor property promotion
  - Named arguments
  - Arrow functions: `fn($x) => $x * 2`
  - Trailing commas in function calls/arrays
  - `JSON_THROW_ON_ERROR` for JSON operations
  - `str_starts_with()`, `str_ends_with()`, `str_contains()`

### Docblocks

- Add class-level docblocks describing purpose
- Method docblocks optional if signature is self-explanatory
- Use for complex array types or non-obvious behavior:

```php
/**
 * Application kernel - central bootstrap and request handler
 */
class Kernel
{
    /**
     * @var array<string, callable>
     */
    private array $routes = [];
}
```

### Code Formatting

- 4 spaces for indentation (no tabs)
- Opening brace on same line for methods/classes
- One statement per line
- No trailing whitespace
- Unix line endings (LF)

### Performance Considerations

- This is a benchmarking project - performance matters
- Minimize allocations in hot paths
- Avoid unnecessary function calls in benchmark endpoints
- Keep handlers simple and focused

## Architecture Patterns

### Front Controller

- Each runner has dedicated entry point: `public/index.{runner}.php`
- All requests route through `Kernel::handle()`

### Request/Response Objects

- Immutable value objects
- Factory methods for construction (`Request::fromGlobals()`)
- Static constructors for common cases (`Response::json()`)

### Simple Router

- Closure-based routing: `$router->get('/path', fn($req) => ...)`
- Routes defined in `config/routes.php` (closure receiving `Router` instance)
- No route parameters or middleware (keep it simple)

### Dependency Injection

- Constructor injection only
- Minimal dependencies (currently only Router in Kernel)
- No DI container needed for this small project

## Project Structure

```
src/App/
  ├── Controller/        # BenchmarkController, DatabaseController, ApiController
  ├── Database/          # ConnectionPool, ConnectionFactory
  ├── Http/             # Request, Response, Router
  └── Kernel.php        # Bootstrap (loads config/routes.php)
public/                 # Entry points per runner (index.{runner}.php)
config/                 # routes.php (route definitions)
docker/                 # Dockerfiles, Caddyfiles, .rr.yaml
benchmarks/            # scenarios/ (YAML), scripts/ (bash), analysis/ (Python)
```

## Key Files

- `src/App/Kernel.php` — Bootstrap, loads routes from `config/routes.php`
- `src/App/Http/Router.php` — Closure-based GET/POST routing
- `src/App/Controller/BenchmarkController.php` — CPU/memory/IO/mixed/JSON/streaming/concurrent
- `src/App/Controller/DatabaseController.php` — 17 database query endpoints
- `src/App/Controller/ApiController.php` — Paginated lists, feeds, search
- `src/App/Database/ConnectionPool.php` — PDO pool with metrics
- `public/index.*.php` — Runner-specific entry points

## Adding New Endpoints

1. Add method to relevant Controller (Benchmark, Database, or Api)
2. Register route in `config/routes.php`
3. Return `Response::json([...])` with `endpoint` and `operation` fields
4. Create corresponding YAML scenario in `benchmarks/scenarios/`

## Common Pitfalls

- Forgetting `declare(strict_types=1);`
- Missing type hints on parameters/returns
- Not catching exceptions in endpoint handlers
- Inconsistent JSON response structure
- Using `echo`/`var_dump` instead of returning Response objects
