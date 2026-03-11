"""Automated text insight generation from benchmark data."""
from __future__ import annotations

import math

import pandas as pd

from .models import Category, ENDPOINT_CATEGORIES, RunnerScore


def generate_insights(df: pd.DataFrame, scores: list[RunnerScore]) -> list[str]:
    """Generate key insights from benchmark data and scores."""
    if df.empty:
        return ["No benchmark data available."]

    insights = []

    # Latest run only
    latest_ts = df["timestamp"].max()
    latest = df[df["timestamp"] == latest_ts]

    # Overall winner
    if scores:
        winner = scores[0]
        insights.append(
            f"Overall winner: **{winner.runner}** with a composite score of "
            f"{winner.overall_score:.2f}/1.00 (rank #{winner.rank})"
        )

    # Best per category
    for cat in sorted({cat for s in scores for cat in s.category_scores}):
        best = max(scores, key=lambda s: s.category_scores.get(cat, 0))
        val = best.category_scores.get(cat, 0)
        insights.append(
            f"Best in **{cat}**: {best.runner} ({val:.2f})"
        )

    # Highest RPS endpoint
    if not latest.empty:
        best_row = latest.loc[latest["rps"].idxmax()]
        insights.append(
            f"Peak throughput: **{best_row['runner']}** on `{best_row['endpoint']}` "
            f"at {best_row['rps']:,.0f} req/s"
        )

    # Lowest latency
    if not latest.empty:
        valid = latest[latest["avg_latency_ms"] > 0]
        if not valid.empty:
            best_lat = valid.loc[valid["avg_latency_ms"].idxmin()]
            insights.append(
                f"Lowest latency: **{best_lat['runner']}** on `{best_lat['endpoint']}` "
                f"at {best_lat['avg_latency_ms']:.2f}ms"
            )

    # Performance gaps
    for endpoint in latest["endpoint"].unique():
        ep_data = latest[latest["endpoint"] == endpoint]
        if len(ep_data) < 2:
            continue
        max_rps = ep_data["rps"].max()
        min_rps = ep_data["rps"].min()
        if min_rps > 0 and max_rps / min_rps > 5:
            best = ep_data.loc[ep_data["rps"].idxmax(), "runner"]
            worst = ep_data.loc[ep_data["rps"].idxmin(), "runner"]
            ratio = max_rps / min_rps
            insights.append(
                f"Large gap on `{endpoint}`: {best} is **{ratio:.1f}x** faster than {worst}"
            )

    # Zero/near-zero latency warnings
    zero_lat = latest[latest["avg_latency_ms"] == 0]
    if not zero_lat.empty:
        cases = [f"{r['runner']}/{r['endpoint']}" for _, r in zero_lat.iterrows()]
        insights.append(
            f"Zero latency reported (likely measurement artifact): {', '.join(cases)}"
        )

    # Socket errors / non-2xx
    if "socket_errors" in latest.columns:
        error_rows = latest[latest["socket_errors"] > 0]
        if not error_rows.empty:
            cases = [f"{r['runner']}/{r['endpoint']} ({int(r['socket_errors'])} errors)"
                     for _, r in error_rows.iterrows()]
            insights.append(f"Socket errors detected: {', '.join(cases)}")

    if "non_2xx" in latest.columns:
        non2xx = latest[latest["non_2xx"] > 0]
        if not non2xx.empty:
            cases = [f"{r['runner']}/{r['endpoint']} ({int(r['non_2xx'])})"
                     for _, r in non2xx.iterrows()]
            insights.append(f"Non-2xx responses: {', '.join(cases)}")

    return insights


def generate_run_comparison_insights(stats_df: pd.DataFrame) -> list[str]:
    """Generate insights from multi-run statistical analysis."""
    if stats_df.empty:
        return ["Only one benchmark run available. Run benchmarks multiple times for trend analysis."]

    insights = []
    run_count = stats_df["run_count"].max()
    insights.append(f"Analysis based on **{run_count}** benchmark runs")

    # Most consistent runner (lowest avg CV)
    cv_by_runner = stats_df.groupby("runner")["rps_cv"].mean()
    most_consistent = cv_by_runner.idxmin()
    insights.append(
        f"Most consistent: **{most_consistent}** (avg CV: {cv_by_runner[most_consistent]:.1f}%)"
    )

    # Most variable
    most_variable = cv_by_runner.idxmax()
    if cv_by_runner[most_variable] > 10:
        insights.append(
            f"Most variable: **{most_variable}** (avg CV: {cv_by_runner[most_variable]:.1f}%) — "
            "results may not be reliable"
        )

    # High variance endpoints
    high_var = stats_df[stats_df["rps_cv"] > 15]
    if not high_var.empty:
        cases = [f"{r['runner']}/{r['endpoint']} (CV={r['rps_cv']:.1f}%)"
                 for _, r in high_var.iterrows()]
        insights.append(f"High variance: {', '.join(cases[:5])}")

    return insights
