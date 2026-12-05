# Enterprise FII/DII Institutional Pattern & Order-Flow Strategy Plan (`OrderFlowLab`)

> **Goal:** Build a completely isolated, enterprise-grade **FII/DII Institutional Pattern & Order-Flow Lab** (`app/Services/OrderFlowLab/`) — separate from [AutoTradingV2Engine.php](file:///d:/localserver/oiohlc/app/Services/Backtest/AutoTradingV2Engine.php) — that identifies **what pattern is currently running in real time**, scores its **institutional strength (`0–100`)** using live tick / 30-depth / OI / Stock Breadth data, and prescribes **exact entries, invalidations (SL), and multi-stage exits** both **Standalone** and **Combined with V2**.

---

## 1. Corpus Analyzed (100% Grounded Knowledge Base)
* **Total videos screened:** 360 downloaded Shorts across `@ChartTactix` (266) and `@imperialresearchofficial` (94), plus the Darius FX Volume/Delta/TPO video (`tttttt-1.mp4`).
* **Unique concept videos analyzed:** **247** (`163` ChartTactix + `84` Imperial Research), skipping quiz/recap clips.
* **High-codeability rules (`score >= 4/5`):** **199 deterministic rules** extracted into [video_knowledge_base.json](file:///C:/Users/mavin/.gemini/antigravity/brain/f8d418dd-c25e-4c9e-8376-e68f35514ec3/scratch/video_knowledge_base.json), spanning:
  * `FVG_iFVG_BPR` (46) · `LiquiditySweep` (37) · `MultiTimeframe_Bias` (35) · `Candlestick_Context` (30) · `Entry_Exit_SL` (28) · `MarketStructure_CISD` (26) · `OrderBlock_Breaker` (16) · `CRT_DailyRange` (11) · `Volume_Delta_TPO` (5)

---

## 2. How FIIs & DIIs Operate vs. Retail (The Core Thesis)

Retail traders place stop-losses at **obvious swing highs/lows, PDH/PDL, equal highs/lows, 3-touch S/R, and opening range edges**, and chase **breakout candles** or **unfiltered FVGs**.  
Institutions (FII/DII) require liquidity to fill size, so they execute a repeatable 4-phase cycle:
1. **Locate Liquidity:** Target clustered stops (`PDH/PDL`, `Equal H/L`, `3-Touch S/R`, `1H CRT` extremes).
2. **Sweep & Absorb:** Push price just past the level to trigger retail stops (`wick` beyond level), **absorb** the forced orders with resting limit orders (`30-Depth Icebergs` + `Aggressive Delta vs. Flat Price`), and **close back inside** (`Candle Sweep Flip` / `CISD`).
3. **Displace & Leave Imbalance:** Drive price away fast, leaving **TPO Single Prints**, **LVNs**, **FVGs / BPRs**, or **High-Value Order Blocks / Breaker Blocks**.
4. **Deliver IRL ↔ ERL:** Ride the move from **Internal Range Liquidity (FVG/OB/Discount)** to **External Range Liquidity (opposing swing / 50% / PDH-PDL / next HVN)** until opposing absorption or unmitigated opposing FVG stops delivery.

> [!IMPORTANT]
> **Our Unfair Advantage in `oiohlc`:** Unlike Forex/Spot Gold (where volume is only tick-count), we have **real NIFTY Futures exchange volume**, **30-depth `ASK`/`BID` trade prints (`order_flow_traded_volumes`)**, **Iceberg alerts**, **Options OI Buildup**, and **50-stock Breadth**. We can verify *in real time* whether an FVG/Sweep/CRT pattern actually has FII/DII money behind it.

---

## 3. The 6-Layer Enterprise Architecture (`OrderFlowLab`)

### Layer 1: Higher-Timeframe Bias & Daily Playbook (`09:15 IST` Pre-Market + Live)
1. **6-Case Daily Candle Science Bias** (from `DAILY BIAS GUIDE` & `Simple way to understand Daily Bias`):
   * `Close[D-1] > High[D-2]` → **Bullish Bias** (draw: `PDH` / HTF `ERL`).
   * `High[D-1] > High[D-2] && Close[D-1] < High[D-2]` → **Bearish Pullback/Reversal Bias** (draw: `PDL` / unmitigated Daily `IRL`).
   * `High[D-1] > High[D-2] && Close[D-1] < Low[D-2]` → **Strong Bearish**.
   * `Low[D-1] < Low[D-2] && Close[D-1] > High[D-2]` → **Strong Bullish**.
   * **Inside Bar** (`High[D-1] <= High[D-2] && Low[D-1] >= Low[D-2]`) or **Double-Sweep Outside Bar** (`High > PrevHigh && Low < PrevLow` closing inside) → **No-Trade / Caution Regime** unless `1H` structure resolves it.
2. **PDH / PDL / 50% Equilibrium Zones:**
   * Above `50%` (`(PDH + PDL)/2`): prioritize **PDH Sweep Shorts** (or PDH Breakout Holds).
   * Below `50%`: prioritize **PDL Sweep Longs** (or PDL Breakdown Holds).
   * Chopping inside **`50% ± buffer`** with balanced Icebergs → **`CHOP_EQUILIBRIUM` (NO TRADE)**.
3. **15m Opening Range (`09:15–09:30 IST`) & 1H CRT Box:**
   * Track `OR High / OR Low` (`09:15–09:30` 15m candle) and each completed **1H candle High/Low** (`CRT_HIGH`, `CRT_LOW`, `CRT_50%`) as active intraday liquidity magnets.

---

### Layer 2: Structural Liquidity & Order-Flow Map (Price-Level Engine)
Computed continuously on **NIFTY Futures** (`1m` / `5m` candles + `order_flow_traded_volumes`):

1. **Swing Points & Liquidity Pools:**
   * Exact 3-candle Swing High/Low (`high[i] > high[i-1] && high[i] > high[i+1]`).
   * **Equal Highs / Equal Lows** (within `3–5 pts` tolerance) & **3-Touch Weak S/R** (shrinking bounce amplitude → high-probability sweep target).
2. **FVG, iFVG, BPR & Suspension Blocks:**
   * **3-Candle FVG:** Bullish (`C1.high < C3.low`), Bearish (`C1.low > C3.high`).
   * **FVG Quality Classification (Candle 3 Rule):**
     * *Pullback FVG:* `C3.close` inside `C2` wick → expect retrace to `50%` midpoint.
     * *Breakaway Gap:* `C3.close` far beyond `C2.high/low` → momentum continuation, do not wait for deep retrace.
     * *Weak/Failing FVG Filter:* Discard if `>= 2` candles close past `50%` midpoint, price lingers/consolidates inside, or an opposing FVG overlaps it.
   * **iFVG (Inverse FVG):** Full body close beyond an FVG flips support ↔ resistance (invalidated if the very next candle closes back across it).
   * **BPR (Balanced Price Range — Highest Priority):** Displacing through an FVG and immediately leaving an overlapping opposing FVG. Allows **direct entry without waiting for MSS**.
   * **Mitigated vs. Unmitigated Opposing FVG Gate:** Ignore opposing FVGs that already completed an `IRL → ERL` cycle; treat **unmitigated opposing FVGs** in the path of the trade as hard **obstacles / T1 partial targets**.
3. **High-Value Order Blocks & Unicorn (Breaker + FVG):**
   * **High-Value OB (5-Check):** (1) Swept prior liquidity, (2) Displacement + FVG, (3) Body-close MSS/BOS, (4) Fresh/unmitigated, (5) In Discount (`< 50%`) for longs / Premium (`> 50%`) for shorts.
   * **Breaker Block / Unicorn:** Failed OB after a liquidity sweep + displacement + overlapping FVG.
4. **Developing Volume Profile + Delta Profile + TPO (The Darius FX / Institutional Layer):**
   * **Volume Profile (5–10 pt Futures bins):** `POC`, `VAH/VAL` (70% volume), `HVN` (walls/targets), `LVN` (fast-travel zones).
   * **TPO Profile (`30m` blocks, plus `5m` micro-TPO):** Fat TPO = accepted value; **Single Prints** (1 time block) = fast rejection.
   * **Trap Filter:** Heavy Volume + Thin TPO = *size passing through* (do not treat as S/R).
   * **Stacked A+ Zone:** `LVN` + `TPO Single Prints` + `Delta Outlier` aligned at one price level.

---

### Layer 3: Real-Time Pattern State Machine ("What Pattern Is Running?")
On every `5m` bar close (and `1m` refinement inside active POIs), the engine classifies the **live active pattern**:

| Pattern ID | Exact Mechanical Trigger | Institutional Meaning |
| :--- | :--- | :--- |
| **`PATTERN_1_PDH_PDL_SWEEP`** | Price above/below `50%` sweeps `PDH`/`PDL` (wick only or 2-bar Out-&-In close) + **Candle Sweep Flip** or `5m` **CISD** | Stop-run at day extreme; FIIs fading trapped breakout retail |
| **`PATTERN_2_CRT_RECLAIM`** | `5m` sweeps `1H CRT High/Low` and closes back inside + internal `15m`/`5m` **CHoCH/CISD** | 1H range manipulation complete; targeting `CRT 50%` → opposite extreme |
| **`PATTERN_3_ICT_2022_MODEL`** | `1H` Bias + Session Sweep (`09:30–11:30` or `13:30–14:45`) + **Displacement MSS** (body close) + Retrace into **Discount/Premium FVG** | Textbook institutional reversal/continuation sequence |
| **`PATTERN_4_BPR_OR_UNICORN`** | Sweep inside HTF POI + impulsive flip creating **BPR** (overlapping FVGs) or **Unicorn** (Breaker + FVG) | High-speed delivery shift; enter on BPR/Unicorn retest without waiting for MSS |
| **`PATTERN_5_INDUCEMENT_OB`** | After BOS, price forms shallow pullback (Inducement), sweeps that Inducement into **High-Value OB / deeper FVG** | Avoids early retail entry; enters where FIIs fill remaining size |
| **`PATTERN_6_TRAP_VS_BREAKOUT`** | Equal H/L or OR breakout evaluated by **3 Checks**: (1) C1 close inside = `TRAP`; (2) C1+C2 hold outside + (3) Retest bounce = `TRUE_BREAKOUT` | Separates real trend expansion from stop-hunt fakeouts |
| **`PATTERN_7_STACKED_ABSORPTION`** | Price taps **LVN + Single Print + Delta Outlier** (or HTF FVG) + `BULL/BEAR_ABSORPTION` or `FAILED_ABSORPTION` on 30-depth | Direct order-flow proof of resting institutional limit orders |
| **`NO_TRADE_CHOP_BOX`** | Price inside `50% ± buffer` / Fat TPO POC, `BID ≈ ASK Icebergs`, or Inside/Double-Sweep Daily bar with no displacement | Protects win rate (`85%+` goal) by staying flat in chop |

---

### Layer 4: FII / DII Confirmation & Strength Score (`0–100`)
A pattern alone is **a clue, not a promise**. Every active pattern is scored `0–100`:
* **Structure & Location (`0–35 pts`):** HTF alignment (`1D/1H` agree = +15), Discount/Premium (`<50%` / `>50%` = +10), Unmitigated path (0 opposing FVGs in front = +10).
* **Candle & Internal Anatomy (`0–20 pts`):** Candle Sweep Flip (+10), `1H` bar internal `15m` sequential displacement/sweep (+10), **SMT Divergence** (NIFTY Spot vs. NIFTY Futures or BankNifty failing to confirm the extreme).
* **Live Tick / 30-Depth Order Flow (`0–25 pts`):** `BULL/BEAR_ABSORPTION` or `FAILED_ABSORPTION` (+15), `5m Net Delta` / `CVD` impulse (+10), Stacked `LVN + Single Print` (+10 cap 25).
* **Indian Market Macro (`0–20 pts`):** Options OI Skew & Strike Buildup (`LB/SB/SC/LU`) aligned (+10), Stock Breadth % aligned (+10).

**Decision Thresholds:**
* **`80–100` (Prime FII/DII A+):** Full/scaled conviction (`4–5 lots` if morning `< 12:00` and `Risk <= 80p`).
* **`65–79` (Standard Setup):** Standard `2–3 lots`.
* **`< 65` or `Unmitigated Opposing FVG Blocking` or `50% Chop`:** **VETO / WAIT.**

---

### Layer 5: Entries, Invalidation (SL), and Multi-Stage Exit Playbook

#### A. Entry Rules (Never Chase Displacement)
* **Standard:** Limit/confirmation entry on retrace into `FVG` (`50%` midpoint if FVG is large), `BPR`, `Unicorn`, or `Inducement OB` after **Candle Sweep Flip** or **CISD** close.
* **Aggressive (Order-Flow Confirmed):** Immediate entry on **Candle Sweep Flip** / **BPR** close if `30-Depth Absorption` or `FAILED_ABSORPTION` fires simultaneously.

#### B. Invalidation & Stop-Loss (Close > Wick)
* **Structural SL:** Always beyond the **swept swing extreme** (or **outer SMT swing** / **last protected HL/LH**), *never* tightened arbitrarily inside an FVG.
* **Option-Premium Hard Cap:** Retain your proven **`-₹30` Option-Premium hard SL** on ATM options so freak spikes never blow up capital.
* **Early Exit / Invalidation:** Close immediately if a `5m` candle **closes its body** completely beyond the POI / OB / FVG outer boundary (wicks alone do not invalidate).

#### C. Multi-Stage Exit & Target Engine
1. **Target 1 (Partial + Breakeven Trigger):**
   * Nearest **local ERL** (prior swing high/low), **`50%` Equilibrium** (PDH/PDL/CRT midpoint), or **nearest Unmitigated Opposing FVG** / **+20–30 Option Points** → book partial & move SL to breakeven (prevents IRL-return stop-outs).
2. **Target 2 (Main Structural Draw):**
   * **Next Futures HVN** (or **POC**), opposite **CRT / PDH / PDL** extreme, or **`+40 → lock +30` / `+50` Option Points**.
3. **Runner Trail:**
   * Trail behind successive `5m` **CISD / protected swings** until opposing **30-Depth Absorption** or `15:15 IST` cutoff.

---

## 4. Phased Implementation & Validation Plan (`OrderFlowLab`)

> [!NOTE]
> All components below live in **`app/Services/OrderFlowLab/`** and a dedicated **`order_flow_lab_*`** table/command — **zero edits to `AutoTradingV2Engine.php`**.

* **Phase 1 — Data Audit & Core Profile/Structure Builders:**
  * Verify `order_flow_traded_volumes` & 1m Futures candle coverage across your 20–37+ test dates.
  * Build `StructureDetector` (`Swing`, `BOS/MSS`, `CISD`, `FVG/iFVG/BPR`, `OB/Breaker`, `PDH/PDL/50%`, `1H CRT`) + `MarketProfileBuilder` (`Volume Profile HVN/LVN/POC` + `TPO Single Prints` + `Price-Bucketed Delta`).
* **Phase 2 — Pattern State Machine & Backtest Harness:**
  * Implement `PatternRadarEngine` (Layers 3–5) + Artisan command `php artisan lab:backtest --from=... --to=... --mode=standalone|v2_confluence`.
  * Compare **Mode A (Lab Standalone)** vs. **Mode B (V2 Baseline)** vs. **Mode C (V2 + Lab Confluence)** using real `option_chains_history` `+20p / -30p` & multi-stage exits.
* **Phase 3 — Live Tick Radar UI & ZeroClick Integration:**
  * Add a live **"Active Pattern & FII/DII Strength Radar"** panel showing the currently running pattern, `0–100` score, active `HVN/LVN/FVG/PDH/PDL` levels, and `ENTER / WAIT / VETO` guidance.
