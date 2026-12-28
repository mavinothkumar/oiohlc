"""
Fast Monte Carlo Option Strategy Simulator for NIFTY options.

Uses vectorized NumPy when installed (50,000 paths in ~10-30 ms) and falls back
gracefully to pure Python stdlib so you can run/verify the math anywhere.

What this gives you beyond static Black-Scholes (`ProbabilityEngine.php`):
  - Probability of Profit (PoP) across realistic spot/volatility paths
  - Probability of Touch (PoT) for short strikes (huge for intraday risk!)
  - Expected Value (EV), Avg Win, Avg Loss, Profit Factor
  - Tail Risk: VaR 95% and CVaR 95% (expected shortfall on bad moves)
  - Expected expiry spot range (5th, 25th, 50th, 75th, 95th percentiles)
"""

from __future__ import annotations

import argparse
import json
import math
import random
import time
from dataclasses import dataclass, asdict
from typing import Literal

try:
    import numpy as np  # type: ignore

    HAS_NUMPY = True
except ImportError:
    np = None
    HAS_NUMPY = False

NIFTY_LOT_SIZE = 75


@dataclass
class OptionLeg:
    option_type: Literal["CE", "PE"]
    side: Literal["BUY", "SELL"]
    strike: float
    premium: float
    lots: int = 1


@dataclass
class SimulationConfig:
    spot: float
    iv_pct: float  # e.g. 13.5 for 13.5%
    dte: float  # days to expiry (e.g. 0.5 for intraday, 3.0 for 3 days)
    legs: list[OptionLeg]
    rate: float = 0.065  # annualized risk-free rate (6.5%)
    drift_pct: float = 0.0  # optional directional bias in annualized %
    paths: int = 20_000
    steps_per_day: int = 12  # intraday checkpoints for Probability of Touch
    lot_size: int = NIFTY_LOT_SIZE
    charges_per_lot: float = 65.0  # rough round-trip brokerage+taxes buffer per leg-lot
    seed: int | None = 42


def _leg_payoff_scalar(leg: OptionLeg, expiry_spot: float, lot_size: int) -> float:
    if leg.option_type == "CE":
        intrinsic = max(expiry_spot - leg.strike, 0.0)
    else:
        intrinsic = max(leg.strike - expiry_spot, 0.0)

    qty = leg.lots * lot_size
    if leg.side == "BUY":
        return (intrinsic - leg.premium) * qty
    return (leg.premium - intrinsic) * qty


def _run_numpy(cfg: SimulationConfig) -> dict:
    rng = np.random.default_rng(cfg.seed)
    t_years = max(cfg.dte, 0.05) / 365.0
    sigma = max(cfg.iv_pct, 1.0) / 100.0
    mu = cfg.rate + (cfg.drift_pct / 100.0)

    n_steps = max(4, int(math.ceil(max(cfg.dte, 0.25) * cfg.steps_per_day)))
    dt = t_years / n_steps

    z = rng.standard_normal((cfg.paths, n_steps))
    log_returns = (mu - 0.5 * sigma * sigma) * dt + sigma * math.sqrt(dt) * z
    log_paths = np.cumsum(log_returns, axis=1)
    spot_paths = cfg.spot * np.exp(log_paths)
    terminal_spots = spot_paths[:, -1]

    # Total PnL across all legs minus flat estimated charges
    pnl = np.zeros(cfg.paths, dtype=np.float64)
    total_leg_lots = 0
    for leg in cfg.legs:
        if leg.option_type == "CE":
            intrinsic = np.maximum(terminal_spots - leg.strike, 0.0)
        else:
            intrinsic = np.maximum(leg.strike - terminal_spots, 0.0)

        qty = leg.lots * cfg.lot_size
        total_leg_lots += leg.lots
        if leg.side == "BUY":
            pnl += (intrinsic - leg.premium) * qty
        else:
            pnl += (leg.premium - intrinsic) * qty

    pnl -= total_leg_lots * cfg.charges_per_lot

    # Probability of Touch for short strikes
    touch_probs = {}
    for idx, leg in enumerate(cfg.legs):
        if leg.side != "SELL":
            continue
        if leg.option_type == "CE":
            touched = np.any(spot_paths >= leg.strike, axis=1)
        else:
            touched = np.any(spot_paths <= leg.strike, axis=1)
        key = f"short_{leg.option_type}_{int(leg.strike)}_{idx}"
        touch_probs[key] = round(float(np.mean(touched) * 100.0), 2)

    wins = pnl[pnl > 0]
    losses = pnl[pnl <= 0]
    gross_win = float(np.sum(wins)) if wins.size else 0.0
    gross_loss = abs(float(np.sum(losses))) if losses.size else 0.0
    profit_factor = round(gross_win / gross_loss, 2) if gross_loss > 0 else None

    var_95 = float(np.percentile(pnl, 5))
    tail_losses = pnl[pnl <= var_95]
    cvar_95 = float(np.mean(tail_losses)) if tail_losses.size else var_95

    p5, p25, p50, p75, p95 = [float(x) for x in np.percentile(terminal_spots, [5, 25, 50, 75, 95])]

    return {
        "engine": "numpy",
        "paths": cfg.paths,
        "steps": n_steps,
        "prob_profit_pct": round(float(np.mean(pnl > 0) * 100.0), 2),
        "expected_pnl": round(float(np.mean(pnl)), 2),
        "median_pnl": round(float(np.median(pnl)), 2),
        "avg_win": round(float(np.mean(wins)), 2) if wins.size else 0.0,
        "avg_loss": round(float(np.mean(losses)), 2) if losses.size else 0.0,
        "profit_factor": profit_factor,
        "var_95": round(var_95, 2),
        "cvar_95": round(cvar_95, 2),
        "max_sim_profit": round(float(np.max(pnl)), 2),
        "max_sim_loss": round(float(np.min(pnl)), 2),
        "short_strike_touch_pct": touch_probs,
        "estimated_charges": round(total_leg_lots * cfg.charges_per_lot, 2),
        "spot_percentiles": {
            "p5": round(p5, 2),
            "p25": round(p25, 2),
            "p50": round(p50, 2),
            "p75": round(p75, 2),
            "p95": round(p95, 2),
        },
    }


def _percentile(sorted_vals: list[float], pct: float) -> float:
    if not sorted_vals:
        return 0.0
    pos = (len(sorted_vals) - 1) * (pct / 100.0)
    lo = int(math.floor(pos))
    hi = min(lo + 1, len(sorted_vals) - 1)
    frac = pos - lo
    return sorted_vals[lo] * (1.0 - frac) + sorted_vals[hi] * frac


def _run_stdlib(cfg: SimulationConfig) -> dict:
    rng = random.Random(cfg.seed)
    t_years = max(cfg.dte, 0.05) / 365.0
    sigma = max(cfg.iv_pct, 1.0) / 100.0
    mu = cfg.rate + (cfg.drift_pct / 100.0)

    n_steps = max(4, int(math.ceil(max(cfg.dte, 0.25) * cfg.steps_per_day)))
    dt = t_years / n_steps
    drift_step = (mu - 0.5 * sigma * sigma) * dt
    vol_step = sigma * math.sqrt(dt)

    total_leg_lots = sum(leg.lots for leg in cfg.legs)
    charges = total_leg_lots * cfg.charges_per_lot

    pnls: list[float] = []
    terminal_spots: list[float] = []
    touch_counts = [0 for _ in cfg.legs]

    for _ in range(cfg.paths):
        s = cfg.spot
        touched = [False for _ in cfg.legs]
        for _ in range(n_steps):
            s *= math.exp(drift_step + vol_step * rng.gauss(0.0, 1.0))
            for i, leg in enumerate(cfg.legs):
                if leg.side != "SELL" or touched[i]:
                    continue
                if leg.option_type == "CE" and s >= leg.strike:
                    touched[i] = True
                elif leg.option_type == "PE" and s <= leg.strike:
                    touched[i] = True

        for i in range(len(cfg.legs)):
            if touched[i]:
                touch_counts[i] += 1

        terminal_spots.append(s)
        trade_pnl = sum(_leg_payoff_scalar(leg, s, cfg.lot_size) for leg in cfg.legs) - charges
        pnls.append(trade_pnl)

    pnls_sorted = sorted(pnls)
    spots_sorted = sorted(terminal_spots)
    wins = [x for x in pnls if x > 0]
    losses = [x for x in pnls if x <= 0]

    gross_win = sum(wins)
    gross_loss = abs(sum(losses))
    profit_factor = round(gross_win / gross_loss, 2) if gross_loss > 0 else None

    var_95 = _percentile(pnls_sorted, 5.0)
    tail = [x for x in pnls_sorted if x <= var_95]
    cvar_95 = sum(tail) / len(tail) if tail else var_95

    touch_probs = {}
    for idx, leg in enumerate(cfg.legs):
        if leg.side == "SELL":
            key = f"short_{leg.option_type}_{int(leg.strike)}_{idx}"
            touch_probs[key] = round((touch_counts[idx] / cfg.paths) * 100.0, 2)

    return {
        "engine": "stdlib",
        "paths": cfg.paths,
        "steps": n_steps,
        "prob_profit_pct": round((len(wins) / cfg.paths) * 100.0, 2),
        "expected_pnl": round(sum(pnls) / cfg.paths, 2),
        "median_pnl": round(_percentile(pnls_sorted, 50.0), 2),
        "avg_win": round(sum(wins) / len(wins), 2) if wins else 0.0,
        "avg_loss": round(sum(losses) / len(losses), 2) if losses else 0.0,
        "profit_factor": profit_factor,
        "var_95": round(var_95, 2),
        "cvar_95": round(cvar_95, 2),
        "max_sim_profit": round(pnls_sorted[-1], 2),
        "max_sim_loss": round(pnls_sorted[0], 2),
        "short_strike_touch_pct": touch_probs,
        "estimated_charges": round(charges, 2),
        "spot_percentiles": {
            "p5": round(_percentile(spots_sorted, 5.0), 2),
            "p25": round(_percentile(spots_sorted, 25.0), 2),
            "p50": round(_percentile(spots_sorted, 50.0), 2),
            "p75": round(_percentile(spots_sorted, 75.0), 2),
            "p95": round(_percentile(spots_sorted, 95.0), 2),
        },
    }


def simulate_strategy(cfg: SimulationConfig) -> dict:
    started = time.perf_counter()
    if HAS_NUMPY:
        result = _run_numpy(cfg)
    else:
        result = _run_stdlib(cfg)
    result["elapsed_ms"] = round((time.perf_counter() - started) * 1000.0, 2)
    result["inputs"] = {
        "spot": cfg.spot,
        "iv_pct": cfg.iv_pct,
        "dte": cfg.dte,
        "drift_pct": cfg.drift_pct,
        "lot_size": cfg.lot_size,
        "legs": [asdict(leg) for leg in cfg.legs],
    }
    return result


def build_demo_config(paths: int) -> SimulationConfig:
    """Example: NIFTY Bull Put Spread (Sell 24300 PE / Buy 24200 PE, 1 day to expiry)."""
    return SimulationConfig(
        spot=24450.0,
        iv_pct=13.5,
        dte=1.0,
        paths=paths,
        legs=[
            OptionLeg(option_type="PE", side="SELL", strike=24300.0, premium=52.0, lots=1),
            OptionLeg(option_type="PE", side="BUY", strike=24200.0, premium=28.0, lots=1),
        ],
    )


def main() -> int:
    parser = argparse.ArgumentParser(description="Run a Monte Carlo NIFTY option simulation.")
    parser.add_argument("--demo", action="store_true", help="Run a sample Bull Put Spread simulation.")
    parser.add_argument("--paths", type=int, default=20_000, help="Number of simulated paths.")
    parser.add_argument("--spot", type=float, default=24450.0)
    parser.add_argument("--iv", type=float, default=13.5)
    parser.add_argument("--dte", type=float, default=1.0)
    parser.add_argument("--drift", type=float, default=0.0)
    args = parser.parse_args()

    cfg = build_demo_config(args.paths)
    if not args.demo:
        cfg.spot = args.spot
        cfg.iv_pct = args.iv
        cfg.dte = args.dte
        cfg.drift_pct = args.drift

    res = simulate_strategy(cfg)
    print(json.dumps(res, indent=2))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
