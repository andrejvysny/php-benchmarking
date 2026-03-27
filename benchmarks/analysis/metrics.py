"""DataFrame builder, normalization, scoring, and statistical analysis."""
from __future__ import annotations

import math
from typing import Optional

import numpy as np
import pandas as pd

from .models import (
    BenchmarkRun,
    Category,
    ENDPOINT_CATEGORIES,
    KNOWN_RUNNERS,
    RunnerScore,
)

# Scoring weights by category
DEFAULT_WEIGHTS: dict[str, float] = {
    Category.COMPUTE.value: 0.30,
    Category.IO.value: 0.15,
    Category.API.value: 0.25,
    Category.DATABASE.value: 0.30,
}

# Within each endpoint: rps weight, latency weight, consistency weight
RPS_WEIGHT = 0.5
LATENCY_WEIGHT = 0.3
CONSISTENCY_WEIGHT = 0.2


def build_dataframe(runs: list[BenchmarkRun]) -> pd.DataFrame:
    """Build a DataFrame from benchmark runs with all metrics."""
    rows = []
    for run in runs:
        for rec in run.summary:
            row = {
                "timestamp": run.timestamp,
                "timestamp_str": run.timestamp_str,
                "runner": rec.runner,
                "endpoint": rec.endpoint,
                "category": ENDPOINT_CATEGORIES.get(rec.endpoint, Category.COMPUTE).value,
                "rps": rec.rps,
                "avg_latency_ms": rec.avg_latency_ms,
                "transfer_per_sec_mb": rec.transfer_per_sec_mb,
            }
            # Merge wrk detail if available
            detail = next(
                (d for d in run.details
                 if d.runner == rec.runner and d.endpoint == rec.endpoint),
                None,
            )
            if detail:
                row.update({
                    "latency_stdev_ms": detail.latency_stdev_ms,
                    "latency_max_ms": detail.latency_max_ms,
                    "latency_stdev_pct": detail.latency_stdev_pct,
                    "rps_stdev": detail.rps_stdev,
                    "p50_ms": detail.percentiles.get("p50", math.nan),
                    "p75_ms": detail.percentiles.get("p75", math.nan),
                    "p90_ms": detail.percentiles.get("p90", math.nan),
                    "p99_ms": detail.percentiles.get("p99", math.nan),
                    "total_requests": detail.total_requests,
                    "threads": detail.threads,
                    "connections": detail.connections,
                    "socket_errors": sum(detail.socket_errors.values()),
                    "non_2xx": detail.non_2xx,
                })
            rows.append(row)

    df = pd.DataFrame(rows)
    if df.empty:
        return df

    # Ensure numeric types
    numeric_cols = [
        "rps", "avg_latency_ms", "transfer_per_sec_mb",
        "latency_stdev_ms", "latency_max_ms", "latency_stdev_pct",
        "rps_stdev", "p50_ms", "p75_ms", "p90_ms", "p99_ms",
        "total_requests", "threads", "connections", "socket_errors", "non_2xx",
    ]
    for col in numeric_cols:
        if col in df.columns:
            df[col] = pd.to_numeric(df[col], errors="coerce")

    return df


def normalize_metric(
    series: pd.Series,
    higher_is_better: bool = True,
) -> pd.Series:
    """Min-max normalize a series to 0-1 range."""
    min_val = series.min()
    max_val = series.max()
    if max_val == min_val:
        return pd.Series(0.5, index=series.index)
    if higher_is_better:
        return (series - min_val) / (max_val - min_val)
    else:
        return (max_val - series) / (max_val - min_val)


def compute_runner_scores(
    df: pd.DataFrame,
    weights: dict[str, float] | None = None,
) -> list[RunnerScore]:
    """Compute composite scores for each runner across all categories."""
    if df.empty:
        return []

    weights = weights or DEFAULT_WEIGHTS

    # Use latest run if multiple
    latest_ts = df["timestamp"].max()
    latest = df[df["timestamp"] == latest_ts].copy()

    scores: dict[str, RunnerScore] = {
        r: RunnerScore(runner=r) for r in latest["runner"].unique()
    }

    # Score per endpoint
    for endpoint, group in latest.groupby("endpoint"):
        if len(group) < 2:
            continue

        cat = ENDPOINT_CATEGORIES.get(str(endpoint), Category.COMPUTE).value
        norm_rps = normalize_metric(group["rps"], higher_is_better=True)
        norm_lat = normalize_metric(group["avg_latency_ms"], higher_is_better=False)

        # Consistency: lower stdev is better
        if "rps_stdev" in group.columns and group["rps_stdev"].notna().any():
            norm_consist = normalize_metric(
                group["rps_stdev"].fillna(group["rps_stdev"].max()),
                higher_is_better=False,
            )
        else:
            norm_consist = pd.Series(0.5, index=group.index)

        endpoint_score = (
            norm_rps * RPS_WEIGHT
            + norm_lat * LATENCY_WEIGHT
            + norm_consist * CONSISTENCY_WEIGHT
        )

        for idx, row in group.iterrows():
            runner = row["runner"]
            s = endpoint_score.loc[idx]
            if cat not in scores[runner].category_scores:
                scores[runner].category_scores[cat] = []
            scores[runner].category_scores[cat].append(s)

    # Average category scores, then weighted overall
    for score in scores.values():
        cat_avgs = {}
        for cat, vals in score.category_scores.items():
            cat_avgs[cat] = sum(vals) / len(vals) if vals else 0.0
        score.category_scores = cat_avgs

        total_weight = sum(weights.get(cat, 0) for cat in cat_avgs)
        if total_weight > 0:
            score.overall_score = sum(
                cat_avgs[cat] * weights.get(cat, 0)
                for cat in cat_avgs
            ) / total_weight
        else:
            score.overall_score = sum(cat_avgs.values()) / max(len(cat_avgs), 1)

    return rank_runners(list(scores.values()))


def rank_runners(scores: list[RunnerScore]) -> list[RunnerScore]:
    """Rank runners by overall score (descending)."""
    scores.sort(key=lambda s: s.overall_score, reverse=True)
    for i, s in enumerate(scores):
        s.rank = i + 1
    return scores


def compute_stats_across_runs(df: pd.DataFrame) -> pd.DataFrame:
    """Compute mean, std, min, max, CI across multiple runs per runner+endpoint."""
    if df.empty or df["timestamp_str"].nunique() < 2:
        return pd.DataFrame()

    stats = df.groupby(["runner", "endpoint"]).agg(
        rps_mean=("rps", "mean"),
        rps_std=("rps", "std"),
        rps_min=("rps", "min"),
        rps_max=("rps", "max"),
        rps_count=("rps", "count"),
        latency_mean=("avg_latency_ms", "mean"),
        latency_std=("avg_latency_ms", "std"),
        run_count=("timestamp_str", "nunique"),
    ).reset_index()

    # 95% CI = mean ± 1.96 * std / sqrt(n)
    stats["rps_ci95"] = 1.96 * stats["rps_std"] / np.sqrt(stats["rps_count"])
    stats["latency_ci95"] = 1.96 * stats["latency_std"] / np.sqrt(stats["rps_count"])
    stats["rps_cv"] = (stats["rps_std"] / stats["rps_mean"] * 100).fillna(0)

    return stats


def compute_category_summary(df: pd.DataFrame) -> pd.DataFrame:
    """Aggregate metrics by runner and category."""
    if df.empty:
        return pd.DataFrame()

    latest_ts = df["timestamp"].max()
    latest = df[df["timestamp"] == latest_ts].copy()

    summary = latest.groupby(["runner", "category"]).agg(
        avg_rps=("rps", "mean"),
        total_rps=("rps", "sum"),
        avg_latency=("avg_latency_ms", "mean"),
        endpoint_count=("endpoint", "count"),
    ).reset_index()

    return summary


def get_latest_df(df: pd.DataFrame) -> pd.DataFrame:
    """Filter DataFrame to latest run only."""
    if df.empty:
        return df
    latest_ts = df["timestamp"].max()
    return df[df["timestamp"] == latest_ts].copy()


def compute_pairwise_significance(
    df: pd.DataFrame,
    metric: str = "rps",
    alpha: float = 0.05,
) -> pd.DataFrame:
    """Mann-Whitney U test between each pair of runners per endpoint.

    Applies Bonferroni correction for multiple comparisons.
    Returns DataFrame with: endpoint, runner_a, runner_b, u_stat, p_value, significant.
    """
    from scipy import stats as scipy_stats

    if df.empty or df["timestamp_str"].nunique() < 2:
        return pd.DataFrame()

    results = []
    runners = sorted(df["runner"].unique())
    n_comparisons = len(runners) * (len(runners) - 1) // 2
    corrected_alpha = alpha / max(n_comparisons, 1)

    for endpoint, group in df.groupby("endpoint"):
        for i, ra in enumerate(runners):
            for rb in runners[i + 1:]:
                vals_a = group[group["runner"] == ra][metric].dropna()
                vals_b = group[group["runner"] == rb][metric].dropna()
                if len(vals_a) < 2 or len(vals_b) < 2:
                    continue
                u_stat, p_val = scipy_stats.mannwhitneyu(vals_a, vals_b, alternative="two-sided")
                results.append({
                    "endpoint": endpoint,
                    "runner_a": ra,
                    "runner_b": rb,
                    "u_stat": u_stat,
                    "p_value": p_val,
                    "significant": p_val < corrected_alpha,
                    "corrected_alpha": corrected_alpha,
                })

    return pd.DataFrame(results)
