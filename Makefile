.PHONY: help build up down restart logs bench clean test health ps db-seed db-seed-fresh db-stats db-health setup compare analyze analyze-setup notebook

# Default target
.DEFAULT_GOAL := help

# Colors for output
BLUE := \033[0;34m
GREEN := \033[0;32m
YELLOW := \033[1;33m
NC := \033[0m # No Color

help: ## Show this help message
	@echo "$(BLUE)PHP Runner Benchmarking Framework$(NC)"
	@echo ""
	@echo "Available targets:"
	@awk 'BEGIN {FS = ":.*##"; printf ""} /^[a-zA-Z_-]+:.*?##/ { printf "  $(GREEN)%-20s$(NC) %s\n", $$1, $$2 }' $(MAKEFILE_LIST)
	@echo ""

build: ## Build all Docker images
	@echo "$(BLUE)Building all Docker images...$(NC)"
	docker compose build --no-cache
	@echo "$(GREEN)✓ Build complete$(NC)"

up: ## Start all services
	@echo "$(BLUE)Starting all services...$(NC)"
	docker compose up -d
	@echo "$(GREEN)✓ Services started$(NC)"
	@echo ""
	@$(MAKE) health

down: ## Stop all services
	@echo "$(BLUE)Stopping all services...$(NC)"
	docker compose down
	@echo "$(GREEN)✓ Services stopped$(NC)"

restart: down up ## Restart all services

logs: ## Tail logs from all services
	docker compose logs -f

ps: ## Show running containers
	@docker compose ps

health: ## Check health of all services
	@echo "$(BLUE)Checking service health...$(NC)"
	@echo ""
	@echo "FrankenPHP (8081):"
	@curl -sf http://localhost:8081/health | jq '.' 2>/dev/null || echo "  $(YELLOW)Not ready$(NC)"
	@echo ""
	@echo "PHP-FPM+Nginx (8082):"
	@curl -sf http://localhost:8082/health | jq '.' 2>/dev/null || echo "  $(YELLOW)Not ready$(NC)"
	@echo ""
	@echo "RoadRunner (8083):"
	@curl -sf http://localhost:8083/health | jq '.' 2>/dev/null || echo "  $(YELLOW)Not ready$(NC)"
	@echo ""
	@echo "OpenSwoole (8084):"
	@curl -sf http://localhost:8084/health | jq '.' 2>/dev/null || echo "  $(YELLOW)Not ready$(NC)"
	@echo ""
	@echo "ReactPHP (8085):"
	@curl -sf http://localhost:8085/health | jq '.' 2>/dev/null || echo "  $(YELLOW)Not ready$(NC)"
	@echo ""
	@echo "FrankenPHP Worker (8086):"
	@curl -sf http://localhost:8086/health | jq '.' 2>/dev/null || echo "  $(YELLOW)Not ready$(NC)"
	@echo ""

bench: ## Run all benchmarks
	@echo "$(BLUE)Running benchmarks...$(NC)"
	@bash benchmarks/scripts/run_benchmarks.sh

compare: ## Compare latest benchmark results
	@echo "$(BLUE)Comparing benchmark results...$(NC)"
	@LATEST=$$(ls -t benchmarks/results/summary_*.json 2>/dev/null | head -1); \
	if [ -n "$$LATEST" ]; then \
		bash benchmarks/scripts/compare_results.sh "$$LATEST"; \
	else \
		echo "$(YELLOW)No benchmark results found. Run 'make bench' first.$(NC)"; \
	fi

test: ## Run a quick test request to each runner
	@echo "$(BLUE)Testing all runners...$(NC)"
	@echo ""
	@echo "FrankenPHP (/json):"
	@curl -sf http://localhost:8081/json 2>/dev/null | jq '.endpoint' || echo "  Failed"
	@echo ""
	@echo "PHP-FPM+Nginx (/json):"
	@curl -sf http://localhost:8082/json 2>/dev/null | jq '.endpoint' || echo "  Failed"
	@echo ""
	@echo "RoadRunner (/json):"
	@curl -sf http://localhost:8083/json 2>/dev/null | jq '.endpoint' || echo "  Failed"
	@echo ""
	@echo "OpenSwoole (/json):"
	@curl -sf http://localhost:8084/json 2>/dev/null | jq '.endpoint' || echo "  Failed"
	@echo ""
	@echo "ReactPHP (/json):"
	@curl -sf http://localhost:8085/json 2>/dev/null | jq '.endpoint' || echo "  Failed"
	@echo ""
	@echo "FrankenPHP Worker (/json):"
	@curl -sf http://localhost:8086/json 2>/dev/null | jq '.endpoint' || echo "  Failed"
	@echo ""

clean: ## Clean up containers, images, and results
	@echo "$(BLUE)Cleaning up...$(NC)"
	docker compose down -v --rmi local
	rm -rf benchmarks/results/*.log benchmarks/results/*.json
	@echo "$(GREEN)✓ Cleanup complete$(NC)"

install: ## Install dependencies (run composer install locally)
	@echo "$(BLUE)Installing PHP dependencies...$(NC)"
	docker run --rm -v $(PWD):/app -w /app composer:latest install --ignore-platform-reqs
	@echo "$(GREEN)✓ Dependencies installed$(NC)"

shell-frankenphp: ## Open shell in FrankenPHP container
	docker compose exec frankenphp sh

shell-frankenphp-worker: ## Open shell in FrankenPHP Worker container
	docker compose exec frankenphp-worker sh

shell-phpfpm: ## Open shell in PHP-FPM container
	docker compose exec phpfpm-nginx sh

shell-roadrunner: ## Open shell in RoadRunner container
	docker compose exec roadrunner sh

shell-openswoole: ## Open shell in OpenSwoole container
	docker compose exec openswoole sh

shell-reactphp: ## Open shell in ReactPHP container
	docker compose exec reactphp sh

shell-mysql: ## Open MySQL shell
	docker compose exec mysql mysql -ubenchmark_user -pbenchmark_pass benchmark_db

db-seed: ## Seed database with benchmark data (100K users, 500K posts, etc.)
	@echo "$(BLUE)Seeding database (this may take 5-10 minutes)...$(NC)"
	docker run --rm -v $(PWD):/app -w /app --network php_bench_network php-bench-reactphp:latest php benchmarks/scripts/seed_database.php

db-seed-fresh: ## Truncate all tables and re-seed from scratch
	@echo "$(BLUE)Fresh seeding database (truncate + seed)...$(NC)"
	docker run --rm -v $(PWD):/app -w /app --network php_bench_network php-bench-reactphp:latest php benchmarks/scripts/seed_database.php --fresh

db-stats: ## Show database table statistics
	@docker compose exec mysql mysql -ubenchmark_user -pbenchmark_pass benchmark_db -e "\
		SELECT table_name, table_rows, ROUND((data_length + index_length) / 1024 / 1024, 2) AS size_mb \
		FROM information_schema.tables \
		WHERE table_schema = 'benchmark_db' \
		ORDER BY table_rows DESC;"

db-health: ## Check database health endpoint
	@echo "$(BLUE)Database health check...$(NC)"
	@curl -sf http://localhost:8081/database/health | jq '.' 2>/dev/null || echo "  $(YELLOW)Not ready$(NC)"

setup: ## Full project setup (build + start + install + health)
	./bench setup

analyze: ## Generate HTML benchmark report
	./bench analyze

analyze-setup: ## Setup Python venv for analysis
	python3 -m venv benchmarks/analysis/venv
	benchmarks/analysis/venv/bin/pip install -r benchmarks/analysis/requirements.txt

notebook: ## Launch Jupyter notebook for analysis
	./bench notebook
