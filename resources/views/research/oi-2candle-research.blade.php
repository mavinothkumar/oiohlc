@extends('layouts.app')

@section('title', 'OI Confluence Research Lab (1-Year)')

@push('styles')
<style>
    body {
        background-color: #0b0e14 !important;
        color: #d1d5db;
    }
    .glass-card {
        background: #111827;
        border: 1px solid #1f2937;
        border-radius: 0.75rem;
    }
    .filter-input {
        background: #0f172a;
        border: 1px solid #334155;
        color: #e2e8f0;
        border-radius: 0.5rem;
        padding: 0.375rem 0.625rem;
        font-size: 0.8125rem;
    }
    .filter-input:focus {
        outline: none;
        border-color: #38bdf8;
    }
</style>
@endpush

@section('content')
<div class="max-w-[1650px] mx-auto px-4 py-4 space-y-4">
    <!-- Header + Mode Switcher -->
    <div class="glass-card p-4 flex flex-wrap items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-xl font-bold text-white tracking-tight">OI Confluence Research Lab</h1>
                <span class="px-2.5 py-0.5 text-xs font-semibold rounded-full bg-sky-500/20 text-sky-300 border border-sky-500/30">
                    {{ $meta['from_date'] }} → {{ $meta['to_date'] }} ({{ $meta['days_count'] }} Trading Days)
                </span>
            </div>
            <p class="text-xs text-slate-400 mt-1">
                Compare 1-Candle Confluence (STK ≥ 60% + OPT ≥ 75% + Top-8 ≥ 6/8 + 500-Strike, Skip Expiry) vs 2-Candle Patterns across 1 full year.
            </p>
        </div>

        <div class="flex items-center gap-2 flex-wrap">
            <button id="tabBtn1c" onclick="switchDatasetTab('1c')"
                    class="px-3 py-1.5 text-xs font-bold rounded-lg bg-emerald-600/30 text-emerald-200 border border-emerald-500/60 transition">
                1-Candle STK+OPT ({{ $meta1c['total_records'] ?? count($records1c) }})
            </button>
            <button id="tabBtn2c" onclick="switchDatasetTab('2c')"
                    class="px-3 py-1.5 text-xs font-semibold rounded-lg bg-slate-800 text-slate-300 border border-slate-700 transition">
                2-Candle Patterns ({{ $meta['total_records'] ?? count($records) }})
            </button>
            <a href="{{ route('nifty.multi.timeframe.monitor.v2') }}"
               class="px-3 py-1.5 text-xs font-semibold rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700 transition ml-2">
                ← Monitor V2
            </a>
        </div>
    </div>

    <!-- ════════════════════════════════════════════════════════════════════ -->
    <!-- TAB 1: 1-CANDLE CONFLUENCE (STK >= 60% + OPT >= 75% + 30-MIN VIEW)  -->
    <!-- ════════════════════════════════════════════════════════════════════ -->
    <div id="panel1c" class="space-y-4">
        <div class="glass-card p-4">
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
                <div>
                    <label class="block text-[11px] text-slate-400 mb-1">ATM Execution Mode</label>
                    <select id="c1Mode" class="filter-input w-full" onchange="render1c()">
                        <option value="atm_sell" selected>ATM SELL (PE Bull / CE Bear)</option>
                        <option value="atm_buy">ATM BUY (CE Bull / PE Bear)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] text-slate-400 mb-1">OI Buildup Group</label>
                    <select id="c1Group" class="filter-input w-full" onchange="render1c()">
                        <option value="ALL" selected>ALL (Group A + B + C)</option>
                        <option value="GROUP_A">Group A (LB + SB)</option>
                        <option value="GROUP_B">Group B (SC + SB/LU)</option>
                        <option value="GROUP_C">Group C (SC/LB + SB/LU)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] text-slate-400 mb-1">Direction</label>
                    <select id="c1Dir" class="filter-input w-full" onchange="render1c()">
                        <option value="ALL" selected>ALL (Bull + Bear)</option>
                        <option value="BULL">BULL Only</option>
                        <option value="BEAR">BEAR Only</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] text-slate-400 mb-1">30-Min Time Window</label>
                    <select id="c1Window" class="filter-input w-full" onchange="render1c()">
                        <option value="ALL" selected>All Windows (09:20–15:30)</option>
                        <option value="09:35-15:00">09:35 – 15:00 (Skip Open/Close)</option>
                        <option value="12:05-12:30">12:05 – 12:30 (Prime 1)</option>
                        <option value="14:05-15:00">14:05 – 15:00 (Prime 2)</option>
                        <option value="11:05-11:30">11:05 – 11:30 (Prime 3)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] text-slate-400 mb-1">Min Strikes (of 8)</label>
                    <select id="c1Hits" class="filter-input w-full" onchange="render1c()">
                        <option value="6" selected>≥ 6/8</option>
                        <option value="7">≥ 7/8</option>
                        <option value="8">8/8 Full</option>
                    </select>
                </div>
                <div class="flex items-end pb-1.5">
                    <label class="inline-flex items-center gap-2 text-xs text-slate-200 cursor-pointer">
                        <input type="checkbox" id="c1BarOk" class="rounded bg-slate-800 border-slate-600 text-emerald-500" onchange="render1c()">
                        <span>C1 Candle Closed in Dir</span>
                    </label>
                </div>
            </div>
        </div>

        <!-- 1C KPI Cards -->
        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3" id="c1KpiGrid"></div>

        <!-- 1C Full 30-Min Time-Period Breakdown + Signal Log -->
        <div class="grid grid-cols-1 xl:grid-cols-12 gap-4">
            <div class="glass-card p-4 xl:col-span-5">
                <div class="flex items-center justify-between mb-2">
                    <div>
                        <h2 class="text-sm font-bold text-white">30-Minute Time Period Breakdown (Click Row to Filter)</h2>
                        <p class="text-[11px] text-slate-400">1-Candle + STK ≥ 60% + OPT ≥ 75% + Top-8 ≥ 6/8 + 500 (Skip Expiry)</p>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="text-[11px] uppercase text-slate-400 border-b border-slate-800">
                            <tr>
                                <th class="py-2 pr-2">30m Window</th>
                                <th class="py-2 px-1 text-right">N</th>
                                <th class="py-2 px-1 text-right">+15m</th>
                                <th class="py-2 px-1 text-right">+5/-5</th>
                                <th class="py-2 px-1 text-right">+5/-10</th>
                                <th class="py-2 px-1 text-right">Avg</th>
                                <th class="py-2 pl-1 text-right">MFE / MAE</th>
                            </tr>
                        </thead>
                        <tbody id="c1BucketBody" class="divide-y divide-slate-800/70"></tbody>
                    </table>
                </div>
            </div>

            <div class="glass-card p-4 xl:col-span-7">
                <div class="flex items-center justify-between mb-2">
                    <div>
                        <h2 class="text-sm font-bold text-white">1-Candle Signal Log (<span id="c1LogCount">0</span> matches · latest 300)</h2>
                        <p class="text-[11px] text-slate-400">ATM option execution at C1 close; evaluated over next 3 candles (+5m, +10m, +15m)</p>
                    </div>
                </div>
                <div class="overflow-x-auto max-h-[520px] overflow-y-auto">
                    <table class="w-full text-xs text-left whitespace-nowrap">
                        <thead class="text-[11px] uppercase text-slate-400 border-b border-slate-800 sticky top-0 bg-[#111827]">
                            <tr>
                                <th class="py-2 pr-2">Date</th>
                                <th class="py-2 px-2">Time</th>
                                <th class="py-2 px-2">Group</th>
                                <th class="py-2 px-2">Dir</th>
                                <th class="py-2 px-2 text-right">STK / OPT</th>
                                <th class="py-2 px-2 text-right">Hits</th>
                                <th class="py-2 px-2 text-right">ATM</th>
                                <th class="py-2 px-2 text-right">+5m</th>
                                <th class="py-2 px-2 text-right">+15m</th>
                                <th class="py-2 px-2 text-right">MFE / MAE</th>
                                <th class="py-2 pl-2 text-center">+5/-10</th>
                            </tr>
                        </thead>
                        <tbody id="c1LogBody" class="divide-y divide-slate-800/60"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- ════════════════════════════════════════════════════════════════════ -->
    <!-- TAB 2: 2-CANDLE PATTERNS (5,245 RECORDS)                             -->
    <!-- ════════════════════════════════════════════════════════════════════ -->
    <div id="panel2c" class="space-y-4 hidden">
        <!-- Quick Presets + Interactive Filters -->
        <div class="glass-card p-4 space-y-3">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wider text-slate-400 mr-1">Quick Presets:</span>
                <button onclick="applyPreset('atm_sell_grpA')" class="px-2.5 py-1 text-xs font-semibold rounded-md bg-emerald-600/20 hover:bg-emerald-600/30 text-emerald-300 border border-emerald-500/40 transition">
                    ATM SELL · Group A + 2BarBO (72% +5/-10)
                </button>
                <button onclick="applyPreset('atm_sell_twap')" class="px-2.5 py-1 text-xs font-semibold rounded-md bg-amber-600/20 hover:bg-amber-600/30 text-amber-300 border border-amber-500/40 transition">
                    ATM SELL · ALL + 2BarBO + SpotTWAP (6.3/d · 74% HoldC1)
                </button>
                <button onclick="applyPreset('atm_buy_twap')" class="px-2.5 py-1 text-xs font-semibold rounded-md bg-sky-600/20 hover:bg-sky-600/30 text-sky-300 border border-sky-500/40 transition">
                    ATM BUY · ALL + 2BarBO + SpotTWAP (+8.9/-2.6 MFE/MAE)
                </button>
                <button onclick="applyPreset('reset')" class="px-2.5 py-1 text-xs font-semibold rounded-md bg-slate-700/50 hover:bg-slate-700 text-slate-300 border border-slate-600 transition">
                    Reset All
                </button>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-6 gap-3 pt-1">
                <div>
                    <label class="block text-[11px] text-slate-400 mb-1">Pricing / Execution Mode</label>
                    <select id="fPriceMode" class="filter-input w-full" onchange="renderAll()">
                        <option value="ATM_SELL" selected>ATM SELL (PE Bull / CE Bear)</option>
                        <option value="ATM_BUY">ATM BUY (CE Bull / PE Bear)</option>
                        <option value="TOP8">Top-8 OI Strike (Auto BUY/SELL)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] text-slate-400 mb-1">Pattern Group</label>
                    <select id="fGroup" class="filter-input w-full" onchange="renderAll()">
                        <option value="ALL" selected>ALL Groups</option>
                        <option value="GROUP_A">Group A (LB + SB)</option>
                        <option value="GROUP_B">Group B (SC + SB/LU)</option>
                        <option value="GROUP_C_TRANSITION">Group C (Transitions)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] text-slate-400 mb-1">Spot Direction</label>
                    <select id="fDir" class="filter-input w-full" onchange="renderAll()">
                        <option value="ALL">ALL (Bull + Bear)</option>
                        <option value="BULL">BULL Only</option>
                        <option value="BEAR">BEAR Only</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] text-slate-400 mb-1">Time Window</label>
                    <select id="fStartTime" class="filter-input w-full" onchange="renderAll()">
                        <option value="00:00-23:59">All Times (09:20+)</option>
                        <option value="09:40-15:30" selected>Skip Open (≥ 09:40)</option>
                        <option value="10:05-15:30">Post-10:00 (≥ 10:05)</option>
                        <option value="10:05-10:30">10:05 – 10:30</option>
                        <option value="11:35-12:00">11:35 – 12:00</option>
                        <option value="12:35-13:30">12:35 – 13:30 (Midday)</option>
                        <option value="14:05-14:30">14:05 – 14:30 (Afternoon)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] text-slate-400 mb-1">Min Strikes (of 8)</label>
                    <select id="fMinHits" class="filter-input w-full" onchange="renderAll()">
                        <option value="0">Any (≥ 0/8)</option>
                        <option value="5">≥ 5/8</option>
                        <option value="6" selected>≥ 6/8</option>
                        <option value="7">≥ 7/8</option>
                        <option value="8">8/8 Full</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] text-slate-400 mb-1">Min Prob %</label>
                    <select id="fMinProb" class="filter-input w-full" onchange="renderAll()">
                        <option value="0" selected>All Prob%</option>
                        <option value="65">≥ 65%</option>
                        <option value="75">≥ 75%</option>
                        <option value="80">≥ 80%</option>
                    </select>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-5 pt-1 border-t border-slate-800/80">
                <label class="inline-flex items-center gap-2 text-xs text-slate-200 cursor-pointer">
                    <input type="checkbox" id="fTwoBarBo" class="rounded bg-slate-800 border-slate-600 text-emerald-500" checked onchange="renderAll()">
                    <span>2-Bar Breakout (C1+C2)</span>
                </label>
                <label class="inline-flex items-center gap-2 text-xs text-slate-200 cursor-pointer">
                    <input type="checkbox" id="fSkipExp" class="rounded bg-slate-800 border-slate-600 text-amber-500" checked onchange="renderAll()">
                    <span>Skip Expiry Days</span>
                </label>
                <label class="inline-flex items-center gap-2 text-xs text-slate-200 cursor-pointer">
                    <input type="checkbox" id="f500" class="rounded bg-slate-800 border-slate-600 text-sky-500" checked onchange="renderAll()">
                    <span>500-Strike Only</span>
                </label>
                <label class="inline-flex items-center gap-2 text-xs text-slate-200 cursor-pointer">
                    <input type="checkbox" id="fSpotTwap" class="rounded bg-slate-800 border-slate-600 text-teal-500" checked onchange="renderAll()">
                    <span>Spot TWAP Aligned</span>
                </label>
                <label class="inline-flex items-center gap-2 text-xs text-slate-200 cursor-pointer">
                    <input type="checkbox" id="fOptVwap" class="rounded bg-slate-800 border-slate-600 text-emerald-500" onchange="renderAll()">
                    <span>Opt VWAP Aligned</span>
                </label>
                <label class="inline-flex items-center gap-2 text-xs text-slate-200 cursor-pointer">
                    <input type="checkbox" id="fTop10" class="rounded bg-slate-800 border-slate-600 text-sky-500" onchange="renderAll()">
                    <span>Day Top-10 OI</span>
                </label>
            </div>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3" id="kpiGrid"></div>

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
            <div class="glass-card p-4 xl:col-span-2">
                <div class="flex items-center justify-between mb-3">
                    <div>
                        <h2 class="text-sm font-bold text-white">Strategy Combo Finder (1-Year · Click Row to Apply)</h2>
                        <p class="text-[11px] text-slate-400">Sorted by +5/-10 Scalp Win % &amp; Hold C1 Saturation %</p>
                    </div>
                </div>
                <div class="overflow-x-auto max-h-80 overflow-y-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="text-[11px] uppercase text-slate-400 border-b border-slate-800 sticky top-0 bg-[#111827]">
                            <tr>
                                <th class="py-2 pr-3">Rule Combination</th>
                                <th class="py-2 px-2 text-right">N (/day)</th>
                                <th class="py-2 px-2 text-right">Hold C1</th>
                                <th class="py-2 px-2 text-right">+15m Win</th>
                                <th class="py-2 px-2 text-right">+5/-10 Scalp</th>
                                <th class="py-2 px-2 text-right">Avg +15m</th>
                                <th class="py-2 px-2 text-right">MFE / MAE</th>
                            </tr>
                        </thead>
                        <tbody id="comboBody" class="divide-y divide-slate-800/70"></tbody>
                    </table>
                </div>
            </div>

            <div class="glass-card p-4">
                <h2 class="text-sm font-bold text-white mb-1">30-Min Time-of-Day Breakdown</h2>
                <p class="text-[11px] text-slate-400 mb-3">Current filtered selection mapped by 30m session</p>
                <div class="overflow-x-auto max-h-80 overflow-y-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="text-[11px] uppercase text-slate-400 border-b border-slate-800 sticky top-0 bg-[#111827]">
                            <tr>
                                <th class="py-2 pr-2">Window</th>
                                <th class="py-2 px-1 text-right">N</th>
                                <th class="py-2 px-1 text-right">HoldC1</th>
                                <th class="py-2 px-1 text-right">+15m</th>
                                <th class="py-2 pl-1 text-right">Avg</th>
                            </tr>
                        </thead>
                        <tbody id="sessionBody" class="divide-y divide-slate-800/70"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="glass-card p-4">
            <div class="flex items-center justify-between mb-3">
                <div>
                    <h2 class="text-sm font-bold text-white">Filtered Signal Validation Log (<span id="logCount">0</span> matches · latest 300)</h2>
                    <p class="text-[11px] text-slate-400">Contract, C1 saturation LTP, C2 entry LTP, and +5m/+10m/+15m/+30m option P&amp;L</p>
                </div>
            </div>
            <div class="overflow-x-auto max-h-[540px] overflow-y-auto">
                <table class="w-full text-xs text-left whitespace-nowrap">
                    <thead class="text-[11px] uppercase text-slate-400 border-b border-slate-800 sticky top-0 bg-[#111827]">
                        <tr>
                            <th class="py-2 pr-3">Date</th>
                            <th class="py-2 px-2">Time</th>
                            <th class="py-2 px-2">Group</th>
                            <th class="py-2 px-2">Action &amp; Strike</th>
                            <th class="py-2 px-2 text-right">Hits</th>
                            <th class="py-2 px-2 text-right">C1 Sat LTP</th>
                            <th class="py-2 px-2 text-right">C2 Entry LTP</th>
                            <th class="py-2 px-2 text-right">Opt +5m</th>
                            <th class="py-2 px-2 text-right">Opt +10m</th>
                            <th class="py-2 px-2 text-right">Opt +15m</th>
                            <th class="py-2 px-2 text-right">Opt +30m</th>
                            <th class="py-2 px-2 text-right">Opt MFE / MAE</th>
                            <th class="py-2 px-2 text-center">Hold C1</th>
                            <th class="py-2 pl-2 text-right">Spot +15m</th>
                        </tr>
                    </thead>
                    <tbody id="logBody" class="divide-y divide-slate-800/60"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
const ALL_RECORDS = @json($records);
const RECORDS_1C = @json($records1c);
const DAYS_COUNT = {{ max(1, (int) ($meta['days_count'] ?? 234)) }};

const SESSIONS_30 = [
    '09:20-09:30','09:35-10:00','10:05-10:30','10:35-11:00','11:05-11:30','11:35-12:00',
    '12:05-12:30','12:35-13:00','13:05-13:30','13:35-14:00','14:05-14:30','14:35-15:00','15:05-15:30'
];

function switchDatasetTab(tab) {
    const p1 = document.getElementById('panel1c');
    const p2 = document.getElementById('panel2c');
    const b1 = document.getElementById('tabBtn1c');
    const b2 = document.getElementById('tabBtn2c');
    if (tab === '1c') {
        p1.classList.remove('hidden');
        p2.classList.add('hidden');
        b1.className = 'px-3 py-1.5 text-xs font-bold rounded-lg bg-emerald-600/30 text-emerald-200 border border-emerald-500/60 transition';
        b2.className = 'px-3 py-1.5 text-xs font-semibold rounded-lg bg-slate-800 text-slate-300 border border-slate-700 transition';
    } else {
        p1.classList.add('hidden');
        p2.classList.remove('hidden');
        b2.className = 'px-3 py-1.5 text-xs font-bold rounded-lg bg-emerald-600/30 text-emerald-200 border border-emerald-500/60 transition';
        b1.className = 'px-3 py-1.5 text-xs font-semibold rounded-lg bg-slate-800 text-slate-300 border border-slate-700 transition';
    }
}

function bucket30(hm) {
    if (hm <= '09:30') return '09:20-09:30';
    if (hm <= '10:00') return '09:35-10:00';
    if (hm <= '10:30') return '10:05-10:30';
    if (hm <= '11:00') return '10:35-11:00';
    if (hm <= '11:30') return '11:05-11:30';
    if (hm <= '12:00') return '11:35-12:00';
    if (hm <= '12:30') return '12:05-12:30';
    if (hm <= '13:00') return '12:35-13:00';
    if (hm <= '13:30') return '13:05-13:30';
    if (hm <= '14:00') return '13:35-14:00';
    if (hm <= '14:30') return '14:05-14:30';
    if (hm <= '15:00') return '14:35-15:00';
    return '15:05-15:30';
}

function pctBadge(val) {
    if (val >= 70) return `<span class="px-1.5 py-0.5 rounded bg-emerald-500/25 text-emerald-300 font-bold border border-emerald-500/40">${val}%</span>`;
    if (val >= 65) return `<span class="px-1.5 py-0.5 rounded bg-teal-500/20 text-teal-300 font-semibold border border-teal-500/30">${val}%</span>`;
    if (val >= 58) return `<span class="text-sky-300 font-medium">${val}%</span>`;
    return `<span class="text-slate-400">${val}%</span>`;
}

// ── 1-CANDLE RENDERING ──
function select1cWindow(win) {
    const sel = document.getElementById('c1Window');
    if (!Array.from(sel.options).some(o => o.value === win)) {
        const opt = document.createElement('option');
        opt.value = win; opt.textContent = win;
        sel.appendChild(opt);
    }
    sel.value = win;
    render1c();
}

function render1c() {
    const pfx = document.getElementById('c1Mode').value;
    const grp = document.getElementById('c1Group').value;
    const dir = document.getElementById('c1Dir').value;
    const win = document.getElementById('c1Window').value;
    const minHits = Number(document.getElementById('c1Hits').value);
    const barOk = document.getElementById('c1BarOk').checked;

    const baseFiltered = RECORDS_1C.filter(r => {
        if (grp !== 'ALL' && r.group !== grp) return false;
        if (dir !== 'ALL' && r.direction !== dir) return false;
        if (r.hits < minHits) return false;
        if (barOk && !r.c1_bar_ok) return false;
        if (r[`${pfx}_c3`] === null || r[`${pfx}_c3`] === undefined) return false;
        return true;
    });

    const filtered = baseFiltered.filter(r => {
        if (win === 'ALL') return true;
        const [ws, we] = win.split('-');
        return r.time >= ws && r.time <= we;
    });

    const calc1c = list => {
        const n = list.length;
        if (!n) return { n:0, perDay:'0.0', w15:0, r55:0, r510:0, avg:'0.0', mfe:'0.0', mae:'0.0' };
        const pct = c => Math.round((c / n) * 100);
        const avg = k => (list.reduce((s, x) => s + Number(x[k] || 0), 0) / n).toFixed(1);
        return {
            n,
            perDay: (n / DAYS_COUNT).toFixed(2),
            w15: pct(list.filter(x => x[`${pfx}_c3`] > 0).length),
            r55: pct(list.filter(x => x[`${pfx}_rr5_5`]).length),
            r510: pct(list.filter(x => x[`${pfx}_rr5_10`]).length),
            avg: avg(`${pfx}_c3`),
            mfe: avg(`${pfx}_mfe`),
            mae: avg(`${pfx}_mae`),
        };
    };

    const s = calc1c(filtered);
    document.getElementById('c1KpiGrid').innerHTML = `
        <div class="glass-card p-3">
            <div class="text-[11px] text-slate-400">1-Candle Signals (N)</div>
            <div class="text-xl font-bold text-white mt-0.5">${s.n}</div>
            <div class="text-[11px] text-slate-400 mt-0.5">${s.perDay} trades / day</div>
        </div>
        <div class="glass-card p-3">
            <div class="text-[11px] text-slate-400">+5 / -10 Scalp Win %</div>
            <div class="text-xl font-bold mt-0.5">${pctBadge(s.r510)}</div>
            <div class="text-[11px] text-slate-400 mt-0.5">+5/-5 Win: ${s.r55}%</div>
        </div>
        <div class="glass-card p-3">
            <div class="text-[11px] text-slate-400">+15m Fixed Win %</div>
            <div class="text-xl font-bold mt-0.5">${pctBadge(s.w15)}</div>
            <div class="text-[11px] text-slate-400 mt-0.5">3 candles after C1</div>
        </div>
        <div class="glass-card p-3">
            <div class="text-[11px] text-slate-400">Avg Option +15m Pts</div>
            <div class="text-xl font-bold font-mono ${Number(s.avg)>=0?'text-emerald-400':'text-rose-400'} mt-0.5">
                ${Number(s.avg)>=0?'+':''}${s.avg}
            </div>
        </div>
        <div class="glass-card p-3">
            <div class="text-[11px] text-slate-400">Avg Option MFE (15m)</div>
            <div class="text-xl font-bold font-mono text-emerald-400 mt-0.5">+${s.mfe}</div>
        </div>
        <div class="glass-card p-3">
            <div class="text-[11px] text-slate-400">Avg Option MAE (15m)</div>
            <div class="text-xl font-bold font-mono text-rose-400 mt-0.5">${s.mae}</div>
        </div>
    `;

    document.getElementById('c1BucketBody').innerHTML = SESSIONS_30.map(b => {
        const sub = baseFiltered.filter(x => bucket30(x.time) === b);
        const st = calc1c(sub);
        const active = win === b ? 'bg-sky-500/15' : 'hover:bg-slate-800/50';
        if (!st.n) return `<tr><td class="py-1.5 pr-2 text-slate-500 font-mono">${b}</td><td colspan="6" class="py-1.5 text-right text-slate-600">0</td></tr>`;
        return `
            <tr class="cursor-pointer transition ${active}" onclick="select1cWindow('${b}')">
                <td class="py-1.5 pr-2 font-mono text-slate-200">${b}</td>
                <td class="py-1.5 px-1 text-right font-mono text-slate-300">${st.n}</td>
                <td class="py-1.5 px-1 text-right">${pctBadge(st.w15)}</td>
                <td class="py-1.5 px-1 text-right">${pctBadge(st.r55)}</td>
                <td class="py-1.5 px-1 text-right">${pctBadge(st.r510)}</td>
                <td class="py-1.5 px-1 text-right font-mono ${Number(st.avg)>=0?'text-emerald-400':'text-rose-400'}">${Number(st.avg)>=0?'+':''}${st.avg}</td>
                <td class="py-1.5 pl-1 text-right font-mono"><span class="text-emerald-400">+${st.mfe}</span>/<span class="text-rose-400">${st.mae}</span></td>
            </tr>
        `;
    }).join('');

    document.getElementById('c1LogCount').textContent = filtered.length;
    const fmt = v => `<span class="font-mono ${v >= 0 ? 'text-emerald-400' : 'text-rose-400'}">${v >= 0 ? '+' : ''}${Number(v).toFixed(1)}</span>`;
    document.getElementById('c1LogBody').innerHTML = filtered.slice(-300).reverse().map(r => `
        <tr class="hover:bg-slate-800/40">
            <td class="py-1.5 pr-2 font-mono text-slate-300">${r.trade_date}</td>
            <td class="py-1.5 px-2 font-mono text-white">${r.time}</td>
            <td class="py-1.5 px-2 text-slate-300">${r.group}</td>
            <td class="py-1.5 px-2">
                <span class="px-1.5 py-0.5 rounded text-[10px] font-bold ${r.direction === 'BULL' ? 'bg-emerald-500/20 text-emerald-300' : 'bg-rose-500/20 text-rose-300'}">${r.direction}</span>
            </td>
            <td class="py-1.5 px-2 text-right font-mono text-slate-300">${Math.round(r.stk_pct)}% / ${Math.round(r.opt_pct)}%</td>
            <td class="py-1.5 px-2 text-right font-mono">${r.hits}/8</td>
            <td class="py-1.5 px-2 text-right font-mono text-white">${r.atm_strike}</td>
            <td class="py-1.5 px-2 text-right">${fmt(r[`${pfx}_c1`])}</td>
            <td class="py-1.5 px-2 text-right">${fmt(r[`${pfx}_c3`])}</td>
            <td class="py-1.5 px-2 text-right font-mono"><span class="text-emerald-400">+${Number(r[`${pfx}_mfe`]).toFixed(1)}</span> / <span class="text-rose-400">${Number(r[`${pfx}_mae`]).toFixed(1)}</span></td>
            <td class="py-1.5 pl-2 text-center font-mono">
                <span class="${r[`${pfx}_rr5_10`] ? 'text-emerald-400 font-bold' : 'text-rose-400'}">${r[`${pfx}_rr5_10`] ? 'WIN' : 'LOSS'}</span>
            </td>
        </tr>
    `).join('');
}

// ── 2-CANDLE RENDERING ──
const COMBO_DEFS = [
    { label: 'ATM SELL | Group A | ≥09:40 | 2BarBO | SkipExp', f: { mode:'ATM_SELL', group:'GROUP_A', dir:'ALL', start:'09:40-15:30', hits:6, prob:0, f500:true, top10:false, twoBar:true, skipExp:true, spotTwap:false, optVwap:false } },
    { label: 'ATM SELL | ALL | ≥09:40 | 2BarBO + SpotTWAP', f: { mode:'ATM_SELL', group:'ALL', dir:'ALL', start:'09:40-15:30', hits:6, prob:0, f500:true, top10:false, twoBar:true, skipExp:true, spotTwap:true, optVwap:false } },
    { label: 'ATM SELL | ALL | ≥09:40 | 2BarBO (No TWAP)', f: { mode:'ATM_SELL', group:'ALL', dir:'ALL', start:'09:40-15:30', hits:6, prob:0, f500:true, top10:false, twoBar:true, skipExp:false, spotTwap:false, optVwap:false } },
    { label: 'ATM SELL | Group B | ≥09:40 | 2BarBO | SkipExp', f: { mode:'ATM_SELL', group:'GROUP_B', dir:'ALL', start:'09:40-15:30', hits:6, prob:0, f500:true, top10:false, twoBar:true, skipExp:true, spotTwap:false, optVwap:false } },
    { label: 'ATM BUY | Group A | ≥09:40 | 2BarBO | SkipExp', f: { mode:'ATM_BUY', group:'GROUP_A', dir:'ALL', start:'09:40-15:30', hits:6, prob:0, f500:true, top10:false, twoBar:true, skipExp:true, spotTwap:false, optVwap:false } },
    { label: 'ATM BUY | ALL | ≥09:40 | 2BarBO + SpotTWAP', f: { mode:'ATM_BUY', group:'ALL', dir:'ALL', start:'09:40-15:30', hits:6, prob:0, f500:true, top10:false, twoBar:true, skipExp:true, spotTwap:true, optVwap:false } },
    { label: 'ATM BUY | Group B | ≥09:40 | 2BarBO + SpotTWAP', f: { mode:'ATM_BUY', group:'GROUP_B', dir:'ALL', start:'09:40-15:30', hits:6, prob:0, f500:true, top10:false, twoBar:true, skipExp:true, spotTwap:true, optVwap:false } },
    { label: 'Top-8 Strike | Group A | 12:35–13:30 | SkipExp', f: { mode:'TOP8', group:'GROUP_A', dir:'ALL', start:'12:35-13:30', hits:6, prob:0, f500:true, top10:false, twoBar:false, skipExp:true, spotTwap:false, optVwap:false } },
];

function getMetricRow(r, mode) {
    if (mode === 'ATM_SELL') return { act:'SELL', contract:r.atm_sell_contract, c1:r.atm_sell_c1_ltp, c2:r.atm_sell_c2_ltp, p3:r.atm_sell_c3, p4:r.atm_sell_c4, p5:r.atm_sell_c5, p8:r.atm_sell_c8, mfe:r.atm_sell_mfe, mae:r.atm_sell_mae, hold:r.atm_sell_hold_c1, rr5_5:r.atm_sell_rr5_5, rr8_8:r.atm_sell_rr8_8, rr5_10:r.atm_sell_rr5_10 };
    if (mode === 'ATM_BUY') return { act:'BUY', contract:r.atm_buy_contract, c1:r.atm_buy_c1_ltp, c2:r.atm_buy_c2_ltp, p3:r.atm_buy_c3, p4:r.atm_buy_c4, p5:r.atm_buy_c5, p8:r.atm_buy_c8, mfe:r.atm_buy_mfe, mae:r.atm_buy_mae, hold:r.atm_buy_hold_c1, rr5_5:r.atm_buy_rr5_5, rr8_8:r.atm_buy_rr8_8, rr5_10:r.atm_buy_rr5_10 };
    return { act:r.opt_action, contract:r.opt_contract, c1:r.opt_c1_ltp, c2:r.opt_c2_ltp, p3:r.opt_c3_pts, p4:r.opt_c4_pts, p5:r.opt_c5_pts, p8:r.opt_c8_pts, mfe:r.opt_mfe_15, mae:r.opt_mae_15, hold:r.opt_hold_c1, rr5_5:r.opt_c5_pts>0, rr8_8:r.opt_c5_pts>0, rr5_10:r.opt_c5_pts>0 };
}

function filterBy(f) {
    const [wStart, wEnd] = (f.start && f.start.includes('-')) ? f.start.split('-') : [f.start || '00:00', '23:59'];
    return ALL_RECORDS.filter(r => {
        if (f.group !== 'ALL' && r.group !== f.group) return false;
        if (f.dir !== 'ALL' && r.direction !== f.dir) return false;
        if (r.c2_time < wStart || r.c2_time > wEnd) return false;
        if (r.min_hits < f.hits) return false;
        if (r.min_prob_pct < f.prob) return false;
        if (f.f500 && !r.has_500) return false;
        if (f.top10 && !r.in_top10) return false;
        if (f.twoBar && !r.two_bar_bo) return false;
        if (f.skipExp && r.is_expiry_day) return false;
        if (f.optVwap && !r.opt_vwap_aligned) return false;
        if (f.spotTwap && !r.spot_twap_aligned) return false;
        return true;
    });
}

function calcStats(list, mode) {
    const mapped = list.map(r => ({ r, m: getMetricRow(r, mode) })).filter(x => x.m.p5 !== null && x.m.p5 !== undefined);
    const n = mapped.length;
    if (!n) return { n:0, perDay:'0.0', hold:0, win15:0, rr5_5:0, rr8_8:0, rr5_10:0, avg5:'0.0', avg15:'0.0', avg30:'0.0', avgMfe:'0.0', avgMae:'0.0' };
    const pct = c => Math.round((c / n) * 100);
    const avg = fn => {
        const vals = mapped.map(fn).filter(v => v !== null && v !== undefined);
        return vals.length ? (vals.reduce((s, v) => s + Number(v), 0) / vals.length).toFixed(1) : '0.0';
    };
    return { n, perDay:(n/DAYS_COUNT).toFixed(2), hold:pct(mapped.filter(x=>x.m.hold).length), win15:pct(mapped.filter(x=>x.m.p5>0).length), rr5_5:pct(mapped.filter(x=>x.m.rr5_5).length), rr8_8:pct(mapped.filter(x=>x.m.rr8_8).length), rr5_10:pct(mapped.filter(x=>x.m.rr5_10).length), avg5:avg(x=>x.m.p3), avg15:avg(x=>x.m.p5), avg30:avg(x=>x.m.p8), avgMfe:avg(x=>x.m.mfe), avgMae:avg(x=>x.m.mae) };
}

function getCurrentFilter() {
    return {
        mode: document.getElementById('fPriceMode').value,
        group: document.getElementById('fGroup').value,
        dir: document.getElementById('fDir').value,
        start: document.getElementById('fStartTime').value,
        hits: Number(document.getElementById('fMinHits').value),
        prob: Number(document.getElementById('fMinProb').value),
        f500: document.getElementById('f500').checked,
        top10: document.getElementById('fTop10').checked,
        twoBar: document.getElementById('fTwoBarBo').checked,
        skipExp: document.getElementById('fSkipExp').checked,
        optVwap: document.getElementById('fOptVwap').checked,
        spotTwap: document.getElementById('fSpotTwap').checked,
    };
}

function setFilter(f) {
    document.getElementById('fPriceMode').value = f.mode || 'ATM_SELL';
    document.getElementById('fGroup').value = f.group;
    document.getElementById('fDir').value = f.dir;
    document.getElementById('fStartTime').value = f.start;
    document.getElementById('fMinHits').value = String(f.hits);
    document.getElementById('fMinProb').value = String(f.prob);
    document.getElementById('f500').checked = !!f.f500;
    document.getElementById('fTop10').checked = !!f.top10;
    document.getElementById('fTwoBarBo').checked = !!f.twoBar;
    document.getElementById('fSkipExp').checked = !!f.skipExp;
    document.getElementById('fOptVwap').checked = !!f.optVwap;
    document.getElementById('fSpotTwap').checked = !!f.spotTwap;
    renderAll();
}

function applyPreset(name) {
    if (name === 'atm_sell_grpA') setFilter({ mode:'ATM_SELL', group:'GROUP_A', dir:'ALL', start:'09:40-15:30', hits:6, prob:0, f500:true, top10:false, twoBar:true, skipExp:true, spotTwap:false, optVwap:false });
    else if (name === 'atm_sell_twap') setFilter({ mode:'ATM_SELL', group:'ALL', dir:'ALL', start:'09:40-15:30', hits:6, prob:0, f500:true, top10:false, twoBar:true, skipExp:true, spotTwap:true, optVwap:false });
    else if (name === 'atm_buy_twap') setFilter({ mode:'ATM_BUY', group:'ALL', dir:'ALL', start:'09:40-15:30', hits:6, prob:0, f500:true, top10:false, twoBar:true, skipExp:true, spotTwap:true, optVwap:false });
    else setFilter({ mode:'ATM_SELL', group:'ALL', dir:'ALL', start:'00:00-23:59', hits:0, prob:0, f500:false, top10:false, twoBar:false, skipExp:false, spotTwap:false, optVwap:false });
}

function renderCombos() {
    const evaluated = COMBO_DEFS.map(c => ({ label: c.label, f: c.f, s: calcStats(filterBy(c.f), c.f.mode) })).filter(x => x.s.n > 0).sort((a, b) => (b.s.rr5_10 + b.s.hold) - (a.s.rr5_10 + a.s.hold));
    document.getElementById('comboBody').innerHTML = evaluated.map(x => `
        <tr class="hover:bg-slate-800/50 cursor-pointer transition" onclick='setFilter(${JSON.stringify(x.f)})'>
            <td class="py-2 pr-3 text-slate-200 font-medium">${x.label}</td>
            <td class="py-2 px-2 text-right font-mono text-slate-300">${x.s.n} <span class="text-slate-500">(${x.s.perDay}/d)</span></td>
            <td class="py-2 px-2 text-right">${pctBadge(x.s.hold)}</td>
            <td class="py-2 px-2 text-right">${pctBadge(x.s.win15)}</td>
            <td class="py-2 px-2 text-right">${pctBadge(x.s.rr5_10)}</td>
            <td class="py-2 px-2 text-right font-mono ${Number(x.s.avg15) >= 0 ? 'text-emerald-400' : 'text-rose-400'}">${Number(x.s.avg15) >= 0 ? '+' : ''}${x.s.avg15}</td>
            <td class="py-2 px-2 text-right font-mono text-slate-300"><span class="text-emerald-400">+${x.s.avgMfe}</span> / <span class="text-rose-400">${x.s.avgMae}</span></td>
        </tr>
    `).join('');
}

function renderAll() {
    const f = getCurrentFilter();
    const list = filterBy(f);
    const s = calcStats(list, f.mode);

    document.getElementById('kpiGrid').innerHTML = `
        <div class="glass-card p-3"><div class="text-[11px] text-slate-400">Valid Signals (N)</div><div class="text-xl font-bold text-white mt-0.5">${s.n}</div><div class="text-[11px] text-slate-400 mt-0.5">${s.perDay} trades / day</div></div>
        <div class="glass-card p-3"><div class="text-[11px] text-slate-400">Opt Hold C1 Saturation</div><div class="text-xl font-bold mt-0.5">${pctBadge(s.hold)}</div><div class="text-[11px] text-slate-400 mt-0.5">C3–C5 held C1 LTP</div></div>
        <div class="glass-card p-3"><div class="text-[11px] text-slate-400">Scalp +5 / -10 Win %</div><div class="text-xl font-bold mt-0.5">${pctBadge(s.rr5_10)}</div><div class="text-[11px] text-slate-400 mt-0.5">+5/-5: ${s.rr5_5}% · +8/-8: ${s.rr8_8}%</div></div>
        <div class="glass-card p-3"><div class="text-[11px] text-slate-400">Option +15m Win %</div><div class="text-xl font-bold mt-0.5">${pctBadge(s.win15)}</div><div class="text-[11px] text-slate-400 mt-0.5">Fixed C5 close</div></div>
        <div class="glass-card p-3"><div class="text-[11px] text-slate-400">Avg Opt Pts (+5/+15/+30m)</div><div class="text-sm font-bold font-mono text-white mt-1">${Number(s.avg5)>=0?'+':''}${s.avg5} / ${Number(s.avg15)>=0?'+':''}${s.avg15} / ${Number(s.avg30)>=0?'+':''}${s.avg30}</div></div>
        <div class="glass-card p-3"><div class="text-[11px] text-slate-400">Avg Option MFE / MAE</div><div class="text-sm font-bold font-mono mt-1"><span class="text-emerald-400">+${s.avgMfe}</span> / <span class="text-rose-400">${s.avgMae}</span></div></div>
    `;

    document.getElementById('sessionBody').innerHTML = SESSIONS_30.map(sess => {
        const st = calcStats(list.filter(x => bucket30(x.c2_time) === sess), f.mode);
        if (!st.n) return `<tr><td class="py-1.5 pr-2 text-slate-500">${sess}</td><td colspan="4" class="py-1.5 text-right text-slate-600">0</td></tr>`;
        return `<tr><td class="py-1.5 pr-2 text-slate-200 font-mono">${sess}</td><td class="py-1.5 px-1 text-right text-slate-300">${st.n}</td><td class="py-1.5 px-1 text-right">${pctBadge(st.hold)}</td><td class="py-1.5 px-1 text-right">${pctBadge(st.win15)}</td><td class="py-1.5 pl-1 text-right font-mono ${Number(st.avg15)>=0?'text-emerald-400':'text-rose-400'}">${Number(st.avg15)>=0?'+':''}${st.avg15}</td></tr>`;
    }).join('');

    document.getElementById('logCount').textContent = list.length;
    const fmtPts = v => v === null || v === undefined ? '<span class="text-slate-600">—</span>' : `<span class="font-mono ${v >= 0 ? 'text-emerald-400' : 'text-rose-400'}">${v >= 0 ? '+' : ''}${Number(v).toFixed(1)}</span>`;

    document.getElementById('logBody').innerHTML = list.slice(-300).reverse().map(r => {
        const m = getMetricRow(r, f.mode);
        return `<tr class="hover:bg-slate-800/40"><td class="py-1.5 pr-3 font-mono text-slate-300">${r.trade_date}</td><td class="py-1.5 px-2 font-mono text-white">${r.c1_time}→${r.c2_time}</td><td class="py-1.5 px-2 text-slate-300">${r.group}</td><td class="py-1.5 px-2"><span class="px-1.5 py-0.5 rounded text-[10px] font-bold ${m.act === 'BUY' ? 'bg-sky-500/20 text-sky-300' : 'bg-amber-500/20 text-amber-300'}">${m.act}</span> <span class="font-mono text-white ml-1">${m.contract || '—'}</span></td><td class="py-1.5 px-2 text-right font-mono">${r.c1_hits}/${r.c2_hits}</td><td class="py-1.5 px-2 text-right font-mono text-slate-300">${m.c1 !== null && m.c1 !== undefined ? Number(m.c1).toFixed(1) : '—'}</td><td class="py-1.5 px-2 text-right font-mono text-white">${m.c2 !== null && m.c2 !== undefined ? Number(m.c2).toFixed(1) : '—'}</td><td class="py-1.5 px-2 text-right">${fmtPts(m.p3)}</td><td class="py-1.5 px-2 text-right">${fmtPts(m.p4)}</td><td class="py-1.5 px-2 text-right">${fmtPts(m.p5)}</td><td class="py-1.5 px-2 text-right">${fmtPts(m.p8)}</td><td class="py-1.5 px-2 text-right font-mono">${m.mfe !== null && m.mfe !== undefined ? `<span class="text-emerald-400">+${Number(m.mfe).toFixed(1)}</span> / <span class="text-rose-400">${Number(m.mae).toFixed(1)}</span>` : '—'}</td><td class="py-1.5 px-2 text-center font-mono">${m.hold === null || m.hold === undefined ? '—' : `<span class="${m.hold ? 'text-emerald-400 font-bold' : 'text-rose-400'}">${m.hold ? 'Y' : 'N'}</span>`}</td><td class="py-1.5 pl-2 text-right">${fmtPts(r.c5_pts)}</td></tr>`;
    }).join('');
}

render1c();
renderCombos();
renderAll();
</script>
@endsection
