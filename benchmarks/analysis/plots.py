"""Matplotlib/Seaborn chart functions for benchmark visualization."""
from __future__ import annotations

import io
import base64
import math
from typing import Optional

import matplotlib
matplotlib.use("Agg")
import matplotlib.pyplot as plt
import matplotlib.ticker as ticker
import seaborn as sns
import numpy as np
import pandas as pd

from .models import KNOWN_RUNNERS, RunnerScore, Category

# Consistent style
sns.set_theme(style="whitegrid")

RUNNER_COLORS = {
    "frankenphp": "#e74c3c",
    "phpfpm-nginx": "#3498db",
    "roadrunner": "#2ecc71",
    "openswoole": "#9b59b6",
    "reactphp": "#f39c12",
}

CATEGORY_COLORS = {
    "compute": "#e74c3c",
    "io": "#3498db",
    "api": "#2ecc71",
    "database": "#9b59b6",
}


def _get_color(runner: str) -> str:
    return RUNNER_COLORS.get(runner, "#95a5a6")


def _fig_to_base64(fig: plt.Figure) -> str:
    """Convert matplotlib figure to base64 PNG string."""
    buf = io.BytesIO()
    fig.savefig(buf, format="png", dpi=150, bbox_inches="tight", facecolor="white")
    plt.close(fig)
    buf.seek(0)
    return base64.b64encode(buf.read()).decode("utf-8")


def _save_or_return(fig: plt.Figure, output: str | None = None) -> str:
    """Save figure to file or return base64."""
    if output:
        fig.savefig(output, dpi=150, bbox_inches="tight", facecolor="white")
        plt.close(fig)
        return output
    return _fig_to_base64(fig)


def plot_rps_by_endpoint(df: pd.DataFrame, output: str | None = None) -> str:
    """Grouped bar chart of RPS by endpoint, auto log-scale if range > 10x."""
    pivot = df.pivot_table(index="endpoint", columns="runner", values="rps", aggfunc="mean")
    runners = [r for r in KNOWN_RUNNERS if r in pivot.columns]
    pivot = pivot[runners]

    fig, ax = plt.subplots(figsize=(14, 7))
    x = np.arange(len(pivot.index))
    width = 0.15
    for i, runner in enumerate(runners):
        vals = pivot[runner].values
        bars = ax.bar(x + i * width, vals, width, label=runner, color=_get_color(runner))

    ax.set_xlabel("Endpoint")
    ax.set_ylabel("Requests/sec")
    ax.set_title("Requests Per Second by Endpoint")
    ax.set_xticks(x + width * (len(runners) - 1) / 2)
    ax.set_xticklabels(pivot.index, rotation=45, ha="right")
    ax.legend(title="Runner")

    # Auto log scale if range > 10x
    max_val = pivot.max().max()
    min_val = pivot[pivot > 0].min().min() if (pivot > 0).any().any() else 1
    if max_val / max(min_val, 0.01) > 10:
        ax.set_yscale("log")
        ax.set_ylabel("Requests/sec (log scale)")

    ax.yaxis.set_major_formatter(ticker.FuncFormatter(lambda x, _: f"{x:,.0f}"))
    fig.tight_layout()
    return _save_or_return(fig, output)


def plot_latency_comparison(df: pd.DataFrame, output: str | None = None) -> str:
    """Grouped bar chart of average latency per endpoint."""
    pivot = df.pivot_table(index="endpoint", columns="runner", values="avg_latency_ms", aggfunc="mean")
    runners = [r for r in KNOWN_RUNNERS if r in pivot.columns]
    pivot = pivot[runners]

    fig, ax = plt.subplots(figsize=(14, 7))
    x = np.arange(len(pivot.index))
    width = 0.15
    for i, runner in enumerate(runners):
        vals = pivot[runner].values
        ax.bar(x + i * width, vals, width, label=runner, color=_get_color(runner))

    ax.set_xlabel("Endpoint")
    ax.set_ylabel("Average Latency (ms)")
    ax.set_title("Average Latency by Endpoint")
    ax.set_xticks(x + width * (len(runners) - 1) / 2)
    ax.set_xticklabels(pivot.index, rotation=45, ha="right")
    ax.legend(title="Runner")

    max_val = pivot.max().max()
    min_val = pivot[pivot > 0].min().min() if (pivot > 0).any().any() else 1
    if max_val / max(min_val, 0.01) > 10:
        ax.set_yscale("log")
        ax.set_ylabel("Average Latency (ms, log scale)")

    fig.tight_layout()
    return _save_or_return(fig, output)


def plot_latency_percentiles(df: pd.DataFrame, endpoint: str, output: str | None = None) -> str:
    """Grouped bar chart of p50/p75/p90/p99 for a specific endpoint."""
    ep_df = df[df["endpoint"] == endpoint].copy()
    percentile_cols = ["p50_ms", "p75_ms", "p90_ms", "p99_ms"]
    available = [c for c in percentile_cols if c in ep_df.columns and ep_df[c].notna().any()]

    if not available:
        fig, ax = plt.subplots(figsize=(10, 5))
        ax.text(0.5, 0.5, f"No percentile data for {endpoint}", ha="center", va="center", transform=ax.transAxes)
        return _save_or_return(fig, output)

    fig, ax = plt.subplots(figsize=(10, 6))
    runners = [r for r in KNOWN_RUNNERS if r in ep_df["runner"].values]
    x = np.arange(len(available))
    width = 0.15

    for i, runner in enumerate(runners):
        row = ep_df[ep_df["runner"] == runner]
        if row.empty:
            continue
        vals = [row[c].values[0] if c in row.columns else 0 for c in available]
        ax.bar(x + i * width, vals, width, label=runner, color=_get_color(runner))

    labels = [c.replace("_ms", "").upper() for c in available]
    ax.set_xlabel("Percentile")
    ax.set_ylabel("Latency (ms)")
    ax.set_title(f"Latency Percentiles — {endpoint}")
    ax.set_xticks(x + width * (len(runners) - 1) / 2)
    ax.set_xticklabels(labels)
    ax.legend(title="Runner")
    fig.tight_layout()
    return _save_or_return(fig, output)


def plot_transfer_comparison(df: pd.DataFrame, output: str | None = None) -> str:
    """Grouped bar chart of transfer/sec."""
    pivot = df.pivot_table(index="endpoint", columns="runner", values="transfer_per_sec_mb", aggfunc="mean")
    runners = [r for r in KNOWN_RUNNERS if r in pivot.columns]
    pivot = pivot[runners]

    fig, ax = plt.subplots(figsize=(14, 7))
    x = np.arange(len(pivot.index))
    width = 0.15
    for i, runner in enumerate(runners):
        vals = pivot[runner].values
        ax.bar(x + i * width, vals, width, label=runner, color=_get_color(runner))

    ax.set_xlabel("Endpoint")
    ax.set_ylabel("Transfer/sec (MB)")
    ax.set_title("Transfer Rate by Endpoint")
    ax.set_xticks(x + width * (len(runners) - 1) / 2)
    ax.set_xticklabels(pivot.index, rotation=45, ha="right")
    ax.legend(title="Runner")
    fig.tight_layout()
    return _save_or_return(fig, output)


def plot_heatmap(
    df: pd.DataFrame,
    metric: str = "rps",
    normalize: bool = False,
    output: str | None = None,
) -> str:
    """Heatmap of runners x endpoints."""
    pivot = df.pivot_table(index="runner", columns="endpoint", values=metric, aggfunc="mean")
    runners = [r for r in KNOWN_RUNNERS if r in pivot.index]
    pivot = pivot.loc[runners]

    if normalize:
        pivot = pivot.apply(lambda col: (col - col.min()) / (col.max() - col.min()) if col.max() != col.min() else 0.5)

    fig, ax = plt.subplots(figsize=(14, 6))
    fmt = ".0f" if not normalize else ".2f"
    sns.heatmap(
        pivot, annot=True, fmt=fmt, cmap="YlOrRd" if metric == "rps" else "YlOrRd_r",
        linewidths=0.5, ax=ax,
    )
    label = {"rps": "Requests/sec", "avg_latency_ms": "Latency (ms)", "transfer_per_sec_mb": "Transfer (MB)"}
    title_suffix = " (Normalized)" if normalize else ""
    ax.set_title(f"{label.get(metric, metric)} Heatmap{title_suffix}")
    ax.set_ylabel("Runner")
    ax.set_xlabel("Endpoint")
    fig.tight_layout()
    return _save_or_return(fig, output)


def plot_radar_chart(scores: list[RunnerScore], output: str | None = None) -> str:
    """Radar/spider chart showing category scores per runner."""
    if not scores:
        fig, ax = plt.subplots()
        ax.text(0.5, 0.5, "No scores available", ha="center", va="center", transform=ax.transAxes)
        return _save_or_return(fig, output)

    categories = sorted({cat for s in scores for cat in s.category_scores})
    if not categories:
        fig, ax = plt.subplots()
        ax.text(0.5, 0.5, "No category data", ha="center", va="center", transform=ax.transAxes)
        return _save_or_return(fig, output)

    N = len(categories)
    angles = [n / float(N) * 2 * math.pi for n in range(N)]
    angles += angles[:1]

    fig, ax = plt.subplots(figsize=(8, 8), subplot_kw=dict(polar=True))

    for score in scores:
        values = [score.category_scores.get(cat, 0) for cat in categories]
        values += values[:1]
        ax.plot(angles, values, "o-", linewidth=2, label=score.runner,
                color=_get_color(score.runner))
        ax.fill(angles, values, alpha=0.1, color=_get_color(score.runner))

    ax.set_xticks(angles[:-1])
    ax.set_xticklabels([c.capitalize() for c in categories])
    ax.set_ylim(0, 1)
    ax.set_title("Runner Performance by Category", y=1.08)
    ax.legend(loc="upper right", bbox_to_anchor=(1.3, 1.1))
    fig.tight_layout()
    return _save_or_return(fig, output)


def plot_category_bars(df: pd.DataFrame, output: str | None = None) -> str:
    """Grouped bars of category-aggregated average RPS."""
    cat_df = df.groupby(["runner", "category"])["rps"].mean().reset_index()

    fig, ax = plt.subplots(figsize=(10, 6))
    categories = sorted(cat_df["category"].unique())
    runners = [r for r in KNOWN_RUNNERS if r in cat_df["runner"].values]
    x = np.arange(len(categories))
    width = 0.15

    for i, runner in enumerate(runners):
        vals = [cat_df[(cat_df["runner"] == runner) & (cat_df["category"] == c)]["rps"].values
                for c in categories]
        vals = [v[0] if len(v) > 0 else 0 for v in vals]
        ax.bar(x + i * width, vals, width, label=runner, color=_get_color(runner))

    ax.set_xlabel("Category")
    ax.set_ylabel("Average Requests/sec")
    ax.set_title("Average RPS by Category")
    ax.set_xticks(x + width * (len(runners) - 1) / 2)
    ax.set_xticklabels([c.capitalize() for c in categories])
    ax.legend(title="Runner")

    max_val = cat_df["rps"].max()
    min_val = cat_df[cat_df["rps"] > 0]["rps"].min() if (cat_df["rps"] > 0).any() else 1
    if max_val / max(min_val, 0.01) > 10:
        ax.set_yscale("log")
        ax.set_ylabel("Average Requests/sec (log scale)")

    fig.tight_layout()
    return _save_or_return(fig, output)


def plot_ranking_table(scores: list[RunnerScore], output: str | None = None) -> str:
    """Table figure with colored cells showing runner rankings."""
    if not scores:
        fig, ax = plt.subplots(figsize=(6, 2))
        ax.text(0.5, 0.5, "No scores", ha="center", va="center", transform=ax.transAxes)
        ax.axis("off")
        return _save_or_return(fig, output)

    categories = sorted({cat for s in scores for cat in s.category_scores})
    cols = ["Rank", "Runner"] + [c.capitalize() for c in categories] + ["Overall"]

    table_data = []
    cell_colors = []
    cmap = plt.cm.RdYlGn

    for s in sorted(scores, key=lambda x: x.rank):
        row = [str(s.rank), s.runner]
        colors = ["white", "white"]
        for cat in categories:
            val = s.category_scores.get(cat, 0)
            row.append(f"{val:.2f}")
            colors.append(matplotlib.colors.to_hex(cmap(val)))
        row.append(f"{s.overall_score:.2f}")
        colors.append(matplotlib.colors.to_hex(cmap(s.overall_score)))
        table_data.append(row)
        cell_colors.append(colors)

    fig, ax = plt.subplots(figsize=(max(10, 2 * len(cols)), 1 + 0.6 * len(scores)))
    ax.axis("off")
    table = ax.table(
        cellText=table_data,
        colLabels=cols,
        cellColours=cell_colors,
        loc="center",
        cellLoc="center",
    )
    table.auto_set_font_size(False)
    table.set_fontsize(11)
    table.scale(1, 1.5)

    # Header style
    for j in range(len(cols)):
        table[0, j].set_facecolor("#34495e")
        table[0, j].set_text_props(color="white", fontweight="bold")

    ax.set_title("Runner Rankings", fontsize=14, fontweight="bold", pad=20)
    fig.tight_layout()
    return _save_or_return(fig, output)


def plot_trend_rps(df: pd.DataFrame, endpoint: str | None = None, output: str | None = None) -> str:
    """Line chart of RPS over time (multi-run)."""
    if df["timestamp_str"].nunique() < 2:
        fig, ax = plt.subplots(figsize=(10, 5))
        ax.text(0.5, 0.5, "Need multiple runs for trend chart", ha="center", va="center", transform=ax.transAxes)
        ax.axis("off")
        return _save_or_return(fig, output)

    plot_df = df.copy()
    if endpoint:
        plot_df = plot_df[plot_df["endpoint"] == endpoint]

    if plot_df.empty:
        fig, ax = plt.subplots()
        ax.text(0.5, 0.5, "No data", ha="center", va="center", transform=ax.transAxes)
        return _save_or_return(fig, output)

    # Average across endpoints per run
    trend = plot_df.groupby(["timestamp_str", "runner"])["rps"].mean().reset_index()

    fig, ax = plt.subplots(figsize=(12, 6))
    for runner in [r for r in KNOWN_RUNNERS if r in trend["runner"].values]:
        rdata = trend[trend["runner"] == runner]
        ax.plot(rdata["timestamp_str"], rdata["rps"], "o-", label=runner,
                color=_get_color(runner), linewidth=2, markersize=6)

    title = f"RPS Trend — {endpoint}" if endpoint else "Average RPS Trend"
    ax.set_title(title)
    ax.set_xlabel("Run")
    ax.set_ylabel("Requests/sec")
    ax.legend(title="Runner")
    plt.xticks(rotation=45, ha="right")
    fig.tight_layout()
    return _save_or_return(fig, output)


def plot_variance_bars(stats_df: pd.DataFrame, output: str | None = None) -> str:
    """Error bar chart showing mean +/- 95% CI across runs."""
    if stats_df.empty:
        fig, ax = plt.subplots(figsize=(10, 5))
        ax.text(0.5, 0.5, "Need multiple runs for variance chart", ha="center", va="center", transform=ax.transAxes)
        ax.axis("off")
        return _save_or_return(fig, output)

    fig, ax = plt.subplots(figsize=(14, 7))
    endpoints = sorted(stats_df["endpoint"].unique())
    runners = [r for r in KNOWN_RUNNERS if r in stats_df["runner"].values]
    x = np.arange(len(endpoints))
    width = 0.15

    for i, runner in enumerate(runners):
        rdata = stats_df[stats_df["runner"] == runner].set_index("endpoint")
        means = [rdata.loc[ep, "rps_mean"] if ep in rdata.index else 0 for ep in endpoints]
        cis = [rdata.loc[ep, "rps_ci95"] if ep in rdata.index else 0 for ep in endpoints]
        ax.bar(x + i * width, means, width, yerr=cis, label=runner,
               color=_get_color(runner), capsize=3, error_kw={"linewidth": 1})

    ax.set_xlabel("Endpoint")
    ax.set_ylabel("Mean Requests/sec (+/- 95% CI)")
    ax.set_title("RPS Variance Across Runs")
    ax.set_xticks(x + width * (len(runners) - 1) / 2)
    ax.set_xticklabels(endpoints, rotation=45, ha="right")
    ax.legend(title="Runner")
    fig.tight_layout()
    return _save_or_return(fig, output)


def plot_violin_latency(df: pd.DataFrame, output: str | None = None) -> str:
    """Violin plot of latency distribution faceted by category."""
    if df.empty or "category" not in df.columns:
        fig, ax = plt.subplots()
        ax.text(0.5, 0.5, "No data", ha="center", va="center", transform=ax.transAxes)
        return _save_or_return(fig, output)

    categories = sorted(df["category"].unique())
    n_cats = len(categories)

    fig, axes = plt.subplots(1, n_cats, figsize=(5 * n_cats, 6), sharey=False)
    if n_cats == 1:
        axes = [axes]

    runner_order = [r for r in KNOWN_RUNNERS if r in df["runner"].values]
    palette = {r: _get_color(r) for r in runner_order}

    for ax, cat in zip(axes, categories):
        cat_df = df[df["category"] == cat]
        if cat_df.empty:
            ax.set_title(cat.capitalize())
            continue
        sns.violinplot(
            data=cat_df, x="runner", y="avg_latency_ms",
            hue="runner", order=runner_order, hue_order=runner_order,
            palette=palette, ax=ax, inner="box", cut=0, legend=False,
        )
        ax.set_title(cat.capitalize())
        ax.set_xlabel("")
        ax.set_ylabel("Latency (ms)")
        ax.tick_params(axis="x", rotation=45)

    fig.suptitle("Latency Distribution by Category", fontsize=14, fontweight="bold")
    fig.tight_layout()
    return _save_or_return(fig, output)
