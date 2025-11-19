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

    echo -e "${YELLOW}Waiting for ${service} to be healthy...${NC}"

    while [ $attempt -le $max_attempts ]; do
        if curl -sf "${url}" > /dev/null 2>&1; then
            echo -e "${GREEN}${service} is ready!${NC}"
            return 0
        fi
        echo -n "."
        sleep 2
        ((attempt++))
    done

    echo -e "${RED}${service} failed to become healthy${NC}"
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

    # Run wrk inside docker container
    docker compose run --rm wrk \
        wrk -t${threads} -c${connections} -d${duration} \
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

# Main execution
echo -e "${YELLOW}Step 1: Ensuring all services are running...${NC}\n"

# Start services
docker compose up -d frankenphp phpfpm-nginx roadrunner

# Wait for all services to be healthy
wait_for_service "FrankenPHP" "http://localhost:8081/health"
wait_for_service "PHP-FPM+Nginx" "http://localhost:8082/health"
wait_for_service "RoadRunner" "http://localhost:8083/health"

echo -e "\n${YELLOW}Step 2: Running benchmarks...${NC}\n"

# Run CPU benchmarks
echo -e "${BLUE}=== CPU Benchmark ===${NC}"
run_benchmark "frankenphp" "cpu" "http://frankenphp/cpu?n=10000" 4 100 30s
run_benchmark "phpfpm-nginx" "cpu" "http://phpfpm-nginx/cpu?n=10000" 4 100 30s
run_benchmark "roadrunner" "cpu" "http://roadrunner:8080/cpu?n=10000" 4 100 30s

# Run Memory benchmarks
echo -e "${BLUE}=== Memory Benchmark ===${NC}"
run_benchmark "frankenphp" "memory" "http://frankenphp/memory?size=1000" 4 100 30s
run_benchmark "phpfpm-nginx" "memory" "http://phpfpm-nginx/memory?size=1000" 4 100 30s
run_benchmark "roadrunner" "memory" "http://roadrunner:8080/memory?size=1000" 4 100 30s

# Run I/O benchmarks
echo -e "${BLUE}=== I/O Benchmark ===${NC}"
run_benchmark "frankenphp" "io" "http://frankenphp/io?operations=10" 4 50 30s
run_benchmark "phpfpm-nginx" "io" "http://phpfpm-nginx/io?operations=10" 4 50 30s
run_benchmark "roadrunner" "io" "http://roadrunner:8080/io?operations=10" 4 50 30s

# Run Mixed benchmarks
echo -e "${BLUE}=== Mixed Workload Benchmark ===${NC}"
run_benchmark "frankenphp" "mixed" "http://frankenphp/mixed?n=5000&operations=5" 4 100 30s
run_benchmark "phpfpm-nginx" "mixed" "http://phpfpm-nginx/mixed?n=5000&operations=5" 4 100 30s
run_benchmark "roadrunner" "mixed" "http://roadrunner:8080/mixed?n=5000&operations=5" 4 100 30s

# Run JSON benchmarks
echo -e "${BLUE}=== JSON API Benchmark ===${NC}"
run_benchmark "frankenphp" "json" "http://frankenphp/json" 4 100 30s
run_benchmark "phpfpm-nginx" "json" "http://phpfpm-nginx/json" 4 100 30s
run_benchmark "roadrunner" "json" "http://roadrunner:8080/json" 4 100 30s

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
