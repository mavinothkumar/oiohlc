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
                    <div class="mt-2 flex items-baseline justify-center gap-2">
                        <span id="comb-score" class="text-5xl font-black font-mono text-white leading-none">0</span>
                        <span class="text-xs font-bold text-slate-400">/ ±100</span>
                    </div>
                    <div id="comb-dir" class="text-xs font-black uppercase tracking-widest mt-1 text-slate-400">NEUTRAL</div>

                    {{-- Saturation Bar --}}
                    <div class="mt-3 text-left">
                        <div class="flex items-center justify-between text-[10px] font-bold mb-1">
                            <span class="text-slate-400 uppercase tracking-wider">Saturation Meter</span>
                            <span id="comb-sat-pct" class="font-mono text-amber-300">0%</span>
                        </div>
                        <div class="w-full h-3 rounded-full bg-slate-900 border border-slate-700 overflow-hidden relative">
                            <div id="comb-sat-bar" class="h-full rounded-full transition-all duration-500 bg-gradient-to-r from-sky-500 via-amber-400 to-emerald-400" style="width: 0%"></div>
                            <div class="absolute inset-y-0 left-[45%] w-px bg-white/40" title="Saturation Watch (45%)"></div>
                            <div class="absolute inset-y-0 left-[60%] w-px bg-amber-300/70" title="Dual Lock Threshold (NF≥60 / BN≥55)"></div>
                        </div>
                        <div class="flex justify-between text-[9px] text-slate-500 mt-0.5 font-mono">
                            <span>0%</span><span>45% Watch</span><span>60% Lock</span><span>100%</span>
                        </div>
                    </div>

                    <p id="comb-headline" class="mt-2.5 text-xs font-semibold text-slate-200 bg-slate-900/80 border border-slate-800 rounded-lg px-2.5 py-2">
                        Loading dual-index confluence state...
                    </p>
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

    {{-- 5-Minute Backtrack Timeline (09:15 → 15:30 IST) --}}
    <section class="bg-[#0d1424] border border-slate-800 rounded-xl overflow-hidden shadow-lg">
        <div class="px-3 py-2 bg-slate-950 border-b border-slate-800 flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2">
                <span class="text-[11px] font-black uppercase tracking-wider text-cyan-300">🕒 09:15 → 15:30 5-Minute Backtrack Timeline</span>
                <span id="bt-count" class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-slate-900 border border-slate-700 text-slate-300">0 bars</span>
            </div>
            <div class="flex flex-wrap items-center gap-2 text-[9.5px] font-bold">
                <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-emerald-500"></span>Bull</span>
                <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-rose-500"></span>Bear</span>
                <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-amber-400"></span>Lead-Lag</span>
                <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-purple-500"></span>Divergence</span>
                <button id="bt-live-btn" type="button" class="px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 border border-slate-600 text-slate-200 cursor-pointer">Reset to Live</button>
            </div>
        </div>
        <div id="bt-strip" class="px-3 py-2 flex gap-1 overflow-x-auto custom-scroll border-b border-slate-800/80 min-h-[42px] items-center">
            <span class="text-[10px] text-slate-500">Loading 5m backtrack bars...</span>
        </div>
        <div class="max-h-72 overflow-y-auto custom-scroll">
            <table class="w-full text-[11px] font-mono">
                <thead class="sticky top-0 bg-slate-950 text-[10px] uppercase text-slate-400 border-b border-slate-800">
                    <tr>
                        <th class="px-3 py-1.5 text-left">Time</th>
                        <th class="px-2 py-1.5 text-right text-sky-400">NIFTY Score</th>
                        <th class="px-2 py-1.5 text-right">NF SW / OI / St</th>
                        <th class="px-2 py-1.5 text-right text-indigo-400">BN Score</th>
                        <th class="px-2 py-1.5 text-right">BN SW / OI / St</th>
                        <th class="px-2 py-1.5 text-right text-amber-300">Combined</th>
                        <th class="px-3 py-1.5 text-center">State</th>
                    </tr>
                </thead>
                <tbody id="bt-tbody" class="divide-y divide-slate-800/60"></tbody>
            </table>
        </div>
    </section>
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

        document.getElementById('comb-sat-pct').textContent = `${cb.saturation_pct}%`;
        document.getElementById('comb-sat-bar').style.width = `${Math.max(2, cb.saturation_pct)}%`;
        document.getElementById('comb-headline').textContent = cb.headline;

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
                : (w.status === 'WATCH' ? 'border-cyan-500/50 bg-cyan-950/30 text-cyan-200' : 'border-amber-500/35 bg-amber-950/20 text-amber-100');
            const icon = w.status === 'READY' ? '✅' : (w.status === 'WATCH' ? '👀' : '⏳');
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
        if (b.state === 'DUAL_LOCKED') return b.dir === 'BULLISH' ? 'bg-emerald-400 ring-1 ring-amber-300' : 'bg-rose-400 ring-1 ring-amber-300';
        if (b.state === 'LEAD_LAG_NIFTY' || b.state === 'LEAD_LAG_BN') return 'bg-amber-400';
        if (b.state === 'DIVERGENCE') return 'bg-purple-500';
        if (b.combined >= 20) return 'bg-emerald-500/80';
        if (b.combined <= -20) return 'bg-rose-500/80';
        return 'bg-slate-700';
    };

    function jumpToBar(hm) {
        const el = document.getElementById('dc-asof');
        if (el) el.value = hm || '';
        fetchData(false);
    }
    window.dcJumpToBar = jumpToBar;

    async function loadTimeline() {
        const d = document.getElementById('dc-date').value;
        try {
            const res = await fetch(`/api/dual-index-confluence/timeline?date=${encodeURIComponent(d)}`, { headers: { Accept: 'application/json' } });
            const json = await res.json();
            const bars = (json?.ok && Array.isArray(json.data?.bars)) ? json.data.bars : [];
            document.getElementById('bt-count').textContent = `${bars.length} bars`;

            const strip = document.getElementById('bt-strip');
            const tbody = document.getElementById('bt-tbody');
            if (!bars.length) {
                strip.innerHTML = '<span class="text-[10px] text-slate-500">No 5m bars yet for this date.</span>';
                tbody.innerHTML = '<tr><td colspan="7" class="px-3 py-4 text-center text-slate-500">No data</td></tr>';
                return;
            }
            strip.innerHTML = bars.map((b) => `
                <button type="button" onclick="window.dcJumpToBar('${esc(b.time)}')" title="${esc(b.time)} | NF:${b.nf.score} BN:${b.bn.score} Comb:${b.combined} (${esc(b.state)})"
                    class="w-4 h-7 rounded-sm shrink-0 cursor-pointer hover:scale-110 transition ${stripCls(b)}"></button>
            `).join('');

            tbody.innerHTML = [...bars].reverse().map((b) => `
                <tr onclick="window.dcJumpToBar('${esc(b.time)}')" class="hover:bg-slate-800/60 cursor-pointer transition">
                    <td class="px-3 py-1 font-bold text-slate-200">${esc(b.time)}</td>
                    <td class="px-2 py-1 text-right font-bold ${scoreColor(b.nf.score)}">${b.nf.score > 0 ? '+' : ''}${b.nf.score}</td>
                    <td class="px-2 py-1 text-right text-[10px] text-slate-400">${b.nf.sw ?? '--'} / ${b.nf.oi_skew ?? '--'}% / ${b.nf.story ?? '--'}</td>
                    <td class="px-2 py-1 text-right font-bold ${scoreColor(b.bn.score)}">${b.bn.score > 0 ? '+' : ''}${b.bn.score}</td>
                    <td class="px-2 py-1 text-right text-[10px] text-slate-400">${b.bn.sw ?? '--'} / ${b.bn.oi_skew ?? '--'}% / ${b.bn.story ?? '--'}</td>
                    <td class="px-2 py-1 text-right font-black ${scoreColor(b.combined)}">${b.combined > 0 ? '+' : ''}${b.combined}</td>
                    <td class="px-3 py-1 text-center"><span class="px-1.5 py-0.5 rounded text-[9px] font-black ${stateCls(b.state)}">${esc(b.state)}</span></td>
                </tr>
            `).join('');
        } catch (_) {}
    }

    function resetPoll() {
        if (state.pollTimer) clearInterval(state.pollTimer);
        const ms = Number(document.getElementById('dc-poll').value || 0);
        if (ms > 0) state.pollTimer = setInterval(() => { fetchData(false); loadTimeline(); }, ms);
    }

    document.getElementById('dc-date').addEventListener('change', () => { fetchData(false); loadTimeline(); });
    document.getElementById('dc-asof').addEventListener('change', () => fetchData(false));
    document.getElementById('dc-poll').addEventListener('change', resetPoll);
    document.getElementById('dc-scan-btn').addEventListener('click', () => { fetchData(true); loadTimeline(); });
    document.getElementById('bt-live-btn').addEventListener('click', () => jumpToBar(''));
    document.getElementById('dc-sound-btn').addEventListener('click', (e) => {
        state.soundOn = !state.soundOn;
        e.target.textContent = state.soundOn ? '🔔 Sound ON' : '🔇 Sound OFF';
    });
    document.getElementById('dc-test-sound').addEventListener('click', () => playChime('lock'));

    function syncFullscreenUI() {
        const isFs = Boolean(document.fullscreenElement || document.webkitFullscreenElement);
        const btn = document.getElementById('dc-fullscreen-btn');
        const fab = document.getElementById('dc-exit-fs-fab');
        if (btn) btn.textContent = isFs ? '✕ Exit Full' : '⛶ Full';
        if (fab) fab.classList.toggle('hidden', !isFs);
    }

    async function toggleFullscreen() {
        try {
            if (document.fullscreenElement || document.webkitFullscreenElement) {
                if (document.exitFullscreen) await document.exitFullscreen();
                else if (document.webkitExitFullscreen) await document.webkitExitFullscreen();
            } else {
                const el = document.documentElement;
                if (el.requestFullscreen) await el.requestFullscreen();
                else if (el.webkitRequestFullscreen) await el.webkitRequestFullscreen();
            }
        } catch (_) {}
        syncFullscreenUI();
    }

    document.getElementById('dc-fullscreen-btn')?.addEventListener('click', toggleFullscreen);
    document.getElementById('dc-exit-fs-fab')?.addEventListener('click', toggleFullscreen);
    document.addEventListener('fullscreenchange', syncFullscreenUI);
    document.addEventListener('webkitfullscreenchange', syncFullscreenUI);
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
