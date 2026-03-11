#!/bin/bash

set -e

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Configuration
RESULTS_DIR="./benchmarks/results"
TIMESTAMP=$(date +%Y%m%d_%H%M%S)
SUMMARY_FILE="${RESULTS_DIR}/summary_${TIMESTAMP}.json"

# Runner definitions: name|docker_host|health_url
RUNNERS=(
    "frankenphp|frankenphp|http://localhost:8081/health"
    "phpfpm-nginx|phpfpm-nginx|http://localhost:8082/health"
    "roadrunner|roadrunner:8080|http://localhost:8083/health"
    "openswoole|openswoole:8080|http://localhost:8084/health"
    "reactphp|reactphp:8080|http://localhost:8085/health"
)

# Create results directory if it doesn't exist
mkdir -p "${RESULTS_DIR}"

echo -e "${BLUE}=== PHP Runner Benchmarking Framework ===${NC}"
echo -e "${BLUE}Timestamp: ${TIMESTAMP}${NC}\n"

# Function to wait for service health
wait_for_service() {
    local service=$1
    local url=$2
    local max_attempts=30
    local attempt=1

    echo -n -e "${YELLOW}Waiting for ${service}...${NC} "

    while [ $attempt -le $max_attempts ]; do
        if curl -sf "${url}" > /dev/null 2>&1; then
            echo -e "${GREEN}ready${NC}"
            return 0
        fi
        echo -n "."
        sleep 2
        ((attempt++))
    done

    echo -e "${RED}failed${NC}"
    return 1
}

# Function to run benchmark
run_benchmark() {
    local runner=$1
    local endpoint=$2
    local url=$3
    local threads=${4:-4}
    local connections=${5:-100}
    local duration=${6:-30s}

    local output_file="${RESULTS_DIR}/${runner}_${endpoint}_${TIMESTAMP}.log"

    echo -e "${BLUE}Running benchmark: ${runner} - ${endpoint}${NC}"
    echo -e "  URL: ${url}"
    echo -e "  Threads: ${threads}, Connections: ${connections}, Duration: ${duration}"

    # Run wrk inside docker container (entrypoint is "wrk")
    docker compose run --rm wrk \
        -t${threads} -c${connections} -d${duration} \
        --latency --timeout 10s \
        "${url}" > "${output_file}" 2>&1

    if [ $? -eq 0 ]; then
        echo -e "${GREEN}✓ Completed${NC}\n"

        # Parse results
        parse_results "${output_file}" "${runner}" "${endpoint}"
    else
        echo -e "${RED}✗ Failed${NC}\n"
    fi
}

# Function to parse wrk output
parse_results() {
    local file=$1
    local runner=$2
    local endpoint=$3

    # Extract key metrics using grep and awk
    local requests_per_sec=$(grep "Requests/sec:" "$file" | awk '{print $2}')
    local avg_latency=$(grep "Latency" "$file" | head -1 | awk '{print $2}')
    local transfer_per_sec=$(grep "Transfer/sec:" "$file" | awk '{print $2}')

    # Store in temporary file for summary
    echo "{\"runner\":\"${runner}\",\"endpoint\":\"${endpoint}\",\"rps\":\"${requests_per_sec}\",\"avg_latency\":\"${avg_latency}\",\"transfer_per_sec\":\"${transfer_per_sec}\"}" \
        >> "${RESULTS_DIR}/temp_${TIMESTAMP}.jsonl"
}

# Run benchmark across all healthy runners
run_all_runners() {
    local endpoint=$1
    local path=$2
    local threads=${3:-4}
    local connections=${4:-100}
    local duration=${5:-30s}

    for entry in "${ACTIVE_RUNNERS[@]}"; do
        IFS='|' read -r name host health <<< "$entry"
        run_benchmark "$name" "$endpoint" "http://${host}${path}" "$threads" "$connections" "$duration"
    done
}

# Main execution
echo -e "${YELLOW}Step 1: Ensuring all services are running...${NC}\n"

# Start services
docker compose up -d frankenphp phpfpm-nginx roadrunner openswoole reactphp 2>/dev/null || \
docker compose up -d frankenphp phpfpm-nginx roadrunner 2>/dev/null

# Wait for all services and track which ones are healthy
ACTIVE_RUNNERS=()
for entry in "${RUNNERS[@]}"; do
    IFS='|' read -r name host health <<< "$entry"
    if wait_for_service "$name" "$health"; then
        ACTIVE_RUNNERS+=("$entry")
    fi
done

echo -e "\n${GREEN}Active runners: ${#ACTIVE_RUNNERS[@]}/${#RUNNERS[@]}${NC}\n"

echo -e "${YELLOW}Step 2: Running benchmarks...${NC}\n"

# Run CPU benchmarks
echo -e "${BLUE}=== CPU Benchmark ===${NC}"
run_all_runners "cpu" "/cpu?n=10000" 4 100 30s

# Run Memory benchmarks
echo -e "${BLUE}=== Memory Benchmark ===${NC}"
run_all_runners "memory" "/memory?size=1000" 4 100 30s

# Run I/O benchmarks
echo -e "${BLUE}=== I/O Benchmark ===${NC}"
run_all_runners "io" "/io?operations=10" 4 50 30s

# Run Mixed benchmarks
echo -e "${BLUE}=== Mixed Workload Benchmark ===${NC}"
run_all_runners "mixed" "/mixed?n=5000&operations=5" 4 100 30s

# Run JSON benchmarks
echo -e "${BLUE}=== JSON API Benchmark ===${NC}"
run_all_runners "json" "/json" 4 100 30s

# Run Database benchmarks (only if MySQL is healthy)
echo -e "${BLUE}=== Database Benchmarks ===${NC}"
DB_HEALTHY=false
if curl -sf "http://localhost:8081/database/health" > /dev/null 2>&1; then
    DB_HEALTHY=true
fi

if [ "$DB_HEALTHY" = true ]; then
    echo -e "${BLUE}--- Simple Queries ---${NC}"
    run_all_runners "db-simple" "/database/user?id=1" 4 100 30s

    echo -e "${BLUE}--- Medium Queries (Joins) ---${NC}"
    run_all_runners "db-medium" "/database/user/with-posts?userId=1" 4 50 30s

    echo -e "${BLUE}--- Complex Queries ---${NC}"
    run_all_runners "db-complex" "/database/complex/user-activity" 4 25 30s

    echo -e "${BLUE}--- Read-Heavy Workload ---${NC}"
    run_all_runners "db-read-heavy" "/database/workload/read-heavy?operations=20" 4 50 30s

    echo -e "${BLUE}--- Write-Heavy Workload ---${NC}"
    run_all_runners "db-write-heavy" "/database/workload/write-heavy?operations=20" 4 50 30s
else
    echo -e "${YELLOW}Skipping database benchmarks (MySQL not healthy)${NC}"
    echo -e "${YELLOW}Run 'make db-seed' first to set up the database${NC}\n"
fi

echo -e "\n${YELLOW}Step 3: Generating summary...${NC}\n"

# Create summary JSON
if [ -f "${RESULTS_DIR}/temp_${TIMESTAMP}.jsonl" ]; then
    echo "[" > "${SUMMARY_FILE}"
    cat "${RESULTS_DIR}/temp_${TIMESTAMP}.jsonl" | \
        awk '{if (NR > 1) print ","; printf "%s", $0}' >> "${SUMMARY_FILE}"
    echo "]" >> "${SUMMARY_FILE}"
    rm "${RESULTS_DIR}/temp_${TIMESTAMP}.jsonl"

    echo -e "${GREEN}✓ Summary saved to: ${SUMMARY_FILE}${NC}"
fi

echo -e "\n${GREEN}=== Benchmarks Complete! ===${NC}"
echo -e "Results directory: ${RESULTS_DIR}"
echo -e "Summary file: ${SUMMARY_FILE}"
echo -e "\nTo view detailed results, check the individual .log files in ${RESULTS_DIR}\n"
