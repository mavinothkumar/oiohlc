@extends('layouts.app')

@section('title', 'Dual-Index Confluence Scorecard | NIFTY × BN')

@push('styles')
<style>
    body { background: #070b14 !important; color: #e2e8f0; }
    .custom-scroll::-webkit-scrollbar { width: 5px; height: 5px; }
    .custom-scroll::-webkit-scrollbar-track { background: #0b1120; }
    .custom-scroll::-webkit-scrollbar-thumb { background: #334155; border-radius: 4px; }
    @keyframes pulse-lock {
        0%, 100% { box-shadow: 0 0 0 0 rgba(251, 191, 36, 0.35), 0 0 28px rgba(16, 185, 129, 0.25); }
        50% { box-shadow: 0 0 0 6px rgba(251, 191, 36, 0), 0 0 42px rgba(251, 191, 36, 0.45); }
    }
    .dual-lock-glow { animation: pulse-lock 2s infinite; }
    @keyframes pulse-lead {
        0%, 100% { box-shadow: 0 0 18px rgba(245, 158, 11, 0.25); }
        50% { box-shadow: 0 0 32px rgba(245, 158, 11, 0.5); }
    }
    .lead-lag-glow { animation: pulse-lead 2.4s infinite; }
</style>
@endpush

@section('content')
<div class="w-full px-3 py-2 space-y-3 text-slate-100">

    {{-- Top Enterprise Header Bar --}}
    <div class="flex flex-wrap items-center justify-between gap-2 bg-[#0d1424] border border-slate-800 rounded-xl px-3 py-2 shadow-lg">
        <div class="flex items-center gap-3">
            <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 rounded bg-gradient-to-r from-sky-600 to-amber-500 text-[10px] font-black tracking-wider text-slate-950 uppercase">LIVE CONFLUENCE</span>
                <h1 class="text-sm sm:text-base font-black tracking-tight text-white">NIFTY × BN Dual-Index Scorecard</h1>
            </div>
            <div class="hidden md:flex items-center gap-1.5 text-[11px]">
                <a href="{{ url('/nifty-multi-timeframe-monitor-v2') }}" class="px-2 py-0.5 rounded bg-sky-500/15 border border-sky-500/40 text-sky-300 hover:bg-sky-500/25 font-bold">NIFTY V2 ↗</a>
                <a href="{{ url('/banknifty-multi-timeframe-v2') }}" class="px-2 py-0.5 rounded bg-indigo-500/15 border border-indigo-500/40 text-indigo-300 hover:bg-indigo-500/25 font-bold">BN V2 ↗</a>
                <a href="{{ url('/dual-index-thesis') }}" class="px-2 py-0.5 rounded bg-emerald-500/15 border border-emerald-500/40 text-emerald-300 hover:bg-emerald-500/25 font-bold">Thesis V2 ↗</a>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 text-[11px]">
            <label class="flex items-center gap-1 text-slate-400">
                <span>Date</span>
                <select id="dc-date" class="bg-slate-950 border border-slate-700 rounded px-2 py-1 text-slate-100 font-mono text-[11px]">
                    @foreach($availableDates as $d)
                        <option value="{{ $d }}" {{ $d === $selectedDate ? 'selected' : '' }}>{{ $d }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex items-center gap-1 text-slate-400">
                <span>As-Of</span>
                <input id="dc-asof" type="time" class="bg-slate-950 border border-slate-700 rounded px-1.5 py-0.5 text-slate-100 font-mono text-[11px]" title="Optional replay cutoff (HH:MM IST)">
            </label>
            <label class="flex items-center gap-1 text-slate-400">
                <span>Poll</span>
                <select id="dc-poll" class="bg-slate-950 border border-slate-700 rounded px-1.5 py-1 text-slate-100 text-[11px]">
                    <option value="10000" selected>10s</option>
                    <option value="30000">30s</option>
                    <option value="60000">60s</option>
                    <option value="0">Off</option>
                </select>
            </label>
            <button id="dc-sound-btn" type="button" class="px-2.5 py-1 rounded bg-emerald-600/20 border border-emerald-500/50 text-emerald-300 font-bold cursor-pointer hover:bg-emerald-600/30">🔔 Sound ON</button>
            <button id="dc-test-sound" type="button" class="px-2 py-1 rounded bg-slate-800 border border-slate-700 text-slate-300 hover:bg-slate-700 font-semibold cursor-pointer" title="Test Dual-Lock Alarm Sound">Test</button>
            <button id="dc-fullscreen-btn" type="button" class="px-2.5 py-1 rounded bg-slate-800 border border-slate-600 text-slate-200 hover:bg-slate-700 font-bold cursor-pointer">⛶ Full</button>
            <button id="dc-scan-btn" type="button" class="px-2.5 py-1 rounded bg-amber-500 hover:bg-amber-400 text-slate-950 font-black cursor-pointer">⚡ Scan &amp; Save</button>
        </div>
    </div>

    {{-- Top Full-Width 5-Minute Backtrack Timeline (09:15 → 15:30 IST) --}}
    <section class="bg-[#0d1424] border border-slate-800 rounded-xl overflow-hidden shadow-lg">
        <div class="px-3 py-1.5 bg-slate-950 border-b border-slate-800 flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2 flex-wrap">
                <span class="text-[10.5px] font-black uppercase tracking-wider text-cyan-300">🕒 09:15 → 15:30 Timeline</span>
                <span id="bt-count" class="text-[9.5px] font-mono px-1.5 py-0.5 rounded bg-slate-900 border border-slate-700 text-slate-300">0 bars</span>
                <span id="bt-ce-cnt" class="text-[9.5px] font-mono font-black px-1.5 py-0.5 rounded bg-emerald-950 border border-emerald-400/70 text-emerald-300" title="DUAL LOCKED Bullish (BUY CE)">CE: 0</span>
                <span id="bt-pe-cnt" class="text-[9.5px] font-mono font-black px-1.5 py-0.5 rounded bg-rose-950 border border-rose-400/70 text-rose-300" title="DUAL LOCKED Bearish (BUY PE)">PE: 0</span>
                <span id="bt-lead-cnt" class="text-[9.5px] font-mono font-bold px-1.5 py-0.5 rounded bg-amber-950/70 border border-amber-400/60 text-amber-300" title="Lead-Lag / Momentum Ignition (PREPARE CE/PE)">Lead: 0</span>
                <span id="bt-conf-cnt" class="text-[9.5px] font-mono font-bold px-1.5 py-0.5 rounded bg-purple-950/70 border border-purple-400/60 text-purple-300" title="Conflict Trap (NO TRADE)">⚔ 0</span>
                <span id="bt-selected-lbl" class="text-[9.5px] font-mono px-1.5 py-0.5 rounded bg-cyan-950/60 border border-cyan-500/40 text-cyan-200">LIVE</span>
            </div>
            <div class="flex flex-wrap items-center gap-2 text-[9px] font-bold">
                <span class="flex items-center gap-1" title="Dual-Locked Bullish"><span class="px-1 rounded-sm bg-emerald-400 text-slate-950 font-black text-[7.5px]">C</span>BUY CE</span>
                <span class="flex items-center gap-1" title="Dual-Locked Bearish"><span class="px-1 rounded-sm bg-rose-400 text-slate-950 font-black text-[7.5px]">P</span>BUY PE</span>
                <span class="flex items-center gap-1" title="Combined >= +20"><span class="w-2.5 h-2.5 rounded-sm bg-emerald-500/80"></span>Bull</span>
                <span class="flex items-center gap-1" title="Combined <= -20"><span class="w-2.5 h-2.5 rounded-sm bg-rose-500/80"></span>Bear</span>
                <span class="flex items-center gap-1" title="Lead-Lag / Ignition"><span class="w-2.5 h-2.5 rounded-sm bg-amber-400"></span>Lead</span>
                <span class="flex items-center gap-1" title="Opposite Conflict Trap"><span class="w-2.5 h-2.5 rounded-sm bg-purple-500"></span>Conflict</span>
                <span class="flex items-center gap-1" title="Neutral / Chop"><span class="w-2.5 h-2.5 rounded-sm bg-slate-700"></span>Chop</span>
                <button id="bt-prev-btn" type="button" title="Previous 5m bar (←)" class="px-1.5 py-0.5 rounded bg-slate-800 hover:bg-slate-700 border border-slate-600 text-slate-200 cursor-pointer">◀</button>
                <button id="bt-next-btn" type="button" title="Next 5m bar (→)" class="px-1.5 py-0.5 rounded bg-slate-800 hover:bg-slate-700 border border-slate-600 text-slate-200 cursor-pointer">▶</button>
                <button id="bt-live-btn" type="button" class="px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 border border-slate-600 text-slate-200 cursor-pointer">Live</button>
            </div>
        </div>
        <div class="px-2.5 py-1.5">
            <div id="bt-strip" class="flex w-full gap-0.5 min-h-[28px] items-center">
                <span class="text-[10px] text-slate-500">Loading 5m timeline...</span>
            </div>
            <div id="bt-ruler" class="flex w-full justify-between text-[8.5px] font-mono text-slate-500 mt-1 px-0.5">
                <span>09:15</span><span>10:30</span><span>11:45</span><span>13:00</span><span>14:15</span><span>15:30</span>
            </div>
        </div>
    </section>

    {{-- 3-COLUMN LAYOUT: NIFTY (LEFT) | COMBINED SCORECARD (CENTER) | BN (RIGHT) --}}
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-3 items-start">

        {{-- ═════════ LEFT COLUMN: NIFTY ALERTS & TELEMETRY ONLY ═════════ --}}
        <section class="xl:col-span-4 space-y-2.5">
            <div class="bg-[#0d1424] border border-sky-500/40 rounded-xl overflow-hidden shadow-lg">
                <div class="px-3 py-2 bg-sky-950/40 border-b border-sky-500/30 flex items-center justify-between">
                    <div>
                        <div class="text-[10px] uppercase tracking-wider font-black text-sky-400">LEFT ENGINE • NIFTY ONLY</div>
                        <div class="text-sm font-black text-white flex items-center gap-2">
                            <span>NIFTY 50</span>
                            <span id="nf-spot" class="font-mono text-xs text-slate-300">--</span>
                        </div>
                    </div>
                    <div class="text-right">
                        <div id="nf-score" class="text-2xl font-black font-mono text-slate-200 leading-none">0</div>
                        <div id="nf-dir" class="text-[10px] font-black uppercase mt-0.5 text-slate-400">NEUTRAL</div>
                    </div>
                </div>
                <div id="nf-pillars" class="p-2.5 grid grid-cols-2 gap-2 text-[11px]"></div>
                <div class="px-2.5 pb-2.5">
                    <div class="text-[10px] font-black uppercase tracking-wider text-slate-400 mb-1">Active NIFTY Switches</div>
                    <div id="nf-switches" class="flex flex-wrap gap-1 max-h-24 overflow-y-auto custom-scroll"></div>
                </div>
            </div>

            <div class="bg-[#0d1424] border border-slate-800 rounded-xl overflow-hidden shadow-lg">
                <div class="px-3 py-1.5 bg-slate-950 border-b border-slate-800 flex items-center justify-between">
                    <span class="text-[11px] font-black uppercase tracking-wider text-sky-300">NIFTY Alerts Feed</span>
                    <span id="nf-alert-cnt" class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-slate-900 border border-slate-700 text-slate-300">0</span>
                </div>
                <div id="nf-alerts" class="p-2 space-y-1.5 max-h-[50vh] overflow-y-auto custom-scroll text-[11px]"></div>
            </div>
        </section>

        {{-- ═════════ CENTER COLUMN: OVERALL COMBINED SCORECARD ═════════ --}}
        <section class="xl:col-span-4 space-y-2.5">
            <div id="comb-card" class="bg-[#0d1424] border-2 border-slate-700 rounded-2xl overflow-hidden shadow-2xl transition-all duration-300">
                <div class="px-4 py-3 bg-slate-950/90 border-b border-slate-800 text-center">
                    <div class="text-[10px] uppercase tracking-[0.2em] font-black text-slate-400">COMBINED CONFLUENCE SCORECARD</div>
                    <div class="mt-1.5 flex items-center justify-center gap-2">
                        <span id="comb-badge" class="px-3 py-1 rounded-full text-xs font-black tracking-wider uppercase bg-slate-800 text-slate-300">WAITING</span>
                        <span id="comb-asof" class="text-[10px] font-mono text-slate-400">--:--</span>
                    </div>
                    {{-- Single CIBIL-Style Semicircular Readiness Gauge (0.5s Glance) --}}
                    <div class="mt-2 flex flex-col items-center">
                        <svg viewBox="0 0 220 124" class="w-56 h-auto overflow-visible">
                            <defs>
                                <linearGradient id="cibilGrad" x1="0%" y1="0%" x2="100%" y2="0%">
                                    <stop offset="0%" stop-color="#f43f5e"/>
                                    <stop offset="38%" stop-color="#f59e0b"/>
                                    <stop offset="72%" stop-color="#eab308"/>
                                    <stop offset="100%" stop-color="#10b981"/>
                                </linearGradient>
                            </defs>
                            <path d="M 20 106 A 90 90 0 0 1 200 106" fill="none" stroke="#1e293b" stroke-width="18" stroke-linecap="round"/>
                            <path d="M 20 106 A 90 90 0 0 1 200 106" fill="none" stroke="url(#cibilGrad)" stroke-width="18" stroke-linecap="round" opacity="0.92"/>
                            <text x="16" y="122" fill="#94a3b8" font-size="8.5" font-weight="700" font-family="ui-monospace">CHOP</text>
                            <text x="110" y="11" fill="#fbbf24" font-size="8.5" font-weight="700" text-anchor="middle" font-family="ui-monospace">WATCH</text>
                            <text x="204" y="122" fill="#34d399" font-size="8.5" font-weight="700" text-anchor="end" font-family="ui-monospace">TRADE</text>
                            <g id="cibil-needle" transform="rotate(-90 110 106)" style="transition: transform 0.6s cubic-bezier(.22,1,.36,1);">
                                <line x1="110" y1="106" x2="110" y2="28" stroke="#f8fafc" stroke-width="3.5" stroke-linecap="round"/>
                                <circle cx="110" cy="106" r="7" fill="#f8fafc" stroke="#0f172a" stroke-width="2"/>
                            </g>
                        </svg>
                        <div id="cibil-verdict" class="-mt-1 text-2xl sm:text-3xl font-black tracking-tight text-slate-300 leading-none">NO TRADE</div>
                        <div class="mt-1 flex items-center gap-2 text-xs font-mono">
                            <span id="comb-sat-pct" class="font-black text-amber-300">0%</span>
                            <span class="text-slate-600">•</span>
                            <span id="comb-score" class="font-bold text-slate-300">0</span>
                            <span id="comb-dir" class="text-[10px] font-black uppercase text-slate-400">NEUTRAL</span>
                        </div>
                    </div>

                    <div id="comb-sat-bar" class="hidden"></div>

                    <p id="comb-headline" class="mt-2.5 text-xs font-semibold text-slate-200 bg-slate-900/80 border border-slate-800 rounded-lg px-2.5 py-2">
                        Loading dual-index confluence state...
                    </p>
                    <div id="comb-next-action" class="mt-1.5 text-[10.5px] font-bold text-amber-200 bg-amber-950/30 border border-amber-500/35 rounded-lg px-2.5 py-1.5 text-left">
                        ⏳ Waiting for next trigger...
                    </div>
                    <div id="comb-anchor-trap" class="hidden mt-1.5 text-[10.5px] rounded-lg px-2.5 py-2 text-left border-2"></div>
                    <div class="mt-2 grid grid-cols-3 gap-1.5 text-[10px] font-mono">
                        <div class="rounded bg-slate-900/90 border border-slate-800 px-1.5 py-1">
                            <span class="text-slate-400 block text-[8.5px] uppercase">10-Factor</span>
                            <span id="comb-factor-score" class="font-black text-slate-200">0</span>
                        </div>
                        <div class="rounded bg-slate-900/90 border border-slate-800 px-1.5 py-1">
                            <span class="text-slate-400 block text-[8.5px] uppercase">4-Pillar</span>
                            <span id="comb-pillar-score" class="font-black text-slate-200">0</span>
                        </div>
                        <div class="rounded bg-slate-900/90 border border-slate-800 px-1.5 py-1">
                            <span class="text-slate-400 block text-[8.5px] uppercase">Δ5m / Δ15m</span>
                            <span id="comb-velocity" class="font-black text-cyan-300">0 / 0</span>
                        </div>
                    </div>
                </div>

                {{-- 10-Factor Head-to-Head Match Matrix --}}
                <div class="p-2.5 bg-slate-950/70 border-b border-slate-800">
                    <div class="flex items-center justify-between mb-1.5 text-[10px] font-black uppercase tracking-wider">
                        <span class="text-cyan-300">🎯 10-Factor Match Matrix</span>
                        <span id="mx-summary" class="font-mono text-[9.5px] text-slate-300">0B / 0S / 0⚔</span>
                    </div>
                    <div id="mx-rows" class="space-y-1 text-[10px] font-mono"></div>
                </div>

                {{-- Head-to-Head Balance Bar --}}
                <div class="px-4 py-2.5 bg-slate-950/60 border-b border-slate-800">
                    <div class="flex items-center justify-between text-[10px] font-black mb-1">
                        <span class="text-sky-400">NIFTY: <span id="bal-nf" class="font-mono">0</span></span>
                        <span class="text-slate-500">ALIGNMENT BALANCE</span>
                        <span class="text-indigo-400">BN: <span id="bal-bn" class="font-mono">0</span></span>
                    </div>
                    <div class="grid grid-cols-2 gap-1.5 h-2">
                        <div class="bg-slate-900 rounded-full overflow-hidden flex justify-end">
                            <div id="bal-nf-bar" class="h-full bg-sky-500 transition-all duration-300" style="width:0%"></div>
                        </div>
                        <div class="bg-slate-900 rounded-full overflow-hidden">
                            <div id="bal-bn-bar" class="h-full bg-indigo-500 transition-all duration-300" style="width:0%"></div>
                        </div>
                    </div>
                </div>

                {{-- "Still Waiting For..." Readiness Checklist --}}
                <div class="p-3">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-[10.5px] font-black uppercase tracking-wider text-amber-300">⏳ Still Waiting For / Trade Readiness</span>
                        <span id="comb-wait-cnt" class="text-[10px] font-mono text-slate-400">0</span>
                    </div>
                    <ul id="comb-waiting" class="space-y-1.5 text-[11px] max-h-56 overflow-y-auto custom-scroll"></ul>
                </div>
            </div>

            {{-- Persisted Dual-Index Alerts History --}}
            <div class="bg-[#0d1424] border border-amber-500/30 rounded-xl overflow-hidden shadow-lg">
                <div class="px-3 py-1.5 bg-slate-950 border-b border-slate-800 flex items-center justify-between">
                    <span class="text-[11px] font-black uppercase tracking-wider text-amber-300">Persisted Dual Confluence Alerts</span>
                    <span id="comb-alert-cnt" class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-slate-900 border border-slate-700 text-amber-300">0</span>
                </div>
                <div id="comb-alerts" class="p-2 space-y-1.5 max-h-[36vh] overflow-y-auto custom-scroll text-[11px]"></div>
            </div>
        </section>

        {{-- ═════════ RIGHT COLUMN: BN (BANKNIFTY) ALERTS & TELEMETRY ONLY ═════════ --}}
        <section class="xl:col-span-4 space-y-2.5">
            <div class="bg-[#0d1424] border border-indigo-500/40 rounded-xl overflow-hidden shadow-lg">
                <div class="px-3 py-2 bg-indigo-950/40 border-b border-indigo-500/30 flex items-center justify-between">
                    <div>
                        <div class="text-[10px] uppercase tracking-wider font-black text-indigo-400">RIGHT ENGINE • BN ONLY</div>
                        <div class="text-sm font-black text-white flex items-center gap-2">
                            <span>BN (BankNifty)</span>
                            <span id="bn-spot" class="font-mono text-xs text-slate-300">--</span>
                        </div>
                    </div>
                    <div class="text-right">
                        <div id="bn-score" class="text-2xl font-black font-mono text-slate-200 leading-none">0</div>
                        <div id="bn-dir" class="text-[10px] font-black uppercase mt-0.5 text-slate-400">NEUTRAL</div>
                    </div>
                </div>
                <div id="bn-pillars" class="p-2.5 grid grid-cols-2 gap-2 text-[11px]"></div>
                <div class="px-2.5 pb-2.5">
                    <div class="text-[10px] font-black uppercase tracking-wider text-slate-400 mb-1">Active BN Switches</div>
                    <div id="bn-switches" class="flex flex-wrap gap-1 max-h-24 overflow-y-auto custom-scroll"></div>
                </div>
            </div>

            <div class="bg-[#0d1424] border border-slate-800 rounded-xl overflow-hidden shadow-lg">
                <div class="px-3 py-1.5 bg-slate-950 border-b border-slate-800 flex items-center justify-between">
                    <span class="text-[11px] font-black uppercase tracking-wider text-indigo-300">BN Alerts Feed</span>
                    <span id="bn-alert-cnt" class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-slate-900 border border-slate-700 text-slate-300">0</span>
                </div>
                <div id="bn-alerts" class="p-2 space-y-1.5 max-h-[50vh] overflow-y-auto custom-scroll text-[11px]"></div>
            </div>
        </section>
    </div>
</div>

<script>
(() => {
    const state = {
        soundOn: true,
        pollTimer: null,
        lastSoundKey: '',
    };

    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const dirColor = (d) => d === 'BULLISH' ? 'text-emerald-400' : (d === 'BEARISH' ? 'text-rose-400' : 'text-slate-400');
    const scoreColor = (n) => n >= 40 ? 'text-emerald-400' : (n <= -40 ? 'text-rose-400' : (Math.abs(n) >= 20 ? 'text-amber-300' : 'text-slate-200'));

    function playChime(level) {
        if (!state.soundOn || level === 'none') return;
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return;
            const ctx = new Ctx();
            const seq = level === 'lock'
                ? [[523, 0], [659, 0.12], [784, 0.24], [1046, 0.36]]
                : (level === 'lead' ? [[440, 0], [587, 0.16], [740, 0.32]] : [[392, 0], [494, 0.2]]);
            seq.forEach(([freq, delay]) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = level === 'lock' ? 'triangle' : 'sine';
                osc.frequency.value = freq;
                gain.gain.setValueAtTime(0.0001, ctx.currentTime + delay);
                gain.gain.exponentialRampToValueAtTime(level === 'lock' ? 0.22 : 0.12, ctx.currentTime + delay + 0.03);
                gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + delay + 0.28);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(ctx.currentTime + delay);
                osc.stop(ctx.currentTime + delay + 0.3);
            });
        } catch (_) {}
    }

    function renderPillars(elId, idx) {
        const el = document.getElementById(elId);
        if (!el) return;
        const sw = idx.switchboard || {};
        const st = idx.story || {};
        const t8 = idx.top8 || {};
        const oi = idx.trending_oi || {};
        el.innerHTML = `
            <div class="rounded-lg bg-slate-950 border border-slate-800 p-2">
                <div class="text-[9.5px] uppercase text-slate-400 font-bold">Switchboard (35%)</div>
                <div class="text-sm font-black font-mono ${scoreColor(sw.net_score || 0)}">${sw.net_score ?? 0}</div>
                <div class="text-[10px] text-slate-400 truncate">${esc(sw.alignment || 'NEUTRAL')} • B:${sw.bull_active||0} / S:${sw.bear_active||0}</div>
            </div>
            <div class="rounded-lg bg-slate-950 border border-slate-800 p-2">
                <div class="text-[9.5px] uppercase text-slate-400 font-bold">Market Story (25%)</div>
                <div class="text-sm font-black font-mono ${scoreColor((st.score_5m||0)*2)}">5m:${st.score_5m ?? 0} <span class="text-[10px] text-slate-400">15m:${st.score_15m ?? 0}</span></div>
                <div class="text-[10px] text-slate-400 truncate">${esc(st.regime || '--')} ${st.shadow_triggered ? '⚡' : ''}</div>
            </div>
            <div class="rounded-lg bg-slate-950 border border-slate-800 p-2">
                <div class="text-[9.5px] uppercase text-slate-400 font-bold">Top-8 OI Slot (20%)</div>
                <div class="text-sm font-black font-mono ${dirColor(String(t8.direction||'').includes('BULL')?'BULLISH':(String(t8.direction||'').includes('BEAR')?'BEARISH':'NEUTRAL'))}">${t8.prob_pct ?? 0}%</div>
                <div class="text-[10px] text-slate-400 truncate">${esc(t8.direction || 'NEUTRAL')} • ${esc(t8.slot_time || '--:--')}</div>
            </div>
            <div class="rounded-lg bg-slate-950 border border-slate-800 p-2">
                <div class="text-[9.5px] uppercase text-slate-400 font-bold">Trending OI (20%)</div>
                <div class="text-sm font-black font-mono ${scoreColor((oi.oisq_total_pct||0)*5)}">${oi.oisq_total_pct ?? 0}%</div>
                <div class="text-[10px] text-slate-400 truncate">PCR: ${oi.pcr_oi ?? '--'} • ATM ${oi.atm_strike ?? '--'}</div>
            </div>
        `;
    }

    function renderSwitches(elId, switches) {
        const el = document.getElementById(elId);
        if (!el) return;
        if (!switches || !switches.length) {
            el.innerHTML = '<span class="text-[10px] text-slate-500">No active switches yet.</span>';
            return;
        }
        el.innerHTML = switches.map((s) => {
            const bull = s.direction === 'BULL';
            return `<span class="px-1.5 py-0.5 rounded text-[9.5px] font-bold border ${bull ? 'bg-emerald-950/60 border-emerald-500/40 text-emerald-300' : 'bg-rose-950/60 border-rose-500/40 text-rose-300'}">${bull ? '▲' : '▼'} ${esc(s.category)} ×${s.stack_count || 1}</span>`;
        }).join('');
    }

    function renderAlerts(elId, cntId, rows) {
        const el = document.getElementById(elId);
        const cnt = document.getElementById(cntId);
        if (cnt) cnt.textContent = String((rows || []).length);
        if (!el) return;
        if (!rows || !rows.length) {
            el.innerHTML = '<div class="text-center text-slate-500 py-6">No alerts logged for this date.</div>';
            return;
        }
        el.innerHTML = rows.map((a) => {
            const d = String(a.direction || '').toUpperCase();
            const isBull = d.includes('BULL');
            const isBear = d.includes('BEAR');
            const border = isBull ? 'border-emerald-500/40 bg-emerald-950/20' : (isBear ? 'border-rose-500/40 bg-rose-950/20' : 'border-slate-700 bg-slate-900/60');
            const badgeCls = isBull ? 'bg-emerald-500/20 text-emerald-300' : (isBear ? 'bg-rose-500/20 text-rose-300' : 'bg-slate-700 text-slate-200');
            return `
                <div class="rounded-lg border ${border} p-2">
                    <div class="flex items-center justify-between gap-2">
                        <span class="px-1.5 py-0.5 rounded text-[9px] font-black uppercase ${badgeCls}">${esc(a.badge || a.alert_type)}</span>
                        <span class="font-mono text-[10px] text-slate-400">${esc(a.bar_time || '')} ${a.price ? '• ' + Number(a.price).toFixed(1) : ''}</span>
                    </div>
                    <div class="mt-1 font-semibold text-slate-100 leading-snug">${esc(a.title)}</div>
                    ${a.detail ? `<div class="mt-0.5 text-[10px] text-slate-400">${esc(a.detail)}</div>` : ''}
                </div>`;
        }).join('');
    }

    function render(data) {
        const nf = data.nifty;
        const bn = data.banknifty;
        const cb = data.combined;

        // Left: NIFTY
        document.getElementById('nf-spot').textContent = nf.spot ? Number(nf.spot).toFixed(1) : '--';
        const nfScoreEl = document.getElementById('nf-score');
        nfScoreEl.textContent = (nf.composite_score > 0 ? '+' : '') + nf.composite_score;
        nfScoreEl.className = `text-2xl font-black font-mono leading-none ${scoreColor(nf.composite_score)}`;
        const nfDirEl = document.getElementById('nf-dir');
        nfDirEl.textContent = nf.direction;
        nfDirEl.className = `text-[10px] font-black uppercase mt-0.5 ${dirColor(nf.direction)}`;
        renderPillars('nf-pillars', nf);
        renderSwitches('nf-switches', nf.switchboard?.active);
        renderAlerts('nf-alerts', 'nf-alert-cnt', nf.alerts);

        // Right: BN
        document.getElementById('bn-spot').textContent = bn.spot ? Number(bn.spot).toFixed(1) : '--';
        const bnScoreEl = document.getElementById('bn-score');
        bnScoreEl.textContent = (bn.composite_score > 0 ? '+' : '') + bn.composite_score;
        bnScoreEl.className = `text-2xl font-black font-mono leading-none ${scoreColor(bn.composite_score)}`;
        const bnDirEl = document.getElementById('bn-dir');
        bnDirEl.textContent = bn.direction;
        bnDirEl.className = `text-[10px] font-black uppercase mt-0.5 ${dirColor(bn.direction)}`;
        renderPillars('bn-pillars', bn);
        renderSwitches('bn-switches', bn.switchboard?.active);
        renderAlerts('bn-alerts', 'bn-alert-cnt', bn.alerts);

        // Center Scorecard
        document.getElementById('comb-asof').textContent = data.as_of || '--:--';
        const combScoreEl = document.getElementById('comb-score');
        combScoreEl.textContent = (cb.score > 0 ? '+' : '') + cb.score;
        combScoreEl.className = `text-5xl font-black font-mono leading-none ${scoreColor(cb.score)}`;
        const combDirEl = document.getElementById('comb-dir');
        combDirEl.textContent = cb.direction;
        combDirEl.className = `text-xs font-black uppercase tracking-widest mt-1 ${dirColor(cb.direction)}`;

        // CIBIL Needle + Single Plain-English Action Verdict
        const satVal = Math.max(0, Math.min(100, Number(cb.saturation_pct || 0)));
        const needle = document.getElementById('cibil-needle');
        if (needle) {
            const angle = -90 + (satVal * 1.8); // 0% => -90deg (left/red), 100% => +90deg (right/green)
            needle.setAttribute('transform', `rotate(${angle.toFixed(1)} 110 106)`);
        }
        const verdictEl = document.getElementById('cibil-verdict');
        if (verdictEl) {
            const isBull = cb.direction === 'BULLISH';
            const opt = isBull ? 'CE' : 'PE';
            if (cb.is_dual_locked) {
                verdictEl.textContent = `⚡ BUY ${opt}`;
                verdictEl.className = `-mt-1 text-2xl sm:text-3xl font-black tracking-tight leading-none ${isBull ? 'text-emerald-400' : 'text-rose-400'}`;
            } else if (cb.is_divergence) {
                verdictEl.textContent = '⛔ NO TRADE';
                verdictEl.className = '-mt-1 text-2xl sm:text-3xl font-black tracking-tight leading-none text-purple-300';
            } else if (cb.is_lead_lag) {
                verdictEl.textContent = `⏳ PREPARE ${opt}`;
                verdictEl.className = '-mt-1 text-2xl sm:text-3xl font-black tracking-tight leading-none text-amber-300';
            } else if (cb.state === 'SATURATION_WATCH') {
                verdictEl.textContent = `👀 WATCH ${cb.direction === 'NEUTRAL' ? '' : opt}`.trim();
                verdictEl.className = '-mt-1 text-2xl sm:text-3xl font-black tracking-tight leading-none text-cyan-300';
            } else {
                verdictEl.textContent = 'NO TRADE';
                verdictEl.className = '-mt-1 text-2xl sm:text-3xl font-black tracking-tight leading-none text-slate-400';
            }
        }

        document.getElementById('comb-sat-pct').textContent = `${satVal}% READY`;
        document.getElementById('comb-headline').textContent = cb.headline;

        const naEl = document.getElementById('comb-next-action');
        if (naEl) naEl.textContent = cb.next_action || '';

        // Proven Anchor Retest Trap banner (shown whenever a trap occurred today)
        const atEl = document.getElementById('comb-anchor-trap');
        const at = data.anchor_trap;
        if (atEl) {
            if (at) {
                const isBull = at.dir === 'BULL';
                const opt = isBull ? 'CE' : 'PE';
                atEl.className = `mt-1.5 text-[10.5px] rounded-lg px-2.5 py-2 text-left border-2 ${at.is_recent ? (isBull ? 'border-emerald-400 bg-emerald-950/60 text-emerald-100' : 'border-rose-400 bg-rose-950/60 text-rose-100') : 'border-slate-700 bg-slate-900/70 text-slate-300'}`;
                atEl.innerHTML = `<div class="flex items-center justify-between gap-2 font-black">
                    <span>🎯 ${at.hidden ? 'HIDDEN ' : ''}ANCHOR TRAP → BUY ${opt} ${at.is_recent ? '⚡ LIVE' : `(${at.bars_ago} bars ago)`}</span>
                    <span class="font-mono text-[9.5px] px-1.5 py-0.5 rounded bg-black/40">${esc(at.anchor_time)} → ${esc(at.trig_time)}</span>
                </div>
                <div class="mt-0.5 text-[10px] font-mono">Δ: <strong>${at.delta > 0 ? '+' : ''}${Number(at.delta).toLocaleString()}</strong> • Vol: <strong>${at.vol_x}×</strong> • SL: <strong>${at.sl_level}</strong>${at.bn_sync ? ' • <span class="text-amber-300 font-bold">BN SYNC ✓</span>' : ''}</div>`;
                atEl.classList.remove('hidden');
            } else {
                atEl.classList.add('hidden');
            }
        }

        const fsEl = document.getElementById('comb-factor-score');
        if (fsEl) {
            const fs = cb.factor_score ?? 0;
            fsEl.textContent = (fs > 0 ? '+' : '') + fs;
            fsEl.className = `font-black ${scoreColor(fs)}`;
        }
        const psEl = document.getElementById('comb-pillar-score');
        if (psEl) {
            const ps = cb.pillar_score ?? 0;
            psEl.textContent = (ps > 0 ? '+' : '') + ps;
            psEl.className = `font-black ${scoreColor(ps)}`;
        }
        const velEl = document.getElementById('comb-velocity');
        if (velEl && data.velocity) {
            const d5 = Number(data.velocity.comb_d5m || 0);
            const d15 = Number(data.velocity.comb_d15m || 0);
            velEl.textContent = `${d5 > 0 ? '+' : ''}${d5} / ${d15 > 0 ? '+' : ''}${d15}`;
            velEl.className = `font-black ${d5 >= 10 ? 'text-emerald-400' : (d5 <= -10 ? 'text-rose-400' : 'text-cyan-300')}`;
        }

        // Render 10-Factor Head-to-Head Match Matrix
        const mx = data.matrix;
        const mxRowsEl = document.getElementById('mx-rows');
        const mxSumEl = document.getElementById('mx-summary');
        if (mx && mxRowsEl) {
            if (mxSumEl) {
                mxSumEl.textContent = `${mx.matched_bull || 0}▲ / ${mx.matched_bear || 0}▼ / ${mx.conflicts || 0}⚔`;
            }
            const sideBadge = (s) => {
                if (!s) return '<span class="text-slate-600">OFF</span>';
                const bull = s.dir === 'BULL';
                return `<span class="px-1 py-0.2 rounded font-bold ${bull ? 'text-emerald-300 bg-emerald-950/60' : 'text-rose-300 bg-rose-950/60'}">${bull ? '▲' : '▼'}${s.stack > 1 ? '×' + s.stack : ''}</span>`;
            };
            const stBadge = (r) => {
                if (r.status === 'MATCH_BULL') return `<span class="px-1.5 py-0.2 rounded bg-emerald-500/25 border border-emerald-400/60 text-emerald-200 font-black">MATCH ▲</span>`;
                if (r.status === 'MATCH_BEAR') return `<span class="px-1.5 py-0.2 rounded bg-rose-500/25 border border-rose-400/60 text-rose-200 font-black">MATCH ▼</span>`;
                if (r.status === 'CONFLICT') return `<span class="px-1.5 py-0.2 rounded bg-purple-500/30 border border-purple-400/70 text-purple-200 font-black">CONFLICT ⚔</span>`;
                if (r.status === 'NF_LEAD') return `<span class="px-1.5 py-0.2 rounded bg-sky-500/20 border border-sky-400/40 text-sky-300">NF LEAD</span>`;
                if (r.status === 'BN_LEAD') return `<span class="px-1.5 py-0.2 rounded bg-indigo-500/20 border border-indigo-400/40 text-indigo-300">BN LEAD</span>`;
                return `<span class="text-slate-600">OFF</span>`;
            };
            mxRowsEl.innerHTML = (mx.rows || []).map((r) => `
                <div class="grid grid-cols-12 items-center gap-1 rounded px-1.5 py-1 ${r.status.startsWith('MATCH') ? 'bg-slate-900/90 border border-amber-500/25' : (r.status === 'CONFLICT' ? 'bg-purple-950/25 border border-purple-500/30' : 'bg-slate-900/40')}">
                    <div class="col-span-2 text-left">${sideBadge(r.nf)}</div>
                    <div class="col-span-4 text-left text-slate-200 font-bold truncate">${r.core ? '★ ' : ''}${esc(r.label)}</div>
                    <div class="col-span-4 text-center text-[9px]">${stBadge(r)}</div>
                    <div class="col-span-2 text-right">${sideBadge(r.bn)}</div>
                </div>
            `).join('');
        }

        const card = document.getElementById('comb-card');
        const badge = document.getElementById('comb-badge');
        card.className = 'bg-[#0d1424] border-2 rounded-2xl overflow-hidden shadow-2xl transition-all duration-300 ';
        if (cb.is_dual_locked) {
            card.className += (cb.direction === 'BULLISH' ? 'border-emerald-400 dual-lock-glow' : 'border-rose-400 dual-lock-glow');
            badge.className = 'px-3 py-1 rounded-full text-xs font-black tracking-wider uppercase bg-amber-400 text-slate-950';
        } else if (cb.is_lead_lag) {
            card.className += 'border-amber-400 lead-lag-glow';
            badge.className = 'px-3 py-1 rounded-full text-xs font-black tracking-wider uppercase bg-amber-500/25 border border-amber-400 text-amber-300';
        } else if (cb.is_divergence) {
            card.className += 'border-purple-500/70';
            badge.className = 'px-3 py-1 rounded-full text-xs font-black tracking-wider uppercase bg-purple-500/25 border border-purple-400 text-purple-300';
        } else if (cb.state === 'SATURATION_WATCH') {
            card.className += 'border-cyan-400/70';
            badge.className = 'px-3 py-1 rounded-full text-xs font-black tracking-wider uppercase bg-cyan-500/20 border border-cyan-400 text-cyan-300';
        } else {
            card.className += 'border-slate-700';
            badge.className = 'px-3 py-1 rounded-full text-xs font-black tracking-wider uppercase bg-slate-800 text-slate-300';
        }
        badge.textContent = cb.badge;

        document.getElementById('bal-nf').textContent = nf.composite_score;
        document.getElementById('bal-bn').textContent = bn.composite_score;
        document.getElementById('bal-nf-bar').style.width = `${Math.min(100, Math.abs(nf.composite_score))}%`;
        document.getElementById('bal-bn-bar').style.width = `${Math.min(100, Math.abs(bn.composite_score))}%`;

        // Waiting checklist
        const wl = cb.waiting_for || [];
        document.getElementById('comb-wait-cnt').textContent = String(wl.length);
        document.getElementById('comb-waiting').innerHTML = wl.map((w) => {
            const cls = w.status === 'READY'
                ? 'border-emerald-500/50 bg-emerald-950/40 text-emerald-200'
                : (w.status === 'CONFLICT' ? 'border-purple-500/50 bg-purple-950/30 text-purple-200' : (w.status === 'WATCH' ? 'border-cyan-500/50 bg-cyan-950/30 text-cyan-200' : 'border-amber-500/35 bg-amber-950/20 text-amber-100'));
            const icon = w.status === 'READY' ? '✅' : (w.status === 'CONFLICT' ? '⚔️' : (w.status === 'WATCH' ? '👀' : '⏳'));
            return `<li class="rounded-lg border ${cls} px-2.5 py-1.5 flex items-start gap-2"><span>${icon}</span><span>${esc(w.label)}</span></li>`;
        }).join('');

        renderAlerts('comb-alerts', 'comb-alert-cnt', cb.alerts);

        // Trigger sound chime once per unique state+bar
        const soundKey = `${data.trade_date}:${data.as_of}:${cb.state}:${cb.direction}`;
        if (cb.sound_level && cb.sound_level !== 'none' && state.lastSoundKey !== soundKey) {
            state.lastSoundKey = soundKey;
            playChime(cb.sound_level);
        }
    }

    async function fetchData(persist = false) {
        const d = document.getElementById('dc-date').value;
        const asOf = document.getElementById('dc-asof').value;
        const params = new URLSearchParams({ date: d });
        if (asOf) params.set('as_of', asOf);
        if (persist) params.set('persist', '1');
        try {
            const url = persist ? '/api/dual-index-confluence/scan' : `/api/dual-index-confluence/data?${params.toString()}`;
            const opts = persist ? {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
                body: JSON.stringify({ date: d, as_of: asOf || null }),
            } : { headers: { Accept: 'application/json' } };
            const res = await fetch(url, opts);
            const json = await res.json();
            if (json?.ok && json.data) render(json.data);
        } catch (_) {}
    }

    const stateCls = (st) => ({
        DUAL_LOCKED: 'bg-amber-400 text-slate-950',
        LEAD_LAG_NIFTY: 'bg-amber-500/25 text-amber-300 border border-amber-400/60',
        LEAD_LAG_BN: 'bg-amber-500/25 text-amber-300 border border-amber-400/60',
        DIVERGENCE: 'bg-purple-500/25 text-purple-300 border border-purple-400/60',
        SATURATION_WATCH: 'bg-cyan-500/20 text-cyan-300 border border-cyan-400/60',
        NEUTRAL: 'bg-slate-800 text-slate-400',
    }[st] || 'bg-slate-800 text-slate-400');

    const stripCls = (b) => {
        if (b.state === 'DUAL_LOCKED' || b.state === 'ANCHOR_TRAP_HIDDEN' || b.state === 'ANCHOR_TRAP') {
            return b.dir === 'BULLISH' ? 'bg-emerald-400 ring-1 ring-amber-300' : 'bg-rose-400 ring-1 ring-amber-300';
        }
        if (b.state === 'MOMENTUM_IGNITION' || b.state === 'LEAD_LAG_NIFTY' || b.state === 'LEAD_LAG_BN') return 'bg-amber-400';
        if (b.state === 'CONFLICT_TRAP' || b.state === 'DIVERGENCE') return 'bg-purple-500';
        if (b.combined >= 20) return 'bg-emerald-500/80';
        if (b.combined <= -20) return 'bg-rose-500/80';
        return 'bg-slate-700';
    };

    let cachedBars = [];

    function renderStripHighlight() {
        const activeHm = document.getElementById('dc-asof')?.value || '';
        const lbl = document.getElementById('bt-selected-lbl');
        if (lbl) lbl.textContent = activeHm ? `REPLAY ${activeHm}` : 'LIVE';
        document.querySelectorAll('#bt-strip button[data-hm]').forEach((btn) => {
            const isSel = activeHm && btn.dataset.hm === activeHm;
            btn.classList.toggle('ring-2', isSel);
            btn.classList.toggle('ring-white', isSel);
            btn.classList.toggle('scale-y-125', isSel);
            btn.classList.toggle('z-10', isSel);
        });
    }

    function jumpToBar(hm) {
        const el = document.getElementById('dc-asof');
        if (el) el.value = hm || '';
        renderStripHighlight();
        fetchData(false);
    }
    window.dcJumpToBar = jumpToBar;

    async function loadTimeline() {
        const d = document.getElementById('dc-date').value;
        try {
            const res = await fetch(`/api/dual-index-confluence/timeline?date=${encodeURIComponent(d)}`, { headers: { Accept: 'application/json' } });
            const json = await res.json();
            const bars = (json?.ok && Array.isArray(json.data?.bars)) ? json.data.bars : [];
            cachedBars = bars;
            document.getElementById('bt-count').textContent = `${bars.length} bars`;

            const strip = document.getElementById('bt-strip');
            if (!bars.length) {
                strip.innerHTML = '<span class="text-[10px] text-slate-500">No 5m bars yet for this date.</span>';
                return;
            }
            let ceCnt = 0, peCnt = 0, leadCnt = 0, confCnt = 0;
            bars.forEach((b) => {
                if (b.state === 'DUAL_LOCKED' || b.state === 'ANCHOR_TRAP_HIDDEN' || b.state === 'ANCHOR_TRAP') {
                    if (b.dir === 'BULLISH' || (b.dir !== 'BEARISH' && b.combined >= 0)) ceCnt++;
                    else peCnt++;
                } else if (b.state === 'MOMENTUM_IGNITION' || b.state === 'LEAD_LAG_NIFTY' || b.state === 'LEAD_LAG_BN') {
                    leadCnt++;
                } else if (b.state === 'CONFLICT_TRAP' || b.state === 'DIVERGENCE') {
                    confCnt++;
                }
            });
            const setTxt = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
            setTxt('bt-ce-cnt', `CE: ${ceCnt}`);
            setTxt('bt-pe-cnt', `PE: ${peCnt}`);
            setTxt('bt-lead-cnt', `Lead: ${leadCnt}`);
            setTxt('bt-conf-cnt', `⚔ ${confCnt}`);

            strip.innerHTML = bars.map((b) => {
                const isLock = b.state === 'DUAL_LOCKED' || b.state === 'ANCHOR_TRAP_HIDDEN' || b.state === 'ANCHOR_TRAP';
                const isBullLock = isLock && (b.dir === 'BULLISH' || (b.dir !== 'BEARISH' && b.combined >= 0));
                const callLbl = isLock ? (isBullLock ? 'BUY CE' : 'BUY PE') : ((b.state === 'LEAD_LAG_NIFTY' || b.state === 'LEAD_LAG_BN' || b.state === 'MOMENTUM_IGNITION') ? `PREPARE ${b.dir === 'BEARISH' ? 'PE' : 'CE'}` : b.state);
                const marker = isLock
                    ? `<span class="text-[8px] font-black leading-none text-slate-950">${isBullLock ? 'C' : 'P'}</span>`
                    : '';
                return `<button type="button" data-hm="${esc(b.time)}" onclick="window.dcJumpToBar('${esc(b.time)}')"
                    title="${esc(b.time)} | ${esc(callLbl)} (${esc(b.state)}) | NF: ${b.nf.score > 0 ? '+' : ''}${b.nf.score} | BN: ${b.bn.score > 0 ? '+' : ''}${b.bn.score} | Comb: ${b.combined > 0 ? '+' : ''}${b.combined}"
                    class="flex-1 min-w-[4px] h-7 rounded-[2px] flex items-center justify-center cursor-pointer hover:brightness-125 transition ${stripCls(b)}">${marker}</button>`;
            }).join('');
            renderStripHighlight();
        } catch (_) {}
    }

    function resetPoll() {
        if (state.pollTimer) clearInterval(state.pollTimer);
        const ms = Number(document.getElementById('dc-poll').value || 0);
        if (ms > 0) state.pollTimer = setInterval(() => { fetchData(false); loadTimeline(); }, ms);
    }

    document.getElementById('dc-date').addEventListener('change', () => { fetchData(false); loadTimeline(); });
    document.getElementById('dc-asof').addEventListener('change', () => { renderStripHighlight(); fetchData(false); });
    document.getElementById('dc-poll').addEventListener('change', resetPoll);
    document.getElementById('dc-scan-btn').addEventListener('click', () => { fetchData(true); loadTimeline(); });
    function stepBar(delta) {
        if (!cachedBars.length) return;
        const activeHm = document.getElementById('dc-asof')?.value || '';
        let idx = activeHm ? cachedBars.findIndex((b) => b.time === activeHm) : (cachedBars.length - 1);
        if (idx === -1) idx = delta < 0 ? (cachedBars.length - 1) : 0;
        const nextIdx = Math.max(0, Math.min(cachedBars.length - 1, idx + delta));
        const targetHm = cachedBars[nextIdx]?.time || '';
        if (targetHm && targetHm !== activeHm) {
            jumpToBar(targetHm);
        }
    }

    document.getElementById('bt-prev-btn')?.addEventListener('click', () => stepBar(-1));
    document.getElementById('bt-next-btn')?.addEventListener('click', () => stepBar(1));
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
        const tag = (document.activeElement?.tagName || '').toUpperCase();
        if (tag === 'INPUT' || tag === 'SELECT' || tag === 'TEXTAREA') return;
        e.preventDefault();
        stepBar(e.key === 'ArrowLeft' ? -1 : 1);
    });

    document.getElementById('bt-live-btn').addEventListener('click', () => jumpToBar(''));
    document.getElementById('dc-sound-btn').addEventListener('click', (e) => {
        state.soundOn = !state.soundOn;
        e.target.textContent = state.soundOn ? '🔔 Sound ON' : '🔇 Sound OFF';
    });
    document.getElementById('dc-test-sound').addEventListener('click', () => playChime('lock'));

    function syncFullscreenUI() {
        const isFs = Boolean(document.fullscreenElement || document.webkitFullscreenElement);
        const isZen = document.body.classList.contains('zen-mode');
        const active = isFs || isZen;
        const btn = document.getElementById('dc-fullscreen-btn');
        const fab = document.getElementById('dc-exit-fs-fab');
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

    document.getElementById('dc-fullscreen-btn')?.addEventListener('click', toggleFullscreen);
    document.getElementById('dc-exit-fs-fab')?.addEventListener('click', toggleFullscreen);
    document.addEventListener('fullscreenchange', syncFullscreenUI);
    document.addEventListener('webkitfullscreenchange', syncFullscreenUI);
    if (typeof MutationObserver !== 'undefined') {
        new MutationObserver(syncFullscreenUI).observe(document.body, { attributes: true, attributeFilter: ['class'] });
    }
    syncFullscreenUI();

    fetchData(false);
    loadTimeline();
    resetPoll();
})();
</script>

<button id="dc-exit-fs-fab" type="button" class="hidden fixed bottom-4 right-4 z-[9999] px-3.5 py-2 rounded-full bg-rose-600 hover:bg-rose-500 text-white text-xs font-black shadow-2xl border border-rose-300/60 cursor-pointer">
    ✕ Exit Fullscreen
</button>
@endsection
