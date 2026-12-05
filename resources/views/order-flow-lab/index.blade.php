@extends('layouts.app')

@section('title', 'Order Flow Lab — FII/DII Institutional Pattern Radar')

@push('styles')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<style>
    .lab-scroll::-webkit-scrollbar { width: 6px; height: 6px; }
    .lab-scroll::-webkit-scrollbar-track { background: #0b1120; }
    .lab-scroll::-webkit-scrollbar-thumb { background: #334155; border-radius: 3px; }
    @keyframes pulseRing {
        0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.45); }
        70% { box-shadow: 0 0 0 10px rgba(16, 185, 129, 0); }
        100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
    }
    .pulse-active { animation: pulseRing 2s infinite; }
</style>
@endpush

@section('content')
<div class="min-h-screen xl:h-screen xl:overflow-hidden bg-[#070b14] text-slate-100 p-3 flex flex-col gap-3 font-sans antialiased">

    {{-- Enterprise Toast Stack (No native JS alerts) --}}
    <div id="lab-toast-stack" class="fixed top-4 right-4 z-50 flex flex-col gap-2.5 w-80 sm:w-96 pointer-events-none"></div>

    {{-- Persistent Critical Signal Modal (Stays open + Continuous Sound until closed/acknowledged) --}}
    <div id="critical-signal-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/75 backdrop-blur-xs p-4">
        <div id="critical-modal-card" class="w-full max-w-lg rounded-2xl border-2 border-cyan-400 bg-slate-950 p-5 shadow-2xl">
            <div class="flex items-start justify-between gap-3 pb-3 border-b border-slate-800">
                <div>
                    <div class="flex items-center gap-2">
                        <span id="cm-tier-badge" class="px-2.5 py-0.5 rounded-full text-xs font-extrabold bg-cyan-500/20 text-cyan-200 border border-cyan-400/50">&#128142; DIAMOND ALERT</span>
                        <span id="cm-time" class="font-mono text-xs font-bold text-slate-300">--:--</span>
                        <span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-rose-500/20 text-rose-300 animate-pulse">LIVE ALARM</span>
                    </div>
                    <h3 id="cm-title" class="text-base font-bold text-white mt-2">Signal Title</h3>
                </div>
                <button id="cm-btn-close" type="button" class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white text-sm font-bold cursor-pointer">&times;</button>
            </div>

            <div class="grid grid-cols-4 gap-2.5 my-4 text-center">
                <div class="bg-slate-900 border border-slate-800 rounded-xl p-2.5">
                    <div class="text-[10px] uppercase text-slate-400">Entry (50% PB)</div>
                    <div id="cm-entry" class="text-sm font-extrabold text-white mt-0.5">--</div>
                </div>
                <div class="bg-slate-900 border border-rose-500/30 rounded-xl p-2.5">
                    <div class="text-[10px] uppercase text-rose-400">Stop Loss</div>
                    <div id="cm-sl" class="text-sm font-extrabold text-rose-300 mt-0.5">--</div>
                </div>
                <div class="bg-slate-900 border border-emerald-500/30 rounded-xl p-2.5">
                    <div class="text-[10px] uppercase text-emerald-400">Target 1</div>
                    <div id="cm-t1" class="text-sm font-extrabold text-emerald-300 mt-0.5">--</div>
                </div>
                <div class="bg-slate-900 border border-emerald-500/30 rounded-xl p-2.5">
                    <div class="text-[10px] uppercase text-emerald-400">Target 2</div>
                    <div id="cm-t2" class="text-sm font-extrabold text-emerald-300 mt-0.5">--</div>
                </div>
            </div>

            <div id="cm-details" class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs bg-slate-900/70 border border-slate-800 rounded-xl p-3 mb-4 text-slate-300"></div>

            <div class="flex items-center justify-end gap-2.5">
                <button id="cm-btn-mute" type="button" class="px-3.5 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-semibold cursor-pointer">
                    Mute Sound (Keep Open)
                </button>
                <button id="cm-btn-ack" type="button" class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold cursor-pointer">
                    Acknowledge &amp; Stop Alarm
                </button>
            </div>
        </div>
    </div>

    {{-- Top Control Header --}}
    <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3 pb-2.5 border-b border-slate-800/80 shrink-0">
        <div class="flex items-center gap-3 flex-wrap">
            <div class="h-9 w-9 rounded-xl bg-gradient-to-br from-cyan-500/20 to-indigo-500/20 border border-cyan-500/40 flex items-center justify-center text-cyan-400 font-bold text-base">
                FL
            </div>
            <div>
                <div class="flex items-center gap-2">
                    <h1 class="text-base sm:text-lg font-bold tracking-tight text-white">Order Flow &amp; FII/DII Pattern Lab</h1>
                    <span class="px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wider rounded-full bg-indigo-500/20 text-indigo-300 border border-indigo-500/30">Isolated V2</span>
                    <span id="tick-source-badge" class="px-2 py-0.5 text-[10px] font-semibold uppercase rounded-full bg-slate-800 text-slate-400 border border-slate-700">Loading...</span>
                </div>
            </div>
        </div>

        <div class="flex items-center gap-2 flex-wrap">
            <select id="lab-symbol" class="bg-slate-900 border border-slate-700 text-slate-200 text-xs rounded-lg px-2.5 py-1.5 focus:outline-none focus:border-cyan-500">
                <option value="NIFTY" {{ $symbol === 'NIFTY' ? 'selected' : '' }}>NIFTY</option>
                <option value="BANKNIFTY" {{ $symbol === 'BANKNIFTY' ? 'selected' : '' }}>BANKNIFTY</option>
            </select>

            <input type="date" id="lab-date" value="{{ $workingDate }}" class="bg-slate-900 border border-slate-700 text-slate-200 text-xs rounded-lg px-2.5 py-1.5 focus:outline-none focus:border-cyan-500" />

            <button id="btn-run-analyze" class="px-3 py-1.5 rounded-lg bg-cyan-600 hover:bg-cyan-500 text-white text-xs font-semibold transition cursor-pointer">
                Analyze &amp; Log
            </button>

            <button id="btn-toggle-alerts-widget" type="button" class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-cyan-300 text-xs font-semibold transition cursor-pointer flex items-center gap-1.5">
                <span>&#128203; Alerts</span>
                <span id="alert-count-badge" class="px-1.5 py-0.2 text-[10px] rounded-full bg-cyan-500/20 text-cyan-200 font-bold">0</span>
            </button>

            <button id="btn-replay-alarm" type="button" class="px-3 py-1.5 rounded-lg bg-amber-500/20 hover:bg-amber-500/30 border border-amber-400/50 text-amber-300 text-xs font-semibold transition cursor-pointer" title="Trigger persistent alarm modal for latest Diamond/Golden alert">
                &#128276; Test Alarm
            </button>

            <button id="btn-auto-refresh" class="px-2.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs font-medium text-slate-300 transition cursor-pointer">
                Auto: <span id="auto-refresh-label">ON</span>
            </button>

            <button id="btn-zen-mode" onclick="window.toggleGlobalZenMode && window.toggleGlobalZenMode()" class="zen-mode-toggle-btn px-2.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs font-medium text-slate-200 transition cursor-pointer flex items-center gap-1" title="Toggle Fullscreen / Zen Mode">
                <span id="zen-btn-icon" class="zen-btn-icon">&#x26F6;</span>
                <span id="zen-btn-label" class="zen-btn-label">Full Screen</span>
            </button>

            <button id="btn-open-settings" class="px-3 py-1.5 rounded-lg bg-indigo-600/20 hover:bg-indigo-600/30 border border-indigo-500/40 text-indigo-300 text-xs font-semibold transition cursor-pointer">
                &#9881; Settings
            </button>
        </div>
    </div>

    {{-- 2-Column Workspace: Left (8 cols) = KPIs + 2 Pattern Windows + Chart | Right (4 cols) = Full-Height Volume/Delta/TPO Profile from Top to Bottom --}}
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-3 flex-1 min-h-0 items-stretch">
        {{-- LEFT COLUMN (8 cols) --}}
        <div class="xl:col-span-8 flex flex-col gap-2.5 min-h-0">
            {{-- 5 Bold KPIs --}}
            <div class="grid grid-cols-2 sm:grid-cols-5 gap-2 shrink-0">
                {{-- 1. Overall Score --}}
                <div class="bg-slate-900/95 border border-slate-800 rounded-xl px-3 py-2 flex items-center justify-between gap-2">
                    <div>
                        <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Overall</div>
                        <div id="kpi-overall-score" class="text-xl font-black text-white leading-tight mt-0.5">0%</div>
                        <div id="kpi-trigger-source" class="text-[10px] text-cyan-300 font-medium truncate mt-0.5">Scanning</div>
                    </div>
                    <div class="relative h-10 w-10 shrink-0">
                        <svg class="h-10 w-10 -rotate-90" viewBox="0 0 36 36">
                            <path class="text-slate-800" stroke="currentColor" stroke-width="4" fill="none" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"/>
                            <path id="kpi-score-ring" class="text-cyan-400 transition-all duration-500" stroke="currentColor" stroke-width="4" stroke-dasharray="0, 100" stroke-linecap="round" fill="none" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"/>
                        </svg>
                    </div>
                </div>

                {{-- 2. Action & Tier --}}
                <div class="bg-slate-900/95 border border-slate-800 rounded-xl px-3 py-2 flex flex-col justify-between">
                    <div class="flex items-center justify-between gap-1">
                        <span class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Bar <span id="kpi-bar-time" class="text-white">--:--</span></span>
                        <span id="kpi-tier-badge" class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-slate-800 text-slate-400">WAIT</span>
                    </div>
                    <div id="kpi-action-badge" class="my-0.5 inline-flex w-fit items-center px-2 py-0.5 rounded-md text-xs font-black bg-slate-800 text-slate-300">WAIT</div>
                    <div id="kpi-price-close" class="text-[10px] font-medium text-slate-300">Close: --</div>
                </div>

                {{-- 3. Execution Levels (Entry / SL / T1) --}}
                <div class="bg-slate-900/95 border border-slate-800 rounded-xl px-3 py-2 flex flex-col justify-between">
                    <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Execution</div>
                    <div id="kpi-entry-price" class="text-xs font-extrabold text-white">Entry: --</div>
                    <div id="kpi-sl-t1" class="text-[10px] font-medium text-slate-400">SL: -- | T1: --</div>
                </div>

                {{-- 4. 5m Delta & CVD --}}
                <div class="bg-slate-900/95 border border-slate-800 rounded-xl px-3 py-2 flex flex-col justify-between">
                    <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">5m Delta</div>
                    <div id="kpi-net-delta" class="text-lg font-black text-slate-200 leading-tight">0</div>
                    <div id="kpi-cvd" class="text-[10px] text-slate-400">CVD: 0</div>
                </div>

                {{-- 5. Key Institutional Levels --}}
                <div class="bg-slate-900/95 border border-slate-800 rounded-xl px-3 py-2 flex flex-col justify-between">
                    <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Key Levels</div>
                    <div id="kpi-poc" class="text-xs font-extrabold text-amber-400">POC: --</div>
                    <div id="kpi-pdhl" class="text-[10px] font-medium text-slate-400">PDH: -- | PDL: --</div>
                </div>
            </div>

            {{-- 2 Smart Signal Windows inside Left Column --}}
            <div id="pattern-matrix" class="grid grid-cols-1 sm:grid-cols-2 gap-2 shrink-0"></div>

            {{-- Chart + Scrubber --}}
            <div class="bg-slate-900/95 border border-slate-800 rounded-xl p-3.5 flex flex-col flex-1 min-h-0">
                <div class="flex items-center justify-between mb-2 flex-wrap gap-2 shrink-0">
                    <div class="flex items-center gap-3 flex-wrap">
                        <h2 class="text-sm font-bold text-white">5m Price Action &amp; Institutional Levels</h2>
                        <div class="inline-flex rounded-lg bg-slate-950 border border-slate-800 p-0.5 text-[11px]">
                            <button type="button" data-chart-mode="candle" class="chart-mode-btn px-2.5 py-1 rounded-md font-semibold transition cursor-pointer">Candle</button>
                            <button type="button" data-chart-mode="ha" class="chart-mode-btn px-2.5 py-1 rounded-md font-semibold transition cursor-pointer">Heikin Ashi</button>
                            <button type="button" data-chart-mode="line" class="chart-mode-btn px-2.5 py-1 rounded-md font-semibold transition cursor-pointer">Line</button>
                        </div>
                    </div>
                    <div class="flex items-center gap-3 text-[11px] text-slate-400">
                        <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-emerald-400 inline-block"></span> BUY_CE</span>
                        <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-rose-400 inline-block"></span> BUY_PE</span>
                        <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full border-2 border-white bg-cyan-400 inline-block"></span> Selected</span>
                        <span class="flex items-center gap-1"><span class="w-2.5 h-0.5 bg-amber-400 inline-block"></span> POC / 50%</span>
                    </div>
                </div>
                <div class="relative flex-1 min-h-[280px] w-full">
                    <canvas id="priceChart"></canvas>
                </div>

                {{-- 5m Visual Timeline Scrubber --}}
                <div class="mt-2.5 pt-2 border-t border-slate-800 shrink-0">
                    <div class="text-[11px] text-slate-400 mb-1.5 flex justify-between items-center gap-2">
                        <span>5-Minute Bar Confluence Timeline</span>
                        <div class="flex items-center gap-2">
                            <span id="scrubber-hint" class="text-cyan-300 font-semibold">Latest Bar Selected</span>
                            <div class="flex items-center gap-1">
                                <button id="btn-prev-bar" type="button" class="px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 text-xs cursor-pointer">&larr;</button>
                                <button id="btn-next-bar" type="button" class="px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 text-xs cursor-pointer">&rarr;</button>
                            </div>
                        </div>
                    </div>
                    <div id="timeline-scrubber" class="flex items-end gap-1 overflow-x-auto lab-scroll pb-1"></div>
                </div>
            </div>
        </div>

        {{-- RIGHT COLUMN (4 cols): Full-Height Volume · Delta · TPO Profile from Top to Bottom --}}
        <div class="xl:col-span-4 bg-slate-900/95 border border-slate-800 rounded-xl p-3.5 flex flex-col min-h-0">
            <div class="flex items-center justify-between mb-2 shrink-0">
                <h2 class="text-sm font-bold text-white">Volume &middot; Delta &middot; TPO Profile</h2>
                <span class="text-[10px] text-slate-400">Stacked = LVN + 1-TPO + Delta</span>
            </div>
            <div class="grid grid-cols-12 items-center gap-1.5 px-2 py-1.5 mb-1 rounded bg-slate-950 border border-slate-800 text-[10px] font-semibold uppercase tracking-wider text-slate-400 shrink-0">
                <div class="col-span-2">Price</div>
                <div class="col-span-3 text-orange-300">Volume</div>
                <div class="col-span-3 text-emerald-300">Delta</div>
                <div class="col-span-2 text-amber-300">TPO</div>
                <div class="col-span-2 text-right">Flag</div>
            </div>
            <div id="profile-visualizer" class="flex-1 overflow-y-auto lab-scroll space-y-1 pr-1 text-[11px]">
                <div class="text-slate-500 text-center py-12">Waiting for profile data...</div>
            </div>
        </div>
    </div>

    {{-- Floating Enterprise Alert Log Widget (Movable, Expandable, Resizable & Synced) --}}
    <div id="floating-alert-widget" class="fixed bottom-4 left-4 z-40 w-[760px] max-w-[94vw] bg-slate-950/95 backdrop-blur-md border border-slate-700 rounded-2xl shadow-2xl hidden flex-col overflow-hidden resize">
        <div id="floating-alert-header" class="px-4 py-2.5 bg-slate-900 border-b border-slate-800 flex items-center justify-between cursor-move select-none shrink-0">
            <div class="flex items-center gap-2">
                <span class="text-slate-500 text-xs">&#x2630;</span>
                <span class="text-xs font-bold text-white">Enterprise Alert Log</span>
                <span class="text-[10px] text-slate-400">(Filtered &ge; <span id="alert-min-level-label">{{ $settings->min_alert_level }}</span>% &middot; Drag to move)</span>
            </div>
            <div class="flex items-center gap-1.5">
                <button id="btn-expand-alerts-widget" type="button" class="px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 text-cyan-300 text-[11px] font-semibold cursor-pointer" title="Expand / Restore">&#x2922; Expand</button>
                <button id="btn-close-alerts-widget" type="button" class="px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white text-xs font-bold cursor-pointer">&times;</button>
            </div>
        </div>
        <div class="grid grid-cols-12 gap-3 px-3 py-1.5 border-b border-slate-800 text-[10px] font-semibold uppercase tracking-wider text-slate-400 bg-slate-950 shrink-0">
            <div class="col-span-2 sm:col-span-1">Time</div>
            <div class="col-span-10 sm:col-span-11">Events (Latest at Top &middot; Click row to sync chart)</div>
        </div>
        <div id="alert-feed" class="divide-y divide-slate-800/80 flex-1 max-h-72 overflow-y-auto lab-scroll p-2"></div>
    </div>

    {{-- Slide-out Enterprise Settings Drawer --}}
    <div id="settings-drawer-backdrop" class="fixed inset-0 bg-black/60 backdrop-blur-xs z-40 hidden"></div>
    <aside id="settings-drawer" class="fixed top-0 right-0 h-full w-full sm:w-[460px] bg-slate-950 border-l border-slate-800 z-50 transform translate-x-full transition-transform duration-300 flex flex-col">
        <div class="p-4 border-b border-slate-800 flex items-center justify-between">
            <div>
                <h3 class="text-base font-bold text-white">Order Flow Lab Settings</h3>
                <p class="text-xs text-slate-400">All thresholds, weights, alerts &amp; toggles persist to DB</p>
            </div>
            <button id="btn-close-settings" class="p-2 rounded-lg bg-slate-900 hover:bg-slate-800 text-slate-400 hover:text-white cursor-pointer">&times;</button>
        </div>

        <div class="flex-1 overflow-y-auto lab-scroll p-4 space-y-5 text-xs">
            {{-- Global Parameters --}}
            <div class="space-y-3 bg-slate-900/70 p-3.5 rounded-xl border border-slate-800">
                <div class="font-semibold text-cyan-400 uppercase tracking-wider text-[11px]">Global &amp; Alert Thresholds</div>
                <div class="grid grid-cols-2 gap-3">
                    <label class="block">
                        <span class="text-slate-400">Price Bin Size (pts)</span>
                        <input id="set-bin-size" type="number" min="5" max="50" step="5" class="mt-1 w-full bg-slate-950 border border-slate-700 rounded-lg px-2.5 py-1.5 text-white" />
                    </label>
                    <label class="block">
                        <span class="text-slate-400">TPO Block (mins)</span>
                        <input id="set-tpo-mins" type="number" min="5" max="60" step="5" class="mt-1 w-full bg-slate-950 border border-slate-700 rounded-lg px-2.5 py-1.5 text-white" />
                    </label>
                    <label class="block">
                        <span class="text-slate-400">50% Chop Buffer (pts)</span>
                        <input id="set-chop-buf" type="number" min="0" max="100" step="5" class="mt-1 w-full bg-slate-950 border border-slate-700 rounded-lg px-2.5 py-1.5 text-white" />
                    </label>
                    <label class="block">
                        <span class="text-slate-400">Min Overall Score (%)</span>
                        <input id="set-min-overall" type="number" min="40" max="100" class="mt-1 w-full bg-slate-950 border border-slate-700 rounded-lg px-2.5 py-1.5 text-white" />
                    </label>
                    <label class="block">
                        <span class="text-slate-400">Min Alert Display (%)</span>
                        <input id="set-min-alert" type="number" min="30" max="100" class="mt-1 w-full bg-slate-950 border border-slate-700 rounded-lg px-2.5 py-1.5 text-white" />
                    </label>
                    <label class="block">
                        <span class="text-slate-400">Auto Refresh (sec)</span>
                        <input id="set-refresh-sec" type="number" min="5" max="120" class="mt-1 w-full bg-slate-950 border border-slate-700 rounded-lg px-2.5 py-1.5 text-white" />
                    </label>
                </div>
                <label class="flex items-center gap-2 pt-1 cursor-pointer">
                    <input id="set-sound" type="checkbox" class="rounded bg-slate-950 border-slate-700 text-cyan-500" />
                    <span class="text-slate-300">Enable Enterprise Audio Chime on New Signal</span>
                </label>
            </div>

            {{-- Strict High-Accuracy Gates (3-5 Signals/Day) --}}
            <div class="space-y-3 bg-slate-900/70 p-3.5 rounded-xl border border-emerald-500/30">
                <div class="font-semibold text-emerald-400 uppercase tracking-wider text-[11px]">High-Accuracy Confirmation Gates (3–5/Day)</div>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input id="set-strict-mode" type="checkbox" class="rounded bg-slate-950 border-slate-700 text-emerald-500" />
                    <span class="text-slate-200 font-medium">Strict Mode (Default WAIT unless all gates pass)</span>
                </label>
                <div class="grid grid-cols-2 gap-3">
                    <label class="block">
                        <span class="text-slate-400">Min Aligned Patterns</span>
                        <input id="set-min-aligned" type="number" min="1" max="7" class="mt-1 w-full bg-slate-950 border border-slate-700 rounded-lg px-2.5 py-1.5 text-white" />
                    </label>
                    <label class="block">
                        <span class="text-slate-400">Cooldown (5m bars)</span>
                        <input id="set-cooldown" type="number" min="0" max="20" class="mt-1 w-full bg-slate-950 border border-slate-700 rounded-lg px-2.5 py-1.5 text-white" />
                    </label>
                </div>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input id="set-req-vwap" type="checkbox" class="rounded bg-slate-950 border-slate-700 text-emerald-500" />
                    <span class="text-slate-300">Require Session VWAP Alignment (Above=CE / Below=PE)</span>
                </label>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input id="set-req-delta" type="checkbox" class="rounded bg-slate-950 border-slate-700 text-emerald-500" />
                    <span class="text-slate-300">Require 5m Net Delta Alignment (+ve=CE / -ve=PE)</span>
                </label>
                <div class="grid grid-cols-3 gap-2 pt-1">
                    <label class="block">
                        <span class="text-slate-400">Min Stk %</span>
                        <input id="set-min-stk" type="number" min="50" max="100" class="mt-1 w-full bg-slate-950 border border-slate-700 rounded-lg px-2 py-1.5 text-white" />
                    </label>
                    <label class="block">
                        <span class="text-slate-400">Min Opt %</span>
                        <input id="set-min-opt" type="number" min="50" max="100" class="mt-1 w-full bg-slate-950 border border-slate-700 rounded-lg px-2 py-1.5 text-white" />
                    </label>
                    <label class="block">
                        <span class="text-slate-400">Max Range</span>
                        <input id="set-max-range" type="number" min="15" max="150" class="mt-1 w-full bg-slate-950 border border-slate-700 rounded-lg px-2 py-1.5 text-white" />
                    </label>
                </div>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input id="set-morning-only" type="checkbox" class="rounded bg-slate-950 border-slate-700 text-emerald-500" />
                    <span class="text-slate-300">Morning Window Only (09:30–12:00 IST)</span>
                </label>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input id="set-use-50pb" type="checkbox" class="rounded bg-slate-950 border-slate-700 text-emerald-500" />
                    <span class="text-slate-300">50% Pullback Limit Entry (Avoid Peak Close)</span>
                </label>
            </div>

            {{-- Per-Pattern Controls --}}
            <div class="space-y-3">
                <div class="font-semibold text-indigo-400 uppercase tracking-wider text-[11px]">Per-Pattern Weights &amp; Solo Triggers</div>
                <div id="settings-pattern-list" class="space-y-2.5"></div>
            </div>
        </div>

        <div class="p-4 border-t border-slate-800 flex items-center justify-end gap-2">
            <button id="btn-save-settings" class="w-full py-2.5 rounded-lg bg-cyan-600 hover:bg-cyan-500 text-white font-semibold text-xs transition cursor-pointer">
                Save Settings &amp; Re-Analyze
            </button>
        </div>
    </aside>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    let state = {
        symbol: document.getElementById('lab-symbol').value,
        date: document.getElementById('lab-date').value,
        settings: @json($settings),
        timeline: [],
        profile: null,
        alerts: [],
        selectedIdx: -1,
        autoRefresh: true,
        timer: null,
        seenAlertKeys: new Set(),
        isInitialLoad: true,
        priceChart: null,
        alarmInterval: null,
        activeModalAlert: null,
        audioCtx: null,
        chartMode: localStorage.getItem('ofl_chart_mode') || 'candle'
    };

    // Enterprise Toast Notification (Zero native alert/confirm)
    function showEnterpriseToast(title, subtitle, severity = 'info', meta = null, tier = null) {
        const stack = document.getElementById('lab-toast-stack');
        while (stack.children.length >= 3) {
            stack.lastElementChild.remove();
        }
        const colors = {
            diamond: 'border-cyan-400 bg-slate-900/95 text-cyan-200 ring-1 ring-cyan-400/50',
            golden: 'border-amber-400 bg-slate-900/95 text-amber-200 ring-1 ring-amber-400/40',
            silver: 'border-slate-400 bg-slate-900/95 text-slate-200',
            bull: 'border-emerald-500/60 bg-slate-900/95 text-emerald-300',
            bear: 'border-rose-500/60 bg-slate-900/95 text-rose-300',
            warn: 'border-amber-500/60 bg-slate-900/95 text-amber-300',
            info: 'border-cyan-500/60 bg-slate-900/95 text-cyan-300'
        };
        const boxCls = tier === 'DIAMOND' ? colors.diamond : (tier === 'GOLDEN' ? colors.golden : (tier === 'SILVER' ? colors.silver : (colors[severity] || colors.info)));
        const el = document.createElement('div');
        el.className = `pointer-events-auto rounded-xl border p-3.5 shadow-2xl backdrop-blur-md transition-all ${boxCls}`;
        el.innerHTML = `
            <div class="flex items-start justify-between gap-2">
                <div class="font-bold text-xs">${title}</div>
                <button class="text-slate-400 hover:text-white text-xs cursor-pointer" onclick="this.closest('div.pointer-events-auto').remove()">&times;</button>
            </div>
            <div class="text-[11px] text-slate-300 mt-1">${subtitle}</div>
            ${meta ? `<div class="mt-2 pt-2 border-t border-slate-800 text-[10px] text-slate-400 flex justify-between">${meta}</div>` : ''}
        `;
        stack.prepend(el);
        setTimeout(() => el.remove(), tier === 'DIAMOND' ? 14000 : 9000);

        if (state.settings.sound_alerts_enabled && (tier === 'DIAMOND' || tier === 'GOLDEN' || severity === 'bull' || severity === 'bear')) {
            if (tier === 'DIAMOND') {
                playChime(880);
                setTimeout(() => playChime(1100), 180);
            } else {
                playChime(severity === 'bull' ? 660 : 440);
            }
        }
    }

    function playChime(freq) {
        try {
            if (!state.audioCtx) {
                state.audioCtx = new (window.AudioContext || window.webkitAudioContext)();
            }
            if (state.audioCtx.state === 'suspended') {
                state.audioCtx.resume();
            }
            const osc = state.audioCtx.createOscillator();
            const gain = state.audioCtx.createGain();
            osc.type = 'sine';
            osc.frequency.value = freq;
            gain.gain.setValueAtTime(0.12, state.audioCtx.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.001, state.audioCtx.currentTime + 0.3);
            osc.connect(gain);
            gain.connect(state.audioCtx.destination);
            osc.start();
            osc.stop(state.audioCtx.currentTime + 0.3);
        } catch (e) {}
    }

    function stopAlarmLoop() {
        if (state.alarmInterval) {
            clearInterval(state.alarmInterval);
            state.alarmInterval = null;
        }
    }

    function startAlarmLoop(tier) {
        stopAlarmLoop();
        if (!state.settings.sound_alerts_enabled) return;
        const ring = () => {
            if (tier === 'DIAMOND') {
                playChime(880);
                setTimeout(() => playChime(1175), 180);
            } else {
                playChime(660);
            }
        };
        ring();
        state.alarmInterval = setInterval(ring, tier === 'DIAMOND' ? 1800 : 2500);
    }

    function openCriticalSignalModal(alertObj) {
        if (!alertObj) return;
        state.activeModalAlert = alertObj;
        const tier = alertObj.details_json?.alert_tier || (alertObj.alert_type?.startsWith('DIAMOND') ? 'DIAMOND' : (alertObj.alert_type?.startsWith('GOLDEN') ? 'GOLDEN' : 'SILVER'));
        const card = document.getElementById('critical-modal-card');
        card.className = 'w-full max-w-lg rounded-2xl border-2 bg-slate-950 p-5 shadow-2xl ' + (
            tier === 'DIAMOND' ? 'border-cyan-400 ring-2 ring-cyan-400/30' :
            tier === 'GOLDEN' ? 'border-amber-400 ring-2 ring-amber-400/30' : 'border-slate-400'
        );

        const badge = document.getElementById('cm-tier-badge');
        badge.textContent = tier === 'DIAMOND' ? '💎 DIAMOND ALERT' : (tier === 'GOLDEN' ? '🥇 GOLDEN ALERT' : '🥈 SILVER ALERT');
        badge.className = 'px-2.5 py-0.5 rounded-full text-xs font-extrabold ' + (
            tier === 'DIAMOND' ? 'bg-cyan-500/20 text-cyan-200 border border-cyan-400/50' :
            tier === 'GOLDEN' ? 'bg-amber-500/20 text-amber-200 border border-amber-400/50' : 'bg-slate-700 text-slate-200'
        );

        document.getElementById('cm-time').textContent = `${alertObj.trade_date || state.date} · ${alertObj.alert_time}`;
        document.getElementById('cm-title').textContent = alertObj.title || '--';
        document.getElementById('cm-entry').textContent = alertObj.price ?? '--';
        document.getElementById('cm-sl').textContent = alertObj.sl_price ?? '--';
        document.getElementById('cm-t1').textContent = alertObj.t1_price ?? '--';
        document.getElementById('cm-t2').textContent = alertObj.t2_price ?? '--';

        const d = alertObj.details_json || {};
        document.getElementById('cm-details').innerHTML = `
            <div><span class="text-slate-500 block text-[10px]">Time Zone</span><span class="font-semibold text-white">${d.time_zone ?? '--'}</span></div>
            <div><span class="text-slate-500 block text-[10px]">Score</span><span class="font-semibold text-emerald-300">${alertObj.score}%</span></div>
            <div><span class="text-slate-500 block text-[10px]">Net Delta</span><span class="font-semibold text-white">${(d.net_delta ?? 0).toLocaleString()}</span></div>
            <div><span class="text-slate-500 block text-[10px]">POC / VWAP</span><span class="font-semibold text-amber-300">${d.poc ?? '--'} / ${d.vwap ?? '--'}</span></div>
        `;

        const modal = document.getElementById('critical-signal-modal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        startAlarmLoop(tier);
    }

    function closeCriticalSignalModal() {
        stopAlarmLoop();
        const modal = document.getElementById('critical-signal-modal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    async function loadAnalysis(isManual = false) {
        state.symbol = document.getElementById('lab-symbol').value;
        state.date = document.getElementById('lab-date').value;
        const btn = document.getElementById('btn-run-analyze');
        if (isManual && btn) {
            btn.disabled = true;
            btn.textContent = 'Analyzing...';
            btn.classList.add('opacity-70');
        }
        try {
            const res = await fetch(`/api/order-flow-lab/analyze?symbol=${encodeURIComponent(state.symbol)}&date=${encodeURIComponent(state.date)}`);
            const data = await res.json();
            if (!data.success) {
                showEnterpriseToast('No Data', data.message || 'Could not load candles.', 'warn');
                return;
            }
            state.settings = data.settings;
            state.timeline = data.timeline || [];
            state.profile = data.latest_profile;
            state.alerts = data.alerts || [];
            if (state.selectedIdx < 0 || state.selectedIdx >= state.timeline.length || isManual) {
                state.selectedIdx = state.timeline.length - 1;
            }

            const badge = document.getElementById('tick-source-badge');
            badge.textContent = data.has_real_ticks ? '30-Depth Live Ticks' : 'Candle-Flow Mode';
            badge.className = data.has_real_ticks
                ? 'px-2 py-0.5 text-[10px] font-semibold uppercase rounded-full bg-emerald-500/20 text-emerald-300 border border-emerald-500/40'
                : 'px-2 py-0.5 text-[10px] font-semibold uppercase rounded-full bg-amber-500/20 text-amber-300 border border-amber-500/40';

            renderAll();
            triggerNewAlertToasts();

            if (isManual) {
                const latest = state.timeline[state.selectedIdx];
                showEnterpriseToast(
                    `Analysis Complete · ${state.date}`,
                    `Logged ${state.timeline.length} 5m bars & ${state.alerts.length} alerts. Latest: ${latest?.bar_time ?? '--'} (${latest?.signal_action ?? 'WAIT'} ${latest?.overall_score ?? 0}%)`,
                    'info'
                );
                const topAlert = state.alerts.find(a => !a.acknowledged_at && (a.details_json?.alert_tier === 'DIAMOND' || a.details_json?.alert_tier === 'GOLDEN'));
                if (topAlert) {
                    openCriticalSignalModal(topAlert);
                }
            }
        } catch (err) {
            showEnterpriseToast('Sync Error', err.message, 'warn');
        } finally {
            if (isManual && btn) {
                btn.disabled = false;
                btn.textContent = 'Analyze & Log';
                btn.classList.remove('opacity-70');
            }
        }
    }

    function triggerNewAlertToasts() {
        if (state.isInitialLoad) {
            for (const a of state.alerts) {
                state.seenAlertKeys.add(`${a.alert_time}_${a.alert_type}_${a.pattern_id}`);
            }
            state.isInitialLoad = false;
            return;
        }
        let shown = 0;
        let modalFired = false;
        for (const a of state.alerts) {
            const key = `${a.alert_time}_${a.alert_type}_${a.pattern_id}`;
            if (!state.seenAlertKeys.has(key)) {
                state.seenAlertKeys.add(key);
                if (!a.acknowledged_at) {
                    const tier = a.details_json?.alert_tier || (a.alert_type?.startsWith('DIAMOND') ? 'DIAMOND' : (a.alert_type?.startsWith('GOLDEN') ? 'GOLDEN' : (a.alert_type?.startsWith('SILVER') ? 'SILVER' : null)));
                    if (!modalFired && (tier === 'DIAMOND' || tier === 'GOLDEN')) {
                        modalFired = true;
                        openCriticalSignalModal(a);
                    }
                    if (shown < 3) {
                        shown++;
                        const sev = a.direction === 'BULLISH' ? 'bull' : (a.direction === 'BEARISH' ? 'bear' : 'warn');
                        showEnterpriseToast(
                            `${a.alert_time} · ${a.title}`,
                            `Entry: ${a.price} | SL: ${a.sl_price ?? '--'} | T1: ${a.t1_price ?? '--'}`,
                            sev,
                            `<span>Zone: ${a.details_json?.time_zone ?? '--'}</span><span>Score: ${a.score}%</span>`,
                            tier
                        );
                    }
                }
            }
        }
    }

    function renderAll() {
        renderKpis();
        renderPriceChart();
        renderScrubber();
        renderProfile();
        renderPatternMatrix();
        renderAlertFeed();
        populateSettingsDrawer();
    }

    function renderKpis() {
        const snap = state.timeline[state.selectedIdx];
        if (!snap) return;

        document.getElementById('kpi-overall-score').textContent = `${snap.overall_score}%`;
        document.getElementById('kpi-score-ring').setAttribute('stroke-dasharray', `${snap.overall_score}, 100`);
        document.getElementById('kpi-trigger-source').textContent = (snap.trigger_source || 'WAIT').replaceAll('_', ' ');
        document.getElementById('kpi-bar-time').textContent = snap.bar_time;
        document.getElementById('kpi-price-close').textContent = `Close: ${snap.close}`;
        document.getElementById('kpi-net-delta').textContent = snap.net_delta.toLocaleString();
        document.getElementById('kpi-net-delta').className = `text-xl font-black leading-tight ${snap.net_delta >= 0 ? 'text-emerald-400' : 'text-rose-400'}`;
        document.getElementById('kpi-cvd').textContent = `CVD: ${snap.cvd.toLocaleString()}`;

        const lv = snap.levels_json || {};
        document.getElementById('kpi-poc').textContent = `POC: ${lv.poc ?? '--'}`;
        document.getElementById('kpi-pdhl').textContent = `PDH: ${lv.pdh ?? '--'} | PDL: ${lv.pdl ?? '--'}`;

        const ep = lv.entry_price ?? snap.close;
        const isBull = snap.bias === 'BULLISH';
        const isBear = snap.bias === 'BEARISH';
        const sl = isBull ? (ep - 25).toFixed(1) : (isBear ? (ep + 25).toFixed(1) : '--');
        const t1 = isBull ? (ep + 20).toFixed(1) : (isBear ? (ep - 20).toFixed(1) : '--');
        document.getElementById('kpi-entry-price').textContent = snap.signal_action === 'WAIT' || snap.signal_action === 'VETO' ? 'Entry: WAIT' : `Entry: ${ep}`;
        document.getElementById('kpi-sl-t1').textContent = `SL: ${sl} | T1: ${t1}`;

        const tierBadge = document.getElementById('kpi-tier-badge');
        const tier = lv.alert_tier || 'NONE';
        const tz = lv.time_zone || '';
        if (tier === 'DIAMOND') {
            tierBadge.textContent = '💎 DIAMOND';
            tierBadge.className = 'text-[9px] font-bold px-1.5 py-0.5 rounded bg-cyan-500/20 text-cyan-300 border border-cyan-400/50';
        } else if (tier === 'GOLDEN') {
            tierBadge.textContent = '🥇 GOLDEN';
            tierBadge.className = 'text-[9px] font-bold px-1.5 py-0.5 rounded bg-amber-500/20 text-amber-300 border border-amber-400/50';
        } else if (tier === 'SILVER') {
            tierBadge.textContent = '🥈 SILVER';
            tierBadge.className = 'text-[9px] font-bold px-1.5 py-0.5 rounded bg-slate-700 text-slate-200 border border-slate-500/50';
        } else {
            tierBadge.textContent = tz === 'DEAD_ZONE' ? '⛔ DEAD' : (tz || 'WAIT');
            tierBadge.className = 'text-[9px] font-bold px-1.5 py-0.5 rounded bg-slate-800 text-slate-400';
        }

        const act = document.getElementById('kpi-action-badge');
        act.textContent = snap.signal_action;
        act.className = 'mt-2 inline-flex items-center px-3 py-1 rounded-lg text-sm font-bold ' + (
            snap.signal_action === 'BUY_CE' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40 pulse-active' :
            snap.signal_action === 'BUY_PE' ? 'bg-rose-500/20 text-rose-300 border border-rose-500/40 pulse-active' :
            snap.signal_action === 'VETO' ? 'bg-amber-500/20 text-amber-300 border border-amber-500/40' :
            'bg-slate-800 text-slate-300'
        );
    }

    function computeHeikinAshi(bars) {
        const ha = [];
        for (let i = 0; i < bars.length; i++) {
            const b = bars[i];
            const haClose = (b.open + b.high + b.low + b.close) / 4;
            const haOpen = i === 0 ? (b.open + b.close) / 2 : (ha[i - 1].open + ha[i - 1].close) / 2;
            const haHigh = Math.max(b.high, haOpen, haClose);
            const haLow = Math.min(b.low, haOpen, haClose);
            ha.push({ open: haOpen, high: haHigh, low: haLow, close: haClose });
        }
        return ha;
    }

    function updateChartModeButtons() {
        document.querySelectorAll('.chart-mode-btn').forEach(btn => {
            const active = btn.dataset.chartMode === state.chartMode;
            btn.className = 'chart-mode-btn px-2.5 py-1 rounded-md font-semibold transition cursor-pointer ' +
                (active ? 'bg-cyan-600 text-white shadow-xs' : 'text-slate-400 hover:text-white');
        });
    }

    function renderPriceChart() {
        updateChartModeButtons();
        const ctx = document.getElementById('priceChart').getContext('2d');
        const labels = state.timeline.map(s => s.bar_time);
        const closes = state.timeline.map(s => s.close);
        const snap = state.timeline[state.selectedIdx] || {};
        const lv = snap.levels_json || {};

        const ohlcBars = state.chartMode === 'ha'
            ? computeHeikinAshi(state.timeline)
            : state.timeline.map(s => ({ open: s.open, high: s.high, low: s.low, close: s.close }));

        const allLows = ohlcBars.map(b => b.low).filter(v => v > 0);
        const allHighs = ohlcBars.map(b => b.high).filter(v => v > 0);
        const priceSpan = (allHighs.length && allLows.length) ? (Math.max(...allHighs) - Math.min(...allLows)) : 200;
        const markerOffset = Math.max(8, Math.round(priceSpan * 0.045));

        const buyPoints = state.timeline.map((s, idx) => s.signal_action === 'BUY_CE' ? (ohlcBars[idx].low - markerOffset) : null);
        const sellPoints = state.timeline.map((s, idx) => s.signal_action === 'BUY_PE' ? (ohlcBars[idx].high + markerOffset) : null);
        const selectedPoints = state.timeline.map((s, idx) => idx === state.selectedIdx ? s.close : null);

        const levelLine = (val, label, color) => val ? ({
            type: 'line',
            label,
            data: labels.map(() => val),
            borderColor: color,
            borderWidth: 1,
            borderDash: [4, 4],
            pointRadius: 0,
            fill: false,
        }) : null;

        const vwapSeries = state.timeline.map(s => s.levels_json?.vwap ?? null);

        const priceDataset = state.chartMode === 'line'
            ? {
                type: 'line',
                label: 'Futures Close',
                data: closes,
                borderColor: '#38bdf8',
                borderWidth: 2,
                pointRadius: 1.5,
                tension: 0.15
            }
            : {
                type: 'bar',
                label: state.chartMode === 'ha' ? 'Heikin Ashi' : 'Futures Candle',
                data: ohlcBars.map(b => [Math.min(b.open, b.close), Math.max(b.open, b.close)]),
                backgroundColor: ohlcBars.map(b => b.close >= b.open ? 'rgba(16, 185, 129, 0.85)' : 'rgba(244, 63, 94, 0.85)'),
                borderColor: ohlcBars.map(b => b.close >= b.open ? '#10b981' : '#f43f5e'),
                borderWidth: 1,
                borderSkipped: false,
                barPercentage: 0.65,
                categoryPercentage: 0.85,
                minBarLength: 2,
                order: 3
            };

        const datasets = [
            priceDataset,
            { type: 'line', label: 'VWAP', data: vwapSeries, borderColor: '#c084fc', borderWidth: 1.5, borderDash: [3, 3], pointRadius: 0, fill: false, order: 2 },
            { type: 'line', label: 'Selected', data: selectedPoints, borderColor: '#ffffff', backgroundColor: '#22d3ee', borderWidth: 3, pointRadius: 10, pointHoverRadius: 12, showLine: false, order: 0 },
            { type: 'line', label: 'BUY_CE', data: buyPoints, borderColor: '#ffffff', borderWidth: 1.5, backgroundColor: '#10b981', pointStyle: 'triangle', pointRadius: 8, pointHoverRadius: 10, showLine: false, order: 0 },
            { type: 'line', label: 'BUY_PE', data: sellPoints, borderColor: '#ffffff', borderWidth: 1.5, backgroundColor: '#f43f5e', pointStyle: 'triangle', rotation: 180, pointRadius: 8, pointHoverRadius: 10, showLine: false, order: 0 },
            levelLine(lv.poc, 'POC', 'rgba(251, 191, 36, 0.7)'),
            levelLine(lv.pdh, 'PDH', 'rgba(244, 63, 94, 0.5)'),
            levelLine(lv.pdl, 'PDL', 'rgba(16, 185, 129, 0.5)'),
            levelLine(lv.eq_50, '50% EQ', 'rgba(148, 163, 184, 0.45)'),
        ].filter(Boolean);

        const candlestickWicksPlugin = {
            id: 'candlestickWicks',
            afterDatasetsDraw(chart) {
                if (state.chartMode === 'line') return;
                const { ctx: c, scales } = chart;
                const meta = chart.getDatasetMeta(0);
                if (!meta || !meta.data || !scales.y) return;
                c.save();
                c.lineWidth = 1.5;
                ohlcBars.forEach((b, i) => {
                    const elem = meta.data[i];
                    if (!elem) return;
                    const x = elem.x;
                    const yHigh = scales.y.getPixelForValue(b.high);
                    const yLow = scales.y.getPixelForValue(b.low);
                    c.strokeStyle = b.close >= b.open ? '#10b981' : '#f43f5e';
                    c.beginPath();
                    c.moveTo(x, yHigh);
                    c.lineTo(x, yLow);
                    c.stroke();
                });
                c.restore();
            }
        };

        const levelSpecs = [
            { val: lv.vwap, label: 'VWAP', color: '#c084fc' },
            { val: lv.poc, label: 'POC', color: '#fbbf24' },
            { val: lv.pdh, label: 'PDH', color: '#f43f5e' },
            { val: lv.pdl, label: 'PDL', color: '#10b981' },
            { val: lv.eq_50, label: '50% EQ', color: '#94a3b8' },
        ].filter(x => x.val !== null && x.val !== undefined);

        const rightLevelLabelsPlugin = {
            id: 'rightLevelLabels',
            afterDatasetsDraw(chart) {
                const { ctx: c, chartArea, scales } = chart;
                if (!chartArea || !scales.y) return;
                c.save();
                c.font = 'bold 10px ui-monospace, SFMono-Regular, Menlo, monospace';
                c.textBaseline = 'middle';
                c.textAlign = 'left';
                levelSpecs.forEach(sp => {
                    const y = scales.y.getPixelForValue(sp.val);
                    if (y < chartArea.top || y > chartArea.bottom) return;
                    const text = `${sp.label} ${Math.round(sp.val)}`;
                    const w = c.measureText(text).width + 8;
                    const x = chartArea.right + 4;
                    c.fillStyle = 'rgba(15, 23, 42, 0.9)';
                    c.strokeStyle = sp.color;
                    c.lineWidth = 1;
                    c.beginPath();
                    c.roundRect(x, y - 8, w, 16, 4);
                    c.fill();
                    c.stroke();
                    c.fillStyle = sp.color;
                    c.fillText(text, x + 4, y);
                });
                c.restore();
            }
        };

        const minY = allLows.length ? Math.floor(Math.min(...allLows) - markerOffset - 12) : undefined;
        const maxY = allHighs.length ? Math.ceil(Math.max(...allHighs) + markerOffset + 12) : undefined;

        if (state.priceChart) state.priceChart.destroy();
        state.priceChart = new Chart(ctx, {
            type: state.chartMode === 'line' ? 'line' : 'bar',
            data: { labels, datasets },
            plugins: [candlestickWicksPlugin, rightLevelLabelsPlugin],
            options: {
                responsive: true,
                maintainAspectRatio: false,
                layout: { padding: { right: 86 } },
                onClick: (_, els) => {
                    if (els.length > 0) {
                        window.__selectLabBar(els[0].index);
                    }
                },
                plugins: { legend: { labels: { color: '#94a3b8', boxWidth: 10, font: { size: 10 } } } },
                scales: {
                    x: { ticks: { color: '#64748b', maxTicksLimit: 12, font: { size: 10 } }, grid: { color: 'rgba(30,41,59,0.5)' } },
                    y: { min: minY, max: maxY, ticks: { color: '#64748b', font: { size: 10 } }, grid: { color: 'rgba(30,41,59,0.5)' } }
                }
            }
        });
    }

    function renderScrubber() {
        const container = document.getElementById('timeline-scrubber');
        container.innerHTML = state.timeline.map((s, idx) => {
            const isSel = idx === state.selectedIdx;
            const bg = s.signal_action === 'BUY_CE' ? 'bg-emerald-500' :
                       s.signal_action === 'BUY_PE' ? 'bg-rose-500' :
                       s.active_patterns_count > 0 ? 'bg-cyan-500/70' : 'bg-slate-700';
            const showTime = isSel || idx === 0 || idx === state.timeline.length - 1 || s.bar_time.endsWith(':00') || s.bar_time.endsWith(':30');
            return `<button id="scrubber-btn-${idx}" onclick="window.__selectLabBar(${idx})" title="${s.bar_time} | Close ${s.close} | Score ${s.overall_score}% | ${s.signal_action}"
                class="flex flex-col items-center gap-0.5 shrink-0 cursor-pointer group">
                <span class="h-6 w-3.5 rounded-sm ${bg} ${isSel ? 'ring-2 ring-white scale-110' : 'opacity-75 group-hover:opacity-100'} transition"></span>
                <span class="text-[9px] font-mono ${isSel ? 'text-white font-bold' : 'text-slate-500'}">${showTime ? s.bar_time : ''}</span>
            </button>`;
        }).join('');
        const sel = state.timeline[state.selectedIdx];
        document.getElementById('scrubber-hint').textContent = sel ? `Inspecting ${sel.bar_time} · Close ${sel.close} (${sel.overall_score}%)` : '';
        const selBtn = document.getElementById(`scrubber-btn-${state.selectedIdx}`);
        if (selBtn) selBtn.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
    }

    window.__selectLabBar = (idx) => {
        if (!state.timeline.length) return;
        state.selectedIdx = Math.max(0, Math.min(state.timeline.length - 1, idx));
        renderKpis();
        renderPriceChart();
        renderPatternMatrix();
        renderScrubber();
        renderAlertFeed(true);
    };

    function renderProfile() {
        const el = document.getElementById('profile-visualizer');
        const bins = (state.profile?.bins || []).slice().reverse();
        if (!bins.length) {
            el.innerHTML = '<div class="text-slate-500 text-center py-12">No profile bins yet.</div>';
            return;
        }
        const maxVol = Math.max(...bins.map(b => b.volume), 1);
        const maxTpo = Math.max(...bins.map(b => b.tpo_count), 1);
        const maxAbsDelta = Math.max(...bins.map(b => Math.abs(b.delta)), 1);

        el.innerHTML = bins.map(b => {
            const vPct = Math.round((b.volume / maxVol) * 100);
            const tPct = Math.round((b.tpo_count / maxTpo) * 100);
            const dPct = Math.round((Math.abs(b.delta) / maxAbsDelta) * 100);
            const rowRing = b.is_poc ? 'border-amber-400/70 bg-amber-500/10' :
                            b.is_trap ? 'border-rose-500/50 bg-rose-500/10' :
                            b.is_stacked ? 'border-cyan-400/60 bg-cyan-500/10' : 'border-slate-800/60';
            const tag = b.is_poc ? '<span class="text-amber-400 font-bold">POC</span>' :
                        b.is_trap ? '<span class="text-rose-400 font-bold">TRAP</span>' :
                        b.is_stacked ? '<span class="text-cyan-300 font-bold">STACK</span>' :
                        b.is_single_print ? '<span class="text-slate-400">1TPO</span>' : '';
            return `
                <div class="grid grid-cols-12 items-center gap-1.5 px-2 py-1 rounded border ${rowRing}">
                    <div class="col-span-2 font-mono text-slate-300">${b.price}</div>
                    <div class="col-span-3 bg-slate-800 h-2.5 rounded overflow-hidden" title="Vol: ${b.volume}">
                        <div class="h-full bg-orange-400" style="width:${vPct}%"></div>
                    </div>
                    <div class="col-span-3 bg-slate-800 h-2.5 rounded overflow-hidden" title="Delta: ${b.delta}">
                        <div class="h-full ${b.delta >= 0 ? 'bg-emerald-400' : 'bg-purple-400'}" style="width:${dPct}%"></div>
                    </div>
                    <div class="col-span-2 bg-slate-800 h-2.5 rounded overflow-hidden" title="TPO: ${b.tpo_count}">
                        <div class="h-full bg-amber-300" style="width:${tPct}%"></div>
                    </div>
                    <div class="col-span-2 text-right text-[9px]">${tag}</div>
                </div>
            `;
        }).join('');
    }

    function renderPatternMatrix() {
        const snap = state.timeline[state.selectedIdx];
        const container = document.getElementById('pattern-matrix');
        const patterns = snap?.patterns_json || [];
        const activeNonProfile = patterns.filter(p => p.enabled && p.active && p.id !== 'stacked_absorption').sort((a, b) => b.score - a.score);
        const leadPat = activeNonProfile[0] || null;
        const profPat = patterns.find(p => p.id === 'stacked_absorption') || null;

        const renderSpotCard = (title, p, emptyText) => {
            if (!p || !p.active) {
                return `
                    <div class="rounded-xl border border-slate-800 bg-slate-900/95 px-4 py-2.5 flex flex-col justify-between">
                        <div class="flex items-center justify-between">
                            <span class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">${title}</span>
                            <span class="text-[10px] px-2 py-0.5 rounded bg-slate-800 text-slate-400 font-semibold">IDLE</span>
                        </div>
                        <div class="text-base font-bold text-slate-500 my-1">${emptyText}</div>
                        <div class="text-[11px] text-slate-500 truncate">${p?.reason || 'Waiting for setup...'}</div>
                    </div>
                `;
            }
            const isBull = p.direction === 'BULLISH';
            const border = p.solo_triggered ? 'border-emerald-400 bg-emerald-500/10' : 'border-cyan-500/60 bg-cyan-500/5';
            const dirCls = isBull ? 'bg-emerald-500/20 text-emerald-300' : 'bg-rose-500/20 text-rose-300';
            const extraCount = title === 'Active Signal Pattern' && activeNonProfile.length > 1 ? ` (+${activeNonProfile.length - 1} more)` : '';
            return `
                <div class="rounded-xl border px-4 py-2.5 flex flex-col justify-between ${border}">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[10px] font-semibold uppercase tracking-wider text-cyan-300">${title}${extraCount}</span>
                        <span class="text-[10px] font-extrabold px-2 py-0.5 rounded ${dirCls}">${p.direction}</span>
                    </div>
                    <div class="flex items-baseline justify-between gap-2 my-0.5">
                        <span class="text-base font-extrabold text-white truncate">${p.name}</span>
                        <span class="text-xl font-black text-emerald-300 shrink-0">${p.score}%</span>
                    </div>
                    <div class="text-[11px] text-slate-300 truncate" title="${p.reason}">${p.reason}</div>
                </div>
            `;
        };

        container.innerHTML =
            renderSpotCard('Active Signal Pattern', leadPat, 'No Active Pattern') +
            renderSpotCard('Profile + Absorption', profPat, 'No Stacked Absorption');
    }

    function renderAlertFeed(scrollToSelected = false) {
        document.getElementById('alert-min-level-label').textContent = state.settings.min_alert_level;
        document.getElementById('alert-count-badge').textContent = `${state.alerts.length}`;
        const el = document.getElementById('alert-feed');
        if (!state.alerts.length) {
            el.innerHTML = '<div class="text-xs text-slate-500 py-6 text-center">No alerts above minimum level yet.</div>';
            return;
        }
        const selectedTime = state.timeline[state.selectedIdx]?.bar_time || null;

        // Group by alert_time sorted newest first
        const grouped = {};
        const sorted = [...state.alerts].sort((a, b) => (b.alert_time || '').localeCompare(a.alert_time || ''));
        for (const a of sorted) {
            const t = a.alert_time || '--:--';
            if (!grouped[t]) grouped[t] = [];
            grouped[t].push(a);
        }

        el.innerHTML = Object.entries(grouped).map(([time, items]) => {
            const isSelectedRow = selectedTime && time === selectedTime;
            const rowHighlight = isSelectedRow ? 'bg-cyan-500/10 ring-1 ring-inset ring-cyan-400/70 rounded-lg' : 'hover:bg-slate-800/40';
            const eventsHtml = items.map(a => {
                const isBull = a.direction === 'BULLISH';
                const cls = isBull ? 'border-emerald-500/40 bg-emerald-500/5' : 'border-rose-500/40 bg-rose-500/5';
                const tier = a.details_json?.alert_tier || '';
                const badge = tier === 'DIAMOND' ? '<span class="text-[9px] px-1.5 py-0.5 rounded bg-cyan-500/25 text-cyan-200 border border-cyan-400/50 font-bold">💎 DIAMOND</span>' :
                              tier === 'GOLDEN' ? '<span class="text-[9px] px-1.5 py-0.5 rounded bg-amber-500/25 text-amber-200 border border-amber-400/50 font-bold">🥇 GOLDEN</span>' :
                              tier === 'SILVER' ? '<span class="text-[9px] px-1.5 py-0.5 rounded bg-slate-700 text-slate-200 font-bold">🥈 SILVER</span>' :
                              (a.alert_type === 'CONFLUENCE_TRIGGER' ? '<span class="text-[9px] px-1.5 py-0.5 rounded bg-indigo-500/30 text-indigo-200 font-bold">CONFLUENCE</span>' : '');
                return `
                    <div class="rounded-lg border px-3 py-2 text-xs ${cls}">
                        <div class="flex items-center justify-between gap-2 mb-1">
                            <div class="flex items-center gap-1.5">${badge}<span class="text-[10px] px-1.5 py-0.5 rounded bg-slate-800 text-slate-200 font-semibold">${a.score}%</span></div>
                        </div>
                        <div class="font-bold text-[11px] leading-snug ${isBull ? 'text-emerald-300' : 'text-rose-300'}">${a.title}</div>
                        <div class="text-[10px] text-slate-400 mt-1">Entry: ${a.price} | SL: ${a.sl_price ?? '--'} | T1: ${a.t1_price ?? '--'} | T2: ${a.t2_price ?? '--'}</div>
                    </div>
                `;
            }).join('');
            return `
                <div data-alert-time="${time}" onclick="window.__jumpToBarTime('${time}')" class="grid grid-cols-12 gap-3 py-2.5 px-2 items-start cursor-pointer transition ${rowHighlight}">
                    <div class="col-span-2 sm:col-span-1 font-mono text-xs font-bold ${isSelectedRow ? 'text-white' : 'text-cyan-300'} pt-1">${time}</div>
                    <div class="col-span-10 sm:col-span-11 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-2">${eventsHtml}</div>
                </div>
            `;
        }).join('');

        if (scrollToSelected && selectedTime) {
            const targetRow = el.querySelector(`[data-alert-time="${selectedTime}"]`);
            if (targetRow) {
                targetRow.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        }
    }

    window.__jumpToBarTime = (barTime) => {
        const idx = state.timeline.findIndex(s => s.bar_time === barTime);
        if (idx >= 0) {
            window.__selectLabBar(idx);
        }
    };

    function populateSettingsDrawer() {
        const s = state.settings;
        document.getElementById('set-bin-size').value = s.bin_size_pts;
        document.getElementById('set-tpo-mins').value = s.tpo_period_mins;
        document.getElementById('set-chop-buf').value = s.eq_chop_buffer_pts;
        document.getElementById('set-min-overall').value = s.min_overall_score;
        document.getElementById('set-min-alert').value = s.min_alert_level;
        document.getElementById('set-refresh-sec').value = s.auto_refresh_sec;
        document.getElementById('set-sound').checked = !!s.sound_alerts_enabled;
        document.getElementById('set-strict-mode').checked = s.strict_mode !== false;
        document.getElementById('set-min-aligned').value = s.min_aligned_patterns ?? 2;
        document.getElementById('set-cooldown').value = s.signal_cooldown_bars ?? 4;
        document.getElementById('set-req-vwap').checked = s.require_vwap_alignment !== false;
        document.getElementById('set-req-delta').checked = s.require_delta_alignment !== false;
        document.getElementById('set-min-stk').value = s.min_stock_breadth_pct ?? 85;
        document.getElementById('set-min-opt').value = s.min_option_breadth_pct ?? 75;
        document.getElementById('set-max-range').value = s.max_candle_range_pts ?? 45;
        document.getElementById('set-morning-only').checked = s.morning_window_only !== false;
        document.getElementById('set-use-50pb').checked = s.use_50pct_pullback_entry !== false;

        const list = document.getElementById('settings-pattern-list');
        const cfgs = s.pattern_configs || {};
        list.innerHTML = Object.values(cfgs).map(c => `
            <div class="p-3 rounded-xl bg-slate-900 border border-slate-800 space-y-2" data-pat-id="${c.id}">
                <div class="flex items-center justify-between">
                    <span class="font-semibold text-white">${c.name}</span>
                    <input type="checkbox" class="pat-enabled accent-cyan-500" ${c.enabled ? 'checked' : ''} />
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <label class="block"><span class="text-slate-400">Weight</span>
                        <input type="number" class="pat-weight mt-0.5 w-full bg-slate-950 border border-slate-700 rounded px-2 py-1 text-white" value="${c.weight}" />
                    </label>
                    <label class="block"><span class="text-slate-400">Solo Min %</span>
                        <input type="number" class="pat-min mt-0.5 w-full bg-slate-950 border border-slate-700 rounded px-2 py-1 text-white" value="${c.min_individual_score}" />
                    </label>
                    <label class="flex items-center gap-1.5 pt-4 cursor-pointer">
                        <input type="checkbox" class="pat-solo accent-emerald-500" ${c.can_trigger_solo ? 'checked' : ''} />
                        <span class="text-slate-300">Solo Trigger</span>
                    </label>
                </div>
            </div>
        `).join('');
    }

    window.__togglePattern = async (id, enabled) => {
        const cfgs = structuredClone(state.settings.pattern_configs || {});
        if (cfgs[id]) cfgs[id].enabled = enabled;
        await saveSettingsPayload({ pattern_configs: cfgs });
    };

    async function saveSettingsPayload(payload) {
        const res = await fetch('/api/order-flow-lab/settings', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ symbol: state.symbol, ...payload })
        });
        const data = await res.json();
        if (data.success) {
            showEnterpriseToast('Settings Saved', 'Re-evaluating 5m timeline with updated parameters.', 'info');
            await loadAnalysis();
        }
    }

    // Drawer & Button Bindings
    const drawer = document.getElementById('settings-drawer');
    const backdrop = document.getElementById('settings-drawer-backdrop');
    const toggleDrawer = (open) => {
        drawer.classList.toggle('translate-x-full', !open);
        backdrop.classList.toggle('hidden', !open);
    };
    document.getElementById('btn-open-settings').addEventListener('click', () => toggleDrawer(true));
    document.getElementById('btn-close-settings').addEventListener('click', () => toggleDrawer(false));
    backdrop.addEventListener('click', () => toggleDrawer(false));

    document.getElementById('btn-save-settings').addEventListener('click', async () => {
        const pattern_configs = structuredClone(state.settings.pattern_configs || {});
        document.querySelectorAll('#settings-pattern-list > div').forEach(row => {
            const id = row.dataset.patId;
            if (pattern_configs[id]) {
                pattern_configs[id].enabled = row.querySelector('.pat-enabled').checked;
                pattern_configs[id].weight = parseInt(row.querySelector('.pat-weight').value || '10', 10);
                pattern_configs[id].min_individual_score = parseInt(row.querySelector('.pat-min').value || '65', 10);
                pattern_configs[id].can_trigger_solo = row.querySelector('.pat-solo').checked;
            }
        });
        await saveSettingsPayload({
            bin_size_pts: parseInt(document.getElementById('set-bin-size').value, 10),
            tpo_period_mins: parseInt(document.getElementById('set-tpo-mins').value, 10),
            eq_chop_buffer_pts: parseFloat(document.getElementById('set-chop-buf').value),
            min_overall_score: parseInt(document.getElementById('set-min-overall').value, 10),
            min_alert_level: parseInt(document.getElementById('set-min-alert').value, 10),
            auto_refresh_sec: parseInt(document.getElementById('set-refresh-sec').value, 10),
            sound_alerts_enabled: document.getElementById('set-sound').checked,
            strict_mode: document.getElementById('set-strict-mode').checked,
            min_aligned_patterns: parseInt(document.getElementById('set-min-aligned').value, 10),
            signal_cooldown_bars: parseInt(document.getElementById('set-cooldown').value, 10),
            require_vwap_alignment: document.getElementById('set-req-vwap').checked,
            require_delta_alignment: document.getElementById('set-req-delta').checked,
            min_stock_breadth_pct: parseInt(document.getElementById('set-min-stk').value, 10),
            min_option_breadth_pct: parseInt(document.getElementById('set-min-opt').value, 10),
            max_candle_range_pts: parseInt(document.getElementById('set-max-range').value, 10),
            morning_window_only: document.getElementById('set-morning-only').checked,
            use_50pct_pullback_entry: document.getElementById('set-use-50pb').checked,
            pattern_configs
        });
        toggleDrawer(false);
    });

    document.querySelectorAll('.chart-mode-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            state.chartMode = btn.dataset.chartMode;
            localStorage.setItem('ofl_chart_mode', state.chartMode);
            renderPriceChart();
        });
    });

    const alertWidget = document.getElementById('floating-alert-widget');
    const alertHeader = document.getElementById('floating-alert-header');
    const alertFeed = document.getElementById('alert-feed');
    const btnExpandAlerts = document.getElementById('btn-expand-alerts-widget');
    let alertsExpanded = false;

    document.getElementById('btn-toggle-alerts-widget').addEventListener('click', () => {
        alertWidget.classList.toggle('hidden');
        alertWidget.classList.toggle('flex');
    });
    document.getElementById('btn-close-alerts-widget').addEventListener('click', () => {
        alertWidget.classList.add('hidden');
        alertWidget.classList.remove('flex');
    });
    btnExpandAlerts.addEventListener('click', (e) => {
        e.stopPropagation();
        alertsExpanded = !alertsExpanded;
        if (alertsExpanded) {
            alertWidget.style.width = '92vw';
            alertWidget.style.height = '72vh';
            alertWidget.style.left = '4vw';
            alertWidget.style.top = '14vh';
            alertWidget.style.bottom = 'auto';
            alertFeed.classList.remove('max-h-72');
            btnExpandAlerts.innerHTML = '&#x2921; Restore';
        } else {
            alertWidget.style.width = '';
            alertWidget.style.height = '';
            alertWidget.style.left = '1rem';
            alertWidget.style.top = 'auto';
            alertWidget.style.bottom = '1rem';
            alertFeed.classList.add('max-h-72');
            btnExpandAlerts.innerHTML = '&#x2922; Expand';
        }
    });

    // Drag-to-move for Floating Alert Log Widget
    let dragState = null;
    alertHeader.addEventListener('mousedown', (e) => {
        if (e.target.closest('button')) return;
        const rect = alertWidget.getBoundingClientRect();
        dragState = { dx: e.clientX - rect.left, dy: e.clientY - rect.top };
        alertWidget.style.bottom = 'auto';
        alertWidget.style.left = `${rect.left}px`;
        alertWidget.style.top = `${rect.top}px`;
    });
    document.addEventListener('mousemove', (e) => {
        if (!dragState) return;
        const x = Math.max(8, Math.min(window.innerWidth - 180, e.clientX - dragState.dx));
        const y = Math.max(8, Math.min(window.innerHeight - 80, e.clientY - dragState.dy));
        alertWidget.style.left = `${x}px`;
        alertWidget.style.top = `${y}px`;
    });
    document.addEventListener('mouseup', () => { dragState = null; });

    document.getElementById('btn-run-analyze').addEventListener('click', () => loadAnalysis(true));
    document.getElementById('btn-replay-alarm').addEventListener('click', () => {
        const target = state.alerts.find(a => a.details_json?.alert_tier === 'DIAMOND' || a.details_json?.alert_tier === 'GOLDEN') || state.alerts[0];
        if (target) openCriticalSignalModal(target);
        else showEnterpriseToast('No Alerts', 'No alerts found on this date to replay.', 'warn');
    });
    document.getElementById('cm-btn-close').addEventListener('click', closeCriticalSignalModal);
    document.getElementById('cm-btn-mute').addEventListener('click', stopAlarmLoop);
    document.getElementById('cm-btn-ack').addEventListener('click', async () => {
        const al = state.activeModalAlert;
        closeCriticalSignalModal();
        if (al?.id) {
            await fetch(`/api/order-flow-lab/alerts/${al.id}/ack`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf }
            });
            al.acknowledged_at = new Date().toISOString();
        }
    });
    document.getElementById('lab-symbol').addEventListener('change', () => { state.isInitialLoad = true; state.seenAlertKeys.clear(); loadAnalysis(true); });
    document.getElementById('lab-date').addEventListener('change', () => { state.isInitialLoad = true; state.seenAlertKeys.clear(); loadAnalysis(true); });
    document.getElementById('btn-prev-bar').addEventListener('click', () => window.__selectLabBar(state.selectedIdx - 1));
    document.getElementById('btn-next-bar').addEventListener('click', () => window.__selectLabBar(state.selectedIdx + 1));
    document.addEventListener('keydown', (e) => {
        if (['INPUT', 'SELECT', 'TEXTAREA'].includes(document.activeElement?.tagName)) return;
        if (e.key === 'ArrowLeft') window.__selectLabBar(state.selectedIdx - 1);
        if (e.key === 'ArrowRight') window.__selectLabBar(state.selectedIdx + 1);
    });

    document.getElementById('btn-auto-refresh').addEventListener('click', () => {
        state.autoRefresh = !state.autoRefresh;
        document.getElementById('auto-refresh-label').textContent = state.autoRefresh ? 'ON' : 'OFF';
        setupAutoRefresh();
    });

    function setupAutoRefresh() {
        if (state.timer) clearInterval(state.timer);
        if (state.autoRefresh) {
            const ms = Math.max(5000, (state.settings.auto_refresh_sec || 15) * 1000);
            state.timer = setInterval(loadAnalysis, ms);
        }
    }

    loadAnalysis();
    setupAutoRefresh();
})();
</script>
@endpush
