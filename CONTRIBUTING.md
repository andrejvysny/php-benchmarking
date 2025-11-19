# Contributing to PHP Benchmarking Framework

Thank you for your interest in contributing! This document provides guidelines for extending and improving the framework.

## Ways to Contribute

1. **Add new runners** (e.g., Swoole, ReactPHP, Amp)
2. **Add new benchmark scenarios**
3. **Improve existing benchmarks**
4. **Fix bugs**
5. **Improve documentation**
6. **Optimize configurations**

## Adding a New Runner

### Step 1: Create the Dockerfile

Create `docker/Dockerfile.<runner-name>`:

```dockerfile
FROM <base-image>

# Install PHP extensions
RUN ...

# Configure runner-specific settings
RUN ...

# Copy application
WORKDIR /app
COPY . .

# Expose port
EXPOSE <port>

# Start command
CMD ["<start-command>"]
```

### Step 2: Create Front Controller

Create `public/index.<runner-name>.php`:

```php
<?php

declare(strict_types=1);

use App\Kernel;
use App\Http\Request;

require_once __DIR__ . '/../vendor/autoload.php';

$kernel = new Kernel();

// Runner-specific request handling
while ($runnerRequest = waitForRequest()) {
    $request = new Request(
        method: $runnerRequest->getMethod(),
        uri: $runnerRequest->getUri(),
        // ... convert runner request to our Request
    );

    $response = $kernel->handle($request);

    // Send response in runner-specific format
    sendResponse($response);
}
```

### Step 3: Add to Docker Compose

Edit `docker-compose.yml`:

```yaml
services:
  your-runner:
    build:
      context: .
      dockerfile: docker/Dockerfile.your-runner
    container_name: bench-your-runner
    image: php-bench-your-runner:latest
    ports:
      - "8084:80"
    networks:
      - bench_net
    healthcheck:
      test: ["CMD", "curl", "-f", "http://localhost/health"]
      interval: 10s
      timeout: 3s
      retries: 3
```

### Step 4: Update Benchmark Scenarios

Add your runner to each scenario in `benchmarks/scenarios/*.yaml`:

```yaml
runners:
  # ... existing runners
  - name: your-runner
    url: "http://your-runner/endpoint"
    port: 8084
```

### Step 5: Update Makefile

Add helper targets to `Makefile`:

```makefile
shell-your-runner: ## Open shell in your runner container
	docker compose exec your-runner sh
```

### Step 6: Update Documentation

Add a section to `README.md` describing your runner:

```markdown
### Your Runner (Port 8084)

- Description of the runner
- Key features
- Performance characteristics

**Configuration**: `docker/Dockerfile.your-runner`
```

### Step 7: Test

```bash
make build
make up
make health
make test
make bench
```

## Adding a New Benchmark Endpoint

### Step 1: Add Controller Method

Edit `src/App/Controller/BenchmarkController.php`:

```php
public function yourEndpoint(Request $request): Response
{
    $param = (int)$request->getQueryParam('param', 100);

    // Your benchmark logic
    $result = performOperation($param);

    return Response::json([
        'endpoint' => 'your_endpoint',
        'param' => $param,
        'result' => $result,
    ]);
}
```

### Step 2: Register Route

Edit `config/routes.php`:

```php
$router->get('/your-endpoint', [$controller, 'yourEndpoint']);
```

### Step 3: Document Endpoint

Edit `config/benchmarks.php`:

```php
'endpoints' => [
    // ... existing endpoints
    'your-endpoint' => [
        'path' => '/your-endpoint',
        'description' => 'Description of what this tests',
        'method' => 'GET',
        'default_params' => [
            'param' => 100,
        ],
        'param_description' => [
            'param' => 'Description of the parameter',
        ],
    ],
],
```

### Step 4: Create Scenario

Create `benchmarks/scenarios/your-endpoint.yaml`:

```yaml
name: "Your Endpoint Benchmark"
description: "Test your specific workload"

runners:
  - name: frankenphp
    url: "http://frankenphp/your-endpoint?param=100"
    port: 8081
  - name: phpfpm-nginx
    url: "http://phpfpm-nginx/your-endpoint?param=100"
    port: 8082
  - name: roadrunner
    url: "http://roadrunner:8080/your-endpoint?param=100"
    port: 8083

wrk_config:
  threads: 4
  connections: 100
  duration: 30s
  timeout: 10s
```

### Step 5: Update Benchmark Script

Edit `benchmarks/scripts/run_benchmarks.sh` to include your new endpoint:

```bash
# Run Your Endpoint benchmarks
echo -e "${BLUE}=== Your Endpoint Benchmark ===${NC}"
run_benchmark "frankenphp" "your-endpoint" "http://frankenphp/your-endpoint?param=100" 4 100 30s
run_benchmark "phpfpm-nginx" "your-endpoint" "http://phpfpm-nginx/your-endpoint?param=100" 4 100 30s
run_benchmark "roadrunner" "your-endpoint" "http://roadrunner:8080/your-endpoint?param=100" 4 100 30s
```

## Code Style Guidelines

### PHP

- Use PHP 8.3+ features
- Follow PSR-12 coding standard
- Use strict types: `declare(strict_types=1);`
- Type hint everything (parameters, return types, properties)
- Keep methods focused and single-purpose
- Add docblocks for complex logic

### Docker

- Use multi-stage builds when possible
- Minimize layer count
- Use Alpine images for smaller footprint
- Configure healthchecks
- Document non-obvious decisions with comments

### Shell Scripts

- Use `set -e` to fail on errors
- Add colored output for readability
- Validate inputs
- Provide helpful error messages
- Make scripts idempotent

## Testing Your Changes

Before submitting:

1. **Verify structure**: `./verify.sh`
2. **Build images**: `make build`
3. **Start services**: `make up`
4. **Check health**: `make health`
5. **Run quick test**: `make test`
6. **Run full benchmarks**: `make bench`
7. **Compare results**: `make compare`

## Performance Optimization Tips

### For Runners

- Enable OPcache with production settings
- Disable access logs during benchmarks
- Use production-optimized base images
- Tune worker/process pool sizes
- Set appropriate memory limits

### For Benchmarks

- Ensure consistent workload across endpoints
- Use deterministic operations (avoid random where possible)
- Keep operations CPU/memory/IO focused as intended
- Avoid network calls in benchmarks
- Test on dedicated hardware when possible

## Documentation

All new features should include:

1. **Code comments** for complex logic
2. **README updates** for new runners/endpoints
3. **Scenario files** for new benchmarks
4. **Makefile targets** for common operations
5. **Example usage** in documentation

## Pull Request Process

1. Fork the repository
2. Create a feature branch: `git checkout -b feature/your-feature`
3. Make your changes
4. Test thoroughly
5. Update documentation
6. Commit with clear messages
7. Push to your fork
8. Open a pull request

### PR Checklist

- [ ] Code follows style guidelines
- [ ] All tests pass
- [ ] Documentation updated
- [ ] Benchmark results included (if applicable)
- [ ] No breaking changes (or clearly documented)
- [ ] Commit messages are clear

## Questions?

If you have questions or need help:

1. Check existing documentation (README.md, QUICKSTART.md)
2. Review existing code for examples
3. Open an issue for discussion
4. Reach out to maintainers

## License

By contributing, you agree that your contributions will be licensed under the same license as the project (MIT).
