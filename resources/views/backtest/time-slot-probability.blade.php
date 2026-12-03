@extends('layouts.app')

@section('title', 'NIFTY 50 Time-Slot Probability & Confluence Matrix (09:13 – 15:15)')

@push('styles')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
    <style>
        body {
            background-color: #070a10 !important;
            color: #e2e8f0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        }

        .ent-card {
            background: linear-gradient(180deg, #0f1624 0%, #0b101b 100%);
            border: 1px solid rgba(148, 163, 184, 0.12);
            border-radius: 12px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.45);
        }

        .ent-kpi {
            background: #0d1320;
            border: 1px solid rgba(148, 163, 184, 0.12);
            border-radius: 10px;
            transition: border-color 0.2s ease, transform 0.15s ease;
        }

        .ent-kpi:hover {
            border-color: rgba(34, 211, 238, 0.35);
            transform: translateY(-1px);
        }

        .scen-tab {
            background: #0d1422;
            border: 1px solid rgba(148, 163, 184, 0.15);
            color: #94a3b8;
            transition: all 0.15s ease;
        }

        .scen-tab:hover {
            border-color: rgba(56, 189, 248, 0.4);
            color: #e2e8f0;
        }

        .scen-tab.active {
            background: linear-gradient(135deg, rgba(6, 182, 212, 0.18), rgba(16, 185, 129, 0.14));
            border-color: rgba(34, 211, 238, 0.65);
            color: #67e8f9;
            box-shadow: 0 0 18px rgba(34, 211, 238, 0.12);
        }

        .hm-cell {
            transition: transform 0.1s ease, box-shadow 0.1s ease;
            cursor: pointer;
        }

        .hm-cell:hover {
            transform: scale(1.06);
            z-index: 10;
            box-shadow: 0 0 0 1px #38bdf8;
        }

        .tabular-nums {
            font-variant-numeric: tabular-nums;
        }

        .custom-scroll::-webkit-scrollbar {
            height: 6px;
            width: 6px;
        }
        .custom-scroll::-webkit-scrollbar-track {
            background: #090d16;
        }
        .custom-scroll::-webkit-scrollbar-thumb {
            background: #1e293b;
            border-radius: 999px;
        }
    </style>
@endpush

@section('content')
<div class="w-full px-2 sm:px-3 py-2 space-y-4">

    {{-- 1. EXECUTIVE HEADER --}}
    <div class="ent-card p-4 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
        <div>
            <div class="flex items-center gap-2.5 flex-wrap">
                <span class="px-2 py-0.5 rounded text-[10px] font-black tracking-widest uppercase bg-cyan-500/15 text-cyan-300 border border-cyan-500/30">
                    QUANT RESEARCH TERMINAL
                </span>
                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-500/10 text-emerald-300 border border-emerald-500/30 tabular-nums">
                    WINDOW: 09:13 – 15:15 IST (5M CANDLES)
                </span>
                <span id="meta-date-badge" class="px-2 py-0.5 rounded text-[10px] font-mono bg-slate-800/80 text-slate-300 border border-slate-700 tabular-nums">
                    {{ $meta['from'] ?? '2026-06-03' }} → {{ $meta['to'] ?? '2026-12-03' }}
                </span>
            </div>
            <h1 class="text-lg sm:text-xl font-black tracking-tight text-white mt-1.5">
                NIFTY 50 Time-Slot Probability &amp; 4-Scenario Confluence Matrix
            </h1>
            <p class="text-xs text-slate-400 mt-0.5">
                6-month candle-by-candle statistical study across
                <span class="text-slate-200 font-semibold tabular-nums">{{ $meta['days_with_stocks'] ?? 0 }}</span> Stock days,
                <span class="text-slate-200 font-semibold tabular-nums">{{ $meta['days_with_options'] ?? 0 }}</span> Option Flow days, and
                <span class="text-cyan-300 font-semibold tabular-nums">{{ number_format($meta['total_events'] ?? 0) }}</span> individual trigger candles.
            </p>
        </div>

        <div class="flex items-center gap-2 flex-wrap">
            <a href="{{ route('nifty.multi.timeframe.monitor.v2') }}"
               class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-800/90 hover:bg-slate-700 text-slate-200 border border-slate-700 transition">
                ← V2 Monitor
            </a>
            <button type="button" onclick="exportFilteredCsv()"
                    class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-emerald-600/20 hover:bg-emerald-600/30 text-emerald-300 border border-emerald-500/40 transition">
                ⬇ Export CSV
            </button>
            <button type="button" onclick="openRerunModal()"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold bg-cyan-500/20 hover:bg-cyan-500/30 text-cyan-200 border border-cyan-400/50 transition">
                ⟳ Re-run Backtest
            </button>
        </div>
    </div>

    {{-- 2. SCENARIO TABS + INTERACTIVE FILTERS --}}
    <div class="ent-card p-3.5 space-y-3">
        <div class="flex flex-wrap items-center gap-2" id="scenario-tabs">
            <button type="button" data-scen="S1_STOCKS" class="scen-tab active px-3 py-2 rounded-lg text-xs font-bold">
                1. Nifty 50 Stocks <span class="text-[10px] opacity-75 font-normal">(Wt ≥ 80% &amp; Cnt ≥ 75%)</span>
            </button>
            <button type="button" data-scen="S2_OPTIONS" class="scen-tab px-3 py-2 rounded-lg text-xs font-bold">
                2. Option Flow <span class="text-[10px] opacity-75 font-normal">(&gt; 75%)</span>
            </button>
            <button type="button" data-scen="S3_BOTH" class="scen-tab px-3 py-2 rounded-lg text-xs font-bold">
                3. Both Confluence <span class="text-[10px] opacity-75 font-normal">(Stocks + Options)</span>
            </button>
            <button type="button" data-scen="S4_MATRIX_VWAP" class="scen-tab px-3 py-2 rounded-lg text-xs font-bold">
                4. Entry Matrix + VWAP <span class="text-[10px] opacity-75 font-normal">(Score ≥ 80%)</span>
            </button>
            <button type="button" data-scen="S4_MATRIX_RAW" class="scen-tab px-3 py-2 rounded-lg text-xs font-bold">
                4b. Entry Matrix Raw <span class="text-[10px] opacity-75 font-normal">(No VWAP Gate)</span>
            </button>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-800/80 text-xs">
            <div class="flex flex-wrap items-center gap-3">
                {{-- Direction --}}
                <div class="flex items-center gap-1.5">
                    <span class="text-slate-400 font-semibold">Direction:</span>
                    <div class="inline-flex rounded-lg bg-[#080c15] p-0.5 border border-slate-800" id="dir-filter">
                        <button type="button" data-dir="ALL" class="dir-btn px-2.5 py-1 rounded-md font-bold bg-cyan-500/20 text-cyan-300">ALL</button>
                        <button type="button" data-dir="BULL" class="dir-btn px-2.5 py-1 rounded-md font-bold text-slate-400 hover:text-emerald-300">BULL (CE)</button>
                        <button type="button" data-dir="BEAR" class="dir-btn px-2.5 py-1 rounded-md font-bold text-slate-400 hover:text-rose-300">BEAR (PE)</button>
                    </div>
                </div>

                {{-- Walk-Forward Split --}}
                <div class="flex items-center gap-1.5">
                    <span class="text-slate-400 font-semibold">Period:</span>
                    <select id="period-filter" class="bg-[#080c15] border border-slate-700 rounded-lg px-2.5 py-1 text-slate-200 font-semibold focus:outline-none focus:border-cyan-500">
                        <option value="ALL">Full 6 Months (Jun – Dec)</option>
                        <option value="IN">In-Sample (Jun – Sep)</option>
                        <option value="OUT">Out-of-Sample (Oct – Dec)</option>
                    </select>
                </div>

                {{-- Min N --}}
                <div class="flex items-center gap-1.5">
                    <span class="text-slate-400 font-semibold">Min N / Slot:</span>
                    <select id="min-n-filter" class="bg-[#080c15] border border-slate-700 rounded-lg px-2.5 py-1 text-slate-200 font-semibold focus:outline-none focus:border-cyan-500">
                        <option value="1">All (N ≥ 1)</option>
                        <option value="5" selected>Reliable (N ≥ 5)</option>
                        <option value="10">High Sample (N ≥ 10)</option>
                        <option value="15">Strict (N ≥ 15)</option>
                    </select>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-4">
                <label class="inline-flex items-center gap-1.5 cursor-pointer select-none">
                    <input type="checkbox" id="fresh-toggle" class="rounded bg-slate-900 border-slate-600 text-cyan-400 focus:ring-0">
                    <span class="text-slate-300 font-semibold">Fresh Impulse Only</span>
                    <span class="text-[10px] text-slate-500">(Prev &lt;70%)</span>
                </label>
                <label class="inline-flex items-center gap-1.5 cursor-pointer select-none">
                    <input type="checkbox" id="body-toggle" class="rounded bg-slate-900 border-slate-600 text-emerald-400 focus:ring-0">
                    <span class="text-slate-300 font-semibold">Strong Candle Body</span>
                    <span class="text-[10px] text-slate-500">(≥65% Close)</span>
                </label>
            </div>
        </div>
    </div>

    {{-- 3. KPI SUMMARY STRIP --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
        <div class="ent-kpi p-3.5">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Filtered Triggers</div>
            <div id="kpi-n" class="text-2xl font-black text-white mt-1 tabular-nums">--</div>
            <div id="kpi-dir-split" class="text-[11px] text-slate-400 mt-1 tabular-nums">BULL -- / BEAR --</div>
        </div>
        <div class="ent-kpi p-3.5">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">≥ 1 Candle Continuation</div>
            <div id="kpi-c1" class="text-2xl font-black text-emerald-400 mt-1 tabular-nums">--%</div>
            <div id="kpi-c1-wilson" class="text-[11px] text-slate-400 mt-1 tabular-nums">Wilson 95% LB: --%</div>
        </div>
        <div class="ent-kpi p-3.5">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">≥ 2 Candles Continuation</div>
            <div id="kpi-c2" class="text-2xl font-black text-cyan-300 mt-1 tabular-nums">--%</div>
            <div id="kpi-streak" class="text-[11px] text-slate-400 mt-1 tabular-nums">Avg Streak: -- candles</div>
        </div>
        <div class="ent-kpi p-3.5">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Spot Points Hit (30m)</div>
            <div id="kpi-pts" class="text-2xl font-black text-amber-300 mt-1 tabular-nums">--%</div>
            <div id="kpi-pts-sub" class="text-[11px] text-slate-400 mt-1 tabular-nums">+20 pts: --% | +30 pts: --%</div>
        </div>
        <div class="ent-kpi p-3.5 col-span-2 sm:col-span-1">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Median MFE / MAE (30m)</div>
            <div id="kpi-mfemae" class="text-2xl font-black text-white mt-1 tabular-nums">+-- / ---</div>
            <div id="kpi-rr" class="text-[11px] text-slate-400 mt-1 tabular-nums">Excursion Ratio: --x</div>
        </div>
    </div>

    {{-- 4. MAIN TIME-SLOT PROBABILITY CHART (09:13 – 15:15) --}}
    <div class="ent-card p-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-3">
            <div>
                <h2 class="text-sm font-black text-white uppercase tracking-wider">
                    5-Minute Time-Slot Probability Curve (09:13 – 15:15)
                </h2>
                <p class="text-[11px] text-slate-400">
                    Bars show <span class="text-emerald-400 font-semibold">≥1 Candle %</span> &amp; <span class="text-cyan-300 font-semibold">≥2 Candles %</span>; Amber line tracks <span class="text-amber-300 font-semibold">+30 Spot Pts Hit Rate %</span>. Click any bar to inspect below.
                </p>
            </div>
            <div class="flex items-center gap-3 text-[11px] font-mono">
                <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-emerald-400 inline-block"></span> ≥65%</span>
                <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-cyan-400 inline-block"></span> 50–64%</span>
                <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-slate-600 inline-block"></span> &lt;50%</span>
            </div>
        </div>
        <div class="relative h-[300px] w-full">
            <canvas id="timeSlotChart"></canvas>
        </div>
    </div>

    {{-- 5. 4-SCENARIO CROSS-CONFLUENCE HEATMAP (09:13 – 15:15) --}}
    <div class="ent-card p-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-3">
            <div>
                <h2 class="text-sm font-black text-white uppercase tracking-wider">
                    4-Scenario Cross-Confluence Heatmap (09:13 – 15:15)
                </h2>
                <p class="text-[11px] text-slate-400">
                    Spot timestamps where multiple scenarios simultaneously deliver high ≥1 Candle probability (respects Direction, Period, Fresh, Body &amp; Min-N filters).
                </p>
            </div>
            <div class="text-[11px] text-slate-400 font-mono">
                Cell = <span class="text-slate-200 font-bold">≥1C %</span> (Hover for N &amp; +30pts)
            </div>
        </div>
        <div class="overflow-x-auto custom-scroll pb-2">
            <div id="heatmap-grid" class="min-w-[1150px] space-y-1.5"></div>
        </div>
    </div>

    {{-- 6. SESSION REGIME BREAKDOWN + TOP SNIPER SLOTS --}}
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-4">
        {{-- 30-Min Session Regime Cards --}}
        <div class="ent-card p-4 xl:col-span-7">
            <h2 class="text-sm font-black text-white uppercase tracking-wider mb-3">
                30-Minute Session Regime Breakdown
            </h2>
            <div id="session-buckets" class="grid grid-cols-1 sm:grid-cols-2 gap-2.5"></div>
        </div>

        {{-- Top 12 Sniper Windows --}}
        <div class="ent-card p-4 xl:col-span-5 flex flex-col">
            <div class="flex items-center justify-between gap-2 mb-3">
                <div>
                    <h2 class="text-sm font-black text-white uppercase tracking-wider">
                        Top Sniper Time Slots
                    </h2>
                    <p class="text-[11px] text-slate-400">Ranked by Wilson 95% Lower Bound (avoids lucky small-N traps)</p>
                </div>
                <button type="button" onclick="copyTopWhitelist()"
                        class="px-2.5 py-1 rounded text-[11px] font-bold bg-cyan-500/15 hover:bg-cyan-500/25 text-cyan-300 border border-cyan-500/30 transition">
                    Copy Top Times
                </button>
            </div>
            <div id="sniper-list" class="space-y-1.5 flex-1 overflow-y-auto max-h-[380px] custom-scroll pr-1"></div>
        </div>
    </div>

    {{-- 7. COMPLETE 09:13 – 15:15 CANDLE-BY-CANDLE TABLE --}}
    <div class="ent-card p-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-3">
            <div>
                <h2 class="text-sm font-black text-white uppercase tracking-wider">
                    Complete Candle-by-Candle Matrix (09:13 – 15:15)
                </h2>
                <p class="text-[11px] text-slate-400">Click column headers to sort. Highlights show ≥65% continuation or ≥50% +30pts slots.</p>
            </div>
            <input type="text" id="table-search" placeholder="Filter time (e.g. 09:50, 11:45)..."
                   class="bg-[#080c15] border border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-200 focus:outline-none focus:border-cyan-500 w-full sm:w-56">
        </div>
        <div class="overflow-x-auto custom-scroll max-h-[520px]">
            <table class="w-full text-left border-collapse text-xs tabular-nums">
                <thead class="sticky top-0 bg-[#0b111e] text-[11px] uppercase tracking-wider text-slate-400 border-b border-slate-800 z-10">
                    <tr>
                        <th class="py-2.5 px-2.5 cursor-pointer hover:text-white" onclick="sortTable('time')">Time ⇅</th>
                        <th class="py-2.5 px-2.5 cursor-pointer hover:text-white text-right" onclick="sortTable('n')">N ⇅</th>
                        <th class="py-2.5 px-2.5 cursor-pointer hover:text-white text-right" onclick="sortTable('c1_pct')">≥1C Win % ⇅</th>
                        <th class="py-2.5 px-2.5 cursor-pointer hover:text-white text-right" onclick="sortTable('c1_wilson')">Wilson LB ⇅</th>
                        <th class="py-2.5 px-2.5 cursor-pointer hover:text-white text-right" onclick="sortTable('c2_pct')">≥2C Win % ⇅</th>
                        <th class="py-2.5 px-2.5 cursor-pointer hover:text-white text-right" onclick="sortTable('avg_streak')">Avg Streak ⇅</th>
                        <th class="py-2.5 px-2.5 cursor-pointer hover:text-white text-right" onclick="sortTable('p20_pct')">+20 Pts % ⇅</th>
                        <th class="py-2.5 px-2.5 cursor-pointer hover:text-white text-right" onclick="sortTable('p30_pct')">+30 Pts % ⇅</th>
                        <th class="py-2.5 px-2.5 cursor-pointer hover:text-white text-right" onclick="sortTable('med_mfe6')">Med MFE ⇅</th>
                        <th class="py-2.5 px-2.5 cursor-pointer hover:text-white text-right" onclick="sortTable('med_mae6')">Med MAE ⇅</th>
                    </tr>
                </thead>
                <tbody id="matrix-tbody" class="divide-y divide-slate-800/60"></tbody>
            </table>
        </div>
    </div>

</div>

{{-- RE-RUN BACKTEST MODAL --}}
<div id="rerun-modal" class="fixed inset-0 bg-black/75 backdrop-blur-sm z-50 hidden items-center justify-center p-4">
    <div class="ent-card w-full max-w-md p-5 space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="text-base font-black text-white">Re-run 6M Time-Slot Backtest</h3>
            <button type="button" onclick="closeRerunModal()" class="text-slate-400 hover:text-white text-lg">✕</button>
        </div>
        <div class="grid grid-cols-2 gap-3 text-xs">
            <div>
                <label class="block text-slate-400 mb-1">From Date</label>
                <input type="date" id="rr-from" value="{{ $meta['from'] ?? '2026-06-03' }}" class="w-full bg-[#080c15] border border-slate-700 rounded px-2.5 py-1.5 text-white">
            </div>
            <div>
                <label class="block text-slate-400 mb-1">To Date</label>
                <input type="date" id="rr-to" value="{{ $meta['to'] ?? '2026-12-03' }}" class="w-full bg-[#080c15] border border-slate-700 rounded px-2.5 py-1.5 text-white">
            </div>
            <div>
                <label class="block text-slate-400 mb-1">Stock Weight Min %</label>
                <input type="number" id="rr-stk-wt" value="80" min="50" max="100" class="w-full bg-[#080c15] border border-slate-700 rounded px-2.5 py-1.5 text-white">
            </div>
            <div>
                <label class="block text-slate-400 mb-1">Stock Count Min %</label>
                <input type="number" id="rr-stk-cnt" value="75" min="50" max="100" class="w-full bg-[#080c15] border border-slate-700 rounded px-2.5 py-1.5 text-white">
            </div>
            <div class="col-span-2">
                <label class="block text-slate-400 mb-1">Option Flow Min % (&gt;)</label>
                <input type="number" id="rr-opt-wt" value="75" min="50" max="100" class="w-full bg-[#080c15] border border-slate-700 rounded px-2.5 py-1.5 text-white">
            </div>
        </div>
        <div id="rr-status" class="text-xs text-cyan-300 hidden">Running backtest across historical days (~2–3 mins)...</div>
        <div class="flex justify-end gap-2 pt-2">
            <button type="button" onclick="closeRerunModal()" class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-800 text-slate-300">Cancel</button>
            <button type="button" id="rr-submit" onclick="submitRerun()" class="px-4 py-1.5 rounded-lg text-xs font-bold bg-cyan-500 hover:bg-cyan-400 text-slate-950">Run &amp; Save</button>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
const RAW_EVENTS = @json($events);

// Build canonical 5m timeline from 09:13 (pre-open marker) + 09:15 .. 15:15
const ALL_SLOTS = [];
for (let m = 9 * 60 + 15; m <= 15 * 60 + 15; m += 5) {
    ALL_SLOTS.push(String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0'));
}

const state = {
    scenario: 'S1_STOCKS',
    dir: 'ALL',
    period: 'ALL',
    minN: 5,
    freshOnly: false,
    bodyOnly: false,
    sortKey: 'time',
    sortAsc: true,
    search: '',
    highlightTime: null,
};

let mainChart = null;
let lastComputedSlots = [];

function wilsonLower(wins, n, z = 1.96) {
    if (!n) return 0;
    const p = wins / n;
    const denom = 1 + (z * z) / n;
    const center = p + (z * z) / (2 * n);
    const rad = z * Math.sqrt((p * (1 - p) + (z * z) / (4 * n)) / n);
    return Math.max(0, (center - rad) / denom) * 100;
}

function median(arr) {
    if (!arr.length) return 0;
    const s = [...arr].sort((a, b) => a - b);
    const m = Math.floor(s.length / 2);
    return s.length % 2 === 0 ? (s[m - 1] + s[m]) / 2 : s[m];
}

function summarize(rows) {
    const n = rows.length;
    if (!n) {
        return { n: 0, c1_cnt: 0, c1_pct: 0, c1_wilson: 0, c2_cnt: 0, c2_pct: 0, p20_pct: 0, p30_pct: 0, med_mfe6: 0, med_mae6: 0, avg_streak: 0, bull: 0, bear: 0 };
    }
    let c1 = 0, c2 = 0, p20 = 0, p30 = 0, bull = 0, bear = 0, streakSum = 0;
    const mfes = [], maes = [];
    for (const r of rows) {
        if (r.streak_close >= 1) c1++;
        if (r.streak_close >= 2) c2++;
        if (r.mfe6 >= 20) p20++;
        if (r.mfe6 >= 30) p30++;
        if (r.dir === 'BULL') bull++; else bear++;
        streakSum += r.streak_close;
        mfes.push(r.mfe6);
        maes.push(r.mae6);
    }
    return {
        n,
        c1_cnt: c1,
        c1_pct: +(c1 / n * 100).toFixed(1),
        c1_wilson: +wilsonLower(c1, n).toFixed(1),
        c2_cnt: c2,
        c2_pct: +(c2 / n * 100).toFixed(1),
        p20_pct: +(p20 / n * 100).toFixed(1),
        p30_pct: +(p30 / n * 100).toFixed(1),
        med_mfe6: +median(mfes).toFixed(1),
        med_mae6: +median(maes).toFixed(1),
        avg_streak: +(streakSum / n).toFixed(2),
        bull,
        bear,
    };
}

function filterEvents(scenOverride = null) {
    const scen = scenOverride || state.scenario;
    return RAW_EVENTS.filter(e => {
        if (e.scenario !== scen) return false;
        if (state.dir !== 'ALL' && e.dir !== state.dir) return false;
        if (state.period === 'IN' && e.date > '2026-09-30') return false;
        if (state.period === 'OUT' && e.date < '2026-10-01') return false;
        if (state.freshOnly && e.fresh !== 1) return false;
        if (state.bodyOnly && e.body_ok !== 1) return false;
        return true;
    });
}

function bucket30(t) {
    if (t <= '09:40') return '09:15–09:40 (Open Drive)';
    if (t <= '10:10') return '09:45–10:10 (Morning 1)';
    if (t <= '10:40') return '10:15–10:40 (Morning 2)';
    if (t <= '11:10') return '10:45–11:10 (Morning 3)';
    if (t <= '12:10') return '11:15–12:10 (Midday 1)';
    if (t <= '13:15') return '12:15–13:15 (Midday 2)';
    if (t <= '14:15') return '13:20–14:15 (Afternoon)';
    return '14:20–15:15 (Closing)';
}

function renderAll() {
    const rows = filterEvents();
    const overall = summarize(rows);

    // 1. KPIs
    document.getElementById('kpi-n').textContent = overall.n.toLocaleString();
    document.getElementById('kpi-dir-split').textContent = `BULL ${overall.bull} / BEAR ${overall.bear}`;
    document.getElementById('kpi-c1').textContent = overall.c1_pct + '%';
    document.getElementById('kpi-c1-wilson').textContent = `Wilson 95% LB: ${overall.c1_wilson}%`;
    document.getElementById('kpi-c2').textContent = overall.c2_pct + '%';
    document.getElementById('kpi-streak').textContent = `Avg Streak: ${overall.avg_streak} candles`;
    document.getElementById('kpi-pts').textContent = overall.p30_pct + '%';
    document.getElementById('kpi-pts-sub').textContent = `+20 pts: ${overall.p20_pct}% | +30 pts: ${overall.p30_pct}%`;
    document.getElementById('kpi-mfemae').textContent = `+${overall.med_mfe6} / -${overall.med_mae6}`;
    const rr = overall.med_mae6 > 0 ? (overall.med_mfe6 / overall.med_mae6).toFixed(2) : '∞';
    document.getElementById('kpi-rr').textContent = `Excursion Ratio: ${rr}x`;

    // 2. Group by time slot
    const byTime = {};
    for (const t of ALL_SLOTS) byTime[t] = [];
    for (const r of rows) {
        if (byTime[r.time]) byTime[r.time].push(r);
    }

    const slotStats = ALL_SLOTS.map(t => ({ time: t, ...summarize(byTime[t]) }));
    lastComputedSlots = slotStats;

    renderMainChart(slotStats);
    renderHeatmap();
    renderSessionBuckets(rows);
    renderSnipers(slotStats);
    renderTable(slotStats);
}

function renderMainChart(slotStats) {
    const labels = slotStats.map(s => s.time);
    const c1Data = slotStats.map(s => s.n >= state.minN ? s.c1_pct : null);
    const c2Data = slotStats.map(s => s.n >= state.minN ? s.c2_pct : null);
    const p30Data = slotStats.map(s => s.n >= state.minN ? s.p30_pct : null);
    const c1Colors = slotStats.map(s => {
        if (s.n < state.minN) return 'rgba(51, 65, 85, 0.25)';
        if (s.c1_pct >= 65) return 'rgba(16, 185, 129, 0.85)';
        if (s.c1_pct >= 50) return 'rgba(34, 211, 238, 0.78)';
        return 'rgba(100, 116, 139, 0.55)';
    });

    const ctx = document.getElementById('timeSlotChart').getContext('2d');
    if (mainChart) mainChart.destroy();

    mainChart = new Chart(ctx, {
        type: 'bar',
        data: {
            labels,
            datasets: [
                {
                    label: '≥1 Candle %',
                    data: c1Data,
                    backgroundColor: c1Colors,
                    borderRadius: 3,
                    barPercentage: 0.78,
                    order: 2,
                },
                {
                    label: '≥2 Candles %',
                    data: c2Data,
                    backgroundColor: 'rgba(56, 189, 248, 0.28)',
                    borderColor: 'rgba(56, 189, 248, 0.7)',
                    borderWidth: 1,
                    borderRadius: 2,
                    barPercentage: 0.78,
                    order: 3,
                },
                {
                    type: 'line',
                    label: '+30 Pts Hit %',
                    data: p30Data,
                    borderColor: '#fbbf24',
                    backgroundColor: '#fbbf24',
                    borderWidth: 2,
                    pointRadius: 2,
                    pointHoverRadius: 5,
                    tension: 0.25,
                    spanGaps: true,
                    order: 1,
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            onClick: (_, els) => {
                if (els && els.length) {
                    const t = labels[els[0].index];
                    document.getElementById('table-search').value = t;
                    state.search = t;
                    renderTable(lastComputedSlots);
                }
            },
            plugins: {
                legend: {
                    labels: { color: '#cbd5e1', font: { size: 11, weight: 'bold' } }
                },
                tooltip: {
                    backgroundColor: '#0b1120',
                    borderColor: 'rgba(56, 189, 248, 0.45)',
                    borderWidth: 1,
                    titleColor: '#67e8f9',
                    bodyColor: '#e2e8f0',
                    callbacks: {
                        afterBody: (items) => {
                            const idx = items[0].dataIndex;
                            const s = slotStats[idx];
                            if (!s || !s.n) return ['No triggers'];
                            return [
                                `Triggers (N): ${s.n} (${s.c1_cnt}/${s.n} ≥1C)`,
                                `Wilson 95% LB: ${s.c1_wilson}%`,
                                `+20 Pts Hit: ${s.p20_pct}%`,
                                `Med MFE / MAE: +${s.med_mfe6} / -${s.med_mae6}`,
                            ];
                        }
                    }
                }
            },
            scales: {
                x: {
                    ticks: { color: '#94a3b8', font: { size: 10 }, maxRotation: 45, autoSkip: true, maxTicksLimit: 25 },
                    grid: { color: 'rgba(148, 163, 184, 0.06)' }
                },
                y: {
                    min: 0,
                    max: 100,
                    ticks: { color: '#94a3b8', font: { size: 10 }, callback: v => v + '%' },
                    grid: { color: 'rgba(148, 163, 184, 0.08)' }
                }
            }
        }
    });
}

function renderHeatmap() {
    const scens = [
        { key: 'S1_STOCKS', label: 'S1 Stocks' },
        { key: 'S2_OPTIONS', label: 'S2 Options' },
        { key: 'S3_BOTH', label: 'S3 Both' },
        { key: 'S4_MATRIX_VWAP', label: 'S4 Matrix' },
    ];
    const grid = document.getElementById('heatmap-grid');

    // Header row of timestamps
    let html = `<div class="grid gap-0.5 items-center" style="grid-template-columns: 88px repeat(${ALL_SLOTS.length}, minmax(0, 1fr))">`;
    html += `<div class="text-[10px] font-bold text-slate-500">09:13→15:15</div>`;
    for (const t of ALL_SLOTS) {
        const show = t.endsWith(':00') || t.endsWith(':30') || t === '09:15' || t === '15:15';
        html += `<div class="text-[9px] text-center font-mono text-slate-500">${show ? t.slice(0,5) : ''}</div>`;
    }
    html += `</div>`;

    for (const sc of scens) {
        const ev = filterEvents(sc.key);
        const byT = {};
        for (const r of ev) { (byT[r.time] ||= []).push(r); }

        html += `<div class="grid gap-0.5 items-center" style="grid-template-columns: 88px repeat(${ALL_SLOTS.length}, minmax(0, 1fr))">`;
        html += `<div class="text-[11px] font-bold ${sc.key === state.scenario ? 'text-cyan-300' : 'text-slate-400'} truncate pr-1">${sc.label}</div>`;
        for (const t of ALL_SLOTS) {
            const st = summarize(byT[t] || []);
            let bg = 'bg-slate-900/70 text-slate-600';
            if (st.n >= state.minN) {
                if (st.c1_pct >= 70) bg = 'bg-emerald-500/80 text-slate-950 font-black';
                else if (st.c1_pct >= 60) bg = 'bg-emerald-500/45 text-emerald-200 font-bold';
                else if (st.c1_pct >= 50) bg = 'bg-cyan-500/35 text-cyan-200 font-semibold';
                else bg = 'bg-rose-500/25 text-rose-200/80';
            }
            const title = `${sc.label} @ ${t} | N=${st.n} | >=1C: ${st.c1_pct}% | >=2C: ${st.c2_pct}% | +30pts: ${st.p30_pct}%`;
            html += `<div title="${title}" onclick="focusSlot('${sc.key}','${t}')" class="hm-cell h-6 rounded-[3px] flex items-center justify-center text-[8.5px] tabular-nums ${bg}">${st.n >= state.minN ? Math.round(st.c1_pct) : '·'}</div>`;
        }
        html += `</div>`;
    }

    grid.innerHTML = html;
}

function focusSlot(scenKey, timeStr) {
    if (state.scenario !== scenKey) {
        state.scenario = scenKey;
        document.querySelectorAll('#scenario-tabs .scen-tab').forEach(b => {
            b.classList.toggle('active', b.dataset.scen === scenKey);
        });
    }
    state.search = timeStr;
    document.getElementById('table-search').value = timeStr;
    renderAll();
}

function renderSessionBuckets(rows) {
    const order = [
        '09:15–09:40 (Open Drive)',
        '09:45–10:10 (Morning 1)',
        '10:15–10:40 (Morning 2)',
        '10:45–11:10 (Morning 3)',
        '11:15–12:10 (Midday 1)',
        '12:15–13:15 (Midday 2)',
        '13:20–14:15 (Afternoon)',
        '14:20–15:15 (Closing)',
    ];
    const groups = {};
    for (const k of order) groups[k] = [];
    for (const r of rows) groups[bucket30(r.time)].push(r);

    const container = document.getElementById('session-buckets');
    container.innerHTML = order.map(k => {
        const st = summarize(groups[k]);
        const badge = st.c1_pct >= 55 ? 'text-emerald-300 border-emerald-500/40 bg-emerald-500/10'
                    : st.c1_pct >= 48 ? 'text-cyan-300 border-cyan-500/30 bg-cyan-500/10'
                    : 'text-rose-300 border-rose-500/30 bg-rose-500/10';
        return `
        <div class="bg-[#090e18] border border-slate-800/90 rounded-lg p-3 space-y-1.5">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-bold text-slate-200">${k}</span>
                <span class="px-1.5 py-0.5 rounded text-[10px] font-black border tabular-nums ${badge}">${st.c1_pct}% ≥1C</span>
            </div>
            <div class="flex items-center justify-between text-[11px] text-slate-400 tabular-nums">
                <span>N=${st.n} | ≥2C: <b class="text-cyan-300">${st.c2_pct}%</b></span>
                <span>+30pts: <b class="text-amber-300">${st.p30_pct}%</b></span>
            </div>
            <div class="text-[11px] text-slate-400 tabular-nums">
                Med MFE/MAE: <span class="text-emerald-300">+${st.med_mfe6}</span> / <span class="text-rose-300">-${st.med_mae6}</span>
            </div>
        </div>`;
    }).join('');
}

function renderSnipers(slotStats) {
    const eligible = slotStats.filter(s => s.n >= state.minN);
    eligible.sort((a, b) => (b.c1_wilson - a.c1_wilson) || (b.p30_pct - a.p30_pct) || (b.n - a.n));
    const top12 = eligible.slice(0, 12);

    const el = document.getElementById('sniper-list');
    if (!top12.length) {
        el.innerHTML = `<div class="text-xs text-slate-500 py-8 text-center">No time slots meet Min N ≥ ${state.minN}. Lower Min N to inspect.</div>`;
        return;
    }

    el.innerHTML = top12.map((s, idx) => `
        <div class="flex items-center justify-between bg-[#090e18] border border-slate-800/80 hover:border-cyan-500/40 rounded-lg px-3 py-2 text-xs tabular-nums cursor-pointer"
             onclick="focusSlot('${state.scenario}','${s.time}')">
            <div class="flex items-center gap-2.5">
                <span class="text-[10px] font-black text-slate-500 w-4">#${idx + 1}</span>
                <span class="font-mono font-black text-white">${s.time}</span>
                <span class="text-[11px] text-slate-400">(${s.c1_cnt}/${s.n})</span>
            </div>
            <div class="flex items-center gap-3">
                <span class="font-black ${s.c1_pct >= 65 ? 'text-emerald-400' : 'text-cyan-300'}">${s.c1_pct}%</span>
                <span class="text-[11px] text-slate-400">W:${s.c1_wilson}%</span>
                <span class="text-[11px] text-amber-300 font-bold">+30:${s.p30_pct}%</span>
            </div>
        </div>
    `).join('');
}

function renderTable(slotStats) {
    const q = state.search.trim();
    let rows = slotStats.filter(s => s.n >= state.minN && (!q || s.time.includes(q)));

    rows.sort((a, b) => {
        const va = a[state.sortKey], vb = b[state.sortKey];
        const cmp = typeof va === 'string' ? va.localeCompare(vb) : (va - vb);
        return state.sortAsc ? cmp : -cmp;
    });

    const tbody = document.getElementById('matrix-tbody');
    if (!rows.length) {
        tbody.innerHTML = `<tr><td colspan="10" class="py-8 text-center text-slate-500">No matching slots for current filters.</td></tr>`;
        return;
    }

    tbody.innerHTML = rows.map(s => {
        const c1Cls = s.c1_pct >= 65 ? 'text-emerald-400 font-black' : s.c1_pct >= 50 ? 'text-cyan-300 font-bold' : 'text-slate-300';
        const p30Cls = s.p30_pct >= 50 ? 'text-amber-300 font-black' : 'text-slate-300';
        return `
        <tr class="hover:bg-slate-800/35 transition">
            <td class="py-2 px-2.5 font-mono font-bold text-white">${s.time}</td>
            <td class="py-2 px-2.5 text-right text-slate-300">${s.n}</td>
            <td class="py-2 px-2.5 text-right ${c1Cls}">${s.c1_pct}% <span class="text-[10px] text-slate-500 font-normal">(${s.c1_cnt}/${s.n})</span></td>
            <td class="py-2 px-2.5 text-right text-slate-400">${s.c1_wilson}%</td>
            <td class="py-2 px-2.5 text-right text-cyan-300 font-semibold">${s.c2_pct}%</td>
            <td class="py-2 px-2.5 text-right text-slate-300">${s.avg_streak}</td>
            <td class="py-2 px-2.5 text-right text-slate-200">${s.p20_pct}%</td>
            <td class="py-2 px-2.5 text-right ${p30Cls}">${s.p30_pct}%</td>
            <td class="py-2 px-2.5 text-right text-emerald-400">+${s.med_mfe6}</td>
            <td class="py-2 px-2.5 text-right text-rose-400">-${s.med_mae6}</td>
        </tr>`;
    }).join('');
}

function sortTable(key) {
    if (state.sortKey === key) state.sortAsc = !state.sortAsc;
    else { state.sortKey = key; state.sortAsc = (key === 'time'); }
    renderTable(lastComputedSlots);
}

function copyTopWhitelist() {
    const eligible = lastComputedSlots.filter(s => s.n >= state.minN);
    eligible.sort((a, b) => (b.c1_wilson - a.c1_wilson) || (b.p30_pct - a.p30_pct));
    const list = eligible.slice(0, 10).map(s => s.time).join(', ');
    navigator.clipboard?.writeText(list);
    alert('Copied Top 10 Sniper Times (' + state.scenario + '):\n' + list);
}

function exportFilteredCsv() {
    const header = ['Time', 'N', 'Win_1C_Cnt', 'Win_1C_Pct', 'Wilson_LB_Pct', 'Win_2C_Cnt', 'Win_2C_Pct', 'Avg_Streak', 'Hit_20pts_Pct', 'Hit_30pts_Pct', 'Med_MFE_30m', 'Med_MAE_30m'];
    const lines = [header.join(',')];
    for (const s of lastComputedSlots) {
        if (s.n < state.minN) continue;
        lines.push([s.time, s.n, s.c1_cnt, s.c1_pct, s.c1_wilson, s.c2_cnt, s.c2_pct, s.avg_streak, s.p20_pct, s.p30_pct, s.med_mfe6, s.med_mae6].join(','));
    }
    const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `nifty_timeslot_${state.scenario}_${state.dir}.csv`;
    a.click();
    URL.revokeObjectURL(url);
}

function openRerunModal() {
    const m = document.getElementById('rerun-modal');
    m.classList.remove('hidden');
    m.classList.add('flex');
}

function closeRerunModal() {
    const m = document.getElementById('rerun-modal');
    m.classList.add('hidden');
    m.classList.remove('flex');
}

async function submitRerun() {
    const btn = document.getElementById('rr-submit');
    const st  = document.getElementById('rr-status');
    btn.disabled = true;
    btn.textContent = 'Running...';
    st.classList.remove('hidden');

    try {
        const res = await fetch("{{ route('api.time.slot.probability.run') }}", {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify({
                from_date: document.getElementById('rr-from').value,
                to_date: document.getElementById('rr-to').value,
                stock_wt_min: document.getElementById('rr-stk-wt').value,
                stock_cnt_min: document.getElementById('rr-stk-cnt').value,
                opt_wt_min: document.getElementById('rr-opt-wt').value,
            })
        });
        const json = await res.json();
        if (json.success) {
            window.location.reload();
        } else {
            alert('Backtest failed: ' + (json.message || 'Unknown error'));
        }
    } catch (e) {
        alert('Error running backtest: ' + e.message);
    } finally {
        btn.disabled = false;
        btn.textContent = 'Run & Save';
        st.classList.add('hidden');
    }
}

// Event bindings
document.querySelectorAll('#scenario-tabs .scen-tab').forEach(btn => {
    btn.addEventListener('click', () => {
        document.querySelectorAll('#scenario-tabs .scen-tab').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        state.scenario = btn.dataset.scen;
        renderAll();
    });
});

document.querySelectorAll('#dir-filter .dir-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        document.querySelectorAll('#dir-filter .dir-btn').forEach(b => {
            b.classList.remove('bg-cyan-500/20', 'text-cyan-300');
            b.classList.add('text-slate-400');
        });
        btn.classList.add('bg-cyan-500/20', 'text-cyan-300');
        btn.classList.remove('text-slate-400');
        state.dir = btn.dataset.dir;
        renderAll();
    });
});

document.getElementById('period-filter').addEventListener('change', e => { state.period = e.target.value; renderAll(); });
document.getElementById('min-n-filter').addEventListener('change', e => { state.minN = parseInt(e.target.value, 10) || 1; renderAll(); });
document.getElementById('fresh-toggle').addEventListener('change', e => { state.freshOnly = e.target.checked; renderAll(); });
document.getElementById('body-toggle').addEventListener('change', e => { state.bodyOnly = e.target.checked; renderAll(); });
document.getElementById('table-search').addEventListener('input', e => { state.search = e.target.value; renderTable(lastComputedSlots); });

document.addEventListener('DOMContentLoaded', renderAll);
</script>
@endpush
