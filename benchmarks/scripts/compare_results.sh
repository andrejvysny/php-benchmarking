#!/bin/bash

# Simple script to compare benchmark results
# Usage: ./compare_results.sh <summary_file.json>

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

echo "=== Benchmark Results Comparison ==="
echo ""
echo "File: ${SUMMARY_FILE}"
echo ""

# Display results in a formatted table
echo "Runner            | Endpoint  | Requests/sec | Avg Latency | Transfer/sec"
echo "------------------|-----------|--------------|-------------|-------------"

# Use jq if available, otherwise use basic parsing
if command -v jq &> /dev/null; then
    jq -r '.[] | "\(.runner | . + (" " * (17 - length))) | \(.endpoint | . + (" " * (9 - length))) | \(.rps | . + (" " * (12 - length))) | \(.avg_latency | . + (" " * (11 - length))) | \(.transfer_per_sec)"' \
        "${SUMMARY_FILE}"
else
    # Fallback to simple grep/sed if jq is not available
    cat "${SUMMARY_FILE}"
fi

echo ""
echo "Note: Install 'jq' for better formatted output"
