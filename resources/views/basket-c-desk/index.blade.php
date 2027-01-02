@extends('layouts.app')

@section('title', 'Basket C Stateful Desk | Hedged Non-Expiry + OI X-Factor')

@push('styles')
<style>
    body { background: #050911 !important; color: #e2e8f0; }
    .custom-scroll::-webkit-scrollbar { width: 5px; height: 5px; }
    .custom-scroll::-webkit-scrollbar-track { background: #0b1120; }
    .custom-scroll::-webkit-scrollbar-thumb { background: #334155; border-radius: 4px; }
</style>
@endpush

@section('content')
<div class="w-full px-3 py-2 space-y-3 text-slate-100">

    {{-- Top Enterprise Header --}}
    <div class="flex flex-wrap items-center justify-between gap-2 bg-[#0d1424] border border-slate-800 rounded-xl px-3 py-2 shadow-lg">
        <div class="flex items-center gap-2.5 flex-wrap">
            <span class="px-2 py-0.5 rounded bg-gradient-to-r from-emerald-400 to-sky-400 text-[10px] font-black tracking-wider text-slate-950 uppercase">LIVE DESK</span>
            <h1 class="text-sm sm:text-base font-black tracking-tight text-white">Basket C Stateful Desk</h1>
            <span class="text-[10px] px-2 py-0.5 rounded-full bg-slate-900 border border-slate-700 text-slate-300 font-semibold">18 Short + 18 Hedge • &lt;₹8.4L Margin • Non-Expiry Only</span>
            <a href="{{ url('/dual-index-thesis') }}" class="px-2 py-0.5 rounded bg-cyan-500/15 border border-cyan-500/40 text-cyan-300 hover:bg-cyan-500/25 text-[10.5px] font-bold">Thesis V2 ↗</a>
            <a href="{{ url('/dual-index-confluence') }}" class="px-2 py-0.5 rounded bg-amber-500/15 border border-amber-500/40 text-amber-300 hover:bg-amber-500/25 text-[10.5px] font-bold">Confluence ↗</a>
        </div>

        <div class="flex flex-wrap items-center gap-2 text-[11px]">
            <label class="flex items-center gap-1 text-slate-400" title="Pick any trading date (2024–2027)">
                <span>Date</span>
                <input id="bc-cal" type="date" value="{{ $selectedDate }}" min="{{ $minDate ?? '2024-11-08' }}" max="{{ $maxDate ?? $selectedDate }}" class="bg-slate-950 border border-slate-700 rounded px-1.5 py-0.5 text-slate-100 font-mono text-[11px]">
            </label>
            <select id="bc-date" title="Quick jump to any of the {{ count($availableDates) }} loaded trading days (expiry days disabled)" class="bg-slate-950 border border-slate-700 rounded px-1.5 py-1 text-slate-100 font-mono text-[11px] max-w-[165px]">
                @foreach($availableDates as $opt)
                    @php($d = is_array($opt) ? $opt['date'] : $opt)
                    @php($isExp = is_array($opt) ? (bool) $opt['is_expiry'] : false)
                    <option value="{{ $d }}" {{ $d === $selectedDate ? 'selected' : '' }} {{ $isExp ? 'disabled' : '' }} class="{{ $isExp ? 'text-rose-400/60 bg-slate-950' : '' }}">
                        {{ $d }}{{ $isExp ? ' (EXPIRY)' : '' }}
                    </option>
                @endforeach
            </select>
            <label class="flex items-center gap-1 text-slate-400">
                <span>As-Of</span>
                <input id="bc-asof" type="time" class="bg-slate-950 border border-slate-700 rounded px-1.5 py-0.5 text-slate-100 font-mono text-[11px]">
            </label>
            <label class="flex items-center gap-1 text-slate-400">
                <span>Hedge</span>
                <select id="bc-hedge" class="bg-slate-950 border border-slate-700 rounded px-1.5 py-1 text-slate-100 font-mono text-[11px]">
                    <option value="400">±400</option>
                    <option value="450" selected>±450 ★</option>
                    <option value="500">±500</option>
                </select>
            </label>
            <label class="flex items-center gap-1 text-slate-400">
                <span>1:1</span>
                <select id="bc-target" class="bg-slate-950 border border-slate-700 rounded px-1.5 py-1 text-slate-100 font-mono text-[11px]">
                    <option value="7000">±₹7k</option>
                    <option value="10000" selected>±₹10k ★</option>
                    <option value="15000">±₹15k</option>
                </select>
            </label>
            <label class="flex items-center gap-1.5 text-emerald-300 font-bold cursor-pointer bg-emerald-950/40 border border-emerald-500/40 rounded px-2 py-1" title="Move stop to +₹500 once profit touches +₹5,000 (backtest: WR 66.7% → 78.1%, PF 1.76 → 2.28)">
                <input id="bc-belock" type="checkbox" checked class="accent-emerald-400 cursor-pointer">
                <span>BE @ ₹5k ★</span>
            </label>
            <button id="bc-ws-btn" type="button" class="px-2 py-1 rounded bg-sky-950/60 border border-sky-500/40 text-sky-300 hover:bg-sky-900/60 font-bold cursor-pointer" title="Authorize Upstox WebSocket (analytics_token → fallback analytics_token_2)">WS Check</button>
            <button id="bc-fullscreen-btn" type="button" class="px-2 py-1 rounded bg-slate-800 border border-slate-600 text-slate-200 hover:bg-slate-700 font-bold cursor-pointer">⛶ Full</button>
            <button id="bc-live-btn" type="button" class="px-2 py-1 rounded bg-slate-800 border border-slate-600 text-slate-200 hover:bg-slate-700 font-bold cursor-pointer">Live</button>
            <button id="bc-scan-btn" type="button" class="px-2.5 py-1 rounded bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-black cursor-pointer">⚡ Scan &amp; Save</button>
        </div>
    </div>

    {{-- Expiry Warning Banner --}}
    <div id="bc-expiry-banner" class="hidden rounded-xl border-2 border-rose-500 bg-rose-950/70 px-4 py-2.5 text-center font-black text-rose-100 tracking-wide">
        ⛔ SKIP TODAY — EXPIRY DAY: Margin jumps to ₹13–14L even with hedges. Stay flat and protect capital.
    </div>

    {{-- Traffic-Light Quality Guard Verdict (3 Proven Pre-Entry Filters) --}}
    <div id="bc-quality-banner" class="hidden rounded-xl border-2 px-4 py-2 flex flex-wrap items-center justify-between gap-2 text-xs font-bold"></div>

    {{-- 5-Step Stateful Decision Pipeline --}}
    <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2" id="bc-steps"></section>

    {{-- Hero 3-Column Core Desk --}}
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-3 items-stretch">

        {{-- 1. Live Basket C MTM Card --}}
        <section class="xl:col-span-4 bg-[#0d1424] border-2 border-slate-700 rounded-2xl p-4 flex flex-col justify-between shadow-2xl" id="bc-mtm-card">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <div class="text-[10px] uppercase tracking-widest font-black text-slate-400">Basket C Status (09:50 → 14:30)</div>
                    <div id="bc-status-badge" class="mt-1 inline-block px-2.5 py-0.5 rounded-full text-xs font-black uppercase bg-slate-800 text-slate-300">WAITING</div>
                </div>
                <div class="text-right font-mono">
                    <div class="text-[9.5px] text-slate-400 uppercase font-sans font-bold">As Of</div>
                    <div id="bc-asof-lbl" class="text-sm font-black text-cyan-300">--:--</div>
                </div>
            </div>

            <div class="text-center my-3 py-3 rounded-xl bg-slate-950/90 border border-slate-800">
                <div class="text-[10px] uppercase tracking-wider text-slate-400 font-bold">Raw Intraday MTM</div>
                <div id="bc-pnl" class="text-4xl font-black font-mono text-slate-200 mt-1">₹0</div>
                <div id="bc-net-pnl" class="text-xs font-mono text-slate-400 mt-1">Net after ₹1,440 cost: ₹0</div>
                <div id="bc-exit-note" class="text-[11px] font-bold text-amber-300 mt-1.5 min-h-[16px]"></div>
            </div>

            {{-- 1:1 Progress Gauge (-Target .. 0 .. +Target) --}}
            <div>
                <div class="flex justify-between text-[10px] font-mono mb-1">
                    <span class="text-rose-400 font-bold" id="bc-sl-lbl">-₹10,000 SL</span>
                    <span class="text-slate-400">0</span>
                    <span class="text-emerald-400 font-bold" id="bc-tp-lbl">+₹10,000 TP</span>
                </div>
                <div class="relative h-3 rounded-full bg-slate-900 border border-slate-800 overflow-hidden">
                    <div class="absolute left-1/2 top-0 bottom-0 w-px bg-slate-500 z-10"></div>
                    <div id="bc-prog-bar" class="absolute top-0 bottom-0 transition-all duration-300 bg-slate-500" style="left:50%;width:0%;"></div>
                </div>
                <div class="mt-2 grid grid-cols-3 gap-1.5 text-center text-[10px] font-mono">
                    <div class="rounded bg-slate-950 border border-slate-800 py-1">
                        <span class="block text-[8.5px] text-slate-400 font-sans uppercase">Entry Credit</span>
                        <span id="bc-credit" class="font-bold text-sky-300">₹0</span>
                    </div>
                    <div class="rounded bg-slate-950 border border-slate-800 py-1">
                        <span class="block text-[8.5px] text-slate-400 font-sans uppercase">Peak MTM</span>
                        <span id="bc-peak" class="font-bold text-emerald-300">₹0</span>
                    </div>
                    <div class="rounded bg-slate-950 border border-slate-800 py-1">
                        <span class="block text-[8.5px] text-slate-400 font-sans uppercase">Worst Dip</span>
                        <span id="bc-trough" class="font-bold text-rose-300">₹0</span>
                    </div>
                </div>
            </div>

            <div class="mt-2.5 text-[10px] text-slate-400 bg-slate-950/70 border border-slate-800 rounded-lg px-2.5 py-1.5 leading-snug">
                <strong class="text-slate-200">Discipline note:</strong> Backtested across <strong>192 non-expiry days</strong> (<strong class="text-emerald-300">66.7% WR, PF 1.76</strong>). Temporary dips of -₹4k to -₹7k happen — stay calm inside your hard <strong>-₹10,000</strong> stop, and <em>never</em> remove it (~33% of days do hit SL).
            </div>
        </section>

        {{-- 2. Visual 1–2h Safe Corridor (±100 pts around center) --}}
        <section class="xl:col-span-4 bg-[#0d1424] border border-slate-800 rounded-2xl p-4 flex flex-col justify-between shadow-lg">
            <div>
                <div class="flex items-center justify-between">
                    <div class="text-[10px] uppercase tracking-widest font-black text-cyan-300">Safe Corridor (Center ±100 pts)</div>
                    <span id="bc-corridor-badge" class="px-2 py-0.5 rounded text-[9.5px] font-black bg-emerald-500/20 text-emerald-300 border border-emerald-500/40">INSIDE</span>
                </div>
                <div class="mt-2 grid grid-cols-3 gap-2 text-center font-mono text-[11px]">
                    <div class="rounded-lg bg-slate-950 border border-slate-800 p-2">
                        <div class="text-[9px] text-slate-400 font-sans uppercase">09:50 ATM</div>
                        <div id="bc-atm" class="font-black text-slate-200">--</div>
                    </div>
                    <div class="rounded-lg bg-slate-950 border border-amber-500/40 p-2">
                        <div class="text-[9px] text-amber-300 font-sans uppercase">Shifted Center</div>
                        <div id="bc-center" class="font-black text-amber-300">--</div>
                    </div>
                    <div class="rounded-lg bg-slate-950 border border-slate-800 p-2">
                        <div class="text-[9px] text-slate-400 font-sans uppercase">Live Spot</div>
                        <div id="bc-spot" class="font-black text-white">--</div>
                    </div>
                </div>
            </div>

            {{-- SVG Corridor Ruler (-200 .. 0 .. +200) --}}
            <div class="my-3 bg-slate-950 border border-slate-800 rounded-xl p-3">
                <svg id="bc-corridor-svg" viewBox="0 0 360 76" class="w-full h-auto">
                    <rect x="20" y="26" width="320" height="16" rx="8" fill="#1e293b"/>
                    <rect x="100" y="26" width="160" height="16" rx="4" fill="#10b981" fill-opacity="0.28" stroke="#10b981" stroke-opacity="0.7"/>
                    <line x1="180" y1="18" x2="180" y2="50" stroke="#fbbf24" stroke-width="2" stroke-dasharray="3,2"/>
                    <text x="20" y="64" fill="#94a3b8" font-size="9" font-family="ui-monospace">-200</text>
                    <text x="100" y="64" fill="#34d399" font-size="9" text-anchor="middle" font-family="ui-monospace">-100</text>
                    <text x="180" y="13" fill="#fbbf24" font-size="9" font-weight="bold" text-anchor="middle" font-family="ui-monospace">CENTER</text>
                    <text x="260" y="64" fill="#34d399" font-size="9" text-anchor="middle" font-family="ui-monospace">+100</text>
                    <text x="340" y="64" fill="#94a3b8" font-size="9" text-anchor="end" font-family="ui-monospace">+200</text>
                    <circle id="bc-spot-pin" cx="180" cy="34" r="7" fill="#38bdf8" stroke="#0f172a" stroke-width="2"/>
                </svg>
                <div class="text-center text-[10.5px] font-mono text-slate-300 mt-1">
                    Distance from center: <strong id="bc-dist-lbl">0 pts</strong> • Range: <span id="bc-corridor-range">--</span>
                </div>
            </div>

            <div class="rounded-lg bg-slate-950/90 border border-slate-800 px-3 py-2 text-[11px] flex items-center justify-between">
                <div>
                    <div class="text-[9px] uppercase text-slate-400 font-bold">09:50 OI Bias Shift</div>
                    <div id="bc-bias-lbl" class="font-black text-amber-300">--</div>
                </div>
                <div class="text-right font-mono">
                    <div class="text-[9px] uppercase text-slate-400 font-sans font-bold">OI Diff %</div>
                    <div id="bc-oi0950" class="font-black text-cyan-300">0%</div>
                </div>
            </div>
        </section>

        {{-- 3. Stateful Trending OI X-Factor Panel (X1 / X2 / X3) --}}
        <section class="xl:col-span-4 bg-[#0d1424] border border-slate-800 rounded-2xl p-4 flex flex-col justify-between gap-2.5 shadow-lg">
            <div class="flex items-center justify-between">
                <div class="text-[10px] uppercase tracking-widest font-black text-emerald-300">150pt-Stepped OI X-Factors</div>
                <span id="xf-anchor-lbl" class="text-[10px] font-mono text-slate-400">Anchor: --</span>
            </div>

            {{-- X1 A+ Sniper Hold Timer --}}
            <div class="rounded-xl bg-slate-950 border border-emerald-500/35 p-2.5">
                <div class="flex items-center justify-between text-[10.5px] font-black">
                    <span class="text-emerald-300">★ X1 A+ Sniper (≥40% held 60m)</span>
                    <span id="xf-x1-lbl" class="font-mono text-slate-200">0 / 60m</span>
                </div>
                <div class="mt-1.5 h-2.5 rounded-full bg-slate-900 overflow-hidden">
                    <div id="xf-x1-bar" class="h-full bg-emerald-400 transition-all duration-300" style="width:0%"></div>
                </div>
                <div id="xf-sniper-box" class="mt-1.5 text-[10.5px] text-slate-400">
                    Watching for 12 consecutive 5m bars with |OI diff| ≥ 40%.
                </div>
            </div>

            {{-- X2 Exhaustion Guard --}}
            <div class="rounded-xl bg-slate-950 border border-slate-800 p-2.5 flex items-center justify-between">
                <div>
                    <div class="text-[10.5px] font-black text-amber-300">⚡ X2 Exhaustion Guard</div>
                    <div id="xf-x2-detail" class="text-[10px] font-mono text-slate-400">Δ15m: 0% • Δ30m: 0%</div>
                </div>
                <span id="xf-x2-badge" class="px-2 py-0.5 rounded text-[10px] font-black bg-emerald-500/20 text-emerald-300 border border-emerald-500/40">SAFE</span>
            </div>

            {{-- X3 Cooldown Reversal Timer --}}
            <div class="rounded-xl bg-slate-950 border border-purple-500/35 p-2.5">
                <div class="flex items-center justify-between text-[10.5px] font-black">
                    <span class="text-purple-300">↺ X3 Reversal Cooldown (≥100% drop, 30m)</span>
                    <span id="xf-x3-lbl" class="font-mono text-slate-200">0 / 30m</span>
                </div>
                <div class="mt-1.5 h-2 rounded-full bg-slate-900 overflow-hidden">
                    <div id="xf-x3-bar" class="h-full bg-purple-400 transition-all duration-300" style="width:0%"></div>
                </div>
                <div id="xf-x3-detail" class="mt-1 text-[10px] text-slate-400">Only flips if zero-crossover holds 6 consecutive 5m bars.</div>
            </div>
        </section>
    </div>

    {{-- Dual Interactive Hover Charts: MTM ₹ Curve + Trending OI % Curve --}}
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-3">
        <section class="relative bg-[#0d1424] border border-slate-800 rounded-xl p-3 shadow-lg">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[11px] font-black uppercase tracking-wider text-emerald-300">📈 Intraday Basket C MTM Curve (₹) <span class="text-slate-500 font-normal normal-case">— hover any point</span></span>
                <span id="bc-mtm-peak-lbl" class="text-[10px] font-mono text-amber-300">Peak: --</span>
            </div>
            <div class="relative">
                <svg id="bc-mtm-svg" viewBox="0 0 600 210" class="w-full h-auto bg-slate-950 rounded-lg border border-slate-800 cursor-crosshair"></svg>
                <div id="bc-mtm-tip" class="hidden pointer-events-none absolute z-20 rounded-lg bg-slate-900/95 border border-cyan-400/60 px-2.5 py-1.5 text-[10.5px] font-mono text-slate-100 shadow-2xl whitespace-nowrap"></div>
            </div>
        </section>

        <section class="relative bg-[#0d1424] border border-slate-800 rounded-xl p-3 shadow-lg">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[11px] font-black uppercase tracking-wider text-cyan-300">📊 150pt-Stepped Trending OI Diff (%) <span class="text-slate-500 font-normal normal-case">— hover any point</span></span>
                <span id="bc-oi-latest" class="text-[10px] font-mono text-cyan-300">Latest: --%</span>
            </div>
            <div class="relative">
                <svg id="bc-oi-svg" viewBox="0 0 600 210" class="w-full h-auto bg-slate-950 rounded-lg border border-slate-800 cursor-crosshair"></svg>
                <div id="bc-oi-tip" class="hidden pointer-events-none absolute z-20 rounded-lg bg-slate-900/95 border border-cyan-400/60 px-2.5 py-1.5 text-[10.5px] font-mono text-slate-100 shadow-2xl whitespace-nowrap"></div>
            </div>
        </section>
    </div>

    {{-- Full-Width Combined Basket C Premium vs. Volume-Weighted VWAP Chart --}}
    <section class="relative bg-[#0d1424] border border-slate-800 rounded-xl p-3 shadow-lg">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
            <div class="flex items-center gap-2 flex-wrap">
                <span class="text-[11px] font-black uppercase tracking-wider text-amber-300">🔥 Combined Basket C Premium vs. VWAP <span class="text-slate-500 font-normal normal-case">— below VWAP = sellers winning</span></span>
                <span id="bc-vwap-badge" class="px-2 py-0.5 rounded text-[9.5px] font-black bg-slate-800 text-slate-300">--</span>
            </div>
            <div class="flex items-center gap-2 text-[10px] font-mono">
                <span id="bc-vwap-stats" class="text-slate-300">Prem: -- | VWAP: --</span>
                <a id="bc-comb-link" href="#" target="_blank" class="hidden px-2 py-0.5 rounded bg-indigo-500/20 border border-indigo-400/50 text-indigo-200 hover:bg-indigo-500/35 font-sans font-bold">Open in Combined Premium ↗</a>
            </div>
        </div>
        <div class="relative">
            <svg id="bc-vwap-svg" viewBox="0 0 1100 200" class="w-full h-auto bg-slate-950 rounded-lg border border-slate-800 cursor-crosshair"></svg>
            <div id="bc-vwap-tip" class="hidden pointer-events-none absolute z-20 rounded-lg bg-slate-900/95 border border-amber-400/60 px-2.5 py-1.5 text-[10.5px] font-mono text-slate-100 shadow-2xl whitespace-nowrap"></div>
        </div>
    </section>

    {{-- Split Bottom Section: Left = Exact Basket C Ladder | Right = 1m/5m/10m MTM History --}}
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-3 items-start">
        <section class="xl:col-span-6 bg-[#0d1424] border border-slate-800 rounded-xl overflow-hidden shadow-lg">
            <div class="px-3 py-2 bg-slate-950 border-b border-slate-800 flex flex-wrap items-center justify-between gap-2">
                <span class="text-[11px] font-black uppercase tracking-wider text-amber-300">📋 Basket C Ladder (18 Short + 18 Hedge)</span>
                <span id="bc-expiry-lbl" class="text-[10px] font-mono text-slate-400">Expiry: --</span>
            </div>
            <div class="overflow-x-auto max-h-[340px] custom-scroll">
                <table class="w-full text-[10.5px] font-mono border-collapse">
                    <thead class="sticky top-0 z-10">
                        <tr class="bg-slate-950 text-slate-400 border-b border-slate-800">
                            <th class="px-2 py-1.5 text-left">CE</th>
                            <th class="px-2 py-1.5 text-right">Lots</th>
                            <th class="px-2 py-1.5 text-right">Ent→LTP</th>
                            <th class="px-2 py-1.5 text-center">STRIKE</th>
                            <th class="px-2 py-1.5 text-center">ROLE</th>
                            <th class="px-2 py-1.5 text-left">Ent→LTP</th>
                            <th class="px-2 py-1.5 text-left">Lots</th>
                            <th class="px-2 py-1.5 text-right">PE</th>
                        </tr>
                    </thead>
                    <tbody id="bc-legs-body" class="divide-y divide-slate-800/70"></tbody>
                </table>
            </div>
        </section>

        <section class="xl:col-span-6 bg-[#0d1424] border border-slate-800 rounded-xl overflow-hidden shadow-lg">
            <div class="px-3 py-1.5 bg-slate-950 border-b border-slate-800 flex flex-wrap items-center justify-between gap-2">
                <span class="text-[11px] font-black uppercase tracking-wider text-cyan-300">🕒 Intraday MTM History</span>
                <div class="flex items-center gap-1 text-[10px] font-mono">
                    <button type="button" data-iv="1" class="bc-iv-btn px-2 py-0.5 rounded bg-slate-800 border border-slate-600 text-slate-200 cursor-pointer">1m</button>
                    <button type="button" data-iv="5" class="bc-iv-btn px-2 py-0.5 rounded bg-cyan-600 border border-cyan-400 text-slate-950 font-black cursor-pointer">5m</button>
                    <button type="button" data-iv="10" class="bc-iv-btn px-2 py-0.5 rounded bg-slate-800 border border-slate-600 text-slate-200 cursor-pointer">10m</button>
                </div>
            </div>
            <div class="overflow-x-auto max-h-[340px] custom-scroll">
                <table class="w-full text-[10.5px] font-mono border-collapse">
                    <thead class="sticky top-0 z-10">
                        <tr class="bg-slate-950 text-slate-400 border-b border-slate-800">
                            <th class="px-2 py-1.5 text-left">Time</th>
                            <th class="px-2 py-1.5 text-right">Spot</th>
                            <th class="px-2 py-1.5 text-right">OI %</th>
                            <th class="px-2 py-1.5 text-right">₹ PnL</th>
                            <th class="px-2 py-1.5 text-right">Δ Prev</th>
                            <th class="px-2 py-1.5 text-right">Peak</th>
                            <th class="px-2 py-1.5 text-right">Stop</th>
                            <th class="px-2 py-1.5 text-center">State</th>
                        </tr>
                    </thead>
                    <tbody id="bc-hist-body" class="divide-y divide-slate-800/70"></tbody>
                </table>
            </div>
        </section>
    </div>
</div>

<script>
(() => {
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const fmtRs = (v) => (v >= 0 ? '₹' : '-₹') + Math.abs(Math.round(Number(v || 0))).toLocaleString('en-IN');

    let lastCurve = [];
    let histInterval = 5;

    function attachHover(svg, tip, points, xOf, yOf, W, H, P, fmtHtml) {
        if (!svg || !tip || !points.length) return;
        let guide = svg.querySelector('.hv-guide');
        let dot = svg.querySelector('.hv-dot');
        if (!guide) {
            svg.insertAdjacentHTML('beforeend',
                `<line class="hv-guide" x1="0" y1="${P}" x2="0" y2="${H-P}" stroke="#38bdf8" stroke-width="1" stroke-dasharray="3,3" style="display:none"/>` +
                `<circle class="hv-dot" cx="0" cy="0" r="5" fill="#f8fafc" stroke="#0f172a" stroke-width="2" style="display:none"/>`);
            guide = svg.querySelector('.hv-guide');
            dot = svg.querySelector('.hv-dot');
        }
        svg.onmousemove = (e) => {
            const rect = svg.getBoundingClientRect();
            const mx = ((e.clientX - rect.left) / rect.width) * W;
            const usable = W - P * 1.6;
            const ratio = Math.max(0, Math.min(1, (mx - P) / usable));
            const idx = Math.round(ratio * (points.length - 1));
            const pt = points[idx];
            const px = xOf(idx), py = yOf(pt);
            guide.setAttribute('x1', px); guide.setAttribute('x2', px); guide.style.display = 'block';
            dot.setAttribute('cx', px); dot.setAttribute('cy', py); dot.style.display = 'block';
            tip.innerHTML = fmtHtml(pt);
            tip.classList.remove('hidden');
            const leftPct = (px / W) * 100;
            tip.style.left = leftPct > 65 ? 'auto' : `calc(${leftPct}% + 10px)`;
            tip.style.right = leftPct > 65 ? `calc(${100 - leftPct}% + 10px)` : 'auto';
            tip.style.top = '10px';
        };
        svg.onmouseleave = () => {
            guide.style.display = 'none';
            dot.style.display = 'none';
            tip.classList.add('hidden');
        };
    }

    function drawMtmChart(curve, targetRs) {
        const svg = document.getElementById('bc-mtm-svg');
        const tip = document.getElementById('bc-mtm-tip');
        if (!svg) return;
        const W = 600, H = 210, P = 34;
        if (!curve || curve.length < 2) {
            svg.innerHTML = `<text x="300" y="108" text-anchor="middle" fill="#64748b" font-size="12" font-family="ui-monospace">No intraday MTM points yet (waiting for 09:50 / non-expiry session)</text>`;
            return;
        }
        const vals = curve.map((c) => Number(c.pnl_rs));
        const maxV = Math.max(targetRs * 1.15, ...vals);
        const minV = Math.min(-targetRs * 1.15, ...vals);
        const yOfV = (v) => P + ((maxV - v) / Math.max(1, maxV - minV)) * (H - P * 2);
        const xOf = (i) => P + (i / Math.max(1, curve.length - 1)) * (W - P * 1.6);

        let peakIdx = 0;
        curve.forEach((c, i) => { if (Number(c.pnl_rs) > Number(curve[peakIdx].pnl_rs)) peakIdx = i; });
        const pk = curve[peakIdx];
        document.getElementById('bc-mtm-peak-lbl').textContent = `Peak: ${fmtRs(pk.pnl_rs)} @ ${pk.time}`;

        const y0 = yOfV(0), yTp = yOfV(targetRs), ySl = yOfV(-targetRs);
        const pts = curve.map((c, i) => `${xOf(i).toFixed(1)},${yOfV(c.pnl_rs).toFixed(1)}`).join(' ');
        const stopPts = curve.map((c, i) => `${xOf(i).toFixed(1)},${yOfV(c.stop_rs ?? -targetRs).toFixed(1)}`).join(' ');
        const last = curve[curve.length - 1];
        const col = last.pnl_rs >= 0 ? '#10b981' : '#f43f5e';

        svg.innerHTML = `
            <line x1="${P}" y1="${yTp.toFixed(1)}" x2="${W-12}" y2="${yTp.toFixed(1)}" stroke="#10b981" stroke-dasharray="4,4" stroke-opacity="0.7"/>
            <text x="${W-14}" y="${(yTp-4).toFixed(1)}" text-anchor="end" fill="#34d399" font-size="9" font-family="ui-monospace">+₹${(targetRs/1000).toFixed(0)}k TP</text>
            <line x1="${P}" y1="${y0.toFixed(1)}" x2="${W-12}" y2="${y0.toFixed(1)}" stroke="#475569" stroke-width="1"/>
            <line x1="${P}" y1="${ySl.toFixed(1)}" x2="${W-12}" y2="${ySl.toFixed(1)}" stroke="#f43f5e" stroke-dasharray="4,4" stroke-opacity="0.5"/>
            <text x="${W-14}" y="${(ySl+11).toFixed(1)}" text-anchor="end" fill="#fb7185" font-size="9" font-family="ui-monospace">-₹${(targetRs/1000).toFixed(0)}k SL</text>
            <polyline fill="none" stroke="#fbbf24" stroke-width="1.3" stroke-dasharray="3,3" stroke-opacity="0.75" points="${stopPts}"/>
            <polyline fill="none" stroke="${col}" stroke-width="2.5" points="${pts}"/>
            <circle cx="${xOf(peakIdx).toFixed(1)}" cy="${yOfV(pk.pnl_rs).toFixed(1)}" r="4.5" fill="#fbbf24" stroke="#0f172a" stroke-width="1.5"/>
            <text x="${xOf(peakIdx).toFixed(1)}" y="${Math.max(14, yOfV(pk.pnl_rs)-8).toFixed(1)}" text-anchor="middle" fill="#fbbf24" font-size="8.5" font-weight="bold" font-family="ui-monospace">Peak ${fmtRs(pk.pnl_rs)}</text>
            <text x="${P}" y="${H-8}" fill="#64748b" font-size="9" font-family="ui-monospace">${esc(curve[0].time)}</text>
            <text x="${W-14}" y="${H-8}" text-anchor="end" fill="#64748b" font-size="9" font-family="ui-monospace">${esc(last.time)}</text>
        `;
        attachHover(svg, tip, curve, xOf, (pt) => yOfV(pt.pnl_rs), W, H, P, (pt) => {
            const c = pt.pnl_rs >= 0 ? 'text-emerald-300' : 'text-rose-300';
            const dc = pt.delta_rs >= 0 ? 'text-emerald-400' : 'text-rose-400';
            return `<div class="font-black text-cyan-300">${esc(pt.time)} IST</div>
                <div>PnL: <b class="${c}">${fmtRs(pt.pnl_rs)}</b> (<span class="${dc}">${pt.delta_rs>=0?'+':''}${fmtRs(pt.delta_rs)}</span>)</div>
                <div>Peak: <b class="text-amber-300">${fmtRs(pt.peak_rs)}</b> | Stop: <b class="text-slate-200">${fmtRs(pt.stop_rs)}</b></div>
                <div>Spot: <b>${pt.spot ?? '--'}</b> | OI: <b>${pt.oi_pct !== null ? (pt.oi_pct>0?'+':'')+pt.oi_pct+'%' : '--'}</b></div>`;
        });
    }

    function drawOiChart(series) {
        const svg = document.getElementById('bc-oi-svg');
        const tip = document.getElementById('bc-oi-tip');
        if (!svg) return;
        const W = 600, H = 210, P = 34;
        if (!series || series.length < 2) {
            svg.innerHTML = `<text x="300" y="108" text-anchor="middle" fill="#64748b" font-size="12" font-family="ui-monospace">No Trending OI series for this date</text>`;
            return;
        }
        const yOfV = (v) => P + ((100 - Math.max(-100, Math.min(100, v))) / 200) * (H - P * 2);
        const xOf = (i) => P + (i / Math.max(1, series.length - 1)) * (W - P * 1.6);
        const pts = series.map((c, i) => `${xOf(i).toFixed(1)},${yOfV(c.pct).toFixed(1)}`).join(' ');
        const last = series[series.length - 1];
        const col = last.pct >= 0 ? '#34d399' : '#fb7185';
        svg.innerHTML = `
            <line x1="${P}" y1="${yOfV(40)}" x2="${W-12}" y2="${yOfV(40)}" stroke="#10b981" stroke-dasharray="3,4" stroke-opacity="0.6"/>
            <text x="${W-14}" y="${yOfV(40)-3}" text-anchor="end" fill="#34d399" font-size="8.5" font-family="ui-monospace">+40% (CE X1)</text>
            <line x1="${P}" y1="${yOfV(0)}" x2="${W-12}" y2="${yOfV(0)}" stroke="#475569" stroke-width="1"/>
            <line x1="${P}" y1="${yOfV(-40)}" x2="${W-12}" y2="${yOfV(-40)}" stroke="#f43f5e" stroke-dasharray="3,4" stroke-opacity="0.6"/>
            <text x="${W-14}" y="${yOfV(-40)+10}" text-anchor="end" fill="#fb7185" font-size="8.5" font-family="ui-monospace">-40% (PE X1)</text>
            <polyline fill="none" stroke="${col}" stroke-width="2.2" points="${pts}"/>
            <text x="${P}" y="${H-8}" fill="#64748b" font-size="9" font-family="ui-monospace">${esc(series[0].time)}</text>
            <text x="${W-14}" y="${H-8}" text-anchor="end" fill="#64748b" font-size="9" font-family="ui-monospace">${esc(last.time)}</text>
        `;
        attachHover(svg, tip, series, xOf, (pt) => yOfV(pt.pct), W, H, P, (pt) =>
            `<div class="font-black text-cyan-300">${esc(pt.time)} IST</div>
             <div>OI Diff: <b class="${pt.pct>=0?'text-emerald-300':'text-rose-300'}">${pt.pct>0?'+':''}${pt.pct}%</b></div>
             <div>Spot: <b>${pt.spot}</b> | Anchor: <b>${pt.anchor}</b></div>
             <div>Retrace: <b class="text-amber-300">${pt.retrace}%</b></div>`);
    }

    function drawVwapChart(series) {
        const svg = document.getElementById('bc-vwap-svg');
        const tip = document.getElementById('bc-vwap-tip');
        const badge = document.getElementById('bc-vwap-badge');
        const stats = document.getElementById('bc-vwap-stats');
        if (!svg) return;
        const W = 1100, H = 200, P = 42;
        if (!series || series.length < 2) {
            svg.innerHTML = `<text x="550" y="105" text-anchor="middle" fill="#64748b" font-size="12" font-family="ui-monospace">No Combined Premium VWAP points yet (waiting for 09:50 / non-expiry session)</text>`;
            if (badge) badge.textContent = '--';
            if (stats) stats.textContent = 'Prem: -- | VWAP: --';
            return;
        }
        const allVals = series.flatMap((c) => [Number(c.premium), Number(c.vwap)]);
        const maxV = Math.max(...allVals);
        const minV = Math.min(...allVals);
        const padV = Math.max(10, (maxV - minV) * 0.12);
        const hi = maxV + padV, lo = minV - padV;
        const yOfV = (v) => P + ((hi - v) / Math.max(1, hi - lo)) * (H - P * 1.8);
        const xOf = (i) => P + (i / Math.max(1, series.length - 1)) * (W - P * 1.5);

        const premPts = series.map((c, i) => `${xOf(i).toFixed(1)},${yOfV(c.premium).toFixed(1)}`).join(' ');
        const vwapPts = series.map((c, i) => `${xOf(i).toFixed(1)},${yOfV(c.vwap).toFixed(1)}`).join(' ');
        const last = series[series.length - 1];
        const isDanger = Boolean(last.above_vwap);
        const premCol = isDanger ? '#f43f5e' : '#10b981';

        if (badge) {
            badge.textContent = isDanger ? '⚠️ ABOVE VWAP (TROUBLE)' : '✅ BELOW VWAP (SAFE)';
            badge.className = `px-2 py-0.5 rounded text-[9.5px] font-black border ${isDanger ? 'bg-rose-500/20 text-rose-300 border-rose-500/50' : 'bg-emerald-500/20 text-emerald-300 border-emerald-500/50'}`;
        }
        if (stats) {
            stats.textContent = `Prem: ₹${Number(last.premium).toFixed(1)} | VWAP: ₹${Number(last.vwap).toFixed(1)} (${last.diff >= 0 ? '+' : ''}${Number(last.diff).toFixed(1)})`;
        }

        svg.innerHTML = `
            <text x="${P-6}" y="${yOfV(maxV)+4}" text-anchor="end" fill="#64748b" font-size="9" font-family="ui-monospace">${Math.round(maxV)}</text>
            <text x="${P-6}" y="${yOfV(minV)+4}" text-anchor="end" fill="#64748b" font-size="9" font-family="ui-monospace">${Math.round(minV)}</text>
            <polyline fill="none" stroke="#f97316" stroke-width="2" stroke-dasharray="5,4" points="${vwapPts}"/>
            <polyline fill="none" stroke="${premCol}" stroke-width="2.5" points="${premPts}"/>
            <text x="${P}" y="${H-8}" fill="#64748b" font-size="9" font-family="ui-monospace">${esc(series[0].time)}</text>
            <text x="${W-22}" y="${H-8}" text-anchor="end" fill="#64748b" font-size="9" font-family="ui-monospace">${esc(last.time)}</text>
            <text x="${W-22}" y="18" text-anchor="end" fill="#f97316" font-size="9" font-family="ui-monospace">— — VWAP (Vol)</text>
            <text x="${W-115}" y="18" text-anchor="end" fill="${premCol}" font-size="9" font-family="ui-monospace">── Combined Prem</text>
        `;
        attachHover(svg, tip, series, xOf, (pt) => yOfV(pt.premium), W, H, P, (pt) =>
            `<div class="font-black text-amber-300">${esc(pt.time)} IST</div>
             <div>Combined Prem: <b class="${pt.above_vwap?'text-rose-300':'text-emerald-300'}">₹${Number(pt.premium).toFixed(2)}</b></div>
             <div>VWAP (Vol): <b class="text-orange-300">₹${Number(pt.vwap).toFixed(2)}</b></div>
             <div>Spread: <b class="${pt.diff>0?'text-rose-400':'text-emerald-400'}">${pt.diff>0?'+':''}₹${Number(pt.diff).toFixed(2)} ${pt.above_vwap?'(ABOVE ⚠️)':'(BELOW ✓)'}</b></div>`);
    }

    function renderHistoryTable() {
        const body = document.getElementById('bc-hist-body');
        if (!body) return;
        const filtered = histInterval === 1
            ? lastCurve
            : lastCurve.filter((c, idx) => {
                const m = Number(String(c.time).split(':')[1] || 0);
                return idx === 0 || idx === lastCurve.length - 1 || (m % histInterval === 0);
            });
        // Deduplicate by time
        const seen = new Set();
        const rows = filtered.filter((c) => { if (seen.has(c.time)) return false; seen.add(c.time); return true; });

        body.innerHTML = rows.slice().reverse().map((r) => {
            const pCls = r.pnl_rs > 0 ? 'text-emerald-400' : (r.pnl_rs < 0 ? 'text-rose-400' : 'text-slate-300');
            const dCls = r.delta_rs > 0 ? 'text-emerald-300' : (r.delta_rs < 0 ? 'text-rose-300' : 'text-slate-500');
            const st = r.be_armed ? '<span class="px-1.5 py-0.5 rounded bg-amber-500/20 text-amber-300 text-[9px] font-black">BE LOCK</span>' : '<span class="text-slate-500 text-[9px]">HOLD</span>';
            return `<tr class="hover:bg-slate-900/60">
                <td class="px-2 py-1.5 text-cyan-200 font-bold">${esc(r.time)}</td>
                <td class="px-2 py-1.5 text-right text-slate-300">${r.spot ?? '--'}</td>
                <td class="px-2 py-1.5 text-right ${(r.oi_pct??0)>=0?'text-emerald-300':'text-rose-300'}">${r.oi_pct!==null&&r.oi_pct!==undefined?(r.oi_pct>0?'+':'')+r.oi_pct+'%':'--'}</td>
                <td class="px-2 py-1.5 text-right font-black ${pCls}">${r.pnl_rs>0?'+':''}${fmtRs(r.pnl_rs)}</td>
                <td class="px-2 py-1.5 text-right ${dCls}">${r.delta_rs>0?'+':''}${fmtRs(r.delta_rs)}</td>
                <td class="px-2 py-1.5 text-right text-amber-300">${fmtRs(r.peak_rs)}</td>
                <td class="px-2 py-1.5 text-right text-slate-400">${fmtRs(r.stop_rs)}</td>
                <td class="px-2 py-1.5 text-center">${st}</td>
            </tr>`;
        }).join('') || '<tr><td colspan="8" class="text-center py-6 text-slate-500">No history rows yet.</td></tr>';
    }

    function render(d) {
        document.getElementById('bc-expiry-banner').classList.toggle('hidden', !d.is_expiry_day);
        const qb = document.getElementById('bc-quality-banner');
        const q = d.quality || {};
        if (qb && !d.is_expiry_day && q.verdict) {
            qb.classList.remove('hidden');
            if (q.verdict === 'GO') {
                qb.className = 'rounded-xl border-2 border-emerald-500/70 bg-emerald-950/40 px-4 py-2 flex flex-wrap items-center justify-between gap-2 text-xs font-bold text-emerald-100';
                qb.innerHTML = `<span>🟢 GO — ALL 3 QUALITY GUARDS PASSED (${esc(q.dow)} • Range ${q.early_range ?? '--'} pts • Straddle ${q.straddle_pct ?? '--'}%)</span><span class="font-mono text-[10.5px] text-emerald-300">2025 + 2026 Verified • 78%+ WR Setup</span>`;
            } else {
                qb.className = 'rounded-xl border-2 border-amber-500/70 bg-amber-950/40 px-4 py-2 flex flex-wrap items-center justify-between gap-2 text-xs font-bold text-amber-100';
                qb.innerHTML = `<span>🟠 CAUTION / SKIP RECOMMENDED: ${esc((q.failures || []).join(' • '))}</span><span class="font-mono text-[10.5px] text-amber-300">Historical curve shown below for review</span>`;
            }
        } else if (qb) {
            qb.classList.add('hidden');
        }
        document.getElementById('bc-asof-lbl').textContent = d.as_of || '--:--';
        document.getElementById('bc-expiry-lbl').textContent = `Expiry: ${d.expiry_date || '--'}${d.is_expiry_day ? ' (EXPIRY DAY)' : ''}`;

        // 5-Step Pipeline
        document.getElementById('bc-steps').innerHTML = (d.steps || []).map((s) => {
            const cls = s.status === 'PASS' ? 'border-emerald-500/45 bg-emerald-950/25'
                : (s.status === 'FAIL' ? 'border-rose-500/50 bg-rose-950/30'
                : (s.status === 'ACTIVE' ? 'border-cyan-500/45 bg-cyan-950/20' : 'border-amber-500/35 bg-amber-950/15'));
            const ic = s.status === 'PASS' ? '✅' : (s.status === 'FAIL' ? '⛔' : (s.status === 'ACTIVE' ? '🛡️' : '⏳'));
            return `<div class="rounded-xl border ${cls} px-3 py-2">
                <div class="text-[10px] font-black text-white flex items-center gap-1.5"><span>${ic}</span><span>${s.step}. ${esc(s.title)}</span></div>
                <div class="mt-1 text-[10px] text-slate-300 leading-snug">${esc(s.detail)}</div>
            </div>`;
        }).join('');

        // MTM Card
        const m = d.mtm || {};
        const tRs = Number(d.target_rs || 10000);
        const pnlEl = document.getElementById('bc-pnl');
        pnlEl.textContent = (m.current_pnl_rs > 0 ? '+' : '') + fmtRs(m.current_pnl_rs);
        pnlEl.className = `text-4xl font-black font-mono mt-1 ${m.current_pnl_rs > 0 ? 'text-emerald-400' : (m.current_pnl_rs < 0 ? 'text-rose-400' : 'text-slate-200')}`;
        document.getElementById('bc-net-pnl').textContent = `Net after ₹${Number(d.est_cost_rs).toLocaleString('en-IN')} cost: ${(m.net_after_cost > 0 ? '+' : '')}${fmtRs(m.net_after_cost)}`;
        document.getElementById('bc-exit-note').textContent = d.exit_reason ? `${d.exit_reason} @ ${d.exit_time}` : (d.is_expiry_day ? 'No trade placed (expiry day).' : 'Holding calmly inside 1:1 bracket.');
        document.getElementById('bc-sl-lbl').textContent = `-₹${tRs.toLocaleString('en-IN')} SL`;
        document.getElementById('bc-tp-lbl').textContent = `+₹${tRs.toLocaleString('en-IN')} TP`;
        document.getElementById('bc-credit').textContent = fmtRs(m.entry_credit_rs);
        document.getElementById('bc-peak').textContent = fmtRs(m.max_profit_rs);
        document.getElementById('bc-trough').textContent = fmtRs(m.max_loss_rs);

        const stEl = document.getElementById('bc-status-badge');
        stEl.textContent = (d.status || 'WAITING').replaceAll('_', ' ');
        stEl.className = `mt-1 inline-block px-2.5 py-0.5 rounded-full text-xs font-black uppercase ${
            d.status === 'TARGET_HIT' ? 'bg-emerald-400 text-slate-950' :
            (d.status === 'SL_HIT' || d.status === 'SKIP_EXPIRY' ? 'bg-rose-500 text-white' :
            (d.status === 'ACTIVE' ? 'bg-cyan-500/25 border border-cyan-400 text-cyan-200' : 'bg-slate-800 text-slate-300'))
        }`;

        const bar = document.getElementById('bc-prog-bar');
        const pct = Math.max(-100, Math.min(100, Number(m.progress_pct || 0)));
        if (pct >= 0) {
            bar.style.left = '50%';
            bar.style.width = `${pct / 2}%`;
            bar.className = 'absolute top-0 bottom-0 transition-all duration-300 bg-emerald-400';
        } else {
            bar.style.left = `${50 + (pct / 2)}%`;
            bar.style.width = `${Math.abs(pct) / 2}%`;
            bar.className = 'absolute top-0 bottom-0 transition-all duration-300 bg-rose-400';
        }

        // Corridor Card
        document.getElementById('bc-atm').textContent = d.atm_strike || '--';
        document.getElementById('bc-center').textContent = d.center_strike || '--';
        document.getElementById('bc-spot').textContent = d.latest_spot ? Number(d.latest_spot).toFixed(1) : '--';
        document.getElementById('bc-bias-lbl').textContent = d.bias_label || 'BALANCED';
        document.getElementById('bc-oi0950').textContent = `${d.oi_pct_0950 > 0 ? '+' : ''}${d.oi_pct_0950}%`;
        const cor = d.corridor || {};
        const clampedDist = Math.max(-200, Math.min(200, Number(cor.dist_pts || 0)));
        const pinX = 180 + (clampedDist / 200) * 160;
        const pin = document.getElementById('bc-spot-pin');
        if (pin) {
            pin.setAttribute('cx', pinX.toFixed(1));
            pin.setAttribute('fill', cor.is_inside ? '#10b981' : '#f43f5e');
        }
        document.getElementById('bc-dist-lbl').textContent = `${cor.dist_pts > 0 ? '+' : ''}${cor.dist_pts ?? 0} pts`;
        document.getElementById('bc-corridor-range').textContent = cor.low ? `${cor.low} – ${cor.high}` : '--';
        const cb = document.getElementById('bc-corridor-badge');
        cb.textContent = cor.is_inside ? 'SAFE ZONE' : 'OUTSIDE ±100';
        cb.className = `px-2 py-0.5 rounded text-[9.5px] font-black border ${cor.is_inside ? 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40' : 'bg-rose-500/20 text-rose-300 border-rose-500/40'}`;

        // X-Factor Card
        const xf = d.xfactor || {};
        document.getElementById('xf-anchor-lbl').textContent = `Anchor: ${xf.step_anchor ?? '--'} (shifts: ${xf.step_shifts ?? 0})`;
        document.getElementById('xf-x1-lbl').textContent = xf.x1_triggered_at ? `TRIGGERED ${xf.x1_triggered_at} (${xf.x1_trigger_dir})` : `${xf.x1_streak_mins ?? 0} / 60m (${xf.x1_dir})`;
        document.getElementById('xf-x1-bar').style.width = `${Math.min(100, ((xf.x1_streak_bars || 0) / 12) * 100)}%`;
        const sb = document.getElementById('xf-sniper-box');
        if (xf.x1_triggered_at && xf.sniper_contract) {
            const sc = xf.sniper_contract;
            sb.innerHTML = `<span class="text-emerald-300 font-black">★ BUY ${sc.strike} ${sc.type} (Δ ${sc.delta})</span> @ <b>₹${sc.ltp}</b> • TP: <b>₹${sc.tp_ltp}</b> / SL: <b>₹${sc.sl_ltp}</b>`;
        } else if (xf.x1_triggered_at) {
            sb.innerHTML = `<span class="text-emerald-300 font-black">★ X1 Fired @ ${xf.x1_triggered_at} (${xf.x1_trigger_dir})</span> — pick ITM ~0.65Δ, 40/40 opt pts.`;
        } else {
            sb.textContent = 'Watching for 12 consecutive 5m bars with |OI diff| ≥ 40%.';
        }
        document.getElementById('xf-x2-detail').textContent = `Δ15m: ${xf.x2_d15m_pct > 0 ? '+' : ''}${xf.x2_d15m_pct}% • Δ30m: ${xf.x2_d30m_pct > 0 ? '+' : ''}${xf.x2_d30m_pct}%`;
        const x2b = document.getElementById('xf-x2-badge');
        x2b.textContent = xf.x2_exhausted ? "DON'T CHASE" : 'SAFE';
        x2b.className = `px-2 py-0.5 rounded text-[10px] font-black border ${xf.x2_exhausted ? 'bg-rose-500/20 text-rose-300 border-rose-500/40' : 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40'}`;
        document.getElementById('xf-x3-lbl').textContent = xf.x3_triggered_at ? `REVERSAL ${xf.x3_triggered_at} → ${xf.x3_rev_dir}` : `${xf.x3_cooldown_mins ?? 0} / 30m`;
        document.getElementById('xf-x3-bar').style.width = `${Math.min(100, ((xf.x3_cooldown_bars || 0) / 6) * 100)}%`;

        // Charts + History Table
        document.getElementById('bc-oi-latest').textContent = `Latest: ${xf.latest_oi_pct > 0 ? '+' : ''}${xf.latest_oi_pct}%`;
        lastCurve = d.curve || [];
        drawMtmChart(lastCurve, tRs);
        drawOiChart(d.oi_series || []);
        drawVwapChart(d.vwap_series || []);
        const combLink = document.getElementById('bc-comb-link');
        if (combLink && d.combined_url) {
            combLink.href = d.combined_url;
            combLink.classList.remove('hidden');
        } else if (combLink) {
            combLink.classList.add('hidden');
        }
        renderHistoryTable();

        // Legs Ladder
        const body = document.getElementById('bc-legs-body');
        body.innerHTML = (d.legs || []).map((l) => {
            const isCenter = l.role === 'CENTER';
            const isHedge = l.role === 'HEDGE';
            const rowCls = isCenter ? 'bg-amber-950/25' : (isHedge ? 'bg-sky-950/20' : '');
            const fmtP = (e, c) => (e === null || e === undefined) ? '<span class="text-slate-600">—</span>' : `₹${Number(e).toFixed(1)} → <b class="text-white">₹${Number(c).toFixed(1)}</b>`;
            return `<tr class="${rowCls}">
                <td class="px-3 py-1.5 text-left font-bold ${l.ce_lots ? (isHedge ? 'text-sky-300' : 'text-rose-300') : 'text-slate-600'}">${l.ce_lots ? l.ce_side : '—'}</td>
                <td class="px-3 py-1.5 text-right font-black ${l.ce_lots ? 'text-white' : 'text-slate-600'}">${l.ce_lots || '—'}</td>
                <td class="px-3 py-1.5 text-right">${fmtP(l.ce_ent, l.ce_ltp)}</td>
                <td class="px-3 py-1.5 text-center font-black ${isCenter ? 'text-amber-300' : 'text-slate-100'}">${l.strike}</td>
                <td class="px-3 py-1.5 text-center"><span class="px-1.5 py-0.5 rounded text-[9px] font-black ${isCenter ? 'bg-amber-400 text-slate-950' : (isHedge ? 'bg-sky-500/25 text-sky-300' : 'bg-slate-800 text-slate-300')}">${l.role}</span></td>
                <td class="px-3 py-1.5 text-left">${fmtP(l.pe_ent, l.pe_ltp)}</td>
                <td class="px-3 py-1.5 text-left font-black ${l.pe_lots ? 'text-white' : 'text-slate-600'}">${l.pe_lots || '—'}</td>
                <td class="px-3 py-1.5 text-right font-bold ${l.pe_lots ? (isHedge ? 'text-sky-300' : 'text-emerald-300') : 'text-slate-600'}">${l.pe_lots ? l.pe_side : '—'}</td>
            </tr>`;
        }).join('') || '<tr><td colspan="8" class="text-center py-6 text-slate-500">No active legs (expiry day or waiting for 09:50 lock).</td></tr>';
    }

    async function load(persist = false) {
        const d = (document.getElementById('bc-cal')?.value || document.getElementById('bc-date').value);
        const asOf = document.getElementById('bc-asof').value;
        const hedge = document.getElementById('bc-hedge').value;
        const target = document.getElementById('bc-target').value;
        const beLock = document.getElementById('bc-belock')?.checked ? '1' : '0';
        const params = new URLSearchParams({ date: d, hedge, target, be_lock: beLock });
        if (asOf) params.set('as_of', asOf);
        const url = persist ? '/api/basket-c-desk/scan' : `/api/basket-c-desk/data?${params}`;
        const opts = persist ? {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
            body: JSON.stringify({ date: d, as_of: asOf || null, hedge: Number(hedge), target: Number(target), be_lock: beLock === '1' }),
        } : { headers: { Accept: 'application/json' } };
        const res = await fetch(url, opts);
        const json = await res.json();
        if (json?.ok && json.data) render(json.data);
    }

    const calEl = document.getElementById('bc-cal');
    const ddEl = document.getElementById('bc-date');
    if (calEl && ddEl) {
        calEl.addEventListener('change', () => {
            if (!calEl.value) return;
            ddEl.value = calEl.value;
            load(false);
        });
        ddEl.addEventListener('change', () => {
            if (ddEl.value) calEl.value = ddEl.value;
            load(false);
        });
    }
    ['bc-asof', 'bc-hedge', 'bc-target', 'bc-belock'].forEach((id) => {
        document.getElementById(id)?.addEventListener('change', () => load(false));
    });
    document.querySelectorAll('.bc-iv-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            histInterval = Number(btn.dataset.iv || 5);
            document.querySelectorAll('.bc-iv-btn').forEach((b) => {
                const active = Number(b.dataset.iv) === histInterval;
                b.className = `bc-iv-btn px-2 py-0.5 rounded border cursor-pointer ${active ? 'bg-cyan-600 border-cyan-400 text-slate-950 font-black' : 'bg-slate-800 border-slate-600 text-slate-200'}`;
            });
            renderHistoryTable();
        });
    });
    document.getElementById('bc-ws-btn')?.addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        btn.textContent = 'WS...';
        try {
            const res = await fetch('/api/basket-c-desk/ws-url', { headers: { Accept: 'application/json' } });
            const json = await res.json();
            if (res.ok && json?.data?.authorized_redirect_uri) {
                btn.textContent = `WS OK (${json.token_slot === 'analytics_token_2' ? 'T2' : 'T1'})`;
                btn.className = 'px-2 py-1 rounded bg-emerald-950/70 border border-emerald-500/60 text-emerald-300 font-bold cursor-pointer';
            } else {
                btn.textContent = 'WS Fail';
                btn.title = json?.error || 'Authorization failed';
            }
        } catch (_) {
            btn.textContent = 'WS Err';
        }
    });
    document.getElementById('bc-live-btn')?.addEventListener('click', () => { document.getElementById('bc-asof').value = ''; load(false); });
    document.getElementById('bc-scan-btn')?.addEventListener('click', () => load(true));

    load(false);

    function syncFullscreenUI() {
        const isFs = Boolean(document.fullscreenElement || document.webkitFullscreenElement);
        const isZen = document.body.classList.contains('zen-mode');
        const active = isFs || isZen;
        const btn = document.getElementById('bc-fullscreen-btn');
        const fab = document.getElementById('bc-exit-fs-fab');
        if (btn) btn.textContent = active ? '✕ Exit Full' : '⛶ Full';
        if (fab) fab.classList.toggle('hidden', !active);
    }

    async function toggleFullscreen() {
        const isFs = Boolean(document.fullscreenElement || document.webkitFullscreenElement);
        const isZen = document.body.classList.contains('zen-mode');
        if (isFs || isZen) {
            try {
                if (isFs) {
                    if (document.exitFullscreen) await document.exitFullscreen();
                    else if (document.webkitExitFullscreen) await document.webkitExitFullscreen();
                }
            } catch (_) {}
            if (typeof window.toggleGlobalZenMode === 'function') {
                window.toggleGlobalZenMode(false);
            } else {
                document.body.classList.remove('zen-mode');
                try { sessionStorage.setItem('zen_mode', '0'); } catch (_) {}
            }
        } else {
            if (typeof window.toggleGlobalZenMode === 'function') {
                window.toggleGlobalZenMode(true);
            }
            try {
                const el = document.documentElement;
                if (el.requestFullscreen) await el.requestFullscreen();
                else if (el.webkitRequestFullscreen) await el.webkitRequestFullscreen();
            } catch (_) {}
        }
        syncFullscreenUI();
    }

    document.getElementById('bc-fullscreen-btn')?.addEventListener('click', toggleFullscreen);
    document.getElementById('bc-exit-fs-fab')?.addEventListener('click', toggleFullscreen);
    document.addEventListener('fullscreenchange', syncFullscreenUI);
    document.addEventListener('webkitfullscreenchange', syncFullscreenUI);
    if (typeof MutationObserver !== 'undefined') {
        new MutationObserver(syncFullscreenUI).observe(document.body, { attributes: true, attributeFilter: ['class'] });
    }
    syncFullscreenUI();
})();
</script>

<button id="bc-exit-fs-fab" type="button" class="hidden fixed bottom-4 right-4 z-[9999] px-3.5 py-2 rounded-full bg-rose-600 hover:bg-rose-500 text-white text-xs font-black shadow-2xl border border-rose-300/60 cursor-pointer">
    ✕ Exit Zen / Full
</button>
@endsection
