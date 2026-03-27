"""CLI command dispatcher for PHP Runtime Benchmarking Framework."""
from __future__ import annotations

import argparse
import json
import sys
from pathlib import Path

from . import docker
from .parsers import RESULTS_DIR


def cmd_setup(args: argparse.Namespace) -> None:
    docker.build(no_cache=True)
    docker.up()
    docker.install_deps()
    docker.wait_for_services(timeout=60)
    docker.print_health()


def cmd_up(args: argparse.Namespace) -> None:
    docker.up()
    docker.wait_for_services(timeout=30)


def cmd_down(args: argparse.Namespace) -> None:
    docker.down()


def cmd_restart(args: argparse.Namespace) -> None:
    docker.down()
    docker.up()
    docker.wait_for_services(timeout=30)


def cmd_status(args: argparse.Namespace) -> None:
    docker.print_status()


def cmd_health(args: argparse.Namespace) -> None:
    docker.print_health()


def cmd_test(args: argparse.Namespace) -> None:
    import urllib.request
    import urllib.error

    for name, info in docker.RUNNERS.items():
        url = f"http://localhost:{info['port']}/json"
        print(f"{name} (/json): ", end="", flush=True)
        try:
            req = urllib.request.Request(url)
            with urllib.request.urlopen(req, timeout=5) as resp:
                data = json.loads(resp.read())
                print(f"\033[0;32m{data.get('endpoint', 'OK')}\033[0m")
        except Exception:
            print("\033[0;31mFailed\033[0m")


def cmd_install(args: argparse.Namespace) -> None:
    docker.install_deps()


def cmd_build(args: argparse.Namespace) -> None:
    docker.build(no_cache=not args.cache)


def cmd_seed(args: argparse.Namespace) -> None:
    docker.seed_database(fresh=args.fresh)


def cmd_db_stats(args: argparse.Namespace) -> None:
    docker.db_stats()


def cmd_db_health(args: argparse.Namespace) -> None:
    docker.db_health()


def cmd_bench(args: argparse.Namespace) -> None:
    from .runner import run_full_suite

    runners = args.runners.split(",") if args.runners else None
    scenarios = args.scenarios.split(",") if args.scenarios else None
    overrides = {}
    if args.duration:
        overrides["duration"] = args.duration
    if args.connections:
        overrides["connections"] = args.connections
    if args.threads:
        overrides["threads"] = args.threads

    run_full_suite(
        runners=runners,
        scenarios=scenarios,
        overrides=overrides or None,
        runs=args.runs,
    )


def cmd_compare(args: argparse.Namespace) -> None:
    from .parsers import load_summary, discover_runs

    if args.file:
        path = Path(args.file)
    else:
        summaries = sorted(RESULTS_DIR.glob("summary_*.json"))
        if not summaries:
            print("\033[1;33mNo benchmark results found. Run './bench bench' first.\033[0m")
            return
        path = summaries[-1]

    print(f"Comparing: {path.name}\n")
    records = load_summary(path)

    # Load raw JSON for error rate data
    raw_data = {}
    try:
        import json as _json
        with open(path) as _f:
            raw_items = _json.load(_f)
        for item in raw_items:
            key = (item["runner"], item["endpoint"])
            raw_data[key] = item
    except Exception:
        pass

    has_errors = any(
        item.get("socket_errors") or item.get("non_2xx")
        for item in raw_data.values()
    )

    if args.format == "json":
        import json as _json
        data = [{"runner": r.runner, "endpoint": r.endpoint,
                 "rps": r.rps, "avg_latency_ms": r.avg_latency_ms,
                 "transfer_mb": r.transfer_per_sec_mb}
                for r in records]
        print(_json.dumps(data, indent=2))
        return

    # Table format
    endpoints = sorted(set(r.endpoint for r in records))
    runners = sorted(set(r.runner for r in records))

    for endpoint in endpoints:
        ep_records = [r for r in records if r.endpoint == endpoint]
        if not ep_records:
            continue

        best_rps = max(r.rps for r in ep_records)
        print(f"\033[0;34m=== {endpoint.upper()} ===\033[0m")
        if has_errors:
            print(f"  {'Runner':<16} {'Req/sec':>12} {'Avg Latency':>14} {'Transfer/sec':>14} {'Err%':>8}")
            print(f"  {'-'*66}")
        else:
            print(f"  {'Runner':<16} {'Req/sec':>12} {'Avg Latency':>14} {'Transfer/sec':>14}")
            print(f"  {'-'*56}")

        for r in sorted(ep_records, key=lambda x: x.rps, reverse=True):
            marker = " \033[0;32m*\033[0m" if r.rps == best_rps else "  "
            if has_errors:
                raw = raw_data.get((r.runner, endpoint), {})
                sock_err = int(raw.get("socket_errors", 0) or 0)
                non2 = int(raw.get("non_2xx", 0) or 0)
                err_pct = ""
                if sock_err or non2:
                    err_pct = f"{sock_err + non2}"
                print(f"  {r.runner:<16} {r.rps:>12,.2f} {r.avg_latency_ms:>12.2f}ms {r.transfer_per_sec_mb:>12.2f}MB {err_pct:>8}{marker}")
            else:
                print(f"  {r.runner:<16} {r.rps:>12,.2f} {r.avg_latency_ms:>12.2f}ms {r.transfer_per_sec_mb:>12.2f}MB{marker}")
        print()

    # Summary: best per endpoint
    print("\033[0;34m=== BEST PER ENDPOINT ===\033[0m")
    for endpoint in endpoints:
        ep_records = [r for r in records if r.endpoint == endpoint]
        if ep_records:
            best = max(ep_records, key=lambda r: r.rps)
            print(f"  {endpoint:<18} {best.runner:<16} {best.rps:>12,.2f} req/s")


def cmd_analyze(args: argparse.Namespace) -> None:
    from .report import generate_report

    output = Path(args.output) if args.output else None
    generate_report(output_path=output)


def cmd_notebook(args: argparse.Namespace) -> None:
    import subprocess
    nb_path = Path(__file__).parent / "benchmark_analysis.ipynb"
    if not nb_path.exists():
        print(f"\033[0;31mNotebook not found: {nb_path}\033[0m")
        sys.exit(1)

    venv_jupyter = Path(__file__).parent / "venv" / "bin" / "jupyter"
    jupyter = str(venv_jupyter) if venv_jupyter.exists() else "jupyter"

    subprocess.run([jupyter, "notebook", str(nb_path)], check=True)


def cmd_shell(args: argparse.Namespace) -> None:
    docker.shell(args.runner)


def cmd_logs(args: argparse.Namespace) -> None:
    docker.logs(args.service)


def cmd_clean(args: argparse.Namespace) -> None:
    docker.clean()


def main() -> None:
    parser = argparse.ArgumentParser(
        prog="bench",
        description="Unified CLI for PHP Runtime Benchmarking Framework",
    )
    sub = parser.add_subparsers(dest="command", help="Command to run")

    # Docker / lifecycle
    sub.add_parser("setup", help="Full setup: build + start + install + health")
    sub.add_parser("up", help="Start all services")
    sub.add_parser("down", help="Stop all services")
    sub.add_parser("restart", help="Restart all services")
    sub.add_parser("status", help="Container status + health")
    sub.add_parser("health", help="Check health of all runners + MySQL")
    sub.add_parser("test", help="Quick curl /json on all runners")

    # Build / install
    sub.add_parser("install", help="Run composer install via Docker")
    p_build = sub.add_parser("build", help="Build all Docker images")
    p_build.add_argument("--cache", action="store_true", help="Use build cache")

    # Database
    p_seed = sub.add_parser("seed", help="Seed database")
    p_seed.add_argument("--fresh", action="store_true", help="Truncate first")
    sub.add_parser("db-stats", help="Show database table statistics")
    sub.add_parser("db-health", help="Check database health endpoint")

    # Benchmarks
    p_bench = sub.add_parser("bench", help="Run benchmark suite")
    p_bench.add_argument("--runners", help="Comma-separated runner list")
    p_bench.add_argument("--scenarios", help="Comma-separated scenario list")
    p_bench.add_argument("--duration", help="Override duration (e.g. '15s')")
    p_bench.add_argument("--connections", type=int, help="Override connections")
    p_bench.add_argument("--threads", type=int, help="Override threads")
    p_bench.add_argument("--runs", type=int, default=1, help="Number of runs per scenario")

    # Analysis
    p_compare = sub.add_parser("compare", help="Compare benchmark results")
    p_compare.add_argument("file", nargs="?", help="Summary JSON file (latest if omitted)")
    p_compare.add_argument("--format", choices=["table", "json"], default="table",
                           help="Output format")

    p_analyze = sub.add_parser("analyze", help="Generate HTML report")
    p_analyze.add_argument("--output", help="Output path")

    sub.add_parser("notebook", help="Launch Jupyter notebook")

    # Misc
    p_shell = sub.add_parser("shell", help="Open shell in runner container")
    p_shell.add_argument("runner", help="Runner name")

    p_logs = sub.add_parser("logs", help="Tail logs")
    p_logs.add_argument("service", nargs="?", help="Service name (all if omitted)")

    sub.add_parser("clean", help="Remove containers, images, results")

    args = parser.parse_args()

    if not args.command:
        parser.print_help()
        sys.exit(0)

    commands = {
        "setup": cmd_setup,
        "up": cmd_up,
        "down": cmd_down,
        "restart": cmd_restart,
        "status": cmd_status,
        "health": cmd_health,
        "test": cmd_test,
        "install": cmd_install,
        "build": cmd_build,
        "seed": cmd_seed,
        "db-stats": cmd_db_stats,
        "db-health": cmd_db_health,
        "bench": cmd_bench,
        "compare": cmd_compare,
        "analyze": cmd_analyze,
        "notebook": cmd_notebook,
        "shell": cmd_shell,
        "logs": cmd_logs,
        "clean": cmd_clean,
    }

    handler = commands.get(args.command)
    if handler:
        handler(args)
    else:
        parser.print_help()
        sys.exit(1)
