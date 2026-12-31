@extends('layouts.app')

@section('title', 'NIFTY CPR Intelligence & DOM-30 Radar')

@section('content')
<div id="cpr-app" class="min-h-screen bg-slate-950 text-slate-100 rounded-xl border border-slate-800 shadow-2xl overflow-hidden">
    {{-- ═══════════ TOP COMMAND BAR ═══════════ --}}
    <div class="px-4 py-3 bg-slate-900/90 border-b border-slate-800 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-lg bg-gradient-to-br from-emerald-500/30 to-cyan-500/20 border border-emerald-500/40 flex items-center justify-center text-emerald-300 font-bold text-sm">
                CPR
            </div>
            <div>
                <h1 class="text-base font-bold tracking-tight text-white flex items-center gap-2">
                    NIFTY CPR Intelligence Engine
                    <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">DOM-30 + OI + VWAP</span>
                </h1>
                <p class="text-[11px] text-slate-400">
                    Live poll: <b class="text-cyan-300">10s</b> • DOM-30 &amp; 1m scan: <b class="text-emerald-300">1m</b> • Cron pipeline: <b class="text-amber-300">5m</b> (<code>live:refresh-5m</code>) • Auto-alarm &amp; logging enabled
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 text-xs">
            <label class="flex items-center gap-1.5 bg-slate-950 border border-slate-700 rounded-lg px-2 py-1">
                <span class="text-slate-400">Date</span>
                <select id="cpr-date-select" class="bg-transparent text-slate-100 focus:outline-none text-xs">
                    @foreach(($initialData['meta']['available_dates'] ?? []) as $d)
                        <option value="{{ $d }}" @selected(($initialData['meta']['trade_date'] ?? '') === $d) class="bg-slate-900">{{ $d }}</option>
                    @endforeach
                </select>
            </label>

            <label class="flex items-center gap-1.5 bg-slate-950 border border-slate-700 rounded-lg px-2 py-1" title="DOM-30 Level Watch Distance (points)">
                <span class="text-slate-400">Zone ±</span>
                <input id="cpr-proximity" type="number" min="3" max="100" step="1" value="{{ $proximity ?? 15 }}" class="w-12 bg-transparent text-amber-300 font-semibold text-center focus:outline-none">
                <span class="text-slate-500">pts</span>
            </label>

            <button id="btn-sound-toggle" type="button" class="px-2.5 py-1.5 rounded-lg border border-emerald-500/40 bg-emerald-500/10 text-emerald-300 font-medium hover:bg-emerald-500/20 transition cursor-pointer">
                🔊 Alarm ON
            </button>

            <button id="btn-autopoll" type="button" class="px-2.5 py-1.5 rounded-lg border border-cyan-500/40 bg-cyan-500/10 text-cyan-300 font-medium hover:bg-cyan-500/20 transition cursor-pointer">
                ⟳ Live 10s
            </button>

            <button id="btn-refresh" type="button" class="px-2.5 py-1.5 rounded-lg border border-slate-700 bg-slate-800 text-slate-200 hover:bg-slate-700 transition cursor-pointer">
                Refresh
            </button>

            <button id="btn-zen-mode" type="button" onclick="window.toggleGlobalZenMode()" class="zen-mode-toggle-btn px-2.5 py-1.5 rounded-lg bg-slate-950 border border-slate-800 text-slate-300 hover:bg-slate-800 transition cursor-pointer">
                <span class="zen-btn-icon">⛶</span> <span class="zen-btn-label">Zen</span>
            </button>
        </div>
    </div>

    {{-- ═══════════ KPI STRIP ═══════════ --}}
    <div id="kpi-strip" class="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-7 gap-2 p-3 bg-slate-950 border-b border-slate-800/80"></div>

    {{-- ═══════════ TABS BAR ═══════════ --}}
    <div class="px-3 pt-2 bg-slate-900/50 border-b border-slate-800 flex flex-wrap items-center gap-1">
        <button data-tab="radar" class="cpr-tab px-3 py-2 text-xs font-semibold rounded-t-lg border-b-2 border-emerald-400 text-emerald-300 bg-slate-900 cursor-pointer">
            Live Radar &amp; Signals
        </button>
        <button data-tab="dom30" class="cpr-tab px-3 py-2 text-xs font-semibold rounded-t-lg border-b-2 border-transparent text-slate-400 hover:text-slate-200 cursor-pointer">
            DOM-30 Level Watch <span id="badge-inzone" class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] bg-amber-500/20 text-amber-300">0</span>
        </button>
        <button data-tab="vcpr" class="cpr-tab px-3 py-2 text-xs font-semibold rounded-t-lg border-b-2 border-transparent text-slate-400 hover:text-slate-200 cursor-pointer">
            Virgin CPR (15d) <span id="badge-vcpr" class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] bg-violet-500/20 text-violet-300">0</span>
        </button>
        <button data-tab="alerts" class="cpr-tab px-3 py-2 text-xs font-semibold rounded-t-lg border-b-2 border-transparent text-slate-400 hover:text-slate-200 cursor-pointer">
            Alert Logs &amp; Backtest <span id="badge-alerts" class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] bg-cyan-500/20 text-cyan-300">0</span>
        </button>
        <button data-tab="backtest" class="cpr-tab px-3 py-2 text-xs font-semibold rounded-t-lg border-b-2 border-transparent text-slate-400 hover:text-slate-200 cursor-pointer">
            Verified Backtest (R1–R3)
        </button>

        <div class="ml-auto text-[11px] text-slate-500 pb-1.5 flex items-center gap-2">
            <span id="status-updated">—</span>
        </div>
    </div>

    {{-- ═══════════ TAB PANELS ═══════════ --}}
    <div class="p-3 space-y-4">
        {{-- TAB 1: LIVE RADAR & SIGNALS (75% Left Chart / 25% Right Tier Stack) --}}
        <div id="tab-radar" class="cpr-panel">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-3 items-start">
                {{-- LEFT ~75%: MAIN INTERACTIVE CHART + COMPACT CONTEXT --}}
                <div class="lg:col-span-8 xl:col-span-9 space-y-3 min-w-0">
                    <div class="bg-slate-900/90 border border-slate-800/90 rounded-xl overflow-hidden shadow-xl">
                        <div class="px-3.5 py-2.5 border-b border-slate-800/90 bg-slate-950/60 flex flex-wrap items-center justify-between gap-2 text-xs">
                            <div class="flex flex-wrap items-center gap-2 min-w-0">
                                <h3 class="font-bold uppercase tracking-wider text-white flex items-center gap-1.5">
                                    <span>NIFTY 50</span>
                                    <span id="chart-tf-label" class="text-cyan-300">5m</span>
                                </h3>
                                <span id="chart-expiry-badge" class="text-[10px] px-2 py-0.5 rounded-full bg-slate-800 text-slate-300 font-semibold">—</span>
                                <span id="chart-live-badge" class="hidden text-[10px] px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-300 border border-emerald-500/35 font-semibold flex items-center gap-1">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                    <span id="chart-live-text">LIVE</span>
                                </span>
                                <div class="inline-flex items-center rounded-lg bg-slate-950 border border-slate-800 p-0.5 ml-1">
                                    <button id="btn-tf-5m" type="button" class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-cyan-500/20 text-cyan-300 border border-cyan-500/30 transition cursor-pointer">5m</button>
                                    <button id="btn-tf-1m" type="button" class="px-2 py-0.5 rounded-md text-[10px] font-bold text-slate-400 hover:text-slate-200 border border-transparent transition cursor-pointer">1m</button>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-1.5 text-[10px]">
                                <label class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-slate-950 border border-slate-800 text-cyan-300 hover:border-cyan-500/40 cursor-pointer select-none"><input id="chk-cpr" type="checkbox" checked class="accent-cyan-400 w-3 h-3"> CPR</label>
                                <label class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-slate-950 border border-slate-800 text-amber-300 hover:border-amber-500/40 cursor-pointer select-none"><input id="chk-pdhl" type="checkbox" checked class="accent-amber-400 w-3 h-3"> PDH/L/C</label>
                                <label class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-slate-950 border border-slate-800 text-rose-300 hover:border-rose-500/40 cursor-pointer select-none"><input id="chk-rs" type="checkbox" checked class="accent-rose-400 w-3 h-3"> R/S</label>
                                <label class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-slate-950 border border-slate-800 text-violet-300 hover:border-violet-500/40 cursor-pointer select-none"><input id="chk-vcpr" type="checkbox" checked class="accent-violet-400 w-3 h-3"> VCPR</label>
                                <label class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-slate-950 border border-slate-800 text-yellow-300 hover:border-yellow-500/40 cursor-pointer select-none"><input id="chk-ema" type="checkbox" checked class="accent-yellow-400 w-3 h-3"> EMA/VWAP</label>
                                <span class="h-4 w-px bg-slate-800 mx-0.5 hidden sm:inline-block"></span>
                                <button id="btn-chart-center" type="button" title="Center candles in viewport" class="px-2 py-1 rounded-md bg-slate-950 border border-slate-700 text-slate-200 hover:border-cyan-500/50 hover:text-cyan-300 transition cursor-pointer font-semibold">Center</button>
                                <button id="btn-chart-fit" type="button" title="Fit all loaded candles" class="px-2 py-1 rounded-md bg-slate-950 border border-slate-700 text-slate-300 hover:border-slate-500 hover:text-white transition cursor-pointer font-semibold">Fit</button>
                            </div>
                        </div>
                        <div class="relative w-full bg-slate-950">
                            <div id="nifty-cpr-chart" class="w-full h-[460px] lg:h-[560px] xl:h-[620px] bg-slate-950"></div>
                            <div id="chart-candle-meta" class="pointer-events-none absolute top-2 left-3 z-10 text-[10px] font-mono text-slate-400 bg-slate-950/75 backdrop-blur-sm border border-slate-800/80 rounded px-2 py-0.5">—</div>
                        </div>
                    </div>

                    {{-- COMPACT PIVOT & HTF CONTEXT BELOW CHART (LEFT COLUMN) --}}
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div class="bg-slate-900/80 border border-slate-800/90 rounded-xl p-3">
                            <h3 class="text-[11px] font-bold uppercase tracking-wider text-slate-300 mb-2 flex items-center justify-between">
                                <span>Today's Key CPR &amp; Pivot Map (Spot)</span>
                                <span class="text-[10px] font-normal text-slate-500">Live levels</span>
                            </h3>
                            <div id="pivot-map-grid" class="grid grid-cols-3 sm:grid-cols-4 gap-1.5 text-xs"></div>
                        </div>
                        <div class="bg-slate-900/80 border border-slate-800/90 rounded-xl p-3">
                            <h3 class="text-[11px] font-bold uppercase tracking-wider text-slate-300 mb-2 flex items-center justify-between">
                                <span>Higher-Timeframe &amp; OI Context</span>
                                <span class="text-[10px] font-normal text-slate-500">Weekly / Monthly / Flow</span>
                            </h3>
                            <div id="htf-context-box" class="space-y-1.5 text-xs"></div>
                        </div>
                    </div>
                </div>

                {{-- RIGHT ~25%: STACKED TIER S / TIER A / TIER B SIGNAL RAIL --}}
                <aside class="lg:col-span-4 xl:col-span-3 min-w-0 bg-slate-900/80 border border-slate-800/90 rounded-xl overflow-hidden shadow-xl flex flex-col">
                    <div class="px-3 py-2.5 border-b border-slate-800/90 bg-slate-950/60 flex items-center justify-between gap-2">
                        <div>
                            <h3 class="text-xs font-bold uppercase tracking-wider text-white">Setup Radar</h3>
                            <p class="text-[10px] text-slate-500">Closed-bar eval · no intra-bar repaint</p>
                        </div>
                        <div id="strategy-status-summary" class="flex items-center gap-1 text-[10px] font-bold"></div>
                    </div>
                    <div id="strategy-cards" class="p-2.5 space-y-3 lg:max-h-[780px] xl:max-h-[840px] lg:overflow-y-auto"></div>
                </aside>
            </div>
        </div>

        {{-- TAB 2: DOM-30 LEVEL WATCH --}}
        <div id="tab-dom30" class="cpr-panel hidden space-y-4">
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-3">
                <div class="xl:col-span-2 bg-slate-900/70 border border-slate-800 rounded-xl overflow-hidden">
                    <div class="px-3 py-2 border-b border-slate-800 flex items-center justify-between">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-amber-300">Level Proximity &amp; DOM-30 Reaction Radar</h3>
                        <span class="text-[11px] text-slate-400">Triggers alarm &amp; logs when price enters ±zone with DOM-30 confirmation</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-xs">
                            <thead class="bg-slate-950 text-slate-400 uppercase text-[10px]">
                                <tr>
                                    <th class="px-3 py-2 text-left">Level</th>
                                    <th class="px-2 py-2 text-left">Group</th>
                                    <th class="px-2 py-2 text-right">Spot Price</th>
                                    <th class="px-2 py-2 text-right">Fut Equiv</th>
                                    <th class="px-2 py-2 text-right">Dist (pts)</th>
                                    <th class="px-2 py-2 text-center">DOM Verdict</th>
                                    <th class="px-2 py-2 text-left">Details</th>
                                    <th class="px-2 py-2 text-center">Action</th>
                                </tr>
                            </thead>
                            <tbody id="level-watch-tbody" class="divide-y divide-slate-800/70"></tbody>
                        </table>
                    </div>
                </div>

                <div class="bg-slate-900/70 border border-slate-800 rounded-xl p-3 space-y-3">
                    <div class="flex items-center justify-between">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-cyan-300">Live DOM-30 Snapshot (NIFTY FUT)</h3>
                        <span id="dom-time" class="text-[10px] text-slate-400">—</span>
                    </div>
                    <div id="dom-metrics-panel" class="space-y-2 text-xs"></div>
                </div>
            </div>

            {{-- 1-MINUTE LEVEL TOUCH / REVERSAL TIMELINE --}}
            <div class="bg-slate-900/70 border border-slate-800 rounded-xl overflow-hidden">
                <div class="px-3 py-2 border-b border-slate-800 flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-emerald-300">1-Minute Level Touches &amp; Reversals (CPR / PDH / PDL / PDC / R1–R3 / S1–S3 / VCPR)</h3>
                    <span id="meta-1m-source" class="text-[11px] text-slate-400">Source: —</span>
                </div>
                <div class="overflow-x-auto max-h-[340px] overflow-y-auto">
                    <table class="w-full text-xs">
                        <thead class="bg-slate-950 text-slate-400 uppercase text-[10px] sticky top-0 z-10">
                            <tr>
                                <th class="px-2 py-2 text-left">1m Time</th>
                                <th class="px-2 py-2 text-left">Level</th>
                                <th class="px-2 py-2 text-right">Lvl Price</th>
                                <th class="px-2 py-2 text-right">1m Close</th>
                                <th class="px-2 py-2 text-center">Wick U/L</th>
                                <th class="px-2 py-2 text-center">Event</th>
                                <th class="px-2 py-2 text-center">Dir</th>
                                <th class="px-2 py-2 text-right">5m Move</th>
                                <th class="px-2 py-2 text-right">OBI-30 / Δ</th>
                                <th class="px-2 py-2 text-left">DOM-30 Note</th>
                            </tr>
                        </thead>
                        <tbody id="events-1m-tbody" class="divide-y divide-slate-800/70"></tbody>
                    </table>
                </div>
            </div>

            {{-- 5-MINUTE COMPLETED BAR RECAP --}}
            <div class="bg-slate-900/70 border border-slate-800 rounded-xl overflow-hidden">
                <div class="px-3 py-2 border-b border-slate-800 flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-cyan-300">5-Minute Recap — What Happened Every 5 Minutes</h3>
                    <span class="text-[11px] text-slate-400">Built from 1m spot candles + 1m DOM-30 snapshots (newest first)</span>
                </div>
                <div class="overflow-x-auto max-h-[360px] overflow-y-auto">
                    <table class="w-full text-xs">
                        <thead class="bg-slate-950 text-slate-400 uppercase text-[10px] sticky top-0 z-10">
                            <tr>
                                <th class="px-2 py-2 text-left">5m Bar</th>
                                <th class="px-2 py-2 text-right">O / H / L / C</th>
                                <th class="px-2 py-2 text-right">Move</th>
                                <th class="px-2 py-2 text-left">Levels Touched</th>
                                <th class="px-2 py-2 text-right">Δ / CVD</th>
                                <th class="px-2 py-2 text-right">OBI-30</th>
                                <th class="px-2 py-2 text-center">Ice / Rel / Swp / Spf</th>
                                <th class="px-2 py-2 text-center">Rev B/S%</th>
                            </tr>
                        </thead>
                        <tbody id="recap-5m-tbody" class="divide-y divide-slate-800/70"></tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- TAB 3: VIRGIN CPR TRACKER --}}
        <div id="tab-vcpr" class="cpr-panel hidden">
            <div class="bg-slate-900/70 border border-slate-800 rounded-xl overflow-hidden">
                <div class="px-3 py-2 border-b border-slate-800 flex items-center justify-between">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-violet-300">3-State Historical Virgin CPR Tracker (Last 15 Trading Days)</h3>
                    <span class="text-[11px] text-slate-400">Backtest Rule: Trade <b class="text-emerald-300">VIRGIN first-touch only</b> w/ strict wick ≥35%. Tested zones lost -489 pts.</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead class="bg-slate-950 text-slate-400 uppercase text-[10px]">
                            <tr>
                                <th class="px-3 py-2 text-left">Origin Date</th>
                                <th class="px-2 py-2 text-center">Age (d)</th>
                                <th class="px-2 py-2 text-right">BC (Low)</th>
                                <th class="px-2 py-2 text-right">P (Mid)</th>
                                <th class="px-2 py-2 text-right">TC (High)</th>
                                <th class="px-2 py-2 text-right">Width</th>
                                <th class="px-2 py-2 text-right">Dist from Spot</th>
                                <th class="px-2 py-2 text-center">State</th>
                                <th class="px-2 py-2 text-left">Today's Touch</th>
                            </tr>
                        </thead>
                        <tbody id="vcpr-tbody" class="divide-y divide-slate-800/70"></tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- TAB 4: ALERT LOGS & BACKTEST EXPORT --}}
        <div id="tab-alerts" class="cpr-panel hidden space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2 bg-slate-900/70 border border-slate-800 rounded-xl px-3 py-2 text-xs">
                <div class="flex items-center gap-2">
                    <span class="font-bold text-cyan-300 uppercase tracking-wider">Captured Alarms (For Future Backtest)</span>
                    <select id="alert-filter-outcome" class="bg-slate-950 border border-slate-700 rounded px-2 py-1 text-xs">
                        <option value="">All Outcomes</option>
                        <option value="PENDING">PENDING</option>
                        <option value="WIN">WIN</option>
                        <option value="SL">SL</option>
                        <option value="EOD">EOD</option>
                        <option value="SKIP">SKIP</option>
                    </select>
                </div>
                <div class="flex items-center gap-2">
                    <a id="btn-export-csv" href="{{ route('api.cpr-intelligence.alerts.export') }}" class="px-2.5 py-1 rounded bg-emerald-600/20 border border-emerald-500/40 text-emerald-300 hover:bg-emerald-600/30 transition">
                        ⬇ Export CSV
                    </a>
                    <button id="btn-clear-alerts" type="button" class="px-2.5 py-1 rounded bg-rose-600/20 border border-rose-500/40 text-rose-300 hover:bg-rose-600/30 transition cursor-pointer">
                        Clear Date Logs
                    </button>
                </div>
            </div>

            <div class="bg-slate-900/70 border border-slate-800 rounded-xl overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead class="bg-slate-950 text-slate-400 uppercase text-[10px]">
                            <tr>
                                <th class="px-2 py-2 text-left">Time</th>
                                <th class="px-2 py-2 text-left">Category</th>
                                <th class="px-2 py-2 text-left">Level / Strategy</th>
                                <th class="px-2 py-2 text-left">Event</th>
                                <th class="px-2 py-2 text-right">Spot</th>
                                <th class="px-2 py-2 text-right">OBI-30</th>
                                <th class="px-2 py-2 text-right">Delta / CVD</th>
                                <th class="px-2 py-2 text-center">Conf%</th>
                                <th class="px-2 py-2 text-center">Outcome</th>
                            </tr>
                        </thead>
                        <tbody id="alerts-tbody" class="divide-y divide-slate-800/70"></tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- TAB 5: VERIFIED BACKTEST SUMMARY --}}
        <div id="tab-backtest" class="cpr-panel hidden space-y-3">
            <div class="bg-slate-900/70 border border-slate-800 rounded-xl overflow-hidden">
                <div class="px-3 py-2 border-b border-slate-800">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-emerald-300">Honest Real-Data Backtest Summary (Rounds 1–3, SL-First Tie-Breaker)</h3>
                    <p class="text-[11px] text-slate-400 mt-0.5">
                        Evaluated directly against <b>expired_ohlc</b> real 5m NIFTY options (2024-09 → 2026-12), Out-of-Sample split ≥ 2025-11-01. Break-even for T20/SL30 is 60.0% before costs.
                    </p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead class="bg-slate-950 text-slate-400 uppercase text-[10px]">
                            <tr>
                                <th class="px-3 py-2 text-left">Strategy</th>
                                <th class="px-2 py-2 text-left">Mode</th>
                                <th class="px-2 py-2 text-right">N</th>
                                <th class="px-2 py-2 text-center">Win / SL</th>
                                <th class="px-2 py-2 text-right">Dec WR%</th>
                                <th class="px-2 py-2 text-right">OOS WR%</th>
                                <th class="px-2 py-2 text-right">Net Pts</th>
                                <th class="px-2 py-2 text-center">Verdict</th>
                            </tr>
                        </thead>
                        <tbody id="backtest-tbody" class="divide-y divide-slate-800/70"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Toast notification container --}}
<div id="cpr-toast-container" class="fixed bottom-4 right-4 z-50 space-y-2 max-w-sm"></div>

<script src="https://unpkg.com/lightweight-charts/dist/lightweight-charts.standalone.production.js"></script>
<script>
(() => {
    const API_DATA = @json(route('api.cpr-intelligence.data'));
    const API_LOG_ALERT = @json(route('api.cpr-intelligence.alerts.log'));
    const API_ALERTS = @json(route('api.cpr-intelligence.alerts'));
    const API_OUTCOME_BASE = @json(url('/api/cpr-intelligence/alerts'));
    const API_CLEAR_ALERTS = @json(route('api.cpr-intelligence.alerts.clear'));
    const API_EXPORT = @json(route('api.cpr-intelligence.alerts.export'));
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '';

    let state = {
        data: @json($initialData),
        soundOn: true,
        autoPoll: true,
        pollTimer: null,
        lastAlarmKeys: new Set(),
        activeTab: 'radar',
        chartTf: '5m',
        chart: null,
        candleSeries: null,
        emaSeries: null,
        priceLines: [],
        lastChartCount: 0,
        needsCenter: true,
    };

    function centerChart(barsCount) {
        if (!state.chart || !barsCount) return;
        const ts = state.chart.timeScale();
        if (barsCount <= 70) {
            // Center all candles horizontally with balanced left/right whitespace
            const pad = Math.max(8, Math.round(barsCount * 0.25));
            ts.setVisibleLogicalRange({ from: -pad, to: barsCount - 1 + pad });
        } else {
            // Show recent session window with generous breathing room on the right
            const viewBars = state.chartTf === '1m' ? 85 : 65;
            const rightPad = Math.max(10, Math.round(viewBars * 0.16));
            ts.setVisibleLogicalRange({ from: Math.max(-4, barsCount - viewBars), to: barsCount - 1 + rightPad });
        }
        state.needsCenter = false;
    }

    function initOrUpdateChart(d, forceRecenter = false) {
        const container = document.getElementById('nifty-cpr-chart');
        if (!container || typeof LightweightCharts === 'undefined') return;

        const use1m = state.chartTf === '1m' && (d.chart?.candles_1m?.length || 0) > 0;
        const candles = use1m ? (d.chart?.candles_1m || []) : (d.chart?.candles || []);
        const emaSrc = use1m ? (d.chart?.ema20_1m || []) : (d.chart?.ema20 || []);
        if (!candles.length) return;

        const tfLabel = document.getElementById('chart-tf-label');
        if (tfLabel) tfLabel.textContent = use1m ? '1m' : '5m';

        // Expiry badge
        const expBadge = document.getElementById('chart-expiry-badge');
        if (expBadge && d.market?.expiry?.expiry_date) {
            const e = d.market.expiry;
            expBadge.textContent = e.is_expiry_day ? `0-DTE EXPIRY (${e.expiry_date})` : `Exp ${e.expiry_date} (${e.dte} DTE)`;
            expBadge.className = e.is_expiry_day
                ? 'text-[10px] px-2 py-0.5 rounded-full bg-rose-500/20 text-rose-300 border border-rose-500/40 font-bold'
                : 'text-[10px] px-2 py-0.5 rounded-full bg-slate-800 text-slate-300 font-semibold';
        }

        // Live / forming bar indicator badge
        const liveBadge = document.getElementById('chart-live-badge');
        const liveText = document.getElementById('chart-live-text');
        if (liveBadge && liveText) {
            if (d.meta?.is_today && (d.meta?.last_1m_time || d.meta?.is_forming_bar)) {
                liveBadge.classList.remove('hidden');
                if (use1m) {
                    liveText.textContent = `1m LIVE • ${d.meta.last_1m_time || d.meta.last_bar_time}`;
                } else if (d.meta.is_forming_bar) {
                    liveText.textContent = `5m ${d.meta.last_bar_time} (${d.meta.forming_mins}/5) • 1m ${d.meta.last_1m_time}`;
                } else {
                    liveText.textContent = `LIVE • ${d.meta.last_1m_time || d.meta.last_bar_time}`;
                }
            } else {
                liveBadge.classList.add('hidden');
            }
        }

        // Candle source & latest OHLC overlay chip
        const metaEl = document.getElementById('chart-candle-meta');
        if (metaEl) {
            const last = candles[candles.length - 1];
            const srcLabel = use1m ? (d.meta?.data_source_1m || 'ohlc_quotes') : (d.meta?.candle_source || 'ohlc_5m_quotes');
            const dt = new Date((last.time + 19800) * 1000);
            const hh = String(dt.getUTCHours()).padStart(2, '0');
            const mm = String(dt.getUTCMinutes()).padStart(2, '0');
            metaEl.textContent = `${hh}:${mm}  O ${fmt(last.open)}  H ${fmt(last.high)}  L ${fmt(last.low)}  C ${fmt(last.close)}  [${srcLabel}]`;
        }

        if (!state.chart) {
            state.chart = LightweightCharts.createChart(container, {
                autoSize: true,
                layout: { background: { color: '#020617' }, textColor: '#94a3b8', fontSize: 11 },
                grid: { vertLines: { color: '#0f172a' }, horzLines: { color: '#1e293b' } },
                crosshair: { mode: 0 },
                rightPriceScale: { borderColor: '#334155', scaleMargins: { top: 0.08, bottom: 0.08 } },
                timeScale: {
                    borderColor: '#334155',
                    timeVisible: true,
                    secondsVisible: false,
                    rightOffset: 10,
                    minBarSpacing: 3,
                    lockVisibleTimeRangeOnResize: true,
                },
            });
            state.candleSeries = state.chart.addSeries(LightweightCharts.CandlestickSeries, {
                upColor: '#10b981', downColor: '#f43f5e',
                borderUpColor: '#10b981', borderDownColor: '#f43f5e',
                wickUpColor: '#10b981', wickDownColor: '#f43f5e',
            });
            state.emaSeries = state.chart.addSeries(LightweightCharts.LineSeries, {
                color: '#facc15', lineWidth: 1.5, priceLineVisible: false, lastValueVisible: false,
            });
        }

        // Preserve user's visible range during background 10s polls
        const prevRange = (!forceRecenter && !state.needsCenter)
            ? state.chart.timeScale().getVisibleLogicalRange()
            : null;

        // Convert timestamps for IST visual display (+05:30 offset so axis shows IST)
        const IST = 19800;
        const cData = candles.map(c => ({ time: c.time + IST, open: c.open, high: c.high, low: c.low, close: c.close }));
        const eData = emaSrc.map(p => ({ time: p.time + IST, value: p.value }));
        state.candleSeries.setData(cData);

        const showEma = document.getElementById('chk-ema')?.checked ?? true;
        state.emaSeries.setData(showEma ? eData : []);

        // Clear old price lines
        state.priceLines.forEach(pl => {
            try { state.candleSeries.removePriceLine(pl); } catch (e) {}
        });
        state.priceLines = [];

        const addLine = (price, title, color, style = 0, width = 1) => {
            if (price === null || price === undefined || Number.isNaN(Number(price))) return;
            const pl = state.candleSeries.createPriceLine({
                price: Number(price),
                color,
                lineWidth: width,
                lineStyle: style, // 0=Solid, 1=Dotted, 2=Dashed
                axisLabelVisible: true,
                title,
            });
            state.priceLines.push(pl);
        };

        const c = d.cpr?.daily;
        if (c && (document.getElementById('chk-cpr')?.checked ?? true)) {
            addLine(c.top, 'TC', '#22d3ee', 0, 2);
            addLine(c.p, 'P', '#e2e8f0', 2, 1);
            addLine(c.bot, 'BC', '#22d3ee', 0, 2);
        }
        if (document.getElementById('chk-pdhl')?.checked ?? true) {
            addLine(d.cpr.pdh, 'PDH', '#f59e0b', 0, 2);
            addLine(d.cpr.pdl, 'PDL', '#f59e0b', 0, 2);
            addLine(d.cpr.pdc, 'PDC', '#94a3b8', 2, 1);
        }
        if (c && (document.getElementById('chk-rs')?.checked ?? true)) {
            addLine(c.r1, 'R1', '#fb7185', 2, 1);
            addLine(c.r2, 'R2', '#f43f5e', 1, 1);
            addLine(c.s1, 'S1', '#34d399', 2, 1);
            addLine(c.s2, 'S2', '#10b981', 1, 1);
        }
        if (showEma && d.market?.vwap_spot_adj) {
            addLine(d.market.vwap_spot_adj, 'VWAP*', '#38bdf8', 2, 2);
        }
        if (document.getElementById('chk-vcpr')?.checked ?? true) {
            (d.vcprs || []).filter(v => v.state === 'VIRGIN' && v.age <= 10).forEach(v => {
                addLine((v.top + v.bot) / 2, `VCPR ${v.date.slice(5)}`, '#a78bfa', 1, 2);
            });
        }

        state.lastChartCount = cData.length;
        if (forceRecenter || state.needsCenter || !prevRange) {
            requestAnimationFrame(() => centerChart(cData.length));
        } else {
            state.chart.timeScale().setVisibleLogicalRange(prevRange);
        }
    }

    const fmt = (v, dec = 2) => (v === null || v === undefined || Number.isNaN(Number(v))) ? '—' : Number(v).toFixed(dec);
    const fmtInt = (v) => (v === null || v === undefined) ? '—' : Number(v).toLocaleString('en-IN');

    function playBeep(severity = 'INFO') {
        if (!state.soundOn) return;
        try {
            const ctx = new (window.AudioContext || window.webkitAudioContext)();
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = severity === 'TIER_S' ? 'triangle' : 'sine';
            osc.frequency.value = severity === 'TIER_S' ? 880 : (severity === 'WARN' ? 330 : 660);
            gain.gain.setValueAtTime(0.12, ctx.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.35);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start();
            osc.stop(ctx.currentTime + 0.36);
        } catch (e) {}
    }

    function showToast(title, body, severity = 'INFO') {
        const box = document.getElementById('cpr-toast-container');
        if (!box) return;
        const colors = {
            TIER_S: 'border-emerald-400 bg-emerald-950/95 text-emerald-100',
            TIER_A: 'border-cyan-400 bg-cyan-950/95 text-cyan-100',
            WARN: 'border-amber-400 bg-amber-950/95 text-amber-100',
            INFO: 'border-slate-600 bg-slate-900/95 text-slate-100',
        };
        const el = document.createElement('div');
        el.className = `p-3 rounded-xl border shadow-xl text-xs transition ${colors[severity] || colors.INFO}`;
        el.innerHTML = `<div class="font-bold">${title}</div><div class="text-[11px] opacity-90 mt-0.5">${body}</div>`;
        box.prepend(el);
        setTimeout(() => el.remove(), 6000);
    }

    async function postAlert(payload, silent = false) {
        try {
            const res = await fetch(API_LOG_ALERT, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
                body: JSON.stringify(payload),
            });
            const json = await res.json();
            if (json.status === 'logged' && !silent) {
                playBeep(payload.severity || 'INFO');
                showToast(
                    `${payload.event_type} @ ${payload.level_name || payload.strategy_code}`,
                    `Spot ${fmt(payload.spot_price)} | Conf ${payload.confidence_score || 0}%`,
                    payload.severity || 'INFO'
                );
                loadAlerts();
            }
            return json;
        } catch (e) {
            return null;
        }
    }

    function evaluateAutoAlarms(d) {
        if (!d || d.error || !d.meta?.is_today) return;
        const dom = d.dom30 || {};
        const oi = d.oi || {};

        // 1. Trigger on any PASS strategy
        (d.strategies || []).forEach(s => {
            if (s.status !== 'PASS') return;
            const key = `STRAT|${d.meta.trade_date}|${s.code}|${s.direction}`;
            if (state.lastAlarmKeys.has(key)) return;
            state.lastAlarmKeys.add(key);
            postAlert({
                trade_date: d.meta.trade_date,
                alert_time: d.meta.last_bar_time,
                category: 'CPR_SIGNAL',
                event_type: 'SETUP_PASS',
                severity: s.tier === 'TIER_S' ? 'TIER_S' : 'TIER_A',
                level_name: s.code,
                spot_price: d.market.spot_ltp,
                futures_price: d.market.futures_ltp,
                cpr_width_bucket: d.cpr.width_bucket,
                value_rel: d.cpr.value_rel,
                vwap_side: d.market.vwap_side,
                pcr_diff_oi: oi.pcr_diff_oi ?? null,
                obi_5: dom.obi_5 ?? null,
                obi_10: dom.obi_10 ?? null,
                obi_20: dom.obi_20 ?? null,
                obi_30: dom.obi_30 ?? null,
                net_delta: dom.min_net_delta ?? null,
                cvd: dom.cvd ?? null,
                iceberg_count: dom.iceberg_count ?? 0,
                reload_count: dom.reload_events_count ?? 0,
                sweep_count: dom.sweep_events_count ?? 0,
                spoof_count: dom.spoof_count ?? 0,
                bull_rev_prob: dom.bull_rev_prob ?? null,
                bear_rev_prob: dom.bear_rev_prob ?? null,
                market_state: dom.market_state ?? null,
                strategy_code: s.code,
                direction: s.direction,
                suggested_mode: s.best_mode,
                option_strike: s.recommendation?.strike ?? null,
                option_type: s.recommendation?.option_type ?? null,
                confidence_score: Math.round(s.stats.dec_wr),
                notes: `${s.name} — ${s.recommendation?.label || ''}`,
            });
        });

        // 2. Trigger on meaningful DOM-30 reactions inside proximity zone
        (d.level_watch || []).forEach(lv => {
            if (!lv.in_range || !['ABSORPTION', 'BREAKOUT_PRESSURE', 'REJECTION', 'SPOOF_WARN'].includes(lv.verdict)) return;
            const key = `DOM|${d.meta.trade_date}|${lv.name}|${lv.verdict}`;
            if (state.lastAlarmKeys.has(key)) return;
            state.lastAlarmKeys.add(key);
            postAlert({
                trade_date: d.meta.trade_date,
                alert_time: d.meta.last_bar_time,
                category: lv.group === 'VCPR' ? 'VCPR_TOUCH' : 'LEVEL_DOM_REACTION',
                event_type: lv.verdict,
                severity: lv.verdict === 'SPOOF_WARN' ? 'WARN' : (lv.priority === 0 ? 'TIER_S' : 'TIER_A'),
                level_name: lv.name,
                level_price: lv.price,
                spot_price: d.market.spot_ltp,
                futures_price: d.market.futures_ltp,
                distance_pts: lv.distance_pts,
                cpr_width_bucket: d.cpr.width_bucket,
                value_rel: d.cpr.value_rel,
                vwap_side: d.market.vwap_side,
                pcr_diff_oi: oi.pcr_diff_oi ?? null,
                obi_5: dom.obi_5 ?? null,
                obi_10: dom.obi_10 ?? null,
                obi_20: dom.obi_20 ?? null,
                obi_30: dom.obi_30 ?? null,
                net_delta: dom.min_net_delta ?? null,
                cvd: dom.cvd ?? null,
                iceberg_count: dom.iceberg_count ?? 0,
                reload_count: dom.reload_events_count ?? 0,
                sweep_count: dom.sweep_events_count ?? 0,
                spoof_count: dom.spoof_count ?? 0,
                bull_rev_prob: dom.bull_rev_prob ?? null,
                bear_rev_prob: dom.bear_rev_prob ?? null,
                wall_setup_signal: dom.wall_setup_signal ?? null,
                market_state: dom.market_state ?? null,
                confidence_score: lv.confidence,
                notes: lv.verdict_note,
            });
        });
    }

    function renderKpis(d) {
        const m = d.market, c = d.cpr, oi = d.oi, dom = d.dom30;
        const freshVcprs = (d.vcprs || []).filter(v => v.state === 'VIRGIN').length;
        const widthColor = ['VERY_NARROW', 'NARROW'].includes(c.width_bucket)
            ? 'text-emerald-300' : (['WIDE', 'VERY_WIDE'].includes(c.width_bucket) ? 'text-amber-300' : 'text-slate-200');
        const relColor = c.value_rel.includes('HIGHER') ? 'text-emerald-300'
            : (c.value_rel.includes('LOWER') ? 'text-rose-300' : (c.value_rel === 'OUTSIDE' ? 'text-amber-300' : 'text-violet-300'));
        const vwapColor = m.vwap_side === 'ABOVE' ? 'text-emerald-300' : (m.vwap_side === 'BELOW' ? 'text-rose-300' : 'text-slate-400');

        const cards = [
            { label: 'NIFTY Spot / ATM', val: `${fmt(m.spot_ltp)}`, sub: `ATM ${m.atm_strike} | Open: ${m.open_loc}`, cls: 'text-white' },
            { label: 'Futures / Basis', val: m.futures_ltp ? fmt(m.futures_ltp) : '—', sub: `Basis: ${m.basis !== null ? (m.basis >= 0 ? '+' : '') + fmt(m.basis) : '—'}`, cls: 'text-cyan-300' },
            { label: 'CPR Width (20d)', val: c.width_bucket.replace('_', ' '), sub: `${fmt(c.daily.width)} pts (${c.width_rank_pct}%ile)`, cls: widthColor },
            { label: 'Value vs Yday', val: c.value_rel.replace('_', ' '), sub: `TC ${fmt(c.daily.top)} / BC ${fmt(c.daily.bot)}`, cls: relColor },
            { label: 'FUT VWAP / ATP', val: m.vwap_side, sub: m.futures_vwap ? fmt(m.futures_vwap) : 'No FUT VWAP', cls: vwapColor },
            { label: '5m OI / PCR-Diff', val: oi ? fmt(oi.pcr_diff_oi, 2) : '—', sub: oi ? `${oi.bias} | ${oi.bar_time}` : 'No OI data', cls: oi?.bias === 'BULL' ? 'text-emerald-300' : (oi?.bias === 'BEAR' ? 'text-rose-300' : 'text-slate-400') },
            { label: 'Fresh VCPR / DOM', val: `${freshVcprs} Virgin`, sub: dom ? `OBI-30: ${fmt(dom.obi_30, 2)} | ${dom.minute_time}` : 'No DOM-30 snap', cls: 'text-violet-300' },
        ];

        document.getElementById('kpi-strip').innerHTML = cards.map(k => `
            <div class="bg-slate-900/90 border border-slate-800 rounded-lg px-2.5 py-2">
                <div class="text-[10px] uppercase tracking-wider text-slate-400">${k.label}</div>
                <div class="text-sm font-bold mt-0.5 ${k.cls} truncate">${k.val}</div>
                <div class="text-[10px] text-slate-500 mt-0.5 truncate">${k.sub}</div>
            </div>
        `).join('');
    }

    function renderStrategies(d) {
        const list = d.strategies || [];
        const passCnt = list.filter(s => s.status === 'PASS').length;
        const watchCnt = list.filter(s => s.status === 'WATCH').length;
        const sumEl = document.getElementById('strategy-status-summary');
        if (sumEl) {
            sumEl.innerHTML = `
                <span class="px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">${passCnt} P</span>
                <span class="px-1.5 py-0.5 rounded bg-amber-500/15 text-amber-300 border border-amber-500/30">${watchCnt} W</span>
            `;
        }

        const tierBadge = {
            TIER_S: 'bg-violet-500/20 text-violet-300 border-violet-500/40',
            TIER_A: 'bg-cyan-500/20 text-cyan-300 border-cyan-500/40',
            TIER_B: 'bg-amber-500/20 text-amber-300 border-amber-500/40',
        };
        const tierHeader = {
            TIER_S: { label: 'Tier S — Rare Snipers', cls: 'text-violet-300 border-violet-500/30' },
            TIER_A: { label: 'Tier A — Core Edge', cls: 'text-cyan-300 border-cyan-500/30' },
            TIER_B: { label: 'Tier B — Contextual', cls: 'text-amber-300 border-amber-500/30' },
        };
        const statusBadge = {
            PASS: 'bg-emerald-500 text-slate-950 font-bold animate-pulse',
            WATCH: 'bg-amber-500/20 text-amber-300 border border-amber-500/40',
            WAIT: 'bg-slate-800 text-slate-400',
        };
        const statusBorder = {
            PASS: 'border-emerald-400/80 border-l-emerald-400 shadow-md shadow-emerald-500/10 bg-emerald-950/20',
            WATCH: 'border-slate-800 border-l-amber-400/80 bg-slate-950/70',
            WAIT: 'border-slate-800/80 border-l-slate-700 bg-slate-950/50',
        };

        const renderCard = (s) => `
            <div class="border border-l-2 ${statusBorder[s.status] || statusBorder.WAIT} rounded-lg p-2.5 flex flex-col gap-1.5 transition hover:border-slate-600">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[9px] px-1.5 py-0.5 rounded border font-bold tracking-wide ${tierBadge[s.tier] || tierBadge.TIER_B}">${s.tier.replace('_', ' ')}</span>
                    <span class="text-[9px] px-2 py-0.5 rounded-full uppercase font-semibold ${statusBadge[s.status] || statusBadge.WAIT}">${s.status}</span>
                </div>
                <h4 class="text-[12px] font-bold text-white leading-snug">${s.name}</h4>
                <div class="text-[10px] text-slate-400 leading-tight">${s.stats.rule}</div>

                <div class="mt-0.5 space-y-0.5">
                    ${s.checks.map(ch => `
                        <div class="flex items-start gap-1.5 text-[10px] leading-tight ${ch.ok ? 'text-emerald-300' : 'text-slate-500'}">
                            <span class="shrink-0 mt-px">${ch.ok ? '✔' : '○'}</span>
                            <span>${ch.label}</span>
                        </div>
                    `).join('')}
                </div>

                <div class="pt-1.5 mt-0.5 border-t border-slate-800/80 flex items-center justify-between gap-1 text-[10px]">
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <span class="text-slate-500">N=${s.stats.n}</span>
                        <span class="font-bold text-emerald-300">${s.stats.dec_wr}%</span>
                        <span class="text-cyan-300">${s.stats.oos_wr}% OOS</span>
                        <span class="font-semibold text-emerald-400">+${s.stats.net_pts}</span>
                    </div>
                    ${s.recommendation ? `
                        <span class="shrink-0 px-1.5 py-0.5 rounded font-bold text-[9px] ${s.recommendation.action === 'SELL' ? 'bg-violet-500/20 text-violet-300 border border-violet-500/40' : 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40'}">
                            ${s.recommendation.label}
                        </span>
                    ` : '<span class="text-slate-600 text-[9px] shrink-0">Standby</span>'}
                </div>
            </div>
        `;

        // Group vertically in priority order: Tier S -> Tier A -> Tier B
        const html = ['TIER_S', 'TIER_A', 'TIER_B'].map(tier => {
            const items = list.filter(s => s.tier === tier);
            if (!items.length) return '';
            const hdr = tierHeader[tier];
            return `
                <section class="space-y-2">
                    <div class="flex items-center justify-between border-b ${hdr.cls} pb-1">
                        <span class="text-[10px] font-bold uppercase tracking-wider ${hdr.cls.split(' ')[0]}">${hdr.label}</span>
                        <span class="text-[10px] text-slate-500">${items.length}</span>
                    </div>
                    <div class="space-y-2">${items.map(renderCard).join('')}</div>
                </section>
            `;
        }).join('');

        document.getElementById('strategy-cards').innerHTML = html;
    }

    function renderPivotAndContext(d) {
        const c = d.cpr.daily;
        const items = [
            ['R3', c.r3, 'text-rose-400', 'Resistance 3'], ['R2', c.r2, 'text-rose-300', 'Resistance 2'], ['R1', c.r1, 'text-rose-200', 'Resistance 1'], ['PDH', d.cpr.pdh, 'text-amber-300', 'Prev Day High'],
            ['TC', c.top, 'text-cyan-300', 'Top Central Pivot (upper edge of CPR)'], ['P', c.p, 'text-white', 'Central Pivot ((H+L+C)/3)'], ['BC', c.bot, 'text-cyan-300', 'Bottom Central Pivot (lower edge of CPR)'], ['PDC', d.cpr.pdc, 'text-slate-300', 'Prev Day Close'],
            ['PDL', d.cpr.pdl, 'text-amber-300', 'Prev Day Low'], ['S1', c.s1, 'text-emerald-200', 'Support 1'], ['S2', c.s2, 'text-emerald-300', 'Support 2'], ['S3', c.s3, 'text-emerald-400', 'Support 3'],
        ];
        document.getElementById('pivot-map-grid').innerHTML = items.map(([k, v, cls, tip]) => `
            <div class="bg-slate-950 border border-slate-800 rounded-lg p-2" title="${tip}">
                <div class="text-[10px] text-slate-500">${k}</div>
                <div class="font-mono font-bold ${cls}">${fmt(v)}</div>
            </div>
        `).join('');

        const w = d.cpr.weekly, mo = d.cpr.monthly, oi = d.oi;
        document.getElementById('htf-context-box').innerHTML = `
            <div class="flex justify-between bg-slate-950 rounded-lg p-2 border border-slate-800">
                <span class="text-slate-400">Weekly CPR (TC / P / BC)</span>
                <span class="font-mono text-cyan-300">${w ? `${fmt(w.top)} / ${fmt(w.p)} / ${fmt(w.bot)}` : '—'}</span>
            </div>
            <div class="flex justify-between bg-slate-950 rounded-lg p-2 border border-slate-800">
                <span class="text-slate-400">Monthly CPR (TC / P / BC)</span>
                <span class="font-mono text-violet-300">${mo ? `${fmt(mo.top)} / ${fmt(mo.p)} / ${fmt(mo.bot)}` : '—'}</span>
            </div>
            <div class="flex justify-between bg-slate-950 rounded-lg p-2 border border-slate-800">
                <span class="text-slate-400">5m 20 EMA / OR15 Range</span>
                <span class="font-mono text-slate-200">${fmt(d.market.ema20)} | ${fmt(d.market.or15_low)}–${fmt(d.market.or15_high)}</span>
            </div>
            <div class="flex justify-between bg-slate-950 rounded-lg p-2 border border-slate-800">
                <span class="text-slate-400">ATM CE / PE Buildup</span>
                <span class="font-mono ${oi?.bias === 'BULL' ? 'text-emerald-300' : 'text-rose-300'}">${oi ? `${oi.atm_ce_buildup || '—'} / ${oi.atm_pe_buildup || '—'}` : '—'}</span>
            </div>
            <div class="flex justify-between bg-slate-950 rounded-lg p-2 border border-slate-800">
                <span class="text-slate-400">Max CE / PE OI Strikes</span>
                <span class="font-mono text-amber-300">${oi ? `${oi.max_ce_oi_strike || '—'} / ${oi.max_pe_oi_strike || '—'}` : '—'}</span>
            </div>
        `;
    }

    function renderDom30(d) {
        const list = d.level_watch || [];
        const inZoneCount = list.filter(x => x.in_range).length;
        document.getElementById('badge-inzone').textContent = inZoneCount;

        const vCls = {
            ABSORPTION: 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40',
            BREAKOUT_PRESSURE: 'bg-cyan-500/20 text-cyan-300 border border-cyan-500/40',
            REJECTION: 'bg-violet-500/20 text-violet-300 border border-violet-500/40',
            SPOOF_WARN: 'bg-amber-500/20 text-amber-300 border border-amber-500/40',
            IN_ZONE: 'bg-sky-500/20 text-sky-300 border border-sky-500/40',
            AWAY: 'bg-slate-800/60 text-slate-500',
        };

        document.getElementById('level-watch-tbody').innerHTML = list.map((lv, idx) => `
            <tr class="${lv.in_range ? 'bg-amber-500/5' : ''} hover:bg-slate-800/40">
                <td class="px-3 py-1.5 font-bold ${lv.group === 'VCPR' ? 'text-violet-300' : 'text-white'}">${lv.name}</td>
                <td class="px-2 py-1.5 text-[10px] text-slate-400">${lv.group}</td>
                <td class="px-2 py-1.5 text-right font-mono">${fmt(lv.price)}</td>
                <td class="px-2 py-1.5 text-right font-mono text-cyan-300/80">${lv.fut_equiv !== null ? fmt(lv.fut_equiv) : '—'}</td>
                <td class="px-2 py-1.5 text-right font-mono ${lv.in_range ? 'text-amber-300 font-bold' : 'text-slate-400'}">${lv.distance_pts >= 0 ? '+' : ''}${fmt(lv.distance_pts)}</td>
                <td class="px-2 py-1.5 text-center">
                    <span class="px-2 py-0.5 rounded text-[10px] font-semibold ${vCls[lv.verdict] || vCls.AWAY}">${lv.verdict}</span>
                </td>
                <td class="px-2 py-1.5 text-[11px] text-slate-400">${lv.verdict_note || '—'}</td>
                <td class="px-2 py-1.5 text-center">
                    <button type="button" data-log-idx="${idx}" class="btn-log-level px-2 py-0.5 rounded bg-slate-800 hover:bg-cyan-600/30 border border-slate-700 text-[10px] text-cyan-300 cursor-pointer">
                        Log
                    </button>
                </td>
            </tr>
        `).join('');

        document.querySelectorAll('.btn-log-level').forEach(btn => {
            btn.addEventListener('click', () => {
                const lv = list[Number(btn.dataset.logIdx)];
                const dom = d.dom30 || {};
                const oi = d.oi || {};
                postAlert({
                    trade_date: d.meta.trade_date,
                    alert_time: d.meta.last_bar_time,
                    category: lv.group === 'VCPR' ? 'VCPR_TOUCH' : 'LEVEL_DOM_REACTION',
                    event_type: lv.verdict === 'AWAY' ? 'MANUAL_SNAPSHOT' : lv.verdict,
                    severity: lv.in_range ? 'TIER_A' : 'INFO',
                    level_name: lv.name,
                    level_price: lv.price,
                    spot_price: d.market.spot_ltp,
                    futures_price: d.market.futures_ltp,
                    distance_pts: lv.distance_pts,
                    cpr_width_bucket: d.cpr.width_bucket,
                    value_rel: d.cpr.value_rel,
                    vwap_side: d.market.vwap_side,
                    pcr_diff_oi: oi.pcr_diff_oi ?? null,
                    obi_5: dom.obi_5 ?? null,
                    obi_10: dom.obi_10 ?? null,
                    obi_20: dom.obi_20 ?? null,
                    obi_30: dom.obi_30 ?? null,
                    net_delta: dom.min_net_delta ?? null,
                    cvd: dom.cvd ?? null,
                    iceberg_count: dom.iceberg_count ?? 0,
                    reload_count: dom.reload_events_count ?? 0,
                    sweep_count: dom.sweep_events_count ?? 0,
                    spoof_count: dom.spoof_count ?? 0,
                    bull_rev_prob: dom.bull_rev_prob ?? null,
                    bear_rev_prob: dom.bear_rev_prob ?? null,
                    wall_setup_signal: dom.wall_setup_signal ?? null,
                    market_state: dom.market_state ?? null,
                    confidence_score: lv.confidence || 0,
                    notes: lv.verdict_note || 'Manual DOM-30 level snapshot',
                });
            });
        });

        const dom = d.dom30;
        const domTime = document.getElementById('dom-time');
        const panel = document.getElementById('dom-metrics-panel');
        if (!dom) {
            domTime.textContent = 'No snapshot';
            panel.innerHTML = `<div class="text-slate-500 text-xs p-3 bg-slate-950 rounded-lg border border-slate-800">No NIFTY DOM-30 snapshot stored for ${d.meta.trade_date}. Run live daemon during market hours to populate live depth, OBI, iceberg, reload, sweep &amp; spoof metrics.</div>`;
            return;
        }
        domTime.textContent = `${dom.instrument || 'NIFTY FUT'} • ${dom.minute_time}`;
        const bidWalls = (dom.top_bid_walls || []).slice(0, 3).map(w => `${w.price} (${fmtInt(w.qty)})`).join(', ') || '—';
        const askWalls = (dom.top_ask_walls || []).slice(0, 3).map(w => `${w.price} (${fmtInt(w.qty)})`).join(', ') || '—';

        panel.innerHTML = `
            <div class="grid grid-cols-2 gap-2">
                <div class="bg-slate-950 border border-slate-800 rounded p-2"><div class="text-[10px] text-slate-500">OBI 5 / 10</div><div class="font-mono font-bold text-cyan-300">${fmt(dom.obi_5, 2)} / ${fmt(dom.obi_10, 2)}</div></div>
                <div class="bg-slate-950 border border-slate-800 rounded p-2"><div class="text-[10px] text-slate-500">OBI 20 / 30</div><div class="font-mono font-bold text-cyan-300">${fmt(dom.obi_20, 2)} / ${fmt(dom.obi_30, 2)}</div></div>
                <div class="bg-slate-950 border border-slate-800 rounded p-2"><div class="text-[10px] text-slate-500">Min Net Delta</div><div class="font-mono font-bold ${dom.min_net_delta >= 0 ? 'text-emerald-300' : 'text-rose-300'}">${fmtInt(dom.min_net_delta)}</div></div>
                <div class="bg-slate-950 border border-slate-800 rounded p-2"><div class="text-[10px] text-slate-500">CVD</div><div class="font-mono font-bold ${dom.cvd >= 0 ? 'text-emerald-300' : 'text-rose-300'}">${fmtInt(dom.cvd)}</div></div>
            </div>
            <div class="grid grid-cols-4 gap-1.5 text-center">
                <div class="bg-slate-950 border border-slate-800 rounded p-1.5"><div class="text-[9px] text-slate-500">Iceberg</div><div class="font-bold text-emerald-300">${dom.iceberg_count}</div></div>
                <div class="bg-slate-950 border border-slate-800 rounded p-1.5"><div class="text-[9px] text-slate-500">Reload</div><div class="font-bold text-cyan-300">${dom.reload_events_count}</div></div>
                <div class="bg-slate-950 border border-slate-800 rounded p-1.5"><div class="text-[9px] text-slate-500">Sweep</div><div class="font-bold text-violet-300">${dom.sweep_events_count}</div></div>
                <div class="bg-slate-950 border border-slate-800 rounded p-1.5"><div class="text-[9px] text-slate-500">Spoof</div><div class="font-bold text-amber-300">${dom.spoof_count}</div></div>
            </div>
            <div class="bg-slate-950 border border-slate-800 rounded p-2 space-y-1">
                <div class="flex justify-between"><span class="text-slate-400">Market State</span><span class="font-semibold text-white">${dom.market_state || '—'}</span></div>
                <div class="flex justify-between"><span class="text-slate-400">Rev Prob (Bull/Bear)</span><span class="font-mono"><span class="text-emerald-300">${dom.bull_rev_prob ?? '—'}%</span> / <span class="text-rose-300">${dom.bear_rev_prob ?? '—'}%</span></span></div>
                <div class="flex justify-between"><span class="text-slate-400">Wall Signal</span><span class="font-semibold text-amber-300">${dom.wall_setup_signal || '—'}</span></div>
            </div>
            <div class="bg-slate-950 border border-slate-800 rounded p-2 space-y-1 text-[11px]">
                <div class="text-emerald-300"><b>Top Bid Walls:</b> ${bidWalls}</div>
                <div class="text-rose-300"><b>Top Ask Walls:</b> ${askWalls}</div>
            </div>
        `;
    }

    function renderVcprs(d) {
        const list = d.vcprs || [];
        document.getElementById('badge-vcpr').textContent = list.filter(v => v.state === 'VIRGIN').length;
        const stCls = {
            VIRGIN: 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40',
            TESTED: 'bg-amber-500/20 text-amber-300 border border-amber-500/40',
            CONSUMED: 'bg-slate-800 text-slate-500',
        };
        document.getElementById('vcpr-tbody').innerHTML = list.length ? list.map(v => `
            <tr class="${v.state === 'VIRGIN' ? 'bg-emerald-500/5' : ''} hover:bg-slate-800/40">
                <td class="px-3 py-1.5 font-mono font-bold text-white">${v.date}</td>
                <td class="px-2 py-1.5 text-center">${v.age}</td>
                <td class="px-2 py-1.5 text-right font-mono">${fmt(v.bot)}</td>
                <td class="px-2 py-1.5 text-right font-mono text-slate-300">${fmt(v.p)}</td>
                <td class="px-2 py-1.5 text-right font-mono">${fmt(v.top)}</td>
                <td class="px-2 py-1.5 text-right font-mono text-slate-400">${fmt(v.width)}</td>
                <td class="px-2 py-1.5 text-right font-mono ${v.abs_dist <= 30 ? 'text-amber-300 font-bold' : 'text-slate-400'}">${v.distance_pts >= 0 ? '+' : ''}${fmt(v.distance_pts)}</td>
                <td class="px-2 py-1.5 text-center"><span class="px-2 py-0.5 rounded text-[10px] font-bold ${stCls[v.state] || stCls.CONSUMED}">${v.state}</span></td>
                <td class="px-2 py-1.5 text-[11px] text-slate-400">${v.touched_today ? `${v.touch_time} • Wick ${v.touch_wick_pct}% (${v.touch_dir})` : '—'}</td>
            </tr>
        `).join('') : `<tr><td colspan="9" class="p-4 text-center text-slate-500">No untouched or recent Virgin CPRs in the last 15 trading days.</td></tr>`;
    }

    function renderBacktest(d) {
        const rows = d.backtest_summary || [];
        const vCls = {
            KEEP_CORE: 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40',
            TIER_S_RARE: 'bg-violet-500/20 text-violet-300 border border-violet-500/40',
            REJECTED: 'bg-rose-500/20 text-rose-300 border border-rose-500/40',
        };
        document.getElementById('backtest-tbody').innerHTML = rows.map(r => `
            <tr class="hover:bg-slate-800/40">
                <td class="px-3 py-2 font-semibold text-white">${r.name}</td>
                <td class="px-2 py-2 text-[11px] text-slate-400">${r.mode}</td>
                <td class="px-2 py-2 text-right font-mono">${r.n}</td>
                <td class="px-2 py-2 text-center font-mono">${r.win} / ${r.sl}</td>
                <td class="px-2 py-2 text-right font-mono font-bold ${r.dec_wr >= 65 ? 'text-emerald-300' : (r.dec_wr >= 60 ? 'text-amber-300' : 'text-rose-300')}">${fmt(r.dec_wr, 1)}%</td>
                <td class="px-2 py-2 text-right font-mono text-cyan-300">${fmt(r.oos_wr, 1)}%</td>
                <td class="px-2 py-2 text-right font-mono font-bold ${r.net_pts >= 0 ? 'text-emerald-400' : 'text-rose-400'}">${r.net_pts >= 0 ? '+' : ''}${fmt(r.net_pts, 1)}</td>
                <td class="px-2 py-2 text-center"><span class="px-2 py-0.5 rounded text-[10px] font-bold ${vCls[r.verdict] || ''}">${r.verdict}</span></td>
            </tr>
        `).join('');
    }

    async function loadAlerts() {
        const outcome = document.getElementById('alert-filter-outcome')?.value || '';
        const date = document.getElementById('cpr-date-select')?.value || '';
        const params = new URLSearchParams();
        if (date) params.set('date', date);
        if (outcome) params.set('outcome', outcome);
        document.getElementById('btn-export-csv').href = `${API_EXPORT}?date=${encodeURIComponent(date)}`;

        try {
            const res = await fetch(`${API_ALERTS}?${params.toString()}`);
            const json = await res.json();
            const alerts = json.alerts || [];
            document.getElementById('badge-alerts').textContent = alerts.length;
            document.getElementById('alerts-tbody').innerHTML = alerts.length ? alerts.map(a => `
                <tr class="hover:bg-slate-800/40">
                    <td class="px-2 py-1.5 font-mono text-slate-300">${a.alert_time}</td>
                    <td class="px-2 py-1.5 text-[10px] text-slate-400">${a.category}</td>
                    <td class="px-2 py-1.5 font-semibold text-white">${a.level_name || a.strategy_code || '—'}</td>
                    <td class="px-2 py-1.5 text-[11px] text-amber-300">${a.event_type}</td>
                    <td class="px-2 py-1.5 text-right font-mono">${fmt(a.spot_price)}</td>
                    <td class="px-2 py-1.5 text-right font-mono text-cyan-300">${fmt(a.obi_30, 2)}</td>
                    <td class="px-2 py-1.5 text-right font-mono text-[10px]">${fmtInt(a.net_delta)} / ${fmtInt(a.cvd)}</td>
                    <td class="px-2 py-1.5 text-center font-bold">${a.confidence_score}%</td>
                    <td class="px-2 py-1.5 text-center">
                        <select data-alert-id="${a.id}" class="sel-outcome bg-slate-950 border border-slate-700 rounded px-1.5 py-0.5 text-[10px]">
                            ${['PENDING', 'WIN', 'SL', 'EOD', 'SKIP'].map(o => `<option value="${o}" ${a.outcome === o ? 'selected' : ''}>${o}</option>`).join('')}
                        </select>
                    </td>
                </tr>
            `).join('') : `<tr><td colspan="9" class="p-4 text-center text-slate-500">No logged alerts for this filter yet. Click "Log" on any DOM-30 level or keep live alarm ON during market hours.</td></tr>`;

            document.querySelectorAll('.sel-outcome').forEach(sel => {
                sel.addEventListener('change', async () => {
                    await fetch(`${API_OUTCOME_BASE}/${sel.dataset.alertId}/outcome`, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
                        body: JSON.stringify({ outcome: sel.value }),
                    });
                });
            });
        } catch (e) {}
    }

    function renderAll(d, forceRecenter = false) {
        if (!d || d.error) {
            document.getElementById('status-updated').textContent = d?.error || 'Error loading data';
            return;
        }
        renderKpis(d);
        initOrUpdateChart(d, forceRecenter);
        renderStrategies(d);
        renderPivotAndContext(d);
        renderDom30(d);
        renderTimeline1mAndRecap5m(d);
        renderVcprs(d);
        renderBacktest(d);
        const liveTag = d.meta.is_forming_bar ? ` (forming ${d.meta.forming_mins}/5)` : '';
        const m1Tag = d.meta.last_1m_time ? ` · 1m ${d.meta.last_1m_time}` : '';
        document.getElementById('status-updated').textContent = `Bar ${d.meta.last_bar_time}${liveTag}${m1Tag} • Updated ${d.meta.generated_at}`;
    }

    function renderTimeline1mAndRecap5m(d) {
        const srcEl = document.getElementById('meta-1m-source');
        if (srcEl) {
            srcEl.textContent = `Source: ${d.meta?.data_source_1m || 'none'} (${d.meta?.bars_1m_count || 0} 1m bars)`;
        }

        const evCls = {
            REVERSAL_CONFIRMED: 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40',
            ABSORPTION: 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40',
            BREAKOUT_PRESSURE: 'bg-cyan-500/20 text-cyan-300 border border-cyan-500/40',
            REJECTION: 'bg-violet-500/20 text-violet-300 border border-violet-500/40',
            SPOOF_WARN: 'bg-amber-500/20 text-amber-300 border border-amber-500/40',
            TOUCH_TEST: 'bg-slate-800 text-slate-300 border border-slate-700',
        };
        const evList = d.level_events_1m || [];
        const evBody = document.getElementById('events-1m-tbody');
        if (evBody) {
            evBody.innerHTML = evList.length ? evList.map(ev => `
                <tr class="${ev.event_type !== 'TOUCH_TEST' ? 'bg-slate-800/30' : ''} hover:bg-slate-800/50">
                    <td class="px-2 py-1.5 font-mono text-slate-200">${ev.minute_time}</td>
                    <td class="px-2 py-1.5 font-bold ${ev.level_group === 'VCPR' ? 'text-violet-300' : 'text-white'}">${ev.level_name}</td>
                    <td class="px-2 py-1.5 text-right font-mono text-slate-300">${fmt(ev.level_price)}</td>
                    <td class="px-2 py-1.5 text-right font-mono text-white">${fmt(ev.spot_close)}</td>
                    <td class="px-2 py-1.5 text-center font-mono text-[10px] text-slate-300">${ev.upper_wick_pct}% / ${ev.lower_wick_pct}%</td>
                    <td class="px-2 py-1.5 text-center"><span class="px-1.5 py-0.5 rounded text-[10px] font-semibold ${evCls[ev.event_type] || evCls.TOUCH_TEST}">${ev.event_type}</span></td>
                    <td class="px-2 py-1.5 text-center font-bold ${ev.direction === 'BULL' ? 'text-emerald-300' : (ev.direction === 'BEAR' ? 'text-rose-300' : 'text-slate-500')}">${ev.direction}</td>
                    <td class="px-2 py-1.5 text-right font-mono ${ev.fwd_5m_move > 0 ? 'text-emerald-300' : (ev.fwd_5m_move < 0 ? 'text-rose-300' : 'text-slate-500')}">${ev.fwd_5m_move ? ((ev.fwd_5m_move > 0 ? '+' : '') + fmt(ev.fwd_5m_move)) : '—'}</td>
                    <td class="px-2 py-1.5 text-right font-mono text-[10px] text-cyan-300">${ev.obi_30 !== null ? fmt(ev.obi_30, 2) : '—'} / ${ev.net_delta !== null ? fmtInt(ev.net_delta) : '—'}</td>
                    <td class="px-2 py-1.5 text-[11px] text-slate-400">${ev.note || '—'}</td>
                </tr>
            `).join('') : `<tr><td colspan="10" class="p-4 text-center text-slate-500">No 1-minute level touches found yet for ${d.meta.trade_date}. During live hours, ohlc:collect-1min populates ohlc_quotes every minute.</td></tr>`;
        }

        const rList = d.five_min_recap || [];
        const rBody = document.getElementById('recap-5m-tbody');
        if (rBody) {
            rBody.innerHTML = rList.length ? rList.map(r => `
                <tr class="${(r.levels_touched || []).length ? 'bg-amber-500/5' : ''} hover:bg-slate-800/40">
                    <td class="px-2 py-1.5 font-mono font-bold text-cyan-300">${r.bar_time}</td>
                    <td class="px-2 py-1.5 text-right font-mono text-[10px] text-slate-300">${fmt(r.open, 1)} / ${fmt(r.high, 1)} / ${fmt(r.low, 1)} / <b class="text-white">${fmt(r.close, 1)}</b></td>
                    <td class="px-2 py-1.5 text-right font-mono font-bold ${r.move_pts > 0 ? 'text-emerald-300' : (r.move_pts < 0 ? 'text-rose-300' : 'text-slate-400')}">${r.move_pts > 0 ? '+' : ''}${fmt(r.move_pts, 1)}</td>
                    <td class="px-2 py-1.5 text-[10px]">${(r.levels_touched || []).length ? r.levels_touched.map(l => `<span class="inline-block mr-1 mb-0.5 px-1.5 py-0.5 rounded bg-amber-500/20 text-amber-300 border border-amber-500/30 font-semibold">${l}</span>`).join('') : '<span class="text-slate-600">—</span>'}</td>
                    <td class="px-2 py-1.5 text-right font-mono text-[10px]"><span class="${r.net_delta >= 0 ? 'text-emerald-300' : 'text-rose-300'}">${fmtInt(r.net_delta)}</span> / <span class="text-slate-400">${r.cvd !== null ? fmtInt(r.cvd) : '—'}</span></td>
                    <td class="px-2 py-1.5 text-right font-mono text-cyan-300">${r.obi_30_avg !== null ? fmt(r.obi_30_avg, 2) : '—'}</td>
                    <td class="px-2 py-1.5 text-center font-mono text-[10px] text-slate-300">${r.icebergs} / ${r.reloads} / ${r.sweeps} / ${r.spoofs}</td>
                    <td class="px-2 py-1.5 text-center font-mono text-[10px]"><span class="text-emerald-300">${r.max_bull_rev}%</span> / <span class="text-rose-300">${r.max_bear_rev}%</span></td>
                </tr>
            `).join('') : `<tr><td colspan="8" class="p-4 text-center text-slate-500">No 5-minute recap buckets available yet for ${d.meta.trade_date}.</td></tr>`;
        }
    }

    async function refreshData(forceRecenter = false) {
        const date = document.getElementById('cpr-date-select').value;
        const prox = document.getElementById('cpr-proximity').value || 15;
        try {
            const res = await fetch(`${API_DATA}?date=${encodeURIComponent(date)}&proximity=${encodeURIComponent(prox)}`);
            const json = await res.json();
            state.data = json;
            renderAll(json, forceRecenter);
            evaluateAutoAlarms(json);
            if (state.activeTab === 'alerts') loadAlerts();
        } catch (e) {}
    }

    // Tabs wiring
    document.querySelectorAll('.cpr-tab').forEach(btn => {
        btn.addEventListener('click', () => {
            const t = btn.dataset.tab;
            state.activeTab = t;
            document.querySelectorAll('.cpr-tab').forEach(b => {
                const active = b.dataset.tab === t;
                b.classList.toggle('border-emerald-400', active);
                b.classList.toggle('text-emerald-300', active);
                b.classList.toggle('bg-slate-900', active);
                b.classList.toggle('border-transparent', !active);
                b.classList.toggle('text-slate-400', !active);
            });
            document.querySelectorAll('.cpr-panel').forEach(p => p.classList.add('hidden'));
            document.getElementById(`tab-${t}`)?.classList.remove('hidden');
            if (t === 'alerts') loadAlerts();
        });
    });

    document.getElementById('cpr-date-select').addEventListener('change', () => { state.needsCenter = true; refreshData(true); loadAlerts(); });
    document.getElementById('cpr-proximity').addEventListener('change', () => refreshData(false));
    document.getElementById('btn-refresh').addEventListener('click', () => { refreshData(false); loadAlerts(); });
    document.getElementById('alert-filter-outcome').addEventListener('change', loadAlerts);
    ['chk-cpr', 'chk-pdhl', 'chk-rs', 'chk-vcpr', 'chk-ema'].forEach(id => {
        document.getElementById(id)?.addEventListener('change', () => initOrUpdateChart(state.data, false));
    });

    const setChartTf = (tf) => {
        state.chartTf = tf;
        const b5 = document.getElementById('btn-tf-5m');
        const b1 = document.getElementById('btn-tf-1m');
        const activeCls = 'px-2 py-0.5 rounded-md text-[10px] font-bold bg-cyan-500/20 text-cyan-300 border border-cyan-500/30 transition cursor-pointer';
        const idleCls = 'px-2 py-0.5 rounded-md text-[10px] font-bold text-slate-400 hover:text-slate-200 border border-transparent transition cursor-pointer';
        if (b5) b5.className = tf === '5m' ? activeCls : idleCls;
        if (b1) b1.className = tf === '1m' ? activeCls : idleCls;
        state.needsCenter = true;
        initOrUpdateChart(state.data, true);
    };
    document.getElementById('btn-tf-5m')?.addEventListener('click', () => setChartTf('5m'));
    document.getElementById('btn-tf-1m')?.addEventListener('click', () => setChartTf('1m'));
    document.getElementById('btn-chart-center')?.addEventListener('click', () => centerChart(state.lastChartCount));
    document.getElementById('btn-chart-fit')?.addEventListener('click', () => state.chart?.timeScale().fitContent());

    document.getElementById('btn-sound-toggle').addEventListener('click', (e) => {
        state.soundOn = !state.soundOn;
        e.currentTarget.textContent = state.soundOn ? '🔊 Alarm ON' : '🔇 Alarm OFF';
        e.currentTarget.className = state.soundOn
            ? 'px-2.5 py-1.5 rounded-lg border border-emerald-500/40 bg-emerald-500/10 text-emerald-300 font-medium hover:bg-emerald-500/20 transition cursor-pointer'
            : 'px-2.5 py-1.5 rounded-lg border border-slate-700 bg-slate-800 text-slate-400 font-medium transition cursor-pointer';
    });

    document.getElementById('btn-autopoll').addEventListener('click', (e) => {
        state.autoPoll = !state.autoPoll;
        e.currentTarget.textContent = state.autoPoll ? '⟳ Live 10s' : '⏸ Paused';
        if (state.autoPoll) startPoll(); else clearInterval(state.pollTimer);
    });

    document.getElementById('btn-clear-alerts').addEventListener('click', async () => {
        const date = document.getElementById('cpr-date-select').value;
        if (!confirm(`Clear all logged CPR/DOM-30 alerts for ${date}?`)) return;
        await fetch(`${API_CLEAR_ALERTS}?date=${encodeURIComponent(date)}`, {
            method: 'DELETE',
            headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
        });
        loadAlerts();
    });

    function startPoll() {
        clearInterval(state.pollTimer);
        state.pollTimer = setInterval(refreshData, 10000);
    }

    // Boot
    renderAll(state.data, true);
    loadAlerts();
    if (state.autoPoll) startPoll();
})();
</script>
@include('components.unified-alert-center')
@endsection
