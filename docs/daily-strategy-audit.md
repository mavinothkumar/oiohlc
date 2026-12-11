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
| **Opposing Absorption Veto (`BEAR` on `BULL_ABSORPTION` / `BULL` on `BEAR_ABSORPTION`) — `ACTIVE`** | **Saves `+160.2p` (`+₹31,217`)** across `39` V2 trades (`6` opposing trades: `3W/3L, -160.2p` vs `33` clean: `20W/13L, +564.0p`) | Never short directly into `BULL_ABSORPTION` (Dec 4 `-159.3p`, Dec 7 `-42.4p`, Dec 8 `-22.0p`) or buy into `BEAR_ABSORPTION`. Controlled by `entry_f6_depth`. |
| **Daily Cap (`maxDailyTrades: 1`) vs Discovery Mode (`0 = Uncapped`)** | `1 Trade/Day`: `62.5% WR (+352.8p)` vs `59.0%` uncapped; `<12:00` + `Opt>=65%`: **`5W / 0L (100% WR, +210.5p)`** | **Keep `maxDailyTrades: 0` (Uncapped) during telemetry/discovery phase** so all valid setups are observed daily; use `1 Trade/Day` + `DIAMOND/GOLD` sizing when ready to lock live capital. |
| **`0-DTE` Expiry Option-Leg Preference** | Dec 8 (`26000 PE SELL` @ `30.45` capped at `+18.9p` vs `BUY CE` `+46.9p` to `+112.2p`) | On expiry day, avoid selling options with premium `< ₹35` (max gain `< +20p/+30p` targets); prefer `BUY` 1-ITM/ATM. |
| **Active 30-Depth Delta (`|Net Δ| >= 5k` vs Flat `< 5k`) — `MONITORING`** | `41` V2 trades: `|Δ| >= 5k` = **`69.2% WR (+425.5p / +₹83,026)`** vs Flat `|Δ| < 5k` = **`44.4% WR (-25.7p / -₹5,059)`** (`No Data`: `33.3% WR, -10.5p`) | Breakout candles with high volume but flat/negative delta (e.g., Dec 9 `09:40` `46.6k` vol, `Δ -1,151` into `114x ASK Iceberg`) signal hidden absorption/chop. Observe before hard-gating. |

---

## 2. Daily Granular Investigation Checklist (Post-Market `15:30+ IST`)

1. **Macro, Event & Regime Check:**
   - Is today **RBI Policy / Budget / Fed / Major Macro**? (Rule: **Hold / No Trade during the `09:55–10:15` announcement window** until volatility settles and `Risk <= 80p`.)
   - **Market Timing Note (From Dec 7, 2026):** Exchange closing extends to `15:40 / 15:45`; keep our `endTime = '14:45'` entry cutoff and **auto square-off all open trades at `15:15` (`ACTIVE` in V2 engine)**.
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
   - Classify every loser: `EVENT_SPIKE (>80p Risk)`, `MISSING_OI (0%)`, `CHOP_BOX`, `CLIMAX_90+ (>60p VWAP)`, `OPPOSING_ICEBERG`, or `ROLLING_VWAP_REJECTION` *(note: check if Rejection at YD/Rolling FUT VWAP coincided with Opposing Iceberg / Negative Delta — do NOT hard-veto Rolling VWAP alone, as `41`-trade test showed `3W/0L, +189.1p` when momentum breaks through it)*.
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
- **2026-12-07 (Mon):** Range day (`172.6p`). Backend `1W/1L (-7.4p / -₹1,432)`: `10:25` BULL won (`+11.3p / +₹2,205` via Stagnation Trail, `Opt 62%` = Silver); `12:20` BEAR lost (`-18.7p / -₹3,637`) right into a `-70.8k BULL_ABSORPTION` bottom (`25677.0`). *Takeaway:* `1 Trade/Day` rule would have locked `+₹2,205` green and skipped the `12:20` midday trap.
- **2026-12-08 (Tue, NIFTY Weekly Expiry):** Trend-reversal day (`268.1p` range: `25885.15 -> 26142.05 -> 25915.50`). Backend `1W/1L (-6.1p / -₹1,188)` (`0` ZeroClick V2 alerts): `10:20` `BULL` hit T1 (`+3.4p` SELL / `-0.5p` BUY cost exit; real `26100 CE` `+36.75p` by `10:30`, MFE `+46.9p`; `10:15` `DIAMOND 3/3` `26000 CE` `+41.65p` in 5m, MFE `+112.2p`), while `13:00` `BEAR` (`Opt 35%`, `OI +18.5% MILD_BULL`, `BULL_ABSORPTION -29.9k`) hit SL at `13:10` (`-9.5p` SELL / `-12.5p` BUY, `-₹1,853 / -₹2,447`). *Takeaway:* Both **1 Trade/Day** and **`Opt >= 65%`** rules would have kept the `10:15/10:20` morning winner and skipped the `13:00` SL.
- **2026-12-09 (Wed):** Post-FII `-₹10,230 Cr` selloff day (`201.6p` range: `25937.90 -> 26041.85 (09:45) -> 25840.20 (13:55) -> 25910.00`). Backend `1W/1L (-4.9p / -₹971)` (`0` ZeroClick V2 alerts): `09:45` `BULL` (`Stk 87.9%, Opt 78%, OI +13.2% SQUEEZE`) bought the exact day high (`26036.65` vs `26041.85`) right at **Dec 8's `26040–26050` VWAP/breakdown supply ledge**, straight into `5` `SPOOF BID` walls (`09:30–09:39`) + a **`114.0x` `ASK ICEBERG` at `26168.90` (`09:43:56`)** with negative 30-Depth delta (`-1,151` on `46.6k` vol), while **Financials (`37.7%` wt, `HDFCBANK -5.53p`, `ICICIBANK -4.19p`) rolled over `-14.42p`** and Trending OI lagged bullish (`+38.9%` at `09:45`). Hit SL in `5m` (`-11.3p/-14.5p`, `-₹5,045`; real `26000 CE` MFE `+0.0p`, MAE `-98.1p`, `SL -30` @ `10:00`). `10:25` `BEAR` (`Stk 85.9%, Opt 77%`) hit T1 (`+6.4p/+4.9p` cost exit at `11:30`; real `26000 CE SELL` `+41.2p` MFE, `25900 PE BUY` `+28.4p` MFE). *Discovery:* Across `41` V2 trades, Flat 30-Depth Delta (`|Δ| < 5k`) hits only **`44.4% WR (-25.7p)`** vs **`69.2% WR (+425.5p)`** when `|Δ| >= 5k`.
- **2026-12-11 (Fri):** Post-FII `+₹4,985 Cr` / DII `+₹3,944 Cr` (`2026-12-10`) huge **`400.4p` rally** (`25590.35 -> 25549.90 -> 25950.35 -> 25946.50`). Backend `1W/1L (-19.1p / -₹3,710)` (`0` ZeroClick V2 alerts): `11:15` `BEAR` (`Stk 92.3%, Opt 63% <65%, OI +23.4% MILD_BULL`, `Flat Δ -1,294` right after `11:00` `FAILED_BEAR_ABSORPTION`) hit SL at `11:40` (`-22.3p/-29.5p`, `-₹10,100`; real `25700 CE` `-30.2p` @ `11:45`, `25600 PE` `-37.25p` @ `12:20`). Afternoon `+250p` rally (`12:35` `BULL` `Δ +79.6k`, `12:45` `+180k BUY EXPLOSION`) was capped by `vwapMaxWithTrendPts: 120` until `14:00` `SQUEEZE_BREAKOUT` (`Stk 92.6%, OI +87.5% CU -15.9%`, `13:55 Δ +54.4k`, `14:00 FAILED_BEAR_ABS +110.3k`), where real `25900 CE` hit `+26.8p` (`TP +20`) in `10m` (`14:10`) while backend trailed to `TARGET_1_COST` (`+3.2p/+2.5p`). *Reinforcement:* `Flat 30-Depth (|Δ| < 5k)` lost again (`4W/6L, 40.0% WR`).
