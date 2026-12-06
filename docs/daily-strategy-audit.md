# OIOHLC V2 — Enterprise Daily Strategy Audit & 85%+ Playbook

> **Primary Objective:** **1 High-Conviction Trade / Day**, **`+20` Option Points** target, **`85%+` Win Rate** (`-₹30` hard Option-Premium SL cap).

---

## 1. Proven Thresholds (Verified Across 19–37 Trading Days + `option_chains_history`)

| Rule / Filter | Proven Result | Actionable Meaning |
| :--- | :--- | :--- |
| **1 Trade/Day + `Signal Risk <= 80p` + Non-Zero OI (`SL -30 / TP +20`)** | **16W / 2L (`88.9%` WR)** | Blocks freak `164p` policy/gap candles (like Dec 4 `10:00`) and fake `0%` OI Squeeze entries (Nov 5). |
| **Prime A+ Setup (`Opt >= 65%` + `Stk >= 85%` + `Risk <= 80p`)** | **9W / 1L (`90.0%` WR)** (`5W / 0L` before `12:00`) | **High-Conviction Lot Scaling:** Eligible for **4–5 Lots** (vs standard 3 Lots) when Morning (`< 12:00`) and OI is not opposing. |
| **VWAP Sweet Spot (`15–60 pts` With-Trend) + Score `80–89%`** | **63.2%–66.7% WR**, `+20.4p to +22.6p / trade` | Best risk-reward impulse zone. |
| **Late Climax Guard (`Score >= 90%` & `|Spot - VWAP| > 60p`)** | `40.0% WR`, `-7.5p / trade` | Auto-scale down to **1 Lot** (`climaxScalingEnabled: true`). |
| **With-Trend VWAP Over-Extension Cap (`> 120p`)** | `+148.0 pts` & `+2.1% WR` (37d) | Hard veto when Spot is `> 120p` beyond VWAP. |
| **Option-Premium Exit Mode (`SL -30 | T1 +30 | +40->30 | T2 +50 | Runner`)** | `+709.5p` vs `+659.9p` (58 trades) | Prevents `-₹40/-₹50+` index-SL blowups; locks `+₹30` after `+₹40`. |
| **30-Depth High-Edge Signals (12-day study)** | `BUY_EXPLOSION` `67.7%` (`+25.2p`), `FAILED_BULL_ABS + Bear` `77.8%`, `BULL_ABS -> Follow-Thru` `76.5%` | Require 1–2 bar follow-through on raw Absorption; act immediately on `FAILED_ABSORPTION`. |

---

## 2. Daily Granular Investigation Checklist (Post-Market `15:30+ IST`)

1. **Macro, Event & Regime Check:**
   - Is today **RBI Policy / Budget / Fed / Major Macro**? (Rule: **Hold / No Trade during the `09:55–10:15` announcement window** until volatility settles and `Risk <= 80p`.)
   - **Market Timing Note (From Dec 7, 2026):** Exchange closing extends to `15:40 / 15:45`; keep our `endTime = '14:45'` entry cutoff and avoid holding/entering past `15:15`.
   - Expiry Regime: `NIFTY Monthly (Last Tue)` (`37.5%` WR, `-37.9p` in 2026 → 1 Lot or Skip), `SENSEX Monthly/Weekly (Thu)` (`+299.4p` in 2026 → Defined-Risk `BUY` ATM / Option SL `-30`), or `Normal (Mon/Wed/Fri)`.
   - Check **FII / DII** net cash & index futures positioning.
2. **Consolidation vs Trend Regime (`order_flow_liquidity_alerts`):**
   - Compare `BID ICEBERG` vs `ASK ICEBERG` counts and `5m-volume-flow` midday `net_delta`.
   - If `BID ICEBERG ≈ ASK ICEBERG` (e.g., `73 vs 70` on Dec 2) and midday `net_delta` drops to `±10k`, flag **Range / Consolidation Regime** (avoid directional breakouts; candidate for **intraday short strangle / iron fly / 5-strike OTM PE/CE credit**).
3. **Trade-by-Trade Entry & Exit Forensics (`auto_trade_v2_trades` + `zero_click_alert_logs`):**
   - Check `trade_engine_settings` active at trade timestamp.
   - Record: `Signal Time`, `Risk (pts)`, `VWAP Distance`, `Score (Struct vs Live30)`, `Stock %`, `Options %`, `OI Skew % + PU/CU`, `30-Depth Event/Dynamics`, and **Top-8 Strike Buildup (`LB/SB/SC/LU`)**.
4. **Real Option `+20 pt` Excursion (`option_chains` / `option_chains_history`):**
   - Measure `Entry LTP`, `MFE` (did `+20 pts` hit?), `MAE` (did it dip past `-30`?), and **Time-to-`+20p`**.
5. **Loss Root-Cause Tagging:**
   - Classify every loser: `EVENT_SPIKE (>80p Risk)`, `MISSING_OI (0%)`, `CHOP_BOX`, `CLIMAX_90+ (>60p VWAP)`, or `OPPOSING_ICEBERG`.
6. **Multi-Day Regression Gate:**
   - Never add a rule from 1 day alone. Backtest any proposed rule across **19–37+ days**; only keep if it increases multi-day Win Rate toward **`85%+`** without choking good morning trades.

---

## 3. Rolling Daily Audit Log

- **2026-11-26 (Sensex Monthly Expiry):** Morning winners (`09:55`, `10:20`) missed in live sync; `14:15` bottom-short lost (`-16.4p`). *Action:* Added `120p` VWAP extension cap + real `option-snapshot` cache.
- **2026-11-27 (Fri):** Backend `2W/0L (+70.4p)`. Live UI `13:55` Mean-Rev fought `-78.7%` OI wall; `10:35` Bull Abs broke at `10:50`. *Action:* Added Mean-Rev OI Wall guard, 5m-only ZeroClick lock, `trade_engine_settings` DB history, and `FAILED_ABSORPTION` detection.
- **2026-11-30 (Mon):** Live `12:05` `BUY 25900 CE` trailed to T1 (`+73.8p` spot), confirmed by `12:00` `FAILED_BEAR_ABSORPTION`.
- **2026-12-01 (Nifty Expiry):** `order_flow_liquidity_alerts` (`192` alerts) + 12-day Order Flow study completed (`BUY_EXPLOSION 67.7%`, `FAILED_BULL_ABS + Bear 77.8%`). *Action:* Widened `VOL_COMPRESSION` & added Absorption follow-through gate.
- **2026-12-02 (Wed):** Post-gap `-185p` open followed by 5h `112p` range box (`73 BID` vs `70 ASK` Iceberg). UI had `4` uncapped trades (`-₹4,075`) due to `maxDailyTrades=0` & `0%` OI Squeeze. *Action:* Built **Option-Premium Exit Mode** (`SL -30 | T1 +30 | +40->30 | T2 +50 | Runner Trail`).
- **2026-12-03 (Thu):** `5W / 0L (+96.1p / +₹18,727)` using new Option-Premium Exit (`+40->30` & `Runner Trail`). 14-day correlation proved `Score 80–89%` (`63.2% WR, +20.4p`) vs `90%+` climax (`40% WR, -7.5p`).
- **2026-12-04 (Fri, RBI Policy):** `10:00` `164.4p` policy spike stopped out (`-₹13,798`); `10:40` won (`+₹1,804`). *Action:* Implemented Climax Scaling (`1L`) + OI `0%` guard; 19-day `Risk <= 80p` + `TP +20 / SL -30` study hit **`88.9%` WR (`16W / 2L`)** and **`90.0%` WR (`9W / 1L`)** when `Opt >= 65%`.
