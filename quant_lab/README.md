# OIOHLC Quant Lab (Isolated Local Python Service)

This folder is **100% separate** from your live `oiohlc` (Laravel) and `trade` (Flattrade) code.
- **Zero edits** to any PHP, Blade, route, cron, WebSocket, or live `.env` file.
- **Read-only** MySQL access (`SET SESSION TRANSACTION READ ONLY` + dedicated `SELECT`-only DB user).
- **Offline Parquet cache** so heavy research, Monte Carlo, and ML training never hit your live MySQL database during market hours.

---

## Files

| File | Purpose |
| :--- | :--- |
| `export_history.py` | Safely exports daily `option_chains_history` slices to `data/option_chains_history/YYYY-MM-DD.parquet` (run after 4:00 PM / weekends). |
| `monte_carlo.py` | Fast Monte Carlo simulator for NIFTY options (PoP, Probability of Touch, EV, Profit Factor, VaR 95%, CVaR 95%). Uses vectorized NumPy when installed. |
| `api.py` | Optional local FastAPI service (`127.0.0.1:8001`) that `oiohlc` can call with a short 1–2s timeout. |
| `requirements.txt` | Minimal Python dependencies. |
| `.env.example` | Template for your read-only DB credentials. |

---

## Step 1: Create a Virtual Environment & Install Packages (PowerShell)

```powershell
cd d:\localserver\oiohlc\quant_lab
& "C:\Users\mavin\AppData\Local\Python\bin\python.exe" -m venv .venv
.\.venv\Scripts\Activate.ps1
pip install -r requirements.txt
```

## Step 2: Create a Read-Only MySQL User (Recommended)

Run this once in your MySQL client (adjust password & database name):

```sql
CREATE USER 'oiohlc_readonly'@'127.0.0.1' IDENTIFIED BY 'choose_a_strong_password';
GRANT SELECT ON oiohlc.option_chains_history TO 'oiohlc_readonly'@'127.0.0.1';
FLUSH PRIVILEGES;
```

Then copy `.env.example` to `.env` and fill in the read-only credentials:

```powershell
Copy-Item .env.example .env
```

## Step 3: Export a Small Slice (After Market Hours)

```powershell
python export_history.py --days 3
# Or a specific range:
python export_history.py --start 2026-12-22 --end 2026-12-26
```

## Step 4: Run a Monte Carlo Simulation

```powershell
python monte_carlo.py --demo --paths 50000
```

## Step 5: Optional Local API (For Advisory Calls from `oiohlc`)

```powershell
uvicorn api:app --host 127.0.0.1 --port 8001
```

Test it:
- Health check: `http://127.0.0.1:8001/health`
- Interactive docs: `http://127.0.0.1:8001/docs`
