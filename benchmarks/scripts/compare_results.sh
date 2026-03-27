#!/bin/bash

# Compare benchmark results across runners
# Usage: ./compare_results.sh <summary_file.json>

set -e

RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
BOLD='\033[1m'
NC='\033[0m'

SUMMARY_FILE="${1}"

if [ -z "${SUMMARY_FILE}" ]; then
    echo "Usage: $0 <summary_file.json>"
    echo ""
    echo "Available summary files:"
    ls -1 ./benchmarks/results/summary_*.json 2>/dev/null || echo "  No summary files found"
    exit 1
fi

if [ ! -f "${SUMMARY_FILE}" ]; then
    echo "Error: File not found: ${SUMMARY_FILE}"
    exit 1
fi

if ! command -v jq &> /dev/null; then
    echo "Error: jq is required. Install with: brew install jq"
    exit 1
fi

echo -e "${BOLD}=== PHP Runner Benchmark Comparison ===${NC}"
echo -e "File: ${SUMMARY_FILE}"
echo ""

# Get unique endpoints
ENDPOINTS=$(jq -r '.[].endpoint' "${SUMMARY_FILE}" | sort -u)

# Check if percentile data is available
HAS_PERCENTILES=$(jq '[.[] | has("p50_ms")] | any' "${SUMMARY_FILE}" 2>/dev/null)

for endpoint in ${ENDPOINTS}; do
    echo -e "${BLUE}--- ${endpoint} ---${NC}"
    if [ "$HAS_PERCENTILES" = "true" ]; then
        printf "%-18s | %12s | %12s | %12s | %8s | %8s | %8s | %8s\n" "Runner" "Requests/sec" "Avg Latency" "Transfer/sec" "p50" "p75" "p90" "p99"
        printf "%-18s-+-%12s-+-%12s-+-%12s-+-%8s-+-%8s-+-%8s-+-%8s\n" "------------------" "------------" "------------" "------------" "--------" "--------" "--------" "--------"
    else
        printf "%-18s | %12s | %12s | %12s\n" "Runner" "Requests/sec" "Avg Latency" "Transfer/sec"
        printf "%-18s-+-%12s-+-%12s-+-%12s\n" "------------------" "------------" "------------" "------------"
    fi

    # Find best RPS for this endpoint
    BEST_RPS=$(jq -r --arg ep "$endpoint" \
        '[.[] | select(.endpoint == $ep) | .rps | select(. != null and . != "") | tonumber] | max // 0' \
        "${SUMMARY_FILE}")

    # Print each runner's results for this endpoint
    if [ "$HAS_PERCENTILES" = "true" ]; then
        jq -r --arg ep "$endpoint" \
            '.[] | select(.endpoint == $ep) | "\(.runner)|\(.rps // "-")|\(.avg_latency // "-")|\(.transfer_per_sec // "-")|\(.p50_ms // "-")|\(.p75_ms // "-")|\(.p90_ms // "-")|\(.p99_ms // "-")"' \
            "${SUMMARY_FILE}" | while IFS='|' read -r runner rps latency transfer p50 p75 p90 p99; do

            if [ "$rps" != "-" ] && [ "$rps" != "" ]; then
                rps_num=$(echo "$rps" | tr -d ' ')
                best_num=$(echo "$BEST_RPS" | tr -d ' ')
                if [ "$(echo "$rps_num == $best_num" | bc -l 2>/dev/null)" = "1" ]; then
                    printf "%-18s | ${GREEN}%12s${NC} | %12s | %12s | %8s | %8s | %8s | %8s\n" "$runner" "$rps" "$latency" "$transfer" "$p50" "$p75" "$p90" "$p99"
                else
                    printf "%-18s | %12s | %12s | %12s | %8s | %8s | %8s | %8s\n" "$runner" "$rps" "$latency" "$transfer" "$p50" "$p75" "$p90" "$p99"
                fi
            else
                printf "%-18s | %12s | %12s | %12s | %8s | %8s | %8s | %8s\n" "$runner" "$rps" "$latency" "$transfer" "$p50" "$p75" "$p90" "$p99"
            fi
        done
    else
        jq -r --arg ep "$endpoint" \
            '.[] | select(.endpoint == $ep) | "\(.runner)|\(.rps // "-")|\(.avg_latency // "-")|\(.transfer_per_sec // "-")"' \
            "${SUMMARY_FILE}" | while IFS='|' read -r runner rps latency transfer; do

            if [ "$rps" != "-" ] && [ "$rps" != "" ]; then
                rps_num=$(echo "$rps" | tr -d ' ')
                best_num=$(echo "$BEST_RPS" | tr -d ' ')
                if [ "$(echo "$rps_num == $best_num" | bc -l 2>/dev/null)" = "1" ]; then
                    printf "%-18s | ${GREEN}%12s${NC} | %12s | %12s\n" "$runner" "$rps" "$latency" "$transfer"
                else
                    printf "%-18s | %12s | %12s | %12s\n" "$runner" "$rps" "$latency" "$transfer"
                fi
            else
                printf "%-18s | %12s | %12s | %12s\n" "$runner" "$rps" "$latency" "$transfer"
            fi
        done
    fi
    echo ""
done

echo -e "${GREEN}${BOLD}Best performer per endpoint:${NC}"
for endpoint in ${ENDPOINTS}; do
    BEST=$(jq -r --arg ep "$endpoint" \
        '[.[] | select(.endpoint == $ep) | select(.rps != null and .rps != "")] | sort_by(.rps | tonumber) | last | "\(.runner) (\(.rps) rps)"' \
        "${SUMMARY_FILE}" 2>/dev/null)
    if [ -n "$BEST" ] && [ "$BEST" != "null" ]; then
        printf "  %-20s %s\n" "${endpoint}:" "${BEST}"
    fi
done
echo ""

# Error summary section
ERROR_ENTRIES=$(jq '[.[] | select((.socket_errors // "0" | tostring | tonumber) > 0 or (.non_2xx // "0" | tostring | tonumber) > 0)]' "${SUMMARY_FILE}" 2>/dev/null)
ERROR_COUNT=$(echo "$ERROR_ENTRIES" | jq 'length' 2>/dev/null)

if [ "$ERROR_COUNT" != "null" ] && [ "$ERROR_COUNT" != "0" ] && [ -n "$ERROR_COUNT" ]; then
    echo -e "${RED}${BOLD}Entries with errors:${NC}"
    printf "  %-18s | %-18s | %12s | %12s\n" "Runner" "Endpoint" "Socket Err" "Non-2xx"
    printf "  %-18s-+-%18s-+-%12s-+-%12s\n" "------------------" "------------------" "------------" "------------"
    echo "$ERROR_ENTRIES" | jq -r '.[] | "\(.runner)|\(.endpoint)|\(.socket_errors // "0")|\(.non_2xx // "0")"' | while IFS='|' read -r runner endpoint sock_err non2xx; do
        printf "  %-18s | %-18s | %12s | %12s\n" "$runner" "$endpoint" "$sock_err" "$non2xx"
    done
    echo ""
fi
