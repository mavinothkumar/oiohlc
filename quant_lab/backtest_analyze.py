"""
Offline Backtest & Regime Edge Analyzer for oiohlc.quant_lab.

Reads daily Parquet files produced by `export_history.py` (ZERO live MySQL queries!)
and measures real historical NIFTY option-chain behavior:
  - Per-day regime summary: Entry Spot (default 09:45), Close Spot, Intraday Range,
    ATM IV, ATM PCR, Max CE/PE OI walls.
  - Intraday edge test for a configurable Bull Put / Bear Call credit spread built
    from the actual historical option chain snapshot at entry time:
      * Exact entry premiums (no theoretical guessing)
      * Intraday mark-to-market / close PnL (with charges buffer)
      * Real short-strike touch rate (did spot ever touch the short strike?)
      * Summary stats: Win Rate, Expectancy, Profit Factor, Max Drawdown, Sample Size
  - Optional breakdown by regime bucket (e.g., Low IV vs Normal IV vs High IV).

Usage:
  python backtest_analyze.py
  python backtest_analyze.py --entry 09:45 --exit 15:15 --otm-offset 150 --wing-width 100
"""

from __future__ import annotations

import argparse
import json
import sys
from pathlib import Path

from dotenv import load_dotenv
import os

load_dotenv(Path(__file__).with_name(".env"))

NIFTY_LOT_SIZE = 75


def parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description="Analyze historical Parquet option_chains_history snapshots offline."
    )
    parser.add_argument(
        "--data-dir",
        type=str,
        default=os.getenv("PARQUET_DIR", "data/option_chains_history"),
        help="Folder containing daily YYYY-MM-DD.parquet files.",
    )
    parser.add_argument("--entry", type=str, default="09:45:00", help="Entry time HH:MM:SS (IST)")
    parser.add_argument("--exit", type=str, default="15:15:00", help="Exit time HH:MM:SS (IST)")
    parser.add_argument(
        "--otm-offset",
        type=int,
        default=150,
        help="Points OTM from ATM for short strike (default: 150)",
    )
    parser.add_argument(
        "--wing-width",
        type=int,
        default=100,
        help="Protective wing width in points (default: 100)",
    )
    parser.add_argument(
        "--side",
        choices=["BULL_PUT", "BEAR_CALL"],
        default="BULL_PUT",
        help="Credit spread direction to evaluate (default: BULL_PUT)",
    )
    parser.add_argument(
        "--charges",
        type=float,
        default=130.0,
        help="Estimated round-trip charges/slippage buffer per spread (default: 130.0 INR)",
    )
    parser.add_argument("--lot-size", type=int, default=NIFTY_LOT_SIZE)
    parser.add_argument("--json", action="store_true", help="Output raw JSON report.")
    return parser.parse_args()


def round_to_50(price: float) -> float:
    return round(price / 50.0) * 50.0


def get_nearest_expiry(df) -> object | None:
    expiries = sorted(df["expiry"].dropna().unique())
    return expiries[0] if expiries else None


def get_snapshot_at_or_after(df, hhmmss: str):
    times = df["captured_at"].dt.strftime("%H:%M:%S")
    candidates = df[times >= hhmmss]
    if candidates.empty:
        return None
    ts = candidates["captured_at"].min()
    return df[df["captured_at"] == ts]


def get_snapshot_at_or_before(df, hhmmss: str):
    times = df["captured_at"].dt.strftime("%H:%M:%S")
    candidates = df[times <= hhmmss]
    if candidates.empty:
        return None
    ts = candidates["captured_at"].max()
    return df[df["captured_at"] == ts]


def analyze_day(parquet_path: Path, args: argparse.Namespace) -> dict | None:
    import pandas as pd

    df = pd.read_parquet(parquet_path)
    if df.empty:
        return None

    df["captured_at"] = pd.to_datetime(df["captured_at"])
    expiry = get_nearest_expiry(df)
    if expiry is None:
        return None

    day_df = df[df["expiry"] == expiry].copy()
    if day_df.empty:
        return None

    entry_snap = get_snapshot_at_or_after(day_df, args.entry)
    exit_snap = get_snapshot_at_or_before(day_df, args.exit)
    if entry_snap is None or exit_snap is None:
        return None

    entry_spot = float(entry_snap["underlying_spot_price"].dropna().median())
    exit_spot = float(exit_snap["underlying_spot_price"].dropna().median())
    atm_strike = round_to_50(entry_spot)

    # Intraday spot path for range & touch checks
    spot_series = (
        day_df[
            (day_df["captured_at"] >= entry_snap["captured_at"].iloc[0])
            & (day_df["captured_at"] <= exit_snap["captured_at"].iloc[0])
        ]
        .groupby("captured_at")["underlying_spot_price"]
        .median()
        .dropna()
    )
    day_high = float(spot_series.max()) if not spot_series.empty else max(entry_spot, exit_spot)
    day_low = float(spot_series.min()) if not spot_series.empty else min(entry_spot, exit_spot)

    # ATM IV and PCR at entry
    atm_rows = entry_snap[entry_snap["strike_price"] == atm_strike]
    atm_iv = float(atm_rows["iv"].dropna().mean()) if not atm_rows.empty else None
    total_ce_oi = float(entry_snap[entry_snap["option_type"] == "CE"]["oi"].sum())
    total_pe_oi = float(entry_snap[entry_snap["option_type"] == "PE"]["oi"].sum())
    pcr = round(total_pe_oi / total_ce_oi, 3) if total_ce_oi > 0 else None

    if args.side == "BULL_PUT":
        opt_type = "PE"
        short_strike = atm_strike - args.otm_offset
        long_strike = short_strike - args.wing_width
        touched = day_low <= short_strike
    else:
        opt_type = "CE"
        short_strike = atm_strike + args.otm_offset
        long_strike = short_strike + args.wing_width
        touched = day_high >= short_strike

    def _ltp(snap, strike: float) -> float | None:
        sub = snap[(snap["option_type"] == opt_type) & (snap["strike_price"] == strike)]
        if sub.empty:
            return None
        val = sub["ltp"].dropna()
        return float(val.iloc[0]) if not val.empty else None

    short_in = _ltp(entry_snap, short_strike)
    long_in = _ltp(entry_snap, long_strike)
    short_out = _ltp(exit_snap, short_strike)
    long_out = _ltp(exit_snap, long_strike)

    if None in (short_in, long_in, short_out, long_out):
        return None

    credit_in = short_in - long_in
    debit_out = short_out - long_out
    net_pnl = (credit_in - debit_out) * args.lot_size - args.charges

    return {
        "date": parquet_path.stem,
        "expiry": str(expiry),
        "entry_time": str(entry_snap["captured_at"].iloc[0]),
        "exit_time": str(exit_snap["captured_at"].iloc[0]),
        "entry_spot": round(entry_spot, 2),
        "exit_spot": round(exit_spot, 2),
        "spot_move": round(exit_spot - entry_spot, 2),
        "intraday_range": round(day_high - day_low, 2),
        "atm_strike": atm_strike,
        "atm_iv": round(atm_iv, 2) if atm_iv is not None else None,
        "pcr": pcr,
        "side": args.side,
        "short_strike": short_strike,
        "long_strike": long_strike,
        "credit_in": round(credit_in, 2),
        "debit_out": round(debit_out, 2),
        "short_touched": bool(touched),
        "net_pnl": round(net_pnl, 2),
    }


def summarize_trades(trades: list[dict]) -> dict:
    if not trades:
        return {"trades": 0, "message": "No valid trading days found."}

    pnls = [t["net_pnl"] for t in trades]
    wins = [x for x in pnls if x > 0]
    losses = [x for x in pnls if x <= 0]

    gross_win = sum(wins)
    gross_loss = abs(sum(losses))
    profit_factor = round(gross_win / gross_loss, 2) if gross_loss > 0 else None

    # Equity curve & max drawdown
    equity = 0.0
    peak = 0.0
    max_dd = 0.0
    for x in pnls:
        equity += x
        if equity > peak:
            peak = equity
        dd = peak - equity
        if dd > max_dd:
            max_dd = dd

    # Simple IV regime breakdown
    regimes: dict[str, list[float]] = {"low_iv (<12)": [], "mid_iv (12-16)": [], "high_iv (>16)": []}
    for t in trades:
        iv = t["atm_iv"]
        if iv is None:
            continue
        if iv < 12:
            regimes["low_iv (<12)"].append(t["net_pnl"])
        elif iv <= 16:
            regimes["mid_iv (12-16)"].append(t["net_pnl"])
        else:
            regimes["high_iv (>16)"].append(t["net_pnl"])

    regime_summary = {
        k: {
            "count": len(v),
            "win_rate_pct": round((sum(1 for x in v if x > 0) / len(v)) * 100.0, 2),
            "avg_pnl": round(sum(v) / len(v), 2),
        }
        for k, v in regimes.items()
        if v
    }

    return {
        "trades": len(trades),
        "wins": len(wins),
        "losses": len(losses),
        "win_rate_pct": round((len(wins) / len(trades)) * 100.0, 2),
        "short_touch_rate_pct": round(
            (sum(1 for t in trades if t["short_touched"]) / len(trades)) * 100.0, 2
        ),
        "total_net_pnl": round(sum(pnls), 2),
        "expectancy_per_trade": round(sum(pnls) / len(trades), 2),
        "avg_win": round(sum(wins) / len(wins), 2) if wins else 0.0,
        "avg_loss": round(sum(losses) / len(losses), 2) if losses else 0.0,
        "profit_factor": profit_factor,
        "max_drawdown": round(max_dd, 2),
        "iv_regimes": regime_summary,
    }


def main() -> int:
    try:
        import pandas  # noqa: F401
        import pyarrow  # noqa: F401
    except ImportError:
        print("Missing dependencies. Run: pip install -r requirements.txt", file=sys.stderr)
        return 1

    args = parse_args()
    data_dir = Path(__file__).parent / args.data_dir
    files = sorted(data_dir.glob("*.parquet"))

    if not files:
        print(
            f"No Parquet files found in {data_dir}.\n"
            "First export history after market hours:\n"
            "  python export_history.py --days 5"
        )
        return 0

    trades: list[dict] = []
    for f in files:
        res = analyze_day(f, args)
        if res:
            trades.append(res)

    summary = summarize_trades(trades)
    report = {"summary": summary, "daily_trades": trades}

    if args.json:
        print(json.dumps(report, indent=2))
    else:
        print(f"=== OIOHLC Quant Lab Backtest ({args.side}) ===")
        print(f"Days analyzed : {summary.get('trades', 0)} (from {len(files)} parquet file(s))")
        if summary.get("trades", 0) > 0:
            print(f"Win Rate      : {summary['win_rate_pct']}% ({summary['wins']}W / {summary['losses']}L)")
            print(f"Touch Rate    : {summary['short_touch_rate_pct']}%")
            print(f"Total Net PnL : INR {summary['total_net_pnl']:,.2f}")
            print(f"Expectancy    : INR {summary['expectancy_per_trade']:,.2f} / trade")
            print(f"Avg Win / Loss: INR {summary['avg_win']:,.2f} / INR {summary['avg_loss']:,.2f}")
            print(f"Profit Factor : {summary['profit_factor']}")
            print(f"Max Drawdown  : INR {summary['max_drawdown']:,.2f}")
            if summary["iv_regimes"]:
                print("\nIV Regime Breakdown:")
                for regime, stats in summary["iv_regimes"].items():
                    print(f"  {regime:16s} -> {stats['count']:3d} trades | WR {stats['win_rate_pct']:5.1f}% | Avg INR {stats['avg_pnl']:,.2f}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
