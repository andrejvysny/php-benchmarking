"""Parse benchmark results: summary JSON + wrk log files."""
from __future__ import annotations

import json
import math
import re
from datetime import datetime
from pathlib import Path

from .models import (
    BenchmarkRun,
    KNOWN_ENDPOINTS,
    SummaryRecord,
    WrkDetail,
)

RESULTS_DIR = Path(__file__).resolve().parent.parent / "results"


# --- Unit converters ---

def parse_latency_to_ms(value: str) -> float:
    """Convert wrk latency string to milliseconds. Handles us, ms, s, m, 0.00us, nan."""
    if not value or value == "0.00us":
        return 0.0
    value = value.strip()
    match = re.match(r"^([\d.]+)(us|ms|s|m)$", value, re.IGNORECASE)
    if not match:
        try:
            return float(value)
        except ValueError:
            return math.nan
    num, unit = float(match.group(1)), match.group(2).lower()
    if unit == "us":
        return num / 1000.0
    if unit == "ms":
        return num
    if unit == "s":
        return num * 1000.0
    if unit == "m":
        return num * 60000.0
    return num


def parse_transfer_to_mb(value: str) -> float:
    """Convert transfer string (e.g. '5.61MB', '708.55KB', '1.2GB') to MB."""
    if not value:
        return 0.0
    value = value.strip()
    match = re.match(r"^([\d.]+)(B|KB|MB|GB|TB)$", value, re.IGNORECASE)
    if not match:
        try:
            return float(value)
        except ValueError:
            return 0.0
    num, unit = float(match.group(1)), match.group(2).upper()
    factors = {"B": 1 / 1048576, "KB": 1 / 1024, "MB": 1, "GB": 1024, "TB": 1048576}
    return num * factors.get(unit, 1)


def parse_rps_value(value: str) -> float:
    """Parse RPS value, handling 'k' suffix (e.g. '0.95k' -> 950)."""
    if not value:
        return 0.0
    value = value.strip()
    if value.lower().endswith("k"):
        return float(value[:-1]) * 1000
    return float(value)


def parse_stdev_pct(value: str) -> float:
    """Parse stdev percentage like '83.71%' or 'nan%'."""
    if not value:
        return math.nan
    value = value.strip().rstrip("%")
    if value.lower() == "nan":
        return math.nan
    try:
        return float(value)
    except ValueError:
        return math.nan


# --- Summary JSON parser ---

def load_summary(path: Path) -> list[SummaryRecord]:
    """Load summary JSON file into SummaryRecord list."""
    with open(path) as f:
        data = json.load(f)
    records = []
    for item in data:
        records.append(SummaryRecord(
            runner=item["runner"],
            endpoint=item["endpoint"],
            rps=float(item.get("rps", 0)),
            avg_latency_ms=parse_latency_to_ms(item.get("avg_latency", "0ms")),
            transfer_per_sec_mb=parse_transfer_to_mb(item.get("transfer_per_sec", "0MB")),
        ))
    return records


# --- wrk log parser ---

def parse_wrk_log(path: Path) -> WrkDetail | None:
    """Parse a single wrk log file into WrkDetail."""
    try:
        text = path.read_text()
    except (OSError, UnicodeDecodeError):
        return None

    if not text.strip():
        return None

    # Extract runner and endpoint from filename: {runner}_{endpoint}_{timestamp}.log
    stem = path.stem  # e.g. "frankenphp_cpu_20260311_203110"
    parts = stem.split("_")
    # Find timestamp parts (8 digits + 6 digits at end)
    ts_str = ""
    endpoint_parts = []
    runner_parts = []
    # Timestamp is always last two parts: YYYYMMDD_HHMMSS
    if len(parts) >= 3 and re.match(r"^\d{8}$", parts[-2]) and re.match(r"^\d{6}$", parts[-1]):
        ts_str = f"{parts[-2]}_{parts[-1]}"
        name_parts = parts[:-2]
    else:
        name_parts = parts

    # Split name_parts into runner and endpoint using known endpoints
    # Try longest endpoint match first
    matched = False
    for ep in sorted(KNOWN_ENDPOINTS, key=len, reverse=True):
        ep_parts = ep.split("-")
        ep_len = len(ep_parts)
        if len(name_parts) >= ep_len + 1:
            candidate = "-".join(name_parts[-ep_len:])
            if candidate == ep:
                runner = "-".join(name_parts[:-ep_len])
                endpoint = ep
                matched = True
                break
    if not matched:
        # Fallback: first part is runner, rest is endpoint
        runner = name_parts[0] if name_parts else "unknown"
        endpoint = "-".join(name_parts[1:]) if len(name_parts) > 1 else "unknown"

    # Parse header: "Running Xs test @ URL\n  N threads and M connections"
    threads, connections = 4, 100
    m = re.search(r"(\d+)\s+threads?\s+and\s+(\d+)\s+connections?", text)
    if m:
        threads, connections = int(m.group(1)), int(m.group(2))

    # Thread Stats line: Latency AVG STDEV MAX +/-STDEV
    lat_avg = lat_stdev = lat_max = 0.0
    lat_stdev_pct = math.nan
    m = re.search(r"Latency\s+([\d.]+\w+)\s+([\d.]+\w+)\s+([\d.]+\w+)\s+([\d.nan]+%?)", text)
    if m:
        lat_avg = parse_latency_to_ms(m.group(1))
        lat_stdev = parse_latency_to_ms(m.group(2))
        lat_max = parse_latency_to_ms(m.group(3))
        lat_stdev_pct = parse_stdev_pct(m.group(4))

    # Req/Sec line
    rps_avg = rps_stdev = rps_max = 0.0
    rps_stdev_pct = math.nan
    m = re.search(r"Req/Sec\s+([\d.]+k?)\s+([\d.]+k?)\s+([\d.]+k?)\s+([\d.nan]+%?)", text)
    if m:
        rps_avg = parse_rps_value(m.group(1))
        rps_stdev = parse_rps_value(m.group(2))
        rps_max = parse_rps_value(m.group(3))
        rps_stdev_pct = parse_stdev_pct(m.group(4))

    # Latency Distribution percentiles
    percentiles: dict[str, float] = {}
    for m in re.finditer(r"(\d+)%\s+([\d.]+\w+)", text):
        pct = m.group(1)
        val = parse_latency_to_ms(m.group(2))
        percentiles[f"p{pct}"] = val

    # Total requests and transfer
    total_requests = 0
    total_transfer_mb = 0.0
    duration_s = 0.0
    m = re.search(r"(\d+)\s+requests?\s+in\s+([\d.]+)(\w+),\s+([\d.]+)(\w+)\s+read", text)
    if m:
        total_requests = int(m.group(1))
        dur_val, dur_unit = float(m.group(2)), m.group(3).lower()
        if dur_unit == "s":
            duration_s = dur_val
        elif dur_unit == "m":
            duration_s = dur_val * 60
        total_transfer_mb = parse_transfer_to_mb(m.group(4) + m.group(5))

    # Socket errors
    socket_errors: dict[str, int] = {}
    m = re.search(r"Socket errors:\s*connect\s+(\d+),\s*read\s+(\d+),\s*write\s+(\d+),\s*timeout\s+(\d+)", text)
    if m:
        socket_errors = {
            "connect": int(m.group(1)),
            "read": int(m.group(2)),
            "write": int(m.group(3)),
            "timeout": int(m.group(4)),
        }

    # Non-2xx
    non_2xx = 0
    m = re.search(r"Non-2xx or 3xx responses:\s*(\d+)", text)
    if m:
        non_2xx = int(m.group(1))

    return WrkDetail(
        runner=runner,
        endpoint=endpoint,
        timestamp=ts_str,
        threads=threads,
        connections=connections,
        latency_avg_ms=lat_avg,
        latency_stdev_ms=lat_stdev,
        latency_max_ms=lat_max,
        latency_stdev_pct=lat_stdev_pct,
        rps_avg=rps_avg,
        rps_stdev=rps_stdev,
        rps_max=rps_max,
        rps_stdev_pct=rps_stdev_pct,
        percentiles=percentiles,
        total_requests=total_requests,
        total_transfer_mb=total_transfer_mb,
        duration_s=duration_s,
        socket_errors=socket_errors,
        non_2xx=non_2xx,
    )


# --- Run discovery ---

def discover_runs(results_dir: Path | None = None) -> list[BenchmarkRun]:
    """Discover all benchmark runs from results directory."""
    results_dir = results_dir or RESULTS_DIR
    if not results_dir.exists():
        return []

    # Find all summary files
    summaries = sorted(results_dir.glob("summary_*.json"))
    runs = []
    for summary_path in summaries:
        # Extract timestamp from filename: summary_YYYYMMDD_HHMMSS.json
        m = re.search(r"summary_(\d{8}_\d{6})\.json", summary_path.name)
        if not m:
            continue
        ts_str = m.group(1)
        try:
            ts = datetime.strptime(ts_str, "%Y%m%d_%H%M%S")
        except ValueError:
            continue

        records = load_summary(summary_path)

        # Find matching wrk logs
        details = []
        for log_path in results_dir.glob(f"*_{ts_str}.log"):
            detail = parse_wrk_log(log_path)
            if detail:
                details.append(detail)

        runs.append(BenchmarkRun(
            timestamp=ts,
            timestamp_str=ts_str,
            summary=records,
            details=details,
        ))

    runs.sort(key=lambda r: r.timestamp)
    return runs
