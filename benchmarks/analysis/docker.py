"""Docker compose operations wrapper."""
from __future__ import annotations

import subprocess
import sys
import time
import urllib.request
import urllib.error
import json
from pathlib import Path

PROJECT_ROOT = Path(__file__).resolve().parent.parent.parent

RUNNERS = {
    "frankenphp": {"port": 8081, "health": "http://localhost:8081/health"},
    "phpfpm-nginx": {"port": 8082, "health": "http://localhost:8082/health"},
    "roadrunner": {"port": 8083, "health": "http://localhost:8083/health"},
    "openswoole": {"port": 8084, "health": "http://localhost:8084/health"},
    "reactphp": {"port": 8085, "health": "http://localhost:8085/health"},
    "frankenphp-worker": {"port": 8086, "health": "http://localhost:8086/health"},
}

CONTAINER_NAMES = {
    "frankenphp": "frankenphp",
    "frankenphp-worker": "frankenphp-worker",
    "phpfpm-nginx": "phpfpm-nginx",
    "phpfpm": "phpfpm-nginx",
    "roadrunner": "roadrunner",
    "openswoole": "openswoole",
    "reactphp": "reactphp",
    "mysql": "mysql",
}


def compose(*args: str, capture: bool = False, check: bool = True) -> subprocess.CompletedProcess:
    cmd = ["docker", "compose", *args]
    return subprocess.run(
        cmd,
        cwd=PROJECT_ROOT,
        capture_output=capture,
        text=True,
        check=check,
    )


def build(no_cache: bool = True) -> None:
    args = ["build"]
    if no_cache:
        args.append("--no-cache")
    print("\033[0;34mBuilding all Docker images...\033[0m")
    compose(*args)
    print("\033[0;32mBuild complete\033[0m")


def up() -> None:
    print("\033[0;34mStarting all services...\033[0m")
    compose("up", "-d")
    print("\033[0;32mServices started\033[0m")


def down() -> None:
    print("\033[0;34mStopping all services...\033[0m")
    compose("down")
    print("\033[0;32mServices stopped\033[0m")


def ps() -> str:
    result = compose("ps", capture=True, check=False)
    return result.stdout


def health_check() -> dict[str, bool]:
    status = {}
    for name, info in RUNNERS.items():
        try:
            req = urllib.request.Request(info["health"], method="GET")
            with urllib.request.urlopen(req, timeout=5) as resp:
                status[name] = resp.status == 200
        except (urllib.error.URLError, OSError, TimeoutError):
            status[name] = False
    return status


def mysql_healthy() -> bool:
    result = compose(
        "exec", "-T", "mysql",
        "mysqladmin", "ping", "-ubenchmark_user", "-pbenchmark_pass",
        capture=True, check=False,
    )
    return result.returncode == 0


def wait_for_services(timeout: int = 60) -> dict[str, bool]:
    print(f"\033[0;34mWaiting for services (timeout {timeout}s)...\033[0m")
    start = time.time()
    last_status = {}
    while time.time() - start < timeout:
        last_status = health_check()
        healthy = sum(1 for v in last_status.values() if v)
        total = len(last_status)
        if healthy == total:
            print(f"\033[0;32mAll {total} runners healthy\033[0m")
            return last_status
        time.sleep(2)
    print(f"\033[1;33mTimeout: {sum(v for v in last_status.values() if v)}/{len(last_status)} runners healthy\033[0m")
    for name, ok in last_status.items():
        sym = "\033[0;32mOK\033[0m" if ok else "\033[0;31mFAIL\033[0m"
        print(f"  {name}: {sym}")
    return last_status


def print_health() -> None:
    status = health_check()
    for name, info in RUNNERS.items():
        ok = status.get(name, False)
        port = info["port"]
        if ok:
            try:
                req = urllib.request.Request(info["health"])
                with urllib.request.urlopen(req, timeout=5) as resp:
                    data = json.loads(resp.read())
                print(f"\033[0;32m{name} ({port}): OK\033[0m")
                for k, v in data.items():
                    print(f"  {k}: {v}")
            except Exception:
                print(f"\033[0;32m{name} ({port}): OK\033[0m")
        else:
            print(f"\033[1;33m{name} ({port}): Not ready\033[0m")
        print()

    # MySQL
    if mysql_healthy():
        print("\033[0;32mMySQL: OK\033[0m")
    else:
        print("\033[1;33mMySQL: Not ready\033[0m")


def print_status() -> None:
    print(ps())
    print()
    print_health()


def shell(runner: str) -> None:
    svc = CONTAINER_NAMES.get(runner)
    if not svc:
        print(f"Unknown runner: {runner}. Available: {', '.join(CONTAINER_NAMES.keys())}")
        sys.exit(1)
    compose("exec", svc, "sh")


def logs(service: str | None = None) -> None:
    args = ["logs", "-f"]
    if service:
        args.append(service)
    compose(*args)


def install_deps() -> None:
    print("\033[0;34mInstalling PHP dependencies...\033[0m")
    subprocess.run(
        ["docker", "run", "--rm", "-v", f"{PROJECT_ROOT}:/app", "-w", "/app",
         "composer:latest", "install", "--ignore-platform-reqs"],
        cwd=PROJECT_ROOT,
        check=True,
    )
    print("\033[0;32mDependencies installed\033[0m")


def seed_database(fresh: bool = False) -> None:
    cmd = [
        "docker", "run", "--rm",
        "-v", f"{PROJECT_ROOT}:/app", "-w", "/app",
        "--network", "php_bench_network",
        "php-bench-reactphp:latest",
        "php", "benchmarks/scripts/seed_database.php",
    ]
    if fresh:
        cmd.append("--fresh")
        print("\033[0;34mFresh seeding database (truncate + seed)...\033[0m")
    else:
        print("\033[0;34mSeeding database...\033[0m")
    subprocess.run(cmd, cwd=PROJECT_ROOT, check=True)
    print("\033[0;32mSeeding complete\033[0m")


def db_stats() -> None:
    compose(
        "exec", "-T", "mysql",
        "mysql", "-ubenchmark_user", "-pbenchmark_pass", "benchmark_db",
        "-e",
        "SELECT table_name, table_rows, "
        "ROUND((data_length + index_length) / 1024 / 1024, 2) AS size_mb "
        "FROM information_schema.tables "
        "WHERE table_schema = 'benchmark_db' "
        "ORDER BY table_rows DESC;",
    )


def db_health() -> None:
    try:
        req = urllib.request.Request("http://localhost:8081/database/health")
        with urllib.request.urlopen(req, timeout=5) as resp:
            data = json.loads(resp.read())
            print(json.dumps(data, indent=2))
    except Exception as e:
        print(f"\033[1;33mDatabase health check failed: {e}\033[0m")


def clean() -> None:
    print("\033[0;34mCleaning up...\033[0m")
    compose("down", "-v", "--rmi", "local", check=False)
    results_dir = PROJECT_ROOT / "benchmarks" / "results"
    for pattern in ("*.log", "*.json", "*.csv"):
        for f in results_dir.glob(pattern):
            if f.name != ".gitkeep":
                f.unlink()
    print("\033[0;32mCleanup complete\033[0m")
