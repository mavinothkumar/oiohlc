@extends('layouts.app')

@section('title', 'Volume & Delta Profile | Live Order Flow')

@push('styles')
    <style>
        body {
            background-color: #050b08 !important;
            color: #e5e7eb;
        }
        header {
            padding: 0.45rem 1rem !important;
        }
        main {
            padding: 0.25rem !important;
        }
        .vdp-stage {
            background:
                radial-gradient(ellipse 65% 55% at 38% 18%, rgba(16, 185, 129, 0.14), transparent 68%),
                linear-gradient(180deg, #07140d 0%, #040a07 100%);
            border: 1px solid rgba(52, 211, 153, 0.18);
        }
        .vdp-pill-active {
            background: rgba(16, 185, 129, 0.22);
            border-color: rgba(52, 211, 153, 0.7);
            color: #ecfdf5;
        }
    </style>
@endpush

@section('content')
<div class="w-full px-1.5 py-1 space-y-2">

    {{-- Top Compact Control Bar --}}
    <div class="flex flex-wrap items-center justify-between gap-2 bg-[#0b130f] border border-emerald-900/50 rounded-lg px-3 py-2 shadow-lg">
        <div class="flex flex-wrap items-center gap-2">
            <div class="flex items-center gap-2 pr-2 border-r border-emerald-900/60">
                <span class="inline-flex items-center justify-center w-7 h-7 rounded-md bg-emerald-500/15 border border-emerald-400/40 text-emerald-300 text-xs font-black">VD</span>
                <div>
                    <div class="text-xs font-black tracking-wide text-white leading-tight">VOLUME &amp; DELTA PROFILE</div>
                    <div class="text-[10px] text-emerald-300/70 font-mono leading-tight">LEVEL (Volume) + SIDE (Delta) &bull; Absorption Engine</div>
                </div>
            </div>

            <select id="vdp-symbol" class="bg-[#060d09] border border-emerald-900/70 rounded px-2 py-1 text-xs font-mono font-bold text-emerald-200 focus:outline-none focus:border-emerald-400">
                <option value="NIFTY" {{ $selectedSymbol === 'NIFTY' ? 'selected' : '' }}>NIFTY</option>
                <option value="BANKNIFTY" {{ $selectedSymbol === 'BANKNIFTY' ? 'selected' : '' }}>BANKNIFTY</option>
            </select>

            <select id="vdp-date" class="bg-[#060d09] border border-emerald-900/70 rounded px-2 py-1 text-xs font-mono font-bold text-sky-300 focus:outline-none focus:border-emerald-400">
                @foreach($availableDates as $d)
                    <option value="{{ $d }}" {{ $d === $selectedDate ? 'selected' : '' }}>{{ $d }}</option>
                @endforeach
            </select>

            <div class="flex items-center bg-[#060d09] border border-emerald-900/70 rounded p-0.5 text-[11px] font-mono">
                <button type="button" data-tf="1m" class="vdp-tf-btn px-2 py-0.5 rounded border border-transparent text-slate-400 hover:text-white font-bold cursor-pointer">1m</button>
                <button type="button" data-tf="3m" class="vdp-tf-btn px-2 py-0.5 rounded border border-transparent text-slate-400 hover:text-white font-bold cursor-pointer">3m</button>
                <button type="button" data-tf="5m" class="vdp-tf-btn vdp-pill-active px-2 py-0.5 rounded border border-transparent font-bold cursor-pointer">5m</button>
                <button type="button" data-tf="15m" class="vdp-tf-btn px-2 py-0.5 rounded border border-transparent text-slate-400 hover:text-white font-bold cursor-pointer">15m</button>
            </div>

            <label class="flex items-center gap-1 text-[11px] font-mono text-slate-400">
                Step
                <select id="vdp-step" class="bg-[#060d09] border border-emerald-900/70 rounded px-1.5 py-1 text-xs font-mono font-bold text-amber-300 focus:outline-none">
                    @foreach([2, 5, 10, 20, 25] as $st)
                        <option value="{{ $st }}" {{ (int)$defaultStep === $st ? 'selected' : '' }}>{{ $st }}</option>
                    @endforeach
                </select>
            </label>

            <label class="flex items-center gap-1 text-[11px] font-mono text-slate-400">
                Window
                <select id="vdp-window" class="bg-[#060d09] border border-emerald-900/70 rounded px-1.5 py-1 text-xs font-mono font-bold text-slate-200 focus:outline-none">
                    <option value="all" selected>Full Day</option>
                    <option value="30">Last 30m</option>
                    <option value="60">Last 60m</option>
                    <option value="90">Last 90m</option>
                    <option value="120">Last 120m</option>
                </select>
            </label>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <label class="flex items-center gap-1 text-[11px] font-mono text-slate-400">
                Auto
                <select id="vdp-refresh-interval" class="bg-[#060d09] border border-emerald-900/70 rounded px-1.5 py-1 text-xs font-mono font-bold text-emerald-300 focus:outline-none">
                    <option value="5000">5s</option>
                    <option value="15000" selected>15s</option>
                    <option value="30000">30s</option>
                    <option value="60000">1m</option>
                    <option value="0">Off</option>
                </select>
            </label>

            <div class="relative">
                <button id="vdp-overlays-btn" type="button" class="px-2.5 py-1 rounded bg-cyan-950/80 hover:bg-cyan-900 border border-cyan-500/50 text-cyan-200 text-xs font-bold cursor-pointer transition">
                    ⚙ Overlays ▾
                </button>
                <div id="vdp-overlays-menu" class="hidden absolute right-0 mt-1.5 w-72 bg-[#0b1510] border border-emerald-700/70 rounded-xl shadow-2xl p-3 z-40 text-xs font-mono space-y-2">
                    <div class="flex items-center justify-between border-b border-emerald-900/60 pb-1.5">
                        <span class="font-black text-white uppercase tracking-wider text-[11px]">Chart &amp; Data Overlays</span>
                        <div class="flex gap-1.5">
                            <button id="ov-all-on" type="button" class="text-[10px] text-emerald-300 hover:underline font-bold cursor-pointer">All</button>
                            <span class="text-slate-600">|</span>
                            <button id="ov-all-off" type="button" class="text-[10px] text-slate-400 hover:underline font-bold cursor-pointer">None</button>
                        </div>
                    </div>
                    <label class="flex items-center justify-between gap-2 cursor-pointer hover:bg-emerald-950/40 px-1.5 py-1 rounded">
                        <span class="text-slate-200">1. CVD Sub-Chart</span>
                        <input type="checkbox" data-ov="cvd" class="vdp-ov-chk accent-emerald-400 w-3.5 h-3.5" checked>
                    </label>
                    <label class="flex items-center justify-between gap-2 cursor-pointer hover:bg-emerald-950/40 px-1.5 py-1 rounded">
                        <span class="text-slate-200">2. Value Area (VAH/VAL/POC)</span>
                        <input type="checkbox" data-ov="valueArea" class="vdp-ov-chk accent-emerald-400 w-3.5 h-3.5" checked>
                    </label>
                    <label class="flex items-center justify-between gap-2 cursor-pointer hover:bg-emerald-950/40 px-1.5 py-1 rounded">
                        <span class="text-slate-200">3. Prev Day (PD-POC/H/L)</span>
                        <input type="checkbox" data-ov="prevDay" class="vdp-ov-chk accent-emerald-400 w-3.5 h-3.5" checked>
                    </label>
                    <label class="flex items-center justify-between gap-2 cursor-pointer hover:bg-emerald-950/40 px-1.5 py-1 rounded">
                        <span class="text-slate-200">4. LVN Fast-Move Gaps</span>
                        <input type="checkbox" data-ov="lvns" class="vdp-ov-chk accent-emerald-400 w-3.5 h-3.5" checked>
                    </label>
                    <label class="flex items-center justify-between gap-2 cursor-pointer hover:bg-emerald-950/40 px-1.5 py-1 rounded">
                        <span class="text-slate-200">5. DOM 30 (Iceberg/Spoof)</span>
                        <input type="checkbox" data-ov="dom" class="vdp-ov-chk accent-emerald-400 w-3.5 h-3.5" checked>
                    </label>
                    <label class="flex items-center justify-between gap-2 cursor-pointer hover:bg-emerald-950/40 px-1.5 py-1 rounded">
                        <span class="text-slate-200">6. Per-Candle Delta Strip</span>
                        <input type="checkbox" data-ov="candleDelta" class="vdp-ov-chk accent-emerald-400 w-3.5 h-3.5" checked>
                    </label>
                    <label class="flex items-center justify-between gap-2 cursor-pointer hover:bg-emerald-950/40 px-1.5 py-1 rounded">
                        <span class="text-slate-200">7. A+ Outcome Tracker</span>
                        <input type="checkbox" data-ov="outcomes" class="vdp-ov-chk accent-emerald-400 w-3.5 h-3.5" checked>
                    </label>
                    <label class="flex items-center justify-between gap-2 cursor-pointer hover:bg-emerald-950/40 px-1.5 py-1 rounded">
                        <span class="text-slate-200">8. Absorptions (◆)</span>
                        <input type="checkbox" data-ov="absorptions" class="vdp-ov-chk accent-emerald-400 w-3.5 h-3.5" checked>
                    </label>
                    <label class="flex items-center justify-between gap-2 cursor-pointer hover:bg-emerald-950/40 px-1.5 py-1 rounded">
                        <span class="text-slate-200">9. Exhaustions (E)</span>
                        <input type="checkbox" data-ov="exhaustions" class="vdp-ov-chk accent-emerald-400 w-3.5 h-3.5" checked>
                    </label>
                    <label class="flex items-center justify-between gap-2 cursor-pointer hover:bg-emerald-950/40 px-1.5 py-1 rounded">
                        <span class="text-slate-200">10. Big Trade Bubbles (○)</span>
                        <input type="checkbox" data-ov="bubbles" class="vdp-ov-chk accent-emerald-400 w-3.5 h-3.5" checked>
                    </label>
                    <label class="flex items-center justify-between gap-2 cursor-pointer hover:bg-emerald-950/40 px-1.5 py-1 rounded">
                        <span class="text-cyan-200 font-bold">11. Limit Absorption (◎)</span>
                        <input type="checkbox" data-ov="limitAbs" class="vdp-ov-chk accent-cyan-400 w-3.5 h-3.5" checked>
                    </label>
                </div>
            </div>

            <button id="vdp-backtest-btn" type="button" class="px-2.5 py-1 rounded bg-indigo-950/80 hover:bg-indigo-900 border border-indigo-400/60 text-indigo-200 text-xs font-bold cursor-pointer transition" title="Toggle step-by-step 5m Backtest Replay (Keys: ← / → / Space)">
                🧪 Backtest
            </button>

            <button id="vdp-alert-toggle" type="button" class="px-2.5 py-1 rounded bg-amber-500/20 hover:bg-amber-500/30 border border-amber-400/60 text-amber-200 text-xs font-bold cursor-pointer transition" title="Play sound & highlight when a new A+ High-Quality 5m setup appears">
                🔔 Alert: ON
            </button>

            <button id="vdp-refresh-btn" type="button" class="px-2.5 py-1 rounded bg-emerald-600/20 hover:bg-emerald-600/35 border border-emerald-500/50 text-emerald-200 text-xs font-bold cursor-pointer transition">
                ↻ Refresh
            </button>

            <a href="{{ route('nifty.multi.timeframe.monitor.v2') }}" class="px-2.5 py-1 rounded bg-slate-800/80 hover:bg-slate-700 border border-slate-600/70 text-slate-200 text-xs font-bold transition">
                ← MTF v2
            </a>
        </div>
    </div>

    {{-- Backtest Step-by-Step Replay Control Bar (visible when Backtest mode is ON) --}}
    <div id="vdp-replay-bar" class="hidden flex flex-wrap items-center justify-between gap-2 bg-[#0d1020] border border-indigo-500/60 rounded-lg px-3 py-2 shadow-lg text-xs font-mono">
        <div class="flex flex-wrap items-center gap-1.5">
            <span class="px-2 py-0.5 rounded bg-indigo-500/25 border border-indigo-400/60 text-indigo-200 font-black tracking-wide">REPLAY MODE</span>
            <button id="rp-start" type="button" class="px-2 py-1 rounded bg-slate-900 hover:bg-slate-800 border border-slate-700 text-slate-200 font-bold cursor-pointer" title="Jump to start">⏮ Start</button>
            <button id="rp-prev" type="button" class="px-2 py-1 rounded bg-slate-900 hover:bg-slate-800 border border-slate-700 text-slate-200 font-bold cursor-pointer" title="Previous 5m bar [Left Arrow]">◀ -5m</button>
            <span id="rp-counter" class="px-2.5 py-1 rounded bg-black/40 border border-indigo-500/40 text-indigo-200 font-black">--:-- (0 / 0)</span>
            <button id="rp-next" type="button" class="px-2.5 py-1 rounded bg-indigo-600 hover:bg-indigo-500 border border-indigo-400 text-white font-black cursor-pointer" title="Next 5m bar [Right Arrow]">▶ +5m</button>
            <button id="rp-play" type="button" class="px-2.5 py-1 rounded bg-emerald-700/80 hover:bg-emerald-600 border border-emerald-400/60 text-white font-bold cursor-pointer" title="Auto-play step by step [Space]">▶ Play</button>
            <select id="rp-speed" class="bg-slate-900 border border-slate-700 rounded px-1.5 py-1 text-[11px] font-bold text-slate-200 focus:outline-none">
                <option value="700">0.7s</option>
                <option value="1200" selected>1.2s</option>
                <option value="2500">2.5s</option>
            </select>
            <button id="rp-end" type="button" class="px-2 py-1 rounded bg-slate-900 hover:bg-slate-800 border border-slate-700 text-slate-200 font-bold cursor-pointer" title="Jump to latest bar">⏭ End</button>
        </div>
        <div class="flex items-center gap-2 flex-1 min-w-[200px] max-w-md">
            <input id="rp-slider" type="range" min="0" max="0" value="0" class="w-full accent-indigo-400 cursor-pointer" title="Scrub to any 5-minute slot">
            <button id="rp-exit" type="button" class="px-2 py-1 rounded bg-rose-950/80 hover:bg-rose-900 border border-rose-500/50 text-rose-200 text-[11px] font-bold cursor-pointer whitespace-nowrap">Exit Replay</button>
        </div>
    </div>

    {{-- Live KPI Strip --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-8 gap-1.5 text-xs font-mono">
        <div class="bg-[#0b130f] border border-emerald-900/40 rounded px-2.5 py-1.5">
            <div class="text-[10px] text-slate-400 uppercase">LTP / Change</div>
            <div class="flex items-baseline gap-1.5">
                <span id="kpi-ltp" class="text-sm font-black text-white">--</span>
                <span id="kpi-chg" class="text-[11px] font-bold text-slate-400">--</span>
            </div>
        </div>
        <div class="bg-[#0b130f] border border-emerald-900/40 rounded px-2.5 py-1.5">
            <div class="text-[10px] text-slate-400 uppercase">Total Volume</div>
            <div id="kpi-vol" class="text-sm font-black text-slate-100">--</div>
        </div>
        <div class="bg-[#0b130f] border border-emerald-900/40 rounded px-2.5 py-1.5">
            <div class="text-[10px] text-slate-400 uppercase">Buy (Ask)</div>
            <div id="kpi-buy" class="text-sm font-black text-emerald-400">--</div>
        </div>
        <div class="bg-[#0b130f] border border-emerald-900/40 rounded px-2.5 py-1.5">
            <div class="text-[10px] text-slate-400 uppercase">Sell (Bid)</div>
            <div id="kpi-sell" class="text-sm font-black text-rose-400">--</div>
        </div>
        <div class="bg-[#0b130f] border border-emerald-900/40 rounded px-2.5 py-1.5">
            <div class="text-[10px] text-slate-400 uppercase">Net Delta</div>
            <div id="kpi-delta" class="text-sm font-black text-white">--</div>
        </div>
        <div class="bg-[#0b130f] border border-emerald-900/40 rounded px-2.5 py-1.5">
            <div class="text-[10px] text-slate-400 uppercase">Session POC</div>
            <div id="kpi-poc" class="text-sm font-black text-amber-400">--</div>
        </div>
        <div class="bg-[#0b130f] border border-emerald-900/40 rounded px-2.5 py-1.5" title="Futures Open Interest & Buildup (captured live by daemon from mff.oi)">
            <div class="text-[10px] text-slate-400 uppercase">Fut OI / Buildup</div>
            <div id="kpi-oi" class="text-xs font-black text-slate-300">--</div>
            <div id="kpi-buildup" class="text-[9px] font-bold text-slate-500 uppercase leading-tight">Next session</div>
        </div>
        <div class="bg-[#0b130f] border border-emerald-900/40 rounded px-2.5 py-1.5">
            <div class="text-[10px] text-slate-400 uppercase">Feed Status</div>
            <div class="flex items-center gap-1.5">
                <span id="kpi-dot" class="inline-block w-2 h-2 rounded-full bg-emerald-400"></span>
                <span id="kpi-updated" class="text-xs font-bold text-emerald-300">Loading…</span>
            </div>
        </div>
    </div>

    {{-- Main Aligned Canvas: Candles | Volume Profile | Delta Profile | Price Axis --}}
    <div id="vdp-stage" class="vdp-stage rounded-xl overflow-hidden shadow-2xl relative flex flex-col">
        <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-1.5 border-b border-emerald-900/40 bg-black/25 shrink-0">
            <div class="flex items-center gap-2 text-[11px] font-mono">
                <span id="chart-title" class="text-emerald-200/90 font-bold uppercase tracking-wider">NIFTY &bull; 1 MIN &bull; LIVE</span>
                <span id="chart-instrument" class="text-slate-400"></span>
            </div>
            <div class="flex items-center gap-3 text-[10px] font-mono flex-wrap">
                <span class="inline-flex items-center gap-1 text-amber-300"><span class="w-2.5 h-2.5 rounded-sm bg-amber-500/70 inline-block"></span> HVN</span>
                <span class="inline-flex items-center gap-1 text-sky-300"><span class="w-2.5 h-0.5 bg-sky-400 inline-block"></span> VA (70%)</span>
                <span class="inline-flex items-center gap-1 text-purple-300"><span class="w-2.5 h-0.5 bg-purple-400 inline-block"></span> PD</span>
                <span class="inline-flex items-center gap-1 text-cyan-300">● Ice</span>
                <span class="inline-flex items-center gap-1 text-fuchsia-300">▲ Spf</span>
                <span class="inline-flex items-center gap-1 text-amber-300">◆ Abs</span>
                <span class="inline-flex items-center gap-1 text-orange-300">E Exh</span>
                <span class="inline-flex items-center gap-1 text-emerald-300">○ Bubble</span>
                <span class="inline-flex items-center gap-1 text-cyan-200 font-bold">◎ LimAbs</span>
                <span class="inline-flex items-center gap-1 text-emerald-400"><span class="w-2.5 h-2.5 rounded-sm bg-emerald-500 inline-block"></span> +Δ</span>
                <span class="inline-flex items-center gap-1 text-rose-400"><span class="w-2.5 h-2.5 rounded-sm bg-rose-500 inline-block"></span> -Δ</span>
                <button id="vdp-fullscreen-btn" type="button" class="px-2 py-0.5 rounded bg-slate-800/90 hover:bg-slate-700 border border-slate-600/80 text-white font-bold cursor-pointer transition" title="Toggle Fullscreen Chart (Esc to exit)">
                    ⛶ Fullscreen
                </button>
            </div>
        </div>

        <div id="vdp-canvas-wrap" class="relative w-full flex-1" style="height: 620px;">
            <canvas id="vdp-canvas" class="w-full h-full block cursor-crosshair"></canvas>

            {{-- Floating Hover Tooltip (Candle + Markers + Price Level Details) --}}
            <div id="vdp-tooltip" class="hidden pointer-events-none absolute z-30 w-[300px] bg-[#06110b]/95 border border-emerald-500/60 rounded-lg px-3 py-2 text-[11px] font-mono shadow-2xl backdrop-blur space-y-1.5">
                <div id="tt-candle-sec" class="hidden space-y-0.5 pb-1.5 border-b border-emerald-900/60">
                    <div class="flex items-center justify-between gap-2">
                        <span id="tt-time" class="font-black text-sky-300"></span>
                        <span id="tt-cdelta" class="font-bold text-[10px]"></span>
                    </div>
                    <div id="tt-ohlc" class="text-[10px] text-slate-300"></div>
                    <div id="tt-cvol" class="text-[10px] text-slate-400"></div>
                </div>
                <div id="tt-markers" class="hidden space-y-1 pb-1.5 border-b border-emerald-900/60"></div>
                <div class="space-y-0.5">
                    <div id="tt-price" class="font-black text-white"></div>
                    <div id="tt-vol" class="text-slate-300"></div>
                    <div id="tt-split" class="text-slate-300"></div>
                    <div id="tt-delta" class="font-bold"></div>
                </div>
            </div>

            {{-- Empty / Error State Overlay --}}
            <div id="vdp-empty" class="hidden absolute inset-0 flex items-center justify-center bg-[#050d09]/85 z-10">
                <div class="text-center max-w-md px-6 py-5 rounded-xl bg-[#0b1610] border border-emerald-800/60 shadow-2xl">
                    <div class="text-amber-300 text-sm font-black mb-1">No Traded Volume Prints Found</div>
                    <div id="vdp-empty-msg" class="text-xs text-slate-300 font-mono leading-relaxed">Select a date that has tick-level order flow prints in order_flow_traded_volumes.</div>
                </div>
            </div>
        </div>

        {{-- Latest 5-Minute Live Commentary & Dynamic Command Ribbon (stays visible in Fullscreen) --}}
        <div id="vdp-signal-bar" class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 border-t border-emerald-900/50 bg-[#07100c]/95 text-xs font-mono shrink-0">
            <div class="flex flex-wrap items-center gap-2 min-w-0">
                <span id="sig-slot" class="px-1.5 py-0.5 rounded bg-sky-500/15 border border-sky-400/50 text-sky-300 font-bold text-[10px] shrink-0">--:--</span>
                <span id="sig-quality" class="px-1.5 py-0.5 rounded bg-slate-800 border border-slate-600 text-slate-300 font-black text-[10px] shrink-0">--</span>
                <span id="sig-badge" class="px-2 py-0.5 rounded bg-amber-500/20 border border-amber-400/60 text-amber-300 font-black tracking-wide text-[10px] shrink-0">WAITING</span>
                <span id="sig-metrics" class="text-[11px] font-bold text-white shrink-0"></span>
                <span id="sig-detail" class="text-slate-200 text-[11px] truncate max-w-[650px]">Awaiting latest 5-minute commentary…</span>
            </div>
            <div id="sig-outcome" class="text-[10px] font-bold text-slate-400 shrink-0"></div>
        </div>

        {{-- Floating Pop-up Alert Toast (inside stage so it ALWAYS renders ABOVE Fullscreen view!) --}}
        <div id="vdp-toast" class="hidden fixed bottom-14 right-4 z-[9999] w-[370px] max-w-[calc(100vw-2rem)] rounded-xl border-2 border-amber-400 bg-[#0b130f]/95 shadow-2xl backdrop-blur p-3.5 font-mono transition-all">
            <div class="flex items-start justify-between gap-2">
                <div class="flex items-center gap-2">
                    <span id="toast-badge" class="px-2 py-0.5 rounded bg-amber-400 text-black text-[10px] font-black tracking-wider">★ A+ SETUP</span>
                    <span id="toast-time" class="text-[11px] font-bold text-sky-300"></span>
                </div>
                <button id="toast-close" type="button" class="text-slate-400 hover:text-white text-xs font-bold cursor-pointer">✕</button>
            </div>
            <div id="toast-title" class="mt-2 text-sm font-black text-white"></div>
            <div id="toast-comment" class="mt-1 text-[11px] text-slate-300 leading-snug"></div>
            <div id="toast-reasons" class="mt-2 flex flex-wrap gap-1"></div>
        </div>
    </div>

    {{-- 3-Box Enterprise Live Story: PAST | CURRENT | FUTURE (90% Detail | 10% Direction Meter Rail) --}}
    <div id="vdp-story-grid" class="hidden grid grid-cols-1 lg:grid-cols-3 gap-2 font-mono text-xs">
        <div id="story-past-card" class="flex items-stretch overflow-hidden bg-[#0b130f] border border-slate-700/70 rounded-xl shadow-lg">
            <div class="flex-1 min-w-0 p-3 flex flex-col justify-between gap-1.5">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[10.5px] font-black uppercase tracking-wider text-slate-300">⏪ PAST &bull; What Happened</span>
                    <span id="story-past-pill" class="px-1.5 py-0.5 rounded bg-slate-800 border border-slate-600 text-slate-200 text-[9px] font-black">--</span>
                </div>
                <div id="story-past-text" class="text-[11px] text-slate-200 leading-relaxed">--</div>
                <div id="story-shift-chips" class="flex flex-wrap gap-1 pt-0.5"></div>
                <div class="flex items-center gap-2.5 pt-0.5">
                    <div class="flex-1 h-2 bg-slate-800/90 rounded-full overflow-hidden">
                        <div id="story-past-meter" class="h-full bg-slate-500 transition-all duration-300" style="width: 50%;"></div>
                    </div>
                    <span id="story-past-pct" class="text-xl font-black font-mono tabular-nums leading-none text-slate-200 min-w-[3.5rem] text-right shrink-0">--%</span>
                </div>
            </div>
            <div id="story-past-arrow" class="w-12 shrink-0 flex flex-col items-center justify-center border-l border-slate-700/60 bg-slate-900/70 text-slate-300 font-black select-none"></div>
        </div>

        <div id="story-cur-card" class="flex items-stretch overflow-hidden bg-[#0b130f] border border-amber-500/50 rounded-xl shadow-lg">
            <div class="flex-1 min-w-0 p-3 flex flex-col justify-between gap-1.5">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[10.5px] font-black uppercase tracking-wider text-amber-300">● CURRENT &bull; What Is Happening</span>
                    <span id="story-cur-pill" class="px-1.5 py-0.5 rounded bg-amber-500/20 border border-amber-400/60 text-amber-200 text-[9px] font-black">--</span>
                </div>
                <div id="story-cur-text" class="text-[11px] text-slate-100 leading-relaxed">--</div>
                <div class="flex items-center gap-2.5 pt-0.5">
                    <div class="flex-1 h-2 bg-slate-800/90 rounded-full overflow-hidden">
                        <div id="story-cur-meter" class="h-full bg-amber-400 transition-all duration-300" style="width: 50%;"></div>
                    </div>
                    <span id="story-cur-pct" class="text-xl font-black font-mono tabular-nums leading-none text-amber-300 min-w-[3.5rem] text-right shrink-0">--%</span>
                </div>
            </div>
            <div id="story-cur-arrow" class="w-12 shrink-0 flex flex-col items-center justify-center border-l border-amber-500/35 bg-amber-950/35 text-amber-300 font-black select-none"></div>
        </div>

        <div id="story-fut-card" class="flex items-stretch overflow-hidden bg-[#0b130f] border border-emerald-500/45 rounded-xl shadow-lg">
            <div class="flex-1 min-w-0 p-3 flex flex-col justify-between gap-1.5">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[10.5px] font-black uppercase tracking-wider text-emerald-300">⏩ FUTURE &bull; What May Happen</span>
                    <span id="story-fut-pill" class="px-1.5 py-0.5 rounded bg-emerald-500/15 border border-emerald-400/50 text-emerald-200 text-[9px] font-black">--</span>
                </div>
                <div class="text-[11px] text-emerald-300 leading-snug" id="story-fut-bull">--</div>
                <div class="text-[11px] text-rose-300 leading-snug" id="story-fut-bear">--</div>
                <div class="flex items-center gap-2.5 pt-0.5">
                    <div class="flex-1 h-2 bg-slate-800/90 rounded-full overflow-hidden">
                        <div id="story-fut-meter" class="h-full bg-emerald-400 transition-all duration-300" style="width: 50%;"></div>
                    </div>
                    <span id="story-fut-pct" class="text-xl font-black font-mono tabular-nums leading-none text-emerald-300 min-w-[3.5rem] text-right shrink-0">--%</span>
                </div>
            </div>
            <div id="story-fut-arrow" class="w-12 shrink-0 flex flex-col items-center justify-center border-l border-emerald-500/35 bg-emerald-950/35 text-emerald-300 font-black select-none"></div>
        </div>
    </div>

    {{-- A+ Backtest Outcome Tracker Strip (toggleable via Overlays -> #7) --}}
    <div id="vdp-outcome-strip" class="hidden grid grid-cols-2 sm:grid-cols-6 gap-1.5 text-xs font-mono">
        <div class="bg-[#0b130f] border border-amber-500/40 rounded px-2.5 py-1.5">
            <div class="text-[10px] text-amber-300/80 uppercase">A+ Setups</div>
            <div id="out-total" class="text-sm font-black text-white">0</div>
        </div>
        <div class="bg-[#0b130f] border border-emerald-700/50 rounded px-2.5 py-1.5">
            <div class="text-[10px] text-emerald-300/80 uppercase">Wins (30m)</div>
            <div id="out-wins" class="text-sm font-black text-emerald-400">0</div>
        </div>
        <div class="bg-[#0b130f] border border-rose-700/50 rounded px-2.5 py-1.5">
            <div class="text-[10px] text-rose-300/80 uppercase">Losses (30m)</div>
            <div id="out-losses" class="text-sm font-black text-rose-400">0</div>
        </div>
        <div class="bg-[#0b130f] border border-sky-700/50 rounded px-2.5 py-1.5">
            <div class="text-[10px] text-sky-300/80 uppercase">Win Rate</div>
            <div id="out-winrate" class="text-sm font-black text-sky-300">0%</div>
        </div>
        <div class="bg-[#0b130f] border border-emerald-800/50 rounded px-2.5 py-1.5">
            <div class="text-[10px] text-slate-400 uppercase">Avg MFE (+)</div>
            <div id="out-mfe" class="text-sm font-black text-emerald-300">+0.0</div>
        </div>
        <div class="bg-[#0b130f] border border-rose-800/50 rounded px-2.5 py-1.5">
            <div class="text-[10px] text-slate-400 uppercase">Avg MAE (-)</div>
            <div id="out-mae" class="text-sm font-black text-rose-300">0.0</div>
        </div>
    </div>

    {{-- Below Chart: Dynamic 5-Minute Commentary & Commands Stream --}}
    <div class="bg-[#0b130f] border border-emerald-900/50 rounded-xl overflow-hidden shadow-xl">
        <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 border-b border-emerald-900/40 bg-[#08100c]">
            <div class="flex items-center gap-2">
                <span class="text-xs font-black text-white tracking-wide uppercase">5-Minute Live Commentary &amp; Dynamic Commands</span>
                <span id="comm-count" class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-emerald-500/15 border border-emerald-500/30 text-emerald-300">0 bars</span>
                <span id="hq-count-badge" class="hidden text-[10px] font-mono font-black px-1.5 py-0.5 rounded bg-amber-500/20 border border-amber-400/60 text-amber-300">0 A+</span>
            </div>
            <div class="flex items-center gap-1 text-[10px] font-mono">
                <button type="button" data-filter="ALL" class="vdp-filter-btn vdp-pill-active px-2 py-0.5 rounded border border-emerald-900/60 font-bold cursor-pointer">ALL</button>
                <button type="button" data-filter="HQ" class="vdp-filter-btn px-2 py-0.5 rounded border border-amber-500/60 text-amber-300 font-black cursor-pointer">★ A+ ONLY</button>
                <button type="button" data-filter="ABSORPTION" class="vdp-filter-btn px-2 py-0.5 rounded border border-emerald-900/60 text-amber-300 font-bold cursor-pointer">ABSORPTION</button>
                <button type="button" data-filter="BUYERS" class="vdp-filter-btn px-2 py-0.5 rounded border border-emerald-900/60 text-emerald-300 font-bold cursor-pointer">BUYERS</button>
                <button type="button" data-filter="SELLERS" class="vdp-filter-btn px-2 py-0.5 rounded border border-emerald-900/60 text-rose-300 font-bold cursor-pointer">SELLERS</button>
            </div>
        </div>

        <div class="overflow-x-auto max-h-[420px] overflow-y-auto">
            <table class="w-full text-left border-collapse text-xs font-mono">
                <thead class="sticky top-0 bg-[#08110c] text-[10px] text-slate-400 uppercase border-b border-emerald-900/50 z-10">
                    <tr>
                        <th class="px-3 py-2 whitespace-nowrap">5m Slot</th>
                        <th class="px-2 py-2 whitespace-nowrap">Quality</th>
                        <th class="px-2 py-2 whitespace-nowrap text-right">Close (Δ)</th>
                        <th class="px-2 py-2 whitespace-nowrap text-right">Volume</th>
                        <th class="px-2 py-2 whitespace-nowrap text-right">Net Delta</th>
                        <th class="px-2 py-2 whitespace-nowrap text-right">CVD</th>
                        <th class="px-2 py-2 whitespace-nowrap text-right">Bar POC</th>
                        <th class="px-2 py-2 whitespace-nowrap">Dynamic Command</th>
                        <th class="px-3 py-2 min-w-[320px]">Commentary</th>
                    </tr>
                </thead>
                <tbody id="vdp-commentary-body" class="divide-y divide-emerald-900/30">
                    <tr>
                        <td colspan="9" class="px-3 py-6 text-center text-slate-400">Loading 5-minute commentary…</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection

@push('scripts')
<script>
(() => {
    const API_URL = @json(route('api.volume-delta-profile.data'));

    const state = {
        symbol: document.getElementById('vdp-symbol').value,
        date: document.getElementById('vdp-date').value,
        tf: '5m',
        step: parseFloat(document.getElementById('vdp-step').value) || 5,
        window: document.getElementById('vdp-window').value || 'all',
        refreshMs: (() => {
            const v = parseInt(document.getElementById('vdp-refresh-interval').value, 10);
            return Number.isFinite(v) ? v : 15000;
        })(),
        filter: 'ALL',
        alertEnabled: true,
        lastAlertKey: null,
        lastLimitAbsKey: null,
        lastShiftKey: null,
        replayMode: false,
        replaySlots: [],
        replayIndex: 0,
        replayPlaying: false,
        replayTimer: null,
        toastTimer: null,
        overlays: (() => {
            const defaults = {
                cvd: true,
                valueArea: true,
                prevDay: true,
                lvns: true,
                dom: true,
                candleDelta: true,
                outcomes: true,
                absorptions: true,
                exhaustions: true,
                bubbles: true,
                limitAbs: true,
            };
            try {
                const saved = JSON.parse(localStorage.getItem('vdp_overlays_v1') || 'null');
                if (saved && typeof saved === 'object') {
                    return { ...defaults, ...saved };
                }
            } catch (_) {}
            return defaults;
        })(),
        data: null,
        timer: null,
        hoverY: null,
        hoverX: null,
    };

    function saveOverlays() {
        try {
            localStorage.setItem('vdp_overlays_v1', JSON.stringify(state.overlays));
        } catch (_) {}
    }

    function syncOverlayCheckboxes() {
        document.querySelectorAll('.vdp-ov-chk').forEach((chk) => {
            const k = chk.dataset.ov;
            if (k in state.overlays) chk.checked = !!state.overlays[k];
        });
    }

    function showPopupToast(la) {
        if (!state.alertEnabled || !la) return;
        const toast = document.getElementById('vdp-toast');
        const badge = document.getElementById('toast-badge');
        badge.textContent = `★ A+ ${la.score}/100`;
        if (la.direction === 'LONG') {
            toast.className = 'fixed bottom-4 right-4 z-50 w-[360px] max-w-[calc(100vw-2rem)] rounded-xl border-2 border-emerald-400 bg-[#07150e]/95 shadow-2xl backdrop-blur p-3.5 font-mono transition-all';
            badge.className = 'px-2 py-0.5 rounded bg-emerald-400 text-black text-[10px] font-black tracking-wider';
        } else if (la.direction === 'SHORT') {
            toast.className = 'fixed bottom-4 right-4 z-50 w-[360px] max-w-[calc(100vw-2rem)] rounded-xl border-2 border-rose-400 bg-[#17090c]/95 shadow-2xl backdrop-blur p-3.5 font-mono transition-all';
            badge.className = 'px-2 py-0.5 rounded bg-rose-400 text-black text-[10px] font-black tracking-wider';
        } else {
            toast.className = 'fixed bottom-4 right-4 z-50 w-[360px] max-w-[calc(100vw-2rem)] rounded-xl border-2 border-amber-400 bg-[#141005]/95 shadow-2xl backdrop-blur p-3.5 font-mono transition-all';
            badge.className = 'px-2 py-0.5 rounded bg-amber-400 text-black text-[10px] font-black tracking-wider';
        }
        document.getElementById('toast-time').textContent = `${la.time}–${la.end_time}`;
        document.getElementById('toast-title').textContent = `${la.direction} • ${la.command} @ ${fmtPrice(la.close)}`;
        document.getElementById('toast-comment').textContent = la.comment || '';
        document.getElementById('toast-reasons').innerHTML = (Array.isArray(la.reasons) ? la.reasons : [])
            .map((r) => `<span class="px-1.5 py-0.5 rounded bg-amber-500/20 border border-amber-400/50 text-amber-200 text-[9px] font-bold">${escapeHtml(r)}</span>`)
            .join('');
        toast.classList.remove('hidden');

        if (state.toastTimer) clearTimeout(state.toastTimer);
        state.toastTimer = setTimeout(() => {
            toast.classList.add('hidden');
        }, state.replayMode ? 4500 : 8000);
    }

    function stopReplayAutoPlay() {
        state.replayPlaying = false;
        if (state.replayTimer) {
            clearInterval(state.replayTimer);
            state.replayTimer = null;
        }
        const btn = document.getElementById('rp-play');
        if (btn) btn.textContent = '▶ Play';
    }

    function updateReplayUI() {
        const bar = document.getElementById('vdp-replay-bar');
        const toggleBtn = document.getElementById('vdp-backtest-btn');
        const slider = document.getElementById('rp-slider');
        const counter = document.getElementById('rp-counter');

        if (!state.replayMode) {
            bar.classList.add('hidden');
            toggleBtn.textContent = '🧪 Backtest';
            toggleBtn.className = 'px-2.5 py-1 rounded bg-indigo-950/80 hover:bg-indigo-900 border border-indigo-400/60 text-indigo-200 text-xs font-bold cursor-pointer transition';
            return;
        }

        bar.classList.remove('hidden');
        toggleBtn.textContent = '🧪 Replay ON';
        toggleBtn.className = 'px-2.5 py-1 rounded bg-indigo-600 hover:bg-indigo-500 border border-indigo-300 text-white text-xs font-black cursor-pointer transition';

        const total = state.replaySlots.length;
        slider.max = Math.max(0, total - 1);
        slider.value = Math.min(Math.max(0, state.replayIndex), Math.max(0, total - 1));
        const slotStr = total > 0 ? state.replaySlots[state.replayIndex] : '--:--';
        counter.textContent = `${slotStr} (${total > 0 ? state.replayIndex + 1 : 0} / ${total})`;
    }

    function stepReplay(delta) {
        if (!state.replayMode || !state.replaySlots.length) return;
        const nextIdx = Math.max(0, Math.min(state.replaySlots.length - 1, state.replayIndex + delta));
        if (nextIdx === state.replayIndex) {
            if (delta > 0) stopReplayAutoPlay();
            return;
        }
        state.replayIndex = nextIdx;
        updateReplayUI();
        fetchData(false, state.replaySlots[state.replayIndex]);
    }

    function enterBacktestMode() {
        stopReplayAutoPlay();
        if (state.timer) {
            clearInterval(state.timer);
            state.timer = null;
        }
        state.replayMode = true;
        state.lastAlertKey = '__RESET__';
        if (state.data && Array.isArray(state.data.replay_slots) && state.data.replay_slots.length) {
            state.replaySlots = state.data.replay_slots;
        }
        // Start slightly into the session (bar 1 = 09:15) so user can watch volume, POC & A+ alerts build up!
        state.replayIndex = 0;
        updateReplayUI();
        if (state.replaySlots.length) {
            fetchData(false, state.replaySlots[0]);
        } else {
            fetchData();
        }
    }

    function exitBacktestMode() {
        stopReplayAutoPlay();
        state.replayMode = false;
        state.lastAlertKey = null;
        updateReplayUI();
        fetchData();
        scheduleAutoRefresh();
    }

    function playQualityChime() {
        if (!state.alertEnabled) return;
        try {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;
            const ctx = new AudioCtx();
            const now = ctx.currentTime;
            [660, 880].forEach((freq, idx) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(freq, now + idx * 0.14);
                gain.gain.setValueAtTime(0.001, now + idx * 0.14);
                gain.gain.exponentialRampToValueAtTime(0.14, now + idx * 0.14 + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.001, now + idx * 0.14 + 0.25);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(now + idx * 0.14);
                osc.stop(now + idx * 0.14 + 0.26);
            });
        } catch (e) {
            // Browser autoplay policy may block until user interacts
        }
    }

    const canvas = document.getElementById('vdp-canvas');
    const wrap = document.getElementById('vdp-canvas-wrap');
    const tooltip = document.getElementById('vdp-tooltip');

    const fmtNum = (n) => Number(n || 0).toLocaleString('en-IN');
    const fmtSigned = (n) => {
        const v = Number(n || 0);
        return (v > 0 ? '+' : '') + v.toLocaleString('en-IN');
    };
    const fmtPrice = (p) => Number(p || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function escapeHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, (m) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[m]));
    }

    function scheduleAutoRefresh() {
        if (state.timer) {
            clearInterval(state.timer);
            state.timer = null;
        }
        if (state.replayMode) {
            return;
        }
        if (state.refreshMs > 0) {
            state.timer = setInterval(() => fetchData(true), state.refreshMs);
        }
    }

    async function fetchData(isSilent = false, asOfOverride = null) {
        const dot = document.getElementById('kpi-dot');
        if (!isSilent) {
            dot.className = 'inline-block w-2 h-2 rounded-full bg-amber-400 animate-pulse';
        }
        try {
            const params = new URLSearchParams({
                symbol: state.symbol,
                date: state.date,
                tf: state.tf,
                step: String(state.step),
                window: state.window,
            });
            const effectiveAsOf = asOfOverride ?? (state.replayMode && state.replaySlots[state.replayIndex] ? state.replaySlots[state.replayIndex] : null);
            if (effectiveAsOf) {
                params.set('as_of', effectiveAsOf);
            }
            const res = await fetch(`${API_URL}?${params.toString()}`, { headers: { 'Accept': 'application/json' } });
            const json = await res.json();
            state.data = json;
            if (Array.isArray(json.replay_slots) && json.replay_slots.length) {
                state.replaySlots = json.replay_slots;
                if (state.replayMode) updateReplayUI();
            }
            updateUI(json);
            dot.className = json.has_data
                ? 'inline-block w-2 h-2 rounded-full bg-emerald-400'
                : 'inline-block w-2 h-2 rounded-full bg-amber-400';
        } catch (err) {
            console.error('Volume Delta fetch error:', err);
            dot.className = 'inline-block w-2 h-2 rounded-full bg-rose-500';
            document.getElementById('kpi-updated').textContent = 'Error';
        }
    }

    function updateUI(json) {
        const empty = document.getElementById('vdp-empty');
        document.getElementById('chart-title').textContent =
            `${json.symbol || state.symbol} • ${(json.tf || state.tf).toUpperCase()} • ${state.window === 'all' ? 'FULL DAY' : 'LAST ' + state.window + 'M'}`;
        document.getElementById('chart-instrument').textContent = json.instrument ? `(${json.instrument})` : '';
        document.getElementById('kpi-updated').textContent = json.updated_at ? `Updated ${json.updated_at}` : '--';

        if (!json.ok || !json.has_data || !json.candles || json.candles.length === 0) {
            empty.classList.remove('hidden');
            document.getElementById('vdp-empty-msg').textContent = json.message || 'No traded volume prints available for this selection.';
            ['kpi-ltp', 'kpi-chg', 'kpi-vol', 'kpi-buy', 'kpi-sell', 'kpi-delta', 'kpi-poc'].forEach((id) => {
                document.getElementById(id).textContent = '--';
            });
            document.getElementById('vdp-commentary-body').innerHTML =
                `<tr><td colspan="9" class="px-3 py-6 text-center text-slate-400">${escapeHtml(json.message || 'No data.')}</td></tr>`;
            document.getElementById('comm-count').textContent = '0 bars';
            document.getElementById('hq-count-badge').classList.add('hidden');
            clearCanvas();
            return;
        }

        empty.classList.add('hidden');
        const s = json.summary;
        document.getElementById('kpi-ltp').textContent = fmtPrice(s.ltp);
        const chgEl = document.getElementById('kpi-chg');
        chgEl.textContent = (s.net_change > 0 ? '+' : '') + Number(s.net_change).toFixed(1);
        chgEl.className = 'text-[11px] font-bold ' + (s.net_change > 0 ? 'text-emerald-400' : (s.net_change < 0 ? 'text-rose-400' : 'text-slate-400'));

        document.getElementById('kpi-vol').textContent = fmtNum(s.total_volume);
        document.getElementById('kpi-buy').textContent = fmtNum(s.buy_volume);
        document.getElementById('kpi-sell').textContent = fmtNum(s.sell_volume);

        const dEl = document.getElementById('kpi-delta');
        dEl.textContent = `${fmtSigned(s.net_delta)} (${s.delta_ratio_pct >= 0 ? '+' : ''}${s.delta_ratio_pct}%)`;
        dEl.className = 'text-sm font-black ' + (s.net_delta > 0 ? 'text-emerald-400' : (s.net_delta < 0 ? 'text-rose-400' : 'text-slate-200'));

        document.getElementById('kpi-poc').textContent = s.poc != null ? fmtNum(s.poc) : '--';

        const foi = json.futures_oi;
        const oiEl = document.getElementById('kpi-oi');
        const buEl = document.getElementById('kpi-buildup');
        if (foi && foi.latest_oi > 0) {
            oiEl.textContent = `${fmtNum(foi.latest_oi)} (${fmtSigned(foi.oi_change)})`;
            oiEl.className = 'text-xs font-black ' + (foi.oi_change >= 0 ? 'text-sky-300' : 'text-amber-300');
            buEl.textContent = `${foi.buildup} (${foi.oi_change_pct >= 0 ? '+' : ''}${foi.oi_change_pct}%)`;
            buEl.className = 'text-[9px] font-black uppercase leading-tight ' + (
                foi.buildup === 'LONG BUILDUP' || foi.buildup === 'SHORT COVERING'
                    ? 'text-emerald-400'
                    : (foi.buildup === 'SHORT BUILDUP' || foi.buildup === 'LONG UNWINDING' ? 'text-rose-400' : 'text-slate-400')
            );
        } else {
            oiEl.textContent = '--';
            oiEl.className = 'text-xs font-black text-slate-400';
            buEl.textContent = 'Live from next session';
            buEl.className = 'text-[9px] font-bold text-slate-500 uppercase leading-tight';
        }

        // Latest 5-Minute Live Commentary Ribbon (replaces old static alert ribbon)
        const latestComm = (Array.isArray(json.commentary) && json.commentary.length > 0) ? json.commentary[0] : null;
        const sigSlot = document.getElementById('sig-slot');
        const sigQuality = document.getElementById('sig-quality');
        const badge = document.getElementById('sig-badge');
        const sigMetrics = document.getElementById('sig-metrics');
        const sigDetail = document.getElementById('sig-detail');
        const sigOutcome = document.getElementById('sig-outcome');

        if (latestComm) {
            sigSlot.textContent = `${latestComm.time}–${latestComm.end_time}`;
            sigQuality.textContent = latestComm.is_high_quality
                ? `★ A+ ${latestComm.quality_score}`
                : `${latestComm.quality_grade || 'C'} ${latestComm.quality_score ?? 0}`;
            sigQuality.className = latestComm.is_high_quality
                ? 'px-1.5 py-0.5 rounded bg-amber-400 text-black font-black text-[10px] shrink-0'
                : (latestComm.quality_grade === 'A'
                    ? 'px-1.5 py-0.5 rounded bg-amber-500/20 border border-amber-400/50 text-amber-300 font-bold text-[10px] shrink-0'
                    : 'px-1.5 py-0.5 rounded bg-slate-800 border border-slate-600 text-slate-300 font-bold text-[10px] shrink-0');

            badge.textContent = latestComm.command || latestComm.tag;
            if (latestComm.tone === 'emerald') {
                badge.className = 'px-2 py-0.5 rounded bg-emerald-500/20 border border-emerald-400/60 text-emerald-300 font-black tracking-wide text-[10px] shrink-0';
            } else if (latestComm.tone === 'rose') {
                badge.className = 'px-2 py-0.5 rounded bg-rose-500/20 border border-rose-400/60 text-rose-300 font-black tracking-wide text-[10px] shrink-0';
            } else {
                badge.className = 'px-2 py-0.5 rounded bg-amber-500/20 border border-amber-400/60 text-amber-300 font-black tracking-wide text-[10px] shrink-0';
            }
            sigMetrics.textContent = `${fmtPrice(latestComm.close)} | Δ ${fmtSigned(latestComm.delta)} (${latestComm.delta_pct >= 0 ? '+' : ''}${latestComm.delta_pct}%)`;
            sigDetail.textContent = `[${latestComm.tag}] ${latestComm.comment}`;
            sigDetail.title = latestComm.comment;
            sigOutcome.textContent = latestComm.outcome
                ? `${latestComm.outcome.status} • 30m ${latestComm.outcome.end_pts >= 0 ? '+' : ''}${latestComm.outcome.end_pts}`
                : '';
        }

        // High-Quality A+ Alert count + Floating Pop-up Toast ONLY (fires once per new 5m slot)
        const hqCount = Number(json.high_quality_count || 0);
        const hqBadge = document.getElementById('hq-count-badge');
        if (hqCount > 0) {
            hqBadge.textContent = `★ ${hqCount} A+`;
            hqBadge.classList.remove('hidden');
        } else {
            hqBadge.classList.add('hidden');
        }

        const la = json.latest_alert;
        if (la && state.alertEnabled) {
            const isNewAlert = state.lastAlertKey !== null && state.lastAlertKey !== la.key;
            if (isNewAlert) {
                playQualityChime();
                showPopupToast(la);
            }
            state.lastAlertKey = la.key;
        }

        // Strict LIMIT ABSORPTION pop-up toast (fires once per newly detected candle)
        const lla = json.latest_limit_abs;
        if (lla && state.alertEnabled && state.overlays.limitAbs) {
            const lKey = `${json.date}|${json.symbol}|${json.tf}|${lla.time}|${lla.side}`;
            if (state.lastLimitAbsKey !== null && state.lastLimitAbsKey !== lKey) {
                playQualityChime();
                showPopupToast({
                    time: lla.time,
                    end_time: 'DOM30',
                    score: lla.max_ice_pct || 90,
                    direction: lla.side === 'BULL' ? 'LONG' : 'SHORT',
                    command: 'LIMIT ABSORPTION',
                    close: lla.close,
                    comment: lla.reason,
                    reasons: [
                        `Δ ${lla.delta_pct >= 0 ? '+' : ''}${lla.delta_pct}%`,
                        `Vol ${lla.rel_vol}x`,
                        `Ice ${lla.iceberg} / Rel ${lla.reload}`,
                        lla.stalled_after ? 'Price Stalled 1-2 Bars' : 'Stalled In Bar',
                    ],
                });
            }
            state.lastLimitAbsKey = lKey;
        }

        renderOutcomeStats(json.outcome_stats || null);
        renderStoryBoxes(json.story || null);
        renderCommentary(json.commentary || []);
        drawChart();
    }

    function applyVdpStoryRail(prefix, dir, label, pctVal = null) {
        const card = document.getElementById(`${prefix}-card`);
        const arrow = document.getElementById(`${prefix}-arrow`);
        const meter = document.getElementById(`${prefix}-meter`);
        const pctEl = document.getElementById(`${prefix}-pct`);
        if (!arrow || !meter) return;

        const pct = pctVal !== null && Number.isFinite(Number(pctVal))
            ? Math.max(0, Math.min(100, Math.round(Number(pctVal))))
            : (dir === 'FLAT' ? 50 : 80);

        const svgUp = `<svg class="w-5 h-5" viewBox="0 0 24 24" fill="currentColor"><path d="M12 3l8 10h-5v8H9v-8H4L12 3z"/></svg>`;
        const svgDn = `<svg class="w-5 h-5" viewBox="0 0 24 24" fill="currentColor"><path d="M12 21l-8-10h5V3h6v8h5l-8 10z"/></svg>`;
        const svgFlat = `<svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M4 9h16M4 15h16"/></svg>`;

        meter.style.width = `${pct}%`;
        if (pctEl) pctEl.textContent = `${pct}%`;

        if (dir === 'UP') {
            if (card) card.className = 'flex items-stretch overflow-hidden bg-[#0a1511] border border-emerald-500/55 rounded-xl shadow-lg';
            arrow.className = 'w-12 shrink-0 flex flex-col items-center justify-center border-l border-emerald-500/40 bg-emerald-500/18 text-emerald-300 font-black select-none';
            arrow.innerHTML = `${svgUp}<span class="text-[8px] tracking-wider mt-0.5">${label}</span>`;
            meter.className = 'h-full bg-emerald-400 transition-all duration-300';
            if (pctEl) pctEl.className = 'text-xl font-black font-mono tabular-nums leading-none text-emerald-300 min-w-[3.5rem] text-right shrink-0';
        } else if (dir === 'DOWN') {
            if (card) card.className = 'flex items-stretch overflow-hidden bg-[#170b0f] border border-rose-500/55 rounded-xl shadow-lg';
            arrow.className = 'w-12 shrink-0 flex flex-col items-center justify-center border-l border-rose-500/40 bg-rose-500/18 text-rose-300 font-black select-none';
            arrow.innerHTML = `${svgDn}<span class="text-[8px] tracking-wider mt-0.5">${label}</span>`;
            meter.className = 'h-full bg-rose-400 transition-all duration-300';
            if (pctEl) pctEl.className = 'text-xl font-black font-mono tabular-nums leading-none text-rose-300 min-w-[3.5rem] text-right shrink-0';
        } else {
            if (card) card.className = 'flex items-stretch overflow-hidden bg-[#14120a] border border-amber-500/45 rounded-xl shadow-lg';
            arrow.className = 'w-12 shrink-0 flex flex-col items-center justify-center border-l border-amber-500/35 bg-amber-500/12 text-amber-300 font-black select-none';
            arrow.innerHTML = `${svgFlat}<span class="text-[8px] tracking-wider mt-0.5">${label}</span>`;
            meter.className = 'h-full bg-amber-400 transition-all duration-300';
            if (pctEl) pctEl.className = 'text-xl font-black font-mono tabular-nums leading-none text-amber-300 min-w-[3.5rem] text-right shrink-0';
        }
    }

    function renderStoryBoxes(story) {
        const grid = document.getElementById('vdp-story-grid');
        if (!grid) return;
        if (!story) {
            grid.classList.add('hidden');
            return;
        }
        grid.classList.remove('hidden');

        // PAST
        const pocShift = story.past?.poc_shift || 'HELD';
        document.getElementById('story-past-pill').textContent = `POC: ${pocShift}`;
        document.getElementById('story-past-text').textContent = story.past?.summary || '--';
        applyVdpStoryRail('story-past', pocShift === 'UP' ? 'UP' : (pocShift === 'DOWN' ? 'DOWN' : 'FLAT'), pocShift, story.past?.strength_pct ?? null);
        const chipsEl = document.getElementById('story-shift-chips');
        const chips = [];
        (story.past?.faded_to_gray || []).slice(0, 4).forEach((p) => {
            chips.push(`<span class="px-1.5 py-0.5 rounded bg-slate-800 border border-slate-600 text-slate-300 text-[9px] font-bold">🟠→⚪ ${fmtNum(p)}</span>`);
        });
        (story.past?.turned_orange || []).slice(0, 4).forEach((p) => {
            chips.push(`<span class="px-1.5 py-0.5 rounded bg-amber-500/20 border border-amber-400/60 text-amber-200 text-[9px] font-bold">⚪→🟠 ${fmtNum(p)}</span>`);
        });
        chipsEl.innerHTML = chips.join('');

        // CURRENT
        const role = story.current?.poc_role || 'BATTLE';
        const curPill = document.getElementById('story-cur-pill');
        curPill.textContent = `POC = ${role}`;
        curPill.className = role === 'SUPPORT'
            ? 'px-1.5 py-0.5 rounded bg-emerald-500/20 border border-emerald-400/60 text-emerald-300 text-[9px] font-black'
            : (role === 'RESISTANCE'
                ? 'px-1.5 py-0.5 rounded bg-rose-500/20 border border-rose-400/60 text-rose-300 text-[9px] font-black'
                : 'px-1.5 py-0.5 rounded bg-amber-500/20 border border-amber-400/60 text-amber-200 text-[9px] font-black');
        document.getElementById('story-cur-text').textContent = story.current?.summary || '--';
        applyVdpStoryRail('story-cur', role === 'SUPPORT' ? 'UP' : (role === 'RESISTANCE' ? 'DOWN' : 'FLAT'), role === 'SUPPORT' ? 'UP' : (role === 'RESISTANCE' ? 'DOWN' : 'COIL'), story.current?.strength_pct ?? null);

        // FUTURE
        const bias = story.future?.bias || 'COIL / WAIT';
        const futPill = document.getElementById('story-fut-pill');
        futPill.textContent = bias;
        futPill.className = bias.includes('BULL')
            ? 'px-1.5 py-0.5 rounded bg-emerald-500/20 border border-emerald-400/60 text-emerald-300 text-[9px] font-black'
            : (bias.includes('BEAR')
                ? 'px-1.5 py-0.5 rounded bg-rose-500/20 border border-rose-400/60 text-rose-300 text-[9px] font-black'
                : 'px-1.5 py-0.5 rounded bg-slate-800 border border-slate-600 text-slate-300 text-[9px] font-black');
        document.getElementById('story-fut-bull').textContent = `▲ ${story.future?.bull_path || '--'}`;
        document.getElementById('story-fut-bear').textContent = `▼ ${story.future?.bear_path || '--'}`;
        applyVdpStoryRail('story-fut', bias.includes('BULL') ? 'UP' : (bias.includes('BEAR') ? 'DOWN' : 'FLAT'), bias.includes('BULL') ? 'BULL' : (bias.includes('BEAR') ? 'BEAR' : 'WAIT'), story.future?.strength_pct ?? null);

        // Fire floating pop-up toast + chime when a live POC shift / HVN rotation occurs
        const sa = story.shift_alert;
        if (sa && state.alertEnabled) {
            if (state.lastShiftKey !== null && state.lastShiftKey !== sa.key) {
                playQualityChime();
                showPopupToast({
                    time: 'SHIFT',
                    end_time: 'VOL+Δ',
                    score: 80,
                    direction: sa.is_bull ? 'LONG' : 'SHORT',
                    command: sa.title,
                    close: state.data?.summary?.ltp || 0,
                    comment: sa.detail,
                    reasons: [`POC = ${role}`, bias],
                });
            }
            state.lastShiftKey = sa.key;
        }
    }

    function renderOutcomeStats(os) {
        const strip = document.getElementById('vdp-outcome-strip');
        if (!state.overlays.outcomes || !os) {
            strip.classList.add('hidden');
            return;
        }
        strip.classList.remove('hidden');
        document.getElementById('out-total').textContent = `${os.total} (${os.open} open)`;
        document.getElementById('out-wins').textContent = String(os.wins);
        document.getElementById('out-losses').textContent = String(os.losses);
        document.getElementById('out-winrate').textContent = `${os.win_rate_pct}%`;
        document.getElementById('out-mfe').textContent = `+${Number(os.avg_mfe || 0).toFixed(1)}`;
        document.getElementById('out-mae').textContent = `${Number(os.avg_mae || 0).toFixed(1)}`;
    }

    function renderCommentary(entries) {
        const filtered = entries.filter((e) => {
            if (state.filter === 'ALL') return true;
            if (state.filter === 'HQ') return !!e.is_high_quality;
            if (state.filter === 'ABSORPTION') return e.tag.includes('ABSORB');
            if (state.filter === 'BUYERS') return e.tag.includes('BUYERS');
            if (state.filter === 'SELLERS') return e.tag.includes('SELLERS');
            return true;
        });

        document.getElementById('comm-count').textContent = `${filtered.length} bars`;
        const body = document.getElementById('vdp-commentary-body');
        if (filtered.length === 0) {
            body.innerHTML = '<tr><td colspan="9" class="px-3 py-5 text-center text-slate-400">No 5-minute commentary entries match this filter.</td></tr>';
            return;
        }

        body.innerHTML = filtered.map((e) => {
            const pCls = e.price_change > 0 ? 'text-emerald-400' : (e.price_change < 0 ? 'text-rose-400' : 'text-slate-300');
            const dCls = e.delta > 0 ? 'text-emerald-400' : (e.delta < 0 ? 'text-rose-400' : 'text-slate-300');
            const cCls = e.cvd > 0 ? 'text-emerald-300' : (e.cvd < 0 ? 'text-rose-300' : 'text-slate-300');

            let badgeCls = 'bg-slate-800 border-slate-600 text-slate-200';
            if (e.tone === 'emerald') badgeCls = 'bg-emerald-500/15 border-emerald-400/50 text-emerald-300';
            if (e.tone === 'rose') badgeCls = 'bg-rose-500/15 border-rose-400/50 text-rose-300';
            if (e.tone === 'amber') badgeCls = 'bg-amber-500/20 border-amber-400/60 text-amber-300';

            const isHQ = !!e.is_high_quality;
            const isGood = e.quality_grade === 'A';
            let rowCls = 'hover:bg-emerald-950/35 transition';
            let qBadge = `<span class="inline-flex items-center px-1.5 py-0.5 rounded bg-slate-900 border border-slate-700 text-slate-400 text-[10px] font-bold">${escapeHtml(e.quality_grade || 'C')} ${e.quality_score ?? 0}</span>`;

            if (isHQ) {
                rowCls = e.quality_direction === 'LONG'
                    ? 'bg-emerald-950/45 hover:bg-emerald-950/60 border-l-4 border-l-amber-400 transition'
                    : 'bg-rose-950/45 hover:bg-rose-950/60 border-l-4 border-l-amber-400 transition';
                qBadge = `<span class="inline-flex items-center px-1.5 py-0.5 rounded bg-amber-400 text-black text-[10px] font-black tracking-wide shadow">★ A+ ${e.quality_score}</span>`;
            } else if (isGood) {
                rowCls = 'bg-amber-950/15 hover:bg-amber-950/30 border-l-2 border-l-amber-500/50 transition';
                qBadge = `<span class="inline-flex items-center px-1.5 py-0.5 rounded bg-amber-500/20 border border-amber-400/50 text-amber-300 text-[10px] font-bold">A ${e.quality_score}</span>`;
            }

            const reasonsHtml = (isHQ && Array.isArray(e.quality_reasons) && e.quality_reasons.length)
                ? `<div class="mt-1 flex flex-wrap gap-1">${e.quality_reasons.map((r) => `<span class="px-1 py-0 rounded bg-amber-500/15 border border-amber-400/40 text-amber-200 text-[9px] font-bold">${escapeHtml(r)}</span>`).join('')}</div>`
                : '';

            let outcomeHtml = '';
            if (state.overlays.outcomes && e.outcome) {
                const oc = e.outcome;
                if (oc.status === 'WIN') {
                    outcomeHtml = `<div class="mt-1"><span class="px-1.5 py-0.5 rounded bg-emerald-500/20 border border-emerald-400/60 text-emerald-300 text-[9px] font-black">WIN • MFE +${oc.mfe} / MAE ${oc.mae} / 30m ${oc.end_pts >= 0 ? '+' : ''}${oc.end_pts}</span></div>`;
                } else if (oc.status === 'LOSS') {
                    outcomeHtml = `<div class="mt-1"><span class="px-1.5 py-0.5 rounded bg-rose-500/20 border border-rose-400/60 text-rose-300 text-[9px] font-black">LOSS • MFE +${oc.mfe} / MAE ${oc.mae} / 30m ${oc.end_pts >= 0 ? '+' : ''}${oc.end_pts}</span></div>`;
                } else {
                    outcomeHtml = `<div class="mt-1"><span class="px-1.5 py-0.5 rounded bg-slate-800 border border-slate-600 text-slate-300 text-[9px] font-bold">OPEN (awaiting 30m)</span></div>`;
                }
            }

            return `
                <tr class="${rowCls}">
                    <td class="px-3 py-2 whitespace-nowrap font-bold text-sky-300">${escapeHtml(e.time)}–${escapeHtml(e.end_time)}</td>
                    <td class="px-2 py-2 whitespace-nowrap">${qBadge}${outcomeHtml}</td>
                    <td class="px-2 py-2 whitespace-nowrap text-right">
                        <span class="text-white font-bold">${fmtPrice(e.close)}</span>
                        <span class="text-[10px] ${pCls} ml-1">(${e.price_change >= 0 ? '+' : ''}${Number(e.price_change).toFixed(1)})</span>
                    </td>
                    <td class="px-2 py-2 whitespace-nowrap text-right text-slate-200">${fmtNum(e.volume)}</td>
                    <td class="px-2 py-2 whitespace-nowrap text-right font-bold ${dCls}">
                        ${fmtSigned(e.delta)} <span class="text-[10px] opacity-80">(${e.delta_pct >= 0 ? '+' : ''}${e.delta_pct}%)</span>
                    </td>
                    <td class="px-2 py-2 whitespace-nowrap text-right ${cCls}">${fmtSigned(e.cvd)}</td>
                    <td class="px-2 py-2 whitespace-nowrap text-right text-amber-300">${e.bar_poc != null ? fmtNum(e.bar_poc) : '--'}</td>
                    <td class="px-2 py-2 whitespace-nowrap">
                        <span class="inline-flex items-center px-1.5 py-0.5 rounded border text-[10px] font-black tracking-wide ${badgeCls}">${escapeHtml(e.command)}</span>
                    </td>
                    <td class="px-3 py-2 text-slate-200 leading-snug">
                        <span class="text-[10px] font-black uppercase tracking-wide mr-1.5 opacity-75">[${escapeHtml(e.tag)}]</span>
                        ${escapeHtml(e.comment)}${reasonsHtml}
                    </td>
                </tr>
            `;
        }).join('');
    }

    function clearCanvas() {
        const dpr = window.devicePixelRatio || 1;
        const rect = wrap.getBoundingClientRect();
        canvas.width = Math.max(1, Math.floor(rect.width * dpr));
        canvas.height = Math.max(1, Math.floor(rect.height * dpr));
        const ctx = canvas.getContext('2d');
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        ctx.clearRect(0, 0, rect.width, rect.height);
    }

    function drawChart() {
        const json = state.data;
        if (!json || !json.has_data || !json.candles || !json.candles.length) {
            clearCanvas();
            return;
        }

        const dpr = window.devicePixelRatio || 1;
        const rect = wrap.getBoundingClientRect();
        const W = rect.width;
        const H = rect.height;
        canvas.width = Math.max(1, Math.floor(W * dpr));
        canvas.height = Math.max(1, Math.floor(H * dpr));
        const ctx = canvas.getContext('2d');
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        ctx.clearRect(0, 0, W, H);

        // Column Layout matching the video: Candles | VOLUME | DELTA | Price Axis
        const ov = state.overlays;
        const padTop = 34;
        const padBottom = 26;
        const padLeft = 18;
        const axisW = 78;
        const usableW = Math.max(300, W - padLeft - axisW);

        const candleW = Math.floor(usableW * 0.62);
        const gap1 = 18;
        const volW = Math.floor(usableW * 0.17);
        const gap2 = 16;
        const deltaW = Math.max(80, usableW - candleW - gap1 - volW - gap2);

        const candleX0 = padLeft;
        const volX0 = candleX0 + candleW + gap1;
        const deltaX0 = volX0 + volW + gap2;
        const deltaZeroX = deltaX0 + deltaW / 2;

        // Vertical pane allocation (dynamically reclaims space when overlays are toggled off!)
        const totalAvailH = H - padTop - padBottom;
        const cvdH = ov.cvd ? 78 : 0;
        const stripH = ov.candleDelta ? 54 : 0;
        const paneGap = (cvdH ? 12 : 0) + (stripH ? 10 : 0);
        const plotH = Math.max(200, totalAvailH - cvdH - stripH - paneGap);
        const priceBottomY = padTop + plotH;
        const stripTopY = priceBottomY + (stripH ? 10 : 0);
        const cvdTopY = stripTopY + stripH + (cvdH ? 12 : 0);

        // Compute Y range across candles + profile + optional PD levels
        const step = Number(json.step) || 5;
        let minP = Infinity;
        let maxP = -Infinity;
        json.candles.forEach((c) => {
            if (c.low < minP) minP = c.low;
            if (c.high > maxP) maxP = c.high;
        });
        json.profile.forEach((p) => {
            if (p.price - step < minP) minP = p.price - step;
            if (p.price + step > maxP) maxP = p.price + step;
        });
        if (ov.prevDay && json.prev_day) {
            const pd = json.prev_day;
            // Only expand scale slightly if PD level is reasonably close (< 250 pts away)
            [pd.poc, pd.vah, pd.val].forEach((lv) => {
                if (lv != null && lv >= minP - 250 && lv <= maxP + 250) {
                    if (lv < minP) minP = lv;
                    if (lv > maxP) maxP = lv;
                }
            });
        }
        const padP = Math.max(step * 1.5, (maxP - minP) * 0.08);
        minP -= padP;
        maxP += padP;
        const priceSpan = Math.max(1, maxP - minP);

        const yOf = (price) => padTop + ((maxP - price) / priceSpan) * plotH;
        const priceOf = (y) => maxP - ((y - padTop) / plotH) * priceSpan;

        // 1. Subtle horizontal gridlines + price axis labels
        ctx.font = '11px ui-monospace, SFMono-Regular, Menlo, monospace';
        ctx.textAlign = 'left';
        ctx.textBaseline = 'middle';
        const gridSteps = 6;
        for (let i = 0; i <= gridSteps; i++) {
            const p = minP + (priceSpan * i) / gridSteps;
            const y = yOf(p);
            ctx.strokeStyle = 'rgba(148, 163, 184, 0.08)';
            ctx.lineWidth = 1;
            ctx.beginPath();
            ctx.moveTo(candleX0, y);
            ctx.lineTo(W - axisW, y);
            ctx.stroke();

            ctx.fillStyle = 'rgba(226, 232, 240, 0.72)';
            ctx.fillText(fmtPrice(p), W - axisW + 8, y);
        }

        // 2. Column Headers (VOLUME / DELTA) like the video
        ctx.fillStyle = 'rgba(226, 232, 240, 0.85)';
        ctx.font = 'bold 11px ui-monospace, SFMono-Regular, Menlo, monospace';
        ctx.textAlign = 'center';
        ctx.fillText('VOLUME', volX0 + volW / 2, 16);
        ctx.fillText('DELTA', deltaZeroX, 16);

        // Baseline vertical guides for Volume & Delta zero line
        ctx.strokeStyle = 'rgba(255, 255, 255, 0.14)';
        ctx.lineWidth = 1;
        ctx.beginPath();
        ctx.moveTo(volX0, padTop);
        ctx.lineTo(volX0, priceBottomY);
        ctx.moveTo(deltaZeroX, padTop);
        ctx.lineTo(deltaZeroX, priceBottomY);
        ctx.stroke();

        // 2b. Overlay #4: Low-Volume Nodes (LVN fast-move gaps)
        if (ov.lvns && Array.isArray(json.lvns) && json.lvns.length) {
            ctx.fillStyle = 'rgba(56, 189, 248, 0.06)';
            ctx.strokeStyle = 'rgba(56, 189, 248, 0.25)';
            ctx.lineWidth = 0.8;
            json.lvns.forEach((lv) => {
                const yt = yOf(lv.band_high);
                const yb = yOf(lv.band_low);
                if (yb < padTop || yt > priceBottomY) return;
                ctx.fillRect(candleX0, yt, (volX0 + volW) - candleX0, Math.max(2, yb - yt));
                ctx.beginPath();
                ctx.moveTo(candleX0, (yt + yb) / 2);
                ctx.lineTo(volX0 + volW, (yt + yb) / 2);
                ctx.stroke();
            });
        }

        // 2c. Overlay #2: Session Value Area (70% VAH / VAL / POC)
        if (ov.valueArea && json.value_area) {
            const va = json.value_area;
            const yVah = yOf(va.vah);
            const yVal = yOf(va.val);
            const yPoc = yOf(va.poc);
            ctx.fillStyle = 'rgba(56, 189, 248, 0.05)';
            ctx.fillRect(candleX0, yVah, candleW, Math.max(2, yVal - yVah));

            ctx.save();
            ctx.setLineDash([5, 4]);
            ctx.strokeStyle = 'rgba(56, 189, 248, 0.65)';
            ctx.lineWidth = 1;
            ctx.beginPath();
            ctx.moveTo(candleX0, yVah);
            ctx.lineTo(volX0 + volW, yVah);
            ctx.moveTo(candleX0, yVal);
            ctx.lineTo(volX0 + volW, yVal);
            ctx.stroke();

            ctx.setLineDash([]);
            ctx.strokeStyle = 'rgba(251, 191, 36, 0.85)';
            ctx.lineWidth = 1.2;
            ctx.beginPath();
            ctx.moveTo(candleX0, yPoc);
            ctx.lineTo(volX0 + volW, yPoc);
            ctx.stroke();
            ctx.restore();

            ctx.font = 'bold 9px ui-monospace, SFMono-Regular, Menlo, monospace';
            ctx.textAlign = 'right';
            ctx.fillStyle = '#38bdf8';
            ctx.fillText(`VAH ${fmtNum(va.vah)}`, candleX0 + candleW - 4, yVah - 6);
            ctx.fillText(`VAL ${fmtNum(va.val)}`, candleX0 + candleW - 4, yVal + 8);
            ctx.fillStyle = '#fbbf24';
            ctx.fillText(`POC ${fmtNum(va.poc)}`, candleX0 + candleW - 4, yPoc - 6);
        }

        // 2d. Overlay #3: Previous Day Levels (PD-POC / PD-VAH / PD-VAL / PDH / PDL)
        if (ov.prevDay && json.prev_day) {
            const pd = json.prev_day;
            const pdLines = [
                { p: pd.poc, label: `PD-POC ${fmtNum(pd.poc)}`, color: 'rgba(192, 132, 252, 0.85)' },
                { p: pd.vah, label: `PD-VAH ${fmtNum(pd.vah)}`, color: 'rgba(168, 85, 247, 0.55)' },
                { p: pd.val, label: `PD-VAL ${fmtNum(pd.val)}`, color: 'rgba(168, 85, 247, 0.55)' },
                { p: pd.high, label: `PDH ${fmtNum(pd.high)}`, color: 'rgba(244, 114, 182, 0.55)' },
                { p: pd.low, label: `PDL ${fmtNum(pd.low)}`, color: 'rgba(244, 114, 182, 0.55)' },
            ];
            ctx.save();
            ctx.setLineDash([2, 4]);
            ctx.font = 'bold 9px ui-monospace, SFMono-Regular, Menlo, monospace';
            ctx.textAlign = 'left';
            pdLines.forEach((ln) => {
                if (ln.p == null || ln.p < minP || ln.p > maxP) return;
                const yy = yOf(ln.p);
                ctx.strokeStyle = ln.color;
                ctx.lineWidth = 1;
                ctx.beginPath();
                ctx.moveTo(candleX0, yy);
                ctx.lineTo(candleX0 + candleW, yy);
                ctx.stroke();
                ctx.fillStyle = ln.color;
                ctx.fillText(ln.label, candleX0 + 4, yy - 6);
            });
            ctx.restore();
        }

        // 3. Highlight HVN ("Big Volume Node") translucent amber boxes spanning from candles to Volume Profile
        const zones = json.zones || [];
        if (zones.length > 0) {
            const z0 = zones[0];
            const zyTop = yOf(z0.band_high);
            const zyBot = yOf(z0.band_low);
            const zh = Math.max(8, zyBot - zyTop);
            ctx.fillStyle = 'rgba(245, 158, 11, 0.10)';
            ctx.strokeStyle = 'rgba(245, 158, 11, 0.45)';
            ctx.lineWidth = 1;
            ctx.fillRect(candleX0, zyTop, (volX0 + volW) - candleX0, zh);
            ctx.strokeRect(candleX0, zyTop, (volX0 + volW) - candleX0, zh);

            // Label pill
            ctx.fillStyle = '#f59e0b';
            ctx.fillRect(candleX0 + 8, zyBot + 4, 126, 17);
            ctx.fillStyle = '#090d0a';
            ctx.font = 'bold 10px ui-monospace, SFMono-Regular, Menlo, monospace';
            ctx.textAlign = 'left';
            ctx.fillText('BIG VOLUME NODE', candleX0 + 14, zyBot + 12.5);
        }

        // 4. Candlesticks
        const candles = json.candles;
        const barSpacing = candleW / Math.max(1, candles.length);
        const bodyW = Math.max(1.5, Math.min(8, barSpacing * 0.68));
        const candleIndexByTime = {};

        candles.forEach((c, idx) => {
            candleIndexByTime[c.time] = idx;
            const x = candleX0 + idx * barSpacing + barSpacing / 2;
            const yH = yOf(c.high);
            const yL = yOf(c.low);
            const yO = yOf(c.open);
            const yC = yOf(c.close);
            const isUp = c.close >= c.open;
            const color = isUp ? '#22c55e' : '#ef4444';

            ctx.strokeStyle = color;
            ctx.lineWidth = Math.max(1, Math.min(1.8, bodyW * 0.25));
            ctx.beginPath();
            ctx.moveTo(x, yH);
            ctx.lineTo(x, yL);
            ctx.stroke();

            const top = Math.min(yO, yC);
            const bh = Math.max(1.5, Math.abs(yC - yO));
            ctx.fillStyle = color;
            ctx.fillRect(x - bodyW / 2, top, bodyW, bh);
        });

        // 4b. Overlay #5: DOM 30 Confluence Markers (Iceberg / Spoof / Sweep)
        if (ov.dom && Array.isArray(json.dom_events) && json.dom_events.length) {
            const tfMin = parseInt((json.tf || '1m').replace(/[^0-9]/g, ''), 10) || 1;
            const openMins = 9 * 60 + 15;
            json.dom_events.forEach((ev) => {
                const p = ev.time.split(':');
                if (p.length < 2) return;
                const mm = (parseInt(p[0], 10) * 60) + parseInt(p[1], 10);
                const bucketM = mm >= openMins && tfMin > 1
                    ? openMins + Math.floor((mm - openMins) / tfMin) * tfMin
                    : Math.floor(mm / tfMin) * tfMin;
                const bKey = `${String(Math.floor(bucketM / 60)).padStart(2, '0')}:${String(bucketM % 60).padStart(2, '0')}`;
                const idx = candleIndexByTime[bKey];
                if (idx === undefined) return;
                const x = candleX0 + idx * barSpacing + barSpacing / 2;
                const c = candles[idx];

                if (ev.iceberg > 0 || ev.reload > 0) {
                    const y = Math.min(priceBottomY - 4, yOf(c.low) + 7);
                    ctx.fillStyle = '#22d3ee';
                    ctx.beginPath();
                    ctx.arc(x, y, 2.8, 0, Math.PI * 2);
                    ctx.fill();
                }
                if (ev.spoof > 0) {
                    const y = Math.max(padTop + 4, yOf(c.high) - 8);
                    ctx.fillStyle = '#e879f9';
                    ctx.beginPath();
                    ctx.moveTo(x, y - 3.5);
                    ctx.lineTo(x - 3, y + 2.5);
                    ctx.lineTo(x + 3, y + 2.5);
                    ctx.closePath();
                    ctx.fill();
                }
            });
        }

        // 4b-bis. Overlays #8 Absorptions (◆), #9 Exhaustions (E), #10 Big Trade Bubbles (○)
        const fm = json.flow_markers || {};
        if (ov.bubbles && Array.isArray(fm.bubbles) && fm.bubbles.length) {
            const maxBV = Math.max(...fm.bubbles.map((b) => b.volume || 1), 1);
            fm.bubbles.forEach((b) => {
                const idx = candleIndexByTime[b.time];
                if (idx === undefined) return;
                const x = candleX0 + idx * barSpacing + barSpacing / 2;
                const y = yOf(b.price);
                const r = 4.5 + (Math.sqrt(b.volume / maxBV) * 11);
                ctx.save();
                ctx.fillStyle = b.side === 'BUY' ? 'rgba(16, 185, 129, 0.24)' : 'rgba(244, 63, 94, 0.24)';
                ctx.strokeStyle = b.side === 'BUY' ? 'rgba(52, 211, 153, 0.85)' : 'rgba(251, 113, 133, 0.85)';
                ctx.lineWidth = 1.2;
                ctx.beginPath();
                ctx.arc(x, y, r, 0, Math.PI * 2);
                ctx.fill();
                ctx.stroke();
                ctx.restore();
            });
        }
        if (ov.absorptions && Array.isArray(fm.absorptions) && fm.absorptions.length) {
            fm.absorptions.forEach((a) => {
                const idx = candleIndexByTime[a.time];
                if (idx === undefined) return;
                const x = candleX0 + idx * barSpacing + barSpacing / 2;
                const y = a.side === 'BULL'
                    ? Math.min(priceBottomY - 8, yOf(a.price) + 12)
                    : Math.max(padTop + 8, yOf(a.price) - 12);
                ctx.save();
                ctx.fillStyle = a.side === 'BULL' ? '#facc15' : '#fb923c';
                ctx.strokeStyle = '#090d0a';
                ctx.lineWidth = 1;
                ctx.beginPath();
                ctx.moveTo(x, y - 4.5);
                ctx.lineTo(x + 4.5, y);
                ctx.lineTo(x, y + 4.5);
                ctx.lineTo(x - 4.5, y);
                ctx.closePath();
                ctx.fill();
                ctx.stroke();
                ctx.restore();
            });
        }
        if (ov.exhaustions && Array.isArray(fm.exhaustions) && fm.exhaustions.length) {
            ctx.save();
            ctx.font = 'bold 9px ui-monospace, SFMono-Regular, Menlo, monospace';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            fm.exhaustions.forEach((ex) => {
                const idx = candleIndexByTime[ex.time];
                if (idx === undefined) return;
                const x = candleX0 + idx * barSpacing + barSpacing / 2;
                const y = ex.side === 'TOP'
                    ? Math.max(padTop + 10, yOf(ex.price) - 14)
                    : Math.min(priceBottomY - 10, yOf(ex.price) + 14);
                ctx.fillStyle = 'rgba(249, 115, 22, 0.9)';
                ctx.beginPath();
                ctx.arc(x, y, 5.5, 0, Math.PI * 2);
                ctx.fill();
                ctx.fillStyle = '#090d0a';
                ctx.fillText('E', x, y + 0.5);
            });
            ctx.restore();
        }
        // Double-ring ◎ marker for strict LIMIT ABSORPTION (Market Δ + DOM30 Iceberg/Reload + Price Stall)
        if (ov.limitAbs && Array.isArray(fm.limit_absorptions) && fm.limit_absorptions.length) {
            fm.limit_absorptions.forEach((la) => {
                const idx = candleIndexByTime[la.time];
                if (idx === undefined) return;
                const x = candleX0 + idx * barSpacing + barSpacing / 2;
                const y = la.side === 'BULL'
                    ? Math.min(priceBottomY - 10, yOf(la.price) + 14)
                    : Math.max(padTop + 10, yOf(la.price) - 14);
                const strokeCol = la.side === 'BULL' ? '#22d3ee' : '#fb923c';
                ctx.save();
                ctx.strokeStyle = strokeCol;
                ctx.lineWidth = 2;
                ctx.beginPath();
                ctx.arc(x, y, 8.5, 0, Math.PI * 2);
                ctx.stroke();
                ctx.strokeStyle = '#facc15';
                ctx.lineWidth = 1.2;
                ctx.beginPath();
                ctx.arc(x, y, 4.5, 0, Math.PI * 2);
                ctx.stroke();
                ctx.restore();
            });
        }

        // 4c. Overlay #6: Per-Candle Delta Strip (synced directly under candles)
        if (ov.candleDelta && stripH > 0) {
            const stripMidY = stripTopY + stripH / 2;
            let maxBarAbsD = 1;
            candles.forEach((c) => {
                const a = Math.abs(c.delta || 0);
                if (a > maxBarAbsD) maxBarAbsD = a;
            });

            ctx.fillStyle = 'rgba(0, 0, 0, 0.25)';
            ctx.fillRect(candleX0, stripTopY, candleW, stripH);
            ctx.strokeStyle = 'rgba(148, 163, 184, 0.2)';
            ctx.beginPath();
            ctx.moveTo(candleX0, stripMidY);
            ctx.lineTo(candleX0 + candleW, stripMidY);
            ctx.stroke();

            ctx.font = 'bold 9px ui-monospace, SFMono-Regular, Menlo, monospace';
            ctx.fillStyle = 'rgba(148, 163, 184, 0.7)';
            ctx.textAlign = 'left';
            ctx.fillText('BAR DELTA', candleX0 + 4, stripTopY + 8);

            const maxHalf = (stripH / 2) - 4;
            candles.forEach((c, idx) => {
                const x = candleX0 + idx * barSpacing + barSpacing / 2;
                const d = c.delta || 0;
                const h = Math.max(1, (Math.abs(d) / maxBarAbsD) * maxHalf);
                ctx.fillStyle = d >= 0 ? 'rgba(34, 197, 94, 0.85)' : 'rgba(239, 68, 68, 0.85)';
                if (d >= 0) ctx.fillRect(x - bodyW / 2, stripMidY - h, bodyW, h);
                else ctx.fillRect(x - bodyW / 2, stripMidY, bodyW, h);
            });
        }

        // 4d. Overlay #1: Cumulative Volume Delta (CVD) Sub-Chart
        if (ov.cvd && cvdH > 0) {
            let minCvd = Infinity;
            let maxCvd = -Infinity;
            candles.forEach((c) => {
                if (c.cvd < minCvd) minCvd = c.cvd;
                if (c.cvd > maxCvd) maxCvd = c.cvd;
            });
            if (minCvd === maxCvd) {
                minCvd -= 100;
                maxCvd += 100;
            }
            const cvdSpan = maxCvd - minCvd;
            const yCvd = (v) => cvdTopY + 10 + ((maxCvd - v) / cvdSpan) * (cvdH - 18);

            ctx.fillStyle = 'rgba(0, 0, 0, 0.28)';
            ctx.fillRect(candleX0, cvdTopY, candleW, cvdH);
            ctx.strokeStyle = 'rgba(52, 211, 153, 0.16)';
            ctx.strokeRect(candleX0, cvdTopY, candleW, cvdH);

            // Zero line if inside range
            if (minCvd <= 0 && maxCvd >= 0) {
                const zy = yCvd(0);
                ctx.save();
                ctx.setLineDash([3, 3]);
                ctx.strokeStyle = 'rgba(148, 163, 184, 0.35)';
                ctx.beginPath();
                ctx.moveTo(candleX0, zy);
                ctx.lineTo(candleX0 + candleW, zy);
                ctx.stroke();
                ctx.restore();
            }

            const lastCvd = candles[candles.length - 1].cvd || 0;
            const cvdColor = lastCvd >= 0 ? '#34d399' : '#fb7185';
            ctx.strokeStyle = cvdColor;
            ctx.lineWidth = 1.6;
            ctx.beginPath();
            candles.forEach((c, idx) => {
                const x = candleX0 + idx * barSpacing + barSpacing / 2;
                const y = yCvd(c.cvd);
                if (idx === 0) ctx.moveTo(x, y);
                else ctx.lineTo(x, y);
            });
            ctx.stroke();

            const cvdLabel = `CVD: ${fmtSigned(lastCvd)}`;
            ctx.font = 'bold 9px ui-monospace, SFMono-Regular, Menlo, monospace';
            const cvdLw = ctx.measureText(cvdLabel).width + 10;
            ctx.fillStyle = 'rgba(6, 16, 11, 0.88)';
            ctx.fillRect(candleX0 + 4, cvdTopY + 3, cvdLw, 14);
            ctx.fillStyle = cvdColor;
            ctx.textAlign = 'left';
            ctx.fillText(cvdLabel, candleX0 + 9, cvdTopY + 10);

            ctx.textAlign = 'left';
            ctx.fillStyle = 'rgba(226, 232, 240, 0.65)';
            ctx.fillText(fmtSigned(maxCvd), W - axisW + 8, cvdTopY + 12);
            ctx.fillText(fmtSigned(minCvd), W - axisW + 8, cvdTopY + cvdH - 8);
        }

        // X-axis time labels
        ctx.fillStyle = 'rgba(148, 163, 184, 0.75)';
        ctx.font = '10px ui-monospace, SFMono-Regular, Menlo, monospace';
        ctx.textAlign = 'center';
        const labelEvery = Math.max(1, Math.ceil(candles.length / 8));
        for (let i = 0; i < candles.length; i += labelEvery) {
            const x = candleX0 + i * barSpacing + barSpacing / 2;
            ctx.fillText(candles[i].time, x, H - 10);
        }

        // 5. Volume Profile & Delta Profile Horizontal Bars (shared price bucket height)
        const pxPerStep = Math.max(2.5, Math.abs(yOf(0) - yOf(step)));
        const rowH = Math.max(2, pxPerStep - 1.2);
        const halfDeltaW = deltaW / 2 - 4;

        json.profile.forEach((p) => {
            const yCenter = yOf(p.price);
            const yTop = yCenter - rowH / 2;

            // Volume bar (extends right from volX0)
            const vLen = Math.max(1, (p.vol_pct / 100) * (volW - 4));
            if (p.is_poc || p.is_hvn) {
                ctx.fillStyle = p.is_poc ? '#fbbf24' : '#d97706';
            } else {
                ctx.fillStyle = 'rgba(156, 163, 175, 0.62)';
            }
            ctx.fillRect(volX0 + 1, yTop, vLen, rowH);

            // Delta diverging bar (right = emerald buyers, left = deep red sellers)
            const dLen = Math.max(1, (p.delta_pct / 100) * halfDeltaW);
            if (p.delta >= 0) {
                ctx.fillStyle = p.is_deep_delta ? '#10b981' : 'rgba(34, 197, 94, 0.8)';
                ctx.fillRect(deltaZeroX + 1, yTop, dLen, rowH);
            } else {
                ctx.fillStyle = p.is_deep_delta ? '#ef4444' : 'rgba(220, 38, 38, 0.82)';
                ctx.fillRect(deltaZeroX - dLen - 1, yTop, dLen, rowH);
            }
        });

        // 6. Absorption dashed reference line + pill (like NO LOWER LOW in video)
        const ab = json.absorption;
        if (ab && ab.level_ref != null) {
            const refY = yOf(ab.level_ref);
            ctx.save();
            ctx.setLineDash([4, 4]);
            ctx.strokeStyle = 'rgba(255, 255, 255, 0.65)';
            ctx.lineWidth = 1.2;
            ctx.beginPath();
            ctx.moveTo(candleX0, refY);
            ctx.lineTo(candleX0 + candleW, refY);
            ctx.stroke();
            ctx.restore();

            const tagText = ab.level_text || 'KEY LEVEL';
            ctx.font = 'bold 10px ui-monospace, SFMono-Regular, Menlo, monospace';
            const tw = ctx.measureText(tagText).width + 14;
            // Place on the right side of the candle pane so it never overlaps BIG VOLUME NODE on the left
            const lx = candleX0 + candleW - tw - 10;
            ctx.fillStyle = '#f8fafc';
            ctx.fillRect(lx, refY + 4, tw, 17);
            ctx.fillStyle = '#090d0a';
            ctx.textAlign = 'left';
            ctx.fillText(tagText, lx + 7, refY + 12.5);
        }

        // 7. Current Price Pill on right axis
        const lastP = candles[candles.length - 1].close;
        const lastY = yOf(lastP);
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(W - axisW + 2, lastY - 10, axisW - 6, 20);
        ctx.fillStyle = '#090d0a';
        ctx.font = 'bold 11px ui-monospace, SFMono-Regular, Menlo, monospace';
        ctx.textAlign = 'center';
        ctx.fillText(fmtPrice(lastP), W - axisW + (axisW - 2) / 2, lastY);

        // 8. Interactive Crosshair Row + Candle Highlight + Detailed Marker Tooltip
        if (state.hoverY !== null && state.hoverY >= padTop && state.hoverY <= priceBottomY) {
            const hoverPriceRaw = priceOf(state.hoverY);
            const snappedPrice = Math.round(hoverPriceRaw / step) * step;
            const sy = yOf(snappedPrice);

            // Horizontal level highlight across all 3 columns
            ctx.fillStyle = 'rgba(52, 211, 153, 0.12)';
            ctx.fillRect(candleX0, sy - Math.max(4, rowH / 2), W - axisW - candleX0, Math.max(8, rowH));
            ctx.strokeStyle = 'rgba(52, 211, 153, 0.55)';
            ctx.lineWidth = 1;
            ctx.beginPath();
            ctx.moveTo(candleX0, sy);
            ctx.lineTo(W - axisW, sy);
            ctx.stroke();

            // Detect hovered candle when mouse is inside the candle pane
            const candleSec = document.getElementById('tt-candle-sec');
            const markersDiv = document.getElementById('tt-markers');
            const inCandlePane = state.hoverX !== null && state.hoverX >= candleX0 && state.hoverX <= candleX0 + candleW;

            if (inCandlePane && candles.length > 0) {
                const cIdx = Math.max(0, Math.min(candles.length - 1, Math.floor((state.hoverX - candleX0) / barSpacing)));
                const hc = candles[cIdx];
                const hx = candleX0 + cIdx * barSpacing + barSpacing / 2;

                // Subtle vertical crosshair line on hovered candle
                ctx.save();
                ctx.setLineDash([3, 3]);
                ctx.strokeStyle = 'rgba(148, 163, 184, 0.45)';
                ctx.lineWidth = 1;
                ctx.beginPath();
                ctx.moveTo(hx, padTop);
                ctx.lineTo(hx, priceBottomY);
                ctx.stroke();
                ctx.restore();

                candleSec.classList.remove('hidden');
                document.getElementById('tt-time').textContent = `Candle ${hc.time} (${(json.tf || state.tf).toUpperCase()})`;
                const cdEl = document.getElementById('tt-cdelta');
                cdEl.textContent = `Δ ${fmtSigned(hc.delta)}`;
                cdEl.className = 'font-bold text-[10px] ' + (hc.delta >= 0 ? 'text-emerald-400' : 'text-rose-400');
                document.getElementById('tt-ohlc').textContent =
                    `O ${hc.open.toFixed(1)} | H ${hc.high.toFixed(1)} | L ${hc.low.toFixed(1)} | C ${hc.close.toFixed(1)}`;
                document.getElementById('tt-cvol').textContent =
                    `Vol ${fmtNum(hc.volume)} | CVD ${fmtSigned(hc.cvd)}`;

                // Collect every active marker belonging to this candle with explicit BULLISH / BEARISH VIEW pills
                const viewPill = (kind) => {
                    if (kind === 'BULL') return `<span class="inline-block ml-1 px-1 py-0 rounded bg-emerald-500/25 border border-emerald-400/60 text-emerald-300 text-[8.5px] font-black uppercase">▲ BULLISH VIEW</span>`;
                    if (kind === 'BEAR') return `<span class="inline-block ml-1 px-1 py-0 rounded bg-rose-500/25 border border-rose-400/60 text-rose-300 text-[8.5px] font-black uppercase">▼ BEARISH VIEW</span>`;
                    return `<span class="inline-block ml-1 px-1 py-0 rounded bg-slate-700/70 border border-slate-500/60 text-slate-200 text-[8.5px] font-black uppercase">⚖ NEUTRAL</span>`;
                };

                const items = [];
                const fm = json.flow_markers || {};

                if (ov.limitAbs && Array.isArray(fm.limit_absorptions)) {
                    const laHit = fm.limit_absorptions.find((x) => x.time === hc.time);
                    if (laHit) {
                        const isBull = laHit.side === 'BULL';
                        items.push(`<div class="${isBull ? 'text-cyan-200' : 'text-orange-200'} leading-tight"><strong>◎ LIMIT ABSORPTION (${isBull ? 'Buy Wall' : 'Sell Wall'})</strong>${viewPill(isBull ? 'BULL' : 'BEAR')}<div class="text-[9.5px] text-slate-200">${escapeHtml(laHit.reason)}</div></div>`);
                    }
                }

                if (ov.bubbles && Array.isArray(fm.bubbles)) {
                    const b = fm.bubbles.find((x) => x.time === hc.time);
                    if (b) {
                        const isBull = b.side === 'BUY';
                        const sideCol = isBull ? 'text-emerald-300' : 'text-rose-300';
                        const expect = isBull
                            ? 'Expect upside continuation unless next candle absorbs it.'
                            : 'Expect downside continuation unless next candle absorbs it.';
                        items.push(`<div class="${sideCol} leading-tight"><strong>○ Big Trade Bubble (${b.rel_vol}x avg)</strong>${viewPill(isBull ? 'BULL' : 'BEAR')}<div class="text-[9.5px] text-slate-300">Large ${isBull ? 'buy-side' : 'sell-side'} burst (${fmtNum(b.volume)} qty, Δ ${fmtSigned(b.delta)}). ${expect}</div></div>`);
                    }
                }

                if (ov.absorptions && Array.isArray(fm.absorptions)) {
                    const a = fm.absorptions.find((x) => x.time === hc.time);
                    if (a) {
                        const isBull = a.side === 'BULL';
                        const col = isBull ? 'text-amber-300' : 'text-orange-300';
                        const desc = isBull
                            ? `Heavy selling (Δ ${fmtSigned(a.delta)}) failed to drop price — buyers absorbed supply. Expect bounce/reversal up.`
                            : `Heavy buying (Δ ${fmtSigned(a.delta)}) failed to lift price — sellers absorbed demand. Expect pullback/reversal down.`;
                        items.push(`<div class="${col} leading-tight"><strong>◆ Absorption</strong>${viewPill(isBull ? 'BULL' : 'BEAR')}<div class="text-[9.5px] text-slate-300">${desc}</div></div>`);
                    }
                }

                if (ov.exhaustions && Array.isArray(fm.exhaustions)) {
                    const ex = fm.exhaustions.find((x) => x.time === hc.time);
                    if (ex) {
                        const isBull = ex.side === 'BOT';
                        const desc = isBull
                            ? 'Sellers exhausted at new low with long lower wick rejection. Expect rebound/reversal up.'
                            : 'Buyers exhausted at new high with long upper wick rejection. Expect pullback/reversal down.';
                        items.push(`<div class="text-orange-300 leading-tight"><strong>E Exhaustion (${isBull ? 'Bottom' : 'Top'})</strong>${viewPill(isBull ? 'BULL' : 'BEAR')}<div class="text-[9.5px] text-slate-300">${desc}</div></div>`);
                    }
                }

                if (ov.dom && Array.isArray(json.dom_events)) {
                    const tfMin = parseInt((json.tf || '1m').replace(/[^0-9]/g, ''), 10) || 1;
                    const openMins = 9 * 60 + 15;
                    const domMatches = json.dom_events.filter((ev) => {
                        const p = ev.time.split(':');
                        if (p.length < 2) return false;
                        const mm = (parseInt(p[0], 10) * 60) + parseInt(p[1], 10);
                        const bucketM = mm >= openMins && tfMin > 1
                            ? openMins + Math.floor((mm - openMins) / tfMin) * tfMin
                            : Math.floor(mm / tfMin) * tfMin;
                        const bKey = `${String(Math.floor(bucketM / 60)).padStart(2, '0')}:${String(bucketM % 60).padStart(2, '0')}`;
                        return bKey === hc.time;
                    });

                    const iceCnt = domMatches.reduce((s, x) => s + (x.iceberg || 0), 0);
                    const relCnt = domMatches.reduce((s, x) => s + (x.reload || 0), 0);
                    const spfCnt = domMatches.reduce((s, x) => s + (x.spoof || 0), 0);
                    const maxIcePct = domMatches.reduce((m, x) => Math.max(m, x.ice_pct || 0), 0);
                    const lastObi = domMatches.length ? domMatches[domMatches.length - 1].obi : null;
                    const obiView = lastObi != null ? (lastObi >= 1.1 ? 'BULL' : (lastObi <= 0.9 ? 'BEAR' : 'NEUTRAL')) : 'NEUTRAL';

                    if (iceCnt > 0 || relCnt > 0) {
                        const iceExpect = obiView === 'BULL'
                            ? 'Bid-side hidden support defending level — favors upside.'
                            : (obiView === 'BEAR'
                                ? 'Ask-side hidden supply capping level — favors downside.'
                                : 'Two-sided reloading — wait for breakout direction.');
                        items.push(`<div class="text-cyan-300 leading-tight"><strong>● Iceberg / Reload (${iceCnt + relCnt}x)</strong>${viewPill(obiView)}<div class="text-[9.5px] text-slate-300">${iceExpect}${maxIcePct ? ` (score ${maxIcePct}%)` : ''}${lastObi != null ? ` • OBI ${lastObi}` : ''}</div></div>`);
                    }
                    if (spfCnt > 0) {
                        const spfExpect = obiView === 'BULL'
                            ? 'Fake wall pulled while bids dominate — often clears path up.'
                            : (obiView === 'BEAR'
                                ? 'Fake wall pulled while asks dominate — often clears path down.'
                                : 'Liquidity pulled before fill — watch for fakeout/whipsaw.');
                        items.push(`<div class="text-fuchsia-300 leading-tight"><strong>▲ Spoof Wall (${spfCnt}x)</strong>${viewPill(obiView)}<div class="text-[9.5px] text-slate-300">${spfExpect}${lastObi != null ? ` • OBI ${lastObi}` : ''}</div></div>`);
                    }
                }

                if (items.length > 0) {
                    markersDiv.innerHTML = items.join('');
                    markersDiv.classList.remove('hidden');
                } else {
                    markersDiv.innerHTML = '';
                    markersDiv.classList.add('hidden');
                }
            } else {
                candleSec.classList.add('hidden');
                markersDiv.classList.add('hidden');
            }

            // Lookup exact horizontal price-level profile bucket
            const bucket = json.profile.find((p) => Math.abs(p.price - snappedPrice) < step * 0.49);
            document.getElementById('tt-price').textContent = `Level: ${fmtPrice(snappedPrice)}`;
            if (bucket) {
                document.getElementById('tt-vol').textContent = `Profile Vol: ${fmtNum(bucket.volume)}${bucket.is_poc ? ' (POC)' : (bucket.is_hvn ? ' (HVN)' : '')}`;
                document.getElementById('tt-split').textContent = `Buy ${fmtNum(bucket.buy_vol)} | Sell ${fmtNum(bucket.sell_vol)}`;
                const ttD = document.getElementById('tt-delta');
                ttD.textContent = `Level Delta: ${fmtSigned(bucket.delta)}`;
                ttD.className = 'font-bold ' + (bucket.delta >= 0 ? 'text-emerald-400' : 'text-rose-400');
            } else {
                document.getElementById('tt-vol').textContent = 'Profile Vol: 0';
                document.getElementById('tt-split').textContent = 'Buy 0 | Sell 0';
                document.getElementById('tt-delta').textContent = 'Level Delta: 0';
                document.getElementById('tt-delta').className = 'font-bold text-slate-400';
            }

            tooltip.classList.remove('hidden');
            const ttH = tooltip.offsetHeight || 160;
            const ttW = tooltip.offsetWidth || 300;
            let tx = (state.hoverX || 40) + 18;
            if (tx + ttW > W - 12) tx = Math.max(12, (state.hoverX || 40) - ttW - 18);
            const ty = Math.min(H - ttH - 12, Math.max(12, state.hoverY - 24));
            tooltip.style.left = `${tx}px`;
            tooltip.style.top = `${ty}px`;
        } else {
            tooltip.classList.add('hidden');
        }
    }

    // Event Wiring
    document.getElementById('vdp-symbol').addEventListener('change', (e) => {
        state.symbol = e.target.value;
        state.step = state.symbol === 'BANKNIFTY' ? 10 : 5;
        document.getElementById('vdp-step').value = String(state.step);
        fetchData();
    });
    document.getElementById('vdp-date').addEventListener('change', (e) => {
        state.date = e.target.value;
        fetchData();
    });
    document.getElementById('vdp-step').addEventListener('change', (e) => {
        state.step = parseFloat(e.target.value) || 5;
        fetchData();
    });
    document.getElementById('vdp-window').addEventListener('change', (e) => {
        state.window = e.target.value;
        fetchData();
    });
    document.getElementById('vdp-refresh-interval').addEventListener('change', (e) => {
        state.refreshMs = parseInt(e.target.value, 10) || 0;
        scheduleAutoRefresh();
    });
    document.getElementById('vdp-refresh-btn').addEventListener('click', () => fetchData());

    document.getElementById('vdp-alert-toggle').addEventListener('click', (e) => {
        state.alertEnabled = !state.alertEnabled;
        const btn = e.currentTarget;
        if (state.alertEnabled) {
            btn.textContent = '🔔 Alert: ON';
            btn.className = 'px-2.5 py-1 rounded bg-amber-500/20 hover:bg-amber-500/30 border border-amber-400/60 text-amber-200 text-xs font-bold cursor-pointer transition';
        } else {
            btn.textContent = '🔕 Alert: OFF';
            btn.className = 'px-2.5 py-1 rounded bg-slate-800/80 hover:bg-slate-700 border border-slate-600/70 text-slate-300 text-xs font-bold cursor-pointer transition';
            document.getElementById('vdp-toast').classList.add('hidden');
        }
    });

    // Fullscreen Toggle for Chart Stage (keeps Pop-up Toast & Latest Commentary Ribbon ABOVE!)
    let isVdpFullscreen = false;
    const stageEl = document.getElementById('vdp-stage');
    const fsBtn = document.getElementById('vdp-fullscreen-btn');
    function setVdpFullscreen(on) {
        isVdpFullscreen = !!on;
        if (isVdpFullscreen) {
            stageEl.classList.add('fixed', 'inset-0', 'z-[9000]', 'rounded-none');
            stageEl.classList.remove('rounded-xl', 'relative');
            wrap.style.height = 'auto';
            fsBtn.textContent = '✕ Exit Fullscreen';
            document.body.style.overflow = 'hidden';
        } else {
            stageEl.classList.remove('fixed', 'inset-0', 'z-[9000]', 'rounded-none');
            stageEl.classList.add('rounded-xl', 'relative');
            wrap.style.height = '620px';
            fsBtn.textContent = '⛶ Fullscreen';
            document.body.style.overflow = '';
        }
        setTimeout(drawChart, 40);
    }
    fsBtn.addEventListener('click', () => setVdpFullscreen(!isVdpFullscreen));
    window.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && isVdpFullscreen) {
            setVdpFullscreen(false);
        }
    });

    document.getElementById('toast-close').addEventListener('click', () => {
        document.getElementById('vdp-toast').classList.add('hidden');
    });

    // Backtest Replay Controls
    document.getElementById('vdp-backtest-btn').addEventListener('click', () => {
        if (state.replayMode) exitBacktestMode();
        else enterBacktestMode();
    });
    document.getElementById('rp-exit').addEventListener('click', () => exitBacktestMode());
    document.getElementById('rp-start').addEventListener('click', () => {
        stopReplayAutoPlay();
        state.replayIndex = 0;
        state.lastAlertKey = '__RESET__';
        updateReplayUI();
        if (state.replaySlots.length) fetchData(false, state.replaySlots[0]);
    });
    document.getElementById('rp-prev').addEventListener('click', () => stepReplay(-1));
    document.getElementById('rp-next').addEventListener('click', () => stepReplay(1));
    document.getElementById('rp-end').addEventListener('click', () => {
        stopReplayAutoPlay();
        if (!state.replaySlots.length) return;
        state.replayIndex = state.replaySlots.length - 1;
        updateReplayUI();
        fetchData(false, state.replaySlots[state.replayIndex]);
    });
    document.getElementById('rp-slider').addEventListener('input', (e) => {
        stopReplayAutoPlay();
        state.replayIndex = parseInt(e.target.value, 10) || 0;
        updateReplayUI();
    });
    document.getElementById('rp-slider').addEventListener('change', (e) => {
        state.replayIndex = parseInt(e.target.value, 10) || 0;
        updateReplayUI();
        if (state.replaySlots[state.replayIndex]) {
            fetchData(false, state.replaySlots[state.replayIndex]);
        }
    });
    document.getElementById('rp-play').addEventListener('click', () => {
        if (state.replayPlaying) {
            stopReplayAutoPlay();
            return;
        }
        state.replayPlaying = true;
        document.getElementById('rp-play').textContent = '⏸ Pause';
        const speed = parseInt(document.getElementById('rp-speed').value, 10) || 1200;
        state.replayTimer = setInterval(() => stepReplay(1), speed);
    });
    document.getElementById('rp-speed').addEventListener('change', () => {
        if (state.replayPlaying) {
            stopReplayAutoPlay();
            document.getElementById('rp-play').click();
        }
    });

    // Keyboard shortcuts during Backtest Replay
    window.addEventListener('keydown', (e) => {
        if (!state.replayMode) return;
        if (['INPUT', 'SELECT', 'TEXTAREA'].includes(e.target.tagName)) return;
        if (e.key === 'ArrowRight') {
            e.preventDefault();
            stepReplay(1);
        } else if (e.key === 'ArrowLeft') {
            e.preventDefault();
            stepReplay(-1);
        } else if (e.key === ' ') {
            e.preventDefault();
            document.getElementById('rp-play').click();
        }
    });

    document.querySelectorAll('.vdp-tf-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('.vdp-tf-btn').forEach((b) => {
                b.classList.remove('vdp-pill-active');
                b.classList.add('text-slate-400');
            });
            btn.classList.add('vdp-pill-active');
            btn.classList.remove('text-slate-400');
            state.tf = btn.dataset.tf;
            fetchData();
        });
    });

    document.querySelectorAll('.vdp-filter-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('.vdp-filter-btn').forEach((b) => b.classList.remove('vdp-pill-active'));
            btn.classList.add('vdp-pill-active');
            state.filter = btn.dataset.filter;
            if (state.data && state.data.commentary) {
                renderCommentary(state.data.commentary);
            }
        });
    });

    canvas.addEventListener('mousemove', (e) => {
        const r = canvas.getBoundingClientRect();
        state.hoverX = e.clientX - r.left;
        state.hoverY = e.clientY - r.top;
        drawChart();
    });
    canvas.addEventListener('mouseleave', () => {
        state.hoverX = null;
        state.hoverY = null;
        tooltip.classList.add('hidden');
        drawChart();
    });
    window.addEventListener('resize', () => drawChart());

    // Overlay Settings Popover wiring (persisted to localStorage)
    syncOverlayCheckboxes();
    const ovBtn = document.getElementById('vdp-overlays-btn');
    const ovMenu = document.getElementById('vdp-overlays-menu');
    ovBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        ovMenu.classList.toggle('hidden');
    });
    ovMenu.addEventListener('click', (e) => e.stopPropagation());
    document.addEventListener('click', () => ovMenu.classList.add('hidden'));

    function applyOverlayRefresh() {
        saveOverlays();
        if (state.data) {
            renderOutcomeStats(state.data.outcome_stats || null);
            renderCommentary(state.data.commentary || []);
        }
        drawChart();
    }

    document.querySelectorAll('.vdp-ov-chk').forEach((chk) => {
        chk.addEventListener('change', () => {
            state.overlays[chk.dataset.ov] = chk.checked;
            applyOverlayRefresh();
        });
    });
    document.getElementById('ov-all-on').addEventListener('click', () => {
        Object.keys(state.overlays).forEach((k) => { state.overlays[k] = true; });
        syncOverlayCheckboxes();
        applyOverlayRefresh();
    });
    document.getElementById('ov-all-off').addEventListener('click', () => {
        Object.keys(state.overlays).forEach((k) => { state.overlays[k] = false; });
        syncOverlayCheckboxes();
        applyOverlayRefresh();
    });

    // Initial load + start auto-refresh
    fetchData();
    scheduleAutoRefresh();
})();
</script>
@endpush
