"""
Read-only MySQL -> Parquet exporter for oiohlc.option_chains_history.

Safety guarantees:
  - Uses a READ ONLY MySQL session (never writes, updates, or deletes).
  - Exports one trading day at a time using indexed `underlying_key` + `captured_at` bounds.
  - Saves compressed daily Parquet files locally so all heavy research/backtesting
    runs with ZERO further queries against your live MySQL database.

Usage (run after market hours, e.g., 4:00 PM+ or weekends):
  python export_history.py --start 2026-12-22 --end 2026-12-26
  python export_history.py --days 5
"""

from __future__ import annotations

import argparse
import os
import sys
from datetime import date, datetime, timedelta
from pathlib import Path

from dotenv import load_dotenv

load_dotenv(Path(__file__).with_name(".env"))

COLUMNS = [
    "underlying_key",
    "trading_symbol",
    "expiry",
    "strike_price",
    "option_type",
    "ltp",
    "diff_ltp",
    "volume",
    "diff_volume",
    "oi",
    "diff_oi",
    "prev_oi",
    "bid_price",
    "bid_qty",
    "ask_price",
    "ask_qty",
    "vega",
    "theta",
    "gamma",
    "delta",
    "iv",
    "pop",
    "underlying_spot_price",
    "pcr",
    "build_up",
    "captured_at",
]


def parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description="Safely export option_chains_history slices to daily Parquet files."
    )
    parser.add_argument("--start", type=str, help="Start date (YYYY-MM-DD)")
    parser.add_argument("--end", type=str, help="End date (YYYY-MM-DD)")
    parser.add_argument(
        "--days",
        type=int,
        default=3,
        help="Number of recent calendar days to export when --start/--end are omitted (default: 3)",
    )
    parser.add_argument(
        "--underlying",
        type=str,
        default=os.getenv("DEFAULT_UNDERLYING_KEY", "NSE_INDEX|Nifty 50"),
        help="Underlying key filter (default from .env or 'NSE_INDEX|Nifty 50')",
    )
    parser.add_argument(
        "--overwrite",
        action="store_true",
        help="Re-export even if the daily Parquet file already exists.",
    )
    return parser.parse_args()


def resolve_date_range(args: argparse.Namespace) -> list[date]:
    if args.start and args.end:
        start_d = datetime.strptime(args.start, "%Y-%m-%d").date()
        end_d = datetime.strptime(args.end, "%Y-%m-%d").date()
    else:
        end_d = date.today()
        start_d = end_d - timedelta(days=max(args.days - 1, 0))

    if end_d < start_d:
        raise ValueError("--end date must be on or after --start date")

    days: list[date] = []
    cur = start_d
    while cur <= end_d:
        days.append(cur)
        cur += timedelta(days=1)
    return days


def export_day(conn, day: date, underlying: str, out_dir: Path, overwrite: bool) -> None:
    import pandas as pd

    out_file = out_dir / f"{day.isoformat()}.parquet"
    if out_file.exists() and not overwrite:
        print(f"[SKIP] {out_file.name} already exists (use --overwrite to refresh).")
        return

    day_start = f"{day.isoformat()} 00:00:00"
    next_day = f"{(day + timedelta(days=1)).isoformat()} 00:00:00"

    col_sql = ", ".join(f"`{c}`" for c in COLUMNS)
    query = f"""
        SELECT {col_sql}
        FROM option_chains_history
        WHERE underlying_key = %s
          AND captured_at >= %s
          AND captured_at < %s
        ORDER BY captured_at ASC, expiry ASC, strike_price ASC
    """

    with conn.cursor() as cursor:
        cursor.execute(query, (underlying, day_start, next_day))
        rows = cursor.fetchall()

    if not rows:
        print(f"[EMPTY] {day.isoformat()} - no rows found for {underlying}.")
        return

    df = pd.DataFrame(rows, columns=COLUMNS)

    # Compact numeric types so Parquet files stay tiny and fast to read
    for col in ("strike_price", "ltp", "diff_ltp", "bid_price", "ask_price",
                "vega", "theta", "gamma", "delta", "iv", "pop",
                "underlying_spot_price", "pcr"):
        df[col] = pd.to_numeric(df[col], errors="coerce").astype("float32")

    df.to_parquet(out_file, index=False, compression="snappy")
    size_mb = out_file.stat().st_size / (1024 * 1024)
    print(f"[OK] {day.isoformat()} -> {out_file.name} ({len(df):,} rows, {size_mb:.2f} MB)")


def main() -> int:
    try:
        import pymysql
    except ImportError:
        print("Missing dependencies. Run: pip install -r requirements.txt", file=sys.stderr)
        return 1

    args = parse_args()
    days = resolve_date_range(args)

    out_dir = Path(__file__).parent / os.getenv("PARQUET_DIR", "data/option_chains_history")
    out_dir.mkdir(parents=True, exist_ok=True)

    conn = pymysql.connect(
        host=os.getenv("DB_HOST", "127.0.0.1"),
        port=int(os.getenv("DB_PORT", "3306")),
        database=os.getenv("DB_DATABASE", "oiohlc"),
        user=os.getenv("DB_USERNAME", "oiohlc_readonly"),
        password=os.getenv("DB_PASSWORD", ""),
        connect_timeout=10,
        read_timeout=60,
        autocommit=True,
    )

    try:
        # Hard safety guard: force read-only transaction mode on this session
        with conn.cursor() as cursor:
            cursor.execute("SET SESSION TRANSACTION READ ONLY")

        print(f"Exporting {len(days)} day(s) for '{args.underlying}' -> {out_dir}")
        for day in days:
            export_day(conn, day, args.underlying, out_dir, args.overwrite)
    finally:
        conn.close()

    print("Done. You can now run Monte Carlo & backtests offline against data/*.parquet.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
