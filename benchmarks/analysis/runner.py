"""Benchmark execution — wraps wrk via Docker."""
from __future__ import annotations

import json
import re
import subprocess
import sys
import time
from datetime import datetime
from pathlib import Path

from .docker import compose, health_check, mysql_healthy, PROJECT_ROOT, RUNNERS
from .parsers import RESULTS_DIR

SCENARIOS: dict[str, dict] = {
    "cpu": {"path": "/cpu?n=10000", "threads": 4, "connections": 100, "duration": "30s"},
    "memory": {"path": "/memory?size=1000", "threads": 4, "connections": 100, "duration": "30s"},
    "io": {"path": "/io?operations=10", "threads": 4, "connections": 50, "duration": "30s"},
    "mixed": {"path": "/mixed?n=5000&operations=5", "threads": 4, "connections": 100, "duration": "30s"},
    "json": {"path": "/json", "threads": 4, "connections": 100, "duration": "30s"},
    "streaming": {"path": "/benchmark/streaming?chunks=10&chunk_size=1024", "threads": 4, "connections": 50, "duration": "30s"},
    "concurrent": {"path": "/benchmark/concurrent?tasks=5", "threads": 4, "connections": 50, "duration": "30s"},
    "api-users": {"path": "/api/users?page=1&per_page=20", "threads": 4, "connections": 100, "duration": "30s"},
    "api-feed": {"path": "/api/users/feed?userId=1", "threads": 4, "connections": 50, "duration": "30s"},
    "api-search": {"path": "/api/search?q=benchmark&limit=20", "threads": 4, "connections": 50, "duration": "30s"},
    "db-simple": {"path": "/database/user?id=1", "threads": 4, "connections": 100, "duration": "30s"},
    "db-medium": {"path": "/database/user/with-posts?userId=1", "threads": 4, "connections": 50, "duration": "30s"},
    "db-complex": {"path": "/database/complex/user-activity", "threads": 4, "connections": 25, "duration": "30s"},
    "db-read-heavy": {"path": "/database/workload/read-heavy?operations=20", "threads": 4, "connections": 50, "duration": "30s"},
    "db-write-heavy": {"path": "/database/workload/write-heavy?operations=20", "threads": 4, "connections": 50, "duration": "30s"},
}

# Internal Docker hostnames and ports for wrk (running inside Docker network)
RUNNER_INTERNAL = {
    "frankenphp": "http://frankenphp",
    "frankenphp-worker": "http://frankenphp-worker",
    "phpfpm-nginx": "http://phpfpm-nginx",
    "roadrunner": "http://roadrunner:8080",
    "openswoole": "http://openswoole:8080",
    "reactphp": "http://reactphp:8080",
}

C_BLUE = "\033[0;34m"
C_GREEN = "\033[0;32m"
C_YELLOW = "\033[1;33m"
C_RED = "\033[0;31m"
C_RESET = "\033[0m"


def run_wrk(url: str, threads: int, connections: int, duration: str) -> str:
    """Run wrk benchmark via Docker and return raw output."""
    result = subprocess.run(
        ["docker", "compose", "run", "--rm", "wrk",
         f"-t{threads}", f"-c{connections}", f"-d{duration}",
         "--latency", "--timeout", "10s", url],
        cwd=PROJECT_ROOT,
        capture_output=True,
        text=True,
    )
    return result.stdout + result.stderr


def run_benchmark(
    runner: str,
    scenario: str,
    timestamp: str,
    overrides: dict | None = None,
) -> Path | None:
    """Run a single benchmark scenario against a runner. Returns log path."""
    cfg = SCENARIOS.get(scenario)
    if not cfg:
        print(f"{C_RED}Unknown scenario: {scenario}{C_RESET}")
        return None

    overrides = overrides or {}
    threads = overrides.get("threads", cfg["threads"])
    connections = overrides.get("connections", cfg["connections"])
    duration = overrides.get("duration", cfg["duration"])

    base_url = RUNNER_INTERNAL.get(runner)
    if not base_url:
        print(f"{C_RED}Unknown runner: {runner}{C_RESET}")
        return None

    url = f"{base_url}{cfg['path']}"
    print(f"  {C_BLUE}{runner}{C_RESET} x {scenario}: "
          f"t={threads} c={connections} d={duration}")

    # Warmup phase
    print(f"    warmup...", end="", flush=True)
    run_wrk(url, threads, connections, "10s")
    print(f" done. benchmarking... ", end="", flush=True)

    output = run_wrk(url, threads, connections, duration)

    # Save log
    RESULTS_DIR.mkdir(parents=True, exist_ok=True)
    log_path = RESULTS_DIR / f"{runner}_{scenario}_{timestamp}.log"
    log_path.write_text(output)

    # Extract RPS for quick feedback
    m = re.search(r"Requests/sec:\s+([\d.]+)", output)
    rps = m.group(1) if m else "?"
    print(f"{C_GREEN}{rps} req/s{C_RESET}")

    # Error threshold validation
    _check_error_threshold(output)

    return log_path


def _parse_quick_stats(output: str) -> dict:
    """Extract summary stats from wrk output."""
    stats: dict = {}
    m = re.search(r"Requests/sec:\s+([\d.]+)", output)
    stats["rps"] = m.group(1) if m else "0"

    m = re.search(r"Latency\s+([\d.]+\w+)", output)
    stats["avg_latency"] = m.group(1) if m else "0ms"

    m = re.search(r"Transfer/sec:\s+([\d.]+\w+)", output)
    stats["transfer_per_sec"] = m.group(1) if m else "0MB"

    # Parse percentiles from wrk latency distribution
    for pct, key in [("50", "p50_ms"), ("75", "p75_ms"), ("90", "p90_ms"), ("99", "p99_ms")]:
        m = re.search(rf"\s+{pct}%\s+([\d.]+)(us|ms|s)\b", output)
        if m:
            val = float(m.group(1))
            unit = m.group(2)
            if unit == "us":
                val /= 1000.0
            elif unit == "s":
                val *= 1000.0
            stats[key] = f"{val:.3f}"

    # Parse error counts
    m = re.search(r"Socket errors:.*?connect\s+(\d+),\s*read\s+(\d+),\s*write\s+(\d+),\s*timeout\s+(\d+)", output)
    if m:
        stats["socket_errors"] = str(int(m.group(1)) + int(m.group(2)) + int(m.group(3)) + int(m.group(4)))

    m = re.search(r"Non-2xx or 3xx responses:\s+(\d+)", output)
    if m:
        stats["non_2xx"] = m.group(1)

    return stats


def _check_error_threshold(output: str) -> None:
    """Warn if error rate exceeds 0.1%."""
    total_m = re.search(r"(\d+)\s+requests in", output)
    if not total_m:
        return
    total = int(total_m.group(1))
    if total == 0:
        return

    errors = 0
    m = re.search(r"Socket errors:.*?connect\s+(\d+),\s*read\s+(\d+),\s*write\s+(\d+),\s*timeout\s+(\d+)", output)
    if m:
        errors += int(m.group(1)) + int(m.group(2)) + int(m.group(3)) + int(m.group(4))
    m = re.search(r"Non-2xx or 3xx responses:\s+(\d+)", output)
    if m:
        errors += int(m.group(1))

    rate = errors / total
    if rate > 0.001:
        print(f"    {C_YELLOW}WARNING: error rate {rate:.2%} ({errors}/{total}){C_RESET}")


def run_full_suite(
    runners: list[str] | None = None,
    scenarios: list[str] | None = None,
    overrides: dict | None = None,
    runs: int = 1,
) -> Path | None:
    """Run full benchmark suite. Returns summary JSON path."""
    base_timestamp = datetime.now().strftime("%Y%m%d_%H%M%S")

    # Detect healthy runners
    status = health_check()
    available = [r for r in (runners or list(RUNNERS.keys())) if status.get(r, False)]
    unavailable = [r for r in (runners or list(RUNNERS.keys())) if not status.get(r, False)]

    if unavailable:
        print(f"{C_YELLOW}Unavailable runners: {', '.join(unavailable)}{C_RESET}")
    if not available:
        print(f"{C_RED}No healthy runners found. Start services first.{C_RESET}")
        return None

    print(f"{C_GREEN}Active runners: {', '.join(available)}{C_RESET}")

    # Filter scenarios
    all_scenarios = list(SCENARIOS.keys())
    target_scenarios = scenarios or all_scenarios

    # Check if DB scenarios should be skipped
    db_scenarios = [s for s in target_scenarios if s.startswith("db-")]
    non_db_scenarios = [s for s in target_scenarios if not s.startswith("db-")]

    db_ok = mysql_healthy() if db_scenarios else False
    if db_scenarios and not db_ok:
        print(f"{C_YELLOW}MySQL not healthy, skipping DB scenarios{C_RESET}")
        target_scenarios = non_db_scenarios

    print(f"Scenarios: {', '.join(target_scenarios)}")
    print(f"Runs: {runs}")
    print(f"Timestamp: {base_timestamp}")
    print()

    # Collect results
    results = []
    for run_num in range(1, runs + 1):
        timestamp = f"{base_timestamp}_r{run_num}" if runs > 1 else base_timestamp
        if runs > 1:
            print(f"{C_BLUE}>>> Run {run_num}/{runs} <<<{C_RESET}\n")

        for scenario in target_scenarios:
            print(f"{C_BLUE}=== {scenario.upper()} ==={C_RESET}")
            for runner in available:
                log_path = run_benchmark(runner, scenario, timestamp, overrides)
                if log_path and log_path.exists():
                    output = log_path.read_text()
                    stats = _parse_quick_stats(output)
                    results.append({
                        "runner": runner,
                        "endpoint": scenario,
                        **stats,
                    })
            # Cooldown between scenario groups
            print(f"  cooldown 5s...")
            time.sleep(5)
            print()

    # Write summary
    if not results:
        print(f"{C_RED}No results collected{C_RESET}")
        return None

    RESULTS_DIR.mkdir(parents=True, exist_ok=True)
    summary_path = RESULTS_DIR / f"summary_{base_timestamp}.json"
    with open(summary_path, "w") as f:
        json.dump(results, f, indent=None)
        f.write("\n")

    print(f"{C_GREEN}Summary: {summary_path}{C_RESET}")
    print(f"Total benchmarks: {len(results)}")
    return summary_path
