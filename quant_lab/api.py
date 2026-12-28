"""
Optional local FastAPI scoring service for oiohlc (Laravel).

Run locally on 127.0.0.1:8001. oiohlc can call it with a short timeout (1-2s)
and fall back cleanly to its existing PHP rules if this service is stopped.

Start command:
  uvicorn api:app --host 127.0.0.1 --port 8001
"""

from __future__ import annotations

from datetime import date, datetime, timedelta
import os
from pathlib import Path
from types import SimpleNamespace
from typing import Literal

from dotenv import load_dotenv
from fastapi import FastAPI
from fastapi.responses import HTMLResponse
from pydantic import BaseModel, Field

from backtest_analyze import analyze_day, summarize_trades
from dashboard import DASHBOARD_HTML
from export_history import export_day
from monte_carlo import HAS_NUMPY, NIFTY_LOT_SIZE, OptionLeg, SimulationConfig, simulate_strategy

load_dotenv(Path(__file__).with_name(".env"))

app = FastAPI(title="OIOHLC Local Quant Lab", version="0.2.0")


class LegRequest(BaseModel):
    option_type: Literal["CE", "PE"]
    side: Literal["BUY", "SELL"]
    strike: float = Field(..., gt=0)
    premium: float = Field(..., ge=0)
    lots: int = Field(default=1, ge=1, le=100)


class MonteCarloRequest(BaseModel):
    spot: float = Field(..., gt=0)
    iv_pct: float = Field(..., gt=0, le=200)
    dte: float = Field(..., gt=0, le=365)
    legs: list[LegRequest] = Field(..., min_length=1)
    rate: float = 0.065
    drift_pct: float = 0.0
    paths: int = Field(default=20_000, ge=1_000, le=200_000)
    lot_size: int = Field(default=NIFTY_LOT_SIZE, ge=1)
    charges_per_lot: float = Field(default=65.0, ge=0)
    seed: int | None = None


@app.get("/", response_class=HTMLResponse)
def dashboard() -> str:
    return DASHBOARD_HTML


@app.get("/health")
def health() -> dict:
    return {
        "status": "ok",
        "numpy_enabled": HAS_NUMPY,
        "mode": "advisory_read_only",
    }


@app.get("/api/cache-status")
def cache_status() -> dict:
    parquet_dir = Path(__file__).parent / os.getenv("PARQUET_DIR", "data/option_chains_history")
    files = sorted(parquet_dir.glob("*.parquet")) if parquet_dir.exists() else []
    total_bytes = sum(f.stat().st_size for f in files)
    return {
        "parquet_dir": str(parquet_dir),
        "file_count": len(files),
        "total_mb": round(total_bytes / (1024 * 1024), 2),
        "files": [f.name for f in files],
    }


class ExportRequest(BaseModel):
    days: int = Field(default=30, ge=1, le=365)
    start: str | None = None
    end: str | None = None
    overwrite: bool = False


@app.post("/api/export")
def export_from_mysql(req: ExportRequest) -> dict:
    """Safely export daily option_chains_history slices using SELECT-only read-only session."""
    import io
    from contextlib import redirect_stdout
    import pymysql

    load_dotenv(Path(__file__).with_name(".env"), override=True)

    if req.start and req.end:
        start_d = datetime.strptime(req.start, "%Y-%m-%d").date()
        end_d = datetime.strptime(req.end, "%Y-%m-%d").date()
    else:
        end_d = date.today()
        start_d = end_d - timedelta(days=max(req.days - 1, 0))

    if end_d < start_d:
        return {"ok": False, "message": "End date must be on or after start date.", "logs": []}

    days_list: list[date] = []
    cur = start_d
    while cur <= end_d:
        days_list.append(cur)
        cur += timedelta(days=1)

    underlying = os.getenv("DEFAULT_UNDERLYING_KEY", "NSE_INDEX|Nifty 50")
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

    buf = io.StringIO()
    try:
        with conn.cursor() as cursor:
            cursor.execute("SET SESSION TRANSACTION READ ONLY")
        with redirect_stdout(buf):
            for day in days_list:
                export_day(conn, day, underlying, out_dir, req.overwrite)
    finally:
        conn.close()

    logs = [line for line in buf.getvalue().splitlines() if line.strip()]
    return {
        "ok": True,
        "underlying": underlying,
        "days_checked": len(days_list),
        "logs": logs,
        "cache": cache_status(),
    }


class BacktestRequest(BaseModel):
    side: Literal["BULL_PUT", "BEAR_CALL"] = "BULL_PUT"
    entry: str = "09:45:00"
    exit: str = "15:15:00"
    otm_offset: int = Field(default=150, ge=0, le=2000)
    wing_width: int = Field(default=100, ge=50, le=2000)
    charges: float = Field(default=130.0, ge=0)
    lot_size: int = Field(default=NIFTY_LOT_SIZE, ge=1)


@app.post("/api/backtest")
def run_backtest(req: BacktestRequest) -> dict:
    parquet_dir = Path(__file__).parent / os.getenv("PARQUET_DIR", "data/option_chains_history")
    files = sorted(parquet_dir.glob("*.parquet")) if parquet_dir.exists() else []
    if not files:
        return {
            "summary": {"trades": 0, "message": "No Parquet files found. Run export_history.py first."},
            "daily_trades": [],
        }

    ns = SimpleNamespace(
        side=req.side,
        entry=req.entry,
        exit=req.exit,
        otm_offset=req.otm_offset,
        wing_width=req.wing_width,
        charges=req.charges,
        lot_size=req.lot_size,
    )
    trades = []
    for f in files:
        res = analyze_day(f, ns)
        if res:
            trades.append(res)

    return {
        "summary": summarize_trades(trades),
        "daily_trades": trades,
    }


class SnapshotRequest(BaseModel):
    filename: str
    entry: str = "09:45:00"
    strategy: Literal["BULL_PUT", "BEAR_CALL", "IRON_CONDOR"] = "BULL_PUT"
    otm_offset: int = Field(default=150, ge=0, le=2000)
    wing_width: int = Field(default=100, ge=50, le=2000)


@app.post("/api/snapshot")
def load_real_snapshot(req: SnapshotRequest) -> dict:
    """Load real spot, ATM IV, DTE, strikes, and option premiums from a cached Parquet file."""
    import pandas as pd

    parquet_dir = Path(__file__).parent / os.getenv("PARQUET_DIR", "data/option_chains_history")
    target = (parquet_dir / Path(req.filename).name).resolve()
    if not target.exists() or target.parent != parquet_dir.resolve():
        return {"ok": False, "message": f"Parquet file not found: {req.filename}"}

    df = pd.read_parquet(target)
    if df.empty:
        return {"ok": False, "message": "Selected Parquet file is empty."}

    df["captured_at"] = pd.to_datetime(df["captured_at"])
    expiries = sorted(df["expiry"].dropna().unique())
    if not expiries:
        return {"ok": False, "message": "No expiry data found in file."}
    expiry = expiries[0]
    day_df = df[df["expiry"] == expiry]

    times = day_df["captured_at"].dt.strftime("%H:%M:%S")
    candidates = day_df[times >= req.entry]
    if candidates.empty:
        candidates = day_df
    snap_ts = candidates["captured_at"].min()
    snap = day_df[day_df["captured_at"] == snap_ts]

    spot = float(snap["underlying_spot_price"].dropna().median())
    atm = round(spot / 50.0) * 50.0

    atm_rows = snap[snap["strike_price"] == atm]
    iv_vals = atm_rows["iv"].dropna()
    iv_pct = round(float(iv_vals.mean()), 2) if not iv_vals.empty else 13.5

    # Compute fractional DTE from snapshot date to nearest expiry (15:30 IST close)
    exp_dt = pd.to_datetime(str(expiry) + " 15:30:00")
    dte_days = max((exp_dt - snap_ts).total_seconds() / 86400.0, 0.1)

    def _ltp(opt_type: str, strike: float) -> float:
        sub = snap[(snap["option_type"] == opt_type) & (snap["strike_price"] == strike)]["ltp"].dropna()
        return round(float(sub.iloc[0]), 2) if not sub.empty else 0.0

    legs = []
    if req.strategy in ("BULL_PUT", "IRON_CONDOR"):
        pe_s = atm - req.otm_offset
        pe_l = pe_s - req.wing_width
        legs.append({"option_type": "PE", "side": "SELL", "strike": pe_s, "premium": _ltp("PE", pe_s), "lots": 1})
        legs.append({"option_type": "PE", "side": "BUY", "strike": pe_l, "premium": _ltp("PE", pe_l), "lots": 1})
    if req.strategy in ("BEAR_CALL", "IRON_CONDOR"):
        ce_s = atm + req.otm_offset
        ce_l = ce_s + req.wing_width
        legs.append({"option_type": "CE", "side": "SELL", "strike": ce_s, "premium": _ltp("CE", ce_s), "lots": 1})
        legs.append({"option_type": "CE", "side": "BUY", "strike": ce_l, "premium": _ltp("CE", ce_l), "lots": 1})

    return {
        "ok": True,
        "filename": target.name,
        "captured_at": str(snap_ts),
        "expiry": str(expiry),
        "spot": round(spot, 2),
        "atm": atm,
        "iv_pct": iv_pct,
        "dte": round(dte_days, 2),
        "legs": legs,
    }


@app.post("/monte-carlo/evaluate")
def evaluate_strategy(req: MonteCarloRequest) -> dict:
    cfg = SimulationConfig(
        spot=req.spot,
        iv_pct=req.iv_pct,
        dte=req.dte,
        rate=req.rate,
        drift_pct=req.drift_pct,
        paths=req.paths,
        lot_size=req.lot_size,
        charges_per_lot=req.charges_per_lot,
        seed=req.seed,
        legs=[OptionLeg(**leg.model_dump()) for leg in req.legs],
    )
    return simulate_strategy(cfg)
