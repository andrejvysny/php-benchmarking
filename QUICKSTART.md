# Quick Start Guide

This guide will get you up and running with the PHP benchmarking framework in 5 minutes.

## Prerequisites

Ensure you have installed:
- Docker (24.0+)
- Docker Compose (2.0+)

## Steps

### 1. Install Dependencies

First, install PHP dependencies using Composer (via Docker):

```bash
make install
```

Or manually:

```bash
docker run --rm -v $(pwd):/app -w /app composer:latest install
```

### 2. Build Docker Images

Build all three runner images:

```bash
make build
```

This will build:
- FrankenPHP image
- PHP-FPM + Nginx image
- RoadRunner image

**Note**: First build may take 5-10 minutes.

### 3. Start Services

Start all runners:

```bash
make up
```

Wait for services to be ready (check with `make health`).

### 4. Test Runners

Quick test to verify all runners are working:

```bash
make test
```

You should see JSON responses from all three runners.

### 5. Run Benchmarks

Execute full benchmark suite:

```bash
make bench
```

This will:
- Test CPU-bound workload
- Test memory-intensive workload
- Test I/O-heavy workload
- Test mixed workload
- Test JSON API workload

Results are saved to `benchmarks/results/`.

### 6. Compare Results

View the comparison table:

```bash
make compare
```

## What's Next?

- **Customize benchmarks**: Edit files in `benchmarks/scenarios/`
- **Add endpoints**: Add methods to `src/App/Controller/BenchmarkController.php`
- **Tune performance**: Adjust settings in Dockerfiles and configs
- **Add runners**: Follow the guide in README.md

## Troubleshooting

**Services won't start?**
```bash
make logs
```

**Port conflicts?**
Edit `docker-compose.yml` and change the host ports.

**Build errors?**
```bash
make clean
make build
```

## Common Commands

```bash
# Start services
make up

# Stop services
make down

# Restart services
make restart

# View logs
make logs

# Check health
make health

# Run benchmarks
make bench

# Clean everything
make clean
```

For detailed documentation, see [README.md](README.md).
