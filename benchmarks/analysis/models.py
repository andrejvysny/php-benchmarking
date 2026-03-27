"""Data models for benchmark results."""
from __future__ import annotations

from dataclasses import dataclass, field
from datetime import datetime
from enum import Enum


class Category(Enum):
    COMPUTE = "compute"
    IO = "io"
    API = "api"
    DATABASE = "database"


ENDPOINT_CATEGORIES: dict[str, Category] = {
    "cpu": Category.COMPUTE,
    "memory": Category.COMPUTE,
    "mixed": Category.COMPUTE,
    "concurrent": Category.COMPUTE,
    "io": Category.IO,
    "streaming": Category.IO,
    "json": Category.API,
    "api-users": Category.API,
    "api-feed": Category.API,
    "api-search": Category.API,
    "db-simple": Category.DATABASE,
    "db-medium": Category.DATABASE,
    "db-complex": Category.DATABASE,
    "db-read-heavy": Category.DATABASE,
    "db-write-heavy": Category.DATABASE,
}

KNOWN_ENDPOINTS = list(ENDPOINT_CATEGORIES.keys())

KNOWN_RUNNERS = [
    "frankenphp",
    "frankenphp-worker",
    "phpfpm-nginx",
    "roadrunner",
    "openswoole",
    "reactphp",
]


@dataclass
class SummaryRecord:
    runner: str
    endpoint: str
    rps: float
    avg_latency_ms: float
    transfer_per_sec_mb: float


@dataclass
class WrkDetail:
    runner: str
    endpoint: str
    timestamp: str
    threads: int
    connections: int
    latency_avg_ms: float
    latency_stdev_ms: float
    latency_max_ms: float
    latency_stdev_pct: float
    rps_avg: float
    rps_stdev: float
    rps_max: float
    rps_stdev_pct: float
    percentiles: dict[str, float] = field(default_factory=dict)
    total_requests: int = 0
    total_transfer_mb: float = 0.0
    duration_s: float = 0.0
    socket_errors: dict[str, int] = field(default_factory=dict)
    non_2xx: int = 0


@dataclass
class BenchmarkRun:
    timestamp: datetime
    timestamp_str: str
    summary: list[SummaryRecord] = field(default_factory=list)
    details: list[WrkDetail] = field(default_factory=list)


@dataclass
class RunnerScore:
    runner: str
    category_scores: dict[str, float] = field(default_factory=dict)
    overall_score: float = 0.0
    rank: int = 0
