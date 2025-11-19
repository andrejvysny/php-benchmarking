# PHP Runner Benchmarking Framework

A comprehensive benchmarking framework for comparing different PHP application runners: **FrankenPHP**, **RoadRunner**, and **PHP-FPM + Nginx**.

## Architecture

```mermaid
flowchart TB
    subgraph Clients
        BenchTool[Benchmark Tool<br/>wrk]
        User[User/Browser]
    end

    subgraph Runners
        FP[FrankenPHP<br/>:8081]
        PHPFPM[PHP-FPM + Nginx<br/>:8082]
        RR[RoadRunner<br/>:8083]
    end

    subgraph SharedApp[Shared PHP Application]
        direction TB
        Kernel[App\\Kernel]
        Router[HTTP Router]
        Controllers[Controllers]

        Kernel --> Router
        Router --> Controllers
    end

    subgraph Benchmarks
        Scenarios[Benchmark<br/>Scenarios]
        Scripts[Runner<br/>Scripts]
        Results[Results<br/>& Analysis]

        Scenarios --> Scripts
        Scripts --> Results
    end

    BenchTool -->|HTTP| FP
    BenchTool -->|HTTP| PHPFPM
    BenchTool -->|HTTP| RR

    User -->|HTTP| FP
    User -->|HTTP| PHPFPM
    User -->|HTTP| RR

    FP --> SharedApp
    PHPFPM --> SharedApp
    RR --> SharedApp

    Scripts -.->|Executes| BenchTool
```

## Features

- **Runner-agnostic application code**: Single PHP application shared by all runners
- **Multiple benchmark scenarios**: CPU-bound, memory-intensive, I/O-heavy, mixed workloads, and JSON API tests
- **Docker-based**: No local PHP/Composer required - everything runs in containers
- **Automated benchmarking**: Scripts to run and compare benchmarks across all runners
- **Extensible**: Easy to add new runners or benchmark scenarios

## Prerequisites

- Docker (24.0+)
- Docker Compose (2.0+)
- Make (optional, for convenience targets)

## Quick Start

### 1. Build images

```bash
make build
# or: docker compose build
```

### 2. Start services

```bash
make up
# or: docker compose up -d
```

### 3. Check health

```bash
make health
# or: curl http://localhost:8081/health
```

### 4. Run benchmarks

```bash
make bench
# or: bash benchmarks/scripts/run_benchmarks.sh
```

### 5. Compare results

```bash
make compare
# or: bash benchmarks/scripts/compare_results.sh benchmarks/results/summary_*.json
```

## Directory Structure

```
.
├── src/                          # Shared PHP application
│   └── App/
│       ├── Controller/           # Request handlers
│       ├── Http/                 # HTTP abstractions (Request, Response, Router)
│       └── Kernel.php            # Application kernel
├── public/                       # Front controllers
│   ├── index_common.php          # Common bootstrap
│   ├── index.frankenphp.php      # FrankenPHP entrypoint
│   ├── index.phpfpm.php          # PHP-FPM entrypoint
│   └── index.roadrunner.php      # RoadRunner worker
├── config/                       # Configuration
│   ├── routes.php                # Route definitions
│   └── benchmarks.php            # Benchmark endpoint specs
├── docker/                       # Dockerfiles
│   ├── Dockerfile.frankenphp
│   ├── Dockerfile.phpfpm-nginx
│   ├── Dockerfile.roadrunner
│   ├── roadrunner/
│   │   └── .rr.yaml              # RoadRunner config
│   └── supervisord.conf          # Supervisor config for PHP-FPM+Nginx
├── nginx/                        # Nginx configuration
│   └── default.conf
├── benchmarks/                   # Benchmarking harness
│   ├── scenarios/                # YAML scenario definitions
│   ├── scripts/                  # Benchmark runner scripts
│   └── results/                  # Benchmark outputs
├── docker-compose.yml            # Service orchestration
├── Makefile                      # Convenience targets
└── README.md                     # This file
```

## Available Endpoints

All runners expose the same endpoints:

| Endpoint | Description | Query Params | Workload Type |
|----------|-------------|--------------|---------------|
| `/health` | Health check | - | Lightweight |
| `/cpu` | Prime number calculation | `n` (default: 10000) | CPU-bound |
| `/memory` | Array allocation & manipulation | `size` (default: 1000) | Memory-intensive |
| `/io` | File read/write operations | `operations` (default: 10) | I/O-bound |
| `/mixed` | Combined CPU + I/O | `n`, `operations` | Mixed |
| `/json` | JSON parsing & transformation | - | API-like |

### Examples

```bash
# CPU benchmark
curl http://localhost:8081/cpu?n=20000

# Memory benchmark
curl http://localhost:8082/memory?size=5000

# I/O benchmark
curl http://localhost:8083/io?operations=20

# Mixed workload
curl http://localhost:8081/mixed?n=5000&operations=10

# JSON API
curl http://localhost:8082/json
curl -X POST http://localhost:8082/json \
  -H "Content-Type: application/json" \
  -d '{"items":[{"id":1,"name":"Test","price":99.99}]}'
```

## Runners

### FrankenPHP (Port 8081)

- Modern PHP application server written in Go
- Built on top of Caddy web server
- Supports worker mode for persistent application state
- Native HTTP/2 and HTTP/3 support

**Configuration**: `docker/Dockerfile.frankenphp`

### PHP-FPM + Nginx (Port 8082)

- Traditional PHP-FPM with Nginx reverse proxy
- Both services run in a single container (via Supervisor)
- Process manager: dynamic pool with 10-50 workers
- OPcache enabled for production performance

**Configuration**:
- `docker/Dockerfile.phpfpm-nginx`
- `nginx/default.conf`
- `docker/supervisord.conf`

### RoadRunner (Port 8083)

- High-performance PHP application server written in Go
- Long-running worker processes
- 16 workers by default, configurable
- Supports HTTP/2 and gRPC

**Configuration**:
- `docker/Dockerfile.roadrunner`
- `docker/roadrunner/.rr.yaml`

## Benchmark Scenarios

Scenarios are defined in `benchmarks/scenarios/*.yaml`:

- **cpu.yaml**: CPU-intensive prime calculation
- **memory.yaml**: Memory allocation stress test
- **io.yaml**: File I/O operations
- **mixed.yaml**: Combined CPU and I/O workload
- **json.yaml**: JSON API simulation

Each scenario specifies:
- Target endpoints for each runner
- `wrk` configuration (threads, connections, duration)
- Query parameters

## Running Custom Benchmarks

### Using wrk directly

```bash
# Start wrk container
docker compose --profile tools up -d wrk

# Run custom benchmark
docker compose run --rm wrk \
  wrk -t4 -c100 -d30s --latency \
  http://frankenphp/cpu?n=50000
```

### Modifying scenarios

Edit YAML files in `benchmarks/scenarios/` and re-run:

```bash
make bench
```

## Adding a New Runner

1. **Create Dockerfile** in `docker/Dockerfile.<runner-name>`

2. **Create front controller** in `public/index.<runner-name>.php`
   - Import the shared `App\Kernel`
   - Convert runner-specific request to `App\Http\Request`
   - Return `App\Http\Response`

3. **Add service** to `docker-compose.yml`:

```yaml
new-runner:
  build:
    context: .
    dockerfile: docker/Dockerfile.new-runner
  ports:
    - "8084:80"
  networks:
    - bench_net
```

4. **Update benchmark scenarios** to include the new runner

5. **Update Makefile** if needed (health checks, shell targets)

## Adding a New Benchmark Endpoint

1. **Add method** to `src/App/Controller/BenchmarkController.php`:

```php
public function myEndpoint(Request $request): Response
{
    // Your logic here
    return Response::json([
        'endpoint' => 'my_endpoint',
        'result' => $result,
    ]);
}
```

2. **Register route** in `config/routes.php`:

```php
$router->get('/my-endpoint', [$controller, 'myEndpoint']);
```

3. **Document** in `config/benchmarks.php`

4. **Create scenario** in `benchmarks/scenarios/my-endpoint.yaml`

## Makefile Targets

| Target | Description |
|--------|-------------|
| `make help` | Show available targets |
| `make build` | Build all Docker images |
| `make up` | Start all services |
| `make down` | Stop all services |
| `make restart` | Restart all services |
| `make logs` | Tail logs from all services |
| `make ps` | Show running containers |
| `make health` | Check health of all runners |
| `make bench` | Run all benchmarks |
| `make compare` | Compare latest results |
| `make test` | Quick test all runners |
| `make clean` | Remove containers, images, results |
| `make install` | Install PHP dependencies via Composer |
| `make shell-frankenphp` | Open shell in FrankenPHP container |
| `make shell-phpfpm` | Open shell in PHP-FPM container |
| `make shell-roadrunner` | Open shell in RoadRunner container |

## Performance Tuning

### PHP Configuration

OPcache is enabled on all runners with production settings:

- `opcache.memory_consumption=256`
- `opcache.interned_strings_buffer=16`
- `opcache.max_accelerated_files=10000`
- `opcache.validate_timestamps=0` (disabled for benchmarks)

### Runner-Specific Settings

**PHP-FPM**:
- Edit `docker/Dockerfile.phpfpm-nginx` to adjust `pm.max_children`, `pm.start_servers`, etc.

**RoadRunner**:
- Edit `docker/roadrunner/.rr.yaml` to adjust `num_workers`, `max_jobs`, `max_worker_memory`

**FrankenPHP**:
- Edit `docker/Dockerfile.frankenphp` to adjust worker configuration

After changes, rebuild:

```bash
make build
make restart
```

## Benchmark Best Practices

1. **Warm up**: Let services run for a minute before benchmarking
2. **Consistency**: Use the same hardware/environment for all runs
3. **Isolation**: Close other applications during benchmarks
4. **Multiple runs**: Run benchmarks multiple times and average results
5. **System resources**: Monitor CPU, memory, disk I/O during benchmarks

## Troubleshooting

### Services not starting

```bash
# Check logs
make logs

# Check service status
make ps

# Restart services
make restart
```

### Port conflicts

Edit `docker-compose.yml` to use different ports:

```yaml
ports:
  - "8091:80"  # Change host port
```

### Build issues

```bash
# Clean rebuild
make clean
make build
```

### Benchmark failures

- Ensure services are healthy: `make health`
- Check timeout settings in scenarios
- Verify network connectivity between containers

## Results Interpretation

Benchmark results include:

- **Requests/sec (RPS)**: Higher is better
- **Latency**: Lower is better
  - Average latency
  - 50th, 75th, 90th, 99th percentiles
- **Transfer/sec**: Throughput
- **Error rate**: Should be 0%

Compare these metrics across runners to identify the best performer for your workload.

## Contributing

To extend this framework:

1. Fork the repository
2. Create a feature branch
3. Add your runner/benchmark/feature
4. Test thoroughly
5. Submit a pull request

## License

MIT License - see LICENSE file for details

## Resources

- [FrankenPHP Documentation](https://frankenphp.dev/)
- [RoadRunner Documentation](https://roadrunner.dev/)
- [PHP-FPM Documentation](https://www.php.net/manual/en/install.fpm.php)
- [wrk Benchmarking Tool](https://github.com/wg/wrk)
