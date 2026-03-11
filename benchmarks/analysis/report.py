"""HTML report orchestrator — generates self-contained benchmark report."""
from __future__ import annotations

from pathlib import Path

from jinja2 import Environment, FileSystemLoader

from .parsers import discover_runs, RESULTS_DIR
from .metrics import (
    build_dataframe,
    compute_runner_scores,
    compute_stats_across_runs,
    compute_category_summary,
    get_latest_df,
)
from .plots import (
    plot_rps_by_endpoint,
    plot_latency_comparison,
    plot_latency_percentiles,
    plot_transfer_comparison,
    plot_heatmap,
    plot_radar_chart,
    plot_category_bars,
    plot_ranking_table,
    plot_trend_rps,
    plot_variance_bars,
    plot_violin_latency,
)
from .insights import generate_insights, generate_run_comparison_insights

TEMPLATES_DIR = Path(__file__).parent / "templates"


def generate_report(
    results_dir: Path | None = None,
    output_path: Path | None = None,
) -> Path:
    """Generate full HTML benchmark report."""
    results_dir = results_dir or RESULTS_DIR
    output_path = output_path or (Path(__file__).parent / "report.html")

    print("\033[0;34mGenerating benchmark report...\033[0m")

    # Load data
    runs = discover_runs(results_dir)
    if not runs:
        print("\033[0;31mNo benchmark runs found\033[0m")
        raise FileNotFoundError(f"No benchmark results in {results_dir}")

    df = build_dataframe(runs)
    latest_df = get_latest_df(df)
    scores = compute_runner_scores(df)
    stats_df = compute_stats_across_runs(df)
    cat_summary = compute_category_summary(df)
    multi_run = df["timestamp_str"].nunique() > 1

    print(f"  Runs: {len(runs)}, Records: {len(df)}, Runners: {df['runner'].nunique()}")

    # Generate plots
    print("  Generating charts...")
    charts = {}
    charts["rps_by_endpoint"] = plot_rps_by_endpoint(latest_df)
    charts["latency_comparison"] = plot_latency_comparison(latest_df)
    charts["transfer_comparison"] = plot_transfer_comparison(latest_df)
    charts["heatmap_rps"] = plot_heatmap(latest_df, metric="rps")
    charts["heatmap_rps_norm"] = plot_heatmap(latest_df, metric="rps", normalize=True)
    charts["heatmap_latency"] = plot_heatmap(latest_df, metric="avg_latency_ms")
    charts["radar"] = plot_radar_chart(scores)
    charts["category_bars"] = plot_category_bars(latest_df)
    charts["ranking_table"] = plot_ranking_table(scores)
    charts["violin_latency"] = plot_violin_latency(latest_df)

    # Percentile charts for key endpoints
    percentile_charts = {}
    for ep in ["json", "cpu", "db-simple"]:
        if ep in latest_df["endpoint"].values:
            percentile_charts[ep] = plot_latency_percentiles(latest_df, ep)
    charts["percentiles"] = percentile_charts

    # Multi-run charts
    if multi_run:
        charts["trend_rps"] = plot_trend_rps(df)
        if not stats_df.empty:
            charts["variance_bars"] = plot_variance_bars(stats_df)

    # Generate insights
    print("  Generating insights...")
    insights = generate_insights(df, scores)
    run_insights = generate_run_comparison_insights(stats_df) if multi_run else []

    # Build summary table data
    summary_data = []
    for _, row in latest_df.iterrows():
        summary_data.append({
            "runner": row["runner"],
            "endpoint": row["endpoint"],
            "rps": f"{row['rps']:,.2f}",
            "latency": f"{row['avg_latency_ms']:.2f}ms",
            "transfer": f"{row['transfer_per_sec_mb']:.2f}MB/s",
        })

    # Scores table
    scores_data = []
    for s in scores:
        scores_data.append({
            "rank": s.rank,
            "runner": s.runner,
            "overall": f"{s.overall_score:.3f}",
            "categories": {k: f"{v:.3f}" for k, v in s.category_scores.items()},
        })

    # Category summary
    cat_data = []
    if not cat_summary.empty:
        for _, row in cat_summary.iterrows():
            cat_data.append({
                "runner": row["runner"],
                "category": row["category"],
                "avg_rps": f"{row['avg_rps']:,.0f}",
                "avg_latency": f"{row['avg_latency']:.2f}ms",
            })

    # Render template
    env = Environment(loader=FileSystemLoader(str(TEMPLATES_DIR)), autoescape=True)
    template = env.get_template("report.html")

    latest_run = runs[-1]
    html = template.render(
        title="PHP Runtime Benchmark Report",
        timestamp=latest_run.timestamp.strftime("%Y-%m-%d %H:%M:%S"),
        run_count=len(runs),
        runner_count=df["runner"].nunique(),
        endpoint_count=latest_df["endpoint"].nunique(),
        charts=charts,
        insights=insights,
        run_insights=run_insights,
        summary_data=summary_data,
        scores_data=scores_data,
        cat_data=cat_data,
        multi_run=multi_run,
    )

    output_path.parent.mkdir(parents=True, exist_ok=True)
    output_path.write_text(html)
    print(f"\033[0;32mReport: {output_path}\033[0m")
    return output_path
